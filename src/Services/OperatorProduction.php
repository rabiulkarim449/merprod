<?php

namespace ME\MerchandisingSfl\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use ME\MerchandisingSfl\Models\Line;
use ME\MerchandisingSfl\Models\Production\NewOperator;
use ME\MerchandisingSfl\Models\Production\OperatorOutput;
use ME\MerchandisingSfl\Models\ReportInput;

/**
 * Operator Production — piece count per operator (HR employee) per day.
 *
 * - Target and position are typed by IE once and carried to the next days until changed:
 *   a day without its own row shows the operator's latest earlier row.
 * - Production (column `output`) is a day total, or hour by hour (then the total is their sum).
 * - Alter = the day's altered pieces (one figure a day); they are not counted as achieved.
 * - Achievement % = (production − alter) ÷ target × 100; the zone (Green / Yellow / Red) follows the settings.
 * - The full-screen slideshow shows one card per operator for the settings' day (yesterday by default).
 * - Operator key = hr_employees.id, or −msfl_prod_new_operators.id for someone not in HR yet (ID "New").
 *   A row's operator can be changed (⇄): the new one keeps the row from that day on, until changed again.
 */
class OperatorProduction
{
    public const REPORT = 'operator_production';

    public const SETTINGS_ROW = '_settings';

    public const DEFAULTS = [
        'top_n' => 10,          // how many cards in the slideshow
        'order' => 'best',      // best = highest % first · worst = lowest first
        'seconds' => 8,         // each slide stays this long
        'per_slide' => 1,       // cards side by side on one slide (1–4)
        'day' => 'yesterday',   // yesterday (last day with entries before today) · today
        'green' => 85,          // % from which an operator is in the Green zone (85% and above)
        'yellow' => 70,         // % from which Yellow (70% up to below 85%; below 70% = Red)
        'line_id' => '',        // slideshow: one line only ('' = all)
        'zone' => '',           // slideshow: one zone only ('' = all)
    ];

    public const ZONES = ['green' => 'Green Zone', 'yellow' => 'Yellow Zone', 'red' => 'Red Zone'];

    public function settings(): array
    {
        $saved = ReportInput::forRows(self::REPORT, [self::SETTINGS_ROW])[self::SETTINGS_ROW] ?? [];

        // Order / day / line / zone are fixed (best first, yesterday, all); only these are set on the Settings form.
        $s = array_merge(self::DEFAULTS, array_intersect_key($saved, array_flip(['top_n', 'seconds', 'per_slide', 'green', 'yellow'])));
        foreach (['top_n', 'seconds', 'per_slide', 'green', 'yellow'] as $k) {
            $s[$k] = (int) $s[$k];
        }

        return $s;
    }

    /** Validated settings (from the Settings form) → saved; fields left out keep their saved value. */
    public function saveSettings(array $in): void
    {
        $in += $this->settings();
        $clean = [
            'per_slide' => max(1, min(4, (int) ($in['per_slide'] ?? 1))),
            'top_n' => max(1, min(200, (int) ($in['top_n'] ?? self::DEFAULTS['top_n']))),
            'order' => ($in['order'] ?? '') === 'worst' ? 'worst' : 'best',
            'seconds' => max(3, min(120, (int) ($in['seconds'] ?? self::DEFAULTS['seconds']))),
            'day' => ($in['day'] ?? '') === 'today' ? 'today' : 'yesterday',
            'green' => max(1, min(500, (int) ($in['green'] ?? self::DEFAULTS['green']))),
            'yellow' => max(0, min(500, (int) ($in['yellow'] ?? self::DEFAULTS['yellow']))),
            'line_id' => (string) (int) ($in['line_id'] ?? 0) ?: '',
            'zone' => isset(self::ZONES[$in['zone'] ?? '']) ? $in['zone'] : '',
        ];
        $clean['yellow'] = min($clean['yellow'], $clean['green']);
        foreach ($clean as $field => $value) {
            ReportInput::put(self::REPORT, self::SETTINGS_ROW, $field, (string) $value === '' ? null : (string) $value);
        }
    }

    public static function pct(?int $target, int $output): ?float
    {
        return $target ? round($output / $target * 100, 1) : null;
    }

    public static function zone(?float $pct, array $settings): ?string
    {
        if ($pct === null) {
            return null;
        }

        return $pct >= $settings['green'] ? 'green' : ($pct >= $settings['yellow'] ? 'yellow' : 'red');
    }

