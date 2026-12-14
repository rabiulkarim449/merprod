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
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap op-no-print">
            <h4 class="mb-0">Operator Production <small class="text-muted">{{ $period }}</small></h4>
            <div>
                @if($canAdd)
                    <a href="{{ route('msfl.production.operator-production.entry', ['date' => $to->toDateString(), 'line_id' => request('line_id')]) }}" class="btn btn-sm ui-act ui-act-create" title="Entry"><i class="fa-solid fa-pen-to-square"></i> Entry</a>
                @endif
                <button type="button" class="btn btn-sm ui-act ui-act-print" onclick="window.print()" title="Print"><i class="fa-solid fa-print"></i> Print</button>
                @if($canSettings)
                    <button type="button" class="btn btn-sm ui-act ui-act-nav" data-toggle="modal" data-target="#opSettings" title="Settings"><i class="fa-solid fa-gear"></i> Settings</button>
                @endif
                @if($canFull)
                    <button type="button" class="btn btn-sm btn-dark" id="opFsOpen" title="Full screen (F)"><i class="fa-solid fa-expand"></i> Full Screen</button>
                @endif
            </div>
        </div>
        <div class="card-body">
            <form method="GET" class="row mb-3 align-items-end op-no-print">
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

            <div class="op-print-head">
                <div class="op-print-company">{{ general()->title ?? '' }}</div>
                <div>Operator Production — {{ $period }}</div>
            </div>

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
                            <th style="width:40px">#</th><th style="width:52px">Photo</th><th>ID</th><th>Name</th><th>Line</th><th>Position</th>
                            @unless($oneDay)<th class="text-right">Days</th>@endunless
                            <th class="text-right">Target</th><th class="text-right">Output</th><th class="text-right">Achv. %</th><th>Zone</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $i => $r)
                            <tr class="op-row" data-card="{{ $i }}" title="Click: operator card">
                                <td>{{ $i + 1 }}</td>
                                <td class="text-center">@if($r['photo'])<img src="{{ $r['photo'] }}" class="op-thumb" alt="">@else<span class="op-thumb op-thumb-none">{{ mb_substr($r['name'], 0, 1) }}</span>@endif</td>
                                <td><strong>{{ $r['code'] }}</strong></td>
                                <td>{{ $r['name'] }}</td>
                                <td>{{ $r['line'] ?? '—' }}</td>
                                <td>{{ $r['position'] ?? '—' }}</td>
                                @unless($oneDay)<td class="text-right">{{ $r['days'] }}</td>@endunless
                                <td class="text-right">{{ $r['target'] !== null ? number_format($r['target']) : '—' }}</td>
                                <td class="text-right"><strong>{{ number_format($r['output']) }}</strong></td>
                                <td class="text-right"><strong class="op-z-{{ $r['zone'] }}">{{ $pctTxt($r['pct']) }}</strong></td>
                                <td>@if($r['zone'])<span class="op-zone op-zone-{{ $r['zone'] }}">{{ \ME\MerchandisingSfl\Services\OperatorProduction::ZONES[$r['zone']] }}</span>@else<span class="text-muted">no target</span>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $oneDay ? 10 : 11 }}" class="text-center text-muted">No operator production in this period.@if($canAdd) <a href="{{ route('msfl.production.operator-production.entry', ['date' => $to->toDateString()]) }}">Make an entry</a>.@endif</td></tr>
                        @endforelse
                    </tbody>
                    @if($rows->isNotEmpty())
                        @php $tTarget = $rows->sum('target'); $tOut = $rows->filter(fn ($r) => $r['target'])->sum('output'); @endphp
                        <tfoot>
                            <tr class="op-total">
                                <th colspan="{{ $oneDay ? 6 : 7 }}" class="text-right">Total</th>
                                <th class="text-right">{{ number_format($tTarget) }}</th>
                                <th class="text-right">{{ number_format($rows->sum('output')) }}</th>
                                <th class="text-right">{{ $pctTxt($tTarget ? round($tOut / $tTarget * 100, 1) : null) }}</th>
                                <th></th>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
            <p class="small text-muted mb-0 op-no-print">
                Target is typed by IE on the Entry page and carried to the next days until changed. Output = the pieces of the day (or the hours added up).
                Achv. % = output ÷ target × 100 @unless($oneDay)(days with a target, added up)@endunless. Click a row to see the operator's card.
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
                            <div class="col-6 mb-2"><label class="small mb-1">How many operators (top)</label><input type="number" name="top_n" min="1" max="200" class="form-control form-control-sm" value="{{ $settings['top_n'] }}" required></div>
                            <div class="col-6 mb-2"><label class="small mb-1">Seconds per card</label><input type="number" name="seconds" min="3" max="120" class="form-control form-control-sm" value="{{ $settings['seconds'] }}" required></div>
                            <div class="col-6 mb-2">
                                <label class="small mb-1">Order</label>
                                <select name="order" class="form-control form-control-sm">
                                    <option value="best" @selected($settings['order'] === 'best')>Best first (highest %)</option>
                                    <option value="worst" @selected($settings['order'] === 'worst')>Lowest first (Red zone first)</option>
                                </select>
                            </div>
                            <div class="col-6 mb-2">
                                <label class="small mb-1">Day</label>
                                <select name="day" class="form-control form-control-sm">
                                    <option value="yesterday" @selected($settings['day'] === 'yesterday')>Yesterday (last day entered)</option>
                                    <option value="today" @selected($settings['day'] === 'today')>Today (entered so far)</option>
                                </select>
                            </div>
                            <div class="col-6 mb-2">
                                <label class="small mb-1">Line</label>
                                <select name="line_id" class="form-control form-control-sm">
                                    <option value="">All lines</option>
                                    @foreach($lines as $line)<option value="{{ $line->id }}" @selected((string) $settings['line_id'] === (string) $line->id)>{{ $line->name }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-6 mb-2">
                                <label class="small mb-1">Zone</label>
                                <select name="zone" class="form-control form-control-sm">
                                    <option value="">All zones</option>
                                    @foreach(\ME\MerchandisingSfl\Services\OperatorProduction::ZONES as $k => $label)<option value="{{ $k }}" @selected($settings['zone'] === $k)>{{ $label }}</option>@endforeach
                                </select>
                            </div>
                        </div>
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
            tr.addEventListener('click', function () {
                document.getElementById('opCardBox').innerHTML = opCard(rows[+tr.dataset.card], { title: @json('Performance of Operator (' . $period . ')'), targetLabel: period });
                $('#opCardModal').modal('show');
            });
        });

        @if($canFull)
            var full = document.getElementById('opFull'), stage = document.getElementById('opStage');
            var slides = @json($slideRows), seconds = {{ (int) $settings['seconds'] }}, dayTxt = @json($slideDay?->format('d-m-Y'));
            var targetLabel = @json($settings['day'] === 'today' ? "Today's Target" : "Yesterday's Target");
            var idx = 0, timer = null, KEY = 'msflOperatorFs';

            function show(i, animate) {
                var count = document.getElementById('opCount');
                if (!slides.length) {
                    stage.innerHTML = '<div class="op-empty">No operator with a target ' + (dayTxt ? 'on ' + dayTxt : 'yet') + '.</div>';
                    count.textContent = '';
                    return;
                }
                idx = (i + slides.length) % slides.length;
                var el = document.createElement('div');
                el.className = 'op-slide' + (animate ? ' op-in' : '');
                el.innerHTML = opCard(slides[idx], { big: true, targetLabel: targetLabel, rank: idx + 1 });
                var old = stage.querySelector('.op-slide:not(.op-out)');
                if (old && animate) { old.classList.add('op-out'); setTimeout(function () { old.remove(); }, 900); } else { stage.innerHTML = ''; }
                stage.appendChild(el);
                if (animate) requestAnimationFrame(function () { requestAnimationFrame(function () { el.classList.remove('op-in'); }); });
                count.textContent = (idx + 1) + ' / ' + slides.length;
                var bar = document.getElementById('opProgress');
                bar.style.transition = 'none'; bar.style.width = '0';
                requestAnimationFrame(function () { requestAnimationFrame(function () { bar.style.transition = 'width ' + seconds + 's linear'; bar.style.width = '100%'; }); });
            }
            function play() { clearInterval(timer); if (slides.length > 1) timer = setInterval(function () { show(idx + 1, true); }, seconds * 1000); }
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
                        slides = d.slides; seconds = d.seconds; dayTxt = d.day; targetLabel = d.targetLabel;
                        document.getElementById('opFsDay').textContent = dayTxt ? '(' + dayTxt + ')' : '';
                        if (full.classList.contains('op-fs-on')) { if (idx >= slides.length) idx = 0; play(); }
                    }).catch(function () {});
            }, 300000);
        @endif
    })();
</script>
@if($canFull)
    <script type="application/json" id="opSlidesData">{!! json_encode(['slides' => $slideRows, 'seconds' => (int) $settings['seconds'], 'day' => $slideDay?->format('d-m-Y'), 'targetLabel' => $settings['day'] === 'today' ? "Today's Target" : "Yesterday's Target"], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
@endif
@endsection
