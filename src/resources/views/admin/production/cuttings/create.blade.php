@extends(adminTheme() . 'layouts.app')

@section('title')
    <title>{{ websiteTitle($cutting ? 'Edit Cutting ' . $cutting->cutting_no : 'New Cutting') }}</title>
@endsection

@section('contents')
<div class="flex-grow-1 msfl-module">
    @include('merchandising-sfl::admin.partials.alerts')
    @include('merchandising-sfl::admin.partials.ui-kit')

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="mb-0">{{ $cutting ? 'Edit Cutting ' . $cutting->cutting_no : 'New Cutting' }}</h4>
            <a href="{{ route('msfl.production.cuttings.index') }}" class="btn btn-sm ui-act ui-act-back" title="Back"><i class="fa-solid fa-arrow-left"></i> Back</a>
        </div>
        <div class="card-body">
            @php
                // Edit: saved sizes and parts (part => [size_id => qty]) fill the form.
                $savedSizes = $cutting ? $cutting->sizes->pluck('qty', 'size_id') : collect();
                $savedParts = $cutting && $cutting->parts->isNotEmpty()
                    ? $cutting->parts->groupBy('part_name')->map(fn ($rows, $name) => ['part_name' => $name, 'sizes' => $rows->pluck('qty', 'size_id')->all()])->values()->all()
                    : [[]];
            @endphp
            <form method="POST" action="{{ $cutting ? route('msfl.production.cuttings.update', $cutting) : route('msfl.production.cuttings.store') }}">
                @csrf
                @if($cutting) @method('PUT') @endif
                <div class="row">
                    @if($cutting)
                        {{-- An edited cutting stays on its PO. --}}
                        @include('merchandising-sfl::admin.production.partials.po-select', ['selected' => $selectedPo, 'name' => 'order_po_locked', 'required' => false])
                    @else
                        @include('merchandising-sfl::admin.production.partials.po-select', ['selected' => $selectedPo])
                    @endif
                    @include('merchandising-sfl::admin.partials.input', ['name' => 'cutting_date', 'label' => 'Cutting Date', 'type' => 'date', 'required' => true, 'value' => $cutting?->cutting_date ?? now()])
                    @include('merchandising-sfl::admin.partials.input', ['name' => 'table_no', 'label' => 'Table No', 'value' => $cutting?->table_no])
                    @include('merchandising-sfl::admin.partials.input', ['name' => 'lay_count', 'label' => 'Lay / Ply Count', 'type' => 'number', 'value' => $cutting?->lay_count])
                    @include('merchandising-sfl::admin.partials.input', ['name' => 'fabric_used', 'label' => 'Fabric Used', 'type' => 'number', 'value' => $cutting && $cutting->fabric_used !== null ? (float) $cutting->fabric_used : null])
                    @include('merchandising-sfl::admin.partials.input', ['name' => 'bundle_size', 'label' => 'Pcs per Bundle', 'type' => 'number', 'required' => true, 'value' => $cutting?->bundle_size ?? 20])
                    @include('merchandising-sfl::admin.partials.input', ['name' => 'extra_cut_percent', 'label' => 'Extra Cutting % (Allowance)', 'type' => 'number', 'value' => $cutting && $cutting->extra_cut_percent !== null ? (float) $cutting->extra_cut_percent : null, 'attrs' => 'id="extraCutPct" max="100" placeholder="0"'])
                    @include('merchandising-sfl::admin.partials.input', ['name' => 'remarks', 'label' => 'Remarks', 'value' => $cutting?->remarks])
                </div>

                <h6>Cut Quantity per Size <small class="text-muted">— total: <span id="cutTotal">0</span> pcs</small></h6>
                <div id="sizeHint" class="small text-muted mb-2">Select a PO to see its order and already-cut quantity per size.</div>
                <div class="row">
                    @foreach($sizes as $size)
                        <div class="col-md-2 col-4 mb-2" data-size-box="{{ $size->id }}">
                            <label class="form-label small mb-0">{{ $size->name }} <small class="text-muted" data-size-info="{{ $size->id }}"></small></label>
                            <input type="number" min="0" step="1" name="sizes[{{ $size->id }}]" class="form-control form-control-sm" value="{{ old('sizes.' . $size->id, $savedSizes[$size->id] ?? '') }}" data-cut-qty>
                        </div>
                    @endforeach
                </div>

                <div class="d-flex justify-content-between align-items-center mt-3 mb-2">
                    <h6 class="mb-0">Parts Cut — Color <span id="partColor" class="badge badge-light border">select PO</span> × Size <small class="text-muted">(part from Master Data → Garment Parts; picking a part fills the cut qty — change it if a part has 2 per piece, e.g. Sleeve)</small></h6>
                    <button type="button" class="btn btn-sm ui-act ui-act-create" data-line-items-add="part" title="Add Part"><i class="fa-solid fa-plus"></i> Add Part</button>
                </div>
                @error('parts')<div class="alert alert-danger py-1 small">{{ $message }}</div>@enderror
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle">
                        <thead><tr><th style="min-width:150px">Part</th>@foreach($sizes as $size)<th class="text-center" data-size-col="{{ $size->id }}" style="width:90px">{{ $size->name }}</th>@endforeach<th class="text-right" style="width:80px">Total</th><th style="width:40px"></th></tr></thead>
                        <tbody id="partRowsBody">
                            @foreach(old('parts', $savedParts) as $i => $part)
                                <tr>
                                    <td><select name="parts[{{ $i }}][part_name]" class="form-control form-control-sm" data-part-name><option value="">— Part —</option>@foreach($garmentParts as $gp)<option value="{{ $gp }}" @selected(($part['part_name'] ?? '') === $gp)>{{ $gp }}</option>@endforeach</select></td>
                                    @foreach($sizes as $size)
                                        <td data-size-col="{{ $size->id }}"><input type="number" min="0" step="1" name="parts[{{ $i }}][sizes][{{ $size->id }}]" class="form-control form-control-sm text-right" value="{{ $part['sizes'][$size->id] ?? '' }}" data-part-size="{{ $size->id }}"></td>
                                    @endforeach
                                    <td class="text-right" data-part-total>0</td>
                                    <td><button type="button" class="btn-custom ui-act ui-act-delete" data-line-items-remove title="Delete"><i class="fa-solid fa-trash"></i></button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <template id="partRowTemplate">
                    <tr>
                        <td><select name="parts[__INDEX__][part_name]" class="form-control form-control-sm" data-part-name><option value="">— Part —</option>@foreach($garmentParts as $gp)<option value="{{ $gp }}" @selected(('') === $gp)>{{ $gp }}</option>@endforeach</select></td>
                        @foreach($sizes as $size)
                            <td data-size-col="{{ $size->id }}"><input type="number" min="0" step="1" name="parts[__INDEX__][sizes][{{ $size->id }}]" class="form-control form-control-sm text-right" data-part-size="{{ $size->id }}"></td>
                        @endforeach
                        <td class="text-right" data-part-total>0</td>
                        <td><button type="button" class="btn-custom ui-act ui-act-delete" data-line-items-remove title="Delete"><i class="fa-solid fa-trash"></i></button></td>
                    </tr>
                </template>

                <button type="submit" class="btn mt-2 btn-sm ui-act ui-act-save" title="Save Cutting & Make Bundles"><i class="fa-solid fa-floppy-disk"></i> {{ $cutting ? 'Update Cutting & Remake Bundles' : 'Save Cutting & Make Bundles' }}</button>
                <a href="{{ $cutting ? route('msfl.production.cuttings.show', $cutting) : route('msfl.production.cuttings.index') }}" class="btn mt-2 btn-sm ui-act ui-act-cancel" title="Cancel"><i class="fa-solid fa-ban"></i> Cancel</a>
            </form>
        </div>
    </div>
