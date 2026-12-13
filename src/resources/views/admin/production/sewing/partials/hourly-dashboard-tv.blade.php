{{--
    TV layout of the Hourly Sewing Production Dashboard (shown only in full screen; built for a
    55" TV at 1920 × 1080): the line blocks side by side, read-only, same figures as the sheet.
    props: $blocks, $date
--}}
@php
    $num = fn ($v) => $v === null ? '' : number_format($v);
    $sign = fn ($v) => $v === null ? '' : ($v > 0 ? '+' : '') . number_format($v);
    $plain = fn ($v) => $v === null ? '' : (string) $v;
    $plainSign = fn ($v) => $v === null ? '' : ($v > 0 ? '+' : '') . $v;
    $gapClass = fn ($v) => $v === null ? '' : ($v < 0 ? 'tv-neg' : 'tv-pos');
    $nowSlot = $date->isToday() ? (int) now()->format('G') : null;
@endphp
<div class="hb-tv" style="--tv-cols: {{ max(1, min(3, count($blocks))) }}">
    @forelse($blocks as $b)
        @php
            $ach = $b['achievement'];
            $achClass = $ach === null ? '' : ($ach >= 100 ? 'tv-ach-good' : ($ach >= 80 ? 'tv-ach-mid' : 'tv-ach-bad'));
            $notes = collect($b['hours'])->filter(fn ($r) => filled($r['cells']['recovery'] ?? null) || filled($r['cells']['owner_due'] ?? null));
            $info = [
                'Buyer' => $b['buyer'], 'Style' => $b['style'],
                'Color' => $b['color'], 'Order Qty' => $num($b['order_qty']),
                'Product' => $b['product'],
                'PO' => trim(($b['po_no'] ?? '') . ($b['order_no'] ? ' · ' . $b['order_no'] : '')),
                'Operators' => $b['operators'] ? $b['operators'] . ($b['helpers'] ? ' + ' . $b['helpers'] . ' helper' : '') : null, 'Input date' => $b['input_date']?->format('d-M-y'),
                'Line Chief' => $b['line_chief'], 'Supervisor' => $b['supervisor'],
            ];
        @endphp
        <section class="tv-panel">
            <header class="tv-head">
                <div class="tv-line">{{ $b['line']->code ?: $b['line']->name }}</div>
                <div class="tv-ach {{ $achClass }}" title="Target achievement">
                    <span class="tv-ach-label">Achievement</span>
                    <span class="tv-ach-value">{{ $ach !== null ? $ach . '%' : '—' }}</span>
                </div>
            </header>
            <dl class="tv-info">
                @foreach($info as $label => $value)
                    <div><dt>{{ $label }}</dt><dd title="{{ $value }}">{{ filled($value) ? $value : '—' }}</dd></div>
                @endforeach
            </dl>
            <table class="tv-table">
                <colgroup>
                    <col style="width:12%"><col style="width:10.5%"><col style="width:11%"><col style="width:11%"><col style="width:12.5%">
                    <col style="width:12.5%"><col style="width:12%"><col style="width:9%"><col style="width:9.5%">
                </colgroup>
                <thead>
                    <tr>
                        <th>Hour</th><th>Target</th><th>Output</th><th>Hour<br>gap</th><th>Cum.<br>target</th>
                        <th>Cum.<br>output</th><th>Cum.<br>gap</th><th>Lost<br>min</th><th>Eff.<br>%</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($b['hours'] as $h => $row)
                        <tr class="{{ $row['ot'] ? 'tv-ot' : '' }} {{ $row['ot'] && $row['output'] === null ? 'tv-idle' : '' }} {{ $nowSlot === $h ? 'tv-now' : '' }}">
                            <th class="tv-slot">{{ date('g', mktime($h, 0)) }}-{{ date('g', mktime($h + 1, 0)) }}@if($row['ot'])<small>OT</small>@endif</th>
                            <td>{{ $plain($row['target']) }}</td>
                            <td class="tv-out {{ $row['target'] !== null && $row['output'] !== null && $row['output'] < $row['target'] ? 'tv-neg' : '' }}">{{ $plain($row['output']) }}</td>
                            <td class="{{ $gapClass($row['gap']) }}">{{ $plainSign($row['gap']) }}</td>
                            <td class="tv-calc">{{ $plain($row['cum_target']) }}</td>
                            <td class="tv-calc">{{ $plain($row['cum_output']) }}</td>
                            <td class="tv-calc {{ $gapClass($row['cum_gap']) }}">{{ $plainSign($row['cum_gap']) }}</td>
                            <td>{{ $row['cells']['lost_min'] ?? '' }}</td>
                            <td>{{ filled($row['cells']['efficiency'] ?? null) ? $row['cells']['efficiency'] : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th>Total</th>
                        <td>{{ $plain($b['total_target']) }}</td>
                        <td>{{ $plain($b['total_output']) }}</td>
                        <td class="{{ $gapClass($b['total_gap']) }}">{{ $plainSign($b['total_gap']) }}</td>
                        <td colspan="5" class="tv-target">Target : <strong>{{ $plain($b['total_target']) ?: '—' }}</strong></td>
                    </tr>
                </tfoot>
            </table>
            @if($notes->isNotEmpty())
                <ul class="tv-notes">
                    @foreach($notes as $h => $row)
                        <li><strong>{{ date('g', mktime($h, 0)) }}-{{ date('g', mktime($h + 1, 0)) }}</strong>
                            {{ $row['cells']['recovery'] ?? '' }}@if(filled($row['cells']['owner_due'] ?? null)) <span class="tv-owner">· {{ $row['cells']['owner_due'] }}</span>@endif</li>
                    @endforeach
                </ul>
            @endif
        </section>
    @empty
        <p class="tv-empty">No active sewing line.</p>
    @endforelse
</div>
