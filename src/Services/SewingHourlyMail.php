<?php

namespace ME\MerchandisingSfl\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Sewing Hourly Production Report by mail: one mail per hour slot, sent
 * 30 minutes after the hour ends (8-9 AM → 9:30 … 4-5 PM → 5:30), and for an
 * OT hour (from config sewing_hourly_mail.regular_end, 5 PM) only when output
 * was entered for it. The figures are the report's own (SewingBoard::rows) —
 * the mailed hour on top, then the whole day up to now.
 *
 * Recipients: active users with msfl_sewing_hourly_mail.receive (Role page), or the
 * host's Settings > Mail Notifications override when the host has it.
 * One mail per date + hour: a cache mark is taken before sending and dropped if it fails.
 *
 * An hour skipped because nothing had been entered for the day yet (output typed in late)
 * is kept as pending and tried again on every later scheduled run of that day — see retryPending().
 */
class SewingHourlyMail
{
    public const MAIL_ACTION = 'merchandising.sewing_hourly_report';

    public const PERMISSION = 'msfl_sewing_hourly_mail.receive';

    public function __construct(private readonly SewingBoard $board)
    {
    }

    /** First OT hour slot (17 = 5-6 PM): slots from here on are mailed only when they have output. */
    public static function otFrom(): int
    {
        return (int) config('merchandising-sfl.sewing_hourly_mail.regular_end', 17);
    }

    /** Hour slots that get a mail (every sewing hour but the break). */
    public static function mailSlots(): array
    {
        return array_values(array_diff(array_keys(ProductionFlow::hourSlots()), [ProductionFlow::breakHour()]));
    }

    public function mailEnabled(): bool
    {
        return (bool) config('merchandising-sfl.sewing_hourly_mail.enabled', true)
            && (! class_exists(\App\Models\MailNotificationSetting::class) || \App\Models\MailNotificationSetting::enabled(self::MAIL_ACTION));
    }

    public function recipients(): Collection
    {
        $override = class_exists(\App\Models\MailNotificationSetting::class)
            ? \App\Models\MailNotificationSetting::recipientEmailOverride(self::MAIL_ACTION) : null;
        $emails = $override ? collect($override) : User::all()
            ->filter(fn (User $user) => (int) ($user->status ?? 1) === 1 && $user->hasPermission(self::PERMISSION))
            ->pluck('email');

        return $this->clean($emails->concat(config('approval.test_recipients', [])));
    }

    /**
     * Mails the report of $date for hour slot $slot; returns the addresses it went to
     * (empty = not sent: see the log line for why). $to = send only there (manual / test,
     * not marked as sent).
     */
    public function send(Carbon $date, int $slot, ?array $to = null, string $trigger = 'schedule'): array
    {
        $slots = ProductionFlow::hourSlots();
        if (! in_array($slot, self::mailSlots(), true)) {
            return $this->skip($date, $slot, $trigger, 'Not a sewing hour (or the break).');
        }
        if ($to === null && ! $this->mailEnabled()) {
            return $this->skip($date, $slot, $trigger, 'Mail is off (config / Settings > Mail Notifications).');
        }

        $board = $this->board->rows($date);
        $rows = collect($board['rows'])->reject(fn ($r) => $r['idle'] ?? false);
        if ($rows->isEmpty()) {
            // Nothing entered yet: try this hour again on the later runs of the day (scheduled only).
            if ($to === null) {
                Cache::put($this->pendingKey($date, $slot), true, now()->addDays(2));
            }

            return $this->skip($date, $slot, $trigger, 'No sewing production on this day (yet) — will try again on the next run.');
        }
        $isOt = $slot >= self::otFrom();
        $hourHasOutput = $rows->contains(fn ($r) => isset($r['hours'][$slot]));
        if ($isOt && ! $hourHasOutput) {
            return $this->skip($date, $slot, $trigger, 'OT hour without output.');
        }

        $emails = $to !== null ? $this->clean(collect($to))->all() : $this->recipients()->all();
        if ($emails === []) {
            return $this->skip($date, $slot, $trigger, 'No user with the Sewing Hourly Report Mail permission has a valid email.');
        }

        // Once per date + hour (scheduled runs only).
        $mark = 'msfl:sewing-hourly-mail:' . $date->toDateString() . ':' . $slot;
        if ($to === null && ! Cache::add($mark, now()->toDateTimeString(), now()->addDays(2))) {
            return $this->skip($date, $slot, $trigger, 'Already sent.');
        }

        $label = $slots[$slot];
        $totals = $board['totals'];
        $subject = 'Sewing Hourly Production ' . $date->format('d M Y') . ' — ' . $label . ($isOt ? ' (OT)' : '')
            . ': output ' . number_format($totals['hours'][$slot] ?? 0) . ', day total ' . number_format($totals['out']);
        try {
            Mail::send('merchandising-sfl::emails.sewing-hourly', [
                'date' => $date,
                'slot' => $slot,
                'slotLabel' => $label,
                'isOt' => $isOt,
                'hourHasOutput' => $hourHasOutput,
                'board' => $board,
                'slots' => $slots,
                'breakHour' => ProductionFlow::breakHour(),
                'url' => route('msfl.production.hourly-report.index', ['date' => $date->toDateString()]),
            ], function ($message) use ($emails, $subject) {
                $message->to($emails)->subject($subject);
                // Tells the host's test-mode redirect to keep these recipients (it only adds the test ones).
                $message->getHeaders()->addTextHeader('X-Keep-Recipients', '1');
            });
        } catch (\Throwable $e) {
            Cache::forget($mark);
            $this->log($date, $slot, $trigger, 'failed', $emails, $e->getMessage());

            throw $e;
        }
        $this->log($date, $slot, $trigger, 'sent', $emails);
        if ($to === null) {
            Cache::forget($this->pendingKey($date, $slot));
        }

        return $emails;
    }

    /**
     * Earlier hours of the day that were skipped for "nothing entered yet": sent now if their day has
     * production by now. Returns slot => recipients of the ones sent. A failure is logged and left pending.
     */
    public function retryPending(Carbon $date, int $beforeSlot): array
    {
        $sent = [];
        foreach (self::mailSlots() as $slot) {
            if ($slot >= $beforeSlot || ! Cache::has($this->pendingKey($date, $slot))) {
                continue;
            }
            try {
                if ($emails = $this->send($date, $slot, null, 'retry')) {
                    $sent[$slot] = $emails;
                }
            } catch (\Throwable) {
                // Logged by send(); stays pending for the next run.
            }
        }

        return $sent;
    }

    private function pendingKey(Carbon $date, int $slot): string
    {
        return 'msfl:sewing-hourly-mail-pending:' . $date->toDateString() . ':' . $slot;
    }

    private function clean(Collection $emails): Collection
    {
        return $emails->map(fn ($e) => strtolower(trim((string) $e)))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false)->unique()->values();
    }

    private function skip(Carbon $date, int $slot, string $trigger, string $why): array
    {
        $this->log($date, $slot, $trigger, 'skipped', [], $why);

        return [];
    }

    /** One line in the Laravel log per attempt: sent / skipped as info, failed as error. */
    private function log(Carbon $date, int $slot, string $trigger, string $status, array $recipients, ?string $note = null): void
    {
        $context = ['date' => $date->toDateString(), 'hour' => ProductionFlow::hourSlots()[$slot] ?? $slot, 'trigger' => $trigger, 'status' => $status, 'recipients' => $recipients, 'note' => $note];
        $status === 'failed' ? Log::error('Sewing hourly mail', $context) : Log::info('Sewing hourly mail', $context);
    }
}
