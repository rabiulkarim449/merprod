@extends(adminTheme() . 'layouts.app')

@section('title')
    <title>{{ websiteTitle('Operator Production — Entry') }}</title>
@endsection

@php
    // Hourly columns open by default once any operator of this day was entered by the hour.
    $hourlyOn = old('hourly_on') !== null ? (bool) old('hourly_on') : $rows->contains(fn ($r) => ! empty($r['hourly']));
    $old = old('rows', []);
@endphp

@section('contents')
<div class="flex-grow-1 msfl-module">
    @include('merchandising-sfl::admin.partials.alerts')
    @include('merchandising-sfl::admin.partials.ui-kit')
    @include('merchandising-sfl::admin.production.operator.partials.style')
    <style>
        .op-entry td, .op-entry th { vertical-align: middle; white-space: nowrap; }
        .op-entry input.form-control { height: 28px; padding: 2px 6px; font-size: 13px; }
        .op-entry .op-num { width: 80px; text-align: right; }
        /* Target / Production / Alter: one cell, one under the other */
        .op-entry .op-tpa { padding: 3px 6px; }
        .op-entry .op-tpa-r { display: flex; align-items: center; justify-content: flex-end; gap: 6px; }
        .op-entry .op-tpa-r + .op-tpa-r { margin-top: 2px; }
        .op-entry .op-tpa-k { font-size: 11px; color: #64748b; width: 66px; text-align: left; }
        .op-entry .op-tpa .op-carried { text-align: right; }
        .op-entry .op-hr { width: 58px; text-align: right; padding: 2px 4px !important; }
        .op-entry .op-pos { min-width: 190px; }
        .op-entry .select2-container .select2-selection--single { height: 28px; }
        .op-entry .select2-container .select2-selection__rendered { line-height: 26px; font-size: 13px; }
        .op-entry .op-h { background: #fff8e6; }
        .op-entry:not(.op-hourly) .op-h { display: none; }
        .op-entry .op-carried { font-size: 10px; color: #64748b; display: block; line-height: 1; }
        .op-entry tr.op-saved td:first-child { box-shadow: inset 3px 0 0 #16a34a; }
        .op-entry input[readonly] { background: #eef2f6; }
        .op-entry .op-x { padding: 0 7px; line-height: 22px; font-size: 13px; }
        .op-entry tr.op-off td { background: #fdecec; color: #94a3b8; }
        .op-entry .op-mini { padding: 0 6px; line-height: 18px; font-size: 11px; margin-left: 4px; }
        .op-entry .op-new { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; border-radius: 4px; padding: 0 6px; font-weight: 700; }
        .op-entry .op-was { display: block; font-size: 11px; color: #b45309; }
        .op-entry .op-pick { min-width: 230px; }
        .op-entry tr.op-off td:not(:last-child) { text-decoration: line-through; }
        .op-entry tr.op-off input, .op-entry tr.op-off select { opacity: .45; }
    </style>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
            <h4 class="mb-0">Operator Production — Entry <small class="text-muted">{{ $date->format('d M Y') }}{{ $line ? ' · ' . $line->name : ($all ? ' · All lines' : '') }}</small></h4>
            <a href="{{ route('msfl.production.operator-production.index', ['from' => $date->toDateString(), 'line_id' => $line?->id]) }}" class="btn btn-sm ui-act ui-act-nav"><i class="fa-solid fa-table-list"></i> Report</a>
        </div>
        <div class="card-body">
            <form method="GET" class="row mb-3 align-items-end">
                <div class="col-md-2 mb-2"><label class="small mb-1">Date</label><input type="date" name="date" class="form-control form-control-sm" value="{{ $date->toDateString() }}" max="{{ now()->toDateString() }}" required></div>
                <div class="col-md-3 mb-2">
                    <label class="small mb-1">Line</label>
                    <select name="line_id" class="form-control form-control-sm msfl-select2" required>
                        <option value="all" @selected($all)>All lines</option>
                        @foreach($lines as $l)<option value="{{ $l->id }}" @selected($line?->id === $l->id)>{{ $l->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2"><button type="submit" class="btn btn-sm ui-act ui-act-filter"><i class="fa-solid fa-arrow-right"></i> Load</button></div>
            </form>

            @if(! $line && ! $all)
                <p class="text-muted">Pick the date and the line (or <strong>All lines</strong>), then <strong>Load</strong>: the operators come with their last target and process.</p>
            @else
                <div class="d-flex flex-wrap align-items-center mb-2" style="gap:12px">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" class="custom-control-input" id="opHourlyToggle" @checked($hourlyOn)>
                        <label class="custom-control-label" for="opHourlyToggle">Hourly entry (piece count hour by hour)</label>
                    </div>
                    @if($all)<input type="search" id="opFind" class="form-control form-control-sm" style="width:200px" placeholder="Find ID or name">@endif
                    <span class="small text-muted">Green ≥ {{ $settings['green'] }}% · Yellow ≥ {{ $settings['yellow'] }}% · Red below</span>
                </div>

                <form method="POST" action="{{ route('msfl.production.operator-production.store') }}" id="opForm">
                    @csrf
                    <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                    <input type="hidden" name="line_id" value="{{ $all ? 'all' : $line->id }}">
                    <input type="hidden" name="hourly_on" id="opHourlyOn" value="{{ $hourlyOn ? 1 : 0 }}">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm op-entry {{ $hourlyOn ? 'op-hourly' : '' }}" id="opEntry">
                            <thead>
                                <tr>
                                    <th>#</th><th>ID</th><th>Name</th>@if($all)<th>Line</th>@endif<th>Process Name</th><th class="text-right">Target / Production / Alter</th>
                                    @foreach($hours as $h => $label)<th class="op-h text-center small">{{ $label }}</th>@endforeach
                                    <th class="text-right">Achv. %</th><th>Zone</th><th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($rows as $i => $r)
                                    @php
                                        $o = $old[$r['id']] ?? null;
                                        $n = 'rows[' . $r['id'] . ']';
                                        $hourly = $o['hourly'] ?? $r['hourly'];
                                    @endphp
                                    <tr class="{{ $r['saved'] ? 'op-saved' : '' }}" data-row data-id="{{ $r['id'] }}" data-fresh="{{ $r['fresh'] ? 1 : 0 }}" data-find="{{ mb_strtolower($r['code'] . ' ' . $r['name']) }}">
                                        <td>{{ $i + 1 }}</td>
                                        <td data-code>@if($r['is_new'])<span class="op-new" title="Not in HR yet">New</span>@else<strong>{{ $r['code'] }}</strong>@endif</td>
                                        <td data-namecell>
                                            <span data-nm>{{ $r['name'] }}</span>
                                            <button type="button" class="btn btn-sm btn-outline-secondary op-mini" data-change title="Change the operator of this row (the new one stays here from this day)">&#8644;</button>
                                            @if($r['is_new'] && empty($r['deleted']) && $canEdit)<button type="button" class="btn btn-sm btn-outline-primary op-mini" data-link data-new="{{ $r['id'] }}" data-label="{{ $r['name'] }}" title="Entered in HR now? Pick the employee — all the days move there">Link to HR</button>@endif
                                            @if(! empty($r['deleted']))<span class="op-was" data-del-note>deleted from HR — press &#8644; to pick who it is or type the name</span>@endif
                                            @if($r['other_line'])<br><small class="text-danger">saved on {{ $r['other_line'] }} — saving moves it here</small>@endif
                                        </td>
                                        @if($all)
                                            @php $lineSel = (string) ($o['line_id'] ?? $r['line_id']); @endphp
                                            <td><select name="{{ $n }}[line_id]" class="form-control form-control-sm" style="min-width:140px;height:28px;padding:2px 4px">
                                                <option value="">—</option>
                                                @foreach($lines as $l)<option value="{{ $l->id }}" @selected($lineSel === (string) $l->id)>{{ $l->name }}</option>@endforeach
                                            </select></td>
                                        @endif
                                        @php $proc = (string) ($o['position'] ?? $r['position']); @endphp
                                        <td><select name="{{ $n }}[position]" class="form-control op-pos op-proc">
                                            <option value="">—</option>
                                            @if($proc !== '' && ! $processes->contains($proc))<option value="{{ $proc }}" selected>{{ $proc }} (not on the list)</option>@endif
                                            @foreach($processes as $pn)<option value="{{ $pn }}" @selected($proc === $pn)>{{ $pn }}</option>@endforeach
                                        </select></td>
                                        <td class="op-tpa">
                                            <div class="op-tpa-r"><span class="op-tpa-k">Target</span><input type="number" min="0" name="{{ $n }}[target]" class="form-control op-num" data-target value="{{ $o['target'] ?? $r['target'] }}"></div>
                                            @if($r['carried'])<span class="op-carried">last target</span>@endif
                                            <div class="op-tpa-r"><span class="op-tpa-k">Production</span><input type="number" min="0" name="{{ $n }}[output]" class="form-control op-num" data-output value="{{ $o['output'] ?? $r['output'] }}"></div>
                                            <div class="op-tpa-r"><span class="op-tpa-k">Alter</span><input type="number" min="0" name="{{ $n }}[alter]" class="form-control op-num" data-alter value="{{ $o['alter'] ?? $r['alter'] }}"></div>
                                        </td>
                                        @foreach($hours as $h => $label)
                                            <td class="op-h"><input type="number" min="0" name="{{ $n }}[hourly][{{ $h }}]" class="form-control op-hr" data-hour value="{{ $hourly[$h] ?? '' }}"></td>
                                        @endforeach
                                        <td class="text-right" data-pct></td>
                                        <td data-zone></td>
                                        <td class="text-center">
                                            <input type="hidden" name="{{ $n }}[remove]" value="1" data-remove disabled>
                                            <button type="button" class="btn btn-sm btn-outline-danger op-x" data-x title="Remove from the list">&times;</button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr data-empty><td colspan="{{ ($all ? 9 : 8) + count($hours) }}" class="text-muted text-center">No operator {{ $all ? 'yet' : 'on this line yet' }}. Press <strong>Add Row</strong>, search the operator (ID, name or contact), set the {{ $all ? 'line, ' : '' }}process, target, production and alter — add as many rows as needed, then <strong>Save</strong> once; they come back every day.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-between align-items-center flex-wrap" style="gap:8px">
                        <div class="d-flex align-items-center" style="gap:6px">
                            <button type="button" class="btn btn-sm ui-act ui-act-create" id="opAddRow"><i class="fa-solid fa-plus"></i> Add Row</button>
                            <select id="opDesig" class="form-control form-control-sm" style="width:190px" title="The search in a new row shows only this designation">
                                <option value="">Search: all designations</option>
                                @foreach($designations as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                            </select>
                        </div>
                        <button type="submit" class="btn btn-sm btn-success"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                    </div>
                    {{-- "Add Row": a blank row; its ID box searches the operator, then the inputs get the operator's names. --}}
                    <template id="opNewRow">
                        <tr data-row data-new data-fresh="1" data-find="">
                            <td data-no></td>
                            <td colspan="2"><select class="form-control form-control-sm op-emp" style="width:100%"></select></td>
                            @if($all)
                                <td><select data-name="line_id" class="form-control form-control-sm" style="min-width:140px;height:28px;padding:2px 4px">
                                    <option value="">—</option>
                                    @foreach($lines as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
                                </select></td>
                            @endif
                            <td><select data-name="position" class="form-control op-pos op-proc-new">
                                <option value="">—</option>
                                @foreach($processes as $pn)<option value="{{ $pn }}">{{ $pn }}</option>@endforeach
                            </select></td>
                            <td class="op-tpa">
                                <div class="op-tpa-r"><span class="op-tpa-k">Target</span><input type="number" min="0" data-name="target" class="form-control op-num" data-target></div>
                                <span class="op-carried" data-carried style="display:none">last target</span>
                                <div class="op-tpa-r"><span class="op-tpa-k">Production</span><input type="number" min="0" data-name="output" class="form-control op-num" data-output></div>
                                <div class="op-tpa-r"><span class="op-tpa-k">Alter</span><input type="number" min="0" data-name="alter" class="form-control op-num" data-alter></div>
                            </td>
                            @foreach($hours as $h => $label)
                                <td class="op-h"><input type="number" min="0" data-name="hourly][{{ $h }}" class="form-control op-hr" data-hour></td>
                            @endforeach
                            <td class="text-right" data-pct></td>
                            <td data-zone></td>
                            <td class="text-center">
                                <input type="hidden" data-name="remove" value="1" data-remove disabled>
                                <button type="button" class="btn btn-sm btn-outline-danger op-x" data-x title="Remove this row">&times;</button>
                            </td>
                        </tr>
                    </template>
                </form>
                @if($canEdit)
                    {{-- Link to HR: a "New" operator now entered in HR. --}}
                    <div class="modal fade" id="opLinkModal" tabindex="-1">
                        <div class="modal-dialog">
                            <form method="POST" action="{{ route('msfl.production.operator-production.link-operator') }}" class="modal-content" id="opLinkForm">
                                @csrf
                                <input type="hidden" name="new_id" id="opLinkNew">
                                <div class="modal-header"><h5 class="modal-title">Link to HR — <span id="opLinkName"></span></h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
                                <div class="modal-body">
                                    <label class="small mb-1">HR employee</label>
                                    <select name="employee_id" id="opLinkEmp" class="form-control form-control-sm" style="width:100%" required></select>
                                    <p class="small text-muted mt-2 mb-0">All the days entered for this "New" operator move to the employee picked (from then on the HR ID and photo show). Unsaved changes on this page are lost — Save first.</p>
                                </div>
                                <div class="modal-footer"><button type="button" class="btn btn-light btn-sm" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success btn-sm"><i class="fa-solid fa-link"></i> Link</button></div>
                            </form>
                        </div>
                    </div>
                @endif
                <p class="small text-muted mt-2 mb-0">
                    Write the pieces from the operators' books: the day's <strong>Production</strong>, or switch on <strong>Hourly entry</strong> and fill the hours (any time, as often as needed; Production = the hours added up). <strong>Alter</strong> = the day's altered pieces (one figure a day); they are not counted as achieved — Achv. % = (Production − Alter) ÷ Target.
                    New operator: <strong>Add Row</strong>, type the ID, name or contact in the row and pick — their last line, process and target come in; add as many rows as needed and <strong>Save</strong> once. After Save they stay on the list.
                    Not in HR yet? Type the name and pick <strong>+ New: …</strong> — the ID shows <strong>New</strong>; once entered in HR press <strong>Link to HR</strong> on the row and all their days move to the employee.
                    Someone else works in the place? <strong>&#8644;</strong> next to the name: pick the operator — Line, Process and Target stay; after <strong>Save</strong> the new one stays in this row from this day until changed again (earlier days are not changed).
                    @if($all) Pick each one's <strong>Line</strong> once; it comes back the next days. @endif
                    <strong>Target</strong> and <strong>Process Name</strong> come from the operator's last entry — change them and the new ones carry on from this day.
                    Without Production, a changed Line / Process / Target is still saved for the next days (not counted as production); clearing a saved Production removes that day's figures{{ $canDelete ? "" : " (needs the Delete permission)" }}.
                    Added someone by mistake? Press <strong>&times;</strong> on the row: one not saved yet goes at once; a saved one goes on <strong>Save</strong> and is not listed from this day (add again to bring back){{ $canDelete ? "" : " — one with this day's Production needs the Delete permission" }}.
                    @unless($canEdit) Changing a saved operator needs the Edit permission. @endunless
                </p>
            @endif
        </div>
    </div>
</div>
@include('merchandising-sfl::admin.partials.select2-init')
@if($line || $all)
@push('js')
<script>
    (function () {
        var table = document.getElementById('opEntry'), toggle = document.getElementById('opHourlyToggle');
        var green = {{ (int) $settings['green'] }}, yellow = {{ (int) $settings['yellow'] }};
        var zones = { green: ['Green', 'op-zone-green'], yellow: ['Yellow', 'op-zone-yellow'], red: ['Red', 'op-zone-red'] };
        var dirty = false;
        function calc(tr) {
            var hours = tr.querySelectorAll('[data-hour]'), out = tr.querySelector('[data-output]');
            var on = table.classList.contains('op-hourly'), any = false, sum = 0;
            hours.forEach(function (i) { if (i.value !== '') { any = true; sum += parseInt(i.value, 10) || 0; } });
            if (on && any) { out.value = sum; out.readOnly = true; } else { out.readOnly = false; }
            var t = parseInt(tr.querySelector('[data-target]').value, 10), o = out.value === '' ? null : parseInt(out.value, 10);
            var alt = parseInt((tr.querySelector('[data-alter]') || {}).value, 10) || 0;
            var pctCell = tr.querySelector('[data-pct]'), zoneCell = tr.querySelector('[data-zone]');
            if (!t || o === null) { pctCell.textContent = ''; zoneCell.innerHTML = ''; return; }
            var p = Math.round(Math.max(0, o - alt) / t * 1000) / 10, // altered pieces are not counted as achieved
                z = p >= green ? 'green' : (p >= yellow ? 'yellow' : 'red');
            pctCell.innerHTML = '<strong class="op-z-' + z + '">' + p + '%</strong>';
            zoneCell.innerHTML = '<span class="op-zone ' + zones[z][1] + '">' + zones[z][0] + '</span>';
        }
        table.querySelectorAll('tr[data-row]').forEach(calc);
        table.addEventListener('input', function (e) { var tr = e.target.closest('tr[data-row]'); if (tr) { calc(tr); dirty = true; } });
        toggle.addEventListener('change', function () {
            table.classList.toggle('op-hourly', toggle.checked);
            document.getElementById('opHourlyOn').value = toggle.checked ? 1 : 0;
            table.querySelectorAll('tr[data-row]').forEach(calc);
        });
        // Hourly off: the hour boxes are not sent (the typed Output counts).
        document.getElementById('opForm').addEventListener('submit', function () {
            dirty = false;
            if (!toggle.checked) table.querySelectorAll('[data-hour]').forEach(function (i) { i.disabled = true; });
        });
        window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
        // Enter moves down the same column (fast typing from the books).
        table.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || e.target.tagName !== 'INPUT') return;
            e.preventDefault();
            var td = e.target.closest('td'), tr = td.parentElement, col = Array.prototype.indexOf.call(tr.children, td);
            var k = Array.prototype.indexOf.call(td.querySelectorAll('input'), e.target); // Target / Production / Alter: the same box below
            var next = tr.nextElementSibling && tr.nextElementSibling.children[col] && tr.nextElementSibling.children[col].querySelectorAll('input')[k];
            if (next) { next.focus(); next.select(); }
        });

        // × : a just-added row goes at once (and out of the "add" list); a listed one is struck out and goes on Save.
        function dropAdd(id) {
            var u = new URL(location.href), add = (u.searchParams.get('add') || '').split(',').filter(function (v) { return v && v !== String(id); });
            if (add.length) u.searchParams.set('add', add.join(',')); else u.searchParams.delete('add');
            history.replaceState(null, '', u.toString());
        }
        table.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-x]');
            if (!btn) return;
            var tr = btn.closest('tr[data-row]');
            dropAdd(tr.dataset.id);
            if (tr.dataset.fresh === '1') { tr.remove(); renumber(); return; }
            var off = !tr.classList.contains('op-off');
            tr.classList.toggle('op-off', off);
            tr.querySelector('[data-remove]').disabled = !off;
            tr.querySelectorAll('input:not([data-remove]), select').forEach(function (i) { i.disabled = off; });
            btn.innerHTML = off ? '&#8634;' : '&times;';
            btn.title = off ? 'Keep on the list' : 'Remove from the list';
            dirty = true;
        });

        // Process Name: searchable, from the Process List (report page → Process List).
        $(table).find('select.op-proc').select2({ width: '240px', placeholder: '—', allowClear: true })
            .on('change', function () { dirty = true; });

        // All lines: find a row by ID or name.
        var find = document.getElementById('opFind');
        if (find) find.addEventListener('input', function () {
            var q = find.value.trim().toLowerCase();
            table.querySelectorAll('tr[data-row]').forEach(function (tr) { tr.style.display = !q || tr.dataset.find.indexOf(q) >= 0 ? '' : 'none'; });
        });
        // Operator search (Add Row, ⇄ Change, Link to HR): HR employees, "New" ones (not in HR yet) and "+ New: …".
        var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
        var tbody = table.tBodies[0], tpl = document.getElementById('opNewRow');
        var token = @json(csrf_token()), newUrl = @json(route('msfl.production.operator-production.new-operator'));
        function renumber() { var n = 0; tbody.querySelectorAll('tr[data-row]').forEach(function (tr) { var c = tr.querySelector('td'); if (c) c.textContent = ++n; }); }
        function taken(id, tr) { var on = tbody.querySelector('tr[data-row][data-id="' + id + '"]'); return !!on && on !== tr; }
        function codeHtml(e) { return e.is_new ? '<span class="op-new" title="Not in HR yet">New</span>' : '<strong>' + esc(e.code) + '</strong>'; }
        function picker(sel, o) {
            sel.select2({
                width: '100%', placeholder: o.placeholder || 'Search ID, name or contact', dropdownParent: o.parent || $(document.body),
                ajax: {
                    url: @json(route('msfl.production.operator-production.employees')), dataType: 'json', delay: 250,
                    data: function (p) { return { q: p.term || '', page: p.page || 1, designation_id: o.hrOnly ? '' : document.getElementById('opDesig').value, date: @json($date->toDateString()) }; },
                    processResults: function (d) { if (o.hrOnly) d.results = d.results.filter(function (r) { return !r.is_new && !r.create; }); return d; },
                },
                templateResult: function (e) {
                    if (!e.id || e.loading) return e.text;
                    if (e.create) return $('<div><strong>+ New:</strong> ' + esc(e.create) + ' <small class="text-muted">(not in HR yet — ID "New")</small></div>');
                    var on = o.tr && taken(e.id, o.tr);
                    return $('<div style="line-height:1.25' + (on ? ';opacity:.5' : '') + '">' + (e.is_new ? '<span class="op-new">New</span>' : '<strong>' + esc(e.code) + '</strong>') + ' — ' + esc(e.name) + (on ? ' <small>(already on the list)</small>' : '')
                        + '<br><small class="text-muted">' + esc(e.designation || '—') + (e.contact ? ' · ' + esc(e.contact) : '') + '</small></div>');
                },
                templateSelection: function (e) { return e.name ? (e.is_new ? 'New' : e.code) + ' — ' + e.name : e.text; },
            }).on('select2:selecting', function (ev) {
                var e = ev.params.args.data;
                if (!e.create && o.tr && taken(e.id, o.tr)) { ev.preventDefault(); alert((e.is_new ? 'New' : e.code) + ' ' + e.name + ' is already on the list.'); }
            }).on('select2:select', function (ev) {
                var e = ev.params.data;
                if (!e.create) { o.pick(e); return; }
                // "+ New: …": the operator is made now (not in HR), then picked like any other.
                fetch(newUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ name: e.create }) })
                    .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error((j.errors && j.errors.name && j.errors.name[0]) || j.message || 'Failed.'); return j; }); })
                    .then(function (j) { sel.empty().append(new Option(j.text, j.id, true, true)).trigger('change.select2'); o.pick(j); })
                    .catch(function (err) { sel.val(null).trigger('change'); alert(err.message); });
            });
            return sel;
        }

        // Add Row: a blank row at the end; pick the operator in its ID box (no reload, Save once for all).
        function addRow() {
            var empty = tbody.querySelector('tr[data-empty]');
            if (empty) empty.remove();
            var tr = tpl.content.firstElementChild.cloneNode(true);
            tbody.appendChild(tr);
            renumber();
            var proc = $(tr).find('select.op-proc-new').select2({ width: '240px', placeholder: '—', allowClear: true }).on('change', function () { dirty = true; });
            var emp = picker($(tr).find('select.op-emp'), { tr: tr, pick: function (e) {
                tr.dataset.id = e.id;
                tr.dataset.find = ((e.is_new ? 'new' : e.code) + ' ' + e.name).toLowerCase();
                // The row's inputs now post as rows[<operator>][…].
                tr.querySelectorAll('[data-name]').forEach(function (i) { i.name = 'rows[' + e.id + '][' + i.dataset.name + ']'; });
                var line = tr.querySelector('select[data-name="line_id"]');
                if (line && e.line_id) line.value = String(e.line_id);
                if (e.position) {
                    if (!proc.find('option').filter(function () { return this.value === e.position; }).length) proc.append(new Option(e.position + ' (not on the list)', e.position));
                    proc.val(e.position).trigger('change.select2');
                }
                var t = tr.querySelector('[data-target]');
                if (e.target != null && t.value === '') { t.value = e.target; tr.querySelector('[data-carried]').style.display = ''; }
                calc(tr);
                dirty = true;
                var next = line && !line.value ? line : tr.querySelector('[data-target]');
                setTimeout(function () { next.focus(); }, 50);
            } });
            setTimeout(function () { emp.select2('open'); }, 50);
        }

        // ⇄ Change: another operator takes this row (Line / Process / Target / figures stay). The one before goes off the
        // list from this day (posted as remove + swap); picking the first one again undoes it.
        table.addEventListener('click', function (ev) {
            var btn = ev.target.closest('[data-change]');
            if (!btn) return;
            var tr = btn.closest('tr[data-row]'), cell = btn.closest('[data-namecell]');
            if (cell.querySelector('.op-pick')) return;
            var box = document.createElement('div');
            box.className = 'op-pick mt-1';
            box.innerHTML = '<select style="width:100%"></select>';
            cell.appendChild(box);
            var sel = picker($(box.querySelector('select')), { tr: tr, placeholder: 'Who works here instead?', pick: function (e) {
                var old = tr.dataset.id, first = tr.dataset.orig || old;
                if (String(e.id) === String(old)) { done(); return; }
                tr.querySelectorAll('[name^="rows[' + old + ']"]').forEach(function (i) { if (!i.hasAttribute('data-swap')) i.name = i.name.replace('rows[' + old + ']', 'rows[' + e.id + ']'); });
                cell.querySelectorAll('[data-swap]').forEach(function (i) { i.remove(); });
                if (String(e.id) === String(first)) {
                    delete tr.dataset.orig;
                    cell.querySelector('[data-was]') && cell.querySelector('[data-was]').remove();
                } else if (tr.dataset.fresh !== '1') {
                    // The operator listed before leaves this row (and the list) from this day.
                    tr.dataset.orig = first;
                    cell.insertAdjacentHTML('beforeend', '<input type="hidden" data-swap name="rows[' + first + '][remove]" value="1"><input type="hidden" data-swap name="rows[' + first + '][swap]" value="1">');
                    if (!cell.querySelector('[data-was]')) cell.insertAdjacentHTML('beforeend', '<span class="op-was" data-was>was: ' + esc(cell.querySelector('[data-nm]').textContent) + ' — changes on Save</span>');
                }
                tr.dataset.id = e.id;
                tr.dataset.find = ((e.is_new ? 'new' : e.code) + ' ' + e.name).toLowerCase();
                tr.querySelector('[data-code]').innerHTML = codeHtml(e);
                cell.querySelector('[data-nm]').textContent = e.name;
                var link = cell.querySelector('[data-link]');
                if (link) link.remove();
                var delNote = cell.querySelector('[data-del-note]');
                if (delNote) delNote.remove();
                dirty = true;
                done();
            } });
            function done() { sel.select2('destroy'); box.remove(); }
            sel.on('select2:close', function () { setTimeout(function () { if (box.isConnected && !sel.val()) done(); }, 0); });
            setTimeout(function () { sel.select2('open'); }, 50);
        });

        // Link to HR (a "New" operator now entered in HR).
        var linkModal = document.getElementById('opLinkModal');
        if (linkModal) {
            var linkSel = picker($('#opLinkEmp'), { hrOnly: true, parent: $(linkModal), placeholder: 'Search the HR employee', pick: function () {} });
            table.addEventListener('click', function (ev) {
                var btn = ev.target.closest('[data-link]');
                if (!btn) return;
                if (dirty && !confirm('Unsaved changes on this page will be lost. Link anyway?')) return;
                document.getElementById('opLinkNew').value = btn.dataset.new;
                document.getElementById('opLinkName').textContent = btn.dataset.label;
                linkSel.val(null).trigger('change');
                $(linkModal).modal('show');
            });
            document.getElementById('opLinkForm').addEventListener('submit', function () { dirty = false; });
        }
        document.getElementById('opAddRow').addEventListener('click', addRow);
    })();
</script>
@endpush
@endif
@endsection
