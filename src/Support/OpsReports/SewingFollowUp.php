<?php

namespace ME\MerchandisingSfl\Support\OpsReports;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use ME\MerchandisingSfl\Models\Bulletin;
use ME\MerchandisingSfl\Models\Line;
use ME\MerchandisingSfl\Models\OrderPo;
use ME\MerchandisingSfl\Services\ProductionFlow;
use ME\MerchandisingSfl\Support\BuyerVisibility;

/**
 * Sewing Production Follow-up (client's "Sewing Production Follow Up - SFL" sheet) — one row per
 * line × PO for the day.
 *   Plan (SMV, operators, helpers, working minutes, targets): the day's sewing plan saved with the
 *   hourly output, else the style's bulletin — typed values win.
 *   Production (input, output, QC, defects, reject, opening WIP): the sewing entries.
 *   Formulas and the traffic light: exactly as the sheet.
 */
class SewingFollowUp extends OpsReport
{
    public const FOLLOW_UP = ['Open', 'In Progress', 'Completed'];

    public function key(): string
    {
        return 'sewing-follow-up';
    }

    public function title(): string
    {
        return 'Sewing Production Follow-up Report';
    }

    public function department(): string
    {
        return 'Planning / Production / IE';
    }

    public function guidance(): string
    {
        return 'Plan (SMV, operators, helpers, working minutes, hourly / daily target) comes from the sewing plan saved with the hourly output, else the style\'s bulletin — type to override. Production (input, gross / good output, QC checked, defects, reject) comes from the sewing entries; Opening WIP = everything put into the line before today less everything that came off it. Closing WIP = Opening + Input − Gross; Achievement = Good ÷ Daily Target; Efficiency = Good × SMV ÷ (Operators × Working Min); DHU = Defects ÷ QC Checked; RFT = (QC Checked − Defective) ÷ QC Checked. RED: DHU > 8%, RFT < 90% or reject > 0.5% of good; AMBER: achievement < 90%, efficiency < 50%, DHU > 5%, RFT < 95% or lost minutes > 30. Enter lost minutes, loss reason, action, responsible, deadline and status.';
    }

    public function filters(): array
    {
        return ['buyer', 'line'];
    }

    public function columns(): array
    {
        return [
            self::col('date', 'Date', 'auto', 'date'), self::col('shift', 'Shift'), self::col('line', 'Line'), self::col('buyer', 'Buyer'),
            self::col('style_no', 'Style'), self::col('po_no', 'PO'), self::col('product', 'Product'),
            self::col('smv', 'SMV', 'auto_input', 'num', ['max' => 999]),
            self::col('operators', 'Operators', 'auto_input', 'int', ['max' => 999]), self::col('helpers', 'Helpers', 'auto_input', 'int', ['max' => 999]),
            self::col('working_minutes', 'Working Minutes', 'auto_input', 'int', ['max' => 1440]),
            self::col('hourly_target', 'Hourly Target', 'auto_input', 'int'), self::col('daily_target', 'Daily Target', 'auto_input', 'int'),
            self::col('sewing_input', 'Sewing Input', 'auto', 'int'), self::col('gross_output', 'Gross Output', 'auto', 'int'),
            self::col('good_output', 'Good Output', 'auto', 'int'), self::col('qc_checked', 'QC Checked', 'auto', 'int'),
            self::col('defective', 'Defective Pcs', 'auto', 'int'), self::col('total_defects', 'Total Defects', 'auto', 'int'),
            self::col('reject', 'Reject Qty', 'auto', 'int'), self::col('opening_wip', 'Opening WIP', 'auto', 'int'),
            self::col('closing_wip', 'Closing WIP', 'formula', 'int'),
            self::col('achievement', 'Achievement %', 'formula', 'pct'), self::col('efficiency', 'Efficiency %', 'formula', 'pct'),
            self::col('dhu', 'DHU %', 'formula', 'pct'), self::col('rft', 'RFT %', 'formula', 'pct'),
            self::col('lost_minutes', 'Lost Minutes', 'input', 'int', ['max' => 1440]),
            self::col('loss_reason', 'Main Loss Reason', 'input'), self::col('corrective_action', 'Corrective Action', 'input'),
            self::col('responsible', 'Responsible', 'input'), self::col('deadline', 'Deadline', 'input', 'date'),
            self::col('follow_up', 'Follow-up Status', 'input', 'select', ['options' => self::FOLLOW_UP, 'status' => true]),
            self::col('traffic_light', 'Traffic Light', 'formula', 'text', ['status' => true]),
            self::col('remarks', 'Remarks', 'input'),
            self::col('earned_minutes', 'Earned Minutes', 'formula', 'num'), self::col('available_minutes', 'Available Minutes', 'formula', 'int'),
        ];
    }

