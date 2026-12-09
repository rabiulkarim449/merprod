<?php

namespace ME\MerchandisingSfl\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use ME\MerchandisingSfl\Services\DailyProductionMail;

/** Mails the Daily Production report of a day. Scheduled every evening — see MerchandisingSflServiceProvider. */
class DailyProductionMailCommand extends Command
{
    use Concerns\UsesHostMailSettings;

    protected $signature = 'msfl:daily-production-mail
        {--date= : Day to report (default today)}
        {--to=* : Send only to these addresses (not marked as sent)}';

    protected $description = 'Mail the Daily Production report of the day to the Daily Production Report Mail recipients';

    public function handle(DailyProductionMail $mail): int
    {
        $this->useHostMailSettings();

        $date = $this->option('date') ? Carbon::parse($this->option('date')) : today();
        $sent = $mail->send($date, $this->option('to') ?: null, $this->option('to') ? 'manual' : 'schedule');

        $this->line($sent
            ? 'Daily production report ' . $date->toDateString() . ' sent to: ' . implode(', ', $sent)
            : 'Not sent — see storage/logs (no production / already sent / mail off / no recipient).');

        return self::SUCCESS;
    }
}
