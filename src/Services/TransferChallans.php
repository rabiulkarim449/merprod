<?php

namespace ME\MerchandisingSfl\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ME\MerchandisingSfl\Models\OrderPo;
use ME\MerchandisingSfl\Models\ReportInput;
use ME\MerchandisingSfl\Models\Size;
use ME\MerchandisingSfl\Models\Production\Entry;
use ME\MerchandisingSfl\Models\Production\TransferChallan;
use ME\MerchandisingSfl\Models\Production\TransferChallanItem;

/**
 * Production → Transfer Challan: the paper for pieces handed from one section to the next,
 * made from entries already saved (nothing about the entries or their balances changes).
 *
 *   transfer key => from, to, the entries it reads (stage + column), hourly or not,
 *                   the stage whose In-house / Outside setting applies, signatures.
 *
 * A challan holds the entries picked on its page: one save (one transfer), all of a day,
 * or the hours of a day (sewing output, one total per hour — sewing output has no size).
 * An entry's pieces go on one challan of a transfer only; the challan keeps a copy of its rows.
 */
class TransferChallans
{
    private const SEW_SIGN = [['Sewing Supervisor', 'Line Chief/ Incharge'], ['Factory Manager', 'Planning Manager']];

    public const TYPES = [
        'cutting_embroidery' => [
            'from' => 'Cutting', 'to' => 'Embroidery', 'stage' => 'embroidery', 'col' => 'input_qty', 'hourly' => false,
            'source' => 'Embroidery → Send to Embroidery', 'pair' => 'embroidery_cutting', 'outside' => 'embroidery', 'dir' => 'send',
            'sign' => [['Cutting Incharge', 'Cutting Manager'], ['Planning Manager', 'PM'], ['Embroidery Incharge', 'Embroidery Manager']],
        ],
        'embroidery_cutting' => [
            'from' => 'Embroidery', 'to' => 'Cutting', 'stage' => 'embroidery', 'col' => 'pass_qty', 'hourly' => false,
            'source' => 'Embroidery → Return to Cutting', 'pair' => 'cutting_embroidery', 'outside' => 'embroidery', 'dir' => 'return',
            'sign' => [['Cutting Incharge', 'Cutting Manager'], ['Planning Manager', 'PM'], ['Embroidery Incharge', 'Embroidery Manager']],
        ],
        'cutting_sewing' => [
            'from' => 'Cutting', 'to' => 'Sewing', 'stage' => 'sewing', 'col' => 'input_qty', 'hourly' => false,
            'source' => 'Sewing → Line Input',
            'sign' => [['Cutting Incharge', 'Cutting Manager'], ['Planning Manager', 'PM'], ['Sewing Inputman', 'Line Chief/ Incharge']],
        ],
        'sewing_washing_hourly' => [
            'from' => 'Sewing', 'to' => 'Washing', 'stage' => 'sewing', 'col' => 'pass_qty', 'hourly' => true, 'next' => 'washing',
            'source' => 'Sewing → Hourly Output (one total per hour)', 'outside' => 'washing', 'dir' => 'send',
            'sign' => [...self::SEW_SIGN, ['Washing Incharge', 'QC Inc/ Manager']],
        ],
        'sewing_washing' => [
            'from' => 'Sewing', 'to' => 'Washing', 'stage' => 'washing', 'col' => 'input_qty', 'hourly' => false,
            'source' => 'Washing → Send to Washing', 'outside' => 'washing', 'dir' => 'send',
            'sign' => [...self::SEW_SIGN, ['Washing Incharge', 'QC Inc/ Manager']],
        ],
        'washing_finishing' => [
            'from' => 'Washing', 'to' => 'Finishing', 'stage' => 'washing', 'col' => 'pass_qty', 'hourly' => false,
            'source' => 'Washing → Receive from Washing', 'outside' => 'washing', 'dir' => 'return',
            'sign' => [['Washing Incharge', 'Washing Manager'], ['Factory Manager', 'Planning Manager'], ['Finishing Incharge', 'QC Inc/ Manager']],
        ],
        'sewing_finishing_hourly' => [
            'from' => 'Sewing', 'to' => 'Finishing', 'stage' => 'sewing', 'col' => 'pass_qty', 'hourly' => true, 'next' => 'finishing',
            'source' => 'Sewing → Hourly Output (one total per hour)',
            'sign' => [...self::SEW_SIGN, ['Finishing Incharge', 'QC Inc/ Manager']],
        ],
        'sewing_finishing' => [
            'from' => 'Sewing', 'to' => 'Finishing', 'stage' => 'finishing', 'col' => 'input_qty', 'hourly' => false, 'previous' => 'sewing',
            'source' => 'Finishing → Receive in Finishing',
            'sign' => [...self::SEW_SIGN, ['Finishing Incharge', 'QC Inc/ Manager']],
        ],
    ];

