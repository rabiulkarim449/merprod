@extends(adminTheme() . 'layouts.app')

@php
    use ME\MerchandisingSfl\Services\TransferChallans as TC;
    $type = $key ? TC::TYPES[$key] : null;
@endphp

@section('title')
    <title>{{ websiteTitle('New Transfer Challan') }}</title>
@endsection

@section('contents')
<div class="flex-grow-1 msfl-module">
    @include('merchandising-sfl::admin.partials.page-top')

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="mb-0">New Transfer Challan</h4>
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
                @include('merchandising-sfl::admin.production.partials.po-select', ['selected' => $po?->id, 'col' => 3, 'required' => false, 'placeholder' => 'All styles'])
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
                <p class="small text-muted mb-3">From: <strong>{{ $type['source'] }}</strong>@if($type['hourly']) — one row per hour (sewing output is one total, no sizes)@endif. One challan holds one style: each style has its own table and Make Challan.@if(TC::isOutside($key)) <span class="badge badge-warning">Outside</span>@endif</p>
            @endif

            {{-- Step 2: per style, tick the rows that go on its challan --}}
            @if($key)
                @if($problem)
                    <div class="alert alert-warning mb-0">{{ $problem }}</div>
                @elseif($groups->isEmpty())
                    <div class="alert alert-info mb-0">Nothing entered for this transfer{{ $po ? ' and style' : '' }} from {{ \Carbon\Carbon::parse($from)->format('d-M-Y') }} to {{ \Carbon\Carbon::parse($to)->format('d-M-Y') }}{{ $lineId ? ' on this line' : '' }}.</div>
                @else
                    @foreach($groups as $gi => $g)
                        @php
                            $gpo = $g['po'];
                            $cols = $g['cols'];
                            $rows = $g['rows'];
                            $free = $rows->filter(fn ($c) => $c['taken']->isEmpty());
                            $noSize = ! $type['hourly'] && $rows->contains(fn ($c) => isset($c['sizes'][0]));
                        @endphp
                        <form method="POST" action="{{ route('msfl.production.transfer-challans.store') }}" class="tc-group mb-4" data-group="{{ $gi }}">
                            @csrf
                            <input type="hidden" name="transfer" value="{{ $key }}">
                            <input type="hidden" name="order_po_id" value="{{ $gpo->id }}">
                            <input type="hidden" name="from" value="{{ $from }}">
                            <input type="hidden" name="to" value="{{ $to }}">
                            <input type="hidden" name="line_id" value="{{ $lineId }}">
                            <h6 class="mb-2">
                                <strong>{{ $gpo->style->style_no ?? '-' }} · {{ $gpo->color->name ?? '-' }}</strong>
                                <span class="text-muted">— {{ $gpo->order->buyer->name ?? '' }} · {{ $gpo->po_no ?? '' }}</span>
                                <span class="badge badge-light">{{ number_format($rows->sum('total')) }} pcs</span>
                            </h6>
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm align-middle mb-2">
                                    <thead>
                                        <tr>
                                            <th style="width:30px"><input type="checkbox" class="tc-all" @checked($free->isNotEmpty()) @disabled($free->isEmpty())></th>
                                            <th>Date</th><th>{{ $type['hourly'] ? 'Hour' : 'Entry' }}</th><th>Line</th>@unless($type['hourly'])<th>Part</th>@endunless
                                            @unless($type['hourly'])@foreach($cols as $name)<th class="text-right">{{ $name }}</th>@endforeach @endunless
                                            @if($noSize)<th class="text-right">No size</th>@endif
                                            <th class="text-right">Total</th><th>Remarks</th><th>Challan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($rows as $c)
                                            @php $isTaken = $c['taken']->isNotEmpty(); @endphp
                                            <tr class="{{ $isTaken ? 'text-muted' : '' }}">
                                                <td><input type="checkbox" name="picked[]" value="{{ $c['key'] }}" class="tc-pick" @checked(! $isTaken) @disabled($isTaken)></td>
                                                <td class="text-nowrap">{{ $c['date']->format('d-M-Y') }}</td>
                                                <td class="text-nowrap">{{ $c['label'] }}</td>
                                                <td>{{ $c['line'] ?? '-' }}</td>
                                                @unless($type['hourly'])<td>{{ $c['part'] ?? '-' }}</td>@endunless
                                                @unless($type['hourly'])@foreach($cols as $sid => $name)<td class="text-right">{{ $c['sizes'][$sid] ?? '' }}</td>@endforeach @endunless
                                                @if($noSize)<td class="text-right">{{ $c['sizes'][0] ?? '' }}</td>@endif
                                                <td class="text-right"><strong>{{ number_format($c['total']) }}</strong></td>
                                                <td class="small">{{ $c['remarks'] }}</td>
                                                <td class="text-nowrap">
                                                    @foreach($c['taken'] as $ch)<a href="{{ route('msfl.production.transfer-challans.show', $ch->id) }}">{{ $ch->challan_no }}</a>@endforeach
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @if($free->isNotEmpty())
                                <div class="row align-items-end">
                                    <div class="col-md-6 mb-2">
                                        <label class="form-label">Remarks</label>
                                        <input type="text" name="remarks" maxlength="255" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <button type="submit" formaction="{{ route('msfl.production.transfer-challans.preview') }}" formtarget="_blank" class="btn btn-sm ui-act ui-act-view" title="Preview: the challan as it would print, not saved"><i class="fa-solid fa-eye"></i> Preview</button>
                                        <button type="submit" class="btn btn-sm ui-act ui-act-save" title="Make Challan"><i class="fa-solid fa-file-circle-plus"></i> Make Challan</button>
                                        <span class="small text-muted ml-2">Tick one row for one transfer's challan, or several for one challan of them all.</span>
                                    </div>
                                </div>
                            @else
                                <p class="small text-muted mb-0">Every row of this style is already on a challan.</p>
                            @endif
                        </form>
                    @endforeach
                @endif
            @endif
        </div>
    </div>
</div>

@include('merchandising-sfl::admin.partials.select2-init')
<script>
    (function () {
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
