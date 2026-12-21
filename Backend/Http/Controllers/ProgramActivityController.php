<?php

namespace App\Http\Controllers;

use App\Models\ActivityAttendance;
use App\Models\Beneficiary;
use App\Models\ProgramActivity;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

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

        if ($activity->wla_session_date !== null) {
            unset($validated['activity_date']);
        }
        $activity->update($validated);

        return redirect()
            ->route('activities.show', $activity)
            ->with('success', 'Activity updated successfully.');
    }

    public function wla(Request $request): View|Response|RedirectResponse
    {
        Gate::authorize('viewAny', ProgramActivity::class);
        Gate::authorize('viewAny', Beneficiary::class);

        if (! $request->expectsJson()) {
            return redirect()->route('attendance.index', $request->only(['month', 'search']));
        }

        $filters = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return $this->attendanceGrid($request, null, '', $filters['month'] ?? null, 'wla');
    }

    public function wlaSession(Request $request): JsonResponse
    {
        Gate::authorize('create', ProgramActivity::class);
        Gate::authorize('viewAny', Beneficiary::class);

        $today = now('Asia/Manila')->toDateString();
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today]])['date'];

        $session = ProgramActivity::query()->firstOrCreate(['wla_session_date' => $date], [
            'activity_date' => $date,
            'title' => 'WLA daily attendance',
            'development_area' => 'physical',
        ]);

        return response()->json(['id' => $session->id]);
    }

    public function wlaExport(Request $request): Response
    {
        Gate::authorize('viewAny', ProgramActivity::class);
        Gate::authorize('viewAny', Beneficiary::class);
        $filters = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'format' => ['required', Rule::in(['preview', 'print', 'pdf', 'csv'])],
            'caseworker' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'caseworker')],
            'pages' => ['nullable', 'regex:/^[1-9][0-9]{0,5}(?:-[1-9][0-9]{0,5})?$/D'],
            'paper' => ['sometimes', Rule::in(['a4', 'letter', 'legal'])],
            'per_sheet' => ['sometimes', Rule::in(['1', '2'])],
            'margins' => ['sometimes', Rule::in(['default', 'narrow', 'wide'])],
            'color' => ['sometimes', Rule::in(['color', 'grayscale'])],
            'scale' => ['sometimes', Rule::in(['75', '90', '100'])],
            'headers' => ['sometimes', 'boolean'],
            'backgrounds' => ['sometimes', 'boolean'],
            'csv_headers' => ['sometimes', 'boolean'],
        ]);
        abort_if(isset($filters['caseworker']) && ! $request->user()->isProjectDirector()
            && (int) $filters['caseworker'] !== $request->user()->id, 403);

        return $this->attendanceGrid($request, null, '', $filters['month'], 'wla', $filters['format'], $filters);
    }

    public function attendance(Request $request): View|Response|RedirectResponse
    {
        Gate::authorize('viewAny', ProgramActivity::class);

        if (! $request->expectsJson() && ! $request->filled('report')) {
            Gate::authorize('viewAny', Beneficiary::class);
            if ($request->filled('activity_id')) {
                $filters = $request->validate(['activity_id' => ['required', 'integer', 'min:1', Rule::exists('program_activities', 'id')]]);

                return redirect()->route('activities.show', ['activity' => $filters['activity_id']] + $request->only(['month', 'search', 'page', 'scanner']));
            }

            return view('activities.wla');
        }

        $validated = $request->validate([
            'activity_id' => ['nullable', 'integer', 'min:1', Rule::exists('program_activities', 'id')],
        ]);
        $activity = isset($validated['activity_id'])
            ? ProgramActivity::findOrFail($validated['activity_id']) : null;

        return $this->attendanceWorkspace($request, $activity);
    }

    public function show(Request $request, ProgramActivity $activity): View|Response
    {
        return $this->attendanceWorkspace($request, $activity);
    }

    private function attendanceWorkspace(Request $request, ?ProgramActivity $activity): View|Response
    {
        if ($activity) {
            Gate::authorize('view', $activity);
        }

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        $search = trim($validated['search'] ?? '');

        $report = $request->validate(['report' => ['nullable', Rule::in(['pdf', 'print'])]])['report'] ?? null;
        if ($report || ($request->expectsJson() && $request->query('format') === 'grid')) {
            return $this->attendanceGrid($request, $activity, $search, $validated['month'] ?? null, $report);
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

    private function attendanceGrid(Request $request, ?ProgramActivity $activity, string $search, ?string $requestedMonth, ?string $report, ?string $wlaOutput = null, array $layout = []): Response
    {
        $filters = $request->validate([
            'caseworker' => ['nullable', 'integer', 'min:1'],
            'week_page' => ['nullable', 'integer', 'between:1,2'],
            'week_start' => ['nullable', 'date_format:Y-m-d'],
            'sort' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $director = $request->user()->isProjectDirector();
        $month = CarbonImmutable::parse(($requestedMonth ?? now('Asia/Manila')->format('Y-m')).'-01', 'Asia/Manila');
        $firstWeek = $report ? $month : $month->startOfWeek(CarbonImmutable::SUNDAY)->addWeeks(3 * (($filters['week_page'] ?? 1) - 1));
        $windowEnd = $report ? $month->addMonth() : $firstWeek->addWeeks(3);
        if (! $report && isset($filters['week_start'])) {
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
            ->get(['id', 'title', 'activity_date', 'attendance_closed_at', 'archived_at', 'attendance_check_in_paused', 'wla_session_date']);
        $openIds = $columns->whereNull('attendance_closed_at')->modelKeys();
        $closedIds = $columns->whereNotNull('attendance_closed_at')->modelKeys();
        $checkIns = ActivityAttendance::query()->whereIn('program_activity_id', $openIds);
        $entryIds = $report === 'wla' ? $columns->modelKeys() : $closedIds;
        $closed = DB::table('activity_attendance_sheet_entries')->whereIn('program_activity_id', $entryIds);
        $roster = Beneficiary::withTrashed()->visibleTo($request->user())->matchingSearch($search)
            ->when($director && isset($filters['caseworker']), fn ($query) => $query->where('caseworker_id', $filters['caseworker']))
            ->where(function ($query) use ($checkIns, $closed, $rosterEnd): void {
                $query->whereIn('id', (clone $checkIns)->select('beneficiary_id'))
                    ->orWhereIn('id', (clone $closed)->select('beneficiary_id'))
                    ->orWhere(fn ($registered) => $registered->whereNull('deleted_at')->where('registered_at', '<', $rosterEnd));
            })
            ->orderByRaw("CASE WHEN sex = 'female' THEN 0 WHEN sex = 'male' THEN 1 ELSE 2 END")
            ->orderBy('full_name', $filters['sort'] ?? 'asc')->orderBy('id');
        $fields = ['id', 'full_name', 'beneficiary_id', 'sex', 'registered_at', 'status', 'deleted_at', 'caseworker_id'];
        $page = $report ? null : $roster->paginate(10, $fields, 'roster_page');
        $people = $page?->getCollection() ?? $roster->get($fields);
        $ids = $people->modelKeys();
        $present = $checkIns->whereIn('beneficiary_id', $ids)->get(['beneficiary_id', 'program_activity_id'])
            ->groupBy('beneficiary_id')->map(fn ($rows) => $rows->pluck('program_activity_id')->mapWithKeys(fn ($id) => [$id => 'present'])->all());
        $entries = $closed->whereIn('beneficiary_id', $ids)->get();
        $statuses = $entries->groupBy('beneficiary_id')->map(fn ($rows) => $rows->pluck('status', 'program_activity_id')->all());

        if ($report) {
            $versions = $report === 'wla'
                ? $entries->groupBy('beneficiary_id')->map(fn ($rows) => $rows->pluck('corrected_at', 'program_activity_id')->all())
                : collect();

            $caseworkers = $report === 'wla' ? User::query()->where('role', 'caseworker')
                ->when(! $director, fn ($query) => $query->whereKey($request->user()->id))
                ->orderBy('name')->get(['id', 'name']) : collect();

            $caseworkerName = isset($filters['caseworker']) ? $caseworkers->firstWhere('id', (int) $filters['caseworker'])?->name : null;

            return $this->monthlyReport($report, $month, $activity, $columns, $people, $present, $statuses, $versions, $caseworkers, $wlaOutput, $caseworkerName, $layout);
        }

        $versions = $entries
            ->groupBy('beneficiary_id')->map(fn ($rows) => $rows->pluck('corrected_at', 'program_activity_id')->all());

        return response()->json([
            'columns' => $columns->map(fn (ProgramActivity $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'date' => $item->activity_date->toDateString(),
                'closed' => $item->attendance_closed_at !== null,
                'week' => $item->activity_date->toImmutable()->startOfWeek(CarbonImmutable::SUNDAY)->format('M j'),
            ]),
            'rows' => $people->map(fn (Beneficiary $person) => [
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
            'pages' => $page->lastPage(),
            'hasNextWeeks' => $windowEnd->lt($month->addMonth()),
            'canFilterCaseworkers' => $director,
            'caseworkers' => $director ? User::query()->where('role', 'caseworker')->orderBy('name')->get(['id', 'name']) : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    private function monthlyReport(string $report, CarbonImmutable $month, ?ProgramActivity $activity, Collection $columns, Collection $people, Collection $present, Collection $statuses, Collection $versions, Collection $caseworkers, ?string $wlaOutput, ?string $caseworkerName, array $layout): Response
    {
        $days = collect(range(1, $month->daysInMonth));
        $sessionsByDay = $columns->groupBy(fn (ProgramActivity $session) => $session->activity_date->day)
            ->map(fn (Collection $sessions) => $sessions->pluck('id')->all());
        $wlaSessionsByDay = $report === 'wla'
            ? $columns->whereNotNull('wla_session_date')->mapWithKeys(fn (ProgramActivity $session) => [$session->activity_date->day => $session->id])
            : collect();
        $dailyPresent = array_fill(1, $month->daysInMonth, 0);
        $dailyAbsent = $dailyPresent;
        $rows = [];

        foreach ($people as $person) {
            $marks = array_replace($present->get($person->id, []), $statuses->get($person->id, []));
            $cells = [];
            $presentTotal = 0;
            $absentTotal = 0;

            foreach ($days as $day) {
                $sessionMarks = collect($sessionsByDay->get($day, []))->map(fn (int $id) => $marks[$id] ?? null);
                if ($wlaSessionsByDay->has($day) && isset($marks[$wlaSessionsByDay->get($day)])) {
                    $sessionMarks = collect([$marks[$wlaSessionsByDay->get($day)] ?? null]);
                } elseif ($wlaSessionsByDay->has($day)) {
                    $sessionMarks = collect($sessionsByDay->get($day))->reject(fn (int $id) => $id === $wlaSessionsByDay->get($day))
                        ->map(fn (int $id) => $marks[$id] ?? null);
                }
                $cells[$day] = '';
                if ($sessionMarks->containsStrict('present')) {
                    $cells[$day] = 'P';
                    $dailyPresent[$day]++;
                    $presentTotal++;
                } elseif ($sessionMarks->isNotEmpty() && $sessionMarks->every(fn (?string $mark) => $mark === 'absent')) {
                    $cells[$day] = 'A';
                    $dailyAbsent[$day]++;
                    $absentTotal++;
                }
            }

            $rows[] = [
                'number' => count($rows) + 1,
                'reference' => $person->beneficiary_id,
                'name' => $person->full_name,
                'cells' => $cells,
                'present' => $presentTotal,
                'absent' => $absentTotal,
            ];

            if ($report === 'wla') {
                $rows[array_key_last($rows)] += [
                    'id' => $person->id,
                    'caseworkerId' => $person->caseworker_id,
                    'marks' => (object) $marks,
                    'versions' => (object) $versions->get($person->id, []),
                    'canUpdate' => ! $person->trashed() && Gate::allows('update', $person),
                    'active' => ! $person->trashed() && $person->status === 'active',
                    'registeredOn' => $person->registered_at?->toDateString(),
                    'group' => match ($person->sex) {
                        'female' => 'Girls',
                        'male' => 'Boys',
                        default => 'Unspecified',
                    },
                ];
            }
        }

        if ($report === 'wla' && $wlaOutput === null) {
            return response()->json([
                'days' => $days,
                'rows' => $rows,
                'dailyPresent' => $dailyPresent,
                'dailyAbsent' => $dailyAbsent,
                'caseworkers' => $caseworkers,
                'sessions' => $columns->map(fn (ProgramActivity $session) => [
                    'id' => $session->id,
                    'title' => $session->title,
                    'date' => $session->activity_date->toDateString(),
                    'wla' => $session->wla_session_date !== null,
                    'closed' => $session->attendance_closed_at !== null,
                    'canScan' => ! $session->archived_at && ! $session->attendance_closed_at
                        && ! $session->attendance_check_in_paused && Gate::allows('recordAttendance', $session),
                    'canFinalize' => ! $session->archived_at && ! $session->attendance_closed_at
                        && Gate::allows('closeAttendance', $session),
                    'canCorrect' => ! $session->archived_at && Gate::allows('recordAttendance', $session),
                ]),
            ])->header('Cache-Control', 'private, no-store');
        }

        if ($wlaOutput === 'csv') {
            $includeColumnHeaders = (bool) ($layout['csv_headers'] ?? true);

            return response()->streamDownload(function () use ($month, $days, $rows, $dailyPresent, $dailyAbsent, $caseworkerName, $includeColumnHeaders): void {
                $output = fopen('php://output', 'w');
                fwrite($output, "\xEF\xBB\xBF");
                $safe = static fn (string $value): string => preg_match('/^(?:\s*[=+\-@]|[\x09\x0D\x0A])/u', $value) ? "'".$value : $value;
                $dates = $days->map(fn (int $day) => $month->day($day)->toDateString())->all();
                if (! $rows) {
                    $metadata = ['Caseworker', $safe($caseworkerName ?? 'All caseworkers'), 'Month / Year', $month->format('F Y')];
                    fputcsv($output, array_pad($metadata, $days->count() + 5, ''), ',', '"', '');
                }
                if ($includeColumnHeaders) {
                    fputcsv($output, ['No.', 'Beneficiary ID', 'Beneficiary Name', ...$dates, 'Present', 'Absent'], ',', '"', '');
                }
                foreach ($rows as $row) {
                    fputcsv($output, [
                        $row['number'], $safe($row['reference']), $safe($row['name']),
                        ...array_values($row['cells']), $row['present'], $row['absent'],
                    ], ',', '"', '');
                }
                if (! $rows) {
                    $blank = array_fill(0, $days->count() + 5, '');
                    for ($line = 0; $line < 20; $line++) {
                        fputcsv($output, $blank, ',', '"', '');
                    }
                }
                fputcsv($output, ['', '', 'Daily present total', ...array_values($dailyPresent), array_sum($dailyPresent), ''], ',', '"', '');
                fputcsv($output, ['', '', 'Daily absent total', ...array_values($dailyAbsent), '', array_sum($dailyAbsent)], ',', '"', '');
                fclose($output);
            }, 'wla-attendance-'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }

        $pages = array_chunk($rows, 20) ?: [[]];
        $pageCount = count($pages);
        if (isset($layout['pages'])) {
            $range = array_map('intval', explode('-', $layout['pages']));
            $first = $range[0];
            $last = $range[1] ?? $first;
            abort_if($last < $first || $last > $pageCount, 422, "Choose a page range between 1 and {$pageCount}.");
            $pages = array_slice($pages, $first - 1, $last - $first + 1, preserve_keys: true);
        }
        $paper = $layout['paper'] ?? 'a4';
        $perSheet = (int) ($layout['per_sheet'] ?? 1);
        $sheets = array_chunk($pages, $perSheet, preserve_keys: true);
        $marginMm = match ($layout['margins'] ?? 'default') {
            'narrow' => 5,
            'wide' => 12,
            default => 9,
        };
        $scale = (int) ($layout['scale'] ?? 100);
        $grayscale = ($layout['color'] ?? 'color') === 'grayscale';
        $showHeaders = (bool) ($layout['headers'] ?? false);
        $showBackgrounds = (bool) ($layout['backgrounds'] ?? true);
        $groups = $people->map(fn (Beneficiary $person) => match ($person->sex) {
            'female' => 'Girls',
            'male' => 'Boys',
            default => 'Unspecified',
        })->unique()->implode(', ');
        $print = $report === 'print' || $wlaOutput === 'print';
        $preview = $wlaOutput === 'preview';
        $isWla = $report === 'wla';
        $data = compact('month', 'activity', 'days', 'sheets', 'pageCount', 'perSheet', 'paper', 'marginMm', 'scale', 'grayscale', 'showHeaders', 'showBackgrounds', 'groups', 'dailyPresent', 'dailyAbsent', 'print', 'preview', 'isWla', 'caseworkerName');
        $headers = ['Cache-Control' => 'private, no-store'];

        if ($preview) {
            $headers['X-Beneficiary-Count'] = (string) count($rows);
            $headers['X-Report-Page-Count'] = (string) $pageCount;
        }

        if ($print || $preview) {
            return response()->view('activities.monthly-attendance-report', $data, 200, $headers);
        }

        return Pdf::loadView('activities.monthly-attendance-report', $data)
            ->setPaper($paper, 'landscape')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isPhpEnabled', false)
            ->download(($isWla ? 'wla-attendance-' : 'monthly-attendance-').$month->format('Y-m').'.pdf')
            ->withHeaders($headers);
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
