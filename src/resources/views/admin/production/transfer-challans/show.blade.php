@extends(adminTheme() . 'layouts.app')

@php use ME\MerchandisingSfl\Services\TransferChallans as TC; @endphp

@section('title')
    <title>{{ websiteTitle($challan->title() . ' ' . $challan->challan_no) }}</title>
@endsection

@section('contents')
<div class="flex-grow-1 msfl-module">
    @include('merchandising-sfl::admin.partials.page-top')
    @include('merchandising-sfl::admin.production.transfer-challans.partials.style')
    @if($challan->isOutsidePaper())@include('merchandising-sfl::admin.production.transfer-challans.partials.delivery-style')@endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-1">
            <h4 class="mb-0">{{ $challan->title() }} {{ $challan->challan_no }} <small class="text-muted">· {{ TC::label($challan->transfer) }}</small></h4>
            <div class="d-flex gap-1">
                <a href="{{ route('msfl.production.transfer-challans.print', $challan) }}" target="_blank" class="btn btn-sm ui-act ui-act-print" title="{{ $challan->isOutsidePaper() ? 'Print (A4)' : 'Print (2 copies)' }}"><i class="fa-solid fa-print"></i> Print</a>
                @can('msfl_transfer_challan.delete')
                    <button type="button" class="btn btn-sm ui-act ui-act-delete" data-toggle="modal" data-target="#deleteChallanModal" data-action="{{ route('msfl.production.transfer-challans.destroy', $challan) }}" title="Delete"><i class="fa-solid fa-trash"></i> Delete</button>
                @endcan
                <a href="{{ route('msfl.production.transfer-challans.index') }}" class="btn btn-sm ui-act ui-act-back" title="Back"><i class="fa-solid fa-arrow-left"></i> Back</a>
            </div>
        </div>
        <div class="card-body">
            <div style="max-width: {{ $challan->isOutsidePaper() ? 780 : 640 }}px; margin: 0 auto; border: 1px solid #ddd; padding: 12px;">
                @include('merchandising-sfl::admin.production.transfer-challans.partials.' . ($challan->isOutsidePaper() ? 'delivery' : 'copy'))
            </div>
            <p class="small text-muted mt-2 mb-0 text-center">Made by {{ $challan->creator->name ?? '-' }} · {{ $challan->created_at?->format('d-M-Y h:i A') }} · from {{ $type['source'] }}. {{ $challan->isOutsidePaper() ? 'Print gives it on one A4 page.' : 'Print gives two copies on one A4 landscape page.' }}</p>
        </div>
    </div>
</div>

@include('merchandising-sfl::admin.partials.delete-confirm-modal', ['modalId' => 'deleteChallanModal', 'label' => 'challan'])
@endsection
