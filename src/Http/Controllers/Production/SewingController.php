<?php

namespace ME\MerchandisingSfl\Http\Controllers\Production;

use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use ME\MerchandisingSfl\Http\Controllers\Controller;
use ME\MerchandisingSfl\Models\Line;
use ME\MerchandisingSfl\Models\OrderPo;
use ME\MerchandisingSfl\Models\Production\Entry;
use ME\MerchandisingSfl\Models\Production\SewingPlan;
use ME\MerchandisingSfl\Models\Size;
use ME\MerchandisingSfl\Services\ProductionFlow;
use ME\MerchandisingSfl\Services\SewingBoard;
use ME\MerchandisingSfl\Support\Lookups;

/**
 * Production → Sewing, line by line:
 *   board  — the day's Daily Production sheet (hourly output, DHU, efficiency)
 *   input  — pieces given to a line from the cutting balance (by date, size-wise)
 *   hourly — one hour's output / rework as one total for the style · color (no size
 *            labels on the garment in sewing), with the line's day plan
 *            (target, hours, SMV, operators, helpers, iron man)
 * Entries are ordinary sewing production entries (line_id, hour_slot), so
 * ProductionFlow balances, status, reports and T&A count them.
 */
class SewingController extends Controller
{
    public function __construct(private readonly ProductionFlow $flow, private readonly SewingBoard $board)
    {
    }

    /** The board, with the Line Input and Hourly Output modals. */
    public function index(Request $request): View
    {
        $this->authorize('msfl_prod_entry.list');
        $date = $this->date($request);

        return view('merchandising-sfl::admin.production.sewing.index', [
            'date' => $date,
            'board' => $this->board->rows($date, $request->integer('line_id') ?: null),
            'lines' => Lookups::lines(),
            'slots' => ProductionFlow::hourSlots(),
            'breakHour' => ProductionFlow::breakHour(),
        ] + ($request->user()?->can('msfl_prod_entry.add') ? $this->modalData($date, $request) : []));
    }

    /**
     * The last plan before this date of each line · style (lastLinePlans, line|po => figures + date) and
     * of each style on any line (lastStylePlans, po => figures + date): Hourly Output starts with what was
     * given last time when the day has no plan yet. Read only — the line set-up is not changed.
     */
    private function lastPlans(Carbon $date, $pos): array
    {
        $cols = ['target', 'working_hours', 'smv', 'operators', 'helpers', 'iron_man'];
        $plans = SewingPlan::query()->whereIn('order_po_id', $pos->pluck('id'))->whereDate('plan_date', '<', $date->toDateString())
            ->orderByDesc('plan_date')->orderByDesc('id')->get();
        $figures = fn ($p) => $p->only($cols) + ['date' => $p->plan_date->format('d-M')];

        return [
            'lastLinePlans' => $plans->unique(fn ($p) => $p->line_id . '|' . $p->order_po_id)
                ->mapWithKeys(fn ($p) => [$p->line_id . '|' . $p->order_po_id => $figures($p)]),
            'lastStylePlans' => $plans->unique('order_po_id')->mapWithKeys(fn ($p) => [$p->order_po_id => $figures($p)]),
        ];
    }

