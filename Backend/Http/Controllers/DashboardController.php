<?php

namespace App\Http\Controllers;

use App\Models\ActivityAttendance;
use App\Models\AssistanceTransaction;
use App\Models\Beneficiary;
use App\Models\BeneficiaryApplication;
use App\Models\PpiHouseholdApplication;
use App\Models\ProgramActivity;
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
            ['label' => 'Assessments to review', 'count' => (clone $applications)->where('status', 'for_decision')->count(), 'url' => route('applications.index', ['queue' => 'assessment']), 'icon' => 'check'],
        ];
        if (! $isCaseworker) {
            $metrics['pendingApplicationsCount'] += $ppi->count();
        }

        $followUps = $applications->scheduledFollowUps()->limit(3)->get();

        $todaysActivities = ProgramActivity::query()->whereDate('activity_date', $today->toDateString())
            ->orderByRaw('start_time IS NULL')->orderBy('start_time')->orderBy('id')->limit(5)->get();
        $week = $request->query('week');
        $weekOffset = is_string($week) ? (filter_var($week, FILTER_VALIDATE_INT, ['options' => ['min_range' => -520, 'max_range' => 520]]) ?: 0) : 0;

        return view($isCaseworker ? 'dashboard.caseworker' : 'dashboard', $metrics + $caseloadData
            + compact('isCaseworker', 'today', 'weekOffset', 'attendanceRows', 'todaysActivities', 'workQueues', 'followUps'));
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
            'date' => $day->format('M d'),
            'count' => (int) $counts->{"day_{$offset}"},
        ]);
    }
}
