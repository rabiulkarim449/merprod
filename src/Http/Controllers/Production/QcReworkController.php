<?php

namespace ME\MerchandisingSfl\Http\Controllers\Production;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use ME\MerchandisingSfl\Http\Controllers\Controller;
use ME\MerchandisingSfl\Models\OrderPo;
use ME\MerchandisingSfl\Models\Production\Entry;
use ME\MerchandisingSfl\Models\Size;
use ME\MerchandisingSfl\Services\ProductionFlow;
use ME\MerchandisingSfl\Support\Lookups;

/**
 * Production → QC and Production → Rework (two sidebar items, one controller; the
 * route's `kind` default says which). The menu opens a card per step; a card opens
 * that step's entry form.
 *   QC (kind qc)          — step-wise QC (Buyer QC is its own stage): pieces the step passed are
 *                           checked — pass / reject. No rework here.
 *   Rework (kind rework)  — rework found among the step's passed pieces (back to WIP), and / or
 *                           rework fixed: pass / reject
 * Cutting and embroidery are part-wise: the entry names the part.
 * Saved as production entries of that stage, so status, reports and T&A count them.
 */
class QcReworkController extends Controller
{
    public function __construct(private readonly ProductionFlow $flow)
    {
    }

    /** Step cards (today's figures) + the entries so far. */
    public function index(Request $request): View
    {
        $this->authorize('msfl_prod_entry.list');
        $kind = $this->kind($request);

        $today = Entry::query()->where('kind', $kind)->whereDate('entry_date', today())
            ->selectRaw('stage, SUM(pass_qty) p, SUM(rework_qty) rw, SUM(reject_qty) rj, COUNT(*) n')->groupBy('stage')->get()->keyBy('stage');

        $entries = Entry::query()->where('kind', $kind)
            ->with(['orderPo.order.buyer', 'orderPo.style', 'orderPo.color', 'size', 'line.floorLine', 'defects', 'creator'])
            ->when($request->filled('stage'), fn ($q) => $q->where('stage', $request->stage))
            ->when($request->filled('order_po_id'), fn ($q) => $q->where('order_po_id', $request->order_po_id))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('entry_date', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('entry_date', '<=', $request->to))
            ->latest('entry_date')->latest('id')->paginate($this->perPage(25))->withQueryString();

        return view('merchandising-sfl::admin.production.qc-rework.index', [
            'kind' => $kind,
            'today' => $today,
            'entries' => $entries,
            'pos' => Lookups::productionPos(),
            'stages' => self::stages($kind),
        ]);
    }

    /** Entry form of one step (picked from its card). */
    public function create(Request $request): View|RedirectResponse
    {
        $this->authorize('msfl_prod_entry.add');
        $kind = $this->kind($request);
        $stage = (string) $request->query('stage', old('stage'));
        if (! array_key_exists($stage, self::stages($kind))) {
            return redirect()->route("msfl.production.{$kind}.index");
        }

        $pos = Lookups::productionPos()->load('sizes.size')->filter(fn (OrderPo $po) => in_array($stage, $this->flow->route($po), true))->values();
        $partWise = ProductionFlow::partWise($stage);
        $sizeNames = Size::query()->pluck('name', 'id');
        // Sewing has no size-wise output: one "All sizes" row (key 0) with the PO totals.
        if ($stage === 'sewing') {
            $sizeNames[0] = 'All sizes';
            $balances = $pos->mapWithKeys(fn (OrderPo $po) => [$po->id => [0 => $this->balance($po, $stage, $this->flow->summary($po), null)]]);
            $poSizes = $pos->mapWithKeys(fn (OrderPo $po) => [$po->id => [0]]);
        }
        // po => size => [ready (passed, still here), wip (waiting, incl. rework)] — and per part for part-wise steps.
        $balances ??= $pos->mapWithKeys(fn (OrderPo $po) => [$po->id => $po->sizes->mapWithKeys(function ($ps) use ($po, $stage, $partWise) {
            $summary = $this->flow->summary($po, null, $ps->size_id);
            $b = $this->balance($po, $stage, $summary, null);
            if ($partWise) {
                $b['parts'] = collect(ProductionFlow::poParts([$po->id])[$po->id] ?? [])->merge(array_keys($summary[$stage]['parts'] ?? []))->unique()
                    ->mapWithKeys(fn ($part) => [$part => $this->balance($po, $stage, $summary, $part)])->all();
            }

            return [$ps->size_id => $b];
        })->all()]);

        return view('merchandising-sfl::admin.production.qc-rework.create', [
            'kind' => $kind,
            'stage' => $stage,
            'partWise' => $partWise,
            'pos' => $pos,
            'balances' => $balances,
            'sizes' => Size::query()->orderBy('sort_order')->get(['id', 'name']),
            'lines' => ProductionFlow::usesLine($stage) ? Lookups::lines() : collect(),
            'machines' => ProductionFlow::machines(),
            'garmentParts' => Lookups::garmentParts(),
            'selectedPo' => $request->integer('order_po_id') ?: null,
            // po => size ids in display order (XS → 3XL).
            'poSizes' => $poSizes ?? $pos->mapWithKeys(fn (OrderPo $po) => [$po->id => Size::displaySort($po->sizes->pluck('size')->filter())->pluck('id')->all()]),
            'sizeNames' => $sizeNames,
        ]);
    }