    /** Data of the two modals: POs with their size balances, the day's plans and plan defaults. */
    private function modalData(Carbon $date, Request $request): array
    {
        $pos = $this->pos();
        $lines = Lookups::lines();

        return [
            'pos' => $pos,
            'sizeNames' => Size::query()->pluck('name', 'id'),
            // po => size => [ordered, available (cutting balance), input] — Line Input is size-wise.
            'sizeRows' => $pos->mapWithKeys(fn (OrderPo $po) => [$po->id => $this->sizeRows($po)]),
            // po => [ordered, input, wip, pass] of sewing as a whole — Hourly Output is one total.
            'poTotals' => $pos->mapWithKeys(function (OrderPo $po) {
                $s = $this->flow->summary($po)['sewing'];

                return [$po->id => ['ordered' => (int) $po->sizes->sum('qty'), 'input' => $s['input'], 'wip' => $s['wip'], 'pass' => $s['pass']]];
            }),
            'plans' => SewingPlan::query()->whereDate('plan_date', $date)->get()
                ->mapWithKeys(fn ($p) => [$p->line_id . '|' . $p->order_po_id => $p->only(['target', 'working_hours', 'smv', 'operators', 'helpers', 'iron_man']) + ['layout_hours' => $p->layoutHours()]]),
            'defaults' => $pos->mapWithKeys(fn (OrderPo $po) => [$po->id => $lines->mapWithKeys(fn ($l) => [$l->id => $this->board->defaults($po, $l)])]),
        ] + $this->lastPlans($date, $pos) + [
            'selectedHour' => (int) $request->query('hour', $this->currentSlot()),
        ];
    }

    public function print(Request $request): View
    {
        $this->authorize('msfl_prod_entry.list');
        $date = $this->date($request);

        return view('merchandising-sfl::admin.production.sewing.print', [
            'date' => $date,
            'board' => $this->board->rows($date, $request->integer('line_id') ?: null),
            'slots' => ProductionFlow::hourSlots(),
            'breakHour' => ProductionFlow::breakHour(),
        ]);
    }

    /** Daily Hourly Production Report: per line × PO, output / efficiency / DHU hour by hour. */
    public function hourlyReport(Request $request): View
    {
        $this->authorize('msfl_prod_entry.list');
        $date = $this->date($request);

        return view('merchandising-sfl::admin.production.sewing.' . ($request->routeIs('*.print') ? 'hourly-report-print' : 'hourly-report'), [
            'date' => $date,
            'board' => $this->board->rows($date, $request->integer('line_id') ?: null),
            'lines' => Lookups::lines(),
            'slots' => ProductionFlow::hourSlots(),
            'breakHour' => ProductionFlow::breakHour(),
        ]);
    }

    /** Old links: the forms are modals on the board now. */
    public function inputForm(Request $request): RedirectResponse
    {
        return redirect()->route('msfl.production.sewing.index', array_filter(['date' => $request->query('entry_date'), 'modal' => 'input',
            'line' => $request->query('line_id'), 'po' => $request->query('order_po_id')]));
    }

