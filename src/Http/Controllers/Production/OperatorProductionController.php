<?php

namespace ME\MerchandisingSfl\Http\Controllers\Production;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use ME\MerchandisingSfl\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use ME\MerchandisingSfl\Models\Line;
use ME\MerchandisingSfl\Models\Production\NewOperator;
use ME\MerchandisingSfl\Models\Production\OperatorOutput;
use ME\MerchandisingSfl\Models\Production\ProcessName;
use ME\MerchandisingSfl\Services\OperatorProduction;
use ME\MerchandisingSfl\Support\Lookups;

/**
 * Operator Production — pieces per operator per day (from the operators' note books), report
 * (one day or From–To), an operator's card, and a full-screen slideshow of the cards (TV).
 * Permissions: msfl_operator_production.list / add / edit / delete / fullscreen / settings.
 */
class OperatorProductionController extends Controller
{
    private const P = 'msfl_operator_production.';

    public function __construct(private readonly OperatorProduction $op)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize(self::P . 'list');
        $settings = $this->op->settings();
        [$from, $to] = $this->range($request);
        $zone = isset(OperatorProduction::ZONES[$request->input('zone')]) ? $request->input('zone') : null;
        $rows = $this->op->report($from, $to, $request->integer('line_id') ?: null, $zone, $settings);
        $user = $request->user();
        $canFull = (bool) $user?->can(self::P . 'fullscreen');
        [$slideDay, $slides] = $canFull ? $this->op->slides($settings) : [null, collect()];

