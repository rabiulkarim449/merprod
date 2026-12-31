@extends(adminTheme() . 'layouts.app')

@section('title')
    <title>{{ websiteTitle('Sewing — Daily Production') }}</title>
@endsection

@section('contents')
<div class="flex-grow-1 msfl-module">
    @include('merchandising-sfl::admin.partials.alerts')
    @include('merchandising-sfl::admin.partials.ui-kit')

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
            <h4 class="mb-0">Sewing — Daily Production <small class="text-muted">{{ $date->format('d M Y') }}</small></h4>
            <div>
                {{-- Input pair (blue), then output pair (red): each form next to its list. --}}
                @can('msfl_prod_entry.add')
                    <button type="button" class="btn btn-sm ui-act ui-act-line-input" data-sew-modal="input" title="Line Input"><i class="fa-solid fa-arrow-right-to-bracket"></i> Line Input</button>
                @endcan
                <a href="{{ route('msfl.production.sewing.inputs', array_filter(['line_id' => request('line_id')])) }}" class="btn btn-sm ui-act ui-act-line-input" title="Input Entries — edit / delete a line input"><i class="fa-solid fa-list-check"></i> Input Entries</a>
                @can('msfl_prod_entry.add')
                    <button type="button" class="btn btn-sm ui-act ui-act-hourly-output" data-sew-modal="hourly" title="Hourly Output"><i class="fa-solid fa-clock"></i> Hourly Output</button>
                @endcan
                <a href="{{ route('msfl.production.sewing.entries', ['from' => $date->toDateString(), 'to' => $date->toDateString()]) }}" class="btn btn-sm ui-act ui-act-hourly-output" title="Output Entries — hourly output"><i class="fa-solid fa-list"></i> Output Entries</a>
                @can('msfl_transfer_challan.add')
                    <a href="{{ route('msfl.production.transfer-challans.create', ['transfer' => 'cutting_sewing', 'date' => $date->toDateString(), 'line_id' => request('line_id')]) }}" class="btn btn-sm ui-act ui-act-nav" title="Transfer Challan"><i class="fa-solid fa-truck-ramp-box"></i> Challan</a>
                @endcan
                <a href="{{ route('msfl.production.hourly-report.index', request()->only('date', 'line_id')) }}" class="btn btn-sm ui-act ui-act-report" title="Hourly Report"><i class="fa-solid fa-chart-column"></i> Hourly Report</a>
                <a href="{{ route('msfl.production.sewing.print', request()->only('date', 'line_id')) }}" target="_blank" class="btn btn-sm ui-act ui-act-print" title="Print"><i class="fa-solid fa-print"></i> Print</a>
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
                    <a href="{{ route('msfl.production.sewing.index') }}" class="btn btn-sm ui-act ui-act-reset" title="Reset"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                </div>
            </form>

            <div class="table-responsive sew-board-wrap">
                @include('merchandising-sfl::admin.production.sewing.partials.board-table', ['board' => $board, 'slots' => $slots, 'breakHour' => $breakHour])
            </div>
            <p class="small text-muted mb-0">
                Hourly cell: output. Red cell = below the hourly target. DHU = defect ÷ inspected × 100 (inspected = output + defect) ·
                Work Min = manpower × hours × 60 · Prod Min = output × SMV · Efficiency = Prod Min ÷ Work Min.
                Balance = style · color total cut − sewn so far on all lines.
            </p>
        </div>
    </div>
</div>