    /** ready / wip of a step (one size, optionally one part) for the form's balance box. */
    private function balance(OrderPo $po, string $stage, array $summary, ?string $part): array
    {
        $partRow = $part !== null && in_array($stage, ProductionFlow::PART_STAGES, true);

        return [
            'ready' => $this->flow->ready($po, $stage, $summary, $part),
            'wip' => $partRow ? $this->flow->partRow($summary, $stage, $part)['wip'] : $summary[$stage]['wip'],
        ];
    }

    /**
     * One entry per size from the size table (sizes[size_id][pass_qty|rework_qty|reject_qty]); the old
     * one-size form (size_id + qty fields) still works. Defect rows name their size. One bad size → nothing saved.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('msfl_prod_entry.add');
        $kind = $this->kind($request);
        $stage = (string) $request->input('stage');
        $qtyRule = ['nullable', 'integer', 'min:0'];

        $data = $request->validate([
            'stage' => ['required', Rule::in(array_keys(self::stages($kind)))],
            'order_po_id' => ['required', Rule::exists('msfl_order_pos', 'id')],
            'entry_date' => ['required', 'date', 'before_or_equal:today'],
            'size_id' => ['nullable', Rule::exists('inv_sizes', 'id')],
            'sizes' => ['nullable', 'array'],
            'sizes.*.pass_qty' => $qtyRule, 'sizes.*.rework_qty' => $qtyRule, 'sizes.*.reject_qty' => $qtyRule,
            'part_name' => [ProductionFlow::partWise($stage) ? 'required' : 'nullable', 'string', 'max:100', Rule::exists('msfl_garment_parts', 'name')->whereNull('deleted_at')],
            'line_id' => [Rule::requiredIf(ProductionFlow::usesLine($stage)), 'nullable', Rule::exists('msfl_lines', 'id')->whereNull('deleted_at')],
            'pass_qty' => $qtyRule, 'rework_qty' => $qtyRule, 'reject_qty' => $qtyRule,
            'remarks' => ['nullable', 'string', 'max:255'],
            'defects' => ['nullable', 'array'],
            'defects.*.size_id' => ['nullable', 'integer'],
            'defects.*.type' => ['nullable', 'in:reject,rework'],
            'defects.*.severity' => ['nullable', 'in:critical,major,minor'],
            'defects.*.part_name' => ['nullable', 'string', 'max:100', Rule::exists('msfl_garment_parts', 'name')->whereNull('deleted_at')],
            'defects.*.machine_id' => ['nullable', 'integer', Rule::exists('inv_machines', 'id')],
            'defects.*.defect' => ['nullable', 'string', 'max:150'],
            'defects.*.qty' => ['nullable', 'integer', 'min:0'],
        ]);

        $qc = $kind === 'qc';
        $part = ProductionFlow::partWise($stage) ? trim($data['part_name']) : null;
        $usesLine = ProductionFlow::usesLine($stage);

        // QC: passed pieces checked — pass (counted only) / reject. Rework: found (passed → WIP), fixed pass / reject.
        $bySize = $data['sizes'] ?? (! empty($data['size_id']) ? [$data['size_id'] => $data] : []);
        // Sewing: one total (key 0 = no size), whatever key the form used.
        $sewing = $stage === 'sewing';
        if ($sewing) {
            $bySize = $bySize ? [0 => collect($bySize)->reduce(fn ($t, $q) => collect(['pass_qty', 'rework_qty', 'reject_qty'])
                ->mapWithKeys(fn ($k) => [$k => (int) ($t[$k] ?? 0) + (int) ($q[$k] ?? 0)])->all(), [])]
                : [0 => $data];
        }
        $rows = collect($bySize)->mapWithKeys(fn ($q, $sizeId) => [(int) $sizeId => [
            'input_qty' => 0,
            'pass_qty' => (int) ($q['pass_qty'] ?? 0),
            'rework_qty' => $qc ? 0 : (int) ($q['rework_qty'] ?? 0),
            'reject_qty' => (int) ($q['reject_qty'] ?? 0),
        ]])->filter(fn ($q) => array_sum($q) > 0);
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['sizes' => $qc ? 'Enter the checked pass and / or reject of at least one size.' : 'Enter the rework found or fixed of at least one size.']);
        }

        $defects = collect($data['defects'] ?? [])
            ->filter(fn ($d) => (int) ($d['qty'] ?? 0) > 0 && in_array($d['type'] ?? null, $qc ? ['reject'] : ['reject', 'rework'], true))
            ->map(fn ($d) => ['size_id' => $sewing ? 0 : (int) (($d['size_id'] ?? null) ?: ($rows->count() === 1 ? $rows->keys()->first() : 0))] + $d)
            ->groupBy('size_id');
        if (! $sewing && $defects->has(0)) {
            throw ValidationException::withMessages(['defects' => 'Pick the size of every reject / rework row.']);
        }
        if ($missing = \ME\MerchandisingSfl\Models\Production\EntryDefect::missingSeverity($defects->flatten(1))) {
            throw ValidationException::withMessages(['defects' => $missing]);
        }

        $po = OrderPo::with('order')->findOrFail($data['order_po_id']);

        $saved = DB::transaction(function () use ($po, $stage, $qc, $part, $rows, $defects, $data, $usesLine) {
            OrderPo::query()->whereKey($po->id)->lockForUpdate()->first();

            $saved = collect();
            // One size at a time: each check sees the sizes already saved above it.
            foreach ($rows as $sizeId => $qty) {
                $sizeDefects = $defects->get($sizeId, collect());
                $errors = $this->balanceErrors($po, $stage, $qc, $part, $sizeId, $qty) + $this->flow->defectErrors($sizeDefects, $qty);
                if ($errors) {
                    throw ValidationException::withMessages(["sizes.{$sizeId}" => ($sizeId ? 'Size ' . (Size::find($sizeId)->name ?? $sizeId) : 'All sizes') . ': ' . implode(' ', $errors)]);
                }

                $entry = Entry::create($qty + [
                    'stage' => $stage,
                    'kind' => $qc ? 'qc' : 'rework',
                    'entry_date' => $data['entry_date'],
                    'order_po_id' => $po->id,
                    'size_id' => $sizeId ?: null,
                    'part_name' => $part,
                    'line_id' => $usesLine ? $data['line_id'] : null,
                    'remarks' => $data['remarks'] ?? null,
                    'created_by' => auth()->id(),
                ]);
                foreach ($sizeDefects as $d) {
                    $entry->defects()->create([
                        'type' => $d['type'],
                    'severity' => $d['severity'] ?? null,
                        'part_name' => filled($d['part_name'] ?? null) ? trim($d['part_name']) : $part,
                        'machine_id' => $d['machine_id'] ?? null,
                        'defect' => $d['defect'] ?? null,
                        'qty' => (int) $d['qty'],
                    ]);
                }
                $saved->push($entry);
            }

            return $saved;
        });

        $what = $qc
            ? 'QC — pass ' . $saved->sum('pass_qty') . ', reject ' . $saved->sum('reject_qty')
            : 'rework — found ' . $saved->sum('rework_qty') . ', pass ' . $saved->sum('pass_qty') . ', reject ' . $saved->sum('reject_qty');

        return redirect()->route("msfl.production.{$kind}." . ($request->boolean('add_another') ? 'create' : 'index'),
            $request->boolean('add_another') ? ['order_po_id' => $po->id, 'stage' => $stage] : [])
            ->with('success', ProductionFlow::label($stage) . ($part ? " ({$part})" : '') . " {$what} saved for {$saved->count()} size(s).");
    }

    /**
     * Fixing a QC / Rework entry's figures (permission Production Edit). Step, PO, size, part and line stay as
     * entered — delete and re-add the entry if those are wrong. Checked against the balance without this entry.
     */
    public function edit(Request $request, Entry $entry): View
    {
        $this->authorize(\ME\MerchandisingSfl\Support\ProductionEditAccess::ABILITY);
        $kind = $this->kind($request);
        abort_unless($entry->kind === $kind, 404);

        $entry->load(['orderPo.order.buyer', 'orderPo.style', 'orderPo.color', 'size', 'line', 'defects']);

        return view('merchandising-sfl::admin.production.qc-rework.edit', [
            'kind' => $kind,
            'entry' => $entry,
            'garmentParts' => Lookups::garmentParts(),
            'machines' => ProductionFlow::machines(),
        ]);
    }

