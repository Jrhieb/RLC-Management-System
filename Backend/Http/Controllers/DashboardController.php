<?php

namespace App\Http\Controllers;

use App\Models\ActivityAttendance;
use App\Models\AssistanceTransaction;
use App\Models\Beneficiary;
use App\Models\BeneficiaryApplication;
use App\Models\PpiHouseholdApplication;
use App\Models\ProgramActivity;
use App\Models\User;
use App\Services\CaseworkerCaseload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Ang role-aware dashboard — Director at Caseworker may magkaibang data.
 *
 * Para saan: isang entry point, pero scoped ang counts at lists per role.
 */
class DashboardController extends Controller
{
    public function index(Request $request, CaseworkerCaseload $caseload): View
    {
        Gate::authorize('viewAny', Beneficiary::class);
        Gate::authorize('viewAny', ProgramActivity::class);

        $user = $request->user();
        $isCaseworker = $user->isCaseworker();
        $caseloadData = [];
        if ($isCaseworker) {
            Gate::authorize('viewMyCaseload', Beneficiary::class);
            $caseloadData = $caseload->summary($user);
        }

        $today = Carbon::now('Asia/Manila')->startOfDay();
        $attendance = ActivityAttendance::query()->visibleTo($user);
        $applications = BeneficiaryApplication::query()
            ->when($isCaseworker, fn ($query) => $query->where('assigned_caseworker_id', $user->id));
        $newCases = (clone $applications)->whereIn('status', $isCaseworker
            ? ['for_assessment', 'needs_information'] : ['pending_review', 'under_review']);
        $ppi = PpiHouseholdApplication::query()->whereNull('beneficiary_application_id')->whereIn('status', ['submitted', 'under_review']);
        $metrics = $isCaseworker ? [
            'activeBeneficiariesCount' => $caseloadData['caseloadCounts']['active'],
            'activitiesCount' => ProgramActivity::query()->count(),
            'attendanceCount' => (clone $attendance)->count(),
            'assistanceReleasesCount' => AssistanceTransaction::query()->visibleTo($user)->count(),
            'pendingApplicationsCount' => (clone $newCases)->count(),
        ] : $this->directorMetrics($today);

        $attendanceRows = $attendance->with(['beneficiary', 'activity'])
            ->where('checked_in_at', '>=', $today->copy()->subDays(6)->utc())
            ->where('checked_in_at', '<', $today->copy()->addDay()->utc())
            ->orderByDesc('checked_in_at')->orderByDesc('id')->limit(5)->get();

        $workQueues = $isCaseworker ? [
            ['label' => 'Visits to schedule', 'count' => (clone $applications)->withAssessmentVisit(scheduled: false)->count(), 'url' => route('applications.assigned', ['queue' => 'scheduling']), 'icon' => 'calendar'],
            ['label' => 'Assessments to complete', 'count' => (clone $applications)->withAssessmentVisit(scheduled: true)->count(), 'url' => route('applications.assigned', ['queue' => 'assessment']), 'icon' => 'document'],
        ] : [
            ['label' => 'Ready to shortlist', 'count' => PpiHouseholdApplication::query()->readyToShortlist()->count(), 'url' => route('ppi-applications.index', ['queue' => 'shortlist']), 'icon' => 'document'],
            ['label' => 'Needs assignment', 'count' => PpiHouseholdApplication::query()->needsAssignment()->count(), 'url' => route('ppi-applications.index', ['queue' => 'unassigned']), 'icon' => 'users'],
            ['label' => 'Assessments to review', 'count' => (clone $applications)->whereIn('status', ['for_decision', 'orientation', 'waitlisted'])->count(), 'url' => route('program-application', ['status' => 'for_approval']), 'icon' => 'check'],
        ];
        if (! $isCaseworker) {
            $metrics['pendingApplicationsCount'] += $ppi->count();
        }

        $followUps = $applications->scheduledFollowUps()->limit(3)->get();

        $todaysActivities = ProgramActivity::query()->whereDate('activity_date', $today->toDateString())
            ->orderByRaw('start_time IS NULL')->orderBy('start_time')->orderBy('id')->limit(5)->get();
        $week = $request->query('week');
        $weekOffset = is_string($week) ? (filter_var($week, FILTER_VALIDATE_INT, ['options' => ['min_range' => -520, 'max_range' => 520]]) ?: 0) : 0;
        $calendarMonth = $today->copy()->startOfWeek()->addWeeks($weekOffset)->startOfMonth();
        $requestedMonth = $request->query('month');
        if (is_string($requestedMonth) && preg_match('/\A[1-9][0-9]{3}-(0[1-9]|1[0-2])\z/', $requestedMonth)) {
            $calendarMonth = Carbon::parse($requestedMonth.'-01', 'Asia/Manila');
        } elseif ($weekOffset === 0) {
            $calendarMonth = $today->copy()->startOfMonth();
        }

        $calendarActivities = ProgramActivity::query()
            ->where('activity_date', '>=', $calendarMonth->toDateString())
            ->where('activity_date', '<', $calendarMonth->copy()->addMonth()->toDateString())
            ->orderBy('activity_date')->orderByRaw('start_time IS NULL')->orderBy('start_time')->orderBy('id')
            ->get(['id', 'activity_date', 'title', 'start_time', 'location', 'description'])
            ->groupBy(fn (ProgramActivity $activity): string => $activity->activity_date->toDateString());

        $areas = ['physical' => 'Physical', 'cognitive' => 'Cognitive', 'socio_emotional' => 'Socio-emotional', 'spiritual' => 'Spiritual'];
        $range = $request->query('range');
        $range = in_array($range, ['3', '6', '12'], true) ? (int) $range : 6;
        $tab = $request->query('tab');
        $tab = in_array($tab, ['recent', 'upcoming', 'pending'], true) ? $tab : 'recent';
        $area = $request->query('area');
        $area = is_string($area) && isset($areas[$area]) ? $area : null;
        $dashboardFilters = ['range' => $range, 'tab' => $tab, 'area' => $area, 'week' => $weekOffset];
        if ($requestedMonth === $calendarMonth->format('Y-m')) {
            $dashboardFilters['month'] = $requestedMonth;
        }

        $monthStart = $today->copy()->startOfMonth();
        $previousStart = $monthStart->copy()->subMonth();
        $previousEnd = $previousStart->copy()->addDays(min($today->day, $previousStart->daysInMonth));
        $tomorrow = $today->copy()->addDay();
        $activitiesThisMonth = ProgramActivity::query()
            ->where('activity_date', '>=', $monthStart->toDateString())
            ->where('activity_date', '<', $tomorrow->toDateString())->count();
        $previousActivities = ProgramActivity::query()
            ->where('activity_date', '>=', $previousStart->toDateString())
            ->where('activity_date', '<', $previousEnd->toDateString())->count();
        $assistance = AssistanceTransaction::query()->visibleTo($user);
        $assistanceDistribution = (clone $assistance)
            ->where('released_at', '>=', $monthStart->copy()->utc())
            ->where('released_at', '<', $tomorrow->copy()->utc())
            ->groupBy('category')->selectRaw('category, count(*) as releases')
            ->orderByDesc('releases')->orderBy('category')->pluck('releases', 'category')->map(fn ($count): int => (int) $count);
        $previousAssistance = $assistance
            ->where('released_at', '>=', $previousStart->copy()->utc())
            ->where('released_at', '<', $previousEnd->copy()->utc())->count();
        $participation = $this->monthlyParticipation($user, $monthStart, $tomorrow, $range);

        $dashboardActivities = collect();
        if ($tab !== 'pending') {
            $upcoming = $tab === 'upcoming';
            $direction = $upcoming ? 'asc' : 'desc';
            $dashboardActivities = ProgramActivity::query()
                ->where('activity_date', $upcoming ? '>=' : '<', $tomorrow->toDateString())
                ->when($area, fn ($query) => $query->where('development_area', $area))
                ->withCount(['attendances' => fn ($query) => $query->visibleTo($user)])
                ->withCasts(['attendances_count' => 'integer'])
                ->orderBy('activity_date', $direction)->orderBy('start_time', $direction)->orderBy('id', $direction)
                ->limit(8)->get();
        }

        return view($isCaseworker ? 'dashboard.caseworker' : 'dashboard', $metrics + $caseloadData
            + compact('isCaseworker', 'today', 'weekOffset', 'calendarMonth', 'calendarActivities', 'attendanceRows', 'todaysActivities', 'workQueues', 'followUps',
                'areas', 'dashboardFilters', 'activitiesThisMonth', 'previousActivities', 'assistanceDistribution', 'previousAssistance', 'participation', 'dashboardActivities'));
    }

