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
    .op-ph { width: 26px; height: 30px; object-fit: cover; border: 1px solid #999; }
    .op-z { font-weight: 700; } .op-z-green { color: #15803d; } .op-z-yellow { color: #a16207; } .op-z-red { color: #b91c1c; }
    .op-sum { font-size: 11px; margin: 4px 0 6px; }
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
                <th>#</th><th>Photo</th><th>ID</th><th>Name</th><th>Line</th><th>Position</th>
                @unless($oneDay)<th class="text-right">Days</th>@endunless
                <th class="text-right">Target</th><th class="text-right">Output</th><th class="text-right">Achv. %</th><th>Zone</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $i => $r)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td class="text-center">@if($r['photo'])<img src="{{ $r['photo'] }}" class="op-ph" alt="" onerror="this.remove()">@endif</td>
                    <td><strong>{{ $r['code'] }}</strong></td>
                    <td>{{ $r['name'] }}</td>
                    <td>{{ $r['line'] ?? '—' }}</td>
                    <td>{{ $r['position'] ?? '—' }}</td>
                    @unless($oneDay)<td class="text-right">{{ $r['days'] }}</td>@endunless
                    <td class="text-right">{{ $r['target'] !== null ? number_format($r['target']) : '—' }}</td>
                    <td class="text-right"><strong>{{ number_format($r['output']) }}</strong></td>
                    <td class="text-right op-z op-z-{{ $r['zone'] }}">{{ $pctTxt($r['pct']) }}</td>
                    <td class="op-z op-z-{{ $r['zone'] }}">{{ $r['zone'] ? $zones[$r['zone']] : 'no target' }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $oneDay ? 10 : 11 }}" class="text-center">No operator production in this period.</td></tr>
            @endforelse
        </tbody>
        @if($rows->isNotEmpty())
            @php $tTarget = $rows->sum('target'); $tOut = $rows->filter(fn ($r) => $r['target'])->sum('output'); @endphp
            <tfoot>
                <tr>
                    <th colspan="{{ $oneDay ? 6 : 7 }}" class="text-right">Total</th>
                    <th class="text-right">{{ number_format($tTarget) }}</th>
                    <th class="text-right">{{ number_format($rows->sum('output')) }}</th>
                    <th class="text-right">{{ $pctTxt($tTarget ? round($tOut / $tTarget * 100, 1) : null) }}</th>
                    <th></th>
                </tr>
            </tfoot>
        @endif
    </table>
@endsection
