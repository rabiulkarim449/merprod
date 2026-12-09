<?php

namespace ME\MerchandisingSfl\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use ME\MerchandisingSfl\Services\SewingHourlyMail;

/** Mails the Sewing Hourly Production Report of one hour. Scheduled at :30 after every sewing hour — see MerchandisingSflServiceProvider. */
class SewingHourlyMailCommand extends Command
{
    protected $signature = 'msfl:sewing-hourly-mail
        {--date= : Day to report (default today)}
        {--hour= : Start hour of the slot, e.g. 8 = 8-9 AM (default: the hour that just ended)}
        {--to=* : Send only to these addresses (not marked as sent)}';

    protected $description = 'Mail the Sewing Hourly Production Report of the hour that just ended to the Sewing Hourly Report Mail recipients';

    public function handle(SewingHourlyMail $mail): int
    {
        $this->useHostMailSettings();

        $date = $this->option('date') ? Carbon::parse($this->option('date')) : today();
        $slot = $this->option('hour') !== null ? (int) $this->option('hour') : (int) now()->subHour()->format('G');
        $sent = $mail->send($date, $slot, $this->option('to') ?: null, $this->option('to') ? 'manual' : 'schedule');

        $this->line($sent
            ? 'Sewing hourly report ' . $date->toDateString() . " (hour {$slot}) sent to: " . implode(', ', $sent)
            : 'Not sent — see storage/logs (no production / OT hour without output / already sent / mail off / no recipient).');

        return self::SUCCESS;
    }

    /**
     * The host applies the SMTP saved in General Settings (generals table) only for web
     * requests — its general() helper returns null in console — so the scheduled run would
     * fall back to the .env mailer. Apply the same settings here (as acc-sfl / hr do).
     */
    private function useHostMailSettings(): void
    {
        if (! class_exists(\App\Models\General::class)) {
            return;
        }

        $general = \App\Models\General::query()->first();
        if (! $general?->mail_host) {
            return;
        }

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.host' => $general->mail_host,
            'mail.mailers.smtp.port' => $general->mail_port,
            'mail.mailers.smtp.encryption' => $general->mail_encryption,
            'mail.mailers.smtp.username' => $general->mail_username,
            'mail.mailers.smtp.password' => $general->mail_password,
        ]);
        if ($general->mail_from_address) {
            config(['mail.from.address' => $general->mail_from_address, 'mail.from.name' => $general->mail_from_name ?: config('app.name')]);
        }
        app('mail.manager')->purge('smtp');
    }
}
