@extends('printMaster2')

@section('title', 'Line Wise Production')

@push('css')
<style>
    .container { max-width: none; }
    /* Same look as the factory's sheet: company, address, blue title, rule; plain white rows. */
    .lp-print-head { text-align: center; border-bottom: 2px solid #000; padding-bottom: 2px; margin-bottom: 8px; }
    .lp-print-head .lp-co { font-size: 26px; font-weight: 800; color: #000; line-height: 1.2; }
    .lp-print-head .lp-addr { font-size: 13px; font-weight: 700; font-style: italic; color: #000; }
    .lp-print-head .lp-ttl { font-size: 24px; font-weight: 700; color: #0066ff; margin-top: 4px; }
    .lp-table thead th { background: #d9e1f2 !important; color: #000 !important; }
    .lp-table tbody th, .lp-table tbody td, .lp-table tfoot th, .lp-table tfoot td { background: #fff !important; color: #000; }
    .lp-table td.lp-zone-green { background: #22a34a !important; color: #fff; }
    .lp-table td.lp-zone-yellow { background: #facc15 !important; color: #111; }
    .lp-table td.lp-zone-red { background: #f26464 !important; color: #fff; }
    .lp-table th, .lp-table td { border: 1.5px solid #000 !important; }
    .lp-print-sign { display: flex; justify-content: space-between; margin-top: 50px; font-weight: 700; font-size: 13px; }
</style>
@endpush

@section('contents')
    @include('merchandising-sfl::admin.partials.print-kit', ['page' => 'A4 landscape'])
    @include('merchandising-sfl::admin.production.line-production.partials.style')
    <div class="lp-print-head">
        <div class="lp-co">{{ general()->title ?? '' }}</div>
        @if(general()?->address_one)<div class="lp-addr">{{ general()->address_one }}</div>@endif
        <div class="lp-ttl">Line Wise Production</div>
    </div>
    @include('merchandising-sfl::admin.production.line-production.partials.table')
    <div class="lp-print-sign"><span>Prepared By</span><span>I.E Department</span><span>General Manager</span></div>
@endsection
