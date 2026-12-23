{{--
    TV layout of the Hourly Sewing Production Dashboard (shown only in full screen; built for a
    55" TV at 1920 × 1080): the line blocks side by side, read-only, same figures as the sheet.
    props: $blocks, $date, $tvBlocks (one panel per line: a line's POs / colours added up)
--}}
@php
    $panels = $tvBlocks ?? $blocks;
    $num = fn ($v) => $v === null ? '' : number_format($v);
    $sign = fn ($v) => $v === null ? '' : ($v > 0 ? '+' : '') . number_format($v);
    $plain = fn ($v) => $v === null ? '' : (string) $v;
    $plainSign = fn ($v) => $v === null ? '' : ($v > 0 ? '+' : '') . $v;
    $gapClass = fn ($v) => $v === null ? '' : ($v < 0 ? 'tv-neg' : 'tv-pos');
    $nowSlot = $date->isToday() ? (int) now()->format('G') : null;
@endphp
<div class="hb-tv" style="--tv-cols: {{ max(1, min(3, count($panels))) }}">
    @forelse($panels as $b)
        @php
            $ach = $b['achievement'];
            // Badge colour follows the percent: ≥ 100 green · 80–99.9 light green · 50–79.9 amber · < 50 red.
            $achClass = match (true) {
                $ach === null => '',
                $ach >= 100 => 'tv-ach-good',
                $ach >= 80 => 'tv-ach-near',
                $ach >= 50 => 'tv-ach-mid',
                default => 'tv-ach-bad',
            };
            $notes = collect($b['hours'])->filter(fn ($r) => filled($r['cells']['recovery'] ?? null) || filled($r['cells']['owner_due'] ?? null));
            $dash = fn ($v) => filled($v) ? $v : '—';
            // Long text (several styles / colours on one line): smaller, wraps to two lines.
            $long = fn ($v) => mb_strlen((string) $v) > 16 ? 'tv-long' : '';
        @endphp
        {{-- data-floor: full screen shows one floor at a time (picked from the Full Screen menu). --}}
        <section class="tv-panel" data-floor="{{ $b['line']->floor }}">
            <header class="tv-head">
                <div class="tv-line">{{ $b['line']->code ?: $b['line']->name }}</div>
                <div class="tv-ach {{ $achClass }}" title="Target achievement">
                    <span class="tv-ach-label">Achievement</span>
                    <span class="tv-ach-value">{{ $ach !== null ? $ach . '%' : '—' }}</span>
                </div>
            </header>
            <div class="tv-info">
                <div class="tv-info-top">
                    <div class="tv-buyer" title="Buyer: {{ $b['buyer'] }}">{{ $dash($b['buyer']) }}</div>
                    <div class="tv-po" title="PO {{ $b['po_no'] }} · {{ $b['order_no'] }}">
                        <span class="tv-k">PO</span><strong>{{ $dash($b['po_no']) }}</strong>@if($b['order_no'])<em>{{ $b['order_no'] }}</em>@endif
                    </div>
                </div>
                <div class="tv-specs">
                    <div><span class="tv-k">Style</span><strong class="{{ $long($b['style']) }}" title="{{ $b['style'] }}">@if(filled($b['style'])){!! collect(explode(',', $b['style']))->map(fn ($st) => trim($st))->unique()->map(fn ($st) => e($st) . (in_array($st, $b['layout_now'] ?? [], true) ? ' <small class="tv-style-layout">(Layout)</small>' : ''))->implode(', ') !!}@else{{ $dash($b['style']) }}@endif</strong></div>
                    <div><span class="tv-k">Color</span><strong class="{{ $long($b['color']) }}" title="{{ $b['color'] }}">{{ $dash($b['color']) }}</strong></div>
                    <div><span class="tv-k">Order Qty</span><strong>{{ $num($b['order_qty']) ?: '—' }}</strong></div>
                    <div><span class="tv-k">Product</span><strong class="{{ $long($b['product']) }}" title="{{ $b['product'] }}">{{ $dash($b['product']) }}</strong></div>
                    <div><span class="tv-k">Operators</span><strong>{{ $b['operators'] ?: '—' }}@if($b['helpers'])<small> + {{ $b['helpers'] }} helper</small>@endif</strong></div>
                    <div><span class="tv-k">Input Date</span><strong>{{ $b['input_date']?->format('d-M-y') ?? '—' }}</strong></div>
                    <div class="tv-span-2"><span class="tv-k">Line Chief</span><strong title="{{ $b['line_chief'] }}">{{ $dash($b['line_chief']) }}</strong></div>
                    <div class="tv-span-1"><span class="tv-k">Supervisor</span><strong title="{{ $b['supervisor'] }}">{{ $dash($b['supervisor']) }}</strong></div>
                </div>
            </div>
            <table class="tv-table">
                <colgroup>
                    <col style="width:14%"><col style="width:13%"><col style="width:14%"><col style="width:14%">
                    <col style="width:15%"><col style="width:15%"><col style="width:15%">
                </colgroup>
                <thead>
                    <tr>
                        <th>Hour</th><th>Target</th><th>Output</th><th>Hour<br>gap</th><th>Cum.<br>target</th>
                        <th>Cum.<br>output</th><th>Cum.<br>gap</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($b['hours'] as $h => $row)
                        <tr class="{{ $row['ot'] ? 'tv-ot' : '' }} {{ $row['ot'] && $row['output'] === null ? 'tv-idle' : '' }} {{ $nowSlot === $h ? 'tv-now' : '' }}">
                            <th class="tv-slot">{{ date('g', mktime($h, 0)) }}-{{ date('g', mktime($h + 1, 0)) }}@if($row['ot'])<small>OT</small>@endif</th>
                            <td>{{ $plain($row['target']) }}</td>
                            <td class="tv-out {{ $row['target'] !== null && $row['output'] !== null && $row['output'] < $row['target'] ? 'tv-neg' : '' }}">{{ $plain($row['output']) }}@if($row['layout'] ?? false)<span class="tv-layout" title="Layout Running{{ ($row['layout_styles'] ?? '') !== '' ? ': ' . $row['layout_styles'] : '' }}">Layout</span>@endif</td>
                            <td class="{{ $gapClass($row['gap']) }}">{{ $plainSign($row['gap']) }}</td>
                            <td class="tv-calc">{{ $plain($row['cum_target']) }}</td>
                            <td class="tv-calc">{{ $plain($row['cum_output']) }}</td>
                            <td class="tv-calc {{ $gapClass($row['cum_gap']) }}">{{ $plainSign($row['cum_gap']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th>Total</th>
                        <td>{{ $plain($b['total_target']) }}</td>
                        <td>{{ $plain($b['total_output']) }}</td>
                        <td class="{{ $gapClass($b['total_gap']) }}">{{ $plainSign($b['total_gap']) }}</td>
                        <td colspan="3" class="tv-target">Target : <strong>{{ $plain($b['total_target']) ?: '—' }}</strong></td>
                    </tr>
                </tfoot>
            </table>
            {{-- Fills the rest of the panel, so the three panels end at the same height. --}}
            <div class="tv-notes-box">
            @php $lineNote = filled($b['line_recovery']) || filled($b['line_owner_due']); @endphp
            @if($notes->isNotEmpty() || $lineNote)
                <table class="tv-notes">
                    <colgroup><col style="width:13%"><col style="width:57%"><col style="width:30%"></colgroup>
                    <thead><tr><th>Hour</th><th>Recovery action</th><th>Owner / due</th></tr></thead>
                    <tbody>
                        @if($lineNote)
                            {{-- The line's standing action from Line Setup --}}
                            <tr class="tv-note-line">
                                <td class="tv-note-hour">Line</td>
                                <td title="{{ $b['line_recovery'] }}">{{ $b['line_recovery'] ?: '—' }}</td>
                                <td class="tv-note-owner" title="{{ $b['line_owner_due'] }}">{{ $b['line_owner_due'] ?: '—' }}</td>
                            </tr>
                        @endif
                        @foreach($notes as $h => $row)
                            <tr>
                                <td class="tv-note-hour">{{ date('g', mktime($h, 0)) }}-{{ date('g', mktime($h + 1, 0)) }}</td>
                                <td title="{{ $row['cells']['recovery'] ?? '' }}">{{ filled($row['cells']['recovery'] ?? null) ? $row['cells']['recovery'] : '—' }}</td>
                                <td class="tv-note-owner" title="{{ $row['cells']['owner_due'] ?? '' }}">{{ filled($row['cells']['owner_due'] ?? null) ? $row['cells']['owner_due'] : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
            </div>
        </section>
    @empty
        <p class="tv-empty">No active sewing line.</p>
    @endforelse
</div>