    public function storeInput(Request $request): RedirectResponse
    {
        $this->authorize('msfl_prod_entry.add');
        $data = $request->validate($this->headerRules() + [
            'sizes' => ['required', 'array'],
            'sizes.*.input_qty' => ['nullable', 'integer', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $po = OrderPo::with('order', 'sizes')->findOrFail($data['order_po_id']);
        $lines = $this->sizeLines($po, $data['sizes'], ['input_qty']);
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['sizes' => 'Enter the input of at least one size.']);
        }

        $total = DB::transaction(function () use ($po, $lines, $data) {
            OrderPo::query()->whereKey($po->id)->lockForUpdate()->first();
            $this->check($po, $lines);
            foreach ($lines as $sizeId => $qty) {
                Entry::create($qty + [
                    'stage' => 'sewing', 'kind' => 'production', 'entry_date' => $data['entry_date'],
                    'order_po_id' => $po->id, 'size_id' => $sizeId, 'line_id' => $data['line_id'],
                    'remarks' => $data['remarks'] ?? null, 'created_by' => auth()->id(),
                ]);
            }

            return $lines->sum('input_qty');
        });

        return redirect()->route('msfl.production.sewing.index', ['date' => $data['entry_date']])
            ->with('success', "Line input saved: {$total} pcs to " . Line::find($data['line_id'])?->name . '.');
    }

    public function hourlyForm(Request $request): RedirectResponse
    {
        return redirect()->route('msfl.production.sewing.index', array_filter(['date' => $request->query('entry_date'), 'modal' => 'hourly',
            'line' => $request->query('line_id'), 'po' => $request->query('order_po_id'), 'hour' => $request->query('hour_slot')]));
    }

    public function storeHourly(Request $request): RedirectResponse
    {
        $this->authorize('msfl_prod_entry.add');
        $slots = array_diff(array_keys(ProductionFlow::hourSlots()), [ProductionFlow::breakHour()]);
        $data = $request->validate($this->headerRules() + [
            'hour_slot' => ['required', 'integer', Rule::in($slots)],
            'target' => ['required', 'integer', 'min:0'],
            'working_hours' => ['required', 'numeric', 'min:0', 'max:24'],
            'smv' => ['required', 'numeric', 'min:0'],
            'operators' => ['required', 'integer', 'min:0'],
            'helpers' => ['required', 'integer', 'min:0'],
            'iron_man' => ['nullable', 'integer', 'min:0'],
            'inspected' => ['nullable', 'integer', 'min:0'],
            'pass_qty' => ['nullable', 'integer', 'min:0'],
            'layout' => ['nullable', 'boolean'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $po = OrderPo::with('order', 'sizes')->findOrFail($data['order_po_id']);
        // Form: Inspected / Defect / Output as one total (no sizes) — Defect = Inspected − Output, kept as
        // rework (stays in the line until it passes). Inspected and Output both empty = only the line plan is saved.
        // A 0 typed in (Output 0, Inspected empty or 0) is saved as a 0 entry, so the reports show 0 for that hour.
        $lines = collect();
        if (($data['inspected'] ?? null) !== null || ($data['pass_qty'] ?? null) !== null) {
            $pass = (int) ($data['pass_qty'] ?? 0);
            $inspected = (int) ($data['inspected'] ?? $pass);
            if ($pass > $inspected) {
                throw ValidationException::withMessages(['pass_qty' => "Output {$pass} can't be more than inspected {$inspected}."]);
            }
            $lines = collect([0 => ['input_qty' => 0, 'pass_qty' => $pass, 'rework_qty' => $inspected - $pass, 'reject_qty' => 0]]); // 0 = no size
        }

        $saved = DB::transaction(function () use ($po, $lines, $data) {
            OrderPo::query()->whereKey($po->id)->lockForUpdate()->first();
            $plan = SewingPlan::query()->updateOrCreate(
                ['plan_date' => $data['entry_date'], 'line_id' => $data['line_id'], 'order_po_id' => $po->id],
                collect($data)->only(['target', 'working_hours', 'smv', 'operators', 'helpers'])->all() + ['iron_man' => (int) ($data['iron_man'] ?? 0), 'created_by' => auth()->id()],
            );
            // Layout ticked: this hour shows "Layout Running" and is left out of target / efficiency; unticked: taken off.
            $layout = array_values(array_diff($plan->layoutHours(), [(int) $data['hour_slot']]));
            if (! empty($data['layout'])) {
                $layout[] = (int) $data['hour_slot'];
                sort($layout);
            }
            $plan->update(['layout_hours' => $layout ?: null]);
            $this->check($po, $lines);
            foreach ($lines as $sizeId => $qty) {
                Entry::create($qty + [
                    'stage' => 'sewing', 'kind' => 'production', 'entry_date' => $data['entry_date'],
                    'order_po_id' => $po->id, 'size_id' => $sizeId ?: null, 'line_id' => $data['line_id'], 'hour_slot' => $data['hour_slot'],
                    'remarks' => $data['remarks'] ?? null, 'created_by' => auth()->id(),
                ]);
            }

            return $lines;
        });

        $hour = ProductionFlow::hourSlots()[$data['hour_slot']];
        $message = ($saved->isEmpty()
            ? "Line plan saved ({$hour})."
            : "{$hour}: output {$saved->sum('pass_qty')}, reject {$saved->sum('reject_qty')}, rework {$saved->sum('rework_qty')} saved.")
            . (! empty($data['layout']) ? ' Layout Running marked for this hour.' : '');

        // Save & Next Hour: back on the board with the modal open on the next hour.
        return redirect()->route('msfl.production.sewing.index', ['date' => $data['entry_date']] + ($request->boolean('add_another')
                ? ['modal' => 'hourly', 'line' => $data['line_id'], 'po' => $po->id, 'hour' => $this->nextSlot((int) $data['hour_slot'])]
                : []))
            ->with('success', $message);
    }

    // ---------------------------------------------------------------- Input Entries

    /**
     * Input Entries: Line Input saves, one row each (the sizes of one save side by side), newest first.
     * Filters: From – To (default the last 30 days), line, style.
     */
    public function inputs(Request $request): View
    {
        $this->authorize('msfl_prod_entry.list');
        $from = $request->filled('from') ? $this->date($request, 'from') : today()->subDays(30);
        $to = $request->filled('to') ? $this->date($request, 'to') : today();

        $groups = $this->inputQuery()
            ->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)
            ->when($request->filled('line_id'), fn ($q) => $q->where('line_id', $request->integer('line_id')))
            ->when($request->filled('order_po_id'), fn ($q) => $q->where('order_po_id', $request->integer('order_po_id')))
            ->with(['orderPo.order.buyer', 'orderPo.style', 'orderPo.color', 'size', 'line', 'creator'])
            ->orderByDesc('entry_date')->orderByDesc('created_at')->orderBy('id')->get()
            ->groupBy(fn (Entry $e) => $this->saveKey($e))->values();

        $perPage = $this->perPage(25);
        $page = max(1, $request->integer('page', 1));
        $rows = new \Illuminate\Pagination\LengthAwarePaginator($groups->forPage($page, $perPage)->values(), $groups->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]);
        $challans = app(\ME\MerchandisingSfl\Services\TransferChallans::class);

        return view('merchandising-sfl::admin.production.sewing.inputs', [
            'rows' => $rows,
            'icons' => $rows->getCollection()->map(fn ($g) => $challans->saveIcons($g))->all(),
            'from' => $from,
            'to' => $to,
            'lines' => Lookups::lines(),
            'pos' => Lookups::productionPos(),
        ]);
    }

    /** One Line Input save: all its sizes in one grid (qty, date, remarks); a size comes off only by its Remove button. */
    public function editInput(Entry $entry): View
    {
        $this->authorize(\ME\MerchandisingSfl\Support\ProductionEditAccess::ABILITY); // permission Production Edit
        $group = $this->saveGroup($entry);
        $po = $group->first()->orderPo->load(['order.buyer', 'style', 'color', 'sizes.size']);
        $used = app(\ME\MerchandisingSfl\Services\TransferChallans::class)->usedQty('cutting_sewing', $group->pluck('id'));
        $bySize = $group->keyBy(fn ($e) => (int) $e->size_id);

        // Every size of the PO (plus any size of the save no longer on the PO): balance without this save, its qty, on challan.
        $sizes = Size::displaySort($po->sizes->pluck('size')->filter()->merge($group->pluck('size')->filter())->unique('id'));
        $rows = $sizes->map(function (Size $s) use ($po, $group, $bySize, $used) {
            $e = $bySize->get($s->id);
            $sewing = $this->flow->summary($po, $group->pluck('id')->all(), $s->id)['sewing'];

            return [
                'size' => $s, 'entry' => $e, 'qty' => $e ? (int) $e->input_qty : null,
                'balance' => (int) $sewing['available'], 'on_challan' => $e ? (int) ($used[$e->id] ?? 0) : 0,
            ];
        })->values();

        return view('merchandising-sfl::admin.production.sewing.input-edit', [
            'entry' => $group->first(),
            'group' => $group,
            'po' => $po,
            'rows' => $rows,
            'onChallan' => (int) $used->sum(),
        ]);
    }

    public function updateInput(Request $request, Entry $entry): RedirectResponse
    {
        $this->authorize(\ME\MerchandisingSfl\Support\ProductionEditAccess::ABILITY);
        $group = $this->saveGroup($entry);
        $first = $group->first();
        $data = $request->validate([
            'entry_date' => ['required', 'date', 'before_or_equal:today'],
            'remarks' => ['nullable', 'string', 'max:255'],
            'sizes' => ['required', 'array'],
            'sizes.*.qty' => ['nullable', 'integer', 'min:0'],
            'sizes.*.remove' => ['nullable', 'boolean'],
        ]);
        $po = $first->orderPo->load('sizes.size');
        $used = app(\ME\MerchandisingSfl\Services\TransferChallans::class)->usedQty('cutting_sewing', $group->pluck('id'));
        $bySize = $group->keyBy(fn ($e) => (int) $e->size_id);
        $names = $po->sizes->pluck('size.name', 'size_id')->union($group->pluck('size.name', 'size_id'));

        // What happens to each size: keep (new qty) / remove (its Remove button) / add (a size the save didn't have).
        $errors = [];
        $keep = $remove = $add = [];
        foreach ($names as $sizeId => $name) {
            $row = $data['sizes'][$sizeId] ?? [];
            $qty = isset($row['qty']) && $row['qty'] !== '' ? (int) $row['qty'] : null;
            $e = $bySize->get((int) $sizeId);
            $onChallan = $e ? (int) ($used[$e->id] ?? 0) : 0;
            if (! $e) {
                if ($qty) {
                    $add[(int) $sizeId] = $qty;
                }
            } elseif (! empty($row['remove'])) {
                if ($onChallan > 0) {
                    $errors["sizes.{$sizeId}"] = "Size {$name}: {$onChallan} pcs are on a Cutting → Sewing challan — it can't be removed.";
                } elseif ($e->pass_qty || $e->rework_qty || $e->reject_qty) {
                    $errors["sizes.{$sizeId}"] = "Size {$name}: this entry also has output — fix it from Entries.";
                } else {
                    $remove[] = $e;
                }
            } elseif (! $qty) {
                // A 0 / empty box never takes a size off by mistake: that is the Remove button's job.
                $errors["sizes.{$sizeId}"] = "Size {$name}: enter the input qty — to take this size off, press its Remove button.";
            } elseif ($qty < $onChallan) {
                $errors["sizes.{$sizeId}"] = "Size {$name}: {$onChallan} pcs are already on a Cutting → Sewing challan — the input can't go below that.";
            } else {
                $keep[$e->id] = $qty;
            }
        }
        if (! $errors && ! $keep && ! $add) {
            $errors['sizes'] = 'Every size is removed — use Delete to delete the whole input.';
        }
        if ($used->sum() > 0 && $data['entry_date'] !== $first->entry_date->toDateString()) {
            $errors['entry_date'] = 'Pieces of this input are on a Cutting → Sewing challan — its date can\'t change.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($po, $group, $first, $bySize, $keep, $remove, $add, $data) {
            OrderPo::query()->whereKey($po->id)->lockForUpdate()->first();
            $po->load('order');
            // Balance of each size (and the PO) without this save, against its new figures.
            $ignore = $group->pluck('id')->all();
            $newBySize = $add;
            foreach ($keep as $id => $qty) {
                $newBySize[(int) $group->firstWhere('id', $id)->size_id] = $qty;
            }
            $errors = [];
            foreach ($newBySize as $sizeId => $qty) {
                foreach ($this->flow->validate($po, 'sewing', ['input_qty' => $qty, 'pass_qty' => 0, 'rework_qty' => 0, 'reject_qty' => 0], $ignore, null, $sizeId ?: null) as $message) {
                    $errors["sizes.{$sizeId}"] = $message;
                    break;
                }
            }
            $errors += $this->flow->validate($po, 'sewing', ['input_qty' => array_sum($newBySize), 'pass_qty' => 0, 'rework_qty' => 0, 'reject_qty' => 0], $ignore);
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            $common = ['entry_date' => $data['entry_date'], 'remarks' => $data['remarks'] ?? null];
            $changed = [];
            foreach ($keep as $id => $qty) {
                $e = $group->firstWhere('id', $id);
                $e->update(['input_qty' => $qty] + $common);
                $changed[] = $e;
            }
            foreach ($remove as $e) {
                $e->delete();
                $changed[] = $e;
            }
            foreach ($add as $sizeId => $qty) {
                // Same save: same creator and saved-at time, so it stays one row (and one challan row).
                $n = new Entry(['stage' => 'sewing', 'kind' => 'production', 'order_po_id' => $po->id, 'size_id' => $sizeId, 'line_id' => $first->line_id,
                    'input_qty' => $qty, 'pass_qty' => 0, 'rework_qty' => 0, 'reject_qty' => 0, 'created_by' => $first->created_by] + $common);
                $n->created_at = $first->created_at;
                $n->save();
                $changed[] = $n;
            }
            // With the new figures: does what the line already sewed still fit? (rolled back if not)
            foreach ($changed as $e) {
                if ($error = $this->flow->editBlocked($e)) {
                    throw ValidationException::withMessages(['sizes' => $error]);
                }
            }
        });

        return redirect()->route('msfl.production.sewing.inputs', ['from' => $data['entry_date'], 'to' => $data['entry_date']])
            ->with('success', 'Line input updated: ' . (array_sum($keep) + array_sum($add)) . ' pcs to ' . ($first->line->name ?? '') . '.');
    }

    /** Deletes every size of one Line Input save — not when any of it is on a Cutting → Sewing challan. */
    public function destroyInput(Entry $entry): RedirectResponse
    {
        $this->authorize('msfl_prod_entry.delete');
        $group = $this->saveGroup($entry);
        $used = (int) app(\ME\MerchandisingSfl\Services\TransferChallans::class)->usedQty('cutting_sewing', $group->pluck('id'))->sum();
        if ($used > 0) {
            return back()->with('error', "{$used} pcs of this input are on a Cutting → Sewing challan — delete the challan first.");
        }
        if ($group->contains(fn ($e) => $e->pass_qty || $e->rework_qty || $e->reject_qty)) {
            return back()->with('error', 'This input also has output figures — delete it from Entries.');
        }

        try {
            DB::transaction(function () use ($group) {
                OrderPo::query()->whereKey($group->first()->order_po_id)->lockForUpdate()->first();
                $group->each->delete();
                foreach ($group as $e) {
                    if ($error = $this->flow->editBlocked($e)) {
                        throw ValidationException::withMessages(['entry' => $error]);
                    }
                }
            });
        } catch (ValidationException $ex) {
            return back()->with('error', collect($ex->errors())->flatten()->first());
        }

        return back()->with('success', 'Line input deleted: ' . (int) $group->sum('input_qty') . ' pcs (' . ($group->first()->line->name ?? '') . ').');
    }

    /** Line Input entries: sewing input from the board (no hour). */
    private function inputQuery()
    {
        return Entry::query()->where('stage', 'sewing')->where('kind', 'production')->whereNull('hour_slot')->where('input_qty', '>', 0);
    }

    /** Entries saved together (one Line Input): same style, line, creator and saved-at time — like the challan rows. */
    private function saveKey(Entry $e): string
    {
        return $e->order_po_id . '|' . $e->created_by . '|' . $e->created_at?->format('Y-m-d H:i:s') . '|' . $e->line_id;
    }

    /** The whole save an entry belongs to (404 unless it is a Line Input entry). */
    private function saveGroup(Entry $entry)
    {
        abort_unless($entry->stage === 'sewing' && $entry->kind === 'production' && $entry->hour_slot === null && $entry->input_qty > 0, 404);

        return $this->inputQuery()->with(['orderPo', 'size', 'line'])
            ->where('order_po_id', $entry->order_po_id)->where('line_id', $entry->line_id)
            ->where('created_by', $entry->created_by)->where('created_at', $entry->created_at)
            ->orderBy('id')->get();
    }

    // ---------------------------------------------------------------- helpers

    private function headerRules(): array
    {
        return [
            'order_po_id' => ['required', Rule::exists('msfl_order_pos', 'id')],
            'entry_date' => ['required', 'date', 'before_or_equal:today'],
            'line_id' => ['required', Rule::exists('msfl_lines', 'id')->whereNull('deleted_at')],
        ];
    }

    /** Confirmed POs (sewing is on every route). */
    private function pos()
    {
        return Lookups::productionPos()->load('sizes');
    }

    /** size_id => [ordered, available (cutting balance → sewing), input (given to the lines so far)] for the Line Input form. */
    private function sizeRows(OrderPo $po): array
    {
        return $po->sizes->mapWithKeys(function ($s) use ($po) {
            $row = $this->flow->summary($po, null, $s->size_id)['sewing'];

            return [$s->size_id => ['ordered' => (int) $s->qty, 'available' => $row['available'], 'input' => $row['input']]];
        })->all();
    }

    /**
     * The form's size rows with something entered: size_id => qty fields (all four keys).
     * Only the PO's sizes count.
     */
    private function sizeLines(OrderPo $po, array $sizes, array $fields)
    {
        $poSizes = $po->sizes->pluck('size_id')->map(fn ($id) => (int) $id)->all();

        return collect($sizes)
            ->filter(fn ($row, $sizeId) => in_array((int) $sizeId, $poSizes, true))
            ->map(fn ($row) => collect(['input_qty', 'pass_qty', 'rework_qty', 'reject_qty'])
                ->mapWithKeys(fn ($k) => [$k => in_array($k, $fields, true) ? (int) ($row[$k] ?? 0) : 0])->all())
            ->filter(fn ($q) => array_sum($q) > 0)
            ->mapWithKeys(fn ($q, $sizeId) => [(int) $sizeId => $q]);
    }

    /** Balance check of every size row (size and PO total), inside the lock. */
    private function check(OrderPo $po, $lines): void
    {
        if (($po->order->status ?? null) !== 'confirmed') {
            throw ValidationException::withMessages(['order_po_id' => 'Only a confirmed order can go into production.']);
        }
        $errors = [];
        foreach ($lines as $sizeId => $qty) {
            // An hourly 0 (nothing sewn that hour) takes nothing from any balance — saved as is.
            if (array_sum($qty) === 0) {
                continue;
            }
            // 0 = the hourly output total (no size).
            foreach ($this->flow->validate($po, 'sewing', $qty, null, null, $sizeId ?: null) as $message) {
                $errors[$sizeId ? "sizes.{$sizeId}" : 'pass_qty'] = $message;
                break;
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function date(Request $request, string $key = 'date'): Carbon
    {
        try {
            return $request->filled($key) ? Carbon::parse($request->input($key))->startOfDay() : today();
        } catch (\Throwable) {
            return today();
        }
    }

    /** The hour slot running now (or the nearest one), break excluded. */
    private function currentSlot(): int
    {
        $slots = array_values(array_diff(array_keys(ProductionFlow::hourSlots()), [ProductionFlow::breakHour()]));
        $now = (int) now()->format('G');
        $past = array_filter($slots, fn ($h) => $h <= $now);

        return $past ? max($past) : $slots[0];
    }

    private function nextSlot(int $hour): int
    {
        $slots = array_values(array_diff(array_keys(ProductionFlow::hourSlots()), [ProductionFlow::breakHour()]));
        $i = array_search($hour, $slots, true);

        return $slots[$i + 1] ?? $hour;
    }
}
