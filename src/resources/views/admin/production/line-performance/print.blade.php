@extends('printMaster2')

@section('title', 'Daily Line Wise Performance')

@push('css')
<style>
    .container { max-width: none; }
</style>
@endpush

@section('contents')
    @include('merchandising-sfl::admin.production.line-performance.partials.style')
    @include('merchandising-sfl::admin.partials.print-header', ['title' => 'Daily Line Wise Performance', 'subtitle' => $date->format('d-M-Y'), 'page' => 'A4 landscape'])
    @include('merchandising-sfl::admin.production.line-performance.partials.table')
    <div class="lp-sign"><div>Prepared By</div><div>IE Department</div><div>General Manager</div></div>
@endsection
