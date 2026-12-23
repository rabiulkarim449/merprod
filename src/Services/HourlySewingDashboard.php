<?php

namespace ME\MerchandisingSfl\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use ME\MerchandisingSfl\Models\ReportInput;
use ME\MerchandisingSfl\Models\Style;

/**
 * Hourly Sewing Production Dashboard (Production → Reports): the factory's Excel
 * "Hourly Sewing Production Board", one block per line × PO of the day.
 *
 * From the system (SewingBoard::rows(), same figures as the Hourly Production report):
 *   Line, Buyer, Style, Color, Order QTY (the PO line = style · color qty), Product (style's
 *   product type), PO, Operators, Input date; per hour Target (pcs) = the day's plan target ÷
 *   working hours (the report's Hourly Target) and Good output (pcs) = that hour's output.
 * From Line Setup (Planning → Setup → Lines): Line Chief, Supervisor (HR employee name, LinePeople) and the line's standing
 *   Recovery Action / Owner-due (shown first under the hour table).
 * Typed by hand on the dashboard (msfl_report_inputs, report self::REPORT):
 *   Lost time (min), Efficiency %, Recovery action, Owner / due (per date + line + PO + hour).
 *
 * Target is shown on every regular hour (8 hours, before `sewing_hourly_mail.regular_end`)
 * and on an OT hour only once it has output, so "Target :" = 8 hours + OT worked.
 * Gap / cumulative cells follow the Excel formulas exactly (C = target, D = output):
 *   Hour gap   =IF(COUNT(C8:D8)=2,D8-C8,"")
 *   Cum target =IF(COUNT($C$8:C8)=0,"",IF(COUNT(C8:D8)=0,"",SUM($C$8:C8)))
 *   Cum output =IF(COUNT($D$8:D8)=0,"",IF(COUNT(C8:D8)=0,"",SUM($D$8:D8)))
 *   Cum gap    = G8-F8 on an hour with both target and output. (The sheet's
 *              =IF(OR(COUNT(C8:D8)<2,COUNT($E$8:E8)<>COUNT($C$8:C8),…),"",G8-F8) left it blank for the rest of
 *              the day once one hour had a target but no output — e.g. 8-9 not written — so that is not followed.)
 *   TOTAL gap  =IF(OR(COUNT(E)=0,COUNT(E)<>COUNT(C),COUNT(E)<>COUNT(D)),"",D19-C19)
 *   Target achievement = total output ÷ total target × 100
 */
class HourlySewingDashboard
{
    public const REPORT = 'hourly_sewing_board';

    /** Hand-typed cells of an hour row: field => [label, rule]. */
    public const HOUR_FIELDS = [
        'lost_min' => ['Lost time (min)', 'integer'],
        'efficiency' => ['Efficiency %', 'numeric'],
        'recovery' => ['Recovery action', 'text'],
        'owner_due' => ['Owner / due', 'text'],
    ];

    /** line id => Line Chief / Supervisor (LinePeople::for) of the lines being built. */
    private array $people = [];

    public function __construct(private readonly SewingBoard $board)
    {
    }

    /** The hour slots of the sheet (break left out): hour => [no, label, ot]. */
    public static function slots(): array
    {
        $regularEnd = (int) config('merchandising-sfl.sewing_hourly_mail.regular_end', 17);
        $out = [];
        $n = 0;
        foreach (array_keys(ProductionFlow::hourSlots()) as $h) {
            if ($h === ProductionFlow::breakHour()) {
                continue;
            }
            $out[$h] = ['no' => ++$n, 'label' => self::clock($h) . ' to ' . self::clock($h + 1), 'ot' => $h >= $regularEnd];
        }

        return $out;
    }

    /** 8 → "8:00am", 12 → "12:00noon", 14 → "2:00pm" (as on the Excel sheet). */
    private static function clock(int $h): string
    {
        return $h === 12 ? '12:00noon' : date('g:00a', mktime($h, 0));
    }

    public static function lineKey(string $day, int $lineId): string
    {
        return "d:{$day}|l:{$lineId}";
    }

    public static function hourKey(string $day, int $lineId, int $poId, int $hour): string
    {
        return "d:{$day}|l:{$lineId}|p:{$poId}|h:{$hour}";
    }

