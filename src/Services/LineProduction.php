<?php

namespace ME\MerchandisingSfl\Services;

use Carbon\Carbon;
use ME\MerchandisingSfl\Models\ReportInput;

/**
 * Line Wise Production (Production): a one-line-per-row summary for the floor monitor, for a day
 * (default today) or a date range (e.g. 15 days / a month: totals per line + day-wise figures).
 *
 *   Line, Line Chief / Supervisor (name + photo)  ← Line Setup, picked from HR employees (LinePeople)
 *   Target / Achievement (pcs)                    ← the Hourly Sewing Dashboard, line-wise (tvBlocks:
 *                                                   a line running several POs counts its target once,
 *                                                   output added up), hours From – To only (default 8am–5pm)
 *   Achv %                                        = achievement ÷ target × 100 (whole number, as shown)
 *   Performance / Zone                            ← Achv % against the settings:
 *       ≥ ok (100)          OK              Green
 *       ≥ not_ok (90)       Not OK          Yellow
 *       below               Not Acceptable  Red
 *   Remarks                                       typed on the page for one day, per date + line (msfl_report_inputs);
 *                                                 a range lists each day's remarks.
 */
class LineProduction
{
    public const REPORT = 'line_production';

    public const SETTINGS_ROW = '_settings';

    public const DEFAULTS = ['ok' => 100, 'not_ok' => 90];

    public const LEVELS = [
        'ok' => ['OK', 'green', 'Green'],
        'not_ok' => ['Not OK', 'yellow', 'Yellow'],
        'bad' => ['Not Acceptable', 'red', 'Red'],
    ];

    public function __construct(private readonly HourlySewingDashboard $dashboard)
    {
    }

    public function settings(): array
    {
        $saved = ReportInput::forRows(self::REPORT, [self::SETTINGS_ROW])[self::SETTINGS_ROW] ?? [];
        $s = [];
        foreach (self::DEFAULTS as $k => $v) {
            $s[$k] = isset($saved[$k]) && is_numeric($saved[$k]) ? (int) $saved[$k] : $v;
        }

        return $s;
    }

    public function saveSettings(int $ok, int $notOk): void
    {
        ReportInput::put(self::REPORT, self::SETTINGS_ROW, 'ok', (string) $ok);
        ReportInput::put(self::REPORT, self::SETTINGS_ROW, 'not_ok', (string) min($notOk, $ok));
    }

    /** Hour choices: start hours (From) and end hours (To) of the sewing day. */
    public static function hourOptions(): array
    {
        $hours = array_keys(ProductionFlow::hourSlots());
        $label = fn (int $h) => $h === 12 ? '12 noon' : date('g a', mktime($h, 0));
        $from = $to = [];
        foreach ($hours as $h) {
            $from[$h] = $label($h);
            $to[$h + 1] = $label($h + 1);
        }

        return [$from, $to];
    }

    /** Default range: 8am to the end of the regular day (5pm). */
    public static function defaultHours(): array
    {
        $first = array_key_first(ProductionFlow::hourSlots()) ?? 8;

        return [$first, (int) config('merchandising-sfl.sewing_hourly_mail.regular_end', 17)];
    }

    public static function rowKey(string $day, int $lineId): string
    {
        return "d:{$day}|l:{$lineId}";
    }

    public function level(?int $pct, ?array $settings = null): ?string
    {
        if ($pct === null) {
            return null;
        }
        $settings ??= $this->settings();

        return $pct >= $settings['ok'] ? 'ok' : ($pct >= $settings['not_ok'] ? 'not_ok' : 'bad');
    }

    /** Longest date range (days) one page builds — each day is worked out from the Hourly Dashboard. */
    public const MAX_DAYS = 62;

