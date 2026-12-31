{{--
    Delivery / Return Challan of an outside factory (Embroidery or Washing done outside), laid out like
    Inventory's Delivery Challan for Shipment: To / From, address, contact, vehicle, one line per
    style · color with its pieces (size by size is on the challan's page), extra lines (e.g. a sample),
    receiver's signature with name and contact, prepared by, authorised.
    props: challan, type, styles, buyers, extra
--}}
@php
    $isReturn = $challan->kind === 'return';
    $work = ($type['outside'] ?? '') === 'washing' ? 'Wash' : 'Embroidery';
    $autoRemark = $isReturn ? 'Return' : 'For ' . $work . ' & Returnable';
    $extra = collect($extra ?? []);
    $sum = collect($styles)->sum('total') + $extra->sum(fn ($x) => (int) ($x['qty'] ?? 0));
    $lineCount = count($styles) + $extra->count();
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
        </table>
        <table>
            <tr><td class="k">Date</td><td>: {{ $challan->challan_date->format('d.m.y') }}</td></tr>
            <tr><td class="k">Vehicle No</td><td>: @if($challan->vehicle_no){{ $challan->vehicle_no }}@else<span class="dc-blank"></span>@endif</td></tr>
            <tr><td class="k">Buyer</td><td>: {{ $buyers }}</td></tr>
        </table>
    </div>

    <table class="dc-grid">
        <thead>
            <tr>
                <th style="width:32px">SL</th>
                <th>PO No / Style No</th>
                <th>Description of Item</th>
                <th>Color</th>
                <th style="width:70px">Qty</th>
                <th style="width:44px">Unit</th>
                <th class="dc-rem">Remarks</th>
            </tr>
        </thead>
        <tbody>
            @foreach($styles as $s)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $s['po']->po_no ? $s['po']->po_no . ' / ' : '' }}{{ $s['po']->style->style_no ?? '' }}</td>
                    <td>{{ $s['item'] }}</td>
                    <td>{{ $s['po']->color->name ?? '' }}</td>
                    <td class="dc-total">{{ number_format($s['total']) }}</td>
                    <td>PCS</td>
                    <td class="dc-rem">{{ $autoRemark }}</td>
                </tr>
            @endforeach
            @foreach($extra as $x)
                <tr>
                    <td>{{ count($styles) + $loop->iteration }}</td>
                    <td></td>
                    <td>{{ $x['description'] ?? '' }}</td>
                    <td></td>
                    <td class="dc-total">{{ isset($x['qty']) && $x['qty'] !== null ? number_format((int) $x['qty']) : '' }}</td>
                    <td>{{ isset($x['qty']) && $x['qty'] !== null ? 'PCS' : '' }}</td>
                    <td class="dc-rem">{{ $x['remarks'] ?? '' }}</td>
                </tr>
            @endforeach
            @for($i = $lineCount; $i < $minRows; $i++)
                <tr><td>&nbsp;</td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
            @endfor
            <tr class="dc-sum">
                <td colspan="4" style="text-align:right">Total</td>
                <td class="dc-total">{{ number_format($sum) }}</td>
                <td>PCS</td>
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
