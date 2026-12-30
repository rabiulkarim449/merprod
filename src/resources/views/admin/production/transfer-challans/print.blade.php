@extends('printMaster2')

@php $hideGeneratedNote = true; @endphp

@section('title', 'Transfer Challan - ' . $challan->challan_no)

@push('css')
@include('merchandising-sfl::admin.production.transfer-challans.partials.style')
<style>
    @media print { @page { size: A4 landscape; margin: 6mm; } body { margin: 0; } }
    .container { max-width: none; }
    /* Two copies of the same challan side by side; cut on the dashed line, one for each section. */
    .tc-sheet { display: flex; justify-content: space-between; max-width: 1100px; margin: auto; }
    .tc-sheet > .tc-copy { width: 48.5%; }
    .tc-cut { border-left: 1px dashed #555; }
    .tc-preview-note { max-width: 1100px; margin: 0 auto 8px; padding: 6px 10px; background: #fff4e0; border: 1px solid #ffd8a8; color: #8a4b00; font-size: 13px; }
    @media print { .tc-preview-note { display: none; } }
</style>
@endpush

@section('contents')
@if($preview ?? false)
    {{-- Preview: not saved yet — Make Challan on the New Challan page gives it its number. --}}
    <div class="tc-preview-note">PREVIEW — not saved, no challan number yet. Close this tab and press <strong>Make Challan</strong> to make it.</div>
@endif
<div class="tc-sheet">
    @include('merchandising-sfl::admin.production.transfer-challans.partials.copy')
    <div class="tc-cut"></div>
    @include('merchandising-sfl::admin.production.transfer-challans.partials.copy')
</div>
@endsection
