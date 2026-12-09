{{-- Sewing Hourly Production Report mail (Services/SewingHourlyMail): the mailed hour's figures on top, then the day's report up to now. --}}
@php
    $totals = $board['totals'];
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.') . '%';
@endphp
<!doctype html>
<html><head><meta charset="utf-8">
<style>
    table.report-table { width: 100%; border-collapse: collapse; }
    table.report-table th, table.report-table td { border: 1px solid #333; padding: 2px 3px; font-size: 11px; color: #000; }
    table.report-table thead th { background: #e9ecef; font-size: 10px; }
    .text-right { text-align: right; } .text-center { text-align: center; } .text-nowrap { white-space: nowrap; } .text-muted { color: #666; }
</style>
@include('merchandising-sfl::admin.production.sewing.partials.hourly-style')
</head>
<body style="font-family:Arial,Helvetica,sans-serif;color:#222;margin:0;padding:16px;background:#fff;">
    <div style="text-align:center;border-bottom:2px solid #1a3c8c;padding-bottom:6px;margin-bottom:10px;">
        <div style="font-size:18px;font-weight:bold;">{{ config('merchandising-sfl.company.name') }}</div>
        <div style="font-size:15px;font-weight:bold;margin-top:4px;">Daily Hourly Production Report — Sewing Floor</div>
        <div style="font-size:13px;">{{ $date->format('d M Y') }}</div>
    </div>

    <table style="border-collapse:collapse;margin-bottom:10px;font-size:13px;">
        <tr><td style="padding:2px 10px 2px 0;"><strong>Hour</strong></td><td>{{ $slotLabel }}@if($isOt) <strong style="color:#b45309;">(OT)</strong>@endif</td></tr>
        <tr><td style="padding:2px 10px 2px 0;"><strong>This hour</strong></td>
            <td>@if($hourHasOutput) output {{ number_format($totals['hours'][$slot] ?? 0) }} · efficiency {{ $pct($totals['hour_eff'][$slot] ?? 0) }} · DHU {{ $pct($totals['hour_dhu'][$slot] ?? 0) }}@else <span style="color:#b91c1c;">no output entered yet</span>@endif</td></tr>
        <tr><td style="padding:2px 10px 2px 0;"><strong>Day so far</strong></td>
            <td>output {{ number_format($totals['out']) }} · efficiency {{ $pct($totals['efficiency']) }} · DHU {{ $pct($totals['dhu']) }} · {{ $totals['lines'] }} line(s), {{ $totals['styles'] }} style(s)</td></tr>
    </table>

    @include('merchandising-sfl::admin.production.sewing.partials.hourly-table', ['print' => true, 'board' => $board, 'slots' => $slots, 'breakHour' => $breakHour])

    <p style="font-size:12px;margin-top:14px;"><a href="{{ $url }}">Open the report in the system</a> · Sent {{ now()->format('d M Y h:i A') }} · Hours from {{ \Carbon\Carbon::createFromTime(\ME\MerchandisingSfl\Services\SewingHourlyMail::otFrom())->format('g A') }} are OT.</p>
</body></html>
