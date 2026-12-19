<?php

namespace ME\MerchandisingSfl\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use ME\MerchandisingSfl\Models\FloorLine;
use ME\MerchandisingSfl\Models\Line;
use ME\MerchandisingSfl\Services\InventoryMachines;
use ME\MerchandisingSfl\Services\LinePeople;
use ME\MerchandisingSfl\Services\OperatorProduction;
use ME\MerchandisingSfl\Support\Lookups;

/**
 * Planning → Setup → Lines: planning figures (headcount, working day,
 * efficiency) for each HR floor-line. Floor / line names come from HR,
 * machines from Inventory.
 */
class LineController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('msfl_line.list');

        $lines = Line::query()
            ->with(['floorLine', 'machines.machineType'])
            ->when($request->filled('search'), fn ($q) => $q->whereHas('floorLine', fn ($q) => $q
                ->where('line_name', 'like', '%' . $request->search . '%')
                ->orWhere('floor_name', 'like', '%' . $request->search . '%')))
            ->when($request->filled('status'), fn ($q) => $q->where('is_active', $request->status === 'active'))
            ->orderBy(FloorLine::select('floor_name')->whereColumn('hr_floor_lines.id', 'msfl_lines.hr_floor_line_id'))
            ->orderBy(FloorLine::select('line_name')->whereColumn('hr_floor_lines.id', 'msfl_lines.hr_floor_line_id'))
            ->paginate($this->perPage(20))
            ->withQueryString();

        // HR floor-lines: the ones not set up yet can be added; a line's own one stays selectable on edit.
        $floorLines = FloorLine::query()->active()->orderBy('floor_name')->orderBy('line_name')->get();
        // A deleted line's HR floor-line can be added again (the old row is restored).
        $usedFloorLineIds = Line::query()->pluck('hr_floor_line_id')->all();

        $machineTypes = Lookups::machineTypes();
        $fromInventory = InventoryMachines::available();
        $unmatchedLines = InventoryMachines::unmatchedLines();

        // Line Chief / Supervisor: the HR employee picked (name + photo from HR) or the name typed before.
        $people = LinePeople::for($lines->items());

        return view('merchandising-sfl::admin.lines.index', compact('lines', 'machineTypes', 'fromInventory', 'unmatchedLines', 'floorLines', 'usedFloorLineIds', 'people'));
    }

    /** Line Chief / Supervisor boxes on the line form (select2): HR employees by card ID, name or mobile. */
    public function employees(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('msfl_line.add') || $request->user()?->can('msfl_line.edit'), 403);
        $found = app(OperatorProduction::class)->search((string) $request->input('q', ''), null, max(1, $request->integer('page', 1)));
        $found['results'] = array_map(fn ($e) => [
            'id' => $e['id'],
            'text' => $e['code'] . ' — ' . $e['name'] . ($e['designation'] ? ' (' . $e['designation'] . ')' : ''),
        ], $found['results']);

        return response()->json($found);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('msfl_line.add');
        // msfl_lines.hr_floor_line_id is unique even for deleted rows: adding a deleted line again restores that row.
        $deleted = Line::onlyTrashed()->where('hr_floor_line_id', $request->input('hr_floor_line_id'))->first();
        $data = $this->validated($request, $deleted);

        DB::transaction(function () use ($data, $deleted) {
            if ($deleted) {
                $deleted->restore();
                $deleted->update($data['line']);
                $line = $deleted;
            } else {
                $line = Line::create($data['line'] + ['created_by' => auth()->id()]);
            }
            $this->syncMachines($line, $data['machines']);
        });

        return back()->with('success', 'Line created successfully.');
    }

    public function update(Request $request, Line $line): RedirectResponse
    {
        $this->authorize('msfl_line.edit');
        $data = $this->validated($request, $line);

        DB::transaction(function () use ($line, $data) {
            $line->update($data['line']);
            $this->syncMachines($line, $data['machines']);
        });

        return back()->with('success', 'Line updated successfully.');
    }

    public function destroy(Line $line): RedirectResponse
    {
        $this->authorize('msfl_line.delete');

        if ($line->tnaPlans()->where('status', 'active')->exists()) {
            return back()->with('error', 'This line is loaded in an active T&A — it cannot be deleted');
        }

        $line->delete();

        return back()->with('success', 'Line deleted successfully.');
    }

    private function validated(Request $request, ?Line $line = null): array
    {
        $data = $request->validate([
            'hr_floor_line_id' => [
                'required', Rule::exists('hr_floor_lines', 'id'),
                Rule::unique('msfl_lines', 'hr_floor_line_id')->ignore($line),
            ],
            'operators' => ['required', 'integer', 'min:0'],
            'helpers' => ['nullable', 'integer', 'min:0'],
            'iron_man' => ['nullable', 'integer', 'min:0'],
            'working_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'efficiency_percent' => ['required', 'numeric', 'min:1', 'max:100'],
            // Shown on Production → Hourly Sewing Dashboard.
            // Picked from HR employees; a line not linked yet keeps the name typed before (hidden box).
            'line_chief_employee_id' => ['nullable', 'integer', Rule::exists('hr_employees', 'id')],
            'supervisor_employee_id' => ['nullable', 'integer', Rule::exists('hr_employees', 'id')],
            'line_chief' => ['nullable', 'string', 'max:100'],
            'supervisor' => ['nullable', 'string', 'max:100'],
            'recovery_action' => ['nullable', 'string', 'max:255'],
            'owner_due' => ['nullable', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
            'machines' => ['nullable', 'array'],
            'machines.*' => ['nullable', 'integer', 'min:0'],
        ]);

        $machines = $data['machines'] ?? [];
        unset($data['machines']);
        $data['helpers'] = $data['helpers'] ?? 0;
        $data['iron_man'] = $data['iron_man'] ?? 0;
        $data['is_active'] = $data['is_active'] ?? true;
        // The HR name is kept in the text column too, so every page that shows it reads the same name.
        foreach (LinePeople::ROLES as $role) {
            $id = $data[$role . '_employee_id'] ?? null;
            $data[$role . '_employee_id'] = $id ?: null;
            if ($id) {
                $data[$role] = mb_substr((string) DB::table('hr_employees')->where('id', $id)->value('name'), 0, 100);
            } else {
                $data[$role] = filled($data[$role] ?? null) ? trim($data[$role]) : null;
            }
        }

        return ['line' => $data, 'machines' => $machines];
    }

    /**
     * Hand-typed machine quantities — only when Inventory isn't installed;
     * otherwise the line's machines are counted from Inventory.
     *
     * @param array<int|string, int|string|null> $machines machine_type_id => qty
     */
    private function syncMachines(Line $line, array $machines): void
    {
        if (InventoryMachines::available()) {
            return;
        }

        $line->machines()->delete();

        foreach ($machines as $typeId => $qty) {
            if ((int) $qty > 0) {
                $line->machines()->create(['machine_type_id' => $typeId, 'qty' => (int) $qty]);
            }
        }
    }
}
