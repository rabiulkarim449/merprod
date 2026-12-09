{{-- Daily Production report mail (Services/DailyProductionMail): stage totals on top, then the report table. --}}
<!doctype html>
<html><head><meta charset="utf-8">
<style>
    table.report-table { width: 100%; border-collapse: collapse; }
    table.report-table th, table.report-table td { border: 1px solid #555; padding: 3px 5px; font-size: 11px; color: #000; }
    table.report-table thead th { background: #e9ecef; } .text-right { text-align: right; } .text-center { text-align: center; } .text-muted { color: #666; }
    tfoot td { font-weight: 700; background: #f3f4f6; }
</style>
</head>
<body style="font-family:Arial,Helvetica,sans-serif;color:#222;margin:0;padding:16px;background:#fff;">
    <div style="text-align:center;border-bottom:2px solid #1a3c8c;padding-bottom:6px;margin-bottom:10px;">
        <div style="font-size:18px;font-weight:bold;">{{ config('merchandising-sfl.company.name') }}</div>
        <div style="font-size:15px;font-weight:bold;margin-top:4px;">Daily Production Report</div>
        <div style="font-size:13px;">{{ $date->format('d M Y') }}</div>
    </div>

    <table class="report-table" style="width:auto;margin-bottom:12px;">
        <thead><tr><th>Stage</th><th class="text-right">Input</th><th class="text-right">Pass</th><th class="text-right">Rework</th><th class="text-right">Reject</th></tr></thead>
        <tbody>
            @foreach($byStage as $stage => $t)
                <tr><td>{{ $stage }}</td><td class="text-right">{{ number_format($t['input']) }}</td><td class="text-right">{{ number_format($t['pass']) }}</td><td class="text-right">{{ number_format($t['rework']) }}</td><td class="text-right">{{ number_format($t['reject']) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    @include('merchandising-sfl::admin.reports.partials.table', ['result' => $result])

    <p style="font-size:12px;margin-top:14px;"><a href="{{ $url }}">Open the report in the system</a> · Sent {{ now()->format('d M Y h:i A') }}</p>
</body></html>