    protected function rows(Request $r, Carbon $date, array $settings): array
    {
        $d = $date->toDateString();
        $base = fn () => DB::table('msfl_prod_entries')->whereNull('deleted_at')->where('stage', 'sewing')->whereNotNull('line_id')
            ->when($r->filled('line_id'), fn ($q) => $q->where('line_id', $r->line_id))->tap(fn ($q) => BuyerVisibility::po($q));
        $key = fn ($x) => $x->line_id . '|' . $x->order_po_id;

        // The day: input, end-line output (every piece off the line), net good, QC checked / defective, reject.
        $day = $base()->where('entry_date', $d)->selectRaw("line_id, order_po_id,
                SUM(input_qty) input,
                SUM(CASE WHEN kind = 'production' THEN pass_qty + rework_qty + reject_qty ELSE 0 END) gross,
                SUM(" . ProductionFlow::NET_PASS_SQL . ") good,
                SUM(CASE WHEN kind IN ('production', 'qc') THEN pass_qty + rework_qty + reject_qty ELSE 0 END) checked,
                SUM(CASE WHEN kind IN ('production', 'qc') THEN rework_qty + reject_qty ELSE 0 END) defective,
                SUM(reject_qty) reject")
            ->groupBy('line_id', 'order_po_id')->get()->keyBy($key);
        // Opening WIP: put into the line before today less what came off it (same "gross" as above).
        $before = $base()->where('entry_date', '<', $d)
            ->selectRaw("line_id, order_po_id, SUM(input_qty) - SUM(CASE WHEN kind = 'production' THEN pass_qty + rework_qty + reject_qty ELSE 0 END) wip")
            ->groupBy('line_id', 'order_po_id')->get()->keyBy($key);
        $defects = DB::table('msfl_prod_entry_defects as x')->joinSub($base()->where('entry_date', $d)->whereIn('kind', ['production', 'qc'])->select('id', 'line_id', 'order_po_id'), 'e', 'e.id', '=', 'x.entry_id')
            ->selectRaw('e.line_id, e.order_po_id, SUM(x.qty) q')->groupBy('e.line_id', 'e.order_po_id')->get()->keyBy($key);
        $plans = DB::table('msfl_prod_sewing_plans')->where('plan_date', $d)->when($r->filled('line_id'), fn ($q) => $q->where('line_id', $r->line_id))
            ->get()->keyBy($key);

        // A line × PO is on the report when it has a plan or a sewing entry that day, or still carries WIP.
        $keys = $day->keys()->merge($plans->keys())->merge($before->filter(fn ($x) => (int) $x->wip > 0)->keys())->unique();
        $pos = OrderPo::query()->with(['order.buyer', 'style.productType'])->whereIn('id', $keys->map(fn ($k) => (int) explode('|', $k)[1])->unique())
            ->whereHas('order', fn ($q) => $q->when($r->filled('buyer_id'), fn ($q) => $q->where('buyer_id', $r->buyer_id)))->get()->keyBy('id');
        $lines = Line::query()->withTrashed()->get()->keyBy('id');
        $bulletins = Bulletin::query()->whereIn('style_id', $pos->pluck('style_id')->unique())->orderByDesc('version')->orderByDesc('id')->get()->groupBy('style_id');

        $rows = [];
        foreach ($keys as $k) {
            [$lineId, $poId] = array_map('intval', explode('|', $k));
            if (! ($po = $pos[$poId] ?? null)) {
                continue;
            }
            $x = $day[$k] ?? null;
            $p = $plans[$k] ?? null;
            // No plan that day: the style's bulletin (this line's first, else the latest).
            $b = $p ? null : (($bulletins[$po->style_id] ?? collect())->firstWhere('line_id', $lineId) ?? ($bulletins[$po->style_id] ?? collect())->first());
            $hours = $p ? (float) $p->working_hours : ($b ? (float) $b->working_hours : null);
            $hourly = $p ? (int) $p->target : ($b ? (int) $b->target_per_hour : null);
            $defective = (int) ($x->defective ?? 0);

            $rows[] = [
                '_key' => 'd:' . $d . '|l:' . $lineId . '|p:' . $poId, '_label' => ($lines[$lineId]->name ?? 'Line') . ' · PO ' . $po->po_no,
                'date' => $d, 'shift' => 'Day', 'line' => $lines[$lineId]->name ?? '',
                'buyer' => $po->order->buyer->name ?? '', 'style_no' => $po->style->style_no ?? '', 'po_no' => $po->po_no,
                'product' => $po->style->productType->name ?? ($po->style->name ?? ''),
                'smv' => $p ? ((float) $p->smv ?: null) : ($b ? ((float) $b->total_smv ?: null) : null),
                'operators' => $p ? (int) $p->operators : ($b ? (int) $b->operators : null),
                'helpers' => $p ? (int) $p->helpers : ($b ? (int) $b->helpers : null),
                'working_minutes' => $hours ? (int) round($hours * 60) : null,
                'hourly_target' => $hourly ?: null,
                'daily_target' => $hourly && $hours ? (int) round($hourly * $hours) : null,
                'sewing_input' => (int) ($x->input ?? 0), 'gross_output' => (int) ($x->gross ?? 0), 'good_output' => (int) ($x->good ?? 0),
                'qc_checked' => (int) ($x->checked ?? 0), 'defective' => $defective,
                'total_defects' => max((int) ($defects[$k]->q ?? 0), $defective),
                'reject' => (int) ($x->reject ?? 0), 'opening_wip' => max(0, (int) ($before[$k]->wip ?? 0)),
            ];
        }

        return collect($rows)->sortBy(fn ($x) => sprintf('%s|%s', $x['line'], $x['po_no']), SORT_NATURAL)->values()->all();
    }

    protected function compute(array $rows, Carbon $date, array $settings): array
    {
        foreach ($rows as &$x) {
            // Hourly target or working minutes typed but no daily target typed: the day's target follows them.
            if (($x['_manual']['daily_target'] ?? null) === null && (($x['_manual']['hourly_target'] ?? null) !== null || ($x['_manual']['working_minutes'] ?? null) !== null)) {
                $x['daily_target'] = $x['hourly_target'] && $x['working_minutes'] ? (int) round($x['hourly_target'] * $x['working_minutes'] / 60) : $x['daily_target'];
            }
            $x['closing_wip'] = max(0, $x['opening_wip'] + $x['sewing_input'] - $x['gross_output']);
            $x['earned_minutes'] = $x['smv'] ? $x['good_output'] * $x['smv'] : null;
            $x['available_minutes'] = $x['operators'] && $x['working_minutes'] ? $x['operators'] * $x['working_minutes'] : null;
            $x['achievement'] = self::pct($x['good_output'], $x['daily_target'] ?: null);
            $x['efficiency'] = self::pct($x['earned_minutes'], $x['available_minutes']);
            $x['dhu'] = self::pct($x['total_defects'], $x['qc_checked'] ?: null);
            $x['rft'] = self::pct($x['qc_checked'] - $x['defective'], $x['qc_checked'] ?: null);
            $x['traffic_light'] = self::light($x);
        }

        return $rows;
    }

    /** The sheet's Traffic Light: PENDING until all four % are there, then RED / AMBER / GREEN. */
    public static function light(array $x): string
    {
        if ($x['achievement'] === null || $x['efficiency'] === null || $x['dhu'] === null || $x['rft'] === null) {
            return 'PENDING';
        }
        if ($x['dhu'] > 8 || $x['rft'] < 90 || ($x['good_output'] > 0 && $x['reject'] / $x['good_output'] > 0.005)) {
            return 'RED';
        }
        if ($x['achievement'] < 90 || $x['efficiency'] < 50 || $x['dhu'] > 5 || $x['rft'] < 95 || (int) $x['lost_minutes'] > 30) {
            return 'AMBER';
        }

        return 'GREEN';
    }

    public function kpis(array $rows): array
    {
        $c = collect($rows);
        $checked = $c->sum('qc_checked');
        $lights = $c->countBy('traffic_light');

        return [
            ['Good Output', self::fmt($c->sum('good_output'), 'int')],
            ['Achievement %', self::fmt(self::pct($c->sum('good_output'), $c->sum('daily_target')) ?? 0, 'pct')],
            ['Efficiency %', self::fmt(self::pct($c->sum('earned_minutes'), $c->sum('available_minutes')) ?? 0, 'pct')],
            ['DHU %', self::fmt(self::pct($c->sum('total_defects'), $checked) ?? 0, 'pct')],
            ['RFT %', self::fmt(self::pct($checked - $c->sum('defective'), $checked) ?? 0, 'pct')],
            ['Green / Amber / Red', ($lights['GREEN'] ?? 0) . ' / ' . ($lights['AMBER'] ?? 0) . ' / ' . ($lights['RED'] ?? 0)],
        ];
    }
}