    /** Working hours of the entry grid (the sewing hours without the break). */
    public static function hours(): array
    {
        $break = ProductionFlow::breakHour();

        return array_filter(ProductionFlow::hourSlots(), fn ($h) => $h !== $break, ARRAY_FILTER_USE_KEY);
    }

    // ---------------------------------------------------------------- entry

    /**
     * Entry grid of one day — one line, or all lines ($line null).
     * One line: its operators (HR Floor / Line), anyone entered on it that day or last time, plus $extraIds.
     * All lines: anyone entered (or set up) in the last 60 days, plus $extraIds added with "Add operator".
     * Each row: the day's saved figures, or the latest earlier target / position / line (carried forward).
     */
    public function entryRows(Carbon $date, ?Line $line, array $extraIds = []): Collection
    {
        $ids = collect();
        $recent = OperatorOutput::query()->whereDate('entry_date', '<=', $date)->whereDate('entry_date', '>=', $date->copy()->subDays(60))
            ->selectRaw('employee_id, MAX(entry_date) d')->groupBy('employee_id')->get();
        if ($line) {
            if ($line->hr_floor_line_id) {
                $ids = $ids->merge(DB::table('hr_employees')->where('floor_line_id', $line->hr_floor_line_id)->where('status', 1)->pluck('id'));
            }
            $ids = $ids->merge(OperatorOutput::query()->where('line_id', $line->id)->whereDate('entry_date', $date)->pluck('employee_id'));
            // Last time they were entered, it was on this line (added by hand once → stays on the list).
            if ($recent->isNotEmpty()) {
                $ids = $ids->merge(OperatorOutput::query()->where('line_id', $line->id)
                    ->where(function ($q) use ($recent) {
                        foreach ($recent as $r) {
                            $q->orWhere(fn ($w) => $w->where('employee_id', $r->employee_id)->whereDate('entry_date', $r->d));
                        }
                    })->pluck('employee_id'));
            }
        } else {
            $ids = $ids->merge($recent->pluck('employee_id'));
        }
        // Taken off the list (× on the Entry page): their latest row is a "removed" mark.
        if ($recent->isNotEmpty()) {
            $gone = OperatorOutput::query()->where('removed', true)->where(function ($q) use ($recent) {
                foreach ($recent as $r) {
                    $q->orWhere(fn ($w) => $w->where('employee_id', $r->employee_id)->whereDate('entry_date', $r->d));
                }
            })->pluck('employee_id')->map(fn ($id) => (int) $id);
            $ids = $ids->map(fn ($id) => (int) $id)->diff($gone);
        }
        $listed = $ids->map(fn ($id) => (int) $id)->flip();
        $ids = $ids->merge(array_map('intval', $extraIds))->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        // Employees deleted from HR since come too (ID "New", their old name): ⇄ puts the right person on their days.
        $employees = $this->employees($ids->all(), true);
        $today = OperatorOutput::query()->with('line.floorLine')->where('removed', false)->whereDate('entry_date', $date)->whereIn('employee_id', $ids)->get()->keyBy('employee_id');
        $carry = $this->carried($date, $ids->all());
        $hrLines = Line::query()->whereNotNull('hr_floor_line_id')->pluck('id', 'hr_floor_line_id');

        return $employees->map(function ($e) use ($today, $carry, $line, $hrLines, $listed) {
            $row = $today->get($e['id']);
            $prev = $carry[$e['id']] ?? null;

            return $e + [
                'saved' => $row && $row->output !== null,
                'other_line' => $line && $row && $row->line_id && (int) $row->line_id !== (int) $line->id ? ($row->line?->name) : null,
                // All lines: the row's line — saved, last time, or the HR Floor / Line.
                'line_id' => $row?->line_id ?? $prev['line_id'] ?? ($e['floor_line'] ? ($hrLines[$e['floor_line']] ?? null) : null),
                'position' => $row?->position ?? $prev['position'] ?? null,
                'target' => $row?->target ?? $prev['target'] ?? null,
                'output' => $row?->output,
                'alter' => $row?->alter_qty,
                'hourly' => $row?->hourly ?? [],
                'carried' => ! $row && $prev,
                // Only on the page because it was just added (not saved yet): × simply drops it.
                'fresh' => ! $row && ! $listed->has((int) $e['id']),
            ];
        })->sortBy([['saved', 'desc'], ['code_sort', 'asc']])->values();
    }

