@extends(adminTheme() . 'layouts.app')

@php
    use ME\MerchandisingSfl\Services\TransferChallans as TC;
    $type = $key ? TC::TYPES[$key] : null;
    // Embroidery / Washing outside → Delivery (sent) or Return (back) Challan: outside factory fields, pieces can be lowered.
    $kind = $key ? TC::kindFor($key) : 'transfer';
    $outsidePaper = $kind !== 'transfer';
    $paperTitle = \ME\MerchandisingSfl\Models\Production\TransferChallan::KINDS[$kind][0];
    // Delivery / Return: every style shown goes in one form → one challan of them all (in-house: one per style).
    $combined = $outsidePaper;
    // Rows come ticked, except when an outside challan lists every style (pick the ones going).
    $tick = ! $combined || ! empty($poIds);
    $anyFree = $groups->contains(fn ($g) => $g['rows']->contains(fn ($c) => $c['total'] > 0));
    $qtyBox = fn ($c, $sid) => '<input type="number" name="qty[' . e($c['key']) . '][' . $sid . ']" value="' . (int) ($c['sizes'][$sid] ?? 0) . '" min="0" max="' . (int) ($c['sizes'][$sid] ?? 0) . '" class="form-control form-control-sm text-right tc-qty" style="width:72px;display:inline-block">';
@endphp

@section('title')
    <title>{{ websiteTitle('New ' . $paperTitle) }}</title>
@endsection

