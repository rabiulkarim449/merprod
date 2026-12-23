<?php

namespace ME\MerchandisingSfl\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use ME\MerchandisingSfl\Models\Bulletin;
use ME\MerchandisingSfl\Models\Line;
use ME\MerchandisingSfl\Models\OrderPo;
use ME\MerchandisingSfl\Models\Production\Entry;
use ME\MerchandisingSfl\Models\Production\SewingPlan;
use ME\MerchandisingSfl\Support\Lookups;

/**
 * Sewing board (Production → Sewing): one row per line × PO for a day —
 * plan (target, hours, SMV, operators, helpers, iron man), hourly output / reject /
 * rework, today / previous / grand output, DHU and efficiency.
 *
 *   DHU %        = defect ÷ inspected × 100, defect = rework + reject, inspected = output + defect — as the factory asked
 *   Work min     = (operators + helpers + iron man) × working hours × 60 — a line running two colours counted once in the totals
 *   Produced min = today's output × SMV
 *   Efficiency % = produced min ÷ work min × 100
 *   Hourly       = the same per hour slot (an hour's work min = manpower × 60)
 *   Target eff % = the line's Efficiency % (Planning → Setup → Lines) — for now; it was target × SMV ÷ work min × 100
 *   Running day  = days the line has had sewing entries for the PO, up to this day
 *   Balance      = the PO's (style · color) total cut to date − sewn on every line to date
 *   Layout hours = hours ticked Layout on the Hourly Output (the line being laid out): shown as
 *                  "Layout Running", never red, and left out of work minutes / efficiency
 *
 * Only line entries of the Sewing screen count (stage sewing, kind production).
 */
class SewingBoard
{
    /**
     * Plan figures to start a line's day on a PO with: the style's approved
     * bulletin (else its latest), falling back to the style SMV and the line's
     * own planning figures. A bulletin SMV of 0 never hides the style SMV.
     */
    public function defaults(OrderPo $po, ?Line $line): array
    {
        $bulletin = Bulletin::query()->where('style_id', $po->style_id)
            ->orderByRaw("CASE WHEN status = 'approved' THEN 0 ELSE 1 END")->latest('id')->first();

        $smv = (float) ($bulletin->total_smv ?? 0) > 0 ? (float) $bulletin->total_smv : (float) ($po->style->smv ?? 0);
        $hours = (float) ($bulletin->working_hours ?? 0) ?: ($line && $line->working_minutes ? round($line->working_minutes / 60, 1) : 0);

        return [
            'smv' => round($smv, 3),
            'working_hours' => $hours,
            'operators' => (int) ($bulletin->operators ?? 0) ?: (int) ($line->operators ?? 0),
            'helpers' => (int) ($bulletin->helpers ?? 0) ?: (int) ($line->helpers ?? 0),
            'iron_man' => (int) ($line->iron_man ?? 0), // the bulletin has no iron man: from the line set-up
            'target' => (int) ($bulletin->target_per_day ?? 0) ?: ($line ? $line->dailyCapacity($smv) : 0),
        ];
    }