    /** employee_id => [position, target, line_id] of the latest row before $date (carried forward). */
    public function carried(Carbon $date, array $employeeIds): array
    {
        if (! $employeeIds) {
            return [];
        }
        $out = [];
        foreach (array_chunk($employeeIds, 500) as $chunk) {
            $latest = OperatorOutput::query()->whereIn('employee_id', $chunk)->whereDate('entry_date', '<', $date)
                ->selectRaw('employee_id, MAX(entry_date) d')->groupBy('employee_id')->pluck('d', 'employee_id');
            if ($latest->isEmpty()) {
                continue;
            }
            OperatorOutput::query()->where(function ($q) use ($latest) {
                foreach ($latest as $emp => $d) {
                    $q->orWhere(fn ($w) => $w->where('employee_id', $emp)->whereDate('entry_date', $d));
                }
            })->get(['employee_id', 'position', 'target', 'line_id', 'removed'])->each(function ($r) use (&$out) {
                if (! $r->removed) {
                    $out[$r->employee_id] = ['position' => $r->position, 'target' => $r->target, 'line_id' => $r->line_id];
                }
            });
        }

        return $out;
    }

    /**
     * Save the entry grid of one day. $rows = employee_id => [position, target, output (production), alter, hourly[h], line_id (all lines)].
     * $line = the page's line, or null (all lines: each row brings its own line_id).
     * A row without output keeps only a changed line / position / target (for the next days, not production);
     * clearing a saved output removes the day's row. Returns [added, changed, removed, errors].
     */
    public function save(Carbon $date, ?Line $line, array $rows, bool $canEdit, bool $canDelete): array
    {
        $lineIds = Line::query()->pluck('id')->map(fn ($id) => (int) $id)->flip();
        $hours = array_keys(self::hours());
        $ids = array_map('intval', array_keys($rows));
        $valid = DB::table('hr_employees')->whereIn('id', $ids ?: [0])->pluck('id')->map(fn ($id) => (int) $id)
            ->merge(NewOperator::query()->whereNull('linked_employee_id')->whereIn('id', array_map(fn ($k) => -$k, array_filter($ids, fn ($k) => $k < 0)) ?: [0])->pluck('id')->map(fn ($id) => -(int) $id))
            // Deleted from HR since, with days entered: still saved / changed with ⇄.
            ->merge(OperatorOutput::query()->whereIn('employee_id', array_filter($ids, fn ($k) => $k > 0) ?: [0])
                ->whereNotIn('employee_id', DB::table('hr_employees')->select('id'))->distinct()->pluck('employee_id')->map(fn ($id) => (int) $id))
            ->flip();
        $existing = OperatorOutput::query()->whereDate('entry_date', $date)->whereIn('employee_id', $ids ?: [0])->get()->keyBy('employee_id');
        $codes = DB::table('hr_employees')->whereIn('id', $ids ?: [0])->pluck('employee_id', 'id')->all()
            + NewOperator::query()->whereIn('id', array_map(fn ($k) => -$k, array_filter($ids, fn ($k) => $k < 0)) ?: [0])->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [-$id => 'New ' . $n])->all();
        $floor = DB::table('hr_employees')->whereIn('id', $ids ?: [0])->whereNotNull('floor_line_id')->pluck('floor_line_id', 'id');
        $hrLines = Line::query()->whereNotNull('hr_floor_line_id')->pluck('id', 'hr_floor_line_id');
        $carry = $this->carried($date, $ids);
        $added = $changed = $removed = 0;
        $errors = [];
        $plan = [];

