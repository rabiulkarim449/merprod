<?php

namespace ME\MerchandisingSfl\Http\Controllers\Production;

use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use ME\MerchandisingSfl\Http\Controllers\Controller;
use ME\MerchandisingSfl\Models\Line;
use ME\MerchandisingSfl\Models\ReportInput;
use ME\MerchandisingSfl\Services\LineProduction;
use ME\MerchandisingSfl\Support\Lookups;

/**
 * Production → Line Wise Production: one row per line (Line Chief / Supervisor with photo, Target,
 * Achievement, Achv %, Performance, Zone, Remarks) for a date range (default today – today) and an
 * hour range; a range also shows the day-wise figures. Full screen for the floor monitor, print,
 * Remarks typed here (one day at a time), Performance / Zone limits in Settings.
 * Permissions: msfl_line_production.list / edit (Remarks) / settings.
 */
class LineProductionController extends Controller
{
    private const P = 'msfl_line_production.';

    public function __construct(private readonly LineProduction $report)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize(self::P . 'list');
        $user = $request->user();

        return view('merchandising-sfl::admin.production.line-production.index', $this->data($request) + [
            'lines' => Lookups::lines(),
            'canEdit' => (bool) $user?->can(self::P . 'edit'),
            'canSettings' => (bool) $user?->can(self::P . 'settings'),
        ]);
    }

    public function print(Request $request): View
    {
        $this->authorize(self::P . 'list');

        return view('merchandising-sfl::admin.production.line-production.print', $this->data($request) + ['canEdit' => false]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->authorize(self::P . 'edit');
        $request->validate(['remarks' => ['nullable', 'array'], 'remarks.*' => ['nullable', 'string', 'max:255']], [], ['remarks.*' => 'Remarks']);
        [$fromDate, $toDate] = $this->dates($request);
        if (! $fromDate->equalTo($toDate)) {
            return back()->with('error', 'Remarks are typed for one day — pick the same From and To date.');
        }
        $day = $fromDate->toDateString();
        $remarks = (array) $request->input('remarks', []);
        $valid = Line::query()->whereIn('id', array_map('intval', array_keys($remarks)) ?: [0])->pluck('id')->all();
        $keys = array_map(fn ($id) => LineProduction::rowKey($day, (int) $id), $valid);
        $stored = ReportInput::forRows(LineProduction::REPORT, $keys);

        $n = 0;
        DB::transaction(function () use ($valid, $remarks, $day, $stored, &$n) {
            foreach ($valid as $id) {
                $key = LineProduction::rowKey($day, (int) $id);
                $v = trim((string) ($remarks[$id] ?? ''));
                if ((string) ($stored[$key]['remarks'] ?? '') === $v) {
                    continue;
                }
                ReportInput::put(LineProduction::REPORT, $key, 'remarks', $v === '' ? null : $v);
                $n++;
            }
        });

        return redirect()->route('msfl.production.line-production.index', $this->query($request))
            ->with('success', $n ? "Saved {$n} remark(s)." : 'Nothing changed.');
    }

    public function settings(Request $request): RedirectResponse
    {
        $this->authorize(self::P . 'settings');
        $request->validate([
            'ok' => ['required', 'integer', 'min:1', 'max:500'],
            'not_ok' => ['required', 'integer', 'min:0', 'max:500', 'lte:ok'],
        ], ['not_ok.lte' => 'Not OK (Yellow) must start below (or at) OK (Green).']);
        $this->report->saveSettings($request->integer('ok'), $request->integer('not_ok'));

        return redirect()->route('msfl.production.line-production.index', $this->query($request))->with('success', 'Settings saved.');
    }

    private function data(Request $request): array
    {
        [$fromDate, $toDate] = $this->dates($request);
        [$from, $to] = $this->hours($request);

        return $this->report->build($fromDate, $toDate, $from, $to, $request->integer('line_id') ?: null) + [
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'oneDay' => $fromDate->equalTo($toDate),
            'from' => $from,
            'to' => $to,
            'hourOptions' => LineProduction::hourOptions(),
        ];
    }

    /** From / To hours: within the sewing day, From before To; default 8am – 5pm. */
    private function hours(Request $request): array
    {
        [$fromOpts, $toOpts] = LineProduction::hourOptions();
        [$from, $to] = LineProduction::defaultHours();
        $f = $request->integer('from', $from);
        $t = $request->integer('to', $to);
        if (! isset($fromOpts[$f]) || ! isset($toOpts[$t]) || $t <= $f) {
            return [$from, $to];
        }

        return [$f, $t];
    }

    private function query(Request $request): array
    {
        return array_filter($request->only(['from_date', 'to_date', 'line_id', 'from', 'to']), fn ($v) => filled($v));
    }

    /** From / To date: default today – today, never after today, at most LineProduction::MAX_DAYS days. */
    private function dates(Request $request): array
    {
        $to = $this->day($request->input('to_date', $request->input('from_date')));
        $from = $this->day($request->input('from_date', $to->toDateString()));
        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) >= LineProduction::MAX_DAYS) {
            $from = $to->copy()->subDays(LineProduction::MAX_DAYS - 1);
        }

        return [$from, $to];
    }

    private function day($value): Carbon
    {
        try {
            $date = filled($value) ? Carbon::parse($value)->startOfDay() : today();
        } catch (\Throwable) {
            $date = today();
        }

        return $date->greaterThan(today()) ? today() : $date;
    }
}
