<?php

namespace ME\MerchandisingSfl\Http\Controllers\Production;

use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use ME\MerchandisingSfl\Http\Controllers\Controller;
use ME\MerchandisingSfl\Models\OrderPo;
use ME\MerchandisingSfl\Models\Size;
use ME\MerchandisingSfl\Models\Production\TransferChallan;
use ME\MerchandisingSfl\Services\ProductionFlow;
use ME\MerchandisingSfl\Services\TransferChallans;
use ME\MerchandisingSfl\Support\Lookups;

/**
 * Production → Transfer Challan: list, make one from saved entries (one save, a whole day,
 * or the hours of a day), view, print (two copies on one A4 landscape), delete, and the
 * In-house / Outside setting of Embroidery and Washing.
 * Permissions: msfl_transfer_challan.list / add / delete / settings.
 */
class TransferChallanController extends Controller
{
    private const P = 'msfl_transfer_challan.';

    public function __construct(private readonly TransferChallans $challans)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize(self::P . 'list');

        $challans = TransferChallan::query()
            ->with(['orderPo.order.buyer', 'orderPo.style', 'orderPo.color', 'creator', 'items.line'])
            ->withSum('items as total_qty', 'qty')
            ->when($request->filled('transfer'), fn ($q) => $q->where('transfer', $request->transfer))
            ->when($request->filled('order_po_id'), fn ($q) => $q->where('order_po_id', $request->order_po_id))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('challan_date', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('challan_date', '<=', $request->to))
            ->when($request->filled('q'), fn ($q) => $q->where('challan_no', 'like', '%' . trim($request->q) . '%'))
            ->latest('challan_date')->latest('id')
            ->paginate($this->perPage(25))->withQueryString();