        foreach ($rows as $empId => $in) {
            $empId = (int) $empId;
            if (! $valid->has($empId) || ! is_array($in)) {
                continue;
            }
            $label = 'ID ' . ($codes[$empId] ?? $empId) . ': ';
            $row = $existing->get($empId);
            $marker = $row && $row->removed ? $row : null; // taken off earlier today
            if ($marker) {
                $row = null;
            }

            // × on the Entry page: off the list from this day (until added again).
            // ⇄ Change: the same, the row (and the day's figures) going to the operator picked instead.
            if (! empty($in['remove'])) {
                $swap = ! empty($in['swap']);
                if ($row && $row->output !== null && ! ($swap ? $canEdit : $canDelete)) {
                    $errors[] = $label . ($swap ? 'changing the operator of a saved row needs the Edit permission.' : 'removing an operator with a saved output needs the Delete permission.');
                    continue;
                }
                $onHrLine = $line && ($floor[$empId] ?? null) && (int) ($hrLines[$floor[$empId]] ?? 0) === (int) $line->id;
                $off = ['line_id' => null, 'position' => null, 'target' => null, 'output' => null, 'alter_qty' => null, 'hourly' => null, 'removed' => true];
                if (isset($carry[$empId]) || $onHrLine) {
                    if (! $marker) {
                        $plan[] = $row ? ['off', $row, $off] : ['offNew', $empId, $off];
                    }
                } elseif ($row) {
                    $plan[] = ['delete', $row];
                }
                continue;
            }
            $hourly = [];
            foreach ((array) ($in['hourly'] ?? []) as $h => $v) {
                if (in_array((int) $h, $hours, true) && trim((string) $v) !== '') {
                    if (! ctype_digit(trim((string) $v))) {
                        $errors[] = $label . 'hourly pieces must be whole numbers.';
                        continue 2;
                    }
                    $hourly[(int) $h] = (int) $v;
                }
            }
            $outRaw = trim((string) ($in['output'] ?? ''));
            $tgtRaw = trim((string) ($in['target'] ?? ''));
            $altRaw = trim((string) ($in['alter'] ?? ''));
            foreach (['production' => $outRaw, 'target' => $tgtRaw, 'alter' => $altRaw] as $f => $v) {
                if ($v !== '' && ! ctype_digit($v)) {
                    $errors[] = $label . "{$f} must be a whole number.";
                    continue 2;
                }
            }
            $output = $hourly ? array_sum($hourly) : ($outRaw === '' ? null : (int) $outRaw);
            $lineId = $line ? $line->id : ((int) ($in['line_id'] ?? 0) ?: null);
            if ($lineId !== null && ! $lineIds->has($lineId)) {
                $lineId = null;
            }
            $position = mb_substr(trim((string) ($in['position'] ?? '')), 0, 150) ?: null;
            $target = $tgtRaw === '' ? null : min((int) $tgtRaw, 4294967295);
            $alter = $altRaw === '' ? null : min((int) $altRaw, 4294967295);

            if ($output !== null && $alter !== null && $alter > $output) {
                $errors[] = $label . 'Alter cannot be more than the Production.';
                continue;
            }
            if ($output === null && $alter !== null) {
                $errors[] = $label . 'Alter needs the Production of the day.';
                continue;
            }
            if ($output === null) {
                if ($row && $row->output !== null) {
                    // A saved output cleared → the day's row goes (the last earlier one is carried again).
                    if (! $canDelete) {
                        $errors[] = $label . 'clearing a saved output needs the Delete permission.';
                        continue;
                    }
                    $plan[] = ['delete', $row];
                    continue;
                }
                // No output: only line / position / target, kept for the next days (not production).
                // Saved only when changed from what the page showed.
                $prev = $carry[$empId] ?? [];
                $shown = $row
                    ? ['line_id' => $row->line_id ? (int) $row->line_id : null, 'position' => $row->position, 'target' => $row->target]
                    : ['line_id' => $line ? (int) $line->id : (($prev['line_id'] ?? null) ? (int) $prev['line_id'] : (($floor[$empId] ?? null) ? ($hrLines[$floor[$empId]] ?? null) : null)),
                        'position' => $prev['position'] ?? null, 'target' => isset($prev['target']) ? (int) $prev['target'] : null];
                $setup = ['line_id' => $lineId, 'position' => $position, 'target' => $target];
                if ($setup == $shown) {
                    continue;
                }
                $plan[] = $row ? ['update', $row, $setup + ['output' => null, 'alter_qty' => null, 'hourly' => null]]
                    : ($marker ? ['update', $marker, $setup + ['output' => null, 'alter_qty' => null, 'hourly' => null, 'removed' => false]] : ['create', $empId, $setup + ['output' => null, 'alter_qty' => null, 'hourly' => null]]);
                continue;
            }

            if ($lineId === null) {
                $errors[] = $label . 'pick the line.';
                continue;
            }
            $data = [
                'line_id' => $lineId,
                'position' => $position,
                'target' => $target,
                'output' => $output,
                'alter_qty' => $alter,
                'hourly' => $hourly ?: null,
            ];
            if ($row) {
                $before = ['line_id' => (int) $row->line_id, 'position' => $row->position, 'target' => $row->target, 'output' => $row->output === null ? null : (int) $row->output, 'alter_qty' => $row->alter_qty === null ? null : (int) $row->alter_qty, 'hourly' => $row->hourly ?: null];
                if ($before == $data) {
                    continue;
                }
                if ($row->output !== null && ! $canEdit) {
                    $errors[] = $label . 'changing a saved row needs the Edit permission.';
                    continue;
                }
                $plan[] = ['update', $row, $data];
            } else {
                $plan[] = $marker ? ['update', $marker, $data + ['removed' => false]] : ['create', $empId, $data];
            }
        }

