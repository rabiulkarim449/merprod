{{--
    Delivery / Return Challan of an outside factory (Embroidery or Washing done outside), laid out like
    Inventory's Delivery Challan for Shipment: To / From, address, contact, vehicle, the pieces size by
    size, receiver's signature with name and contact, prepared by, authorised.
    props: challan, type, po, cols, rows, totals, total, lines, item
--}}
@php
    $hourly = $challan->isHourly();
    $isReturn = $challan->kind === 'return';
    $blankCols = max(0, 8 - count($cols));
    $hasNoSize = isset($totals[0]) && ! $hourly;
    $minRows = 10;
@endphp
<div class="dc-paper">
    <div class="dc-company">{{ strtoupper(general()->title ?? '') }}</div>
    @if(general()?->address_one)<div class="dc-addr">{{ general()->address_one }}</div>@endif
    <div class="dc-title">{{ $challan->title() }}</div>
    <div class="dc-sub">{{ $type['from'] }} → {{ $type['to'] }} (Outside {{ $isReturn ? $type['from'] : $type['to'] }})</div>

    <div class="dc-meta">
        <table>
            <tr><td class="k">Challan No</td><td>: <strong>{{ $challan->challan_no }}</strong></td></tr>
            <tr><td class="k">{{ $isReturn ? 'From' : 'To' }}</td><td>: {{ $challan->to_name }}</td></tr>
            <tr><td class="k">Address</td><td>: {{ $challan->to_address }}</td></tr>
            <tr><td class="k">Contact No</td><td>: {{ $challan->to_contact }}</td></tr>
            <tr><td class="k">Buyer</td><td>: {{ $po->order->buyer->name ?? '' }}</td></tr>
        </table>
        <table>
            <tr><td class="k">Date</td><td>: {{ $challan->challan_date->format('d.m.y') }}</td></tr>
            <tr><td class="k">Vehicle No</td><td>: @if($challan->vehicle_no){{ $challan->vehicle_no }}@else<span class="dc-blank"></span>@endif</td></tr>
            <tr><td class="k">Style &amp; PO</td><td>: {{ $po->style->style_no ?? '' }}{{ $po?->po_no ? ' / ' . $po->po_no : '' }}</td></tr>
            <tr><td class="k">Item</td><td>: {{ $item }}</td></tr>
            <tr><td class="k">Color</td><td>: {{ $po->color->name ?? '' }}</td></tr>
        </table>
    </div>

    <table class="dc-grid">
        <thead>
            <tr>
                <th rowspan="2" class="dc-first">{{ $hourly ? 'Time' : 'Date' }}</th>
                <th colspan="{{ count($cols) + $blankCols + ($hasNoSize ? 1 : 0) }}">Size</th>
                <th rowspan="2" class="dc-total">Total</th>
                <th rowspan="2" class="dc-rem">Remarks</th>
            </tr>
            <tr>
                @foreach($cols as $name)<th>{{ $name }}</th>@endforeach
                @if($hasNoSize)<th>No size</th>@endif
                @for($i = 0; $i < $blankCols; $i++)<th></th>@endfor
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $r)
                @continue($hourly && ! $r['total'])
                <tr>
                    <td class="dc-first">{{ $r['label'] }}</td>
                    @foreach($cols as $sid => $name)<td>{{ $r['sizes'][$sid] ?? '' }}</td>@endforeach
                    @if($hasNoSize)<td>{{ $r['sizes'][0] ?? '' }}</td>@endif
                    @for($i = 0; $i < $blankCols; $i++)<td></td>@endfor
                    <td class="dc-total">{{ number_format($r['total']) }}</td>
                    <td class="dc-rem">{{ $r['remarks'] }}</td>
                </tr>
            @endforeach
            @php $shown = $hourly ? collect($rows)->filter(fn ($r) => $r['total'])->count() : count($rows); @endphp
            @for($i = $shown; $i < $minRows; $i++)
                <tr><td class="dc-first">&nbsp;</td>@for($j = 0; $j < count($cols) + $blankCols + ($hasNoSize ? 1 : 0); $j++)<td></td>@endfor<td></td><td></td></tr>
            @endfor
            <tr class="dc-sum">
                <td class="dc-first">Total</td>
                @foreach($cols as $sid => $name)<td>{{ ! empty($totals[$sid]) ? number_format($totals[$sid]) : '' }}</td>@endforeach
                @if($hasNoSize)<td>{{ ! empty($totals[0]) ? number_format($totals[0]) : '' }}</td>@endif
                @for($i = 0; $i < $blankCols; $i++)<td></td>@endfor
                <td class="dc-total">{{ number_format($total) }}</td>
                <td class="dc-rem"></td>
            </tr>
        </tbody>
    </table>
    @if($challan->remarks)<div class="dc-note"><strong>Note:</strong> {{ $challan->remarks }}</div>@endif
    <div class="dc-note">Received the above goods in good condition</div>

    <div class="dc-sign">
        <div class="box">
            <div class="slot"></div>
            <div class="line">Receiver's Signature</div>
            <div class="info">
                <div><span class="k">Receiver Name</span><span class="c">:</span><span class="v">{{ $challan->receiver_name }}</span></div>
                <div><span class="k">Receiver Contact</span><span class="c">:</span><span class="v">{{ $challan->receiver_contact }}</span></div>
            </div>
        </div>
        <div class="box">
            <div class="slot"></div>
            <div class="line">Prepared By</div>
            @if($challan->creator)<div class="who">{{ $challan->creator->name }}</div>@endif
        </div>
        <div class="box">
            <div class="slot"></div>
            <div class="line">Authorised Signature</div>
        </div>
    </div>
</div>