    /** The transfers each department's list shows a Challan icon for (only those on the style's route). */
    public const LIST_TRANSFERS = [
        'cutting' => ['cutting_embroidery', 'cutting_sewing'],
        'embroidery' => ['cutting_embroidery', 'embroidery_cutting'],
        'sewing' => ['cutting_sewing', 'sewing_washing_hourly', 'sewing_finishing_hourly'],
        'washing' => ['sewing_washing', 'washing_finishing'],
        'finishing' => ['sewing_finishing', 'washing_finishing'],
    ];

    /** Stages that can be done outside the factory (Settings). */
    public const OUTSIDE_STAGES = ['embroidery' => 'Embroidery', 'washing' => 'Washing'];

    private const SETTINGS_REPORT = '_production_settings';

    public function __construct(private readonly ProductionFlow $flow)
    {
    }

    public static function label(string $key): string
    {
        $t = self::TYPES[$key] ?? null;

        return $t ? $t['from'] . ' → ' . $t['to'] . ($t['hourly'] ? ' (Hourly)' : '') : $key;
    }

    /** stage => true when it is done outside the factory. Every stage is In-house until set. */
    public static function outside(): array
    {
        $saved = ReportInput::query()->where('report', self::SETTINGS_REPORT)->where('row_key', 'outside')->pluck('value', 'field')->all();

        return collect(self::OUTSIDE_STAGES)->map(fn ($l, $stage) => ($saved[$stage] ?? '') === '1')->all();
    }

    public static function saveOutside(array $stages): void
    {
        foreach (array_keys(self::OUTSIDE_STAGES) as $stage) {
            ReportInput::put(self::SETTINGS_REPORT, 'outside', $stage, in_array($stage, $stages, true) ? '1' : null);
        }
    }

    public static function isOutside(string $key): bool
    {
        $stage = self::TYPES[$key]['outside'] ?? null;

        return $stage && (self::outside()[$stage] ?? false);
    }

    /**
     * The paper a new challan of this transfer is: Embroidery / Washing done outside (Settings) →
     * delivery (sent out) or return (back in); otherwise an in-house transfer challan.
     */
    public static function kindFor(string $key): string
    {
        if (! self::isOutside($key)) {
            return 'transfer';
        }

        return (self::TYPES[$key]['dir'] ?? 'send') === 'return' ? 'return' : 'delivery';
    }

    /** Pieces of each entry already on challans of a transfer: entry id => pcs. */
    private function usedQty(string $key, $entryIds): Collection
    {
        return TransferChallanItem::query()->where('transfer', $key)->whereIn('entry_id', $entryIds)
            ->groupBy('entry_id')->selectRaw('entry_id, SUM(qty) AS q')->pluck('q', 'entry_id')->map(fn ($q) => (int) $q);
    }

