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
use ME\MerchandisingSfl\Services\LinePerformance;
use ME\MerchandisingSfl\Support\Lookups;

/**
 * Production → Daily Line Wise Performance: one row per line (Line Chief / Supervisor with photo,
 * Target, Achievement, Achv %, Performance, Zone, Remarks) for a date and an hour range; full screen
 * for the floor monitor, print, Remarks typed here, Performance / Zone limits in Settings.
 * Permissions: msfl_line_performance.list / edit (Remarks) / settings.
 */
class LinePerformanceController extends Controller
{
    private const P = 'msfl_line_performance.';

    public function __construct(private readonly LinePerformance $report)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize(self::P . 'list');
        $user = $request->user();

        return view('merchandising-sfl::admin.production.line-performance.index', $this->data($request) + [
            'lines' => Lookups::lines(),
            'canEdit' => (bool) $user?->can(self::P . 'edit'),
            'canSettings' => (bool) $user?->can(self::P . 'settings'),
        ]);
    }

    public function print(Request $request): View
    {
        $this->authorize(self::P . 'list');

        return view('merchandising-sfl::admin.production.line-performance.print', $this->data($request) + ['canEdit' => false]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->authorize(self::P . 'edit');
        $request->validate(['remarks' => ['nullable', 'array'], 'remarks.*' => ['nullable', 'string', 'max:255']], [], ['remarks.*' => 'Remarks']);
        $day = $this->date($request)->toDateString();
        $remarks = (array) $request->input('remarks', []);
        $valid = Line::query()->whereIn('id', array_map('intval', array_keys($remarks)) ?: [0])->pluck('id')->all();
        $keys = array_map(fn ($id) => LinePerformance::rowKey($day, (int) $id), $valid);
        $stored = ReportInput::forRows(LinePerformance::REPORT, $keys);

        $n = 0;
        DB::transaction(function () use ($valid, $remarks, $day, $stored, &$n) {
            foreach ($valid as $id) {
                $key = LinePerformance::rowKey($day, (int) $id);
                $v = trim((string) ($remarks[$id] ?? ''));
                if ((string) ($stored[$key]['remarks'] ?? '') === $v) {
                    continue;
                }
                ReportInput::put(LinePerformance::REPORT, $key, 'remarks', $v === '' ? null : $v);
                $n++;
            }
        });

        return redirect()->route('msfl.production.line-performance.index', $this->query($request))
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

        return redirect()->route('msfl.production.line-performance.index', $this->query($request))->with('success', 'Settings saved.');
    }

    private function data(Request $request): array
    {
        $date = $this->date($request);
        [$from, $to] = $this->hours($request);

        return $this->report->build($date, $from, $to, $request->integer('line_id') ?: null) + [
            'date' => $date,
            'from' => $from,
            'to' => $to,
            'hourOptions' => LinePerformance::hourOptions(),
        ];
    }

    /** From / To hours: within the sewing day, From before To; default 8am – 5pm. */
    private function hours(Request $request): array
    {
        [$fromOpts, $toOpts] = LinePerformance::hourOptions();
        [$from, $to] = LinePerformance::defaultHours();
        $f = $request->integer('from', $from);
        $t = $request->integer('to', $to);
        if (! isset($fromOpts[$f]) || ! isset($toOpts[$t]) || $t <= $f) {
            return [$from, $to];
        }

        return [$f, $t];
    }

    private function query(Request $request): array
    {
        return array_filter($request->only(['date', 'line_id', 'from', 'to']), fn ($v) => filled($v));
    }

    private function date(Request $request): Carbon
    {
        try {
            $date = $request->filled('date') ? Carbon::parse($request->input('date'))->startOfDay() : today();
        } catch (\Throwable) {
            $date = today();
        }

        return $date->greaterThan(today()) ? today() : $date;
    }
}
