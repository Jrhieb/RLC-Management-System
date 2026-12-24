<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationStage;
use App\Enums\PpiApplicationStatus;
use App\Models\Beneficiary;
use App\Models\BeneficiaryApplication;
use App\Models\PpiHouseholdApplication;
use App\Models\User;
use App\Services\AccountNotificationService;
use App\Services\ApplicationEmailService;
use App\Services\ApplicationEnrollment;
use App\Services\ApplicationStageService;
use App\Services\ApplicationSummary;
use App\Services\ApplicationUndo;
use App\Services\ApplicationWorkspace;
use App\Services\PpiApplicationStatusService;
use App\Services\PpiScoringService;
use App\Services\RetentionDueDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Ang application review queue — list, show, at staff actions.
 *
 * Para saan: dito dumadaan ang assessment at decision bago maging beneficiary.
 */
class BeneficiaryApplicationController extends Controller
{
    public function index(Request $request, ApplicationWorkspace $workspace): Response|RedirectResponse
    {
        Gate::authorize('viewAny', BeneficiaryApplication::class);
        if (! in_array($request->query('queue'), ['unassigned', 'scheduled-follow-ups'], true)) {
            return redirect()->route('program-application', $request->query('queue') === 'assessment' ? ['status' => ApplicationStage::ForApproval->value] : []);
        }
        $query = BeneficiaryApplication::query()->with(['ppiApplication', 'assignedCaseworker']);
        if ($request->query('queue') === 'unassigned') {
            $query->whereNull('assigned_caseworker_id')->whereIn('status', ['pending_review', 'under_review']);
        } elseif ($request->query('queue') === 'scheduled-follow-ups') {
            $query->scheduledFollowUps();
        }
        $summary = $workspace->prepare($request, $query);
        $applications = $query->latest('beneficiary_applications.created_at')->paginate(15)->withQueryString();

        return response()->view('applications.index', $summary + compact('applications'))->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, BeneficiaryApplication $application): Response|JsonResponse
    {
        Gate::authorize('view', $application);
        if ($request->expectsJson()) {
            $application->load(['assignedCaseworker', 'ppiApplication']);

            return response()->json(['sections' => ApplicationSummary::sections($application, $application->ppiApplication)])
                ->header('Cache-Control', 'private, no-store');
        }

        $application->load(['assignedCaseworker', 'ppiApplication.answers']);
        $history = DB::table('beneficiary_application_audits as audits')->leftJoin('users', 'users.id', '=', 'audits.actor_id')
            ->where('audits.beneficiary_application_id', $application->id)
            ->orderByDesc('audits.created_at')->orderByDesc('audits.id')
            ->get(['audits.event', 'audits.status', 'audits.created_at', 'users.name as actor_name']);

        $caseworkers = User::query()->eligibleCaseworkers()->orderBy('name')->get(['id', 'name']);
        $contacts = DB::table('application_contacts')->leftJoin('users', 'users.id', '=', 'application_contacts.actor_id')
            ->where('application_contacts.beneficiary_application_id', $application->id)
            ->orderByDesc('application_contacts.contact_at')
            ->select('application_contacts.*', 'users.name as actor_name')->get();
        $emails = DB::table('application_emails')->where('beneficiary_application_id', $application->id)->latest()->get();
        $appointments = DB::table('application_appointments')->where('beneficiary_application_id', $application->id)->latest()->get();

        $rounds = collect();
        if ($application->ppiApplication && Gate::allows('viewAny', BeneficiaryApplication::class)) {
            $rounds = DB::table('ppi_intake_rounds')->whereNull('finalized_at')->orderByDesc('id')->get();
        }
        $beneficiary = $application->beneficiary_id === null ? null : Beneficiary::find($application->beneficiary_id);
        $canViewBeneficiary = $beneficiary !== null && Gate::allows('view', $beneficiary);

        return response()->view('applications.show', compact('application', 'caseworkers', 'contacts', 'emails', 'appointments', 'beneficiary', 'canViewBeneficiary', 'rounds', 'history'))->header('Cache-Control', 'private, no-store');
    }