    /**
     * @return array{date: Carbon, slots: array, blocks: list<array<string, mixed>>}
     */
    public function build(Carbon $date, ?int $lineId = null): array
    {
        $day = $date->toDateString();
        $slots = self::slots();
        $rows = collect($this->board->rows($date, $lineId)['rows']);

        $active = $rows->reject(fn ($r) => $r['idle'] ?? false);
        $products = Style::query()->with('productType:id,name')->whereIn('id', $active->pluck('po.style_id')->unique())
            ->get(['id', 'product_type_id', 'name'])->mapWithKeys(fn ($s) => [$s->id => $s->productType->name ?? $s->name]);

        $keys = [];
        foreach ($rows as $r) {
            foreach (array_keys($slots) as $h) {
                $keys[] = self::hourKey($day, $r['line']->id, (int) ($r['po']->id ?? 0), $h);
            }
        }
        $stored = ReportInput::forRows(self::REPORT, $keys);
        $this->people = LinePeople::for($rows->pluck('line')->unique('id'));
        $blocks = $rows->map(fn ($r) => $this->block($day, $r, $slots, $stored, $products))->all();

        return ['date' => $date, 'slots' => $slots, 'blocks' => $blocks];
    }

    /**
     * Valid typed cells for the day, from the posted form: [row_key => [field => value]]
     * and the errors. Only the day's lines / line × PO / hours are accepted.
     */
    public function clean(Carbon $date, array $hours): array
    {
        $day = $date->toDateString();
        $built = $this->build($date);
        $validLines = [];
        $validHours = [];
        foreach ($built['blocks'] as $b) {
            $validLines[$b['line']->id] = $b['line']->code ?: $b['line']->name;
            $validHours[$b['line']->id . '|' . $b['po_id']] = $validLines[$b['line']->id];
        }

        $errors = [];
        $clean = [];
        $slots = self::slots();
        foreach ($hours as $linePo => $byHour) {
            if (! isset($validHours[$linePo]) || ! is_array($byHour)) {
                continue;
            }
            [$lineId, $poId] = array_map('intval', explode('|', $linePo));
            foreach ($byHour as $h => $fields) {
                if (! isset($slots[(int) $h]) || ! is_array($fields)) {
                    continue;
                }
                $where = $validHours[$linePo] . ', ' . $slots[(int) $h]['label'];
                foreach (self::HOUR_FIELDS as $field => [$label, $rule]) {
                    if (! array_key_exists($field, $fields)) {
                        continue;
                    }
                    $v = trim((string) $fields[$field]);
                    if ($v !== '' && $rule === 'integer' && (! ctype_digit($v) || (int) $v > 100000)) {
                        $errors[] = "{$where} — {$label}: enter whole minutes (0 or more).";
                        continue;
                    }
                    if ($v !== '' && $rule === 'numeric' && (! is_numeric($v) || (float) $v < 0 || (float) $v > 999)) {
                        $errors[] = "{$where} — {$label}: enter a number (0–999).";
                        continue;
                    }
                    if ($rule === 'text' && mb_strlen($v) > 255) {
                        $errors[] = "{$where} — {$label}: at most 255 characters.";
                        continue;
                    }
                    $clean[self::hourKey($day, $lineId, $poId, (int) $h)][$field] = $v;
                }
            }
        }

        return [$errors, $clean];
    }

