@extends(adminTheme() . 'layouts.app')

{{-- One Line Input save: every size in one grid. A 0 / empty box never takes a size off — only its Remove button does.
     props: entry (first of the save), group, po, rows [size, entry, qty, balance (without this save), on_challan], onChallan --}}
@section('title')
    <title>{{ websiteTitle('Line Input — Edit') }}</title>
@endsection

@section('contents')
<div class="flex-grow-1 msfl-module">
    @include('merchandising-sfl::admin.partials.alerts')
    @include('merchandising-sfl::admin.partials.ui-kit')

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="mb-0">Line Input — Edit</h4>
            <a href="{{ route('msfl.production.sewing.inputs', ['from' => $entry->entry_date->toDateString(), 'to' => $entry->entry_date->toDateString()]) }}" class="btn btn-sm ui-act ui-act-back" title="Back"><i class="fa-solid fa-arrow-left"></i> Back</a>
        </div>
        <div class="card-body">
            <dl class="row mb-3 small">
                <dt class="col-sm-2">Order / PO</dt><dd class="col-sm-4">{{ $po->order->order_no ?? '' }} · {{ $po->po_no }} ({{ $po->order->buyer->name ?? '' }})</dd>
                <dt class="col-sm-2">Style · Colour</dt><dd class="col-sm-4">{{ $po->style->style_no ?? '' }} · {{ $po->color->name ?? '' }}</dd>
                <dt class="col-sm-2">Line</dt><dd class="col-sm-4">{{ $entry->line->name ?? '-' }}</dd>
                <dt class="col-sm-2">Saved</dt><dd class="col-sm-4">{{ $entry->created_at?->format('d M Y h:i A') }} · {{ $entry->creator->name ?? '-' }}</dd>
            </dl>
            @if($onChallan)
                <div class="alert alert-info py-2 small">{{ number_format($onChallan) }} pcs of this input are on a Cutting → Sewing challan: a size can't go below its challan pcs, can't be removed, and the date can't change.</div>
            @endif

            <form method="POST" action="{{ route('msfl.production.sewing.inputs.update', $entry) }}" id="inputEditForm">
                @csrf
                @method('PUT')
                <div class="row">
                    <div class="col-md-3 mb-2">
                        <label class="small mb-0">Date</label>
                        <input type="date" name="entry_date" class="form-control form-control-sm" value="{{ old('entry_date', $entry->entry_date->toDateString()) }}" max="{{ today()->toDateString() }}" @readonly($onChallan) required>
                    </div>
                    <div class="col-md-9 mb-2">
                        <label class="small mb-0">Remarks</label>
                        <input type="text" name="remarks" class="form-control form-control-sm" maxlength="255" value="{{ old('remarks', $group->pluck('remarks')->filter()->unique()->implode('; ')) }}">
                    </div>
                </div>

                <table class="table table-bordered table-sm align-middle mt-2" style="max-width:760px">
                    <thead><tr><th style="width:80px">Size</th><th class="text-right">Cutting balance</th><th class="text-right">On challan</th><th style="width:160px">Input (pcs)</th><th style="width:110px"></th></tr></thead>
                    <tbody>
                        @foreach($rows as $r)
                            @php
                                $sid = $r['size']->id;
                                $removed = (bool) old("sizes.{$sid}.remove");
                                $val = old("sizes.{$sid}.qty", $r['qty']);
                            @endphp
                            <tr data-row class="{{ $removed ? 'table-danger' : '' }} {{ $errors->has("sizes.{$sid}") ? 'table-warning' : '' }}">
                                <td><strong>{{ $r['size']->name }}</strong></td>
                                <td class="text-right">{{ number_format($r['balance']) }}</td>
                                <td class="text-right">{{ $r['on_challan'] ? number_format($r['on_challan']) : '–' }}</td>
                                <td>
                                    <input type="number" name="sizes[{{ $sid }}][qty]" min="{{ $r['entry'] ? max(1, $r['on_challan']) : 0 }}" max="{{ $r['balance'] }}" class="form-control form-control-sm" data-qty
                                        value="{{ $val }}" placeholder="{{ $r['entry'] ? '' : 'add' }}" @disabled($removed) @required($r['entry'] && ! $removed)>
                                    @error("sizes.{$sid}")<small class="text-danger d-block">{{ $message }}</small>@enderror
                                </td>
                                <td class="text-center">
                                    @if($r['entry'])
                                        <input type="hidden" name="sizes[{{ $sid }}][remove]" value="{{ $removed ? 1 : 0 }}" data-remove>
                                        @if($r['on_challan'])
                                            <small class="text-muted" title="On a challan">on challan</small>
                                        @else
                                            <button type="button" class="btn btn-sm {{ $removed ? 'btn-outline-secondary' : 'btn-outline-danger' }}" data-remove-btn>{!! $removed ? '<i class="fa-solid fa-rotate-left"></i> Undo' : '<i class="fa-solid fa-xmark"></i> Remove' !!}</button>
                                        @endif
                                    @else
                                        <small class="text-muted">new size</small>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td colspan="3" class="text-right"><strong>Total</strong></td><td><strong id="inputEditTotal">0</strong></td><td></td></tr></tfoot>
                </table>
                @error('sizes')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
                @error('entry_date')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
                <p class="small text-muted">Cutting balance = what this size can have in all (this input left out). 0 or an empty box does not take a size off — press <strong>Remove</strong> for that.</p>

                <div class="d-flex gap-1">
                    <button type="submit" class="btn btn-sm ui-act ui-act-save" title="Update"><i class="fa-solid fa-floppy-disk"></i> Update</button>
                    <a href="{{ route('msfl.production.sewing.inputs', ['from' => $entry->entry_date->toDateString(), 'to' => $entry->entry_date->toDateString()]) }}" class="btn btn-sm ui-act ui-act-cancel" title="Cancel"><i class="fa-solid fa-ban"></i> Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('inputEditForm');
        const total = function () {
            let t = 0;
            form.querySelectorAll('[data-qty]').forEach(function (i) { if (!i.disabled) { t += parseInt(i.value || 0, 10) || 0; } });
            document.getElementById('inputEditTotal').textContent = t.toLocaleString();
        };
        form.addEventListener('input', total);
        // Remove / Undo: the size comes off on Update (its box is locked meanwhile).
        form.querySelectorAll('[data-remove-btn]').forEach(function (b) {
            b.addEventListener('click', function () {
                const tr = b.closest('[data-row]'), flag = tr.querySelector('[data-remove]'), qty = tr.querySelector('[data-qty]');
                const on = flag.value !== '1';
                flag.value = on ? '1' : '0';
                qty.disabled = on;
                qty.required = !on;
                tr.classList.toggle('table-danger', on);
                b.className = 'btn btn-sm ' + (on ? 'btn-outline-secondary' : 'btn-outline-danger');
                b.innerHTML = on ? '<i class="fa-solid fa-rotate-left"></i> Undo' : '<i class="fa-solid fa-xmark"></i> Remove';
                total();
            });
        });
        total();
    });
</script>
@endsection
