@extends(adminTheme() . 'layouts.app')

@section('title')
    <title>{{ websiteTitle('Operator Production') }}</title>
@endsection

@php
    $oneDay = $from->equalTo($to);
    $period = $oneDay ? $from->format('d-m-Y') : $from->format('d-m-Y') . ' to ' . $to->format('d-m-Y');
    $zoneCount = $rows->countBy('zone');
    $pctTxt = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.') . '%';
    $cardRows = $rows->map(fn ($r) => \Illuminate\Support\Arr::only($r, ['code', 'name', 'photo', 'position', 'line', 'days', 'target', 'output', 'pct', 'zone']))->values();
    $slideRows = $slides->map(fn ($r) => \Illuminate\Support\Arr::only($r, ['code', 'name', 'photo', 'position', 'line', 'days', 'target', 'output', 'pct', 'zone']))->values();
@endphp

@section('contents')
<div class="flex-grow-1 msfl-module">
    @include('merchandising-sfl::admin.partials.alerts')
    @include('merchandising-sfl::admin.partials.ui-kit')
    @include('merchandising-sfl::admin.production.operator.partials.style')

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
            <h4 class="mb-0">Operator Production <small class="text-muted">{{ $period }}</small></h4>
            <div>
                @if($canAdd)
                    <a href="{{ route('msfl.production.operator-production.entry', ['date' => $to->toDateString(), 'line_id' => request('line_id')]) }}" class="btn btn-sm ui-act ui-act-create" title="Entry"><i class="fa-solid fa-pen-to-square"></i> Entry</a>
                @endif
                <a href="{{ route('msfl.production.operator-production.print', request()->only('from', 'to', 'line_id', 'zone')) }}" target="_blank" class="btn btn-sm ui-act ui-act-print" title="Print"><i class="fa-solid fa-print"></i> Print</a>
                @if($canSettings)
                    <button type="button" class="btn btn-sm ui-act ui-act-nav" data-toggle="modal" data-target="#opSettings" title="Settings"><i class="fa-solid fa-gear"></i> Settings</button>
                    <button type="button" class="btn btn-sm ui-act ui-act-nav" data-toggle="modal" data-target="#opProcModal" title="Process List"><i class="fa-solid fa-list-check"></i> Process List</button>
                @endif
                @if($canFull)
                    <button type="button" class="btn btn-sm btn-dark" id="opFsOpen" title="Full screen (F)"><i class="fa-solid fa-expand"></i> Full Screen</button>
                @endif
            </div>
        </div>
        <div class="card-body">
            <form method="GET" class="row mb-3 align-items-end">
                <div class="col-md-2 mb-2"><label class="small mb-1">From</label><input type="date" name="from" class="form-control form-control-sm" value="{{ $from->toDateString() }}" max="{{ now()->toDateString() }}"></div>
                <div class="col-md-2 mb-2"><label class="small mb-1">To</label><input type="date" name="to" class="form-control form-control-sm" value="{{ $to->toDateString() }}" max="{{ now()->toDateString() }}"></div>
                <div class="col-md-2 mb-2">
                    <label class="small mb-1">Line</label>
                    <select name="line_id" class="form-control form-control-sm msfl-select2">
                        <option value="">All lines</option>
                        @foreach($lines as $line)<option value="{{ $line->id }}" @selected(request('line_id') == $line->id)>{{ $line->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small mb-1">Zone</label>
                    <select name="zone" class="form-control form-control-sm">
                        <option value="">All zones</option>
                        @foreach(\ME\MerchandisingSfl\Services\OperatorProduction::ZONES as $k => $label)<option value="{{ $k }}" @selected(request('zone') === $k)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-3 mb-2 d-flex align-items-end flex-wrap gap-1">
                    <button type="submit" class="btn btn-sm ui-act ui-act-filter" title="Filter"><i class="fa-solid fa-filter"></i> Filter</button>
                    <a href="{{ route('msfl.production.operator-production.index') }}" class="btn btn-sm ui-act ui-act-reset" title="Reset"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                </div>
            </form>

            <div class="op-chips mb-2">
                <span class="op-chip">Operators: <strong>{{ $rows->count() }}</strong></span>
                <span class="op-chip op-chip-green">Green: <strong>{{ $zoneCount['green'] ?? 0 }}</strong></span>
                <span class="op-chip op-chip-yellow">Yellow: <strong>{{ $zoneCount['yellow'] ?? 0 }}</strong></span>
                <span class="op-chip op-chip-red">Red: <strong>{{ $zoneCount['red'] ?? 0 }}</strong></span>
                <span class="small text-muted ml-2">Green ≥ {{ $settings['green'] }}% · Yellow ≥ {{ $settings['yellow'] }}% · Red below</span>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle op-table">
                    <thead>
                        <tr>
                            <th style="width:40px">#</th><th>Line</th><th>OP Name</th><th>ID</th><th>Process Name</th>
                            @unless($oneDay)<th class="text-right">Days</th>@endunless
                            <th>Status</th><th class="text-right">{{ $oneDay ? 'Day Total' : 'Total' }}</th><th class="text-right">Achv. %</th><th>Zone</th>
                        </tr>
                    </thead>
                    {{-- One block per operator: Target / Production / Alter one under the other, the rest merged. --}}
                    @forelse($rows as $i => $r)
                        <tbody class="op-row op-grp" data-card="{{ $i }}" title="Click: operator card">
                            <tr>
                                <td rowspan="3">{{ $i + 1 }}</td>
                                <td rowspan="3">{{ $r['line'] ?? '—' }}</td>
                                <td rowspan="3">{{ $r['name'] }}
                                    <a href="{{ route('msfl.production.operator-production.operator', ['key' => $r['id'], 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" target="_blank" class="op-hist ml-1" title="Day-wise production of this operator (opens in a new tab)"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                                </td>
                                <td rowspan="3"><strong>{{ $r['code'] }}</strong></td>
                                <td rowspan="3">{{ $r['position'] ?? '—' }}</td>
                                @unless($oneDay)<td rowspan="3" class="text-right">{{ $r['days'] }}</td>@endunless
                                <td class="op-st">Target</td>
                                <td class="text-right">{{ $r['target'] !== null ? number_format($r['target']) : '—' }}</td>
                                <td rowspan="3" class="text-right"><strong class="op-z-{{ $r['zone'] }}">{{ $pctTxt($r['pct']) }}</strong></td>
                                <td rowspan="3">@if($r['zone'])<span class="op-zone op-zone-{{ $r['zone'] }}">{{ \ME\MerchandisingSfl\Services\OperatorProduction::ZONES[$r['zone']] }}</span>@else<span class="text-muted">no target</span>@endif</td>
                            </tr>
                            <tr><td class="op-st">Production</td><td class="text-right"><strong>{{ number_format($r['output']) }}</strong></td></tr>
                            <tr><td class="op-st">Alter</td><td class="text-right">{{ number_format($r['alter']) }}</td></tr>
                        </tbody>
                    @empty
                        <tbody><tr><td colspan="{{ $oneDay ? 9 : 10 }}" class="text-center text-muted">No operator production in this period.@if($canAdd) <a href="{{ route('msfl.production.operator-production.entry', ['date' => $to->toDateString()]) }}">Make an entry</a>.@endif</td></tr></tbody>
                    @endforelse
                    @if($rows->isNotEmpty())
                        @php $tTarget = $rows->sum('target'); $tOut = $rows->sum('good'); @endphp
                        <tfoot>
                            <tr class="op-total">
                                <th rowspan="3" colspan="{{ $oneDay ? 5 : 6 }}" class="text-right">Total</th>
                                <th>Target</th><th class="text-right">{{ number_format($tTarget) }}</th>
                                <th rowspan="3" class="text-right">{{ $pctTxt($tTarget ? round($tOut / $tTarget * 100, 1) : null) }}</th>
                                <th rowspan="3"></th>
                            </tr>
                            <tr class="op-total"><th>Production</th><th class="text-right">{{ number_format($rows->sum('output')) }}</th></tr>
                            <tr class="op-total"><th>Alter</th><th class="text-right">{{ number_format($rows->sum('alter')) }}</th></tr>
                        </tfoot>
                    @endif
                </table>
            </div>
            <p class="small text-muted mb-0">
                Target is typed by IE on the Entry page and carried to the next days until changed. Production = the pieces of the day (or the hours added up); Alter = the day's altered pieces.
                Achv. % = (production − alter) ÷ target × 100 @unless($oneDay)(days with a target, added up)@endunless. Click a row to see the operator's card; <i class="fa-solid fa-arrow-up-right-from-square"></i> next to the name opens the operator's day-wise production.
            </p>
        </div>
    </div>

    {{-- One operator's card (row click). --}}
    <div class="modal fade" id="opCardModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered" style="max-width:560px">
            <div class="modal-content" style="border:0;background:transparent">
                <div id="opCardBox"></div>
                <div class="text-center mt-2"><button type="button" class="btn btn-light btn-sm" data-dismiss="modal">Close</button></div>
            </div>
        </div>
    </div>

    @if($canSettings)
        <div class="modal fade" id="opSettings" tabindex="-1">
            <div class="modal-dialog">
                <form method="POST" action="{{ route('msfl.production.operator-production.settings') }}" class="modal-content">
                    @csrf
                    <div class="modal-header"><h5 class="modal-title"><i class="fa-solid fa-gear"></i> Operator Production — Settings</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
                    <div class="modal-body">
                        <h6 class="text-primary">Full screen slideshow</h6>
                        <div class="form-row">
                            <div class="col-4 mb-2"><label class="small mb-1">How many operators</label><input type="number" name="top_n" min="1" max="200" class="form-control form-control-sm" value="{{ $settings['top_n'] }}" required></div>
                            <div class="col-4 mb-2">
                                <label class="small mb-1">Operators per slide</label>
                                <select name="per_slide" class="form-control form-control-sm">
                                    @foreach([1, 2, 3, 4] as $n)<option value="{{ $n }}" @selected($settings['per_slide'] === $n)>{{ $n }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-4 mb-2"><label class="small mb-1">Seconds per slide</label><input type="number" name="seconds" min="3" max="120" class="form-control form-control-sm" value="{{ $settings['seconds'] }}" required></div>
                        </div>
                        <p class="small text-muted mb-2">Best first (highest %), yesterday's figures (the last day entered), all lines.</p>
                        <h6 class="text-primary mt-2">Zones (Achievement %)</h6>
                        <div class="form-row">
                            <div class="col-6 mb-2"><label class="small mb-1">Green from (%)</label><input type="number" name="green" min="1" max="500" class="form-control form-control-sm" value="{{ $settings['green'] }}" required></div>
                            <div class="col-6 mb-2"><label class="small mb-1">Yellow from (%) — below = Red</label><input type="number" name="yellow" min="0" max="500" class="form-control form-control-sm" value="{{ $settings['yellow'] }}" required></div>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-light btn-sm" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success btn-sm"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>
                </form>
            </div>
        </div>

        {{-- Process List: the Process Names picked on the Entry page — add / rename / delete here (AJAX). --}}
        <div class="modal fade" id="opProcModal" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header"><h5 class="modal-title"><i class="fa-solid fa-list-check"></i> Process List</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
                    <div class="modal-body">
                        <form id="opProcAdd" class="d-flex mb-2" style="gap:6px">
                            <input type="text" id="opProcNew" class="form-control form-control-sm" maxlength="150" placeholder="New process name" required>
                            <button type="submit" class="btn btn-sm ui-act ui-act-create text-nowrap"><i class="fa-solid fa-plus"></i> Add</button>
                        </form>
                        <div class="d-flex justify-content-between align-items-center mb-2" style="gap:6px">
                            <input type="search" id="opProcFind" class="form-control form-control-sm" style="max-width:260px" placeholder="Search">
                            <span class="small text-muted" id="opProcCount"></span>
                        </div>
                        <div id="opProcMsg" class="small mb-2"></div>
                        <div style="max-height:55vh;overflow:auto">
                            <table class="table table-sm table-bordered mb-0">
                                <thead><tr><th style="width:50px">#</th><th>Process Name</th><th style="width:110px"></th></tr></thead>
                                <tbody id="opProcBody"><tr><td colspan="3" class="text-muted text-center">Loading…</td></tr></tbody>
                            </table>
                        </div>
                        <p class="small text-muted mt-2 mb-0">A renamed process is renamed on the saved entries too. A deleted one goes off this list only — the days already saved keep it.</p>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if($canFull)
        {{-- Full screen (TV): one operator card at a time, sliding right to left. --}}
        <div id="opFull">
            <div class="op-fs-bar">
                <div class="op-fs-brand">
                    @if(report_logo_url())<span class="op-fs-logo"><img src="{{ report_logo_url() }}" alt=""></span>@endif
                    <div>
                        <div class="op-fs-company">{{ general()->title ?? '' }}</div>
                        @if(general()?->address_one)<div class="op-fs-address">{{ general()->address_one }}</div>@endif
                    </div>
                </div>
                <div class="op-fs-title">Performance of Operator <span id="opFsDay">{{ $slideDay ? '(' . $slideDay->format('d-m-Y') . ')' : '' }}</span></div>
                <div class="op-fs-when"><span class="op-fs-clock" id="opClock"></span><span class="op-fs-count" id="opCount"></span></div>
            </div>
            <button type="button" class="op-fs-exit" id="opFsClose" title="Exit full screen (Esc)"><i class="fa-solid fa-compress"></i> Exit full screen</button>
            <div class="op-stage" id="opStage"></div>
            <div class="op-progress"><div id="opProgress"></div></div>
        </div>
    @endif
</div>
@include('merchandising-sfl::admin.partials.select2-init')
@include('merchandising-sfl::admin.production.operator.partials.card-js')
<script>
    (function () {
        var rows = @json($cardRows);
        var period = @json($oneDay ? 'Target' : 'Target (' . $period . ')');
        document.querySelectorAll('.op-row').forEach(function (tr) {
            tr.addEventListener('click', function (e) {
                if (e.target.closest('.op-hist')) return; // the link opens the operator's day-wise page
                document.getElementById('opCardBox').innerHTML = opCard(rows[+tr.dataset.card], { title: @json('Performance of Operator (' . $period . ')'), targetLabel: period });
                $('#opCardModal').modal('show');
            });
        });

        @if($canFull)
            var full = document.getElementById('opFull'), stage = document.getElementById('opStage');
            var slides = @json($slideRows), seconds = {{ (int) $settings['seconds'] }}, per = {{ (int) $settings['per_slide'] }}, dayTxt = @json($slideDay?->format('d-m-Y'));
            var targetLabel = @json($slideDay?->isToday() ? "Today's Target" : "Yesterday's Target");
            var idx = 0, timer = null, KEY = 'msflOperatorFs';

            function show(i, animate) {
                var count = document.getElementById('opCount');
                if (!slides.length) {
                    stage.innerHTML = '<div class="op-empty">No operator with a target ' + (dayTxt ? 'on ' + dayTxt : 'yet') + '.</div>';
                    count.textContent = '';
                    return;
                }
                var pages = Math.ceil(slides.length / per);
                idx = (i + pages) % pages;
                var el = document.createElement('div');
                el.className = 'op-slide op-per-' + per + (animate ? ' op-in' : '');
                var html = '';
                for (var k = idx * per; k < Math.min(slides.length, idx * per + per); k++) {
                    html += opCard(slides[k], { big: true, targetLabel: targetLabel });
                }
                el.innerHTML = html;
                var old = stage.querySelector('.op-slide:not(.op-out)');
                if (old && animate) { old.classList.add('op-out'); setTimeout(function () { old.remove(); }, 900); } else { stage.innerHTML = ''; }
                stage.appendChild(el);
                if (animate) requestAnimationFrame(function () { requestAnimationFrame(function () { el.classList.remove('op-in'); }); });
                count.textContent = pages > 1 ? (idx + 1) + ' / ' + pages : '';
                var bar = document.getElementById('opProgress');
                bar.style.transition = 'none'; bar.style.width = '0';
                requestAnimationFrame(function () { requestAnimationFrame(function () { bar.style.transition = 'width ' + seconds + 's linear'; bar.style.width = '100%'; }); });
            }
            function play() { clearInterval(timer); if (slides.length > per) timer = setInterval(function () { show(idx + 1, true); }, seconds * 1000); }
            function setFs(on) {
                full.classList.toggle('op-fs-on', on);
                document.body.classList.toggle('op-fs-body', on);
                if (on) { show(0, false); play(); } else { clearInterval(timer); }
                try { on ? sessionStorage.setItem(KEY, '1') : sessionStorage.removeItem(KEY); } catch (e) {}
            }
            function openFs() { setFs(true); if (full.requestFullscreen && !document.fullscreenElement) full.requestFullscreen().catch(function () {}); }
            function closeFs() { setFs(false); if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(function () {}); }
            document.getElementById('opFsOpen').addEventListener('click', openFs);
            document.getElementById('opFsClose').addEventListener('click', closeFs);
            document.addEventListener('fullscreenchange', function () { if (!document.fullscreenElement && full.classList.contains('op-fs-on')) setFs(false); });
            document.addEventListener('keydown', function (e) {
                var typing = /^(INPUT|TEXTAREA|SELECT)$/.test((e.target || {}).tagName || '') || document.querySelector('.modal.show');
                if (e.key === 'Escape' && full.classList.contains('op-fs-on')) closeFs();
                else if (!typing && (e.key === 'f' || e.key === 'F') && !e.ctrlKey && !e.metaKey) full.classList.contains('op-fs-on') ? closeFs() : openFs();
                else if (full.classList.contains('op-fs-on') && e.key === 'ArrowRight') { show(idx + 1, true); play(); }
                else if (full.classList.contains('op-fs-on') && e.key === 'ArrowLeft') { show(idx - 1, false); play(); }
            });
            // Exit button + pointer show only while the mouse moves.
            var idle;
            function wake() {
                if (!full.classList.contains('op-fs-on')) return;
                full.classList.add('op-fs-awake'); clearTimeout(idle);
                idle = setTimeout(function () { full.classList.remove('op-fs-awake'); }, 4000);
            }
            ['mousemove', 'mousedown', 'touchstart'].forEach(function (ev) { document.addEventListener(ev, wake, { passive: true }); });
            // F5 keeps the slideshow; real full screen comes back on the first click / key.
            try { if (sessionStorage.getItem(KEY) || new URLSearchParams(location.search).get('tv') === '1') setFs(true); } catch (e) {}
            document.addEventListener('click', function (e) {
                if (e.target.closest && e.target.closest('#opFsClose')) return;
                if (full.classList.contains('op-fs-on') && !document.fullscreenElement && full.requestFullscreen) full.requestFullscreen().catch(function () {});
            });
            function tick() { document.getElementById('opClock').textContent = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }); }
            tick(); setInterval(tick, 1000);
            // Every 5 minutes: fresh cards (new entries / settings) without reloading the page.
            setInterval(function () {
                fetch(location.href, { credentials: 'same-origin', cache: 'no-store' })
                    .then(function (r) { return r.ok && !r.redirected ? r.text() : Promise.reject(r.status); })
                    .then(function (html) {
                        var m = html.match(/<script type="application\/json" id="opSlidesData">([\s\S]*?)<\/script>/);
                        if (!m) return;
                        var d = JSON.parse(m[1]);
                        slides = d.slides; seconds = d.seconds; per = d.per; dayTxt = d.day; targetLabel = d.targetLabel;
                        document.getElementById('opFsDay').textContent = dayTxt ? '(' + dayTxt + ')' : '';
                        if (full.classList.contains('op-fs-on')) { if (idx * per >= slides.length) idx = 0; play(); }
                    }).catch(function () {});
            }, 300000);
        @endif
    })();
</script>
@if($canSettings)
<script>
    (function () {
        var base = @json(route('msfl.production.operator-production.processes')), token = @json(csrf_token());
        var body = document.getElementById('opProcBody'), msg = document.getElementById('opProcMsg'), find = document.getElementById('opProcFind');
        var list = [], loaded = false;
        var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
        function say(text, ok) { msg.className = 'small mb-2 ' + (ok ? 'text-success' : 'text-danger'); msg.textContent = text || ''; }
        function call(method, url, data) {
            return fetch(url, { method: method, headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: data ? JSON.stringify(data) : undefined })
                .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error((j.errors && j.errors.name && j.errors.name[0]) || j.message || 'Failed.'); return j; }); });
        }
        function draw() {
            var q = find.value.trim().toLowerCase(), n = 0, html = '';
            list.forEach(function (p) {
                if (q && p.name.toLowerCase().indexOf(q) < 0) return;
                n++;
                html += '<tr data-id="' + p.id + '"><td>' + n + '</td><td data-name>' + esc(p.name) + '</td><td class="text-center text-nowrap">'
                    + '<button type="button" class="btn btn-sm btn-outline-primary py-0" data-edit title="Edit"><i class="fa-solid fa-pen"></i></button> '
                    + '<button type="button" class="btn btn-sm btn-outline-danger py-0" data-del title="Delete"><i class="fa-solid fa-trash"></i></button></td></tr>';
            });
            body.innerHTML = html || '<tr><td colspan="3" class="text-muted text-center">' + (list.length ? 'Nothing found.' : 'No process yet — add the first one above.') + '</td></tr>';
            document.getElementById('opProcCount').textContent = list.length + ' process' + (list.length === 1 ? '' : 'es');
        }
        function sort() { list.sort(function (a, b) { return a.name.localeCompare(b.name); }); }
        function load() { return call('GET', base).then(function (j) { list = j; loaded = true; draw(); }).catch(function (e) { say(e.message); }); }
        // No jQuery here (it loads after this script): the list loads when the button is pressed.
        document.querySelectorAll('[data-target="#opProcModal"]').forEach(function (btn) {
            btn.addEventListener('click', function () { if (!loaded) load(); setTimeout(function () { document.getElementById('opProcNew').focus(); }, 400); });
        });
        find.addEventListener('input', draw);
        document.getElementById('opProcAdd').addEventListener('submit', function (e) {
            e.preventDefault();
            var input = document.getElementById('opProcNew');
            call('POST', base, { name: input.value }).then(function (j) { list.push({ id: j.id, name: j.name }); sort(); input.value = ''; draw(); say(j.message, true); input.focus(); })
                .catch(function (e) { say(e.message); });
        });
        body.addEventListener('click', function (e) {
            var tr = e.target.closest('tr[data-id]');
            if (!tr) return;
            var id = +tr.dataset.id, p = list.find(function (x) { return x.id === id; }), cell = tr.querySelector('[data-name]');
            if (e.target.closest('[data-edit]')) {
                cell.innerHTML = '<div class="d-flex" style="gap:4px"><input type="text" class="form-control form-control-sm" maxlength="150" data-input>'
                    + '<button type="button" class="btn btn-sm btn-success py-0" data-save><i class="fa-solid fa-check"></i></button>'
                    + '<button type="button" class="btn btn-sm btn-light py-0" data-cancel><i class="fa-solid fa-xmark"></i></button></div>';
                var inp = cell.querySelector('[data-input]'); inp.value = p.name; inp.focus();
            } else if (e.target.closest('[data-cancel]')) {
                draw();
            } else if (e.target.closest('[data-save]')) {
                call('PUT', base + '/' + id, { name: cell.querySelector('[data-input]').value }).then(function (j) { p.name = j.name; sort(); draw(); say(j.message, true); })
                    .catch(function (e) { say(e.message); });
            } else if (e.target.closest('[data-del]')) {
                if (!confirm('Delete "' + p.name + '" from the list?')) return;
                call('DELETE', base + '/' + id).then(function (j) { list = list.filter(function (x) { return x.id !== id; }); draw(); say(j.message, true); })
                    .catch(function (e) { say(e.message); });
            }
        });
        body.addEventListener('keydown', function (e) {
            if (e.target.matches('[data-input]') && e.key === 'Enter') { e.preventDefault(); e.target.closest('tr').querySelector('[data-save]').click(); }
            if (e.target.matches('[data-input]') && e.key === 'Escape') { e.stopPropagation(); draw(); }
        });
    })();
</script>
@endif
@if($canFull)
    <script type="application/json" id="opSlidesData">{!! json_encode(['slides' => $slideRows, 'seconds' => (int) $settings['seconds'], 'per' => (int) $settings['per_slide'], 'day' => $slideDay?->format('d-m-Y'), 'targetLabel' => $slideDay?->isToday() ? "Today's Target" : "Yesterday's Target"], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
@endif
@endsection
