@extends('printMaster2')

@section('title', 'Hourly Sewing Production Performance')

@push('css')
<style>
    .container { max-width: none; }
</style>
@endpush

@section('contents')
    @include('merchandising-sfl::admin.production.sewing.partials.hourly-dashboard-style')
    @include('merchandising-sfl::admin.partials.print-header', ['title' => 'Hourly Sewing Production Performance', 'subtitle' => $date->format('d-M-Y'), 'page' => 'A4 landscape'])
    @forelse($blocks as $b)
        @include('merchandising-sfl::admin.production.sewing.partials.hourly-dashboard-block', ['b' => $b])
    @empty
        <p>No active sewing line.</p>
    @endforelse
@endsection
