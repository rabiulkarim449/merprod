@php $printMode = request()->boolean('print'); @endphp
@extends($printMode ? 'printMaster2' : adminTheme() . 'layouts.app')

@php
    $label = \ME\MerchandisingSfl\Services\ProductionFlow::label($stage);
    $split = in_array($stage, \ME\MerchandisingSfl\Services\ProductionFlow::SPLIT_STAGES, true);
    $splitNames = $split ? \ME\MerchandisingSfl\Services\ProductionFlow::splitLabels($stage) : [];
    $passName = \ME\MerchandisingSfl\Services\ProductionFlow::transferLabel($stage);
@endphp

@section('title')
@if($printMode){{ $label }}@else
    <title>{{ websiteTitle($label) }}</title>
@endif
@endsection

@section('contents')
<div class="flex-grow-1 msfl-module {{ $printMode ? 'msfl-print' : '' }}">
    @include('merchandising-sfl::admin.partials.page-top', ['printTitle' => $label, 'printPage' => 'A4 landscape'])

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="mb-0">{{ $label }}</h4>
            <div class="d-flex flex-wrap gap-1">
            @can('msfl_prod_entry.add')
                @if($stage === 'sewing')
                    {{-- Sewing is entered line by line on the Sewing board. --}}
                    <a href="{{ route('msfl.production.sewing.input') }}" class="btn btn-sm ui-act ui-act-line-input" title="Line Input"><i class="fa-solid fa-arrow-right-to-bracket"></i> Line Input</a>
                    <a href="{{ route('msfl.production.sewing.hourly') }}" class="btn btn-sm ui-act ui-act-hourly-output" title="Hourly Output"><i class="fa-solid fa-clock"></i> Hourly Output</a>
                    <a href="{{ route('msfl.production.sewing.index') }}" class="btn btn-sm ui-act ui-act-nav" title="Board"><i class="fa-solid fa-table"></i> Board</a>
                @elseif(in_array($stage, \ME\MerchandisingSfl\Services\ProductionFlow::SPLIT_STAGES, true))
                    {{-- Sent and received back on their own dates. --}}
                    @php [$sendLabel, $receiveLabel] = \ME\MerchandisingSfl\Services\ProductionFlow::splitLabels($stage); @endphp
                    <a href="{{ route('msfl.production.entries.create', ['stage' => $stage, 'mode' => 'input']) }}" class="btn btn-sm ui-act ui-act-create" title="Add"><i class="fa-solid fa-plus"></i> {{ $sendLabel }}</a>
                    <a href="{{ route('msfl.production.entries.create', ['stage' => $stage, 'mode' => 'output']) }}" class="btn btn-sm ui-act ui-act-back" title="Back"><i class="fa-solid fa-arrow-left"></i> {{ $receiveLabel }}</a>
                @else
                    <a href="{{ route('msfl.production.entries.create', ['stage' => $stage]) }}" class="btn btn-sm ui-act ui-act-create" title="Add"><i class="fa-solid fa-plus"></i> New {{ $label }} Entry</a>
                @endif
            @endcan
            {{-- Transfer Challan of what this step sent / received (opens New Challan with the transfer picked). --}}
            @php $challanFor = ['embroidery' => 'cutting_embroidery', 'washing' => 'sewing_washing', 'finishing' => 'sewing_finishing'][$stage] ?? null; @endphp
            @if($challanFor)
                @can('msfl_transfer_challan.add')
                    <a href="{{ route('msfl.production.transfer-challans.create', ['transfer' => $challanFor]) }}" class="btn btn-sm ui-act ui-act-nav" title="Transfer Challan"><i class="fa-solid fa-truck-ramp-box"></i> Challan</a>
                @endcan
            @endif
            </div>
        </div>
        <div class="card-body">
            <form method="GET" class="row mb-3 align-items-end">
                @include('merchandising-sfl::admin.production.partials.po-select', ['filter' => true, 'col' => 4])
                <div class="col-md-2 mb-2"><input type="date" name="from" class="form-control form-control-sm" value="{{ request('from') }}" title="From"></div>
                <div class="col-md-2 mb-2"><input type="date" name="to" class="form-control form-control-sm" value="{{ request('to') }}" title="To"></div>
                <div class="col-md-3 mb-2 d-flex align-items-end flex-wrap gap-1">
                    <button type="submit" class="btn btn-sm ui-act ui-act-filter" title="Filter"><i class="fa-solid fa-filter"></i> Filter</button>
                    <a href="{{ $stage === 'sewing' ? route('msfl.production.sewing.entries') : route('msfl.production.entries.index', ['stage' => $stage]) }}" class="btn btn-sm ui-act ui-act-reset" title="Reset"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                    @include('merchandising-sfl::admin.partials.print-button')
                </div>
            </form>

            <div class="table-responsive">
                {{-- One row per PO line (Order / PO · Style · Color), like Cutting; its sizes and dates open with 👁. --}}
                <table class="table table-bordered table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>#</th><th>Order / PO</th><th>Buyer</th><th>Style · Color</th>
                            <th class="text-right">Input</th><th class="text-right">{{ $passName }}</th><th class="text-right">Rework</th><th class="text-right">Reject</th>
                            @if($split)<th class="text-right" title="Input − {{ $passName }} − Reject">Balance</th>@endif
                            <th>Dates</th>
                            @unless($printMode)<th class="text-right">Actions</th>@endunless
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($groups as $g)
                            @php
                                $po = $poModels->get($g->order_po_id);
                                $first = \Carbon\Carbon::parse($g->first_date); $last = \Carbon\Carbon::parse($g->last_date);
                                $open = route('msfl.production.entries.po', ['stage' => $stage, 'orderPo' => $g->order_po_id] + request()->only('from', 'to'));
                            @endphp
                            <tr>
                                <td>{{ $loop->iteration + $groups->firstItem() - 1 }}</td>
                                <td class="text-nowrap"><a href="{{ route('msfl.production.status.show', $g->order_po_id) }}">{{ $po->order->order_no ?? '' }} · {{ $po->po_no ?? '' }}</a></td>
                                <td>{{ $po->order->buyer->name ?? '-' }}</td>
                                <td><a href="{{ $open }}">{{ $po->style->style_no ?? '' }} · {{ $po->color->name ?? '' }}</a></td>
                                <td class="text-right">{{ number_format($g->in_qty) }}</td>
                                <td class="text-right"><strong>{{ number_format($g->pass_qty) }}</strong></td>
                                <td class="text-right">{{ number_format($g->rework_qty) }}</td>
                                <td class="text-right {{ $g->reject_qty ? 'text-danger' : '' }}">{{ number_format($g->reject_qty) }}</td>
                                @if($split)<td class="text-right"><strong>{{ number_format($g->in_qty - $g->pass_qty - $g->reject_qty) }}</strong></td>@endif
                                <td class="text-nowrap">{{ $first->format('d-M-Y') }}@unless($first->equalTo($last)) – {{ $last->format('d-M-Y') }}@endunless</td>
                                @unless($printMode)
                                    <td class="text-right">@include('merchandising-sfl::admin.production.transfer-challans.partials.icons', ['icons' => $challanIcons[$g->order_po_id] ?? []]) <a href="{{ $open }}" class="btn-custom ui-act ui-act-view" title="Sizes and dates"><i class="fa-solid fa-eye"></i></a></td>
                                @endunless
                            </tr>
                        @empty
                            <tr><td colspan="12" class="text-center text-muted">No entries yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="small text-muted mt-2 mb-0">One row per Order / PO · Style · Color (all sizes and dates added up). @if($split)Input = {{ $splitNames[0] }}, {{ $passName }} = {{ $splitNames[1] }}; Balance = Input − {{ $passName }} − Reject. @endif Press <i class="fa-solid fa-eye"></i> or the style to see it size by size and date by date.</p>
            {{ $groups->links('pagination::bootstrap-5') }}
        </div>
    </div>
</div>

@include('merchandising-sfl::admin.partials.select2-init')
@endsection