        return view('merchandising-sfl::admin.production.operator.index', [
            'from' => $from,
            'to' => $to,
            'rows' => $rows,
            'lines' => Lookups::lines(),
            'settings' => $settings,
            'slideDay' => $slideDay,
            'slides' => $slides,
            'hours' => OperatorProduction::hours(),
            'canAdd' => (bool) $user?->can(self::P . 'add'),
            'canFull' => $canFull,
            'canSettings' => (bool) $user?->can(self::P . 'settings'),
        ]);
    }

    /** Print of the report (same filters), on the print layout like the other reports. */
    public function print(Request $request): View
    {
        $this->authorize(self::P . 'list');
        $settings = $this->op->settings();
        [$from, $to] = $this->range($request);
        $zone = isset(OperatorProduction::ZONES[$request->input('zone')]) ? $request->input('zone') : null;
        $lineId = $request->integer('line_id') ?: null;

        return view('merchandising-sfl::admin.production.operator.print', [
            'from' => $from,
            'to' => $to,
            'rows' => $this->op->report($from, $to, $lineId, $zone, $settings),
            'settings' => $settings,
            'lineName' => $lineId ? Line::query()->find($lineId)?->name : null,
            'zone' => $zone,
        ]);
    }

    /** One operator's day-wise production (link next to the name on the report): page, or its print. */
    public function operator(Request $request, int $key): View|RedirectResponse
    {
        return $this->operatorView($request, $key, false);
    }

    public function operatorPrint(Request $request, int $key): View|RedirectResponse
    {
        return $this->operatorView($request, $key, true);
    }

    private function operatorView(Request $request, int $key, bool $print): View|RedirectResponse
    {
        $this->authorize(self::P . 'list');
        // A "New" operator linked to HR since: their days are under the employee now.
        if ($key < 0 && ($hr = NewOperator::query()->whereKey(-$key)->value('linked_employee_id'))) {
            return redirect()->route('msfl.production.operator-production.operator' . ($print ? '.print' : ''), ['key' => $hr] + $request->only('from', 'to'));
        }
        $operator = $this->op->employees([$key], true)->first();
        abort_unless($operator, 404);
        $settings = $this->op->settings();
        [$from, $to] = $this->range($request);
        [$rows, $total] = $this->op->history($key, $from, $to, $settings);

        return view('merchandising-sfl::admin.production.operator.' . ($print ? 'operator-print' : 'operator'), compact('operator', 'from', 'to', 'rows', 'total', 'settings'));
    }

    public function entry(Request $request): View
    {
        $this->authorize(self::P . 'add');
        $date = $this->day($request->input('date'));
        // No line picked (or "all") = All lines, opened straight away.
        $line = $request->filled('line_id') && $request->input('line_id') !== 'all' ? Line::query()->find($request->integer('line_id')) : null;
        $all = ! $line;
        $extra = array_filter(array_map('intval', explode(',', (string) $request->input('add', ''))));
        // Rows added with "Add Row" come back after a failed Save (with what was typed).
        $extra = array_merge($extra, array_map('intval', array_keys((array) $request->old('rows', []))));

        return view('merchandising-sfl::admin.production.operator.entry', [
            'date' => $date,
            'line' => $line,
            'all' => $all,
            'lines' => Lookups::lines(),
            'rows' => $line || $all ? $this->op->entryRows($date, $line, $extra) : collect(),
            'hours' => OperatorProduction::hours(),
            'settings' => $this->op->settings(),
            'designations' => $this->op->designations(),
            'processes' => ProcessName::query()->orderBy('name')->pluck('name'),
            'canEdit' => (bool) $request->user()?->can(self::P . 'edit'),
            'canDelete' => (bool) $request->user()?->can(self::P . 'delete'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize(self::P . 'add');
        $request->validate(['date' => ['required', 'date', 'before_or_equal:today'], 'line_id' => ['required'], 'rows' => ['array']]);
        $date = $this->day($request->input('date'));
        $all = $request->input('line_id') === 'all';
        $line = $all ? null : Line::query()->findOrFail($request->integer('line_id'));

        [$added, $changed, $removed, $errors] = $this->op->save($date, $line, (array) $request->input('rows', []),
            (bool) $request->user()?->can(self::P . 'edit'), (bool) $request->user()?->can(self::P . 'delete'));
        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        $msg = collect(['added' => $added, 'changed' => $changed, 'removed' => $removed])->filter()->map(fn ($n, $k) => "{$n} {$k}")->implode(', ');

        return redirect()->route('msfl.production.operator-production.entry', ['date' => $date->toDateString(), 'line_id' => $all ? 'all' : $line->id])
            ->with('success', $msg ? 'Saved: ' . $msg . '.' : 'Nothing changed.');
    }

    /** "Add operator" box on the entry page (select2): by card ID or name. */
    public function employees(Request $request): JsonResponse
    {
        $this->authorize(self::P . 'add');

        return response()->json($this->op->search((string) $request->input('q', ''), $request->integer('designation_id') ?: null, max(1, $request->integer('page', 1)),
            $request->filled('date') ? $this->day($request->input('date')) : null));
    }

    /** "+ New: …" in the operator search: someone not in HR yet (ID "New"). */
    public function newOperator(Request $request): JsonResponse
    {
        $this->authorize(self::P . 'add');
        $request->merge(['name' => preg_replace('/\s+/u', ' ', trim((string) $request->input('name')))]);
        $request->validate(['name' => ['required', 'string', 'min:2', 'max:150']]);

        return response()->json($this->op->createNew($request->input('name')));
    }

    /** "Link to HR": a "New" operator now entered in HR — their days move to the employee. */
    public function linkOperator(Request $request): RedirectResponse
    {
        $this->authorize(self::P . 'edit');
        $data = $request->validate([
            'new_id' => ['required', 'integer'],
            'employee_id' => ['required', 'integer', Rule::exists('hr_employees', 'id')],
        ]);
        $new = NewOperator::query()->whereNull('linked_employee_id')->findOrFail(abs((int) $data['new_id']));
        $error = $this->op->linkToHr($new, (int) $data['employee_id']);
        if ($error) {
            return back()->withErrors([$error]);
        }
        $code = DB::table('hr_employees')->where('id', $data['employee_id'])->value('employee_id');

        return back()->with('success', "{$new->name} linked to HR ID {$code} — all their days moved.");
    }

    public function settings(Request $request): RedirectResponse
    {
        $this->authorize(self::P . 'settings');
        $request->validate([
            'top_n' => ['required', 'integer', 'min:1', 'max:200'],
            'seconds' => ['required', 'integer', 'min:3', 'max:120'],
            'per_slide' => ['required', 'integer', 'min:1', 'max:4'],
            'green' => ['required', 'integer', 'min:1', 'max:500'],
            'yellow' => ['required', 'integer', 'min:0', 'max:500', 'lte:green'],
        ], ['yellow.lte' => 'The Yellow zone must start below (or at) the Green zone.']);
        $this->op->saveSettings($request->only(['top_n', 'seconds', 'per_slide', 'green', 'yellow']));

        return back()->with('success', 'Settings saved.');
    }

    // ------------------------------------------------ Process List (popup on the report page, AJAX)

    public function processes(): JsonResponse
    {
        $this->authorize(self::P . 'settings');

        return response()->json(ProcessName::query()->orderBy('name')->get(['id', 'name']));
    }

    public function processStore(Request $request): JsonResponse
    {
        $this->authorize(self::P . 'settings');
        $name = $this->processName($request);
        $p = ProcessName::create(['name' => $name, 'created_by' => auth()->id()]);

        return response()->json(['id' => $p->id, 'name' => $p->name, 'message' => 'Process added.']);
    }

    /** A renamed process is renamed on the saved rows too (so the new name carries on). */
    public function processUpdate(Request $request, ProcessName $process): JsonResponse
    {
        $this->authorize(self::P . 'settings');
        $name = $this->processName($request, $process->id);
        $old = $process->name;
        DB::transaction(function () use ($process, $name, $old) {
            $process->update(['name' => $name, 'updated_by' => auth()->id()]);
            if ($old !== $name) {
                OperatorOutput::query()->where('position', $old)->update(['position' => $name]);
            }
        });

        return response()->json(['id' => $process->id, 'name' => $name, 'message' => 'Process renamed.']);
    }

    /** Off the list only: the days already saved keep the name. */
    public function processDestroy(ProcessName $process): JsonResponse
    {
        $this->authorize(self::P . 'settings');
        $process->delete();

        return response()->json(['message' => 'Process deleted.']);
    }

    private function processName(Request $request, ?int $ignore = null): string
    {
        $request->merge(['name' => preg_replace('/\s+/u', ' ', trim((string) $request->input('name')))]);
        $request->validate(['name' => ['required', 'string', 'max:150', Rule::unique('msfl_prod_processes', 'name')->ignore($ignore)]],
            ['name.unique' => 'This process is already on the list.']);

        return $request->input('name');
    }

    /** From–To of the report; one day (today) by default. */
    private function range(Request $request): array
    {
        $from = $this->day($request->input('from'));
        $to = $request->filled('to') ? $this->day($request->input('to')) : $from->copy();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    private function day($value): Carbon
    {
        try {
            $d = $value ? Carbon::parse($value)->startOfDay() : today();
        } catch (\Throwable) {
            $d = today();
        }

        return $d->greaterThan(today()) ? today() : $d;
    }
}
