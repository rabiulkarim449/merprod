@php $printMode = request()->boolean('print'); @endphp
@extends($printMode ? 'printMaster2' : adminTheme() . 'layouts.app')

@section('title')
@if($printMode)Sewing — Input Entries@else
    <title>{{ websiteTitle('Sewing — Input Entries') }}</title>
@endif
@endsection

{{-- Line Input saves, one row each: the sizes of one save side by side; ✏️ edits all its sizes at once, 🗑 deletes it.
     props: rows (paginator of entry groups), icons (row index => challan icons), from, to, lines, pos --}}
@section('contents')
<div class="flex-grow-1 msfl-module {{ $printMode ? 'msfl-print' : '' }}">
    @include('merchandising-sfl::admin.partials.page-top', ['printTitle' => 'Sewing — Input Entries', 'printPage' => 'A4 landscape'])

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
            <h4 class="mb-0">Sewing — Input Entries <small class="text-muted">{{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}</small></h4>
            <div>
                @can('msfl_prod_entry.add')
                    <a href="{{ route('msfl.production.sewing.input') }}" class="btn btn-sm ui-act ui-act-line-input" title="Line Input"><i class="fa-solid fa-arrow-right-to-bracket"></i> Line Input</a>
                @endcan
                @can('msfl_prod_entry.add')
                    <a href="{{ route('msfl.production.sewing.hourly') }}" class="btn btn-sm ui-act ui-act-hourly-output" title="Hourly Output"><i class="fa-solid fa-clock"></i> Hourly Output</a>
                @endcan
                <a href="{{ route('msfl.production.sewing.entries') }}" class="btn btn-sm ui-act ui-act-hourly-output" title="Output Entries — hourly output"><i class="fa-solid fa-list"></i> Output Entries</a>
                <a href="{{ route('msfl.production.sewing.index') }}" class="btn btn-sm ui-act ui-act-nav" title="Board"><i class="fa-solid fa-table"></i> Board</a>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" class="row mb-3 align-items-end">
                @include('merchandising-sfl::admin.production.partials.po-select', ['filter' => true, 'col' => 3])
                <div class="col-md-2 mb-2">
                    <select name="line_id" class="form-control form-control-sm" title="Line">
                        <option value="">All lines</option>
                        @foreach($lines as $l)<option value="{{ $l->id }}" @selected((string) request('line_id') === (string) $l->id)>{{ $l->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2"><input type="date" name="from" class="form-control form-control-sm" value="{{ $from->toDateString() }}" title="From"></div>
                <div class="col-md-2 mb-2"><input type="date" name="to" class="form-control form-control-sm" value="{{ $to->toDateString() }}" title="To"></div>
                <div class="col-md-3 mb-2 d-flex align-items-end flex-wrap gap-1">
                    <button type="submit" class="btn btn-sm ui-act ui-act-filter" title="Filter"><i class="fa-solid fa-filter"></i> Filter</button>
                    <a href="{{ route('msfl.production.sewing.inputs') }}" class="btn btn-sm ui-act ui-act-reset" title="Reset"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                    @include('merchandising-sfl::admin.partials.print-button')
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle">
                    <thead>
                        <tr><th>Date</th><th>Line</th><th>Buyer · Style · Color</th><th>Sizes (pcs)</th><th class="text-right">Total</th><th>Remarks</th><th>By</th><th class="text-right no-print"></th></tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $i => $g)
                            @php $e = $g->first(); $po = $e->orderPo; @endphp
                            <tr>
                                <td class="text-nowrap">{{ $e->entry_date->format('d M Y') }}<br><small class="text-muted">saved {{ $e->created_at?->format('h:i A') }}</small></td>
                                <td>{{ $e->line->name ?? '-' }}</td>
                                <td>{{ $po->order->buyer->name ?? '' }}<br><small>{{ $po->style->style_no ?? '' }} · {{ $po->color->name ?? '' }} · PO {{ $po->po_no ?? '' }}</small></td>
                                <td>
                                    @foreach(\ME\MerchandisingSfl\Models\Size::displaySort($g->pluck('size')->filter()->unique('id')) as $s)
                                        <span class="badge badge-light border mr-1">{{ $s->name }} <strong>{{ (int) $g->where('size_id', $s->id)->sum('input_qty') }}</strong></span>
                                    @endforeach
                                    @if($g->whereNull('size_id')->sum('input_qty'))<span class="badge badge-light border">All <strong>{{ (int) $g->whereNull('size_id')->sum('input_qty') }}</strong></span>@endif
                                </td>
                                <td class="text-right"><strong>{{ number_format($g->sum('input_qty')) }}</strong></td>
                                <td>{{ $g->pluck('remarks')->filter()->unique()->implode('; ') }}</td>
                                <td>{{ $e->creator->name ?? '-' }}</td>
                                <td class="text-right text-nowrap no-print">
                                    @include('merchandising-sfl::admin.production.transfer-challans.partials.icons', ['icons' => $icons[$i] ?? []])
                                    @can(\ME\MerchandisingSfl\Support\ProductionEditAccess::ABILITY)
                                        <a href="{{ route('msfl.production.sewing.inputs.edit', $e) }}" class="btn-custom ui-act ui-act-edit" title="Edit"><i class="fa-solid fa-pen-to-square"></i></a>
                                    @endcan
                                    @can('msfl_prod_entry.delete')
                                        <button type="button" class="btn-custom ui-act ui-act-delete" data-toggle="modal" data-target="#deleteInputModal"
                                            data-action="{{ route('msfl.production.sewing.inputs.destroy', $e) }}" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted">No line input in these dates.</td></tr>
                        @endforelse
                    </tbody>
                    @if($rows->count())
                        <tfoot><tr><td colspan="4" class="text-right"><strong>Total (this page)</strong></td><td class="text-right"><strong>{{ number_format($rows->getCollection()->sum(fn ($g) => $g->sum('input_qty'))) }}</strong></td><td colspan="3"></td></tr></tfoot>
                    @endif
                </table>
            </div>
            {{ $rows->links('pagination::bootstrap-5') }}
        </div>
    </div>
</div>
@can('msfl_prod_entry.delete')
    @include('merchandising-sfl::admin.partials.delete-confirm-modal', ['modalId' => 'deleteInputModal', 'label' => 'line input (all its sizes)'])
@endcan
@include('merchandising-sfl::admin.partials.select2-init')
@endsection
