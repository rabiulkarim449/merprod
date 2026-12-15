@extends(adminTheme() . 'layouts.app')

@section('title')
    <title>{{ websiteTitle('Line Wise Production') }}</title>
@endsection

@section('contents')
@php $q = array_filter(['from_date' => $fromDate->toDateString(), 'to_date' => $toDate->toDateString(), 'line_id' => request('line_id'), 'from' => $from, 'to' => $to]); @endphp
<div class="flex-grow-1 msfl-module">
    @include('merchandising-sfl::admin.partials.alerts')
    @include('merchandising-sfl::admin.partials.ui-kit')
    @include('merchandising-sfl::admin.production.line-production.partials.style')

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
            <h4 class="mb-0">Line Wise Production <small class="text-muted">{{ $fromDate->format('d M Y') }}@unless($oneDay) – {{ $toDate->format('d M Y') }}@endunless</small></h4>
            <div>
                <a href="{{ route('msfl.production.hourly-board.index', array_filter(['date' => $toDate->toDateString(), 'line_id' => request('line_id')])) }}" class="btn btn-sm ui-act ui-act-nav" title="Hourly Sewing Dashboard"><i class="fa-solid fa-table-cells"></i> Hourly Dashboard</a>
                @if($canSettings)
                    <button type="button" class="btn btn-sm ui-act ui-act-nav" data-toggle="modal" data-target="#lpSettings" title="Performance / Zone limits"><i class="fa-solid fa-gear"></i> Settings</button>
                @endif
                <a href="{{ route('msfl.production.line-production.print', $q) }}" target="_blank" class="btn btn-sm ui-act ui-act-print" title="Print"><i class="fa-solid fa-print"></i> Print</a>
                <button type="button" class="btn btn-sm btn-dark" id="lpFsOpen" title="Full screen (F)"><i class="fa-solid fa-expand"></i> Full Screen</button>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" class="row mb-3 align-items-end">
                <div class="col-md-2 mb-2"><label class="form-label small mb-0">Date From</label><input type="date" name="from_date" class="form-control form-control-sm" value="{{ $fromDate->toDateString() }}" max="{{ now()->toDateString() }}"></div>
                <div class="col-md-2 mb-2"><label class="form-label small mb-0">Date To</label><input type="date" name="to_date" class="form-control form-control-sm" value="{{ $toDate->toDateString() }}" max="{{ now()->toDateString() }}"></div>
                <div class="col-md-2 mb-2">
                    <label class="form-label small mb-0">Line</label>
                    <select name="line_id" class="form-control form-control-sm msfl-select2">
                        <option value="">All lines</option>
                        @foreach($lines as $line)<option value="{{ $line->id }}" @selected(request('line_id') == $line->id)>{{ $line->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-1 mb-2 px-1">
                    <label class="form-label small mb-0">Hour From</label>
                    <select name="from" class="form-control form-control-sm">
                        @foreach($hourOptions[0] as $h => $label)<option value="{{ $h }}" @selected($from == $h)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-1 mb-2 px-1">
                    <label class="form-label small mb-0">Hour To</label>
                    <select name="to" class="form-control form-control-sm">
                        @foreach($hourOptions[1] as $h => $label)<option value="{{ $h }}" @selected($to == $h)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-3 mb-2 d-flex align-items-end flex-wrap gap-1">
                    <button type="submit" class="btn btn-sm ui-act ui-act-filter" title="Filter"><i class="fa-solid fa-filter"></i> Filter</button>
                    @php $quick = ['Today' => [today(), today()], '7 days' => [today()->subDays(6), today()], '15 days' => [today()->subDays(14), today()], 'This month' => [today()->startOfMonth(), today()], 'Last month' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()]]; @endphp
                    <div class="dropdown d-inline-block">
                        <button type="button" class="btn btn-sm ui-act ui-act-nav dropdown-toggle" data-toggle="dropdown" title="Quick date range"><i class="fa-regular fa-calendar"></i> Range</button>
                        <div class="dropdown-menu">
                            @foreach($quick as $label => [$a, $b])
                                <a class="dropdown-item" href="{{ route('msfl.production.line-production.index', array_filter(['from_date' => $a->toDateString(), 'to_date' => $b->toDateString(), 'line_id' => request('line_id'), 'from' => $from, 'to' => $to])) }}">{{ $label }}</a>
                            @endforeach
                        </div>
                    </div>
                    <a href="{{ route('msfl.production.line-production.index') }}" class="btn btn-sm ui-act ui-act-reset" title="Reset"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                </div>
            </form>

            <div id="lpFull">
                <div class="lp-fs-bar">
                    <div class="lp-fs-brand">
                        @if(report_logo_url())<img src="{{ report_logo_url() }}" alt="">@endif
                        <div>
                            <div class="lp-fs-company">{{ general()->title ?? '' }}</div>
                            @if(general()?->address_one)<div class="lp-fs-address">{{ general()->address_one }}</div>@endif
                        </div>
                    </div>
                    <div class="lp-fs-head">Line Wise Production</div>
                    <div class="lp-fs-clock" id="lpClock"></div>
                </div>
                <button type="button" class="lp-fs-exit" id="lpFsClose" title="Exit full screen (Esc)"><i class="fa-solid fa-compress"></i> Exit full screen</button>
                <div class="lp-fit-box"><div id="lpFit">
                    <div class="lp-title">Line Wise Production</div>
                    <form method="POST" action="{{ route('msfl.production.line-production.save') }}" id="lpForm">
                        @csrf
                        @foreach($q as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                        <div id="lpSheet">
                            @include('merchandising-sfl::admin.production.line-production.partials.table')
                            @unless($oneDay)
                                @include('merchandising-sfl::admin.production.line-production.partials.days')
                            @endunless
                        </div>
                        @if($canEdit && $oneDay && count($rows))
                            <div class="text-right mt-2 lp-save-bar">
                                <span id="lpDirty" class="text-warning small mr-2" style="display:none"><i class="fa-solid fa-pen"></i> Unsaved remarks</span>
                                <button type="submit" class="btn btn-sm btn-success"><i class="fa-solid fa-floppy-disk"></i> Save Remarks</button>
                            </div>
                        @endif
                    </form>
                </div></div>
            </div>

            <p class="small text-muted mb-0 mt-2">
                Line Chief / Supervisor (name + photo) come from <a href="{{ route('msfl.lines.index') }}">Line Setup</a>, picked from HR employees.
                Target and Achievement are the <a href="{{ route('msfl.production.hourly-board.index') }}">Hourly Sewing Dashboard</a>'s hourly Target and Good output added up for the hours chosen
                (a line running several POs counts its target once); a date range adds the days up, and the Day-wise table below shows each day. Achv % = Achievement ÷ Target × 100.
                Remarks are typed for one day (same From and To date).
                Performance / Zone: {{ $settings['ok'] }}% or more = OK / Green · {{ $settings['not_ok'] }}–{{ max($settings['not_ok'], $settings['ok'] - 1) }}% = Not OK / Yellow · below {{ $settings['not_ok'] }}% = Not Acceptable / Red.
                @if($oneDay && $toDate->isToday()) The figures refresh themselves every 5 minutes (full screen stays on). @endif
            </p>
        </div>
    </div>
</div>

@if($canSettings)
    <div class="modal fade" id="lpSettings" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <form method="POST" action="{{ route('msfl.production.line-production.settings') }}">
                    @csrf
                    @foreach($q as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                    <div class="modal-header">
                        <h5 class="modal-title">Performance / Zone</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">OK · <span class="badge" style="background:#22a34a;color:#fff">Green</span> from (Achv %)</label>
                            <input type="number" name="ok" min="1" max="500" class="form-control form-control-sm" value="{{ old('ok', $settings['ok']) }}" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Not OK · <span class="badge" style="background:#facc15">Yellow</span> from (Achv %)</label>
                            <input type="number" name="not_ok" min="0" max="500" class="form-control form-control-sm" value="{{ old('not_ok', $settings['not_ok']) }}" required>
                        </div>
                        <small class="text-muted">Below Yellow = Not Acceptable · <span class="badge" style="background:#f26464;color:#fff">Red</span></small>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm ui-act ui-act-cancel" data-dismiss="modal"><i class="fa-solid fa-ban"></i> Cancel</button>
                        <button type="submit" class="btn btn-sm ui-act ui-act-save"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif

@include('merchandising-sfl::admin.partials.select2-init')
<script>
    (function () {
        var form = document.getElementById('lpForm');
        var dirty = false;
        form.addEventListener('input', function () { dirty = true; var d = document.getElementById('lpDirty'); if (d) d.style.display = ''; });
        form.addEventListener('submit', function () { dirty = false; });
        window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

        // Full screen: the table alone, scaled to fit the monitor (no scrolling).
        var full = document.getElementById('lpFull'), fitBox = full.querySelector('.lp-fit-box'), fit = document.getElementById('lpFit');
        var KEY = 'msflLinePerfFs';
        function fitSheet() {
            fit.style.transform = ''; fit.style.width = '';
            if (!full.classList.contains('lp-fs-on')) return;
            var cs = getComputedStyle(fitBox);
            var boxW = fitBox.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
            var boxH = fitBox.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom);
            if (!boxW || !boxH) return;
            fit.style.width = boxW + 'px';
            var scale = Math.min(1, boxH / fit.scrollHeight);
            fit.style.width = (boxW / scale) + 'px';
            fit.style.transform = 'scale(' + scale + ')';
        }
        window.addEventListener('resize', fitSheet);
        if (window.ResizeObserver) new ResizeObserver(fitSheet).observe(fitBox);
        function setFs(on) {
            full.classList.toggle('lp-fs-on', on);
            document.body.classList.toggle('lp-fs-body', on);
            fitSheet(); setTimeout(fitSheet, 300);
            try { on ? sessionStorage.setItem(KEY, '1') : sessionStorage.removeItem(KEY); } catch (e) {}
        }
        function openFs() { setFs(true); if (full.requestFullscreen && !document.fullscreenElement) full.requestFullscreen().catch(function () {}); }
        function closeFs() { setFs(false); if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(function () {}); }
        document.getElementById('lpFsOpen').addEventListener('click', openFs);
        document.getElementById('lpFsClose').addEventListener('click', closeFs);
        var idle;
        function wake() {
            if (!full.classList.contains('lp-fs-on')) return;
            full.classList.add('lp-fs-awake'); clearTimeout(idle);
            idle = setTimeout(function () { full.classList.remove('lp-fs-awake'); }, 4000);
        }
        ['mousemove', 'mousedown', 'touchstart'].forEach(function (ev) { document.addEventListener(ev, wake, { passive: true }); });
        document.addEventListener('fullscreenchange', function () { if (!document.fullscreenElement && full.classList.contains('lp-fs-on')) setFs(false); else setTimeout(fitSheet, 100); });
        document.addEventListener('keydown', function (e) {
            var typing = /^(INPUT|TEXTAREA|SELECT)$/.test((e.target || {}).tagName || '');
            if (e.key === 'Escape' && full.classList.contains('lp-fs-on')) closeFs();
            else if (!typing && (e.key === 'f' || e.key === 'F') && !e.ctrlKey && !e.metaKey) full.classList.contains('lp-fs-on') ? closeFs() : openFs();
        });
        try { if (sessionStorage.getItem(KEY) || new URLSearchParams(location.search).get('tv') === '1') setFs(true); } catch (e) {}
        document.addEventListener('click', function (e) {
            if (e.target.closest && e.target.closest('#lpFsClose')) return;
            if (full.classList.contains('lp-fs-on') && !document.fullscreenElement && full.requestFullscreen) full.requestFullscreen().catch(function () {});
        });
        function tick() { document.getElementById('lpClock').textContent = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }); }
        tick(); setInterval(tick, 1000);
        window.addEventListener('load', fitSheet);

        @if($oneDay && $toDate->isToday())
            // Every 5 minutes the table is fetched again and swapped in (not while remarks are being typed).
            setInterval(function () {
                if (dirty || (document.activeElement && document.activeElement.classList.contains('lp-input'))) return;
                fetch(location.href, { credentials: 'same-origin', cache: 'no-store' })
                    .then(function (r) { return r.ok && !r.redirected ? r.text() : Promise.reject(r.status); })
                    .then(function (html) {
                        var fresh = new DOMParser().parseFromString(html, 'text/html').getElementById('lpSheet');
                        if (fresh && !dirty) { document.getElementById('lpSheet').innerHTML = fresh.innerHTML; fitSheet(); }
                    })
                    .catch(function () {});
            }, 300000);
        @endif
    })();
</script>
@endsection