    private function block(string $day, array $r, array $slots, array $stored, Collection $products): array
    {
        $line = $r['line'];
        $po = $r['po'] ?? null;
        $poId = (int) ($po->id ?? 0);
        $idle = (bool) ($r['idle'] ?? false);
        $hourlyTarget = ! $idle && $r['working_hours'] > 0 && $r['target'] > 0 ? (int) round($r['target'] / $r['working_hours']) : null;

        $targets = $outputs = $cells = [];
        $layout = $idle ? [] : ($r['layout'] ?? []);
        foreach ($slots as $h => $slot) {
            $outputs[$h] = ! $idle && isset($r['hours'][$h]) ? (int) $r['hours'][$h]['out'] : null;
            // A layout hour has no target (Layout Running, never below target).
            $targets[$h] = $hourlyTarget !== null && ! in_array($h, $layout, true) && (! $slot['ot'] || $outputs[$h] !== null) ? $hourlyTarget : null;
            $cells[$h] = $stored[self::hourKey($day, $line->id, $poId, $h)] ?? [];
        }
        $fig = self::markLayout(self::figures($slots, $targets, $outputs, $cells), $layout);

        return [
            'line' => $line,
            'po' => $po,
            'po_id' => $poId,
            'idle' => $idle,
            'buyer' => $po->order->buyer->name ?? null,
            'style' => $po->style->style_no ?? null,
            'color' => $po->color->name ?? null,
            'order_qty' => $po ? (int) $po->po_qty : null,
            'product' => $po ? ($products[$po->style_id] ?? null) : null,
            'po_no' => $po->po_no ?? null,
            'order_no' => $po->order->order_no ?? null,
            'operators' => $idle ? null : ($r['operators'] ?: null),
            'helpers' => $idle ? null : ($r['helpers'] ?: null),
            'input_date' => $idle ? null : $r['input_start'],
            'hourly_target' => $hourlyTarget,
            // Line Setup
            'line_chief' => $this->people[$line->id]['line_chief']['name'] ?? $line->line_chief,
            'supervisor' => $this->people[$line->id]['supervisor']['name'] ?? $line->supervisor,
            'people' => $this->people[$line->id] ?? [],
            'line_recovery' => $line->recovery_action,
            'line_owner_due' => $line->owner_due,
        ] + $fig;
    }

    /**
     * Hour rows + totals from per-hour target / output, following the Excel formulas in the
     * class doc (running COUNT / SUM of columns C target, D output, E hour gap).
     * $targets / $outputs / $cells are keyed by hour; null = empty cell.
     */
    private static function figures(array $slots, array $targets, array $outputs, array $cells): array
    {
        $countC = $countD = $countE = 0;
        $sumC = $sumD = 0;
        $hours = [];
        foreach ($slots as $h => $slot) {
            $target = $targets[$h] ?? null;
            $output = $outputs[$h] ?? null;
            if ($target !== null) {
                $countC++;
                $sumC += $target;
            }
            if ($output !== null) {
                $countD++;
                $sumD += $output;
            }
            $both = $target !== null && $output !== null;
            $any = $target !== null || $output !== null;
            $gap = $both ? $output - $target : null;
            if ($gap !== null) {
                $countE++;
            }
            $cumTarget = $countC === 0 || ! $any ? null : $sumC;
            $cumOutput = $countD === 0 || ! $any ? null : $sumD;
            // An hour without output earlier (e.g. 8-9 not written) no longer blanks the rest of the day.
            $cumGap = $both ? $cumOutput - $cumTarget : null;

            $hours[$h] = $slot + [
                'hour' => $h,
                'target' => $target,
                'output' => $output,
                'gap' => $gap,
                'cum_target' => $cumTarget,
                'cum_output' => $cumOutput,
                'cum_gap' => $cumGap,
                'cells' => $cells[$h] ?? [],
            ];
        }

        $totalTarget = $countC > 0 ? $sumC : null;
        $totalOutput = $countD > 0 ? $sumD : null;

        return [
            'hours' => $hours,
            'total_target' => $totalTarget,
            'total_output' => $totalOutput,
            'total_gap' => $countE === 0 || $countE !== $countC || $countE !== $countD ? null : $totalOutput - $totalTarget,
            'achievement' => $totalTarget ? round(($totalOutput ?? 0) / $totalTarget * 100, 1) : null,
        ];
    }

    /** Flags the hours ticked Layout on the Hourly Output (shown as Layout Running). */
    private static function markLayout(array $fig, array $layout): array
    {
        foreach ($fig['hours'] as $h => $row) {
            $fig['hours'][$h]['layout'] = in_array($h, $layout, true);
        }

        return $fig;
    }

