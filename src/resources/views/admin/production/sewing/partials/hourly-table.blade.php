{{--
    Daily Hourly Production Report table (screen and print). props: board (SewingBoard::rows), slots, breakHour, print (bool)
    Input Qty = all input to the line for that PO up to this day.
    Grand Total = the line's output for that PO up to this day (earlier days + today).
    Balance = Input Qty − Grand Total (still in the line).
    Three rows per line × PO: Output, Efficiency %, DHU % for every hour; grand total the same over all lines.
    Line, Man Power (Operator · Helper · Iron Man), Target Eff % and Hourly Target are one cell per line, over all
    its styles of the day; an hour is red when the line's output (all its colours) is below the line's hourly target.
--}}
@php
    $print = $print ?? false;
    $totals = $board['totals'];
    $rows = collect($board['rows'])->reject(fn ($r) => $r['idle'] ?? false)->values();
    // A line running two colours: one Line / Man Power cell over its rows (the same people, counted once).
    $lineRows = $rows->groupBy(fn ($r) => $r['line']->id);
    $people = fn ($g) => ['mp' => $g->max('manpower'), 'op' => $g->max('operators'), 'hp' => $g->max('helpers'), 'im' => $g->max('iron_man')];
    $split = fn ($x) => 'OP ' . $x['op'] . ' · HP ' . $x['hp'] . ' · IM ' . $x['im'];
    $pct = fn ($v) => $v ? rtrim(rtrim(number_format($v, 1), '0'), '.') . '%' : '';
    $num = fn ($v, $d = 3) => rtrim(rtrim(number_format((float) $v, $d), '0'), '.');
    $processes = ['Output', 'Efficiency', 'DHU'];