    public function update(Request $request, Entry $entry): RedirectResponse
    {
        $this->authorize(\ME\MerchandisingSfl\Support\ProductionEditAccess::ABILITY);
        $kind = $this->kind($request);
        abort_unless($entry->kind === $kind, 404);
        $qc = $kind === 'qc';

        $data = $request->validate([
            'entry_date' => ['required', 'date', 'before_or_equal:today'],
            'pass_qty' => ['nullable', 'integer', 'min:0'],
            'rework_qty' => ['nullable', 'integer', 'min:0'],
            'reject_qty' => ['nullable', 'integer', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:255'],
            'defects' => ['nullable', 'array'],
            'defects.*.type' => ['nullable', 'in:reject,rework'],
            'defects.*.severity' => ['nullable', 'in:critical,major,minor'],
            'defects.*.part_name' => ['nullable', 'string', 'max:100', Rule::exists('msfl_garment_parts', 'name')->whereNull('deleted_at')],
            'defects.*.machine_id' => ['nullable', 'integer', Rule::exists('inv_machines', 'id')],
            'defects.*.defect' => ['nullable', 'string', 'max:150'],
            'defects.*.qty' => ['nullable', 'integer', 'min:0'],
        ]);

        $qty = [
            'input_qty' => 0,
            'pass_qty' => (int) ($data['pass_qty'] ?? 0),
            'rework_qty' => $qc ? 0 : (int) ($data['rework_qty'] ?? 0),
            'reject_qty' => (int) ($data['reject_qty'] ?? 0),
        ];
        $defects = collect($data['defects'] ?? [])
            ->filter(fn ($d) => (int) ($d['qty'] ?? 0) > 0 && in_array($d['type'] ?? null, $qc ? ['reject'] : ['reject', 'rework'], true))->values();
        if ($missing = \ME\MerchandisingSfl\Models\Production\EntryDefect::missingSeverity($defects)) {
            throw ValidationException::withMessages(['defects' => $missing]);
        }

        DB::transaction(function () use ($entry, $qc, $qty, $defects, $data) {
            $po = OrderPo::with('order')->lockForUpdate()->findOrFail($entry->order_po_id);
            $errors = $this->balanceErrors($po, $entry->stage, $qc, $entry->part_name, (int) $entry->size_id, $qty, $entry->id)
                + $this->flow->defectErrors($defects, $qty);
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            $entry->update($qty + ['entry_date' => $data['entry_date'], 'remarks' => $data['remarks'] ?? null]);
            // With the new figures: does what later entries already took still fit? (rolled back if not)
            if ($error = $this->flow->editBlocked($entry->fresh())) {
                throw ValidationException::withMessages(['pass_qty' => $error]);
            }
            $entry->defects()->delete();
            foreach ($defects as $d) {
                $entry->defects()->create([
                    'type' => $d['type'],
                    'severity' => $d['severity'] ?? null,
                    'part_name' => filled($d['part_name'] ?? null) ? trim($d['part_name']) : $entry->part_name,
                    'machine_id' => $d['machine_id'] ?? null,
                    'defect' => $d['defect'] ?? null,
                    'qty' => (int) $d['qty'],
                ]);
            }
        });

        $what = $qc ? "pass {$entry->pass_qty}, reject {$entry->reject_qty}" : "found {$entry->rework_qty}, pass {$entry->pass_qty}, reject {$entry->reject_qty}";

        return redirect()->route("msfl.production.{$kind}.index")
            ->with('success', ProductionFlow::label($entry->stage) . ($entry->part_name ? " ({$entry->part_name})" : '') . ' ' . ProductionFlow::KINDS[$kind] . " entry updated: {$what}.");
    }

    public function destroy(Entry $entry): RedirectResponse
    {
        $this->authorize('msfl_prod_entry.delete');
        abort_unless($entry->kind === request()->route('kind'), 404);

        if ($error = $this->flow->deleteBlocked($entry)) {
            return back()->with('error', $error);
        }

        $entry->delete();

        return back()->with('success', ProductionFlow::label($entry->stage) . ' ' . ProductionFlow::KINDS[$entry->kind] . ' entry deleted.');
    }

    /**
     * Steps per screen: QC is step-wise (Buyer QC is its own stage and checks the packed goods; packing has no step QC),
     * Rework covers every step that can hold rework, Buyer QC included.
     */
    public static function stages(string $kind): array
    {
        $all = ['cutting' => 'Cutting'] + collect(ProductionFlow::STAGES)->map(fn ($s) => $s[0])->all();

        return collect($all)->except($kind === 'qc' ? ['final_qc', 'packing'] : ['packing'])->all();
    }

    private function kind(Request $request): string
    {
        return $request->route('kind') === 'rework' ? 'rework' : 'qc';
    }

    /** $exclude: the entry being edited — its own pieces don't count against it. */
    private function balanceErrors(OrderPo $po, string $stage, bool $qc, ?string $part, int $sizeId, array $qty, ?int $exclude = null): array
    {
        if (($po->order->status ?? null) !== 'confirmed') {
            return ['order_po_id' => 'Only a confirmed order can go into production.'];
        }
        if (! in_array($stage, $this->flow->route($po), true)) {
            return ['order_po_id' => 'This PO has no ' . strtolower(ProductionFlow::label($stage)) . ' on its route.'];
        }
        // Sewing has no size-wise output: only the PO total counts (size 0 = no size).
        $sizeWise = ! ($stage === 'sewing' || ! $sizeId);
        if ($sizeWise && ! $po->sizes()->where('size_id', $sizeId)->exists()) {
            return ['size_id' => 'This size is not in the PO.'];
        }

        // The size's balance and the PO total (older entries may have no size) — the smaller one counts.
        $total = $this->balance($po, $stage, $this->flow->summary($po, $exclude), $part);
        $size = $sizeWise ? $this->balance($po, $stage, $this->flow->summary($po, $exclude, $sizeId), $part) : $total;
        $label = ProductionFlow::label($stage) . ($part ? " ({$part})" : '') . ($sizeWise ? ' size ' . (Size::find($sizeId)->name ?? '') : '');

        $ready = min($size['ready'], $total['ready']);
        if ($qc) {
            if ($qty['pass_qty'] + $qty['reject_qty'] === 0) {
                return ['pass_qty' => 'Enter the checked pass and / or reject quantity.'];
            }
            if ($qty['pass_qty'] + $qty['reject_qty'] > $ready) {
                return ['pass_qty' => 'Pass + reject is ' . ($qty['pass_qty'] + $qty['reject_qty']) . " pcs but only {$ready} passed pcs are still in {$label} (the rest moved on)."];
            }

            return [];
        }

        if ($qty['rework_qty'] + $qty['pass_qty'] + $qty['reject_qty'] === 0) {
            return ['rework_qty' => 'Enter the rework found and / or how many reworked pcs passed or were rejected.'];
        }
        if ($qty['rework_qty'] > $ready) {
            return ['rework_qty' => "Rework found is {$qty['rework_qty']} pcs but only {$ready} passed pcs are still in {$label} (the rest moved on)."];
        }
        // Fixed pieces come from what is waiting, including the rework found in this entry.
        $wip = min($size['wip'], $total['wip']) + $qty['rework_qty'];
        if ($qty['pass_qty'] + $qty['reject_qty'] > $wip) {
            return ['pass_qty' => 'Pass + reject is ' . ($qty['pass_qty'] + $qty['reject_qty']) . " pcs but only {$wip} pcs are in rework in {$label}."];
        }

        return [];
    }
}
