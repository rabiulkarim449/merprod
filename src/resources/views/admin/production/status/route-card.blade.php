{{-- Route Card of one PO, laid out like the factory's "SFL- Route Card" sheet (screen, and print on A4 portrait). --}}
@extends($printMode ? 'printMaster2' : adminTheme() . 'layouts.app')

@php
    $hideGeneratedNote = true;
    $blankCols = max(0, 9 - count($cols));
    $span = count($cols) + $blankCols;
@endphp

@section('title')
@if($printMode)Route Card - {{ $po->po_no }}@else
    <title>{{ websiteTitle('Route Card') }}</title>
@endif
@endsection

@push('css')
<style>
    @media print { @page { size: A4 portrait; margin: 8mm; } body { margin: 0; } }
    .rc { font-family: Calibri, 'Segoe UI', Arial, sans-serif; color: #000; background: #fff; max-width: 760px; margin: 0 auto; font-size: 11px; }
    .rc-company { text-align: center; font-family: 'Times New Roman', Times, serif; font-size: 22px; font-weight: 700; text-transform: uppercase; line-height: 1.1; }
    .rc-addr { text-align: center; font-family: 'Times New Roman', Times, serif; font-size: 12.5px; text-transform: uppercase; }
    .rc-title { position: relative; text-align: center; margin: 10px 0 4px; }
    .rc-title strong { font-size: 13px; font-style: italic; text-decoration: underline; }
    .rc-title .rc-rep { position: absolute; right: 0; bottom: 0; font-weight: 700; font-size: 11px; }
    .rc table { border-collapse: collapse; width: 100%; }
    .rc .rc-info { border-top: 1px solid #000; margin-bottom: 6px; }
    .rc .rc-info td { border: 0 !important; background: none !important; padding: 3px 2px; font-size: 11px; }
    .rc .rc-info td.v { border-bottom: 1px solid #999 !important; width: 38%; }
    .rc .rc-info td.k { width: 12%; white-space: nowrap; }
    .rc .rc-grid { table-layout: fixed; border: 1.5px solid #000; }
    .rc .rc-grid th, .rc .rc-grid td { border: 1px solid #000; text-align: center; vertical-align: middle; height: 34px; padding: 1px; font-size: 11px; background: #fff !important; color: #000; }
    .rc .rc-grid th { font-weight: 700; }
    .rc .rc-grid th.rc-size { color: #1d6fd8; font-size: 10px; line-height: 1.1; }
    .rc .rc-grid .rc-lbl { width: 22%; text-align: left; color: #1d6fd8; font-size: 10px; line-height: 1.15; padding-left: 3px; }
    .rc .rc-grid .rc-lbl small { display: block; padding-left: 26px; font-size: 9.5px; }
    .rc .rc-grid th.rc-lbl { color: #000; text-align: center; font-size: 11px; }
    .rc .rc-grid .rc-total { width: 7%; font-weight: 700; }
    .rc .rc-grid .rc-date { width: 10%; font-size: 10px; }
    .rc .rc-grid td.rc-fig { font-weight: 700; font-size: 10.5px; }
    .rc-sign { display: flex; justify-content: space-between; margin-top: 70px; }
    .rc-sign + .rc-sign { margin-top: 50px; }
    .rc-sign div { width: 22%; font-size: 10.5px; white-space: nowrap; }
</style>
@endpush

@section('contents')
<div class="flex-grow-1 msfl-module">
    @unless($printMode)
        @include('merchandising-sfl::admin.partials.page-top')
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-1">
                <h4 class="mb-0">Route Card <small class="text-muted">· {{ $po->style->style_no ?? '' }} · {{ $po->color->name ?? '' }} · {{ $po->po_no }}</small></h4>
                <div class="d-flex gap-1">
                    <a href="{{ route('msfl.production.status.route-card.print', $po) }}" target="_blank" class="btn btn-sm ui-act ui-act-print" title="Print"><i class="fa-solid fa-print"></i> Print</a>
                    <a href="{{ route('msfl.production.status.show', $po) }}" class="btn btn-sm ui-act ui-act-back" title="Back"><i class="fa-solid fa-arrow-left"></i> Back</a>
                </div>
            </div>
            <div class="card-body">
                <div style="border: 1px solid #ddd; padding: 14px; max-width: 800px; margin: 0 auto;">
    @endunless

    <div class="rc">
        <div class="rc-company">{{ general()->title ?? '' }}</div>
        @if(general()?->address_one)<div class="rc-addr">{{ general()->address_one }}</div>@endif
        <div class="rc-title"><strong>ROUTE CARD</strong><span class="rc-rep">Reporting Date : {{ now()->format('d-M-Y') }}</span></div>

        <table class="rc-info">
            <tr><td class="k">Buyer</td><td class="v">: {{ $po->order->buyer->name ?? '' }}</td><td class="k">PO #</td><td class="v">: {{ $po->po_no }}</td></tr>
            <tr><td class="k">Style</td><td class="v">: {{ $po->style->style_no ?? '' }}</td><td class="k">Item</td><td class="v">: {{ $item }}</td></tr>
            <tr><td class="k">Order Qty</td><td class="v">: {{ number_format((int) $po->po_qty) }}</td><td class="k">Color</td><td class="v">: {{ $po->color->name ?? '' }}</td></tr>
        </table>

        <table class="rc-grid">
            <thead>
                <tr>
                    <th rowspan="2" class="rc-lbl">Transfers</th>
                    <th colspan="{{ $span }}">Size</th>
                    <th rowspan="2" class="rc-total">Total</th>
                    <th rowspan="2" class="rc-date">Date</th>
                </tr>
                <tr>
                    @foreach($cols as $name)<th class="rc-size">{{ $name }}</th>@endforeach
                    @for($i = 0; $i < $blankCols; $i++)<th class="rc-size"></th>@endfor
                </tr>
            </thead>
            <tbody>
                @foreach($rows as $r)
                    <tr>
                        <td class="rc-lbl">{{ $r['label'] }}@if($r['sub'])<small>{{ $r['sub'] }}</small>@endif</td>
                        @foreach($cols as $sid => $name)<td class="rc-fig">{{ isset($r['cells'][$sid]) ? number_format($r['cells'][$sid]) : '' }}</td>@endforeach
                        @for($i = 0; $i < $blankCols; $i++)<td></td>@endfor
                        <td class="rc-total">{{ $r['total'] ? number_format($r['total']) : '' }}</td>
                        <td class="rc-date">{{ $r['date']?->format('d-M-y') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @foreach($signs as $line)
            <div class="rc-sign">@foreach($line as $who)<div>{{ $who }}</div>@endforeach</div>
        @endforeach
    </div>

    @unless($printMode)
                </div>
                <p class="small text-muted mt-2 mb-0 text-center">Figures are the Production Status ones; Date = the last date of that row. Sewing Qty is one total (sewing output has no size); Transfer to Store (For Wash/Print) stays empty; Transfer to Store = Inventory Finish Store receives; Shipment = Inventory shipments (none yet → Commercial Invoice qty). Their sizes show only when known (store took every packed piece; invoice cartons or Buyer QC passed packed pcs match).</p>
            </div>
        </div>
    @endunless
</div>
@endsection