    /**
     * The day's rows: line × PO (planned or with entries), then the active
     * lines with nothing running. Each row: line, po, plan figures, hours
     * (slot => [out, rej, rw]), totals and the derived figures.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function rows(Carbon $date, ?int $lineId = null): array
    {
        $day = $date->toDateString();
        $lines = Lookups::lines()->when($lineId, fn ($c) => $c->where('id', $lineId))->values();
        $lineIds = $lines->pluck('id');

        $plans = SewingPlan::query()->whereDate('plan_date', $day)->whereIn('line_id', $lineIds)->get()
            ->keyBy(fn ($p) => $p->line_id . '|' . $p->order_po_id);

        $base = fn () => Entry::query()->where('stage', 'sewing')->where('kind', 'production')->whereIn('line_id', $lineIds);

        // line|po => hour => [out, rej, rw]
        $hourly = $base()->whereDate('entry_date', $day)->whereNotNull('hour_slot')
            ->selectRaw('line_id, order_po_id, hour_slot, SUM(pass_qty) o, SUM(reject_qty) rj, SUM(rework_qty) rw')
            ->groupBy('line_id', 'order_po_id', 'hour_slot')->get()
            ->groupBy(fn ($r) => $r->line_id . '|' . $r->order_po_id);
        // Today's totals also take entries without an hour (older day entries).
        $today = $base()->whereDate('entry_date', $day)
            ->selectRaw('line_id, order_po_id, SUM(input_qty) i, SUM(pass_qty) o, SUM(reject_qty) rj, SUM(rework_qty) rw')
            ->groupBy('line_id', 'order_po_id')->get()->keyBy(fn ($r) => $r->line_id . '|' . $r->order_po_id);
        $before = $base()->whereDate('entry_date', '<', $day)
            ->selectRaw('line_id, order_po_id, SUM(input_qty) i, SUM(pass_qty) o')
            ->groupBy('line_id', 'order_po_id')->get()->keyBy(fn ($r) => $r->line_id . '|' . $r->order_po_id);
        $life = $base()->whereDate('entry_date', '<=', $day)
            ->selectRaw('line_id, order_po_id, MIN(CASE WHEN input_qty > 0 THEN entry_date END) first_in, COUNT(DISTINCT entry_date) days')
            ->groupBy('line_id', 'order_po_id')->get()->keyBy(fn ($r) => $r->line_id . '|' . $r->order_po_id);

        $keys = $plans->keys()->merge($today->keys())->unique()->values();
        $pos = OrderPo::query()->with(['order:id,order_no,buyer_id,total_qty', 'order.buyer:id,name', 'style:id,style_no,name,smv', 'color:id,name'])
            ->whereIn('id', $keys->map(fn ($k) => (int) explode('|', $k)[1]))->get()->keyBy('id');
        // PO sewing output to date over every line — what is left to sew.
        $poSewn = Entry::query()->where('stage', 'sewing')->where('kind', 'production')->whereIn('order_po_id', $pos->keys())
            ->whereDate('entry_date', '<=', $day)->selectRaw('order_po_id, SUM(pass_qty) o')->groupBy('order_po_id')->pluck('o', 'order_po_id');
        // PO (style · color) total cut to date — balance = cut − sewn.
        $poCut = \ME\MerchandisingSfl\Models\Production\Cutting::query()->whereIn('order_po_id', $pos->keys())
            ->whereDate('cutting_date', '<=', $day)->selectRaw('order_po_id, SUM(total_qty) q')->groupBy('order_po_id')->pluck('q', 'order_po_id');

        $rows = [];
        foreach ($lines as $line) {
            $lineKeys = $keys->filter(fn ($k) => str_starts_with($k, $line->id . '|'));
            if ($lineKeys->isEmpty()) {
                $rows[] = ['line' => $line, 'idle' => true];
                continue;
            }
            foreach ($lineKeys as $key) {
                $po = $pos->get((int) explode('|', $key)[1]);
                if (! $po) {
                    continue;
                }
                $rows[] = $this->row($line, $po, $plans->get($key), $hourly->get($key, collect()), $today->get($key), $before->get($key), (int) ($poSewn[$po->id] ?? 0), $life->get($key), (int) ($poCut[$po->id] ?? 0));
            }
        }

        $active = collect($rows)->reject(fn ($r) => $r['idle'] ?? false);

        return ['rows' => $rows, 'totals' => $this->totals($active), 'lines' => $this->lineFigures($active)];
    }

    private function row(Line $line, OrderPo $po, ?SewingPlan $plan, Collection $hourly, $today, $before, int $poSewn, $life = null, int $poCut = 0): array
    {
        $hours = [];
        foreach ($hourly as $h) {
            $hours[(int) $h->hour_slot] = ['out' => (int) $h->o, 'rej' => (int) $h->rj, 'rw' => (int) $h->rw];
        }
        $out = (int) ($today->o ?? 0);
        $rej = (int) ($today->rj ?? 0);
        $rw = (int) ($today->rw ?? 0);
        $prev = (int) ($before->o ?? 0);
        $smv = (float) ($plan->smv ?? 0);
        $manpower = (int) ($plan?->manpower() ?? 0);
        // Layout hours (a sewing hour slot, not the break) are not working hours for the efficiency.
        $layout = array_values(array_intersect($plan?->layoutHours() ?? [], array_diff(array_keys(ProductionFlow::hourSlots()), [ProductionFlow::breakHour()])));
        $effHours = max(0, (float) ($plan->working_hours ?? 0) - count($layout));
        $workMin = (int) round($manpower * $effHours * 60);
        // Produced minutes of the layout hours are left out with them.
        $prodMin = round(($out - collect($layout)->sum(fn ($h) => $hours[$h]['out'] ?? 0)) * $smv, 2);
        $hourEff = [];
        $hourDhu = [];
        foreach ($hours as $h => $c) {
            if (! in_array($h, $layout, true)) {
                $hourEff[$h] = $manpower > 0 ? round($c['out'] * $smv / ($manpower * 60) * 100, 2) : 0;
            }
            $checked = $c['out'] + $c['rej'] + $c['rw'];
            $hourDhu[$h] = $checked > 0 ? round(($c['rej'] + $c['rw']) / $checked * 100, 2) : 0; // defect ÷ inspected
        }

        return [
            'layout' => $layout,
            'line' => $line,
            'po' => $po,
            'plan' => $plan,
            'target' => (int) ($plan->target ?? 0),
            'hourly_target' => ($plan->working_hours ?? 0) > 0 ? (int) round(($plan->target ?? 0) / $plan->working_hours) : 0,
            'working_hours' => (float) ($plan->working_hours ?? 0),
            'smv' => $smv,
            'operators' => (int) ($plan->operators ?? 0),
            'helpers' => (int) ($plan->helpers ?? 0),
            'iron_man' => (int) ($plan->iron_man ?? 0),
            'manpower' => $manpower,
            'input' => (int) ($before->i ?? 0) + (int) ($today->i ?? 0),
            'today_input' => (int) ($today->i ?? 0),
            'hours' => $hours,
            'out' => $out,
            'rej' => $rej,
            'rw' => $rw,
            'dhu' => ($out + $rej + $rw) > 0 ? round(($rej + $rw) / ($out + $rej + $rw) * 100, 2) : 0, // defect ÷ inspected
            'previous' => $prev,
            'grand' => $prev + $out,
            'balance' => max(0, $poCut - $poSewn), // style · color total cut − sewn on all lines
            'cut' => $poCut,
            'input_balance' => (int) ($before->i ?? 0) + (int) ($today->i ?? 0) - $prev - $out, // line input − line output to date
            'work_min' => $workMin,
            'prod_min' => $prodMin,
            'efficiency' => $workMin > 0 ? round($prodMin / $workMin * 100, 2) : 0,
            'hour_eff' => $hourEff,
            'hour_dhu' => $hourDhu,
            'target_eff' => round((float) $line->efficiency_percent, 2), // the line's planning efficiency
            'input_start' => $life?->first_in ? Carbon::parse($life->first_in) : null,
            'running_day' => (int) ($life->days ?? 0),
            'remarks' => $plan->remarks ?? null,
        ];
    }

    private function weightedTargetEff(Collection $rows): float
    {
        // One entry per line (its target eff % is the line's own; two colours are one line).
        $rows = $rows->groupBy(fn ($r) => $r['line']->id)
            ->map(fn ($g) => ['target_eff' => $g->max('target_eff'), 'work_min' => $g->max('work_min'), 'manpower' => $g->max('manpower')])->values();
        foreach (['work_min', 'manpower'] as $weight) {
            if (($w = $rows->sum($weight)) > 0) {
                return round($rows->sum(fn ($r) => $r['target_eff'] * $r[$weight]) / $w, 2);
            }
        }

        return round((float) $rows->avg('target_eff'), 2);
    }

    /**
     * Per line (a line running two colours is one team): hourly target (its biggest row) and each
     * hour's output over all its colours — an hour is below target when the line's output is.
     *
     * @return array<int, array{hourly_target: int, hours: array<int, int>}>
     */
    private function lineFigures(Collection $rows): array
    {
        return $rows->groupBy(fn ($r) => $r['line']->id)->map(function ($g) {
            $hours = [];
            foreach ($g as $r) {
                foreach ($r['hours'] as $h => $c) {
                    $hours[$h] = ($hours[$h] ?? 0) + $c['out'];
                }
            }

            // Hours the line was being laid out (any of its colours): Layout Running, never red.
            return ['hourly_target' => (int) $g->max('hourly_target'), 'hours' => $hours, 'layout' => $g->pluck('layout')->flatten()->unique()->values()->all()];
        })->all();
    }

