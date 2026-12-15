<?php

namespace ME\MerchandisingSfl\Services;

use Carbon\Carbon;
use ME\MerchandisingSfl\Models\ReportInput;

/**
 * Daily Line Wise Performance (Production): a one-line-per-row summary for the floor monitor.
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
 *   Remarks                                       typed on the page, per date + line (msfl_report_inputs).
 */
class LinePerformance
{
    public const REPORT = 'line_performance';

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

    /**
     * @return array{rows: list<array<string, mixed>>, total: array<string, mixed>, settings: array}
     */
    public function build(Carbon $date, int $from, int $to, ?int $lineId = null): array
    {
        $day = $date->toDateString();
        $settings = $this->settings();
        $built = $this->dashboard->build($date, $lineId);
        $blocks = $this->dashboard->tvBlocks($built['blocks'], $built['slots']);
        $remarks = ReportInput::forRows(self::REPORT, array_map(fn ($b) => self::rowKey($day, $b['line']->id), $blocks));

        $rows = [];
        foreach ($blocks as $b) {
            $target = $output = null;
            foreach ($b['hours'] as $h => $hour) {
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
            $pct = $target ? (int) round(($output ?? 0) / $target * 100) : null;
            $rows[] = [
                'line' => $b['line'],
                'idle' => $b['idle'] && ! $output,
                'chief' => $b['people']['line_chief'] ?? ['name' => $b['line_chief'], 'photo' => null, 'code' => null],
                'supervisor' => $b['people']['supervisor'] ?? ['name' => $b['supervisor'], 'photo' => null, 'code' => null],
                'target' => $target,
                'output' => $output,
                'pct' => $pct,
                'level' => $this->level($pct, $settings),
                'remarks' => $remarks[self::rowKey($day, $b['line']->id)]['remarks'] ?? null,
            ];
        }

        $sumTarget = array_sum(array_map(fn ($r) => (int) $r['target'], $rows));
        $sumOutput = array_sum(array_map(fn ($r) => (int) $r['output'], $rows));
        $pct = $sumTarget ? (int) round($sumOutput / $sumTarget * 100) : null;

        return [
            'rows' => $rows,
            'total' => ['target' => $sumTarget ?: null, 'output' => $sumOutput ?: null, 'pct' => $pct, 'level' => $this->level($pct, $settings)],
            'settings' => $settings,
        ];
    }
}
