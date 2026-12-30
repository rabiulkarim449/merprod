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
</style>
@endpush

@section('contents')
<div class="tc-sheet">
    @include('merchandising-sfl::admin.production.transfer-challans.partials.copy')
    <div class="tc-cut"></div>
    @include('merchandising-sfl::admin.production.transfer-challans.partials.copy')
</div>
@endsection
