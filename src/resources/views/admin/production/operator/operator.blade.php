@extends(adminTheme() . 'layouts.app')

@section('title')
    <title>{{ websiteTitle('Operator Production — ' . $operator['name']) }}</title>
@endsection

{{-- One operator's day-wise production (link next to the name on the report): only the days worked. --}}
@php
    $zones = \ME\MerchandisingSfl\Services\OperatorProduction::ZONES;
    $pctTxt = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.') . '%';
    $period = $from->equalTo($to) ? $from->format('d-m-Y') : $from->format('d-m-Y') . ' to ' . $to->format('d-m-Y');
    $query = ['key' => $operator['id'], 'from' => $from->toDateString(), 'to' => $to->toDateString()];
@endphp

@section('contents')
<div class="flex-grow-1 msfl-module">
    @include('merchandising-sfl::admin.partials.alerts')
    @include('merchandising-sfl::admin.partials.ui-kit')
    @include('merchandising-sfl::admin.production.operator.partials.style')
    <style>
        .op-who { display: flex; gap: 16px; align-items: center; }
        .op-who-photo { width: 64px; height: 76px; border-radius: 8px; border: 1px solid #d5dee6; object-fit: cover; background: #e8edf2; display: flex; align-items: center; justify-content: center; font-size: 30px; font-weight: 800; color: #52606d; }
        .op-who-name { font-size: 20px; font-weight: 800; line-height: 1.2; }
        .op-new { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; border-radius: 4px; padding: 0 6px; font-weight: 700; }
    </style>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-1">
            <div class="op-who">
                @if($operator['photo'])
                    <img src="{{ $operator['photo'] }}" alt="" class="op-who-photo" onerror="this.outerHTML='<span class=&quot;op-who-photo&quot;>{{ mb_substr($operator['name'], 0, 1) }}</span>'">
                @else
                    <span class="op-who-photo">{{ mb_substr($operator['name'], 0, 1) }}</span>
                @endif
                <div>
                    <div class="op-who-name">{{ $operator['name'] }}</div>
                    <div class="text-muted">ID: @if($operator['is_new'])<span class="op-new" title="Not in HR yet">New</span>@else<strong>{{ $operator['code'] }}</strong>@endif
                        @if($operator['designation']) · {{ $operator['designation'] }}@endif</div>
                    <div class="small text-muted">Operator Production · {{ $period }}</div>
                </div>
            </div>
            <div>
                <a href="{{ route('msfl.production.operator-production.index', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="btn btn-sm ui-act ui-act-nav" title="Report"><i class="fa-solid fa-table-list"></i> Report</a>
                <a href="{{ route('msfl.production.operator-production.operator.print', $query) }}" target="_blank" class="btn btn-sm ui-act ui-act-print" title="Print"><i class="fa-solid fa-print"></i> Print</a>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" class="row mb-3 align-items-end">
                <div class="col-md-2 mb-2"><label class="small mb-1">From</label><input type="date" name="from" class="form-control form-control-sm" value="{{ $from->toDateString() }}" max="{{ now()->toDateString() }}"></div>
                <div class="col-md-2 mb-2"><label class="small mb-1">To</label><input type="date" name="to" class="form-control form-control-sm" value="{{ $to->toDateString() }}" max="{{ now()->toDateString() }}"></div>
                <div class="col-md-3 mb-2 d-flex align-items-end flex-wrap gap-1">
                    <button type="submit" class="btn btn-sm ui-act ui-act-filter" title="Filter"><i class="fa-solid fa-filter"></i> Filter</button>
                </div>
            </form>

            <div class="op-chips mb-2">
                <span class="op-chip">Days worked: <strong>{{ $total['days'] }}</strong></span>
                <span class="op-chip">Target: <strong>{{ $total['target'] !== null ? number_format($total['target']) : '—' }}</strong></span>
                <span class="op-chip">Production: <strong>{{ number_format($total['output']) }}</strong></span>
                <span class="op-chip">Alter: <strong>{{ number_format($total['alter']) }}</strong></span>
                <span class="op-chip {{ $total['zone'] ? 'op-chip-' . $total['zone'] : '' }}">Achv. %: <strong>{{ $pctTxt($total['pct']) }}</strong></span>
            </div>

            @include('merchandising-sfl::admin.production.operator.partials.operator-table')
            <p class="small text-muted mb-0">Only the days worked (with Production). Achv. % = (production − alter) ÷ target × 100; the total counts the days with a target.</p>
        </div>
    </div>
</div>
@endsection
