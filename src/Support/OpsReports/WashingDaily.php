<?php

namespace ME\MerchandisingSfl\Support\OpsReports;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use ME\MerchandisingSfl\Models\OrderPo;
use ME\MerchandisingSfl\Support\BuyerVisibility;

/**
 * Daily Washing — one row per day × Order / PO · Style · Color with washing movement that day:
 * sent to washing, received back (Transfer to Finishing), rework, reject, and the running totals.
 * Same figures as Production → Washing (production entries only): Balance = Sent − Received − Reject.
 * One day (Reporting Date) or a From – To range; Buyer and Style filters.
 */
class WashingDaily extends OpsReport
{
    public function key(): string
    {
        return 'washing-daily';
    }

    public function title(): string
    {
        return 'Daily Washing Report';
    }

    public function department(): string
    {
        return 'Washing';
    }

    public function guidance(): string
    {
        return 'All figures come from Production → Washing: Sent = Send to Washing, Received = Receive from Washing (Transfer to Finishing). Cum. Sent / Cum. Received / Wash Balance are up to that row\'s date (Wash Balance = Cum. Sent − Cum. Received − Cum. Reject). One day: pick the Reporting Date. Several days: fill From and To (each day is its own row).';
    }

    public function filters(): array
    {
        return ['range', 'buyer', 'style'];
    }

    public function columns(): array
    {
        return [
            self::col('date', 'Date', 'auto', 'date'), self::col('buyer', 'Buyer'), self::col('style_no', 'Style No.'), self::col('po_no', 'PO No.'), self::col('colour', 'Colour'),
            self::col('order_qty', 'Order Qty', 'auto', 'int'),
            self::col('sent', 'Sent to Wash', 'auto', 'int'), self::col('received', 'Received from Wash', 'auto', 'int'),
            self::col('rework', 'Rework', 'auto', 'int'), self::col('reject', 'Reject', 'auto', 'int'),
            self::col('cum_sent', 'Cum. Sent', 'auto', 'int'), self::col('cum_received', 'Cum. Received', 'auto', 'int'),
            self::col('wash_balance', 'Wash Balance', 'formula', 'int', ['min' => -1000000]),
        ];
    }

    protected function rows(Request $r, Carbon $date, array $settings): array
    {
        $from = $r->filled('from') ? Carbon::parse($r->from)->toDateString() : $date->toDateString();
        $to = $r->filled('to') ? Carbon::parse($r->to)->toDateString() : ($r->filled('from') ? $from : $date->toDateString());
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $base = DB::table('msfl_prod_entries')->whereNull('deleted_at')->where('stage', 'washing')->where('kind', 'production')
            ->tap(fn ($q) => BuyerVisibility::po($q))
            ->when($r->filled('buyer_id') || $r->filled('style_id'), fn ($q) => $q->whereIn('order_po_id', DB::table('msfl_order_pos as p')->join('msfl_orders as o', 'o.id', '=', 'p.order_id')
                ->when($r->filled('buyer_id'), fn ($q) => $q->where('o.buyer_id', $r->buyer_id))
                ->when($r->filled('style_id'), fn ($q) => $q->where('p.style_id', $r->style_id))->select('p.id')));

        // Each day's movement in the period, per PO.
        $days = (clone $base)->whereBetween('entry_date', [$from, $to])
            ->selectRaw('entry_date d, order_po_id p, SUM(input_qty) sent, SUM(pass_qty) recv, SUM(rework_qty) rw, SUM(reject_qty) rj')
            ->groupBy('d', 'p')->orderBy('d')->get();
        if ($days->isEmpty()) {
            return [];
        }

        // Totals before the period start, so each row's running totals are right.
        $before = (clone $base)->where('entry_date', '<', $from)->whereIn('order_po_id', $days->pluck('p')->unique())
            ->selectRaw('order_po_id p, SUM(input_qty) sent, SUM(pass_qty) recv, SUM(reject_qty) rj')->groupBy('p')->get()->keyBy('p');

        $pos = OrderPo::query()->with(['order.buyer', 'style.productType', 'color'])->whereIn('id', $days->pluck('p')->unique())->get()->keyBy('id');
        $run = [];
        $rows = [];
        foreach ($days as $g) {
            $po = $pos[$g->p] ?? null;
            if (! $po) {
                continue;
            }
            $run[$g->p] ??= ['sent' => (int) ($before[$g->p]->sent ?? 0), 'recv' => (int) ($before[$g->p]->recv ?? 0), 'rj' => (int) ($before[$g->p]->rj ?? 0)];
            $run[$g->p]['sent'] += (int) $g->sent;
            $run[$g->p]['recv'] += (int) $g->recv;
            $run[$g->p]['rj'] += (int) $g->rj;
            $d = Carbon::parse($g->d)->toDateString();

            $rows[] = ['_key' => 'd:' . $d . '|p:' . $po->id, '_label' => Carbon::parse($d)->format('d-M') . ' · PO ' . $po->po_no] + $this->poCells($po) + [
                'date' => $d,
                'sent' => (int) $g->sent, 'received' => (int) $g->recv, 'rework' => (int) $g->rw, 'reject' => (int) $g->rj,
                'cum_sent' => $run[$g->p]['sent'], 'cum_received' => $run[$g->p]['recv'], '_cum_reject' => $run[$g->p]['rj'], '_po' => $po->id,
            ];
        }

        return collect($rows)->sortBy(fn ($x) => $x['date'] . '|' . $x['buyer'] . '|' . $x['style_no'] . '|' . $x['po_no'] . '|' . $x['colour'])->values()->all();
    }

    protected function compute(array $rows, Carbon $date, array $settings): array
    {
        foreach ($rows as &$x) {
            $x['wash_balance'] = $x['cum_sent'] - $x['cum_received'] - $x['_cum_reject'];
        }

        return $rows;
    }

    public function kpis(array $rows): array
    {
        $c = collect($rows);
        // Balance now = each PO's last row in the period.
        $balance = $c->groupBy('_po')->sum(fn ($g) => $g->last()['wash_balance']);

        return [
            ['Sent to Wash', self::fmt($c->sum('sent'), 'int')],
            ['Received from Wash', self::fmt($c->sum('received'), 'int')],
            ['Rework', self::fmt($c->sum('rework'), 'int')],
            ['Reject', self::fmt($c->sum('reject'), 'int')],
            ['Wash Balance', self::fmt($balance, 'int')],
        ];
    }
}