    /** @return list<array{label: string, count: int}> */
    private function monthlyParticipation(User $user, Carbon $monthStart, Carbon $tomorrow, int $range): array
    {
        $start = $monthStart->copy()->subMonths($range - 1);
        $query = ActivityAttendance::query()->visibleTo($user)->toBase()
            ->where('checked_in_at', '>=', $start->copy()->utc())
            ->where('checked_in_at', '<', $tomorrow->copy()->utc());
        $months = [];
        for ($index = 0; $index < $range; $index++) {
            $month = $start->copy()->addMonths($index);
            $months[] = $month;
            $query->selectRaw("count(case when checked_in_at >= ? and checked_in_at < ? then 1 end) as month_{$index}", [
                $month->copy()->utc(), $month->copy()->addMonth()->utc(),
            ]);
        }
        $counts = $query->first();

        return array_map(fn (Carbon $month, int $index): array => [
            'label' => $month->format('M Y'),
            'count' => (int) $counts->{"month_{$index}"},
        ], $months, array_keys($months));
    }

    private function directorMetrics(Carbon $today): array
    {
        $metrics = Cache::remember('staff-dashboard:metrics:v2:'.$today->toDateString(), 30, fn (): array => [
            'activeBeneficiariesCount' => Beneficiary::query()->where('status', 'active')->count(),
            'activitiesCount' => ProgramActivity::query()->count(),
            'attendanceCount' => ActivityAttendance::query()->count(),
            'assistanceReleasesCount' => AssistanceTransaction::query()->count(),
            'pendingApplicationsCount' => BeneficiaryApplication::query()->whereIn('status', ['pending_review', 'under_review'])->count(),
            'attendanceTrend' => $this->attendanceTrend($today)->all(),
        ]);

        $metrics['attendanceTrend'] = collect($metrics['attendanceTrend']);

        return $metrics;

    }