    public function assigned(Request $request, ApplicationWorkspace $workspace): Response
    {
        abort_unless($request->user()->isEligibleCaseworker(), 403);
        $query = BeneficiaryApplication::query()->with(['ppiApplication', 'assignedCaseworker'])->where('assigned_caseworker_id', $request->user()->id);
        $visits = DB::table('application_appointments')->select('beneficiary_application_id')->whereNull('cancelled_at');
        $today = now('Asia/Manila')->startOfDay();
        switch ($request->query('queue')) {
            case 'today':
                $visits->selectRaw('min(scheduled_at) as visit_at')
                    ->where('scheduled_at', '>=', $today->copy()->utc())
                    ->where('scheduled_at', '<', $today->copy()->addDay()->utc())
                    ->groupBy('beneficiary_application_id');
                $query->joinSub($visits, 'visits', 'visits.beneficiary_application_id', '=', 'beneficiary_applications.id')
                    ->select('beneficiary_applications.*', 'visits.visit_at')
                    ->whereIn('status', ['for_assessment', 'needs_information'])->orderBy('visits.visit_at');
                break;
            case 'scheduling':
                $query->withAssessmentVisit(scheduled: false);
                break;
            case 'assessment':
                $query->withAssessmentVisit(scheduled: true);
                break;
            case 'scheduled-follow-ups':
                $query->scheduledFollowUps();
                break;
            case 'follow-up':
                $query->whereIn('status', ['for_assessment', 'needs_information'])->where(function ($query) use ($today): void {
                    $query->where('status', 'needs_information')->orWhereIn('id', DB::table('application_contacts')
                        ->select('beneficiary_application_id')->whereDate('follow_up_on', '<=', $today->toDateString()));
                });
                break;
        }
        $summary = $workspace->prepare($request, $query);
        $applications = $query->latest('beneficiary_applications.created_at')->paginate(15)->withQueryString();

        return response()->view('applications.index', $summary + compact('applications'))->header('Cache-Control', 'private, no-store');
    }

    public function assign(Request $request, BeneficiaryApplication $application): RedirectResponse|JsonResponse
    {
        Gate::authorize('viewAny', BeneficiaryApplication::class);
        $data = $request->validate(['caseworker_id' => ['required', 'integer']]);
        DB::transaction(function () use ($application, $data, $request): void {
            $record = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
            abort_unless(in_array($record->status, ['pending_review', 'under_review', 'for_assessment', 'needs_information'], true), 409);
            $worker = User::query()->eligibleCaseworkers()->lockForUpdate()->findOrFail($data['caseworker_id']);
            $this->assignCaseworker($record, $worker, $request->user());
        }, 3);
        if ($request->expectsJson()) {
            return $this->assignedResponse($application);
        }

        return back()->with('status', 'Caseworker assigned.');
    }

    public function assignPpi(Request $request, PpiHouseholdApplication $application, PpiApplicationStatusService $statuses): RedirectResponse|JsonResponse
    {
        Gate::authorize('viewAny', BeneficiaryApplication::class);
        $data = $request->validate(['caseworker_id' => ['required', 'integer'], 'from_list' => ['sometimes', 'boolean']]);

        DB::transaction(function () use ($application, $request, $data, $statuses): void {
            $household = PpiHouseholdApplication::query()->lockForUpdate()->findOrFail($application->id);
            abort_unless($household->canAssignCaseworker(), 409);

            $case = $statuses->beginAssessment($household, $request->user());
            $record = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($case->id);
            abort_unless(in_array($record->status, ['pending_review', 'under_review', 'for_assessment', 'needs_information'], true), 409);
            $worker = User::query()->eligibleCaseworkers()->lockForUpdate()->findOrFail($data['caseworker_id']);
            $this->assignCaseworker($record, $worker, $request->user());
        }, 3);

        if ($request->expectsJson()) {
            return $this->assignedResponse($application->refresh()->beneficiaryApplication()->firstOrFail());
        }

        $redirect = $request->boolean('from_list') ? back() : redirect()->route('ppi-applications.show', $application);

        return $redirect->with('status', 'Caseworker assigned.');
    }

    private function assignedResponse(BeneficiaryApplication $application): JsonResponse
    {
        return response()->json(['message' => 'Caseworker assigned.', 'undo' => app(ApplicationUndo::class)->url($application)]);
    }

    private function assignCaseworker(BeneficiaryApplication $record, User $worker, User $actor): void
    {
        if ($record->assigned_caseworker_id === $worker->id) {
            return;
        }

        $original = $record->getRawOriginal();
        $record->assigned_caseworker_id = $worker->id;
        $record->caseworker_review_status = null;
        if (in_array($record->status, ['pending_review', 'under_review'], true)) {
            $record->status = 'for_assessment';
        }
        $record->save();
        $auditId = DB::table('beneficiary_application_audits')->insertGetId([
            'beneficiary_application_id' => $record->id, 'actor_id' => $actor->id,
            'event' => 'assigned', 'status' => $record->status, 'created_at' => now(),
        ]);
        app(AccountNotificationService::class)->applicationAssigned($record, $worker, $auditId);
        app(ApplicationUndo::class)->remember($record, $original, $actor, $auditId);
    }