        if ($errors) {
            return [0, 0, 0, $errors];
        }

        DB::transaction(function () use ($plan, $date, &$added, &$changed, &$removed) {
            foreach ($plan as $step) {
                if ($step[0] === 'delete') {
                    $step[1]->delete();
                    $removed++;
                } elseif ($step[0] === 'off') {
                    $step[1]->update($step[2] + ['updated_by' => auth()->id()]);
                    $removed++;
                } elseif ($step[0] === 'offNew') {
                    OperatorOutput::create($step[2] + ['entry_date' => $date->toDateString(), 'employee_id' => $step[1], 'created_by' => auth()->id()]);
                    $removed++;
                } elseif ($step[0] === 'update') {
                    $step[1]->update($step[2] + ['updated_by' => auth()->id()]);
                    $changed++;
                } else {
                    OperatorOutput::create($step[2] + ['entry_date' => $date->toDateString(), 'employee_id' => $step[1], 'created_by' => auth()->id()]);
                    $added++;
                }
            }
        });

        return [$added, $changed, $removed, []];
    }

    // ---------------------------------------------------------------- report

    /**
     * One row per operator over $from … $to: target, production (output) and alter added up over the days entered,
     * achievement % and zone. Latest position / line of the range.
     */
    public function report(Carbon $from, Carbon $to, ?int $lineId = null, ?string $zone = null, ?array $settings = null): Collection
    {
        $settings ??= $this->settings();
        $rows = OperatorOutput::query()->with('line.floorLine')->whereNotNull('output')
            ->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)
            ->when($lineId, fn ($q) => $q->where('line_id', $lineId))
            ->orderBy('entry_date')->get()->groupBy('employee_id');
        if ($rows->isEmpty()) {
            return collect();
        }
        $employees = $this->employees($rows->keys()->all(), true)->keyBy('id');

        return $rows->map(function (Collection $days, $empId) use ($employees, $settings) {
            $last = $days->last();
            $target = $days->whereNotNull('target')->sum('target');
            $withTarget = $days->whereNotNull('target');
            // Good pieces = production − alter (altered pieces are not counted as achieved).
            $outputOnTarget = max(0, (int) $withTarget->sum('output') - (int) $withTarget->sum('alter_qty'));
            $output = (int) $days->sum('output');
            $pct = $target ? self::pct((int) $target, $outputOnTarget) : null;
            $e = $employees->get($empId) ?? ['id' => (int) $empId, 'code' => '#' . $empId, 'code_sort' => '', 'name' => '—', 'designation' => null, 'photo' => null, 'floor_line' => null];

            return $e + [
                'line' => $last->line?->code ?: $last->line?->name,
                'line_id' => $last->line_id,
                'position' => $last->position ?: $e['designation'],
                'days' => $days->count(),
                'target' => $target ?: null,
                'output' => $output,
                'alter' => (int) $days->sum('alter_qty'),
                'good' => $target ? $outputOnTarget : 0, // production − alter, days with a target (for the totals)
                'pct' => $pct,
                'zone' => self::zone($pct, $settings),
                'hourly' => $days->count() === 1 ? ($last->hourly ?: []) : [],
            ];
        })->filter(fn ($r) => ! $zone || $r['zone'] === $zone)
            ->sortBy([['line', 'asc'], ['code_sort', 'asc']])->values();
    }

    /**
     * One operator's days over $from … $to — only the days worked (with Production), each with its own
     * line / process / target / production / alter / % / zone, and the total of the period.
     * Returns [rows, total]; total % counts the days with a target, like the report.
     */
    public function history(int $key, Carbon $from, Carbon $to, ?array $settings = null): array
    {
        $settings ??= $this->settings();
        $days = OperatorOutput::query()->with('line')->where('employee_id', $key)->where('removed', false)->whereNotNull('output')
            ->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)->orderBy('entry_date')->get();
        $rows = $days->map(function (OperatorOutput $d) use ($settings) {
            $alter = (int) $d->alter_qty;
            $pct = $d->target ? self::pct((int) $d->target, max(0, (int) $d->output - $alter)) : null;

            return [
                'date' => $d->entry_date,
                'line' => $d->line?->code ?: $d->line?->name,
                'position' => $d->position,
                'target' => $d->target,
                'output' => (int) $d->output,
                'alter' => $alter,
                'pct' => $pct,
                'zone' => self::zone($pct, $settings),
            ];
        })->values();
        $withTarget = $rows->filter(fn ($r) => $r['target']);
        $target = (int) $withTarget->sum('target');
        $pct = $target ? self::pct($target, max(0, (int) $withTarget->sum('output') - (int) $withTarget->sum('alter'))) : null;

        return [$rows, [
            'days' => $rows->count(),
            'target' => $target ?: null,
            'output' => (int) $rows->sum('output'),
            'alter' => (int) $rows->sum('alter'),
            'pct' => $pct,
            'zone' => self::zone($pct, $settings),
        ]];
    }

    /** The day the slideshow shows: today, or the last day with entries before today. */
    public function slideDay(array $settings): ?Carbon
    {
        if ($settings['day'] === 'today') {
            return today();
        }
        // The last working day before today; nothing before today yet → today's figures.
        $d = OperatorOutput::query()->whereNotNull('output')->whereDate('entry_date', '<', today())->max('entry_date')
            ?? OperatorOutput::query()->whereNotNull('output')->whereDate('entry_date', today())->max('entry_date');

        return $d ? Carbon::parse($d)->startOfDay() : null;
    }

    /** Slideshow cards: the settings' day, line and zone, best (or worst) first, top N; operators with a target only. */
    public function slides(array $settings): array
    {
        $day = $this->slideDay($settings);
        if (! $day) {
            return [null, collect()];
        }
        $rows = $this->report($day, $day, (int) $settings['line_id'] ?: null, $settings['zone'] ?: null, $settings)
            ->filter(fn ($r) => $r['pct'] !== null);
        $rows = $settings['order'] === 'worst'
            ? $rows->sortBy([['pct', 'asc'], ['output', 'asc']])
            : $rows->sortBy([['pct', 'desc'], ['output', 'desc']]);

        return [$day, $rows->take($settings['top_n'])->values()];
    }

    // ---------------------------------------------------------------- employees

    /**
     * Operators as plain arrays: id (key), code (card ID), name, designation, photo URL (null = none), is_new.
     * Negative ids are operators not in HR yet: code "New".
     * $withDeleted (report / operator page): an employee deleted from HR since shows like one not in HR — ID "New"
     * and the name they had (Data Change Log), so the days they worked still show who it was. Not on the Entry page.
     */
    public function employees(array $ids, bool $withDeleted = false): Collection
    {
        $all = $ids;
        $ids = array_map('intval', $ids);
        $newIds = array_map(fn ($k) => -$k, array_filter($ids, fn ($k) => $k < 0));
        $ids = array_filter($ids, fn ($k) => $k > 0);
        $new = $newIds ? NewOperator::query()->whereIn('id', $newIds)->get()->toBase()->map(fn ($n) => [
            'id' => $n->key(),
            'code' => 'New',
            'code_sort' => 'zzzz' . mb_strtolower($n->name),
            'name' => (string) $n->name,
            'designation' => null,
            'floor_line' => null,
            'photo' => null,
            'is_new' => true,
        ]) : collect();
        if (! $ids) {
            return $new->values();
        }
        $rows = collect();
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
            $rows = $rows->merge(DB::table('hr_employees as e')
                ->leftJoin('hr_designations as d', 'd.id', '=', 'e.designation_id')
                ->whereIn('e.id', $chunk)
                ->get(['e.id', 'e.employee_id', 'e.name', 'e.floor_line_id', 'd.name as designation']));
        }
        $photos = $this->photos($rows->pluck('id')->all());

        return $rows->map(fn ($e) => [
            'id' => (int) $e->id,
            'code' => (string) $e->employee_id,
            'code_sort' => str_pad((string) $e->employee_id, 20, '0', STR_PAD_LEFT),
            'name' => (string) $e->name,
            'designation' => $e->designation,
            'floor_line' => $e->floor_line_id,
            'photo' => $photos[$e->id] ?? null,
            'is_new' => false,
        ])->merge($new)->values()
            ->when($withDeleted, fn ($found) => $found->merge($this->deletedEmployees(array_diff(array_filter(array_map('intval', $all), fn ($k) => $k > 0), $found->pluck('id')->all()))))
            ->values();
    }

    /**
     * HR employees deleted since (not in hr_employees): shown like an operator not in HR — ID "New" — with the
     * name they had, from their last "delete" line in the Data Change Log (activity_logs); "—" when there is none.
     */
    private function deletedEmployees(array $ids): Collection
    {
        if (! $ids) {
            return collect();
        }
        $old = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('activity_logs')) {
            DB::table('activity_logs')->where('event', 'delete')->where('loggable_type', 'like', '%\\\\HrEmployee')
                ->whereIn('loggable_id', array_values($ids))->orderBy('id')->get(['loggable_id', 'data'])
                ->each(function ($l) use (&$old) {
                    $data = (array) (json_decode((string) $l->data, true)['old'] ?? []);
                    if ($data) {
                        $old[(int) $l->loggable_id] = $data; // the latest delete wins
                    }
                });
        }

        return collect(array_values($ids))->map(function ($id) use ($old) {
            $name = (string) ($old[$id]['name'] ?? '') ?: '—';

            return [
                'id' => (int) $id,
                'code' => 'New',
                'code_sort' => 'zzzz' . mb_strtolower($name),
                'name' => $name,
                'designation' => null,
                'floor_line' => null,
                'photo' => null,
                'is_new' => true,
                'deleted' => true,
            ];
        })->values();
    }

    /** employee id => photo URL (HR profile picture). */
    private function photos(array $ids): array
    {
        $fileClass = \App\Models\File::class;
        if (! class_exists($fileClass) || ! $ids) {
            return [];
        }
        $out = [];
        try {
            foreach (array_chunk($ids, 500) as $chunk) {
                $fileClass::query()->where('fileable_type', 'ME\\Hr\\Models\\HrEmployee')->where('use_case', 'profile')
                    ->whereIn('fileable_id', $chunk)->get()
                    ->each(function ($f) use (&$out) {
                        $url = $f->file_url_md ?: $f->file_url;
                        if ($url) {
                            $out[$f->fileable_id] = str_starts_with($url, 'http') || str_starts_with($url, '/') ? $url : asset($url);
                        }
                    });
            }
        } catch (\Throwable) {
            return $out;
        }

        return $out;
    }

    /**
     * Operator search for "Add Row" / ⇄ Change on the Entry page: HR employees whose ID, name or contact contains $q
     * (empty = everyone), optionally one designation, 30 a page; on page 1 also the operators not in HR yet ("New")
     * with that name, and — $q typed — a "+ New: …" choice to add someone not in HR.
     * Each result: id, code, name, contact, designation, last line / process / target.
     */
    public function search(string $q, ?int $designationId = null, int $page = 1, ?Carbon $date = null): array
    {
        $q = trim($q);
        $per = 30;
        $query = DB::table('hr_employees as e')->leftJoin('hr_designations as d', 'd.id', '=', 'e.designation_id')
            ->where('e.status', 1)
            ->when($designationId, fn ($w) => $w->where('e.designation_id', $designationId))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('e.employee_id', 'like', '%' . $q . '%')->orWhere('e.name', 'like', '%' . $q . '%')
                ->orWhere('e.mobile', 'like', '%' . $q . '%')->orWhere('e.personal_contact', 'like', '%' . $q . '%')));
        $rows = $query->orderByRaw('e.employee_id = ? desc', [$q])->orderByRaw('LENGTH(e.employee_id)')->orderBy('e.employee_id')
            ->offset(($page - 1) * $per)->limit($per + 1)
            ->get(['e.id', 'e.employee_id', 'e.name', 'e.mobile', 'e.personal_contact', 'e.floor_line_id', 'd.name as designation']);
        $more = $rows->count() > $per;
        $rows = $rows->take($per)->map(fn ($e) => (object) ['id' => (int) $e->id, 'code' => (string) $e->employee_id, 'name' => (string) $e->name,
            'contact' => $e->mobile ?: $e->personal_contact, 'designation' => $e->designation, 'floor_line_id' => $e->floor_line_id]);
        // Not in HR yet: by name, on the first page (not with a designation filter — they have none).
        $new = $page === 1 && ! $designationId
            ? NewOperator::query()->whereNull('linked_employee_id')->when($q !== '', fn ($w) => $w->where('name', 'like', '%' . $q . '%'))
                ->orderBy('name')->limit(20)->get()->toBase()
                ->map(fn ($n) => (object) ['id' => $n->key(), 'code' => 'New', 'name' => (string) $n->name, 'contact' => null, 'designation' => 'Not in HR yet', 'floor_line_id' => null])
            : collect();
        $rows = $new->merge($rows);
        // "Add Row" on the Entry page fills the row with the operator's last line / process / target.
        $carry = $date ? $this->carried($date, $rows->pluck('id')->all()) : [];
        $hrLines = Line::query()->whereNotNull('hr_floor_line_id')->pluck('id', 'hr_floor_line_id');

        $results = $rows->map(fn ($e) => [
            'id' => $e->id,
            'text' => $e->code . ' — ' . $e->name,
            'code' => $e->code,
            'name' => $e->name,
            'contact' => $e->contact,
            'designation' => $e->designation,
            'is_new' => $e->id < 0,
            'line_id' => ($carry[$e->id]['line_id'] ?? null) ?: ($e->floor_line_id ? ($hrLines[$e->floor_line_id] ?? null) : null),
            'position' => $carry[$e->id]['position'] ?? null,
            'target' => $carry[$e->id]['target'] ?? null,
        ])->values()->all();
        if ($page === 1 && mb_strlen($q) >= 2 && ! ctype_digit($q)) {
            $results[] = ['id' => 'create', 'text' => '+ New: ' . $q, 'create' => mb_substr($q, 0, 150)];
        }

        return ['results' => $results, 'pagination' => ['more' => $more]];
    }

    /** "+ New: …" — an operator not in HR yet; returns the search-result shape (id = −new id). */
    public function createNew(string $name): array
    {
        $n = NewOperator::create(['name' => $name, 'created_by' => auth()->id()]);

        return ['id' => $n->key(), 'text' => 'New — ' . $n->name, 'code' => 'New', 'name' => $n->name, 'designation' => 'Not in HR yet', 'is_new' => true,
            'line_id' => null, 'position' => null, 'target' => null];
    }

    /**
     * "Link to HR": an operator added as "New" now has an HR record — all their days move to the employee.
     * Refused when the employee already has figures on one of those days. Returns an error message or null.
     */
    public function linkToHr(NewOperator $new, int $employeeId): ?string
    {
        $key = $new->key();
        $days = OperatorOutput::query()->where('employee_id', $key)->pluck('entry_date')->map(fn ($d) => Carbon::parse($d)->toDateString());
        $clash = $days->isEmpty() ? collect() : OperatorOutput::query()->where('employee_id', $employeeId)
            ->whereIn(DB::raw('DATE(entry_date)'), $days->all())->get();
        $busy = $clash->filter(fn ($r) => $r->output !== null && ! $r->removed);
        if ($busy->isNotEmpty()) {
            return 'This employee already has production on ' . $busy->map(fn ($r) => $r->entry_date->format('d M Y'))->implode(', ') . ' — fix that day first.';
        }
        DB::transaction(function () use ($new, $key, $employeeId, $clash) {
            // The employee's own rows those days hold only a carried setup / a "removed" mark: the New one's day wins.
            OperatorOutput::query()->whereIn('id', $clash->pluck('id')->all() ?: [0])->delete();
            OperatorOutput::query()->where('employee_id', $key)->update(['employee_id' => $employeeId, 'updated_by' => auth()->id()]);
            $new->update(['linked_employee_id' => $employeeId, 'linked_at' => now(), 'updated_by' => auth()->id()]);
        });

        return null;
    }

    /** Designations for the "Add operator" filter: id => name (those with active employees). */
    public function designations(): array
    {
        return DB::table('hr_designations as d')->join('hr_employees as e', 'e.designation_id', '=', 'd.id')->where('e.status', 1)
            ->groupBy('d.id', 'd.name')->orderBy('d.name')->pluck('d.name', 'd.id')->all();
    }
}
