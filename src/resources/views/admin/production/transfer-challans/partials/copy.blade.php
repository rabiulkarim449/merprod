{{--
    One copy of a Transfer Challan, laid out like the factory's paper (SFL Cutting-Sewing / Sewing-Finishing Challan).
    props: challan, type, po, cols, rows, totals, total, lines, item, outside
--}}
@php
    use ME\MerchandisingSfl\Services\TransferChallans as TC;
    $hourly = $challan->isHourly();
    $pair = $type['pair'] ?? null;
    $boxes = [[$type['from'] . ' to ' . $type['to'], true], [$pair ? TC::TYPES[$pair]['from'] . ' to ' . TC::TYPES[$pair]['to'] : '', false]];
    $blankCols = max(0, 8 - count($cols));
    $minRows = $hourly ? 0 : 7;
    $hasNoSize = isset($totals[0]) && ! $hourly;
    $span = count($cols) + $blankCols + ($hasNoSize ? 1 : 0);
@endphp
<div class="tc-copy">
    <div class="tc-company">{{ general()->title ?? '' }}</div>
    @if(general()?->address_one)<div class="tc-addr">{{ general()->address_one }}</div>@endif
    <div class="tc-head">
        <div class="tc-date">Date: <strong>{{ $challan->challan_date->format('d-M-Y') }}</strong></div>
        <div class="tc-title">
            <div class="tc-boxes">
                @foreach($boxes as [$text, $on])
                    <div><span class="tc-box">{!! $on ? '&#10004;' : '&nbsp;' !!}</span> {{ strtoupper($text) }}</div>
                @endforeach
            </div>
            <div class="tc-brace">TRANSFER CHALLAN @if($outside)<br><span class="tc-out">OUTSIDE</span>@endif</div>
        </div>
        <div class="tc-no">Challan No : <strong>{{ $challan->challan_no }}</strong></div>
    </div>

    <table class="tc-info">
        <tr><td class="k">Buyer</td><td class="v">: {{ $po->order->buyer->name ?? '' }}</td><td class="k">Line #</td><td class="v">: {{ $lines }}</td></tr>
        <tr><td class="k">Style &amp; PO</td><td class="v">: {{ $po->style->style_no ?? '' }}{{ $po?->po_no ? ' / ' . $po->po_no : '' }}</td><td class="k">Item</td><td class="v">: {{ $item }}</td></tr>
        <tr><td class="k">Order Qty</td><td class="v">: {{ $po ? number_format((int) $po->po_qty) : '' }}</td><td class="k">Color</td><td class="v">: {{ $po->color->name ?? '' }}</td></tr>
    </table>

    <table class="tc-grid">
        <thead>
            <tr>
                <th rowspan="2" class="tc-first">{{ $hourly ? 'Time' : 'Date' }}</th>
                <th colspan="{{ $span }}">Size</th>
                <th rowspan="2" class="tc-total">Total</th>
                <th rowspan="2" class="tc-rem">Remarks</th>
            </tr>
            <tr>
                @foreach($cols as $name)<th class="tc-size">{{ $name }}</th>@endforeach
                @if($hasNoSize)<th class="tc-size">No size</th>@endif
                @for($i = 0; $i < $blankCols; $i++)<th class="tc-size"></th>@endfor
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $r)
                <tr>
                    <td class="tc-first">{{ $r['label'] }}</td>
                    @foreach($cols as $sid => $name)<td>{{ $r['sizes'][$sid] ?? '' }}</td>@endforeach
                    @if($hasNoSize)<td>{{ $r['sizes'][0] ?? '' }}</td>@endif
                    @for($i = 0; $i < $blankCols; $i++)<td></td>@endfor
                    <td class="tc-total">{{ $r['total'] ? number_format($r['total']) : '' }}</td>
                    <td class="tc-rem">{{ $r['remarks'] }}</td>
                </tr>
            @endforeach
            @for($i = count($rows); $i < $minRows; $i++)
                <tr><td class="tc-first">&nbsp;</td>@for($j = 0; $j < $span; $j++)<td></td>@endfor<td></td><td></td></tr>
            @endfor
            <tr class="tc-sum">
                <td class="tc-first">Total</td>
                @foreach($cols as $sid => $name)<td>{{ ! empty($totals[$sid]) ? number_format($totals[$sid]) : '' }}</td>@endforeach
                @if($hasNoSize)<td>{{ ! empty($totals[0]) ? number_format($totals[0]) : '' }}</td>@endif
                @for($i = 0; $i < $blankCols; $i++)<td></td>@endfor
                <td class="tc-total">{{ number_format($total) }}</td>
                <td class="tc-rem">{{ $challan->remarks }}</td>
            </tr>
        </tbody>
    </table>

    <div class="tc-sign">
        @foreach($type['sign'] as $column)
            <div class="tc-sign-col">
                @foreach($column as $who)<div class="tc-sign-line">{{ $who }}</div>@endforeach
            </div>
        @endforeach
    </div>
</div>