    /**
     * One line per row for a date range: Target / Achievement added up over the days (hours From – To
     * of each day), Achv % and level from those totals; plus the day-wise figures (date => line id => figures).
     *
     * @return array{rows: list<array<string, mixed>>, total: array<string, mixed>, days: array, dayTotals: array, settings: array}
     */
    public function build(Carbon $fromDate, Carbon $toDate, int $from, int $to, ?int $lineId = null): array
    {
        $settings = $this->settings();
        $lines = $days = $dayTotals = [];
        $remarks = [];

        for ($d = $fromDate->copy(); $d->lte($toDate); $d->addDay()) {
            $day = $d->toDateString();
            $built = $this->dashboard->build($d->copy(), $lineId);
            $blocks = $this->dashboard->tvBlocks($built['blocks'], $built['slots']);
            $typed = ReportInput::forRows(self::REPORT, array_map(fn ($b) => self::rowKey($day, $b['line']->id), $blocks));

            foreach ($blocks as $b) {
                $id = $b['line']->id;
                [$target, $output] = $this->sum($b['hours'], $from, $to);
                $lines[$id] ??= ['line' => $b['line'], 'people' => $b['people'] ?? [], 'chief_typed' => $b['line_chief'], 'supervisor_typed' => $b['supervisor'], 'target' => null, 'output' => null, 'days' => 0];
                if ($target !== null || $output !== null) {
                    $lines[$id]['target'] = $target === null ? $lines[$id]['target'] : ($lines[$id]['target'] ?? 0) + $target;
                    $lines[$id]['output'] = $output === null ? $lines[$id]['output'] : ($lines[$id]['output'] ?? 0) + $output;
                    $lines[$id]['days']++;
                    $pct = $target ? (int) round(($output ?? 0) / $target * 100) : null;
                    $days[$day][$id] = ['target' => $target, 'output' => $output, 'pct' => $pct, 'level' => $this->level($pct, $settings)];
                    $dayTotals[$day]['target'] = ($dayTotals[$day]['target'] ?? 0) + (int) $target;
                    $dayTotals[$day]['output'] = ($dayTotals[$day]['output'] ?? 0) + (int) $output;
                }
                $text = $typed[self::rowKey($day, $id)]['remarks'] ?? null;
                if (filled($text)) {
                    $remarks[$id][$day] = $text;
                }
            }
        }
        foreach ($dayTotals as $day => $t) {
            $pct = $t['target'] ? (int) round($t['output'] / $t['target'] * 100) : null;
            $dayTotals[$day] += ['pct' => $pct, 'level' => $this->level($pct, $settings)];
        }

        $rows = [];
        foreach ($lines as $id => $l) {
            $pct = $l['target'] ? (int) round(($l['output'] ?? 0) / $l['target'] * 100) : null;
            $rows[] = [
                'line' => $l['line'],
                'idle' => ! $l['days'],
                'days' => $l['days'],
                'chief' => $l['people']['line_chief'] ?? ['name' => $l['chief_typed'], 'photo' => null, 'code' => null],
                'supervisor' => $l['people']['supervisor'] ?? ['name' => $l['supervisor_typed'], 'photo' => null, 'code' => null],
                'target' => $l['target'],
                'output' => $l['output'],
                'pct' => $pct,
                'level' => $this->level($pct, $settings),
                'remarks' => $remarks[$id] ?? [],
            ];
        }
        usort($rows, fn ($a, $b) => strnatcasecmp($a['line']->name, $b['line']->name));

        $sumTarget = array_sum(array_map(fn ($r) => (int) $r['target'], $rows));
        $sumOutput = array_sum(array_map(fn ($r) => (int) $r['output'], $rows));
        $pct = $sumTarget ? (int) round($sumOutput / $sumTarget * 100) : null;
        ksort($days);

        return [
            'rows' => $rows,
            'total' => ['target' => $sumTarget ?: null, 'output' => $sumOutput ?: null, 'pct' => $pct, 'level' => $this->level($pct, $settings)],
            'days' => $days,
            'dayTotals' => $dayTotals,
            'settings' => $settings,
        ];
    }

    /** [target, output] of the hours From – To (null = no figure in those hours). */
    private function sum(array $hours, int $from, int $to): array
    {
        $target = $output = null;
        foreach ($hours as $h => $hour) {
            if ($h < $from || $h >= $to) {
                continue;
            }
            if ($hour['target'] !== null) {
                $target = ($target ?? 0) + $hour['target'];
            }
            if ($hour['output'] !== null) {
                $output = ($output ?? 0) + $hour['output'];
            }
        }

        return [$target, $output];
    }
}
