<?php

namespace ME\MerchandisingSfl\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use ME\MerchandisingSfl\Services\SewingHourlyMail;

/** Mails the Sewing Hourly Production Report of one hour. Scheduled at :30 after every sewing hour — see MerchandisingSflServiceProvider. */
class SewingHourlyMailCommand extends Command
{
    use Concerns\UsesHostMailSettings;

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
        // Scheduled run: first the earlier hours of today skipped because nothing was entered yet.
        if ($this->option('hour') === null && ! $this->option('to') && ! $this->option('date')) {
            foreach ($mail->retryPending($date, $slot) as $retried => $emails) {
                $this->line("Sewing hourly report {$date->toDateString()} (hour {$retried}, sent late) sent to: " . implode(', ', $emails));
            }
        }
        $sent = $mail->send($date, $slot, $this->option('to') ?: null, $this->option('to') ? 'manual' : 'schedule');

        $this->line($sent
            ? 'Sewing hourly report ' . $date->toDateString() . " (hour {$slot}) sent to: " . implode(', ', $sent)
            : 'Not sent — see storage/logs (no production / OT hour without output / already sent / mail off / no recipient).');

        return self::SUCCESS;
    }
}