@endphp
<table class="{{ $print ? 'report-table' : 'table table-bordered table-sm align-middle' }} hr-table">
    <thead>
        <tr>
            <th rowspan="2">Line</th><th rowspan="2">Buyer</th><th rowspan="2">Style</th><th rowspan="2" class="text-right">Order Qty</th><th rowspan="2" class="text-right" title="Total input given to this line for this style · color, up to this day">Input Qty</th>
            <th rowspan="2" class="text-right">Man Power</th><th rowspan="2" class="text-right">SMV</th><th rowspan="2">Input Start Date</th>
            <th rowspan="2" class="text-right">Running Day</th><th rowspan="2" class="text-right">Target Eff %</th><th rowspan="2" class="text-right">Hourly Target</th>
            <th rowspan="2">Process</th>
            <th colspan="{{ count($slots) }}" class="text-center hr-hours">Hours</th>
            <th rowspan="2" class="text-right" title="This line's output for this style · color on this day">Day Total</th>
            <th rowspan="2" class="text-right" title="This line's output for this style · color up to this day (earlier days + today)">Grand Total</th>
            <th rowspan="2" class="text-right" title="Input Qty − Grand Total">Balance</th>
        </tr>
        <tr>
            @foreach($slots as $h => $slotLabel)
                <th class="text-center {{ $h === $breakHour ? 'sew-break' : 'hr-hours' }}">{{ $slotLabel }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $row)
            @php
                $po = $row['po'];
                $perHour = $row['working_hours'] > 0 ? (int) round($row['target'] / $row['working_hours']) : 0;
                $group = $lineRows[$row['line']->id];
                $firstOfLine = $loop->first || $rows[$loop->index - 1]['line']->id !== $row['line']->id;
                $lineSpan = 3 * $group->count();
                $lineFig = $board['lines'][$row['line']->id] ?? ['hourly_target' => $perHour, 'hours' => []];
            @endphp
            @foreach($processes as $p)
                <tr class="{{ $loop->last ? 'hr-last' : '' }}">
                    @if($loop->first)
                        @if($firstOfLine)<td rowspan="{{ $lineSpan }}" class="hr-line">{{ $row['line']->code }}</td>@endif
                        <td rowspan="3">{{ $po->order->buyer->name ?? '-' }}</td>
                        <td rowspan="3">{{ $po->style->style_no ?? '-' }}@if($po->color)<br><small>{{ $po->color->name }}</small>@endif</td>
                        <td rowspan="3" class="text-right">{{ number_format($po->po_qty) }}</td>
                        <td rowspan="3" class="text-right" title="Today: {{ number_format($row['today_input']) }}">{{ $row['input'] ? number_format($row['input']) : '-' }}</td>
                        @if($firstOfLine)
                            @php $pp = $people($group); @endphp
                            <td rowspan="{{ $lineSpan }}" class="text-center"><span class="hr-big">{{ $pp['mp'] }}</span><br><small class="text-nowrap" title="Operator · Helper · Iron Man">{{ $split($pp) }}</small></td>
                        @endif
                        <td rowspan="3" class="text-right">{{ $num($row['smv']) }}</td>
                        <td rowspan="3" class="text-nowrap">{{ $row['input_start']?->format('d-M-y') ?? '-' }}</td>
                        <td rowspan="3" class="text-right hr-big">{{ $row['running_day'] ?: '-' }}</td>
                        @if($firstOfLine)
                            <td rowspan="{{ $lineSpan }}" class="text-right">{{ $pct($group->max('target_eff')) ?: '-' }}</td>
                            <td rowspan="{{ $lineSpan }}" class="text-right hr-big" title="The line's hourly target (one team, whichever colour it sews)">{{ $lineFig['hourly_target'] ?: '-' }}</td>
                        @endif
                    @endif
                    <td class="hr-process hr-{{ strtolower($p) }}">{{ $p }}</td>
                    @foreach($slots as $h => $slotLabel)
                        @if($h === $breakHour)
                            <td class="sew-break"></td>
                            @continue
                        @endif
                        @php $cell = $row['hours'][$h] ?? null; $isLayout = in_array($h, $row['layout'] ?? [], true); @endphp
                        @if($p === 'Output')
                            <td class="text-center {{ ! $isLayout && ! in_array($h, $lineFig['layout'] ?? [], true) && $cell && $lineFig['hourly_target'] && ($lineFig['hours'][$h] ?? 0) < $lineFig['hourly_target'] ? 'sew-low' : '' }}">
                                @if($isLayout)
                                    @include('merchandising-sfl::admin.production.sewing.partials.layout-tag', ['small' => true])
                                    @if($cell)<br>{{ $cell['out'] }}@endif
                                @else
                                    {{ $cell ? $cell['out'] : '' }}
                                @endif
                            </td>
                        @elseif($p === 'Efficiency')
                            <td class="text-center hr-efficiency">{{ $isLayout ? '—' : ($cell ? $pct($row['hour_eff'][$h] ?? 0) ?: '0%' : '') }}</td>
                        @else
                            <td class="text-center">{{ $cell ? $pct($row['hour_dhu'][$h] ?? 0) ?: '0%' : '' }}</td>
                        @endif
                    @endforeach
                    <td class="text-right"><strong>{{ $p === 'Output' ? number_format($row['out']) : ($p === 'Efficiency' ? ($pct($row['efficiency']) ?: '0%') : ($pct($row['dhu']) ?: '0%')) }}</strong></td>
                    @if($loop->first)
                        <td rowspan="3" class="text-right hr-big" title="Earlier days: {{ number_format($row['previous']) }} + today: {{ number_format($row['out']) }}">{{ number_format($row['grand']) }}</td>
                        <td rowspan="3" class="text-right hr-big">{{ number_format($row['input_balance']) }}</td>
                    @endif
                </tr>
            @endforeach
        @empty
            <tr><td colspan="{{ 15 + count($slots) }}" class="text-center text-muted">No sewing production on this day.</td></tr>
        @endforelse
    </tbody>
    @if($rows->isNotEmpty())
        <tfoot>
            @foreach($processes as $p)
                <tr>
                    @if($loop->first)
                        <td rowspan="3" colspan="4" class="hr-big">Grand Total Output</td>
                        <td rowspan="3" class="text-right">{{ number_format($rows->sum('input')) }}</td>
                        <td rowspan="3" class="text-center"><span class="hr-big">{{ $totals['manpower'] }}</span><br><small class="text-nowrap" title="Operator · Helper · Iron Man">{{ $split(['op' => $totals['operators'], 'hp' => $totals['helpers'], 'im' => $totals['iron_man']]) }}</small></td>
                        <td rowspan="3" class="text-right">{{ $num($totals['smv'], 2) }}</td>
                        <td rowspan="3"></td><td rowspan="3"></td>
                        <td rowspan="3" class="text-right">{{ $pct($totals['target_eff']) ?: '-' }}</td>
                        <td rowspan="3" class="text-right hr-big">{{ number_format($totals['hourly_target']) }}</td>
                    @endif
                    <td class="hr-process hr-{{ strtolower($p) }}">{{ $p }}</td>
                    @foreach($slots as $h => $slotLabel)
                        @if($h === $breakHour)
                            <td class="sew-break"></td>
                            @continue
                        @endif
                        @php
                            $any = $rows->contains(fn ($r) => isset($r['hours'][$h]));
                            // Every line with entries this hour was laid out: no efficiency for it.
                            $allLayout = $any && $rows->filter(fn ($r) => isset($r['hours'][$h]))->every(fn ($r) => in_array($h, $r['layout'] ?? [], true));
                        @endphp
                        <td class="text-center">{{ ! $any ? '' : ($p === 'Output' ? number_format($totals['hours'][$h]) : ($p === 'Efficiency' && $allLayout ? '—' : ($pct($p === 'Efficiency' ? $totals['hour_eff'][$h] : $totals['hour_dhu'][$h]) ?: '0%'))) }}</td>
                    @endforeach
                    <td class="text-right">{{ $p === 'Output' ? number_format($totals['out']) : ($pct($p === 'Efficiency' ? $totals['efficiency'] : $totals['dhu']) ?: '0%') }}</td>
                    @if($loop->first)
                        <td rowspan="3" class="text-right hr-big">{{ number_format($rows->sum('grand')) }}</td>
                        <td rowspan="3" class="text-right hr-big">{{ number_format($rows->sum('input_balance')) }}</td>
                    @endif
                </tr>
            @endforeach
        </tfoot>
    @endif
</table>
