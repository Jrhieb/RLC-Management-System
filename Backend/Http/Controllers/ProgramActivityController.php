<?php

namespace App\Http\Controllers;

use App\Models\ActivityAttendance;
use App\Models\Beneficiary;
use App\Models\ProgramActivity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Ang activity CRUD at pages — Director at Caseworker.
 *
 * Para saan: org-wide activity definitions at attendance entry points.
 */
class ProgramActivityController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', ProgramActivity::class);

        $activities = ProgramActivity::query()
            ->orderByDesc('activity_date')
            ->orderByDesc('id')
            ->paginate(10);

        return view('activities.index', compact('activities'));
    }

    public function create(): View
    {
        Gate::authorize('create', ProgramActivity::class);

        return view('activities.create');
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', ProgramActivity::class);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'activity_date' => ['required', 'date'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'development_area' => [
                'required',
                Rule::in(['physical', 'cognitive', 'socio_emotional', 'spiritual']),
            ],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        $activity = new ProgramActivity($validated);
        $activity->created_by = $request->user()->id;
        $activity->save();

        return redirect()
            ->route('activities.show', $activity)
            ->with('success', 'Activity created successfully.');
    }

    public function edit(ProgramActivity $activity): View
    {
        Gate::authorize('update', $activity);

        return view('activities.edit', compact('activity'));
    }

    public function update(Request $request, ProgramActivity $activity): RedirectResponse
    {
        Gate::authorize('update', $activity);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'activity_date' => ['required', 'date'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'development_area' => [
                'required',
                Rule::in(['physical', 'cognitive', 'socio_emotional', 'spiritual']),
            ],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        $activity->update($validated);

        return redirect()
            ->route('activities.show', $activity)
            ->with('success', 'Activity updated successfully.');
    }

    public function attendance(Request $request): View|JsonResponse
    {
        Gate::authorize('viewAny', ProgramActivity::class);

        $validated = $request->validate([
            'activity_id' => ['nullable', 'integer', 'min:1', Rule::exists('program_activities', 'id')],
        ]);
        $activity = isset($validated['activity_id'])
            ? ProgramActivity::findOrFail($validated['activity_id']) : null;

        return $this->attendanceWorkspace($request, $activity);
    }

    public function show(Request $request, ProgramActivity $activity): View|JsonResponse
    {
        return $this->attendanceWorkspace($request, $activity);
    }

    private function attendanceWorkspace(Request $request, ?ProgramActivity $activity): View|JsonResponse
    {
        if ($activity) {
            Gate::authorize('view', $activity);
        }

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        $search = trim($validated['search'] ?? '');

        if ($request->expectsJson() && $request->query('format') === 'grid') {
            return $this->attendanceGrid($request, $activity, $search, $validated['month'] ?? null);
        }

        $counts = null;
        $matrix = $this->attendanceMatrix($request, $activity, $search, $validated['month'] ?? null);
        $attendances = null;

        if ($activity) {
            $activity->load('creator');
            $activity->loadCount([
                'attendances' => fn ($query) => $query->visibleTo($request->user()),
                'attendances as manual_count' => fn ($query) => $query->visibleTo($request->user())->where('source', 'manual'),
                'attendances as test_uid_count' => fn ($query) => $query->visibleTo($request->user())->where('source', 'nfc_test'),
                'attendances as nfc_count' => fn ($query) => $query->visibleTo($request->user())->where('source', 'nfc'),
            ]);
            $counts = [
                'total' => $activity->attendances_count,
                'manual' => $activity->manual_count,
                'test_uid' => $activity->test_uid_count,
                'nfc' => $activity->nfc_count,
            ];
            $attendances = $activity->attendances()
                ->visibleTo($request->user())
                ->with(['beneficiary', 'recorder'])
                ->matchingBeneficiary($search)
                ->orderByDesc('checked_in_at')
                ->orderByDesc('id')
                ->paginate(10)
                ->withQueryString();
        }

        $records = $this->attendanceRecordsPayload($activity, $attendances);

        if ($request->expectsJson()) {
            return response()->json([
                'activity_id' => $activity?->id,
                'counts' => $counts,
                'records' => $records,
                'records_html' => view('activities.partials.attendance-records', compact('activity', 'attendances', 'search'))->render(),
                'matrix_html' => view('activities.partials.attendance-matrix', $matrix + compact('activity', 'search'))->render(),
            ])->header('Cache-Control', 'private, no-store');
        }

        $activities = ProgramActivity::query()->orderByDesc('activity_date')->orderByDesc('id')
            ->get(['id', 'title', 'activity_date', 'location', 'attendance_closed_at']);

        return view('activities.show', $matrix + compact(
            'activity',
            'activities',
            'attendances',
            'search',
            'counts'
        ) + ['attendanceRecords' => $records]);
    }

    /**
     * @param  LengthAwarePaginator<int, ActivityAttendance>|null  $attendances
     * @return array{rows: list<array<string, mixed>>, meta: array{current_page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null}}|null
     */
    private function attendanceRecordsPayload(?ProgramActivity $activity, ?LengthAwarePaginator $attendances): ?array
    {
        if (! $activity || ! $attendances) {
            return null;
        }

        $rows = [];

        foreach ($attendances->getCollection() as $index => $attendance) {
            $beneficiary = $attendance->beneficiary;

            $rows[] = [
                'id' => $attendance->id,
                'number' => $attendances->firstItem() + $index,
                'beneficiary_name' => $beneficiary?->full_name,
                'beneficiary_code' => $beneficiary?->beneficiary_id,
                'beneficiary_url' => $beneficiary && ! $beneficiary->trashed() ? route('beneficiaries.show', $beneficiary) : null,
                'archived' => (bool) $beneficiary?->trashed(),
                'checked_in_at' => $attendance->checked_in_at->copy()->timezone('Asia/Manila')->format('M d, Y - g:i A'),
                'source' => $attendance->source,
                'source_label' => match ($attendance->source) {
                    'nfc' => 'NFC',
                    'nfc_test' => 'Test UID',
                    default => ucfirst($attendance->source),
                },
                'recorded_by' => $attendance->recorder?->name ?? 'Former staff member',
            ];
        }

        return [
            'rows' => $rows,
            'meta' => [
                'current_page' => $attendances->currentPage(),
                'last_page' => $attendances->lastPage(),
                'per_page' => $attendances->perPage(),
                'total' => $attendances->total(),
                'from' => $attendances->firstItem(),
                'to' => $attendances->lastItem(),
            ],
        ];
    }

    private function attendanceGrid(Request $request, ?ProgramActivity $activity, string $search, ?string $requestedMonth): JsonResponse
    {
        $filters = $request->validate([
            'caseworker' => ['nullable', 'integer', 'min:1'],
            'week_page' => ['nullable', 'integer', 'between:1,2'],
            'week_start' => ['nullable', 'date_format:Y-m-d'],
            'sort' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $director = $request->user()->isProjectDirector();
        $month = CarbonImmutable::parse(($requestedMonth ?? now('Asia/Manila')->format('Y-m')).'-01', 'Asia/Manila');
        $firstWeek = $month->startOfWeek(CarbonImmutable::SUNDAY)->addWeeks(3 * (($filters['week_page'] ?? 1) - 1));
        $windowEnd = $firstWeek->addWeeks(3);
        if (isset($filters['week_start'])) {
            $requestedWeek = CarbonImmutable::parse($filters['week_start'], 'Asia/Manila');
            $firstWeek = $requestedWeek->startOfWeek(CarbonImmutable::SUNDAY);
            abort_unless($requestedWeek->isSameMonth($month) && $requestedWeek->equalTo($month->max($firstWeek)), 422, 'Invalid attendance week.');
            $windowEnd = $firstWeek->addWeek();
        }
        $rosterEnd = $month->addMonth()->min($windowEnd)->toDateString();
        $columns = ProgramActivity::query()
            ->where('activity_date', '>=', $month->max($firstWeek)->toDateString())
            ->where('activity_date', '<', $rosterEnd)
            ->when($activity, fn ($query) => $query->whereKey($activity->id))
            ->orderBy('activity_date')->orderBy('id')
            ->get(['id', 'title', 'activity_date', 'attendance_closed_at']);
        $openIds = $columns->whereNull('attendance_closed_at')->modelKeys();
        $closedIds = $columns->whereNotNull('attendance_closed_at')->modelKeys();
        $checkIns = ActivityAttendance::query()->whereIn('program_activity_id', $openIds);
        $closed = DB::table('activity_attendance_sheet_entries')->whereIn('program_activity_id', $closedIds);
        $roster = Beneficiary::withTrashed()->visibleTo($request->user())->matchingSearch($search)
            ->when($director && isset($filters['caseworker']), fn ($query) => $query->where('caseworker_id', $filters['caseworker']))
            ->where(function ($query) use ($checkIns, $closed, $rosterEnd): void {
                $query->whereIn('id', (clone $checkIns)->select('beneficiary_id'))
                    ->orWhereIn('id', (clone $closed)->select('beneficiary_id'))
                    ->orWhere(fn ($registered) => $registered->whereNull('deleted_at')->where('registered_at', '<', $rosterEnd));
            })
            ->orderByRaw("CASE WHEN sex = 'female' THEN 0 WHEN sex = 'male' THEN 1 ELSE 2 END")
            ->orderBy('full_name', $filters['sort'] ?? 'asc')->orderBy('id')
            ->paginate(10, ['id', 'full_name', 'beneficiary_id', 'sex', 'registered_at', 'status', 'deleted_at'], 'roster_page');
        $ids = $roster->getCollection()->modelKeys();
        $present = $checkIns->whereIn('beneficiary_id', $ids)->get(['beneficiary_id', 'program_activity_id'])
            ->groupBy('beneficiary_id')->map(fn ($rows) => $rows->pluck('program_activity_id')->mapWithKeys(fn ($id) => [$id => 'present'])->all());
        $versions = (clone $closed)->whereIn('beneficiary_id', $ids)->get()
            ->groupBy('beneficiary_id')->map(fn ($rows) => $rows->pluck('corrected_at', 'program_activity_id')->all());
        $statuses = $closed->whereIn('beneficiary_id', $ids)->get()
            ->groupBy('beneficiary_id')->map(fn ($rows) => $rows->pluck('status', 'program_activity_id')->all());

        return response()->json([
            'columns' => $columns->map(fn (ProgramActivity $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'date' => $item->activity_date->toDateString(),
                'closed' => $item->attendance_closed_at !== null,
                'week' => $item->activity_date->toImmutable()->startOfWeek(CarbonImmutable::SUNDAY)->format('M j'),
            ]),
            'rows' => $roster->getCollection()->map(fn (Beneficiary $person) => [
                'id' => $person->id,
                'name' => $person->full_name,
                'reference' => $person->beneficiary_id,
                'registeredOn' => $person->registered_at?->toDateString(),
                'active' => $person->status === 'active' && ! $person->trashed(),
                'group' => match ($person->sex) {
                    'female' => 'Girls', 'male' => 'Boys', default => 'Unspecified'
                },
                'versions' => (object) $versions->get($person->id, []),
                'statuses' => (object) array_replace($present->get($person->id, []), $statuses->get($person->id, [])),
            ]),
            'pages' => $roster->lastPage(),
            'hasNextWeeks' => $windowEnd->lt($month->addMonth()),
            'canFilterCaseworkers' => $director,
            'caseworkers' => $director ? User::query()->where('role', 'caseworker')->orderBy('name')->get(['id', 'name']) : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    private function attendanceMatrix(Request $request, ?ProgramActivity $activity, string $search, ?string $requestedMonth): array
    {
        $month = $requestedMonth
            ? CarbonImmutable::createFromFormat('!Y-m', $requestedMonth, 'Asia/Manila')
            : CarbonImmutable::parse($activity?->activity_date?->toDateString() ?? now('Asia/Manila')->toDateString(), 'Asia/Manila')->startOfMonth();
        $rosterEnd = $month->addMonth()->toDateString();
        $columns = ProgramActivity::query()
            ->where('activity_date', '>=', $month->toDateString())
            ->where('activity_date', '<', $month->addMonth()->toDateString())
            ->orderBy('activity_date')->orderBy('id')->get();
        $openIds = $columns->whereNull('attendance_closed_at')->pluck('id')->all();
        $closedIds = $columns->whereNotNull('attendance_closed_at')->pluck('id')->all();
        $checkIns = ActivityAttendance::query()->whereIn('program_activity_id', $openIds);
        $entries = DB::table('activity_attendance_sheet_entries')->whereIn('program_activity_id', $closedIds);
        $roster = Beneficiary::withTrashed()->visibleTo($request->user())->matchingSearch($search)
            ->where(function ($query) use ($checkIns, $entries, $rosterEnd): void {
                $query->whereIn('id', (clone $checkIns)->select('beneficiary_id'))
                    ->orWhereIn('id', (clone $entries)->select('beneficiary_id'))
                    ->orWhere(fn ($registered) => $registered->whereNull('deleted_at')->where('registered_at', '<', $rosterEnd));
            })->orderBy('full_name')->orderBy('id')
            ->paginate(10, ['id', 'full_name', 'beneficiary_id', 'status', 'deleted_at', 'registered_at'], 'roster_page')->withQueryString();
        $visibleIds = $roster->getCollection()->modelKeys();
        $present = $checkIns->whereIn('beneficiary_id', $visibleIds)->get(['beneficiary_id', 'program_activity_id'])
            ->groupBy('beneficiary_id')->map(fn ($rows) => $rows->keyBy('program_activity_id'));
        $closedStatuses = $entries->whereIn('beneficiary_id', $visibleIds)->get()
            ->groupBy('beneficiary_id')->map(fn ($rows) => $rows->pluck('status', 'program_activity_id'));

        return compact('month', 'columns', 'roster', 'present', 'closedStatuses');
    }
}