    /**
     * Full-screen TV board: one panel per line. A line running several POs (styles / colours)
     * the same day has its blocks merged hour by hour — the line's target (the highest hourly
     * target of its POs: one line, one capacity — not added up), the POs' output added up, then
     * gaps and cumulative figures worked out again the Excel way — and the header lists every
     * buyer / PO / style / colour on it. The sheet itself keeps one block per line × PO.
     */
    public function tvBlocks(array $blocks, array $slots): array
    {
        $out = [];
        foreach (collect($blocks)->groupBy(fn ($b) => $b['line']->id) as $group) {
            if ($group->count() === 1) {
                $one = $group->first();
                $out[] = $one + ['layout_now' => self::layoutNow($one['hours'], fn ($h) => ($one['hours'][$h]['layout'] ?? false) ? [$one['style']] : [])];
                continue;
            }
            $running = $group->reject(fn ($b) => $b['idle']);
            $list = fn (string $k) => $running->pluck($k)->filter(fn ($v) => filled($v))->unique()->implode(', ') ?: null;

            $targets = $outputs = $cells = [];
            foreach (array_keys($slots) as $h) {
                $t = $running->map(fn ($b) => $b['hours'][$h]['target'])->filter(fn ($v) => $v !== null);
                $o = $running->map(fn ($b) => $b['hours'][$h]['output'])->filter(fn ($v) => $v !== null);
                $targets[$h] = $t->isEmpty() ? null : (int) $t->max(); // line-wise: the biggest PO target, not the sum
                $outputs[$h] = $o->isEmpty() ? null : (int) $o->sum();

                // Typed cells of each PO: lost minutes add up, efficiency is their average, notes are joined.
                $typed = $running->map(fn ($b) => $b['hours'][$h]['cells']);
                $lost = $typed->pluck('lost_min')->filter(fn ($v) => filled($v));
                $eff = $typed->pluck('efficiency')->filter(fn ($v) => filled($v));
                $cells[$h] = array_filter([
                    'lost_min' => $lost->isEmpty() ? null : (string) $lost->sum(),
                    'efficiency' => $eff->isEmpty() ? null : (string) round($eff->avg(), 1),
                    'recovery' => $typed->pluck('recovery')->filter(fn ($v) => filled($v))->unique()->implode(' · ') ?: null,
                    'owner_due' => $typed->pluck('owner_due')->filter(fn ($v) => filled($v))->unique()->implode(' · ') ?: null,
                ], fn ($v) => $v !== null);
            }

            $first = $group->first();
            $block = [
                'line' => $first['line'],
                'po' => null,
                'po_id' => 0,
                'idle' => $running->isEmpty(),
                'buyer' => $list('buyer'),
                'style' => $list('style'),
                'color' => $list('color'),
                'order_qty' => $running->isEmpty() ? null : (int) $running->sum('order_qty'),
                'product' => $list('product'),
                'po_no' => $list('po_no'),
                'order_no' => $list('order_no'),
                // The same line team works every PO of the day — not added twice.
                'operators' => $running->max('operators'),
                'helpers' => $running->max('helpers'),
                'input_date' => $running->pluck('input_date')->filter()->min(),
                'hourly_target' => null,
                'line_chief' => $first['line_chief'],
                'supervisor' => $first['supervisor'],
                'people' => $first['people'] ?? [],
                'line_recovery' => $first['line_recovery'],
                'line_owner_due' => $first['line_owner_due'],
                'po_count' => $running->count(),
            ] + self::markLayout(self::figures($slots, $targets, $outputs, $cells),
                // An hour any of the line's POs was laid out in.
                collect(array_keys($slots))->filter(fn ($h) => $running->contains(fn ($b) => $b['hours'][$h]['layout'] ?? false))->values()->all());
            // Which style(s) were laid out in that hour (the TV's "(Layout)" tooltip).
            foreach ($block['hours'] as $h => $row) {
                $block['hours'][$h]['layout_styles'] = ($row['layout'] ?? false)
                    ? $running->filter(fn ($b) => $b['hours'][$h]['layout'] ?? false)->pluck('style')->filter()->unique()->implode(', ')
                    : '';
            }
            $block['layout_now'] = self::layoutNow($block['hours'],
                fn ($h) => $running->filter(fn ($b) => $b['hours'][$h]['layout'] ?? false)->pluck('style')->all());
            $out[] = $block;
        }

        return $out;
    }

    /**
     * The style(s) in layout now — at the line's latest hour that has an entry (output or a Layout tick).
     * A style whose layout is over (output entered since) is no longer listed.
     *
     * @param  callable(int): array  $stylesAt
     * @return array<int, string>
     */
    private static function layoutNow(array $hours, callable $stylesAt): array
    {
        $latest = collect($hours)->filter(fn ($r) => $r['output'] !== null || ($r['layout'] ?? false))->keys()->max();

        return $latest === null ? [] : array_values(array_unique(array_filter($stylesAt($latest))));
    }
}
