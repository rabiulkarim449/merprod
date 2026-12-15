@extends('printMaster2')

@section('title', 'Operator Production')

@php
    $oneDay = $from->equalTo($to);
    $period = $oneDay ? $from->format('d-m-Y') : $from->format('d-m-Y') . ' to ' . $to->format('d-m-Y');
    $pctTxt = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.') . '%';
    $zones = \ME\MerchandisingSfl\Services\OperatorProduction::ZONES;
    $zoneCount = $rows->countBy('zone');
    $sub = collect([$period, $lineName, $zone ? $zones[$zone] : null])->filter()->implode(' · ');
@endphp

@push('css')
<style>
    table.op-print { width: 100%; border-collapse: collapse; }
    table.op-print th, table.op-print td { border: 1px solid #333; padding: 3px 5px; font-size: 11px; color: #000; vertical-align: middle; }
    table.op-print thead th { background: #e9ecef; font-size: 10px; text-transform: uppercase; }
    table.op-print tfoot th { background: #e9ecef; }
    .text-right { text-align: right; } .text-center { text-align: center; }
    .op-z { font-weight: 700; } .op-z-green { color: #15803d; } .op-z-yellow { color: #a16207; } .op-z-red { color: #b91c1c; }
    .op-sum { font-size: 11px; margin: 4px 0 6px; }
    table.op-print tbody.op-grp { page-break-inside: avoid; break-inside: avoid; }
    @media print { table.op-print thead th, table.op-print tfoot th, .op-z { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
</style>
@endpush

@section('contents')
    @include('merchandising-sfl::admin.partials.print-header', ['title' => 'Operator Production', 'subtitle' => $sub, 'page' => 'A4 portrait'])
    <div class="op-sum">
        Operators: <strong>{{ $rows->count() }}</strong> · Green: <strong>{{ $zoneCount['green'] ?? 0 }}</strong> · Yellow: <strong>{{ $zoneCount['yellow'] ?? 0 }}</strong> · Red: <strong>{{ $zoneCount['red'] ?? 0 }}</strong>
        <span style="color:#555">(Green ≥ {{ $settings['green'] }}% · Yellow ≥ {{ $settings['yellow'] }}% · Red below)</span>
    </div>
    <table class="op-print">
        <thead>
            <tr>
                <th>#</th><th>Line</th><th>OP Name</th><th>ID</th><th>Process Name</th>
                @unless($oneDay)<th class="text-right">Days</th>@endunless
                <th>Status</th><th class="text-right">{{ $oneDay ? 'Day Total' : 'Total' }}</th><th class="text-right">Achv. %</th><th>Zone</th>
            </tr>
        </thead>
        @forelse($rows as $i => $r)
            <tbody class="op-grp">
                <tr>
                    <td rowspan="3" class="text-center">{{ $i + 1 }}</td>
                    <td rowspan="3">{{ $r['line'] ?? '—' }}</td>
                    <td rowspan="3">{{ $r['name'] }}</td>
                    <td rowspan="3"><strong>{{ $r['code'] }}</strong></td>
                    <td rowspan="3">{{ $r['position'] ?? '—' }}</td>
                    @unless($oneDay)<td rowspan="3" class="text-right">{{ $r['days'] }}</td>@endunless
                    <td>Target</td>
                    <td class="text-right">{{ $r['target'] !== null ? number_format($r['target']) : '—' }}</td>
                    <td rowspan="3" class="text-right op-z op-z-{{ $r['zone'] }}">{{ $pctTxt($r['pct']) }}</td>
                    <td rowspan="3" class="op-z op-z-{{ $r['zone'] }}">{{ $r['zone'] ? $zones[$r['zone']] : 'no target' }}</td>
                </tr>
                <tr><td>Production</td><td class="text-right"><strong>{{ number_format($r['output']) }}</strong></td></tr>
                <tr><td>Alter</td><td class="text-right">{{ number_format($r['alter']) }}</td></tr>
            </tbody>
        @empty
            <tbody><tr><td colspan="{{ $oneDay ? 9 : 10 }}" class="text-center">No operator production in this period.</td></tr></tbody>
        @endforelse
        @if($rows->isNotEmpty())
            @php $tTarget = $rows->sum('target'); $tOut = $rows->filter(fn ($r) => $r['target'])->sum('output'); @endphp
            <tfoot>
                <tr>
                    <th rowspan="3" colspan="{{ $oneDay ? 5 : 6 }}" class="text-right">Total</th>
                    <th>Target</th><th class="text-right">{{ number_format($tTarget) }}</th>
                    <th rowspan="3" class="text-right">{{ $pctTxt($tTarget ? round($tOut / $tTarget * 100, 1) : null) }}</th>
                    <th rowspan="3"></th>
                </tr>
                <tr><th>Production</th><th class="text-right">{{ number_format($rows->sum('output')) }}</th></tr>
                <tr><th>Alter</th><th class="text-right">{{ number_format($rows->sum('alter')) }}</th></tr>
            </tfoot>
        @endif
    </table>
@endsection
