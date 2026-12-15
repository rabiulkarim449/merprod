@extends('printMaster2')

@section('title', 'Line Wise Production')

@push('css')
<style>
    .container { max-width: none; }
</style>
@endpush

@section('contents')
    @include('merchandising-sfl::admin.production.line-production.partials.style')
    @include('merchandising-sfl::admin.partials.print-header', ['title' => 'Line Wise Production', 'subtitle' => $fromDate->format('d-M-Y') . ($oneDay ? '' : ' to ' . $toDate->format('d-M-Y')), 'page' => 'A4 landscape'])
    @include('merchandising-sfl::admin.production.line-production.partials.table')
    @unless($oneDay)
        @include('merchandising-sfl::admin.production.line-production.partials.days')
    @endunless
    <div class="lp-sign"><div>Prepared By</div><div>IE Department</div><div>General Manager</div></div>
@endsection
