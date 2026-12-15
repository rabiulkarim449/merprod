{{-- One operator's days (page and print): $rows, $total, $pctTxt, $zones; $print = plain print classes. --}}
@php $print = $print ?? false; @endphp
<div class="{{ $print ? '' : 'table-responsive' }}">
    <table class="{{ $print ? 'op-print' : 'table table-bordered table-sm align-middle op-table' }}">
        <thead>
            <tr>
                <th style="width:40px">#</th><th>Date</th><th>Line</th><th>Process Name</th>
                <th class="text-right">Target</th><th class="text-right">Production</th><th class="text-right">Alter</th><th class="text-right">Achv. %</th><th>Zone</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $i => $r)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td class="text-nowrap">{{ $r['date']->format('d-M-Y') }} <span class="{{ $print ? '' : 'text-muted small' }}">{{ $r['date']->format('D') }}</span></td>
                    <td>{{ $r['line'] ?? '—' }}</td>
                    <td>{{ $r['position'] ?? '—' }}</td>
                    <td class="text-right">{{ $r['target'] !== null ? number_format($r['target']) : '—' }}</td>
                    <td class="text-right"><strong>{{ number_format($r['output']) }}</strong></td>
                    <td class="text-right">{{ number_format($r['alter']) }}</td>
                    <td class="text-right"><strong class="op-z op-z-{{ $r['zone'] }}">{{ $pctTxt($r['pct']) }}</strong></td>
                    <td>
                        @if(! $r['zone'])<span class="{{ $print ? '' : 'text-muted' }}">no target</span>
                        @elseif($print)<span class="op-z op-z-{{ $r['zone'] }}">{{ $zones[$r['zone']] }}</span>
                        @else<span class="op-zone op-zone-{{ $r['zone'] }}">{{ $zones[$r['zone']] }}</span>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center {{ $print ? '' : 'text-muted' }}">No production for this operator in this period.</td></tr>
            @endforelse
        </tbody>
        @if($rows->isNotEmpty())
            <tfoot>
                <tr class="op-total">
                    <th colspan="4" class="text-right">Total ({{ $total['days'] }} {{ $total['days'] === 1 ? 'day' : 'days' }})</th>
                    <th class="text-right">{{ $total['target'] !== null ? number_format($total['target']) : '—' }}</th>
                    <th class="text-right">{{ number_format($total['output']) }}</th>
                    <th class="text-right">{{ number_format($total['alter']) }}</th>
                    <th class="text-right"><span class="op-z op-z-{{ $total['zone'] }}">{{ $pctTxt($total['pct']) }}</span></th>
                    <th>@if($total['zone'])<span class="op-z op-z-{{ $total['zone'] }}">{{ $zones[$total['zone']] }}</span>@endif</th>
                </tr>
            </tfoot>
        @endif
    </table>
</div>
