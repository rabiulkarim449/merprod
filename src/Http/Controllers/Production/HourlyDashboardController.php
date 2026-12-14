<?php

namespace ME\MerchandisingSfl\Http\Controllers\Production;

use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use ME\MerchandisingSfl\Http\Controllers\Controller;
use ME\MerchandisingSfl\Models\ReportInput;
use ME\MerchandisingSfl\Services\HourlySewingDashboard;
use ME\MerchandisingSfl\Support\Lookups;

/**
 * Hourly Sewing Production Dashboard — the factory's Excel board, one block per line × PO.
 * Figures come from the Sewing board (SewingBoard), Line Chief / Supervisor / the line's Recovery
 * Action from Line Setup; Lost time, Efficiency %, Recovery action and Owner / due per hour are typed
 * here (msfl_report_inputs).
 */
class HourlyDashboardController extends Controller
{
    public function __construct(private readonly HourlySewingDashboard $dashboard)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize('msfl_prod_entry.list');

        $data = $this->data($request);

        return view('merchandising-sfl::admin.production.sewing.hourly-dashboard', $data + [
            // Full screen (TV): one panel per line, its POs / colours added up.
            'tvBlocks' => $this->dashboard->tvBlocks($data['blocks'], $data['slots']),
            'lines' => Lookups::lines(),
            'canEdit' => (bool) $request->user()?->can('msfl_prod_entry.add'),
        ]);
    }

    public function print(Request $request): View
    {
        $this->authorize('msfl_prod_entry.list');

        return view('merchandising-sfl::admin.production.sewing.hourly-dashboard-print', $this->data($request) + ['canEdit' => false]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->authorize('msfl_prod_entry.add');
        $date = $this->date($request);
        [$errors, $clean] = $this->dashboard->clean($date, (array) $request->input('hours', []));
        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        $stored = ReportInput::forRows(HourlySewingDashboard::REPORT, array_keys($clean));
        $n = 0;
        DB::transaction(function () use ($clean, $stored, &$n) {
            foreach ($clean as $rowKey => $fields) {
                foreach ($fields as $field => $value) {
                    if ((string) ($stored[$rowKey][$field] ?? '') === $value) {
                        continue; // unchanged
                    }
                    ReportInput::put(HourlySewingDashboard::REPORT, $rowKey, $field, $value);
                    $n++;
                }
            }
        });

        return redirect()->route('msfl.production.hourly-board.index', array_filter(['date' => $date->toDateString(), 'line_id' => $request->input('line_id')]))
            ->with('success', $n ? "Saved {$n} cell(s)." : 'Nothing changed.');
    }

    private function data(Request $request): array
    {
        return $this->dashboard->build($this->date($request), $request->integer('line_id') ?: null);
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
