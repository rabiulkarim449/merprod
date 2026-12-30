<?php

namespace ME\MerchandisingSfl\Services;

use Illuminate\Support\Carbon;
use ME\MerchandisingSfl\Models\Commercial\InvoiceLine;
use ME\MerchandisingSfl\Models\OrderPo;
use ME\MerchandisingSfl\Models\Production\Cutting;
use ME\MerchandisingSfl\Models\Production\Entry;
use ME\MerchandisingSfl\Models\Size;

/**
 * Route Card of one PO (the factory's "SFL- Route Card" sheet): the pieces at every hand-over from
 * booking to shipment, size by size, with the last date of each. Rows and their order are the
 * sheet's; a row without figures in the software stays empty (Transfer to Store, sewing sizes).
 *
 * Figures are the Production Status ones (ProductionFlow::summary), per size and for the PO:
 *   Booking = PO size qty · Cutting = cut · Embroidery = sent / back (part-wise: the most of a part)
 *   Sewing input per size · Sewing Qty = the PO's sewing output (one total, output has no size)
 *   Washing sent / received · Finishing received / output · Packing = packed (output) · Shipment = Commercial Invoice qty (total).
 */
class RouteCard
{
    /** row key => [label, sub-label]. */
    public const ROWS = [
        'booking' => ['Booking Qty', null],
        'cutting' => ['Cutting Qty', null],
        'emb_sent' => ['Transfer to Emb. Qty', '(If Req)'],
        'emb_qty' => ['Emb. Qty (If Req)', null],
        'sew_in' => ['Transfer to Sewing Qty', null],
        'sew_qty' => ['Sewing Qty', null],
        'store_wash' => ['Transfer to Store Qty', '(For Wash/Print)'],
        'wash_sent' => ['Wash Sent Qty (If Req)', null],
        'wash_rcvd' => ['Wash Rcvd Qty (If Req)', null],
        'fin_in' => ['Transfer to Finishing Qty', null],
        'fin_qty' => ['Finishing Qty', null],
        'pack_qty' => ['Packing Qty', null],
        'store' => ['Transfer to Store Qty', null],
        'shipment' => ['Shipment Qty', null],
    ];

    /** row key => [summary stage, figure] (rows read from ProductionFlow::summary). */
    private const FROM_SUMMARY = [
        'cutting' => ['cutting', 'input'],
        'emb_sent' => ['embroidery', 'input'],
        'emb_qty' => ['embroidery', 'pass'],
        'sew_in' => ['sewing', 'input'],
        'wash_sent' => ['washing', 'input'],
        'wash_rcvd' => ['washing', 'pass'],
        'fin_in' => ['finishing', 'input'],
        'fin_qty' => ['finishing', 'pass'],
        'pack_qty' => ['packing', 'pass'],
    ];

    public const SIGNS = [
        ['Planning Manager', 'Production Manager', 'QC Manager', 'QC Incharge'],
        ['Cutting Manager', 'Finishing Incharge', 'Store Incharge', 'General Manager'],
    ];

    public function __construct(private readonly ProductionFlow $flow)
    {
    }

    public function build(OrderPo $po): array
    {
        $po->loadMissing(['order.buyer', 'style.productType', 'color', 'sizes.size']);
        $sizes = Size::displaySort($po->sizes->pluck('size')->filter())->values();
        $whole = $this->flow->summary($po);
        $bySize = $sizes->mapWithKeys(fn (Size $s) => [$s->id => $this->flow->summary($po, null, $s->id)]);
        $booked = $po->sizes->pluck('qty', 'size_id');

        $rows = [];
        foreach (self::ROWS as $key => [$label, $sub]) {
            $cells = [];
            $total = null;
            if ($key === 'booking') {
                foreach ($sizes as $s) {
                    $cells[$s->id] = (int) ($booked[$s->id] ?? 0);
                }
                $total = (int) $po->sizes->sum('qty');
            } elseif (isset(self::FROM_SUMMARY[$key])) {
                [$stage, $fig] = self::FROM_SUMMARY[$key];
                if (isset($whole[$stage])) {
                    foreach ($sizes as $s) {
                        $cells[$s->id] = (int) ($bySize[$s->id][$stage][$fig] ?? 0);
                    }
                    $total = (int) ($whole[$stage][$fig] ?? 0);
                }
            } elseif ($key === 'sew_qty') {
                $total = (int) ($whole['sewing']['pass'] ?? 0);
            } elseif ($key === 'shipment') {
                $total = (int) InvoiceLine::query()->where('order_po_id', $po->id)->whereHas('invoice')->sum('qty');
            }
            // Nothing there yet → the row stays empty (no zeros), like the paper before it is filled.
            if (! $total) {
                $cells = [];
                $total = null;
            }
            $rows[$key] = ['label' => $label, 'sub' => $sub, 'cells' => array_filter($cells), 'total' => $total, 'date' => $total ? $this->lastDate($po, $key) : null];
        }

        return [
            'po' => $po,
            'cols' => $sizes->pluck('name', 'id')->all(),
            'rows' => $rows,
            'item' => $po->style?->name ?: ($po->style?->productType?->name ?? ''),
            'signs' => self::SIGNS,
        ];
    }

    /** The last date of a row's figures. */
    private function lastDate(OrderPo $po, string $key): ?Carbon
    {
        $entry = fn (string $stage, string $col, bool $hourly = false) => Entry::query()->where('order_po_id', $po->id)->where('stage', $stage)
            ->where('kind', 'production')->where($col, '>', 0)->when($hourly, fn ($q) => $q->whereNotNull('hour_slot'))->max('entry_date');

        $date = match ($key) {
            'booking' => $po->order?->order_date,
            'cutting' => Cutting::query()->where('order_po_id', $po->id)->max('cutting_date'),
            'emb_sent' => $entry('embroidery', 'input_qty'),
            'emb_qty' => $entry('embroidery', 'pass_qty'),
            'sew_in' => $entry('sewing', 'input_qty'),
            'sew_qty' => $entry('sewing', 'pass_qty', true) ?? $entry('sewing', 'pass_qty'),
            'wash_sent' => $entry('washing', 'input_qty'),
            'wash_rcvd' => $entry('washing', 'pass_qty'),
            'fin_in' => $entry('finishing', 'input_qty'),
            'fin_qty' => $entry('finishing', 'pass_qty'),
            'pack_qty' => $entry('packing', 'pass_qty'),
            'shipment' => InvoiceLine::query()->where('order_po_id', $po->id)->join('msfl_com_invoices as i', 'i.id', '=', 'msfl_com_invoice_lines.invoice_id')
                ->whereNull('i.deleted_at')->max(\Illuminate\Support\Facades\DB::raw('COALESCE(i.shipment_date, i.invoice_date)')),
            default => null,
        };

        return $date ? Carbon::parse($date) : null;
    }
}
