@extends(adminTheme() . 'layouts.app')

@section('title')
    <title>{{ websiteTitle('Hourly Sewing Production Dashboard') }}</title>
@endsection

@section('contents')
<div class="flex-grow-1 msfl-module">
    @include('merchandising-sfl::admin.partials.alerts')
    @include('merchandising-sfl::admin.partials.ui-kit')
    @include('merchandising-sfl::admin.production.sewing.partials.hourly-dashboard-style')

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
            <h4 class="mb-0">Hourly Sewing Production Dashboard <small class="text-muted">Sewing Floor · {{ $date->format('d M Y') }}</small></h4>
            <div>
                <a href="{{ route('msfl.production.hourly-report.index', request()->only('date', 'line_id')) }}" class="btn btn-sm ui-act ui-act-nav" title="Hourly Production Report"><i class="fa-solid fa-chart-line"></i> Hourly Report</a>
                <a href="{{ route('msfl.production.sewing.index', request()->only('date', 'line_id')) }}" class="btn btn-sm ui-act ui-act-nav" title="Sewing Board"><i class="fa-solid fa-shirt"></i> Sewing Board</a>
                <a href="{{ route('msfl.production.hourly-board.print', request()->only('date', 'line_id')) }}" target="_blank" class="btn btn-sm ui-act ui-act-print" title="Print"><i class="fa-solid fa-print"></i> Print</a>
                <button type="button" class="btn btn-sm btn-dark" id="hbFsOpen" title="Full screen (F)"><i class="fa-solid fa-expand"></i> Full Screen</button>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" class="row mb-3 align-items-end">
                <div class="col-md-3 mb-2"><input type="date" name="date" class="form-control form-control-sm" value="{{ $date->toDateString() }}" max="{{ now()->toDateString() }}"></div>
                <div class="col-md-3 mb-2">
                    <select name="line_id" class="form-control form-control-sm msfl-select2">
                        <option value="">All lines</option>
                        @foreach($lines as $line)<option value="{{ $line->id }}" @selected(request('line_id') == $line->id)>{{ $line->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-3 mb-2 d-flex align-items-end flex-wrap gap-1">
                    <button type="submit" class="btn btn-sm ui-act ui-act-filter" title="Filter"><i class="fa-solid fa-filter"></i> Filter</button>
                    <a href="{{ route('msfl.production.hourly-board.index') }}" class="btn btn-sm ui-act ui-act-reset" title="Reset"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                </div>
            </form>

            <div id="hbFull">
            <div class="hb-fs-bar">
                <div class="hb-fs-brand">
                    @if(report_logo_url())<span class="hb-fs-logo"><img src="{{ report_logo_url() }}" alt="{{ general()->title ?? '' }}"></span>@endif
                    <div>
                        <div class="hb-fs-company">{{ general()->title ?? '' }}</div>
                        @if(general()?->address_one)<div class="hb-fs-address">{{ general()->address_one }}</div>@endif
                    </div>
                </div>
                <div class="hb-fs-title">Hourly Sewing Production Performance</div>
                <div class="hb-fs-right">
                    <div class="hb-fs-when">
                        <span class="hb-fs-clock" id="hbClock"></span>
                        <span class="hb-fs-date">{{ $date->format('D, d M Y') }}</span>
                    </div>
                </div>
            </div>
            {{-- Exit floats in the bottom-right corner, shown only while the mouse moves (the TV stays clean). --}}
            <button type="button" class="hb-fs-exit" id="hbFsClose" title="Exit full screen (Esc)"><i class="fa-solid fa-compress"></i> Exit full screen</button>
            <div class="hb-fit-box"><div id="hbFit">
            <div class="hb-sheet-title">Hourly Sewing Production Performance</div>

            <form method="POST" action="{{ route('msfl.production.hourly-board.save') }}" id="hbForm">
                @csrf
                <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                <input type="hidden" name="line_id" value="{{ request('line_id') }}">

                @if($canEdit && count($blocks))
                    <div class="text-right mb-2 hb-save-bar">
                        <span id="hbDirty" class="text-warning small mr-2" style="display:none"><i class="fa-solid fa-pen"></i> Unsaved changes</span>
                        <button type="submit" class="btn btn-sm btn-success"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                    </div>
                @endif

                <div class="table-responsive">
                    @forelse($blocks as $b)
                        @include('merchandising-sfl::admin.production.sewing.partials.hourly-dashboard-block', ['b' => $b])
                    @empty
                        <p class="text-muted">No active sewing line.</p>
                    @endforelse
                </div>

                @if($canEdit && count($blocks))
                    <div class="text-right hb-save-bar"><button type="submit" class="btn btn-sm btn-success"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>
                @endif
            </form>
            @include('merchandising-sfl::admin.production.sewing.partials.hourly-dashboard-tv')
            </div></div>{{-- #hbFit --}}
            </div>{{-- #hbFull --}}

            <p class="small text-muted mb-0 mt-2">
                Line, Buyer, Style, Color, Order QTY (style · color), Products, PO, Operators, Input date, Target and Good output come from the
                <a href="{{ route('msfl.production.sewing.index') }}">Sewing board</a> (Hourly Output) — Target (pcs) = the day's plan target ÷ working hours, shown on the 8 regular hours and on an OT hour once it has output.
                Line Chief, Supervisor, Lost time, Efficiency %, Recovery action and Owner / due are typed here.
                Hour gap = output − target · Cum. gap = cum. output − cum. target (as in the Excel sheet) · Target achievement = total output ÷ target × 100.
                @if($date->isToday()) The figures refresh themselves every 5 minutes without reloading the page (full screen stays on; boxes being typed in are left alone). @endif
            </p>
        </div>
    </div>
</div>
@include('merchandising-sfl::admin.partials.select2-init')
<script>
    (function () {
        var form = document.getElementById('hbForm');
        var dirty = false;
        if (form) {
            form.addEventListener('input', function () { dirty = true; var d = document.getElementById('hbDirty'); if (d) d.style.display = ''; });
            form.addEventListener('submit', function () { dirty = false; });
            // One line on several POs: keep its Line Chief / Supervisor boxes in step.
            form.addEventListener('input', function (e) {
                if (!e.target.name || !/^lines\[/.test(e.target.name)) return;
                form.querySelectorAll('input[name="' + e.target.name + '"]').forEach(function (i) { if (i !== e.target) i.value = e.target.value; });
            });
        }
        window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
        // Full screen: the sheet alone on the whole screen (Fullscreen API; a fixed overlay where it is not allowed).
        var full = document.getElementById('hbFull');
        var KEY = 'msflHourlyBoardFs';
        var fitBox = full.querySelector('.hb-fit-box');
        var fit = document.getElementById('hbFit');
        // Full screen never scrolls: the sheet is scaled down to fit the screen (width used in full).
        function fitSheet() {
            fit.style.transform = ''; fit.style.width = '';
            if (!full.classList.contains('hb-fs-on')) return;
            var cs = getComputedStyle(fitBox);
            var boxW = fitBox.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
            var boxH = fitBox.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom);
            if (!boxW || !boxH) return;
            fit.style.width = boxW + 'px';
            var scale = Math.min(1, boxH / fit.scrollHeight);
            for (var i = 0; i < 3 && scale < 1; i++) {   // wider at a smaller scale → rows wrap less → re-measure
                fit.style.width = (boxW / scale) + 'px';
                scale = Math.min(1, boxH / fit.scrollHeight, boxW / (boxW / scale));
            }
            fit.style.width = (boxW / scale) + 'px';
            fit.style.transform = 'scale(' + scale + ')';
        }
        window.addEventListener('resize', fitSheet);
        window.addEventListener('load', function () { fitSheet(); setTimeout(fitSheet, 500); });
        if (window.ResizeObserver) new ResizeObserver(function () { fitSheet(); }).observe(fitBox);
        function setFs(on) {
            full.classList.toggle('hb-fs-on', on);
            document.body.classList.toggle('hb-fs-body', on);
            fitSheet(); setTimeout(fitSheet, 300);
            if (on && typeof wake === 'function') setTimeout(wake, 50);
            try { on ? sessionStorage.setItem(KEY, '1') : sessionStorage.removeItem(KEY); } catch (e) {}
        }
        function openFs() {
            setFs(true);
            if (full.requestFullscreen && !document.fullscreenElement) full.requestFullscreen().catch(function () {});
        }
        function closeFs() {
            setFs(false);
            if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(function () {});
        }
        document.getElementById('hbFsOpen').addEventListener('click', openFs);
        document.getElementById('hbFsClose').addEventListener('click', closeFs);
        // Exit button + mouse pointer: shown as soon as the mouse moves anywhere on the full screen,
        // kept while the pointer is on the button, hidden again after 4 s without movement.
        var idleTimer, onExit = false;
        var exitBtn = document.getElementById('hbFsClose');
        function wake() {
            if (!full.classList.contains('hb-fs-on')) return;
            full.classList.add('hb-fs-awake');
            clearTimeout(idleTimer);
            idleTimer = setTimeout(function () { if (!onExit) full.classList.remove('hb-fs-awake'); }, 4000);
        }
        ['mousemove', 'pointermove', 'mousedown', 'wheel'].forEach(function (ev) { document.addEventListener(ev, wake, { passive: true }); });
        document.addEventListener('touchstart', wake, { passive: true });
        exitBtn.addEventListener('mouseenter', function () { onExit = true; wake(); });
        exitBtn.addEventListener('mouseleave', function () { onExit = false; wake(); });
        document.addEventListener('fullscreenchange', function () { if (!document.fullscreenElement && full.classList.contains('hb-fs-on')) setFs(false); else setTimeout(fitSheet, 100); });
        document.addEventListener('keydown', function (e) {
            var typing = /^(INPUT|TEXTAREA|SELECT)$/.test((e.target || {}).tagName || '');
            if (e.key === 'Escape' && full.classList.contains('hb-fs-on')) closeFs();
            else if (!typing && (e.key === 'f' || e.key === 'F') && !e.ctrlKey && !e.metaKey) full.classList.contains('hb-fs-on') ? closeFs() : openFs();
        });
        // After a manual reload (F5) the full-screen layout comes back; the browser allows real full screen
        // again only after a click / key press, so the first one re-enters it.
        try { if (sessionStorage.getItem(KEY) || new URLSearchParams(location.search).get('tv') === '1') setFs(true); } catch (e) {}
        function reEnter(e) {
            if (e.target && e.target.closest && e.target.closest('#hbFsClose')) return;
            if (full.classList.contains('hb-fs-on') && !document.fullscreenElement && full.requestFullscreen) full.requestFullscreen().catch(function () {});
        }
        document.addEventListener('click', reEnter);
        document.addEventListener('keydown', function (e) { if (e.key !== 'Escape' && e.key !== 'f' && e.key !== 'F') reEnter(e); });
        function tick() { document.getElementById('hbClock').textContent = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }); }
        tick(); setInterval(tick, 1000);

        @if($date->isToday())
            // Every 5 minutes the figures are fetched in the background and swapped in — no page reload,
            // so full screen never drops. The sheet's input boxes are left alone while someone is typing.
            function refreshData() {
                var typing = dirty || (document.activeElement && document.activeElement.classList.contains('hb-input'));
                fetch(location.href, { credentials: 'same-origin', cache: 'no-store' })
                    .then(function (r) { return r.ok && !r.redirected ? r.text() : Promise.reject(r.status); })
                    .then(function (html) {
                        var doc = new DOMParser().parseFromString(html, 'text/html');
                        var newTv = doc.querySelector('#hbFull .hb-tv'), tv = full.querySelector('.hb-tv');
                        if (!newTv || !tv) return;
                        tv.innerHTML = newTv.innerHTML;
                        tv.setAttribute('style', newTv.getAttribute('style') || '');
                        var newDate = doc.querySelector('.hb-fs-date'), date = full.querySelector('.hb-fs-date');
                        if (newDate && date) date.textContent = newDate.textContent;
                        var newSheet = doc.querySelector('#hbForm .table-responsive'), sheet = document.querySelector('#hbForm .table-responsive');
                        if (!typing && !dirty && newSheet && sheet) sheet.innerHTML = newSheet.innerHTML;
                        fitSheet();
                    })
                    .catch(function () { /* offline / logged out: keep showing the last figures */ });
            }
            setInterval(refreshData, 300000);
        @endif
    })();
</script>
@endsection