        return view('merchandising-sfl::admin.production.transfer-challans.index', [
            'challans' => $challans,
            'pos' => Lookups::productionPos(),
            'outside' => TransferChallans::outside(),
        ]);
    }

    /**
     * Pick transfer, dates from – to, style (or all styles) and line → the rows that can go on a
     * challan, one table per style (a challan holds one style), free rows ticked.
     */
    public function create(Request $request): View
    {
        $this->authorize(self::P . 'add');

        $key = array_key_exists((string) $request->transfer, TransferChallans::TYPES) ? $request->transfer : null;
        $po = $request->filled('order_po_id') ? OrderPo::with(['order.buyer', 'style', 'color', 'sizes.size'])->find($request->integer('order_po_id')) : null;
        [$from, $to] = $this->range($request);
        $lineId = $request->integer('line_id') ?: null;

        $problem = null;
        $groups = collect();
        if ($key) {
            $problem = $po ? $this->challans->routeProblem($po, $key) : null;
            if (! $problem) {
                $candidates = $this->challans->candidates($key, $po, $from, $to, $lineId);
                $pos = OrderPo::with(['order.buyer', 'style', 'color', 'sizes.size'])->whereIn('id', $candidates->pluck('po')->unique())->get()->keyBy('id');
                $groups = $candidates->groupBy('po')
                    ->filter(fn ($rows, $poId) => $pos->has($poId) && ! $this->challans->routeProblem($pos[$poId], $key))
                    ->map(function ($rows, $poId) use ($pos) {
                        $sizeIds = $rows->flatMap(fn ($c) => array_keys($c['sizes']))->unique();
                        $sizes = Size::displaySort($pos[$poId]->sizes->pluck('size')->filter()->merge(Size::query()->whereIn('id', $sizeIds)->get())->unique('id'));

                        return ['po' => $pos[$poId], 'rows' => $rows->values(), 'cols' => $sizes->pluck('name', 'id')->all()];
                    })->values();
            }
        }

        return view('merchandising-sfl::admin.production.transfer-challans.create', [
            'key' => $key,
            'po' => $po,
            'from' => $from,
            'to' => $to,
            'lineId' => $lineId,
            'pos' => Lookups::productionPos(),
            'lines' => Lookups::lines(),
            'problem' => $problem,
            'groups' => $groups,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize(self::P . 'add');

        [$data, $po] = $this->picked($request);
        if ($problem = $this->challans->routeProblem($po, $data['transfer'])) {
            return back()->with('error', $problem);
        }
        $challan = $this->challans->create($data['transfer'], $po, $data['from'], $data['to'], $data['line_id'] ?? null, $data['picked'], $data['remarks'] ?? null, $data['qty'] ?? null, $data);

        return redirect()->route('msfl.production.transfer-challans.show', $challan)
            ->with('success', "Challan {$challan->challan_no} made: " . number_format($challan->items()->sum('qty')) . ' pcs.');
    }

    /** The challan the ticked rows would make, printed as it would come out — not saved, no number. */
    public function preview(Request $request): View|RedirectResponse
    {
        $this->authorize(self::P . 'add');

        [$data, $po] = $this->picked($request);
        if ($problem = $this->challans->routeProblem($po, $data['transfer'])) {
            return back()->with('error', $problem);
        }
        $draft = $this->challans->draft($data['transfer'], $po, $data['from'], $data['to'], $data['line_id'] ?? null, $data['picked'], $data['remarks'] ?? null, $data['qty'] ?? null, $data);

        return view($this->printView($draft), $this->challans->paper($draft) + ['preview' => true]);
    }

    /** The ticked rows of the New Challan form, checked, and their PO. */
    private function picked(Request $request): array
    {
        $data = $request->validate([
            'transfer' => ['required', Rule::in(array_keys(TransferChallans::TYPES))],
            'order_po_id' => ['required', Rule::exists('msfl_order_pos', 'id')],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'line_id' => ['nullable', 'integer'],
            'picked' => ['required', 'array'],
            'picked.*' => ['string', 'max:5000'],
            'remarks' => ['nullable', 'string', 'max:255'],
            // Delivery / Return challan (Embroidery or Washing outside): pieces per row · size, and the outside factory.
            'qty' => ['nullable', 'array'],
            'qty.*' => ['array'],
            'qty.*.*' => ['nullable', 'integer', 'min:0'],
            'to_name' => [Rule::requiredIf(fn () => TransferChallans::kindFor((string) $request->transfer) !== 'transfer'), 'nullable', 'string', 'max:150'],
            'to_address' => ['nullable', 'string', 'max:255'],
            'to_contact' => ['nullable', 'string', 'max:50'],
            'receiver_name' => ['nullable', 'string', 'max:100'],
            'receiver_contact' => ['nullable', 'string', 'max:50'],
            'vehicle_no' => ['nullable', 'string', 'max:50'],
        ], ['picked.required' => 'Tick at least one row.', 'to_name.required' => 'Give the outside factory (To / From).']);

        return [$data, OrderPo::findOrFail($data['order_po_id'])];
    }

    /** From – to dates of the search (an old ?date= link → that one day); today when not given, swapped when reversed. */
    private function range(Request $request): array
    {
        $day = fn ($v) => rescue(fn () => Carbon::parse((string) $v)->toDateString(), null, false);
        $from = $day($request->input('from', $request->input('date'))) ?? now()->toDateString();
        $to = $day($request->input('to', $request->input('date'))) ?? $from;

        return $from <= $to ? [$from, $to] : [$to, $from];
    }

    public function show(TransferChallan $transferChallan): View
    {
        $this->authorize(self::P . 'list');

        return view('merchandising-sfl::admin.production.transfer-challans.show', $this->challans->paper($transferChallan));
    }

    /** Two copies of the same challan side by side on one A4 landscape page (cut on the dashed line). */
    public function print(TransferChallan $transferChallan): View
    {
        $this->authorize(self::P . 'list');

        return view($this->printView($transferChallan), $this->challans->paper($transferChallan));
    }

    /** In-house transfer: two copies on A4 landscape; outside Delivery / Return challan: one A4 portrait page. */
    private function printView(TransferChallan $challan): string
    {
        return 'merchandising-sfl::admin.production.transfer-challans.' . ($challan->isOutsidePaper() ? 'print-delivery' : 'print');
    }

    /** Deleting frees its entries for another challan; the number is not given again. */
    public function destroy(TransferChallan $transferChallan): RedirectResponse
    {
        $this->authorize(self::P . 'delete');

        DB::transaction(function () use ($transferChallan) {
            $transferChallan->items()->delete();
            $transferChallan->delete();
        });

        return redirect()->route('msfl.production.transfer-challans.index')->with('success', "Challan {$transferChallan->challan_no} deleted.");
    }

    /** In-house / Outside of Embroidery and Washing. */
    public function settings(Request $request): RedirectResponse
    {
        $this->authorize(self::P . 'settings');

        $data = $request->validate(['outside' => ['nullable', 'array'], 'outside.*' => [Rule::in(array_keys(TransferChallans::OUTSIDE_STAGES))]]);
        TransferChallans::saveOutside($data['outside'] ?? []);

        $out = collect(TransferChallans::outside())->filter()->keys()->map(fn ($s) => ProductionFlow::label($s));

        return back()->with('success', 'Settings saved: ' . ($out->isEmpty() ? 'everything In-house.' : $out->implode(', ') . ' Outside, the rest In-house.'));
    }
}