    public function assess(Request $request, BeneficiaryApplication $application): RedirectResponse
    {
        Gate::authorize('view', $application);
        abort_unless($request->user()->isEligibleCaseworker(), 403);
        $draft = $application->ppiApplication && $request->boolean('draft');
        $required = $draft ? 'nullable' : 'required';
        $data = $request->validate([
            'findings' => [$required, 'string', 'max:10000'],
            'recommendation' => [$required, 'string', 'max:5000'],
            'answers' => [$application->ppiApplication && ! $draft ? 'required' : 'nullable', 'array', 'max:10'],
            'answers.*.question_id' => ['required', 'integer', 'distinct'],
            'answers.*.option_id' => [$required, 'integer'],
        ]);
        DB::transaction(function () use ($application, $data, $request): void {
            $record = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
            abort_unless($record->assigned_caseworker_id === $request->user()->id && $request->user()->isEligibleCaseworker(), 403);
            abort_unless(in_array($record->status, ['for_assessment', 'needs_information'], true), 409);
            if ($record->ppiApplication) {
                $answers = array_values(array_filter($data['answers'] ?? [], fn (array $answer): bool => isset($answer['option_id'])));
                if (! $request->boolean('draft')) {
                    $result = app(PpiScoringService::class)->score($record->ppiApplication->scorecard, $answers);
                    $record->verified_ppi_score = $result->score;
                }
                $record->verified_answers = $answers;
                if ($request->boolean('draft')) {
                    $record->verified_ppi_score = null;
                }
            }
            $record->assessment_findings = $data['findings'] ?? null;
            $record->assessment_recommendation = $data['recommendation'] ?? null;
            if ($record->ppiApplication && $request->boolean('draft')) {
                $record->save();

                return;
            }
            if ($record->ppiApplication?->status === PpiApplicationStatus::UnderReview) {
                app(PpiApplicationStatusService::class)->transition($record->ppiApplication, PpiApplicationStatus::AssessmentComplete, $request->user(), 'Verified household assessment submitted.');
            }
            $record->status = 'for_decision';
            if ($record->retention_classification === 'incomplete') {
                $record->retention_classification = null;
                $record->retention_due_at = null;
            }
            $record->save();
            $auditId = DB::table('beneficiary_application_audits')->insertGetId(['beneficiary_application_id' => $record->id, 'actor_id' => $request->user()->id, 'event' => 'assessment_submitted', 'status' => $record->status, 'created_at' => now()]);
            app(AccountNotificationService::class)->applicationReadyForReview($record, $request->user(), $auditId);
        });

        return back()->with('status', $draft ? 'Assessment draft saved.' : 'Assessment submitted for Director decision.')
            ->with('application_section', 'assessment-form');
    }

