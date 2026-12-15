@extends('printMaster2')

@section('title', 'Operator Production — ' . $operator['name'])

@php
    $zones = \ME\MerchandisingSfl\Services\OperatorProduction::ZONES;
    $pctTxt = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.') . '%';
    $period = $from->equalTo($to) ? $from->format('d-m-Y') : $from->format('d-m-Y') . ' to ' . $to->format('d-m-Y');
@endphp

@push('css')
<style>
    table.op-print { width: 100%; border-collapse: collapse; }
    table.op-print th, table.op-print td { border: 1px solid #333; padding: 3px 5px; font-size: 11px; color: #000; vertical-align: middle; }
    table.op-print thead th { background: #e9ecef; font-size: 10px; text-transform: uppercase; }
    table.op-print tfoot th { background: #e9ecef; }
    .text-right { text-align: right; } .text-center { text-align: center; } .text-nowrap { white-space: nowrap; }
    .op-z { font-weight: 700; } .op-z-green { color: #15803d; } .op-z-yellow { color: #a16207; } .op-z-red { color: #b91c1c; }
    .op-who { font-size: 12px; margin: 4px 0 8px; }
    .op-who td { border: 0; padding: 1px 12px 1px 0; font-size: 12px; }
    @media print { table.op-print thead th, table.op-print tfoot th, .op-z { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
</style>
@endpush

@section('contents')
    @include('merchandising-sfl::admin.partials.print-header', ['title' => 'Operator Production', 'subtitle' => 'Date: ' . $period, 'subtitleBelow' => true, 'page' => 'A4 portrait'])
    <table class="op-who">
        <tr><td>ID: <strong>{{ $operator['is_new'] ? 'New' : $operator['code'] }}</strong></td><td>Name: <strong>{{ $operator['name'] }}</strong></td>
            @if($operator['designation'])<td>Designation: <strong>{{ $operator['designation'] }}</strong></td>@endif
            <td>Days worked: <strong>{{ $total['days'] }}</strong></td></tr>
    </table>
    @include('merchandising-sfl::admin.production.operator.partials.operator-table', ['print' => true])
@endsection