    /** Sum of $key with each line counted once (the line's biggest value when it has more than one row). */
    private function perLine(Collection $rows, string $key): int
    {
        return (int) $rows->groupBy(fn ($r) => $r['line']->id)->sum(fn ($lineRows) => $lineRows->max($key));
    }

    private function totals(Collection $rows): array
    {
        $hours = [];
        $hourEff = [];
        $hourDhu = [];
        foreach (array_keys(ProductionFlow::hourSlots()) as $h) {
            $hours[$h] = (int) $rows->sum(fn ($r) => $r['hours'][$h]['out'] ?? 0);
            // Lines that worked this hour (not laid out): their minutes produced ÷ their minutes available.
            $worked = $rows->filter(fn ($r) => isset($r['hours'][$h]) && ! in_array($h, $r['layout'] ?? [], true));
            $hourMin = $this->perLine($worked, 'manpower') * 60; // a line on two colours in the same hour: its people once
            $hourEff[$h] = $hourMin > 0 ? round($worked->sum(fn ($r) => $r['hours'][$h]['out'] * $r['smv']) / $hourMin * 100, 2) : 0;
            // DHU counts every line with entries that hour (layout too — its pieces were inspected).
            $entered = $rows->filter(fn ($r) => isset($r['hours'][$h]));
            $bad = $entered->sum(fn ($r) => $r['hours'][$h]['rej'] + $r['hours'][$h]['rw']);
            $checked = $entered->sum(fn ($r) => $r['hours'][$h]['out']) + $bad;
            $hourDhu[$h] = $checked > 0 ? round($bad / $checked * 100, 2) : 0; // defect ÷ inspected
        }
        $sum = fn ($k) => $rows->sum($k);
        $checked = $sum('out') + $sum('rej') + $sum('rw');

        return [
            'lines' => $rows->pluck('line.id')->unique()->count(),
            'styles' => $rows->pluck('po.style_id')->unique()->count(),
            'target' => $this->perLine($rows, 'target'), // a line on two colours: its day target once
            // People: a line running two colours is one set of people, so each line counts once (its biggest row).
            'operators' => $this->perLine($rows, 'operators'),
            'helpers' => $this->perLine($rows, 'helpers'),
            'iron_man' => $this->perLine($rows, 'iron_man'),
            'manpower' => $this->perLine($rows, 'manpower'),
            'input' => (int) $sum('input'),
            'hours' => $hours,
            'out' => (int) $sum('out'),
            'rej' => (int) $sum('rej'),
            'rw' => (int) $sum('rw'),
            'dhu' => $checked > 0 ? round(($sum('rej') + $sum('rw')) / $checked * 100, 2) : 0, // defect ÷ inspected
            'previous' => (int) $sum('previous'),
            'grand' => (int) $sum('grand'),
            // Minutes available: each line once (two colours on a line are the same people's day).
            'work_min' => $workMin = $this->perLine($rows, 'work_min'),
            'prod_min' => round($sum('prod_min'), 2),
            'efficiency' => $workMin > 0 ? round($sum('prod_min') / $workMin * 100, 2) : 0,
            'hour_eff' => $hourEff,
            'hour_dhu' => $hourDhu,
            // Lines' planning efficiency, weighted by their work minutes (else manpower, else a plain average).
            'target_eff' => $this->weightedTargetEff($rows),
            'smv' => $sum('out') > 0 ? round($rows->sum(fn ($r) => $r['out'] * $r['smv']) / $sum('out'), 2) : round((float) $rows->avg('smv'), 2),
            'hourly_target' => $this->perLine($rows, 'hourly_target'),
        ];
    }
}
