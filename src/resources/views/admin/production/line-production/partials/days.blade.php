{{-- Day-wise figures of a date range. props: rows (lines), days (date => line id => figures), dayTotals, total --}}
@php
    $levels = \ME\MerchandisingSfl\Services\LineProduction::LEVELS;
    $cell = function (?array $f) use ($levels) {
        if (! $f || ($f['target'] === null && $f['output'] === null)) {
            return ['', '<span class="text-muted">—</span>'];
        }
        $cls = $f['level'] ? 'lp-zone-' . $levels[$f['level']][1] : '';
        $html = '<span class="lp-p">' . ($f['pct'] === null ? '' : $f['pct'] . '%') . '</span><span class="lp-q">' . number_format((int) $f['output']) . ' / ' . number_format((int) $f['target']) . '</span>';

        return [$cls, $html];
    };
    $lineRows = collect($rows)->reject(fn ($r) => $r['idle'])->values();
@endphp
@if(count($days) && $lineRows->isNotEmpty())
    <div class="lp-days-wrap">
        <div class="lp-days-title">Day-wise <small class="text-muted">(Achv % · Achievement / Target)</small></div>
        <div class="table-responsive">
            <table class="lp-days">
                <thead>
                    <tr><th>Date</th>@foreach($lineRows as $r)<th>{{ $r['line']->code ?: $r['line']->name }}</th>@endforeach<th>Total</th></tr>
                </thead>
                <tbody>
                    @foreach($days as $day => $byLine)
                        <tr>
                            <th>{{ \Carbon\Carbon::parse($day)->format('d M, D') }}</th>
                            @foreach($lineRows as $r)
                                @php [$cls, $html] = $cell($byLine[$r['line']->id] ?? null); @endphp
                                <td class="{{ $cls }}">{!! $html !!}</td>
                            @endforeach
                            @php [$cls, $html] = $cell($dayTotals[$day] ?? null); @endphp
                            <td class="{{ $cls }}">{!! $html !!}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th>Total</th>
                        @foreach($lineRows as $r)
                            @php [$cls, $html] = $cell($r); @endphp
                            <td class="{{ $cls }}">{!! $html !!}</td>
                        @endforeach
                        @php [$cls, $html] = $cell($total); @endphp
                        <td class="{{ $cls }}">{!! $html !!}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
@endif