    public function caseload(Request $request, CaseworkerCaseload $caseload): JsonResponse
    {
        Gate::authorize('viewMyCaseload', Beneficiary::class);
        $summary = $caseload->summary($request->user());

        return response()->json([
            'counts' => $summary['caseloadCounts'],
            'preview' => view('dashboard.partials.caseload-preview', $summary)->render(),
        ])->withHeaders(['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return SupportCollection<int, array{label: string, date: string, count: int}> */
    private function attendanceTrend(Carbon $today): SupportCollection
    {
        $firstDay = $today->copy()->subDays(6);
        $query = ActivityAttendance::query()->toBase()
            ->where('checked_in_at', '>=', $firstDay->copy()->utc())
            ->where('checked_in_at', '<', $today->copy()->addDay()->utc());

        $days = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $day = $firstDay->copy()->addDays($offset);
            $days[] = $day;
            $query->selectRaw("count(case when checked_in_at >= ? and checked_in_at < ? then 1 end) as day_{$offset}", [
                $day->copy()->utc(),
                $day->copy()->addDay()->utc(),
            ]);
        }

        $counts = $query->first();

        return collect($days)->map(fn (Carbon $day, int $offset): array => [
            'label' => $day->format('D'),
            'date' => $day->format('M j'),
            'count' => (int) $counts->{"day_{$offset}"},
        ]);
    }
}
