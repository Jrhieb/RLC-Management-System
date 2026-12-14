<?php

namespace App\Http\Controllers;

use App\Models\ActivityAttendance;
use App\Models\Beneficiary;
use App\Models\ProgramActivity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        if ($request->expectsJson()) {
            return response()->json([
                'activity_id' => $activity?->id,
                'counts' => $counts,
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
        ));
    }

    private function attendanceMatrix(Request $request, ?ProgramActivity $activity, string $search, ?string $requestedMonth): array
    {
        $month = $requestedMonth
            ? CarbonImmutable::createFromFormat('!Y-m', $requestedMonth, 'Asia/Manila')
            : CarbonImmutable::parse($activity?->activity_date?->toDateString() ?? now('Asia/Manila')->toDateString(), 'Asia/Manila')->startOfMonth();
        $columns = ProgramActivity::query()
            ->where('activity_date', '>=', $month->toDateString())
            ->where('activity_date', '<', $month->addMonth()->toDateString())
            ->orderBy('activity_date')->orderBy('id')->get();
        $openIds = $columns->whereNull('attendance_closed_at')->pluck('id')->all();
        $closedIds = $columns->whereNotNull('attendance_closed_at')->pluck('id')->all();
        $checkIns = ActivityAttendance::query()->whereIn('program_activity_id', $openIds);
        $entries = DB::table('activity_attendance_sheet_entries')->whereIn('program_activity_id', $closedIds);
        $roster = Beneficiary::withTrashed()->visibleTo($request->user())->matchingSearch($search)
            ->where(function ($query) use ($openIds, $checkIns, $entries): void {
                $query->whereIn('id', (clone $checkIns)->select('beneficiary_id'))
                    ->orWhereIn('id', (clone $entries)->select('beneficiary_id'));

                if ($openIds !== []) {
                    $query->orWhere(fn ($active) => $active->whereNull('deleted_at')->where('status', 'active'));
                }
            })->orderBy('full_name')->orderBy('id')
            ->paginate(25, ['id', 'full_name', 'beneficiary_id', 'status', 'deleted_at'], 'roster_page')->withQueryString();
        $visibleIds = $roster->getCollection()->modelKeys();
        $present = $checkIns->whereIn('beneficiary_id', $visibleIds)->get(['beneficiary_id', 'program_activity_id'])
            ->groupBy('beneficiary_id')->map(fn ($rows) => $rows->keyBy('program_activity_id'));
        $closedStatuses = $entries->whereIn('beneficiary_id', $visibleIds)->get()
            ->groupBy('beneficiary_id')->map(fn ($rows) => $rows->pluck('status', 'program_activity_id'));

        return compact('month', 'columns', 'roster', 'present', 'closedStatuses');
    }
}
