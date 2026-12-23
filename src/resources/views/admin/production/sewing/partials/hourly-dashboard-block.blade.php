{{-- One line × PO block of the Hourly Sewing Production Dashboard (Excel layout). props: $b (block), $date, $canEdit --}}
@php
    $lp = $b['line']->id . '|' . $b['po_id'];
    $num = fn ($v) => $v === null ? '' : number_format($v);
    $gapClass = fn ($v) => $v === null ? '' : ($v < 0 ? 'hb-neg' : 'hb-pos');
@endphp
<table class="hb-table">
    <colgroup>
        <col style="width:4%"><col style="width:11%"><col style="width:7%"><col style="width:7%"><col style="width:7%"><col style="width:7%">
        <col style="width:7%"><col style="width:7%"><col style="width:7%"><col style="width:9%"><col style="width:16%"><col style="width:11%">
    </colgroup>
    <tbody>
        <tr class="hb-info">
            <th>Line</th><td class="hb-val">{{ $b['line']->name ?: $b['line']->code }}</td>
            <th>Date</th><td class="hb-val">{{ $date->format('d-M-Y') }}</td>
            <th>Products</th><td class="hb-val">{{ $b['product'] }}</td>
            <th>Input date</th><td class="hb-val">{{ $b['input_date']?->format('d-M-y') }}</td>
            <th>Operators</th><td class="hb-val">{{ $b['operators'] }} @if($b['helpers'])<small class="text-muted"> + {{ $b['helpers'] }} helper</small>@endif</td>
            <th>Line Chief</th>
            <td class="hb-val" title="From Line Setup">{{ $b['line_chief'] }}</td>
        </tr>
        <tr class="hb-info">
            <th>Buyer</th><td class="hb-val">{{ $b['buyer'] }}</td>
            <th>Style</th><td class="hb-val">{{ $b['style'] }}</td>
            <th>PO</th><td class="hb-val">{{ $b['po_no'] }} @if($b['order_no'])<div class="small text-muted">{{ $b['order_no'] }}</div>@endif</td>
            <th>Color</th><td class="hb-val">{{ $b['color'] }}</td>
            <th>Order QTY.</th><td class="hb-val">{{ $num($b['order_qty']) }}</td>
            <th>Supervisor</th>
            <td class="hb-val" title="From Line Setup">{{ $b['supervisor'] }}</td>
        </tr>
        <tr class="hb-head">
            <th>Hour</th><th>Time Slot</th><th>Target (pcs)</th><th>Good output (pcs)</th><th>Hour gap (pcs)</th><th>Cum. Target (pcs)</th>
            <th>Cum. Output (pcs)</th><th>Cum. gap (pcs)</th><th>Lost time (min)</th><th>Efficiency -%</th><th>Recovery action</th><th>Owner / due</th>
        </tr>
        @foreach($b['hours'] as $h => $row)
            @php $cell = fn ($f) => old("hours.{$lp}.{$h}.{$f}", $row['cells'][$f] ?? ''); @endphp
            <tr class="{{ $row['ot'] ? 'hb-ot' : '' }}">
                <td class="text-center">{{ $row['no'] }}</td>
                <td class="hb-in">{{ $row['label'] }} @if($row['ot'])<span class="hb-ot-tag">OT</span>@endif</td>
                <td class="hb-in text-center">{{ $num($row['target']) }}</td>
                <td class="hb-in text-center {{ $row['target'] !== null && $row['output'] !== null && $row['output'] < $row['target'] ? 'hb-low' : '' }}">@if($row['layout'] ?? false)@include('merchandising-sfl::admin.production.sewing.partials.layout-tag', ['small' => true]) @endif{{ $num($row['output']) }}</td>
                <td class="hb-calc text-center {{ $gapClass($row['gap']) }}">{{ $num($row['gap']) }}</td>
                <td class="hb-calc text-center">{{ $num($row['cum_target']) }}</td>
                <td class="hb-calc text-center">{{ $num($row['cum_output']) }}</td>
                <td class="hb-calc text-center {{ $gapClass($row['cum_gap']) }}">{{ $num($row['cum_gap']) }}</td>
                @foreach(\ME\MerchandisingSfl\Services\HourlySewingDashboard::HOUR_FIELDS as $f => [$label, $rule])
                    <td class="hb-in {{ $rule === 'text' ? '' : 'text-center' }}">
                        @if($canEdit)
                            <input type="{{ $rule === 'text' ? 'text' : 'number' }}" name="hours[{{ $lp }}][{{ $h }}][{{ $f }}]" value="{{ $cell($f) }}"
                                   class="hb-input {{ $rule === 'text' ? '' : 'text-center' }}" @if($rule === 'integer') min="0" step="1" @elseif($rule === 'numeric') min="0" max="999" step="0.01" @else maxlength="255" @endif title="{{ $label }}">
                        @else
                            {{ $cell($f) }}
                        @endif
                    </td>
                @endforeach
            </tr>
        @endforeach
        <tr class="hb-total">
            <th class="text-left">TOTAL</th>
            <td></td>
            <td class="text-center">{{ $num($b['total_target']) }}</td>
            <td class="text-center">{{ $num($b['total_output']) }}</td>
            <td class="text-center {{ $gapClass($b['total_gap']) }}">{{ $num($b['total_gap']) }}</td>
            <td></td><td></td><td></td>
            <th class="text-right">Target :</th>
            <td class="text-center hb-big">{{ $num($b['total_target']) }}</td>
            <th class="text-right">Target achievement :</th>
            <td class="text-center hb-big {{ $b['achievement'] !== null && $b['achievement'] < 100 ? 'hb-neg' : 'hb-pos' }}">{{ $b['achievement'] !== null ? $b['achievement'] . '%' : '' }}</td>
        </tr>
        @if(filled($b['line_recovery']) || filled($b['line_owner_due']))
            <tr class="hb-line-note">
                <th colspan="2" class="text-left">Line recovery action</th>
                <td colspan="8">{{ $b['line_recovery'] ?: '—' }}</td>
                <th class="text-right">Owner / due :</th>
                <td>{{ $b['line_owner_due'] ?: '—' }}</td>
            </tr>
        @endif
    </tbody>
</table>
