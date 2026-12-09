<?php

namespace ME\MerchandisingSfl\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Daily Production report (Reports → Daily Production, all buyers / stages / lines)
 * of one day by mail — scheduled every evening (config daily_production_mail.at, 21:00).
 * The table is the report's own (Reports::run('daily-production')); no mail on a day
 * without production entries.
 *
 * Recipients: active users with msfl_daily_production_mail.receive (Role page), or the
 * host's Settings > Mail Notifications override when the host has it.
 * One mail per date: a cache mark is taken before sending and dropped if it fails.
 */
class DailyProductionMail
{
    public const MAIL_ACTION = 'merchandising.daily_production_report';

    public const PERMISSION = 'msfl_daily_production_mail.receive';

    public function __construct(private readonly Reports $reports)
    {
    }

    public function mailEnabled(): bool
    {
        return (bool) config('merchandising-sfl.daily_production_mail.enabled', true)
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

    /** The report of $date, as the Daily Production page shows it with no filter. */
    public function report(Carbon $date): array
    {
        return $this->reports->run('daily-production', new Request(['from' => $date->toDateString(), 'to' => $date->toDateString()]));
    }

    /**
     * Mails the report of $date; returns the addresses it went to (empty = not sent:
     * see the log line for why). $to = send only there (manual / test, not marked as sent).
     */
    public function send(Carbon $date, ?array $to = null, string $trigger = 'schedule'): array
    {
        if ($to === null && ! $this->mailEnabled()) {
            return $this->skip($date, $trigger, 'Mail is off (config / Settings > Mail Notifications).');
        }

        $result = $this->report($date);
        if (empty($result['rows'])) {
            return $this->skip($date, $trigger, 'No production entries on this day.');
        }

        $emails = $to !== null ? $this->clean(collect($to))->all() : $this->recipients()->all();
        if ($emails === []) {
            return $this->skip($date, $trigger, 'No user with the Daily Production Report Mail permission has a valid email.');
        }

        $mark = 'msfl:daily-production-mail:' . $date->toDateString();
        if ($to === null && ! Cache::add($mark, now()->toDateTimeString(), now()->addDays(2))) {
            return $this->skip($date, $trigger, 'Already sent.');
        }

        // Per stage: input / pass / rework / reject of the day (columns 1, 7–10 of the report rows).
        $byStage = collect($result['rows'])->groupBy(1)->map(fn ($rows) => [
            'input' => $rows->sum(7), 'pass' => $rows->sum(8), 'rework' => $rows->sum(9), 'reject' => $rows->sum(10),
        ]);
        $subject = 'Daily Production Report ' . $date->format('d M Y') . ' — pass ' . number_format($result['totals'][8] ?? 0)
            . ', reject ' . number_format($result['totals'][10] ?? 0);
        try {
            Mail::send('merchandising-sfl::emails.daily-production', [
                'date' => $date,
                'result' => $result,
                'byStage' => $byStage,
                'url' => route('msfl.reports.show', ['report' => 'daily-production', 'from' => $date->toDateString(), 'to' => $date->toDateString()]),
            ], function ($message) use ($emails, $subject) {
                $message->to($emails)->subject($subject);
                // Tells the host's test-mode redirect to keep these recipients (it only adds the test ones).
                $message->getHeaders()->addTextHeader('X-Keep-Recipients', '1');
            });
        } catch (\Throwable $e) {
            Cache::forget($mark);
            $this->log($date, $trigger, 'failed', $emails, $e->getMessage());

            throw $e;
        }
        $this->log($date, $trigger, 'sent', $emails);

        return $emails;
    }

    private function clean(Collection $emails): Collection
    {
        return $emails->map(fn ($e) => strtolower(trim((string) $e)))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false)->unique()->values();
    }

    private function skip(Carbon $date, string $trigger, string $why): array
    {
        $this->log($date, $trigger, 'skipped', [], $why);

        return [];
    }

    /** One line in the Laravel log per attempt: sent / skipped as info, failed as error. */
    private function log(Carbon $date, string $trigger, string $status, array $recipients, ?string $note = null): void
    {
        $context = ['date' => $date->toDateString(), 'trigger' => $trigger, 'status' => $status, 'recipients' => $recipients, 'note' => $note];
        $status === 'failed' ? Log::error('Daily production mail', $context) : Log::info('Daily production mail', $context);
    }
}