@push('css')
<style>
    .sew-board { font-size: 11px; white-space: nowrap; }
    .sew-board thead th { background: #6b7280; color: #fff; font-size: 10px; text-transform: uppercase; text-align: center; vertical-align: middle; }
    .sew-board td { vertical-align: middle; }
    .sew-board .sew-plan { background: #fef9e7; }
    /* Plan columns (SMV, Operator, Helper): light yellow like their cells, dark text so they read on any theme. */
    .sew-board thead th.sew-plan { background: #fde68a !important; color: #374151 !important; }
    .sew-board .sew-break { background: #fdecec; color: #dc3545; }
    .sew-board .sew-low strong { color: #dc3545; }
    .sew-board tfoot td { font-weight: 700; background: #eef2ff; }
    /* SL … Line Input stay put while the rest scrolls sideways (left offsets set by the script below). */
    /* Separate borders (one line per edge): with collapsed borders Chrome paints the scrolled cells' borders over the frozen ones. */
    .sew-board-wrap .sew-board { border-collapse: separate; border-spacing: 0; border-width: 1px 0 0 1px; }
    .sew-board-wrap .sew-board > * > tr > * { border-width: 0 1px 1px 0; }
    .sew-board .sew-freeze { position: sticky; z-index: 2; }
    .sew-board thead th.sew-freeze { z-index: 3; }
</style>
@endpush

@push('js')
<script>
// Freeze the board's columns SL … Line Input (the first 9): each cell that starts and ends inside them
// gets position: sticky and a left offset = the width of the columns before it. Re-measured on resize.
(function () {
    const FROZEN = 9;
    function solid() {
        for (let i = 0; i < arguments.length; i++) {
            const c = getComputedStyle(arguments[i]).backgroundColor;
            if (c && c !== 'transparent' && !/rgba\(.*,\s*0\)$/.test(c)) return c;
        }
        return '#fff';
    }
    function freeze() {
        const table = document.querySelector('.sew-board-wrap .sew-board');
        if (!table) return;
        const head = table.tHead && table.tHead.rows[0];
        if (!head || head.cells.length < FROZEN) return;
        table.querySelectorAll('.sew-freeze').forEach(function (c) { c.classList.remove('sew-freeze', 'sew-freeze-last'); c.style.left = ''; c.style.backgroundColor = ''; c.style.boxShadow = ''; });
        const left = [0];
        // Each column's own left edge in the table (exact with collapsed borders), so no gap shows between frozen cells.
        const base = head.cells[0].getBoundingClientRect().left;
        for (let i = 1; i < FROZEN; i++) left.push(Math.floor(head.cells[i].getBoundingClientRect().left - base));
        Array.prototype.forEach.call(table.rows, function (row) {
            let col = 0;
            Array.prototype.forEach.call(row.cells, function (cell) {
                const span = cell.colSpan || 1;
                if (col + span <= FROZEN) {
                    cell.style.backgroundColor = '';
                    cell.classList.add('sew-freeze');
                    // Opaque, in the colour the theme gives the cell (or its row / table), so scrolled cells hide under it.
                    cell.style.backgroundColor = solid(cell, row, table);
                    // Fill the sub-pixel seam to the next frozen cell; the last one gets the dividing line instead.
                    cell.style.boxShadow = col + span === FROZEN ? 'inset -2px 0 0 #9ca3af' : '2px 0 0 ' + cell.style.backgroundColor;
                    cell.style.left = left[col] + 'px';
                    if (col + span === FROZEN) cell.classList.add('sew-freeze-last');
                }
                col += span;
            });
        });
    }
    window.addEventListener('load', freeze);
    let t; window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(freeze, 150); });
})();
</script>
@endpush

@can('msfl_prod_entry.add')
    @include('merchandising-sfl::admin.production.sewing.partials.input-modal')
    @include('merchandising-sfl::admin.production.sewing.partials.hourly-modal')
    @push('js')
    <script>
    $(function () {
        const modals = { input: { el: '#sewInputModal', p: 'sewInput' }, hourly: { el: '#sewHourlyModal', p: 'sewHourly' } };

        // Open a modal, optionally for one line / style (row buttons).
        function open(kind, line, po) {
            const m = modals[kind];
            if (line) $('#' + m.p + 'Line').val(String(line)).trigger('change');
            if (po) $('#' + m.p + 'Po').val(String(po)).trigger('change');
            $(m.el).modal('show');
        }
        $(document).on('click', '[data-sew-modal]', function () { open(this.dataset.sewModal, this.dataset.line, this.dataset.po); });

        // The plans and balances on the page are for the board's date: a new date reloads it with the modal open.
        Object.keys(modals).forEach(function (kind) {
            const p = modals[kind].p;
            $('#' + p + 'Date').on('change', function () {
                const url = new URL(window.location.href);
                url.searchParams.set('date', this.value);
                url.searchParams.set('modal', kind);
                ['Line', 'Po'].forEach(f => { const v = $('#' + p + f).val(); v ? url.searchParams.set(f === 'Line' ? 'line' : 'po', v) : url.searchParams.delete(f === 'Line' ? 'line' : 'po'); });
                window.location = url.toString();
            });
        });

        // Reopen after a failed save, or when asked in the URL (?modal=hourly&line=..&po=..).
        const failed = @json(old('_modal'));
        const asked = new URLSearchParams(window.location.search);
        if (failed && modals[failed]) { $(modals[failed].el).modal('show'); }
        else if (modals[asked.get('modal')]) { open(asked.get('modal'), asked.get('line'), asked.get('po')); }
    });
    </script>
    @endpush
@endcan

@include('merchandising-sfl::admin.partials.select2-init')
@endsection
