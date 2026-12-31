@php $printMode = request()->boolean('print'); @endphp
@extends($printMode ? 'printMaster2' : adminTheme() . 'layouts.app')

@php use ME\MerchandisingSfl\Services\TransferChallans as TC; @endphp

@section('title')
@if($printMode)Transfer Challan @else
    <title>{{ websiteTitle('Transfer Challan') }}</title>
@endif
@endsection

@section('contents')
<div class="flex-grow-1 msfl-module {{ $printMode ? 'msfl-print' : '' }}">
    @include('merchandising-sfl::admin.partials.page-top', ['printTitle' => 'Transfer Challan', 'printPage' => 'A4 landscape'])

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="mb-0">Transfer Challan</h4>
            <div class="d-flex gap-1">
                @can('msfl_transfer_challan.settings')
                    <button type="button" class="btn btn-sm ui-act ui-act-settings" data-toggle="modal" data-target="#tcSettings" title="Settings"><i class="fa-solid fa-gear"></i> Settings</button>
                @endcan
                @can('msfl_transfer_challan.add')
                    <a href="{{ route('msfl.production.transfer-challans.create') }}" class="btn btn-sm ui-act ui-act-create" title="New Challan"><i class="fa-solid fa-plus"></i> New Challan</a>
                @endcan
            </div>
        </div>
        <div class="card-body">
            <form method="GET" class="row mb-3 align-items-end">
                <div class="col-md-3 mb-2">
                    <select name="transfer" class="form-control form-control-sm">
                        <option value="">All transfers</option>
                        @foreach(TC::TYPES as $k => $t)<option value="{{ $k }}" @selected(request('transfer') === $k)>{{ TC::label($k) }}</option>@endforeach
                    </select>
                </div>
                @include('merchandising-sfl::admin.production.partials.po-select', ['filter' => true, 'col' => 3])
                <div class="col-md-1 mb-2"><input type="text" name="q" class="form-control form-control-sm" value="{{ request('q') }}" placeholder="Challan No"></div>
                <div class="col-md-1 mb-2"><input type="date" name="from" class="form-control form-control-sm" value="{{ request('from') }}" title="From"></div>
                <div class="col-md-1 mb-2"><input type="date" name="to" class="form-control form-control-sm" value="{{ request('to') }}" title="To"></div>
                <div class="col-md-3 mb-2 d-flex align-items-end flex-wrap gap-1">
                    <button type="submit" class="btn btn-sm ui-act ui-act-filter" title="Filter"><i class="fa-solid fa-filter"></i> Filter</button>
                    <a href="{{ route('msfl.production.transfer-challans.index') }}" class="btn btn-sm ui-act ui-act-reset" title="Reset"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                    @include('merchandising-sfl::admin.partials.print-button')
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>#</th><th>Challan No</th><th>Date</th><th>Transfer</th><th>Buyer</th><th>Style · Color</th><th>PO</th><th>Line</th>
                            <th class="text-right">Pcs</th><th>Made By</th>
                            @unless($printMode)<th class="text-right">Actions</th>@endunless
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($challans as $c)
                            @php
                                // One style (in-house, most outside) or several (a delivery / return challan): each item keeps its style.
                                $cpos = $c->orderPo ? collect([$c->orderPo]) : $c->items->pluck('orderPo')->filter()->unique('id')->values();
                            @endphp
                            <tr>
                                <td>{{ $loop->iteration + $challans->firstItem() - 1 }}</td>
                                <td class="text-nowrap"><a href="{{ route('msfl.production.transfer-challans.show', $c) }}"><strong>{{ $c->challan_no }}</strong></a>@if($c->isOutsidePaper())<br><span class="badge badge-{{ $c->kind === 'return' ? 'info' : 'warning' }}">{{ $c->title() }}</span>@endif</td>
                                <td class="text-nowrap">{{ $c->challan_date->format('d-M-Y') }}</td>
                                <td class="text-nowrap">{{ TC::label($c->transfer) }}@if($c->isOutsidePaper())<br><small class="text-muted">{{ $c->kind === 'return' ? 'From' : 'To' }}: {{ $c->to_name }}</small>@endif</td>
                                <td>{{ $cpos->pluck('order.buyer.name')->filter()->unique()->implode(', ') ?: '-' }}</td>
                                <td>{!! $cpos->map(fn ($p) => e(($p->style->style_no ?? '') . ' · ' . ($p->color->name ?? '')))->implode('<br>') !!}</td>
                                <td class="text-nowrap">{!! $cpos->map(fn ($p) => e($p->po_no ?? ''))->implode('<br>') !!}</td>
                                <td>{{ $c->items->pluck('line.name')->filter()->unique()->implode(', ') ?: '-' }}</td>
                                <td class="text-right"><strong>{{ number_format((int) $c->total_qty) }}</strong></td>
                                <td>{{ $c->creator->name ?? '-' }}</td>
                                @unless($printMode)
                                    <td class="text-right text-nowrap">
                                        <a href="{{ route('msfl.production.transfer-challans.show', $c) }}" class="btn-custom ui-act ui-act-view" title="View"><i class="fa-solid fa-eye"></i></a>
                                        <a href="{{ route('msfl.production.transfer-challans.print', $c) }}" target="_blank" class="btn-custom ui-act ui-act-print" title="{{ $c->isOutsidePaper() ? 'Print (A4)' : 'Print (2 copies)' }}"><i class="fa-solid fa-print"></i></a>
                                        @can('msfl_transfer_challan.delete')
                                            <button type="button" class="btn-custom ui-act ui-act-delete" data-toggle="modal" data-target="#deleteChallanModal" data-action="{{ route('msfl.production.transfer-challans.destroy', $c) }}" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                        @endcan
                                    </td>
                                @endunless
                            </tr>
                        @empty
                            <tr><td colspan="11" class="text-center text-muted">No challans yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="small text-muted mt-2 mb-0">A challan is made from entries already saved (Line Input, Hourly Output, Embroidery / Washing send and receive, Receive in Finishing) — press <strong>New Challan</strong>, pick the transfer and dates (from – to; all styles or one), tick the rows of a style. Print gives two copies of it on one A4 landscape page, one for each section.</p>
            {{ $challans->links('pagination::bootstrap-5') }}
        </div>
    </div>
