{{--
    Hourly Output modal: one hour's Inspected / Defect / Output as one total for the style · color (sewn
    garments carry no size label yet — sizes come back at washing / finishing) + the line's day plan.
    Defect = Inspected − Output (filled by itself), saved as rework_qty: defect pieces stay in the line until they pass.
    props: date, pos, lines, poTotals (po => sewing totals), plans (line|po => plan of the date), defaults (po => line => plan), slots, breakHour, selectedHour
--}}
@php $mine = old('_modal') === 'hourly'; @endphp
<div class="modal fade" id="sewHourlyModal" tabindex="-1" aria-hidden="true">
    {{-- Wide, but never wider than the screen; the modal is moved to <body> (script below) so it sits above the sidebar. --}}
    <div class="modal-dialog modal-xl" style="max-width:min(1200px, 96vw);">
        <div class="modal-content">
            <form method="POST" action="{{ route('msfl.production.sewing.hourly.store') }}" id="sewHourlyForm">
                @csrf
                <input type="hidden" name="_modal" value="hourly">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fa-solid fa-clock"></i> Hourly Output</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    @if($mine && $errors->any())<div class="alert alert-danger py-2 small">{{ $errors->first() }}</div>@endif
                    <div class="row">
                        @include('merchandising-sfl::admin.production.sewing.partials.header-fields', ['prefix' => 'sewHourly', 'mine' => $mine])
                    </div>
                    <div class="row">
                        <div class="col-md-2 mb-3">
                            <label class="form-label">Hour <span class="text-danger">*</span></label>
                            <select name="hour_slot" id="sewHourlyHour" class="form-control form-control-sm" required>
                                @foreach($slots as $h => $slotLabel)
                                    @continue($h === $breakHour)
                                    <option value="{{ $h }}" @selected((int) ($mine ? old('hour_slot') : $selectedHour) === $h)>{{ $slotLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        @foreach(['target' => 'Target / day', 'working_hours' => 'Hours', 'smv' => 'SMV', 'operators' => 'Operators', 'helpers' => 'Helpers', 'iron_man' => 'Iron Man'] as $k => $l)
                            <div class="col-md-{{ $k === 'target' ? 2 : 1 }} mb-3 {{ $k === 'target' ? '' : 'px-1' }}" style="{{ $k === 'target' ? '' : 'flex:0 0 9.5%;max-width:9.5%' }}">
                                <label class="form-label">{{ $l }} @unless($k === 'iron_man')<span class="text-danger">*</span>@endunless</label>
                                <input type="number" min="0" step="any" name="{{ $k }}" class="form-control form-control-sm" data-plan="{{ $k }}" value="{{ $mine ? old($k) : '' }}" @required($k !== 'iron_man')>
                            </div>
                        @endforeach
                        <div class="col-md-2 mb-3">
                            <label class="form-label">Manpower / per hour</label>
                            <div class="form-control form-control-sm bg-light" id="sewHourlyCalc">—</div>
                        </div>
                    </div>
                    <p class="small text-muted mt-n2 mb-2" id="sewHourlyNote"></p>
                    <table class="table table-bordered table-sm align-middle mb-2">
                        <thead><tr><th>In the line <small class="text-muted">(all sizes)</small></th><th style="width:150px">Inspected</th><th style="width:150px">Defect <small class="text-muted">(auto)</small></th><th style="width:150px">Output</th><th style="width:110px" class="text-center">Layout</th></tr></thead>
                        <tbody>
                            <tr>
                                <td class="small" id="sewHourlyInfo"><span class="text-muted">Pick a style · color.</span></td>
                                <td><input type="number" min="0" step="1" name="inspected" id="sewHourlyInspected" class="form-control form-control-sm" value="{{ $mine ? old('inspected') : '' }}"></td>
                                <td><input type="number" min="0" step="1" id="sewHourlyDefect" class="form-control form-control-sm" readonly tabindex="-1" style="background:#fef2f2"></td>
                                <td><input type="number" min="0" step="1" name="pass_qty" id="sewHourlyOutput" class="form-control form-control-sm" value="{{ $mine ? old('pass_qty') : '' }}"></td>
                                <td class="text-center align-middle">
                                    <label class="mb-0 d-inline-flex align-items-center" style="gap:5px;cursor:pointer" title="The line was being laid out this hour: shows Layout Running, and the hour is left out of target / efficiency">
                                        <input type="checkbox" name="layout" value="1" id="sewHourlyLayout" @checked($mine && old('layout'))> Layout
                                    </label>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="small text-muted mb-2">One total for the style · color — sewn pieces have no size label yet; sizes are entered again at washing / finishing. Defect = Inspected − Output (fills itself). Defect pieces stay in the line as rework until they pass — enter them as output in a later hour. Output 0 is saved and shows as 0 on the reports; leave Inspected and Output empty to save only the line plan. Tick <strong>Layout</strong> when the line was being laid out this hour: it shows <em>Layout Running</em> and the hour is left out of target / efficiency (output can still be entered).</p>
                    <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Remarks" value="{{ $mine ? old('remarks') : '' }}">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm ui-act ui-act-cancel" data-dismiss="modal" title="Cancel"><i class="fa-solid fa-ban"></i> Cancel</button>
                    <button type="submit" name="add_another" value="1" class="btn btn-sm ui-act ui-act-save" title="Save & Next Hour"><i class="fa-solid fa-floppy-disk"></i> Save &amp; Next Hour</button>
                    <button type="submit" class="btn btn-sm ui-act ui-act-save" title="Save"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
</div>
@push('js')
<script>
// Inside the page wrapper the modal sits under the left sidebar; as a child of <body> it covers the whole screen.
$('#sewHourlyModal').appendTo('body');
(function () {
    // Plan: this line's saved plan of the day, else defaults (Bulletin → style SMV → line figures).
    const plans = @json($plans);
    const defaults = @json($defaults);
    // No plan for the day yet: the last one of this line · style, else of this style on another line (see SewingController::lastPlans).
    const lastLine = @json($lastLinePlans ?? []);
    const lastStyle = @json($lastStylePlans ?? []);
    const keepOld = @json($mine);
    const po = document.getElementById('sewHourlyPo');
    const line = document.getElementById('sewHourlyLine');
    const note = document.getElementById('sewHourlyNote');
    const field = k => document.querySelector('#sewHourlyForm [data-plan="' + k + '"]');

    // Totals of the picked style · color, and Defect = Inspected − Output.
    const poTotals = @json($poTotals);
    const inspected = document.getElementById('sewHourlyInspected');
    const output = document.getElementById('sewHourlyOutput');
    const defect = document.getElementById('sewHourlyDefect');
    function showTotals() {
        const t = poTotals[po.value];
        document.getElementById('sewHourlyInfo').innerHTML = t
            ? 'In the line (WIP): <strong>' + t.wip + '</strong> · Given to lines: ' + t.input + ' · Sewn so far: ' + t.pass + ' · Order: ' + t.ordered
            : '<span class="text-muted">Pick a style · color.</span>';
    }
    function calcDefect() {
        const i = inspected.value === '' ? null : parseInt(inspected.value, 10), o = parseInt(output.value || 0, 10);
        defect.value = i === null ? '' : (Math.max(0, i - o) || '');
        output.classList.toggle('is-invalid', i !== null && o > i);
    }
    inspected.addEventListener('input', calcDefect);
    output.addEventListener('input', calcDefect);
    // Another style · color picked: start its figures empty (the old ones were for the other one).
    $(po).on('change', function () { inspected.value = ''; output.value = ''; showTotals(); calcDefect(); });
    showTotals(); calcDefect();

    function calc() {
        const mp = ['operators', 'helpers', 'iron_man'].reduce((s, k) => s + parseInt(field(k).value || 0, 10), 0);
        const hrs = parseFloat(field('working_hours').value || 0);
        document.getElementById('sewHourlyCalc').textContent = mp + ' / ' + (hrs > 0 ? Math.round(parseInt(field('target').value || 0, 10) / hrs) : 0);
    }
    function fill(first) {
        if (first && keepOld) { calc(); return; }
        const key = line.value + '|' + po.value;
        const base = (defaults[po.value] || {})[line.value];
        let plan, from;
        // Target / hours / SMV of 0 in an old plan mean "not given": the Bulletin / line figure stays.
        const given = (last, k) => parseFloat(last[k] || 0) > 0 ? last[k] : (base || {})[k];
        if (plans[key]) { plan = plans[key]; from = 'Line plan saved for this day — changing it updates the plan.'; }
        else if (lastLine[key]) {
            const l = lastLine[key];
            plan = Object.assign({}, l, { target: given(l, 'target'), working_hours: given(l, 'working_hours'), smv: given(l, 'smv') });
            from = 'From the last plan of this line · style (' + l.date + ') — check and change if needed.';
        }
        else if (lastStyle[po.value]) {
            // Style figures from its last plan on another line; people from this line's set-up.
            const s = lastStyle[po.value];
            plan = Object.assign({}, base || {}, { target: given(s, 'target'), working_hours: given(s, 'working_hours'), smv: given(s, 'smv') });
            from = 'Target, hours, SMV from this style\'s last plan (' + s.date + ', another line); people from the line — check and change if needed.';
        }
        else { plan = base; from = plan ? 'Line plan from the Bulletin / line — check and change if needed.' : ''; }
        note.textContent = from;
        if (plan) { ['target', 'working_hours', 'smv', 'operators', 'helpers', 'iron_man'].forEach(k => field(k).value = plan[k] ?? 0); }
        tickLayout();
        calc();
    }
    // Layout: ticked when this line's saved plan of the day already has the chosen hour as layout.
    const hourSelect = document.getElementById('sewHourlyHour');
    function tickLayout() {
        const saved = (plans[line.value + '|' + po.value] || {}).layout_hours || [];
        document.getElementById('sewHourlyLayout').checked = saved.map(Number).includes(parseInt(hourSelect.value, 10));
    }
    hourSelect.addEventListener('change', tickLayout);
    document.getElementById('sewHourlyForm').addEventListener('input', e => { if (e.target.matches('[data-plan]')) calc(); });
    $(po).on('change', () => fill(false));
    $(line).on('change', () => fill(false));
    fill(true);
    window.sewHourlyFill = () => fill(false);
})();
</script>
@endpush
