@extends('printMaster2')

@php $hideGeneratedNote = true; @endphp

@section('title', $challan->title() . ' - ' . $challan->challan_no)

@push('css')
@include('merchandising-sfl::admin.production.transfer-challans.partials.delivery-style')
<style>
    @media print { @page { size: A4 portrait; margin: 10mm; } body { margin: 0; } }
    .container { max-width: none; }
    .dc-wrap { max-width: 780px; margin: auto; }
    .tc-preview-note { max-width: 780px; margin: 0 auto 8px; padding: 6px 10px; background: #fff4e0; border: 1px solid #ffd8a8; color: #8a4b00; font-size: 13px; }
    @media print { .tc-preview-note { display: none; } }
</style>
@endpush

@section('contents')
@if($preview ?? false)
    <div class="tc-preview-note">PREVIEW — not saved, no challan number yet. Close this tab and press <strong>Make Challan</strong> to make it.</div>
@endif
<div class="dc-wrap">
    @include('merchandising-sfl::admin.production.transfer-challans.partials.delivery')
</div>
@endsection