    /** Why the style doesn't take this transfer (its route), or null when it does. */
    public function routeProblem(OrderPo $po, string $key): ?string
    {
        $t = self::TYPES[$key];
        $route = $this->flow->route($po);
        if (! in_array($t['stage'], $route, true)) {
            return 'This style has no ' . ProductionFlow::label($t['stage']) . ' on its route.';
        }
        if (! empty($t['next']) && $this->flow->next($po, 'sewing') !== $t['next']) {
            return 'This style goes Sewing → ' . ProductionFlow::label((string) $this->flow->next($po, 'sewing')) . ', not → ' . $t['to'] . '.';
        }
        if (! empty($t['previous']) && $this->flow->previous($po, $t['stage']) !== $t['previous']) {
            return 'This style comes to ' . $t['to'] . ' from ' . ProductionFlow::label((string) $this->flow->previous($po, $t['stage'])) . ', not from ' . $t['from'] . '.';
        }

        return null;
    }

    /** The entries a transfer reads between two dates (one style / one line only when given). */
    private function entryQuery(string $key, ?OrderPo $po, string $from, string $to, ?int $lineId)
    {
        $t = self::TYPES[$key];

        return Entry::query()->where('stage', $t['stage'])->where('kind', 'production')
            ->when($po, fn ($q) => $q->where('order_po_id', $po->id))
            ->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)->where($t['col'], '>', 0)
            ->when($t['hourly'], fn ($q) => $q->whereNotNull('hour_slot'))
            ->when($lineId, fn ($q) => $q->where('line_id', $lineId));
    }

    /**
     * What can go on a challan: one row per save (entries saved together), or per date · hour · line
     * for hourly transfers. Each: po (order_po_id), key (entry ids), date, label, sizes
     * [size_id(0 = no size) => pcs not on a challan yet], total (of those), entered (all its pcs), line, part,
     * remarks, and taken (the challans its pieces are already on — a row is done when nothing is left).
     * No style given → every style's rows (the caller keeps only styles whose route takes the transfer).
     */
    public function candidates(string $key, ?OrderPo $po, string $from, string $to, ?int $lineId = null): Collection
    {
        $t = self::TYPES[$key];
        $entries = $this->entryQuery($key, $po, $from, $to, $lineId)->with('line')
            ->orderBy('entry_date')->orderBy('hour_slot')->orderBy('id')->get();
        $items = TransferChallanItem::query()->where('transfer', $key)->whereIn('entry_id', $entries->pluck('id'))
            ->with('challan:id,challan_no')->get()->groupBy('entry_id');
        $hours = ProductionFlow::hourSlots();

        $groups = $t['hourly']
            ? $entries->groupBy(fn ($e) => $e->order_po_id . '|' . $e->entry_date->format('Y-m-d') . '|' . $e->hour_slot . '|' . $e->line_id)
            : $entries->groupBy(fn ($e) => $e->order_po_id . '|' . $e->created_by . '|' . $e->created_at?->format('Y-m-d H:i:s') . '|' . $e->line_id . '|' . $e->part_name);

        return $groups->map(function (Collection $g) use ($t, $items, $hours) {
            $first = $g->first();
            $sizes = [];
            $entered = 0;
            foreach ($g as $e) {
                $left = max(0, (int) $e->{$t['col']} - (int) $items->get($e->id, collect())->sum('qty'));
                $entered += (int) $e->{$t['col']};
                $sizes[(int) $e->size_id] = ($sizes[(int) $e->size_id] ?? 0) + $left;
            }
            $takenBy = $g->flatMap(fn ($e) => $items->get($e->id, collect())->pluck('challan'))->filter()->unique('id')->values();

            return [
                'po' => (int) $first->order_po_id,
                'key' => $g->pluck('id')->implode(','),
                'date' => $first->entry_date,
                'label' => $t['hourly'] ? ($hours[$first->hour_slot] ?? $first->hour_slot) : 'Saved ' . $first->created_at?->format('h:i A'),
                'hour' => $first->hour_slot,
                'line' => $first->line?->name,
                'part' => $first->part_name,
                'remarks' => $g->pluck('remarks')->filter()->unique()->implode('; '),
                'sizes' => $sizes,
                'total' => array_sum($sizes),
                'entered' => $entered,
                'taken' => $takenBy,
            ];
        })->values();
    }

    /**
     * Challan icons of a department's list, one row per PO: po id => icons of the transfers on its
     * route. An icon (see icon()) opens New Challan for what is not on a challan yet, else the challan
     * (or the PO's challans of the transfer when there are more).
     */
    public function poIcons(string $stage, Collection $pos): array
    {
        $icons = [];
        foreach (self::LIST_TRANSFERS[$stage] ?? [] as $key) {
            $ok = $pos->filter(fn (OrderPo $po) => ! $this->routeProblem($po, $key));
            if ($ok->isEmpty()) {
                continue;
            }
            $t = self::TYPES[$key];
            $used = DB::table('msfl_prod_transfer_challan_items')->where('transfer', $key)->groupBy('entry_id')->selectRaw('entry_id, SUM(qty) AS q');
            $stats = DB::table('msfl_prod_entries as e')
                ->leftJoinSub($used, 'u', 'u.entry_id', '=', 'e.id')
                ->where('e.stage', $t['stage'])->where('e.kind', 'production')->whereNull('e.deleted_at')->where('e.' . $t['col'], '>', 0)
                ->when($t['hourly'], fn ($q) => $q->whereNotNull('e.hour_slot'))
                ->whereIn('e.order_po_id', $ok->pluck('id'))
                ->groupBy('e.order_po_id')
                ->selectRaw("e.order_po_id, COUNT(*) AS n, SUM(CASE WHEN COALESCE(u.q, 0) < e.{$t['col']} THEN 1 ELSE 0 END) AS free,
                    SUM(CASE WHEN COALESCE(u.q, 0) < e.{$t['col']} THEN e.{$t['col']} - COALESCE(u.q, 0) ELSE 0 END) AS pending,
                    MIN(e.entry_date) AS d1, MAX(e.entry_date) AS d2")
                ->get()->keyBy('order_po_id');
            $papers = DB::table('msfl_prod_transfer_challan_items as i')->join('msfl_prod_entries as e', 'e.id', '=', 'i.entry_id')
                ->where('i.transfer', $key)->whereIn('e.order_po_id', $ok->pluck('id'))
                ->groupBy('e.order_po_id')->selectRaw('e.order_po_id, COUNT(DISTINCT i.transfer_challan_id) AS challans, MIN(i.transfer_challan_id) AS challan_id')
                ->get()->keyBy('order_po_id');
            foreach ($ok as $po) {
                $row = $stats->get($po->id);
                $paper = $papers->get($po->id);
                $icons[$po->id][] = match (true) {
                    ! $row => $this->icon($key, 'none', null, 'nothing sent yet'),
                    $row->free > 0 => $this->icon($key, 'open', route('msfl.production.transfer-challans.create', [
                        'transfer' => $key, 'order_po_id' => $po->id,
                        'from' => Carbon::parse($row->d1)->toDateString(), 'to' => Carbon::parse($row->d2)->toDateString(),
                    ]), ! $paper ? 'no challan yet — click to make' : number_format((int) $row->pending) . ' pcs challan pending — click to make'),
                    $paper && $paper->challans == 1 => $this->icon($key, 'done', route('msfl.production.transfer-challans.show', $paper->challan_id), 'challan done — click to view'),
                    default => $this->icon($key, 'done', route('msfl.production.transfer-challans.index', ['transfer' => $key, 'order_po_id' => $po->id]), ($paper->challans ?? 0) . ' challans done — click to see them'),
                };
            }
        }

        return $icons;
    }

    /**
     * Challan icons of an entry-by-entry list: entry id => icons — the challan it is on, else New
     * Challan for its style, date (and line). Only production entries of a transfer on the style's route.
     */
    public function entryIcons(Collection $entries): array
    {
        $entries = $entries->where('kind', 'production');
        $taken = TransferChallanItem::query()->whereIn('entry_id', $entries->pluck('id'))->with('challan:id,challan_no')->get()
            ->groupBy(fn ($i) => $i->transfer . '|' . $i->entry_id);
        $routeOk = [];
        $icons = [];
        foreach ($entries as $e) {
            foreach (self::TYPES as $key => $t) {
                if ($t['stage'] !== $e->stage || (int) $e->{$t['col']} <= 0 || ($t['hourly'] && $e->hour_slot === null) || ! $e->orderPo) {
                    continue;
                }
                $routeOk[$key . '|' . $e->order_po_id] ??= ! $this->routeProblem($e->orderPo, $key);
                if (! $routeOk[$key . '|' . $e->order_po_id]) {
                    continue;
                }
                $on = $taken->get($key . '|' . $e->id, collect());
                $left = (int) $e->{$t['col']} - (int) $on->sum('qty');
                $papers = $on->pluck('challan')->filter()->unique('id');
                $date = $e->entry_date->toDateString();
                $icons[$e->id][] = match (true) {
                    $left > 0 => $this->icon($key, 'open', route('msfl.production.transfer-challans.create', array_filter([
                        'transfer' => $key, 'order_po_id' => $e->order_po_id, 'from' => $date, 'to' => $date, 'line_id' => $e->line_id,
                    ])), $papers->isEmpty() ? 'no challan yet — click to make' : number_format($left) . ' pcs challan pending — click to make'),
                    $papers->count() === 1 => $this->icon($key, 'done', route('msfl.production.transfer-challans.show', $papers->first()->id), 'challan ' . $papers->first()->challan_no . ' — click to view'),
                    default => $this->icon($key, 'done', route('msfl.production.transfer-challans.index', ['transfer' => $key, 'order_po_id' => $e->order_po_id]), 'challans ' . $papers->pluck('challan_no')->implode(', ') . ' — click to see them'),
                };
            }
        }

        return $icons;
    }

    /** state: none (nothing sent: grey, no link) · open (some not on a challan: New Challan) · done (all on challans). */
    private function icon(string $key, string $state, ?string $url, string $note): array
    {
        $t = self::TYPES[$key];

        return [
            'key' => $key,
            'state' => $state,
            'url' => $url,
            'short' => mb_substr($t['from'], 0, 1) . '→' . mb_substr($t['to'], 0, 1),
            'title' => self::label($key) . ': ' . $note,
        ];
    }

    /** Party fields of a delivery / return challan (the outside factory, receiver, vehicle). */
    public const PARTY_FIELDS = ['to_name', 'to_address', 'to_contact', 'receiver_name', 'receiver_contact', 'vehicle_no'];

    /** Makes a challan from the picked candidate keys (comma-separated entry ids); its date is the last entry's. */
    public function create(string $key, OrderPo $po, string $from, string $to, ?int $lineId, array $picked, ?string $remarks, ?array $qty = null, array $party = []): TransferChallan
    {
        return DB::transaction(function () use ($key, $po, $from, $to, $lineId, $picked, $remarks, $qty, $party) {
            OrderPo::query()->whereKey($po->id)->lockForUpdate()->first();
            $draft = $this->draft($key, $po, $from, $to, $lineId, $picked, $remarks, $qty, $party);

            $challan = TransferChallan::create(collect($draft->getAttributes())->except(['challan_no'])->all()
                + ['challan_no' => TransferChallan::nextNo(Carbon::parse($draft->challan_date), $draft->kind)]);
            foreach ($draft->items as $item) {
                $challan->items()->create($item->getAttributes());
            }

            return $challan;
        });
    }

    /**
     * The challan the picked rows would make, not saved (no number, items not stored) — for Preview,
     * and what create() saves. Rows must be of this transfer / style / dates with pieces not on a challan yet.
     * Delivery / return challans: $qty [candidate key => [size id => pcs]] may give fewer pieces than
     * are left (never more); the rest stays for another challan. In-house transfers take all that is left.
     */
    public function draft(string $key, OrderPo $po, string $from, string $to, ?int $lineId, array $picked, ?string $remarks, ?array $qty = null, array $party = []): TransferChallan
    {
        $t = self::TYPES[$key];
        $kind = self::kindFor($key);
        $groups = collect($picked)->mapWithKeys(fn ($k) => [(string) $k => collect(explode(',', (string) $k))->map(fn ($id) => (int) $id)->filter()->unique()->values()])
            ->filter(fn ($ids) => $ids->isNotEmpty());
        $ids = $groups->flatten()->unique()->values();
        if ($ids->isEmpty()) {
            throw ValidationException::withMessages(['picked' => 'Tick at least one row.']);
        }
        $entries = $this->entryQuery($key, $po, $from, $to, $lineId)->whereIn('id', $ids)->orderBy('id')->get()->keyBy('id');
        if ($entries->count() !== $ids->count()) {
            throw ValidationException::withMessages(['picked' => 'Some rows are not entries of this transfer, style and dates any more — open the page again.']);
        }
        $used = $this->usedQty($key, $ids);
        $left = $entries->map(fn ($e) => max(0, (int) $e->{$t['col']} - (int) ($used[$e->id] ?? 0)));

        // Pieces per entry: all that is left, or (delivery / return) the size's given pcs spread over its entries.
        $take = [];
        foreach ($groups as $gKey => $gIds) {
            foreach ($gIds->map(fn ($id) => $entries[$id])->groupBy(fn ($e) => (int) $e->size_id) as $sizeId => $sizeEntries) {
                $room = $sizeEntries->sum(fn ($e) => $left[$e->id]);
                $want = $room;
                if ($kind !== 'transfer' && $qty !== null && isset($qty[$gKey][$sizeId])) {
                    $want = (int) $qty[$gKey][$sizeId];
                    if ($want < 0 || $want > $room) {
                        throw ValidationException::withMessages(['qty' => "A size's pieces can be 0 to {$room} (what is left of the entry), not {$want}."]);
                    }
                }
                foreach ($sizeEntries as $e) {
                    $n = min($want, $left[$e->id]);
                    $take[$e->id] = $n;
                    $want -= $n;
                }
            }
        }
        $take = array_filter($take);
        if (! $take) {
            $taken = TransferChallanItem::query()->where('transfer', $key)->whereIn('entry_id', $ids)->with('challan:id,challan_no')->get();
            throw ValidationException::withMessages(['picked' => $taken->isNotEmpty()
                ? 'Already on challan ' . $taken->pluck('challan.challan_no')->filter()->unique()->implode(', ') . '.'
                : 'Nothing to put on the challan — every piece is 0.']);
        }
        $picks = $entries->only(array_keys($take));

        $challan = new TransferChallan([
            'challan_no' => 'PREVIEW',
            'transfer' => $key,
            'kind' => $kind,
            'challan_date' => $picks->max(fn ($e) => $e->entry_date->format('Y-m-d')),
            'order_po_id' => $po->id,
            'remarks' => $remarks,
            'created_by' => auth()->id(),
        ] + ($kind === 'transfer' ? [] : collect($party)->only(self::PARTY_FIELDS)->map(fn ($v) => $v === null ? null : trim((string) $v))->all()));
        $challan->setRelation('items', new \Illuminate\Database\Eloquent\Collection($picks->values()->map(fn ($e) => new TransferChallanItem([
            'transfer' => $key,
            'entry_id' => $e->id,
            'entry_date' => $e->entry_date,
            'hour_slot' => $t['hourly'] ? $e->hour_slot : null,
            'size_id' => $e->size_id,
            'line_id' => $e->line_id,
            'part_name' => $e->part_name,
            'qty' => $take[$e->id],
            'remarks' => $e->remarks,
        ]))->all()));

        return $challan;
    }

    /**
     * A challan's paper: size columns (the style's sizes, then any other), rows and totals.
     * Rows: hourly → one per hour of the sewing day (empty hours too, break left out); hourly over
     *       more than one day → one per date · hour that has output;
     *       others → one per date · line · part.
     */
    public function paper(TransferChallan $challan): array
    {
        $challan->loadMissing(['items.size', 'items.line', 'orderPo.order.buyer', 'orderPo.style.productType', 'orderPo.color', 'orderPo.sizes.size', 'creator']);
        $po = $challan->orderPo;
        $items = $challan->items;

        $sizes = Size::displaySort(($po?->sizes->pluck('size') ?? collect())->filter()->merge($items->pluck('size')->filter())->unique('id'))->values();
        $cols = $sizes->pluck('name', 'id')->all();
        $lineNames = $items->pluck('line.name')->filter()->unique()->values();
        $manyLines = $lineNames->count() > 1;

        $rows = [];
        $hours = ProductionFlow::hourSlots();
        if ($challan->isHourly() && $items->pluck('entry_date')->map->format('Y-m-d')->unique()->count() > 1) {
            foreach ($items->sortBy(fn ($i) => $i->entry_date->format('Ymd') . '|' . $i->hour_slot)
                ->groupBy(fn ($i) => $i->entry_date->format('Y-m-d') . '|' . $i->hour_slot) as $group) {
                $first = $group->first();
                $rows[] = $this->row($first->entry_date->format('d-M') . ' ' . ($hours[$first->hour_slot] ?? $first->hour_slot), $group, $manyLines);
            }
        } elseif ($challan->isHourly()) {
            $byHour = $items->groupBy('hour_slot');
            foreach ($hours as $h => $label) {
                if ($h === ProductionFlow::breakHour() && ! $byHour->has($h)) {
                    continue;
                }
                $group = $byHour->get($h, collect());
                $rows[] = $this->row($label, $group, $manyLines);
            }
        } else {
            foreach ($items->sortBy(fn ($i) => $i->entry_date->format('Ymd') . '|' . $i->line?->name . '|' . $i->part_name)
                ->groupBy(fn ($i) => $i->entry_date->format('Y-m-d') . '|' . $i->line_id . '|' . $i->part_name) as $group) {
                $rows[] = $this->row($group->first()->entry_date->format('d-M-y'), $group, $manyLines);
            }
        }

        $totals = [];
        foreach ($items as $i) {
            $totals[(int) $i->size_id] = ($totals[(int) $i->size_id] ?? 0) + $i->qty;
        }

        return [
            'challan' => $challan,
            'type' => $challan->type(),
            'po' => $po,
            'cols' => $cols,
            'rows' => $rows,
            'totals' => $totals,
            'total' => $items->sum('qty'),
            'lines' => $lineNames->implode(', '),
            'item' => $po?->style?->name ?: ($po?->style?->productType?->name ?? ''),
            'outside' => self::isOutside($challan->transfer),
            'kind' => $challan->kind ?? 'transfer',
        ];
    }

    private function row(string $label, Collection $group, bool $manyLines): array
    {
        $sizes = [];
        foreach ($group as $i) {
            $sizes[(int) $i->size_id] = ($sizes[(int) $i->size_id] ?? 0) + $i->qty;
        }
        $notes = collect([
            $manyLines ? $group->pluck('line.name')->filter()->unique()->implode(', ') : null,
            $group->pluck('part_name')->filter()->unique()->implode(', '),
            $group->pluck('remarks')->filter()->unique()->implode('; '),
        ])->filter()->implode(' · ');

        return ['label' => $label, 'sizes' => $sizes, 'total' => array_sum($sizes), 'remarks' => $notes];
    }
}