</div>

@can('msfl_transfer_challan.settings')
    <div class="modal fade" id="tcSettings" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <form method="POST" action="{{ route('msfl.production.transfer-challans.settings') }}">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">In-house / Outside</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body">
                        @foreach(TC::OUTSIDE_STAGES as $stage => $label)
                            <div class="mb-2">
                                <label class="form-label mb-1">{{ $label }}</label>
                                <div>
                                    <label class="mr-3"><input type="radio" name="outside_{{ $stage }}" value="0" @checked(! $outside[$stage]) onchange="this.form.querySelector('[data-out={{ $stage }}]').disabled = true"> In-house</label>
                                    <label><input type="radio" name="outside_{{ $stage }}" value="1" @checked($outside[$stage]) onchange="this.form.querySelector('[data-out={{ $stage }}]').disabled = false"> Outside</label>
                                    <input type="hidden" name="outside[]" value="{{ $stage }}" data-out="{{ $stage }}" @disabled(! $outside[$stage])>
                                </div>
                            </div>
                        @endforeach
                        <small class="text-muted">In-house = Transfer Challan. Outside = the work is done by another factory: Delivery Challan when the pieces are sent, Return Challan when they come back (factory, receiver and vehicle on it).</small>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm ui-act ui-act-cancel" data-dismiss="modal"><i class="fa-solid fa-ban"></i> Cancel</button>
                        <button type="submit" class="btn btn-sm ui-act ui-act-save"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endcan

@include('merchandising-sfl::admin.partials.delete-confirm-modal', ['modalId' => 'deleteChallanModal', 'label' => 'challan'])
@include('merchandising-sfl::admin.partials.select2-init')
@endsection