@section('contents')
<div class="flex-grow-1 msfl-module">
    @include('merchandising-sfl::admin.partials.page-top')

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="mb-0">New {{ $paperTitle }}</h4>
            <a href="{{ route('msfl.production.transfer-challans.index') }}" class="btn btn-sm ui-act ui-act-back" title="Back"><i class="fa-solid fa-arrow-left"></i> Back</a>
        </div>
        <div class="card-body">
            {{-- Step 1: which transfer, dates, style (or all) and line --}}
            <form method="GET" class="row align-items-end">
                <div class="col-md-2 mb-3">
                    <label class="form-label">Transfer <span class="text-danger">*</span></label>
                    <select name="transfer" class="form-control form-control-sm" required>
                        <option value="">— Select —</option>
                        @foreach(TC::TYPES as $k => $t)<option value="{{ $k }}" @selected($key === $k)>{{ TC::label($k) }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-3">
                    <label class="form-label">From <span class="text-danger">*</span></label>
                    <input type="date" name="from" class="form-control form-control-sm" value="{{ $from }}" max="{{ now()->toDateString() }}" required>
                </div>
                <div class="col-md-2 mb-3">
                    <label class="form-label">To <span class="text-danger">*</span></label>
                    <input type="date" name="to" class="form-control form-control-sm" value="{{ $to }}" max="{{ now()->toDateString() }}" required>
                </div>
                @include('merchandising-sfl::admin.production.partials.po-select', ['selected' => $poIds, 'col' => 3, 'required' => false, 'placeholder' => 'All styles', 'multiple' => true])
                <div class="col-md-2 mb-3">
                    <label class="form-label">Line <small class="text-muted">(sewing, optional)</small></label>
                    <select name="line_id" class="form-control form-control-sm">
                        <option value="">All lines</option>
                        @foreach($lines as $l)<option value="{{ $l->id }}" @selected($lineId === $l->id)>{{ $l->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-1 mb-3">
                    <button type="submit" class="btn btn-sm ui-act ui-act-filter w-100" title="Show"><i class="fa-solid fa-magnifying-glass"></i> Show</button>
                </div>
            </form>
            @if($type)
                <p class="small text-muted mb-3">From: <strong>{{ $type['source'] }}</strong>@if($type['hourly']) — one row per hour (sewing output is one total, no sizes)@endif. @if($outsidePaper) <span class="badge badge-warning">Outside → {{ $paperTitle }}</span> One challan can hold several styles: pick them above (more than one), tick their rows, Make. Pieces come from the entry; they can be lowered (not raised) — the rest stays for another challan.@else One challan holds one style: each style has its own table and Make Challan.@endif</p>
            @endif

            {{-- Step 2: per style, tick the rows that go on its challan --}}
            @if($key)
                @if($problem)
                    <div class="alert alert-warning mb-0">{{ $problem }}</div>
                @elseif($groups->isEmpty())
                    <div class="alert alert-info mb-0">Nothing entered for this transfer{{ $poIds ? (count($poIds) > 1 ? ' and styles' : ' and style') : '' }} from {{ \Carbon\Carbon::parse($from)->format('d-M-Y') }} to {{ \Carbon\Carbon::parse($to)->format('d-M-Y') }}{{ $lineId ? ' on this line' : '' }}.</div>
                @else
                    @if($skipped)<div class="alert alert-warning small py-2">Left out (not on their route): {{ implode(' · ', $skipped) }}</div>@endif
                    @if($combined)
                        <form method="POST" action="{{ route('msfl.production.transfer-challans.store') }}" class="tc-combined">
                            @csrf
                            <input type="hidden" name="transfer" value="{{ $key }}">
                            <input type="hidden" name="from" value="{{ $from }}">
                            <input type="hidden" name="to" value="{{ $to }}">
                            <input type="hidden" name="line_id" value="{{ $lineId }}">
                            @foreach($groups as $g)<input type="hidden" name="order_po_id[]" value="{{ $g['po']->id }}">@endforeach
                            @if($anyFree)
                                {{-- The outside factory and who takes the pieces: typed each time, once for the whole challan. --}}
                                <div class="row">
                                    <div class="col-md-3 mb-2"><label class="form-label">{{ $kind === 'return' ? 'From' : 'To' }} ({{ $type['outside'] === 'washing' ? 'Wash' : 'Embroidery' }} factory) <span class="text-danger">*</span></label><input type="text" name="to_name" maxlength="150" class="form-control form-control-sm" value="{{ old('to_name') }}" required></div>
                                    <div class="col-md-3 mb-2"><label class="form-label">Address</label><input type="text" name="to_address" maxlength="255" class="form-control form-control-sm" value="{{ old('to_address') }}"></div>
                                    <div class="col-md-2 mb-2"><label class="form-label">Contact No</label><input type="text" name="to_contact" maxlength="50" class="form-control form-control-sm" value="{{ old('to_contact') }}"></div>
                                    <div class="col-md-2 mb-2"><label class="form-label">Vehicle No</label><input type="text" name="vehicle_no" maxlength="50" class="form-control form-control-sm" value="{{ old('vehicle_no') }}"></div>
                                    <div class="col-md-2 mb-2"></div>
                                    <div class="col-md-3 mb-2"><label class="form-label">Receiver Name</label><input type="text" name="receiver_name" maxlength="100" class="form-control form-control-sm" value="{{ old('receiver_name') }}"></div>
                                    <div class="col-md-3 mb-2"><label class="form-label">Receiver Contact</label><input type="text" name="receiver_contact" maxlength="50" class="form-control form-control-sm" value="{{ old('receiver_contact') }}"></div>
                                </div>
                            @endif
                    @endif
                    @foreach($groups as $gi => $g)
                        @php
                            $gpo = $g['po'];
                            $cols = $g['cols'];
                            $rows = $g['rows'];
                            $free = $rows->filter(fn ($c) => $c['total'] > 0);
                            $noSize = ! $type['hourly'] && $rows->contains(fn ($c) => isset($c['sizes'][0]));
                        @endphp
                        @if($combined)
                        <div class="tc-group mb-4" data-group="{{ $gi }}">
                        @else
                        <form method="POST" action="{{ route('msfl.production.transfer-challans.store') }}" class="tc-group mb-4" data-group="{{ $gi }}">
                            @csrf
                            <input type="hidden" name="transfer" value="{{ $key }}">
                            <input type="hidden" name="order_po_id" value="{{ $gpo->id }}">
                            <input type="hidden" name="from" value="{{ $from }}">
                            <input type="hidden" name="to" value="{{ $to }}">
                            <input type="hidden" name="line_id" value="{{ $lineId }}">
                        @endif
                            <h6 class="mb-2">
                                <strong>{{ $gpo->style->style_no ?? '-' }} · {{ $gpo->color->name ?? '-' }}</strong>
                                <span class="text-muted">— {{ $gpo->order->buyer->name ?? '' }} · {{ $gpo->po_no ?? '' }}</span>
                                <span class="badge badge-light">{{ number_format($rows->sum('total')) }} pcs</span>
                            </h6>
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm align-middle mb-2">
                                    <thead>
                                        <tr>
                                            <th style="width:30px"><input type="checkbox" class="tc-all" @checked($tick && $free->isNotEmpty()) @disabled($free->isEmpty())></th>
                                            <th>Date</th><th>{{ $type['hourly'] ? 'Hour' : 'Entry' }}</th><th>Line</th>@unless($type['hourly'])<th>Part</th>@endunless
                                            @unless($type['hourly'])@foreach($cols as $name)<th class="text-right">{{ $name }}</th>@endforeach @endunless
                                            @if($noSize)<th class="text-right">No size</th>@endif
                                            <th class="text-right">Total</th><th>Remarks</th><th>Challan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($rows as $c)
                                            @php $isTaken = $c['total'] <= 0; $edit = $outsidePaper && ! $isTaken; @endphp
                                            <tr class="{{ $isTaken ? 'text-muted' : '' }}">
                                                <td><input type="checkbox" name="picked[]" value="{{ $c['key'] }}" class="tc-pick" @checked($tick && ! $isTaken) @disabled($isTaken)></td>
                                                <td class="text-nowrap">{{ $c['date']->format('d-M-Y') }}</td>
                                                <td class="text-nowrap">{{ $c['label'] }}</td>
                                                <td>{{ $c['line'] ?? '-' }}</td>
                                                @unless($type['hourly'])<td>{{ $c['part'] ?? '-' }}</td>@endunless
                                                @unless($type['hourly'])@foreach($cols as $sid => $name)<td class="text-right">@if($edit && ! empty($c['sizes'][$sid])){!! $qtyBox($c, $sid) !!}@else{{ $isTaken ? '' : ($c['sizes'][$sid] ?? '') }}@endif</td>@endforeach @endunless
                                                @if($noSize)<td class="text-right">@if($edit && ! empty($c['sizes'][0])){!! $qtyBox($c, 0) !!}@else{{ $isTaken ? '' : ($c['sizes'][0] ?? '') }}@endif</td>@endif
                                                <td class="text-right">@if($edit && $type['hourly']){!! $qtyBox($c, 0) !!}@else<strong class="tc-row-total">{{ number_format($isTaken ? $c['entered'] : $c['total']) }}</strong>@endif
                                                    @if(! $isTaken && $c['total'] < $c['entered'])<br><small class="text-muted">left of {{ number_format($c['entered']) }}</small>@endif</td>
                                                <td class="small">{{ $c['remarks'] }}</td>
                                                <td class="text-nowrap">
                                                    @foreach($c['taken'] as $ch)<a href="{{ route('msfl.production.transfer-challans.show', $ch->id) }}">{{ $ch->challan_no }}</a>{{ $loop->last ? '' : ', ' }}@endforeach
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @if($combined)
                                @if($free->isEmpty())<p class="small text-muted mb-0">Every piece of this style is already on a challan.</p>@endif
                        </div>
                            @elseif($free->isNotEmpty())
                                <div class="row align-items-end">
                                    <div class="col-md-6 mb-2">
                                        <label class="form-label">Remarks</label>
                                        <input type="text" name="remarks" maxlength="255" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <button type="submit" formaction="{{ route('msfl.production.transfer-challans.preview') }}" formtarget="_blank" class="btn btn-sm ui-act ui-act-view" title="Preview: the challan as it would print, not saved"><i class="fa-solid fa-eye"></i> Preview</button>
                                        <button type="submit" class="btn btn-sm ui-act ui-act-save" title="Make {{ $paperTitle }}"><i class="fa-solid fa-file-circle-plus"></i> Make {{ $outsidePaper ? $paperTitle : 'Challan' }}</button>
                                        <span class="small text-muted ml-2">Tick one row for one transfer's challan, or several for one challan of them all.</span>
                                    </div>
                                </div>
                            @else
                                <p class="small text-muted mb-0">Every piece of this style is already on a challan.</p>
                            @endif
                        @unless($combined)
                        </form>
                        @endunless
                    @endforeach
                    @if($combined)
                            @if($anyFree)
                                {{-- Paper-only lines (e.g. Original Sample 2 pcs): not pieces of an entry. --}}
                                <label class="form-label mb-1">Extra lines <small class="text-muted">(on the paper only, e.g. Original Sample — not from the entries)</small></label>
                                <table class="table table-bordered table-sm mb-2" style="max-width:760px">
                                    <thead><tr><th>Description</th><th style="width:110px" class="text-right">Qty (pcs)</th><th style="width:220px">Remarks</th><th style="width:40px"></th></tr></thead>
                                    <tbody class="tc-extra-rows"></tbody>
                                </table>
                                <button type="button" class="btn btn-sm ui-act ui-act-create mb-3 tc-extra-add" title="Add a line"><i class="fa-solid fa-plus"></i> Extra line</button>
                                <div class="row align-items-end">
                                    <div class="col-md-6 mb-2">
                                        <label class="form-label">Remarks</label>
                                        <input type="text" name="remarks" maxlength="255" class="form-control form-control-sm" value="{{ old('remarks') }}">
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <button type="submit" formaction="{{ route('msfl.production.transfer-challans.preview') }}" formtarget="_blank" class="btn btn-sm ui-act ui-act-view" title="Preview: the challan as it would print, not saved"><i class="fa-solid fa-eye"></i> Preview</button>
                                        <button type="submit" class="btn btn-sm ui-act ui-act-save" title="Make {{ $paperTitle }}"><i class="fa-solid fa-file-circle-plus"></i> Make {{ $paperTitle }}</button>
                                        <span class="small text-muted ml-2 tc-picked-sum"></span>
                                    </div>
                                </div>
                            @endif
                        </form>
                    @endif
                @endif
            @endif
        </div>
    </div>
</div>

@include('merchandising-sfl::admin.partials.select2-init')
<script>
    (function () {
        // Delivery / Return: a row's total follows its size boxes.
        document.querySelectorAll('.tc-qty').forEach(function (box) {
            box.addEventListener('input', function () {
                var tr = box.closest('tr'), sum = 0;
                tr.querySelectorAll('.tc-qty').forEach(function (b) { sum += parseInt(b.value || 0, 10); });
                var cell = tr.querySelector('.tc-row-total');
                if (cell) cell.textContent = sum.toLocaleString();
            });
        });
        // Delivery / Return: pieces ticked over all styles, and the extra lines.
        var combined = document.querySelector('.tc-combined');
        if (combined) {
            var sumBox = combined.querySelector('.tc-picked-sum');
            var recount = function () {
                if (! sumBox) return;
                var pcs = 0, styles = 0;
                combined.querySelectorAll('.tc-group').forEach(function (g) {
                    var any = false;
                    g.querySelectorAll('.tc-pick:checked').forEach(function (cb) {
                        var tr = cb.closest('tr'), boxes = tr.querySelectorAll('.tc-qty');
                        if (boxes.length) { boxes.forEach(function (b) { pcs += parseInt(b.value || 0, 10); }); }
                        else { var c = tr.querySelector('.tc-row-total'); pcs += c ? parseInt(c.textContent.replace(/,/g, ''), 10) || 0 : 0; }
                        any = true;
                    });
                    if (any) styles++;
                });
                sumBox.textContent = 'Ticked: ' + pcs.toLocaleString() + ' pcs of ' + styles + ' style' + (styles === 1 ? '' : 's') + ' → one challan.';
            };
            combined.addEventListener('change', recount);
            combined.addEventListener('input', recount);
            recount();

            var rows = combined.querySelector('.tc-extra-rows'), n = 0;
            var add = combined.querySelector('.tc-extra-add');
            if (add) add.addEventListener('click', function () {
                var i = n++, tr = document.createElement('tr');
                tr.innerHTML = '<td><input type="text" name="extra[' + i + '][description]" maxlength="150" class="form-control form-control-sm" placeholder="e.g. Original Sample"></td>'
                    + '<td><input type="number" name="extra[' + i + '][qty]" min="0" class="form-control form-control-sm text-right"></td>'
                    + '<td><input type="text" name="extra[' + i + '][remarks]" maxlength="100" class="form-control form-control-sm"></td>'
                    + '<td class="text-center"><button type="button" class="btn-custom ui-act ui-act-delete" title="Remove"><i class="fa-solid fa-xmark"></i></button></td>';
                tr.querySelector('button').addEventListener('click', function () { tr.remove(); });
                rows.appendChild(tr);
                tr.querySelector('input').focus();
            });
        }
        // Tick-all of each style's table ticks only that table's free rows.
        document.querySelectorAll('.tc-group').forEach(function (form) {
            var all = form.querySelector('.tc-all');
            if (! all) return;
            all.addEventListener('change', function () {
                form.querySelectorAll('.tc-pick:not(:disabled)').forEach(function (cb) { cb.checked = all.checked; });
            });
        });
    })();
</script>
@endsection
