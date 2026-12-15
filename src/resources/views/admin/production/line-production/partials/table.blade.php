{{-- props: rows, total, fromDate, toDate, oneDay, from, to, hourOptions, canEdit --}}
@php
    $levels = \ME\MerchandisingSfl\Services\LineProduction::LEVELS;
    $canType = $canEdit && $oneDay;
    $hourText = ($hourOptions[0][$from] ?? $from) . ' to ' . ($hourOptions[1][$to] ?? $to);
    $num = fn ($v) => $v === null ? '' : number_format($v);
@endphp
<div class="lp-meta">
    <span>Date: {{ $fromDate->format('d M Y') }}@unless($oneDay) to {{ $toDate->format('d M Y') }} <small>({{ $fromDate->diffInDays($toDate) + 1 }} days)</small>@endunless</span>
    <span>Hour: {{ $hourText }}@unless($oneDay) <small>(each day)</small>@endunless</span>
</div>
<table class="lp-table">
    <colgroup>
        <col style="width:8%"><col style="width:13%"><col class="lp-col-photo" style="width:9%"><col style="width:13%"><col class="lp-col-photo" style="width:9%">
        <col style="width:7%"><col style="width:8%"><col style="width:7%"><col style="width:9%"><col style="width:8%"><col style="width:9%">
    </colgroup>
    <thead>
        <tr>
            <th>Line No.</th><th>Line Chief</th><th>Photo</th><th>Supervisor</th><th>Photo</th>
            <th>Target</th><th>Achievement</th><th>Achv-%</th><th>Performance</th><th>Performance Zone</th><th>Remarks</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $r)
            @php $lv = $r['level'] ? $levels[$r['level']] : null; @endphp
            <tr class="{{ $r['idle'] ? 'lp-idle' : '' }}">
                <th class="lp-line">{{ $r['line']->code ?: $r['line']->name }}@if(! $oneDay && $r['days'])<small>{{ $r['days'] }} day{{ $r['days'] > 1 ? 's' : '' }}</small>@endif</th>
                @foreach(['chief', 'supervisor'] as $role)
                    @php $p = $r[$role]; @endphp
                    <td class="lp-name">{{ $p['name'] ?? '' }}@if(! empty($p['code']))<small>{{ $p['code'] }}</small>@endif</td>
                    <td class="lp-photo">
                        @if(! empty($p['photo']))
                            <img src="{{ $p['photo'] }}" alt="{{ $p['name'] }}" loading="lazy">
                        @elseif(! empty($p['name']))
                            <span class="lp-nophoto"><i class="fa-solid fa-user"></i></span>
                        @endif
                    </td>
                @endforeach
                <td class="lp-num">{{ $num($r['target']) }}</td>
                <td class="lp-num">{{ $num($r['output']) }}</td>
                <td class="lp-num">{{ $r['pct'] === null ? '' : $r['pct'] . '%' }}</td>
                <td class="lp-perf">{{ $lv[0] ?? ($r['idle'] ? 'No production' : '') }}</td>
                <td class="lp-zone {{ $lv ? 'lp-zone-' . $lv[1] : '' }}">{{ $lv ? strtoupper($lv[2]) : '' }}</td>
                <td class="lp-remarks">
                    @php $typed = $r['remarks']; @endphp
                    @if($canType)
                        <textarea name="remarks[{{ $r['line']->id }}]" rows="2" maxlength="255" class="lp-input">{{ old('remarks.' . $r['line']->id, reset($typed) ?: '') }}</textarea>
                        <span class="lp-remarks-text">{{ reset($typed) ?: '' }}</span>
                    @elseif($oneDay)
                        {{ reset($typed) ?: '' }}
                    @else
                        @foreach($typed as $day => $text)<div class="lp-remark-day"><b>{{ \Carbon\Carbon::parse($day)->format('d M') }}:</b> {{ $text }}</div>@endforeach
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="11" class="text-center text-muted py-4">No active sewing line.</td></tr>
        @endforelse
    </tbody>
    @if(count($rows))
        @php $tl = $total['level'] ? $levels[$total['level']] : null; @endphp
        <tfoot>
            <tr>
                <th colspan="5" class="text-right">Total</th>
                <td class="lp-num">{{ $num($total['target']) }}</td>
                <td class="lp-num">{{ $num($total['output']) }}</td>
                <td class="lp-num">{{ $total['pct'] === null ? '' : $total['pct'] . '%' }}</td>
                <td class="lp-perf">{{ $tl[0] ?? '' }}</td>
                <td class="lp-zone {{ $tl ? 'lp-zone-' . $tl[1] : '' }}">{{ $tl ? strtoupper($tl[2]) : '' }}</td>
                <td></td>
            </tr>
        </tfoot>
    @endif
</table>