    public function review(Request $request, BeneficiaryApplication $application): RedirectResponse
    {
        Gate::authorize('view', $application);
        $director = Gate::allows('viewAny', BeneficiaryApplication::class);
        DB::transaction(function () use ($application, $request, $director): void {
            $record = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
            abort_unless($director || ($record->assigned_caseworker_id === $request->user()->id && $request->user()->isEligibleCaseworker()), 403);
            $screening = $director && $record->assigned_caseworker_id === null;
            abort_unless($screening
                ? isset(BeneficiaryApplication::SCREENING_STATUSES[$record->status])
                : in_array($record->status, ['for_assessment', 'needs_information'], true), 409);
            $options = $screening ? BeneficiaryApplication::SCREENING_STATUSES : BeneficiaryApplication::CASEWORKER_REVIEW_STATUSES;
            $data = $request->validate(['review_status' => [$screening ? 'nullable' : 'required', 'in:'.implode(',', array_keys($options))]]);
            $status = $data['review_status'] ?? 'under_review';
            if ($screening) {
                $record->status = $status;
            } else {
                $record->caseworker_review_status = $status;
            }
            if (! $record->isDirty()) {
                return;
            }
            $record->save();
            DB::table('beneficiary_application_audits')->insert([
                'beneficiary_application_id' => $record->id,
                'actor_id' => $request->user()->id,
                'event' => $screening ? 'review_status_changed' : 'caseworker_'.$status,
                'status' => $record->status,
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Review status saved.')->with('application_section', 'assessment');
    }

    public function undo(Request $request, BeneficiaryApplication $application, ApplicationUndo $undo): JsonResponse
    {
        Gate::authorize('view', $application);
        $undo->undo($application, $request->user());

        return response()->json(['message' => 'Change undone.']);
    }

    public function updateStatus(Request $request, BeneficiaryApplication $application, ApplicationStageService $stages, ApplicationUndo $undo): RedirectResponse|JsonResponse
    {
        Gate::authorize('view', $application);
        $data = $request->validate([
            'status' => ['required', Rule::enum(ApplicationStage::class)],
            'note' => ['nullable', 'string', 'max:3000'],
        ]);
        $stage = ApplicationStage::from($data['status']);
        $record = $stages->change($application, $stage, $request->user(), $data['note'] ?? null);
        $message = $stage === ApplicationStage::Approved
            ? 'Application approved. The applicant is now a beneficiary.'
            : 'Status changed to '.$stage->label().'.';

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'stage' => ApplicationStage::fromCase($record)->value, 'undo' => $undo->url($record)])
            : back()->with('status', $message);
    }

    public function requestInformation(Request $request, BeneficiaryApplication $application): RedirectResponse
    {
        Gate::authorize('view', $application);
        abort_unless($request->user()->isEligibleCaseworker(), 403);
        $data = $request->validate(['findings' => ['required', 'string', 'max:10000'], 'applicant_message' => [$application->preferred_contact === 'email' ? 'required' : 'nullable', 'string', 'max:3000']]);
        DB::transaction(function () use ($application, $request, $data): void {
            $record = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
            abort_unless($record->assigned_caseworker_id === $request->user()->id && $request->user()->isEligibleCaseworker(), 403);
            abort_unless($record->status === 'for_assessment', 409);
            $record->information_needed = $data['findings'];
            $record->status = 'needs_information';
            $record->caseworker_review_status = 'needs_follow_up';
            $record->startIncompleteRetention();
            $record->save();
            $auditId = DB::table('beneficiary_application_audits')->insertGetId(['beneficiary_application_id' => $record->id, 'actor_id' => $request->user()->id, 'event' => 'information_needed', 'status' => $record->status, 'created_at' => now()]);
            app(ApplicationEmailService::class)->record($record, 'information:'.$auditId, 'information_needed', 'More information needed', $data['applicant_message'] ?? '', $request->user()->id);
        });

        return back()->with('status', 'Information needed was recorded.')->with('application_section', 'information');
    }

    public function decide(Request $request, BeneficiaryApplication $application): RedirectResponse
    {
        Gate::authorize('viewAny', BeneficiaryApplication::class);
        $data = $request->validate([
            'decision' => ['required', 'in:approved,waitlisted,declined'],
            'applicant_name' => ['nullable', 'string', 'max:255'],
            'applicant_message' => [$application->preferred_contact === 'email' && in_array($request->input('decision'), ['approved', 'declined'], true) ? 'required' : 'nullable', 'string', 'max:3000'],
        ]);
        $beneficiary = DB::transaction(function () use ($application, $request, $data): ?Beneficiary {
            $record = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
            abort_if($record->ppiApplication, 409);
            if ($data['decision'] === 'approved' && $record->beneficiary_id !== null) {
                return Beneficiary::findOrFail($record->beneficiary_id);
            }
            abort_unless($record->status === 'for_decision', 409);
            $record->status = $data['decision'];
            if ($record->status === 'declined') {
                $record->retention_classification = 'declined';
                $record->retention_due_at = app(RetentionDueDate::class)->calculate('declined', now()->toImmutable());
            } elseif ($record->status === 'approved') {
                $record->retention_classification = 'approved';
                $record->retention_due_at = null;
            }
            $record->save();
            DB::table('beneficiary_application_audits')->insert(['beneficiary_application_id' => $record->id, 'actor_id' => $request->user()->id, 'event' => 'decision', 'status' => $record->status, 'created_at' => now()]);
            if ($record->status === 'approved') {
                return app(ApplicationEnrollment::class)->enrollApproved($record, $request->user(), $data['applicant_name'] ?? null, $data['applicant_message'] ?? null);
            }
            $message = match ($record->status) {
                'waitlisted' => 'Your application has been waitlisted. Acceptance is not guaranteed.',
                'declined' => $data['applicant_message'] ?? '',
            };
            app(ApplicationEmailService::class)->record($record, 'decision:'.$record->status, $record->status, 'Application decision', $message, $request->user()->id);

            return null;
        }, 3);

        return $beneficiary === null
            ? back()->with('status', 'Decision recorded.')
            : redirect()->route('beneficiaries.index', ['search' => $beneficiary->beneficiary_id])->with('success', 'Applicant approved and enrolled.');
    }
}