</div>

@include('merchandising-sfl::admin.partials.line-items-script')
@include('merchandising-sfl::admin.partials.select2-init')
@endsection

@push('js')
<script>
(function () {
    // PO size order qty and what is already cut, so the cutter sees the balance.
    const orderQty = @json($pos->mapWithKeys(fn ($po) => [$po->id => $po->sizes->pluck('qty', 'size_id')]));
    const cutQty = @json($cutBySize);
    const excess = @json($excessByPo); // cutting allowance % of each PO's order
    const select = document.getElementById('poSelect');
    const pctInput = document.getElementById('extraCutPct');
    // Extra cutting %: what is typed, else the order's allowance. Each size = order × (1 + %), a fraction rounded up (10.1 → 11).
    const pct = () => pctInput.value !== '' ? Math.max(0, parseFloat(pctInput.value) || 0) : (excess[select.value] || 0);
    const maxOf = (po, o) => Math.ceil(+(o * (100 + pct()) / 100).toFixed(6));
    function total() {
        let t = 0;
        document.querySelectorAll('[data-cut-qty]').forEach(i => t += parseInt(i.value || 0, 10));
        document.getElementById('cutTotal').textContent = t;
    }
    function hint() {
        const po = select.value, ordered = orderQty[po] || {}, cut = cutQty[po] || {};
        let orderTotal = 0, cutTotal = 0;
        Object.values(ordered).forEach(o => { orderTotal += +o; cutTotal += maxOf(po, +o); });
        document.querySelectorAll('[data-size-info]').forEach(el => {
            const id = el.dataset.sizeInfo, o = ordered[id];
            if (! o) { el.textContent = ''; return; }
            const max = maxOf(po, o), done = cut[id] || 0;
            el.textContent = '(order ' + o + ' +' + pct() + '% = ' + max + ', cut ' + done + ', left ' + Math.max(0, max - done) + ')';
        });
        document.getElementById('sizeHint').textContent = po
            ? 'Extra cutting +' + pct() + '% per size (fraction rounded up): order ' + orderTotal + ' pcs → cutting ' + cutTotal + ' pcs (+' + (cutTotal - orderTotal) + '). A size can be cut up to that, or less.'
            : 'Select a PO to see its order and already-cut quantity per size.';
        checkMax();
    }
    // PO picked / % changed → each empty size box gets what is still to cut (order + extra % − already cut); change it if the lay is smaller.
    // Live warning when a size goes over its max (order + allowance − already cut); the server checks it again on save.
    function checkMax() {
        const po = select.value, ordered = orderQty[po] || {}, cut = cutQty[po] || {};
        document.querySelectorAll('[data-cut-qty]').forEach(i => {
            const id = i.name.match(/sizes\[(\d+)\]/)[1], o = ordered[id];
            const over = o && parseInt(i.value || 0, 10) > maxOf(po, o) - (cut[id] || 0);
            i.classList.toggle('is-invalid', !! over);
        });
    }
    function fillRemaining() {
        const po = select.value, ordered = orderQty[po] || {}, cut = cutQty[po] || {};
        document.querySelectorAll('[data-cut-qty]').forEach(i => {
            const id = i.name.match(/sizes\[(\d+)\]/)[1];
            const left = ordered[id] ? Math.max(0, maxOf(po, +ordered[id]) - (cut[id] || 0)) : 0;
            if (i.value === '' || i.dataset.autofilled === i.value) { i.value = left || ''; i.dataset.autofilled = i.value; }
        });
        total(); checkMax();
    }
    // Parts per size: only the PO's sizes, row totals, and a new part starts from the cut qty.
    const poColor = @json($pos->mapWithKeys(fn ($po) => [$po->id => $po->color->name ?? '']));
    function partColumns() {
        document.getElementById('partColor').textContent = poColor[select.value] || 'select PO';
        const ordered = orderQty[select.value] || null;
        document.querySelectorAll('[data-size-col]').forEach(el => el.style.display = ! ordered || ordered[el.dataset.sizeCol] ? '' : 'none');
        document.querySelectorAll('[data-size-box]').forEach(el => el.style.display = ! ordered || ordered[el.dataset.sizeBox] ? '' : 'none');
    }
    function partTotals() {
        document.querySelectorAll('#partRowsBody tr').forEach(row => {
            let t = 0;
            row.querySelectorAll('[data-part-size]').forEach(i => t += parseInt(i.value || 0, 10));
            row.querySelector('[data-part-total]').textContent = t;
        });
    }
    document.addEventListener('change', e => {
        if (! e.target.matches('[data-part-name]') || ! e.target.value) return;
        const row = e.target.closest('tr');
        row.querySelectorAll('[data-part-size]').forEach(i => {
            if (i.value === '') i.value = document.querySelector('[name="sizes[' + i.dataset.partSize + ']"]').value;
        });
        partTotals();
    });
    document.getElementById('partRowsBody').addEventListener('msfl:rows-changed', () => { partColumns(); partTotals(); });
    document.addEventListener('input', e => { if (e.target.matches('[data-cut-qty]')) { total(); checkMax(); } if (e.target.matches('[data-part-size]')) partTotals(); });
    // A new PO brings its order's allowance into the % box; the user can change it.
    const onPo = () => { pctInput.value = select.value ? (excess[select.value] || 0) : ''; hint(); partColumns(); fillRemaining(); };
    pctInput.addEventListener('input', () => { hint(); fillRemaining(); });
    if (typeof $ !== 'undefined') { $(select).on('change', onPo); } else { select.addEventListener('change', onPo); }
    if (select.value && pctInput.value === '') pctInput.value = excess[select.value] || 0;
    @if($cutting)
    // Edit: the PO can't change.
    if (typeof $ !== 'undefined') { $(select).prop('disabled', true).trigger('change.select2'); } else { select.disabled = true; }
    @endif
    hint(); total(); partColumns(); partTotals();
})();
</script>
@endpush
