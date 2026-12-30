@php $printMode = request()->boolean('print'); @endphp
@extends($printMode ? 'printMaster2' : adminTheme() . 'layouts.app')

{{-- One PO line's entries of a stage (opened from the stage list): date × size, then the entries to edit / delete. --}}
@php
    use ME\MerchandisingSfl\Services\ProductionFlow;
    $label = ProductionFlow::label($stage);
    $title = $label . ' — ' . ($po->style->style_no ?? '') . ' · ' . ($po->color->name ?? '');
    $splitNames = $split ? ProductionFlow::splitLabels($stage) : [];
    $passName = ProductionFlow::transferLabel($stage);
    $figName = ['In' => 'Input', 'Pass' => $passName, 'Rework' => 'Rework', 'Reject' => 'Reject'];
    $hasPart = collect($rows)->contains(fn ($r) => $r['part']);
    $span = 2 + ($hasPart ? 1 : 0);
    $num = fn ($v) => $v ? number_format($v) : '';
@endphp

@section('title')
@if($printMode){{ $title }}@else
    <title>{{ websiteTitle($title) }}</title>
@endif
@endsection

@section('contents')
<div class="flex-grow-1 msfl-module {{ $printMode ? 'msfl-print' : '' }}">
    @include('merchandising-sfl::admin.partials.page-top', ['printTitle' => $title, 'printPage' => 'A4 landscape'])
    <style>
        .ep-fig-In td { background: #f8fafc; }
        .ep-fig-Reject td.ep-q { color: #b91c1c; }
        .ep-total th { background: #eaf2f6; }
    </style>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-1">
            <h4 class="mb-0">{{ $label }} <small class="text-muted">{{ $po->style->style_no ?? '' }} · {{ $po->color->name ?? '' }}</small></h4>
            @unless($printMode)
                <div class="d-flex gap-1 flex-wrap">
                    <a href="{{ route('msfl.production.entries.index', ['stage' => $stage] + request()->only('from', 'to')) }}" class="btn btn-sm ui-act ui-act-nav" title="Back"><i class="fa-solid fa-arrow-left"></i> {{ $label }} list</a>
                    @include('merchandising-sfl::admin.partials.print-button')
                </div>
            @endunless
        </div>
        <div class="card-body">
            <div class="row small mb-3">
                <div class="col-md-3"><strong>Order / PO:</strong> <a href="{{ route('msfl.production.status.show', $po->id) }}">{{ $po->order->order_no ?? '' }} · {{ $po->po_no }}</a></div>
                <div class="col-md-3"><strong>Buyer:</strong> {{ $po->order->buyer->name ?? '-' }}</div>
                <div class="col-md-3"><strong>Style · Color:</strong> {{ $po->style->style_no ?? '' }} · {{ $po->color->name ?? '' }}</div>
                <div class="col-md-3"><strong>Order Qty:</strong> {{ number_format($po->sizes->sum('qty')) }}@if(request('from') || request('to')) · <strong>Dates:</strong> {{ request('from') ?: '…' }} – {{ request('to') ?: '…' }}@endif</div>
            </div>

            {{-- Date × size --}}
            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Date</th>@if($hasPart)<th>Part</th>@endif<th>Type</th>
                            @foreach($cols as $name)<th class="text-right">{{ $name }}</th>@endforeach
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $r)
                            <tr class="ep-fig-{{ $r['figure'] }}">
                                <td class="text-nowrap">{{ $r['date']->format('d-M-Y') }}</td>
                                @if($hasPart)<td>{{ $r['part'] ?? '-' }}</td>@endif
                                <td>{{ $figName[$r['figure']] ?? $r['figure'] }}@if($r['kind'] !== 'production') <span class="badge badge-{{ $r['kind'] === 'qc' ? 'info' : 'warning' }}">{{ ProductionFlow::KINDS[$r['kind']] }}</span>@endif</td>
                                @foreach($cols as $sid => $name)<td class="text-right ep-q">{{ $num($r['sizes'][$sid] ?? 0) }}</td>@endforeach
                                <td class="text-right"><strong>{{ number_format($r['total']) }}</strong></td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $span + count($cols) + 1 }}" class="text-center text-muted">No entries.</td></tr>
                        @endforelse
                    </tbody>
                    @if($totals)
                        <tfoot>
                            @foreach(['In', 'Pass', 'Rework', 'Reject'] as $fig)
                                @continue(empty($totals[$fig]))
                                <tr class="ep-total">
                                    <th colspan="{{ $span }}" class="text-right">Total {{ $figName[$fig] }}</th>
                                    @foreach($cols as $sid => $name)<th class="text-right">{{ $num($totals[$fig][$sid] ?? 0) }}</th>@endforeach
                                    <th class="text-right">{{ number_format(array_sum($totals[$fig])) }}</th>
                                </tr>
                            @endforeach
                            @if($split)
                                @php $bal = fn ($sid) => ($totals['In'][$sid] ?? 0) - ($totals['Pass'][$sid] ?? 0) - ($totals['Reject'][$sid] ?? 0); @endphp
                                <tr class="ep-total">
                                    <th colspan="{{ $span }}" class="text-right" title="Input − {{ $passName }} − Reject">Balance</th>
                                    @foreach($cols as $sid => $name)<th class="text-right">{{ number_format($bal($sid)) }}</th>@endforeach
                                    <th class="text-right">{{ number_format(collect(array_keys($cols))->sum($bal)) }}</th>
                                </tr>
                            @endif
                        </tfoot>
                    @endif
                </table>
            </div>
            <p class="small text-muted mt-2">@if($split)Input = {{ $splitNames[0] }}, {{ $passName }} = {{ $splitNames[1] }}; Balance = Input − {{ $passName }} − Reject. @endif Totals add up the {{ strtolower($label) }} entries (QC / Rework lines are shown, not added).</p>

            @unless($printMode)
                <h6 class="mt-4">Entries <small class="text-muted">(one per size — edit / delete here)</small></h6>
                <div class="table-responsive">
                    @include('merchandising-sfl::admin.production.partials.entries-table', ['entries' => $entries, 'showStage' => false, 'showPo' => false, 'challanIcons' => $challanIcons ?? []])
                </div>
            @endunless
        </div>
    </div>
</div>
@endsection
