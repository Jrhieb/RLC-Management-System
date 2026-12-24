<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationStage;
use App\Enums\PpiApplicationStatus;
use App\Http\Requests\StorePpiApplicationRequest;
use App\Http\Requests\UpdatePpiApplicationStatusRequest;
use App\Http\Resources\PpiHouseholdApplicationResource;
use App\Models\Beneficiary;
use App\Models\BeneficiaryApplication;
use App\Models\PpiDirectorNotification;
use App\Models\PpiHouseholdApplication;
use App\Models\PpiQuestion;
use App\Models\User;
use App\Services\ApplicationStageService;
use App\Services\ApplicationSummary;
use App\Services\ApplicationWorkspace;
use App\Services\PpiApplicationStatusService;
use App\Services\PpiApplicationSubmissionService;
use App\Services\PpiGuardianResultDelivery;
use App\Services\PpiScorecardResolver;
use App\Services\PpiScoringService;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ang PPI application endpoints — public submission at staff review.
 *
 * Para saan: controller lang 'to; 'yung scoring at status rules, nasa services.
 */
class PpiApplicationController extends Controller
{
    public function application(Request $request, PpiScorecardResolver $scorecards): Response
    {
        $user = $request->user();
        if (! $request->boolean('public') && $user?->canAccessStaff()
            && (Gate::allows('viewAny', BeneficiaryApplication::class) || $user->isEligibleCaseworker())) {
            return $this->applicationSheet($request);
        }

        $definition = json_decode(file_get_contents(database_path('seeders/philippines-ppi-2018.json')), true, flags: JSON_THROW_ON_ERROR);
        $stagingIntake = PpiScorecardResolver::staging();
        $scorecard = $scorecards->intakeConfigured() && $scorecards->allowsApplicant($request->user()) ? $scorecards->active() : null;
        $intakeOpen = $scorecards->readyScorecard($scorecard);
        $submissionKey = null;

        if ($intakeOpen) {
            $submissionKey = (string) Str::uuid();
            $openedForms = $request->session()->get('ppi_opened_forms', []);
            $request->session()->put('ppi_opened_forms', array_slice([...$openedForms, $submissionKey], -10));
        }

        $guidance = array_column($definition['questions'], 'guidance', 'code');
        $questions = $intakeOpen
            ? $scorecard->questions->map(fn (PpiQuestion $question): array => [
                'id' => $question->id,
                'prompt' => $question->prompt,
                'guidance' => $guidance[$question->code] ?? null,
                'options' => $question->options->map->only(['id', 'label'])->all(),
            ])->all()
            : array_map(fn (array $question): array => [
                'id' => $question['code'],
                'prompt' => $question['prompt'],
                'guidance' => $question['guidance'] ?? null,
                'options' => array_map(fn (array $option): array => ['id' => $option['code'], 'label' => $option['label']], $question['options']),
            ], $definition['questions']);

        $contactPreferences = PpiGuardianResultDelivery::preferences();

        return response()->view('public.application', compact('intakeOpen', 'stagingIntake', 'submissionKey', 'questions', 'contactPreferences'))
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'same-origin');
    }

    /**
     * Adds this query's totals to the counts, and returns the stored statuses that show as the wanted stage.
     *
     * @param  callable(string): ApplicationStage  $stageOf
     * @param  array<string, int>  $counts
     * @return list<string>
     */
    private function countStages(QueryBuilder $query, callable $stageOf, ?string $wanted, array &$counts): array
    {
        $matches = [];
        foreach ($query->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status') as $status => $total) {
            $stage = $stageOf((string) $status)->value;
            $counts[$stage] = ($counts[$stage] ?? 0) + (int) $total;
            if ($stage === $wanted) {
                $matches[] = (string) $status;
            }
        }

        return $matches;
    }

    private function applicationSheet(Request $request): Response
    {
        if (! $request->expectsJson()) {
            $reference = $request->query('open');
            if (is_string($reference) && $reference !== '' && strlen($reference) <= 255) {
                PpiDirectorNotification::query()->forRecipient($request->user())->unread()
                    ->whereHas('application', fn ($query) => $query->where(fn ($match) => $match->where('reference', $reference)->orWhere('legacy_reference', $reference)))
                    ->update(['read_at' => now()]);
            }

            return response()->view('activities.wla', ['applicationSheet' => true])->header('Cache-Control', 'private, no-store');
        }

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(ApplicationStage::class)],
        ]);
        $user = $request->user();
        $director = Gate::allows('viewAny', BeneficiaryApplication::class);
        $people = Beneficiary::query()->visibleTo($user);
        $search = trim($filters['q'] ?? '');
        $pattern = '%'.$search.'%';
        $applications = BeneficiaryApplication::query()
            ->when(! $director, fn ($query) => $query->where('assigned_caseworker_id', $user->id))
            ->when($search !== '', function ($query) use ($people, $pattern): void {
                $query->where(function ($matches) use ($people, $pattern): void {
                    $matches->whereLike('reference', $pattern)->orWhereIn('beneficiary_id', (clone $people)->where(
                        fn ($linked) => $linked->whereLike('beneficiary_id', $pattern)->orWhereLike('full_name', $pattern),
                    )->select('id'))->orWhereHas('ppiApplication', fn ($household) => $household
                        ->whereLike('reference', $pattern)->orWhereLike('legacy_reference', $pattern)->orWhereLike('child_first_name', $pattern)->orWhereLike('child_last_name', $pattern)
                        ->orWhereLike(DB::raw("concat(child_first_name, ' ', child_last_name)"), $pattern));
                });
            });
        $wanted = $filters['status'] ?? null;
        $counts = [];
        $caseStatuses = $this->countStages((clone $applications)->toBase(), ApplicationStage::fromCaseStatus(...), $wanted, $counts);
        if ($wanted) {
            $applications->whereIn('status', $caseStatuses);
        }
        $keys = (clone $applications)->selectRaw('id, created_at, 0 as intake')->toBase();
        $intake = PpiHouseholdApplication::query()->whereNull('beneficiary_application_id');
        if (Gate::allows('viewAny', PpiHouseholdApplication::class)) {
            $intake->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                ->whereLike('reference', $pattern)->orWhereLike('legacy_reference', $pattern)
                ->orWhereLike(DB::raw("concat(child_first_name, ' ', child_last_name)"), $pattern)));
            $intakeStatuses = $this->countStages((clone $intake)->toBase(), fn (string $status): ApplicationStage => ApplicationStage::fromIntake(PpiApplicationStatus::from($status)), $wanted, $counts);
            if ($wanted) {
                $intake->whereIn('status', $intakeStatuses);
            }
            $keys->unionAll((clone $intake)->selectRaw('id, created_at, 1 as intake')->toBase());
        }

        $page = DB::query()->fromSub($keys, 'sheet_rows')
            ->orderByDesc('created_at')->orderBy('intake')->orderByDesc('id')->paginate(20);
        $pageKeys = $page->getCollection();
        $caseRows = $applications->whereKey($pageKeys->reject(fn (object $key): bool => (bool) $key->intake)->pluck('id')->all())
            ->with(['ppiApplication', 'assignedCaseworker:id,name'])->get()->keyBy('id');
        $intakeRows = $intake->whereKey($pageKeys->filter(fn (object $key): bool => (bool) $key->intake)->pluck('id')->all())->get()->keyBy('id');
        $linkedPeople = $people->whereIn('id', $caseRows->pluck('beneficiary_id')->filter())
            ->get(['id', 'beneficiary_id', 'full_name', 'sex'])->keyBy('id');
        $stages = app(ApplicationStageService::class);
        $user = $request->user();
        $rows = $pageKeys->map(function ($key) use ($caseRows, $intakeRows, $linkedPeople, $stages, $user, $director): ?array {
            if ($key->intake) {
                $household = $intakeRows->get($key->id);
                if (! $household) {
                    return null;
                }

                return [
                    'id' => -$household->id,
                    'detailsUrl' => route('ppi-applications.show', ['application' => $household, 'sheet' => 1], absolute: false),
                    'reference' => null,
                    'applicationReference' => $household->reference,
                    'name' => trim($household->child_first_name.' '.$household->child_last_name),
                    'sex' => ucfirst($household->child_sex ?? ''),
                    'area' => $household->barangay,
                    'submittedOn' => ($household->submitted_at ?? $household->created_at)?->timezone('Asia/Manila')->format('M j, Y'),
                    'caseworker' => null,
                    'caseworkerId' => null,
                    'assignUrl' => $director && $household->canAssignCaseworker() ? route('ppi-applications.assign', $household, absolute: false) : null,
                    'status' => ['stage' => ($stage = ApplicationStage::fromIntake($household->status))->value, 'label' => $stage->label(), 'options' => []],
                ];
            }

            $item = $caseRows->get($key->id);
            if (! $item) {
                return null;
            }

            $person = $linkedPeople->get($item->beneficiary_id);
            $household = $item->ppiApplication;

            return [
                'id' => $item->id,
                'detailsUrl' => route('applications.show', $item, absolute: false),
                'reference' => $person?->beneficiary_id,
                'applicationReference' => $item->contactReference(),
                'name' => $person?->full_name ?? (trim($household?->child_first_name.' '.$household?->child_last_name) ?: $item->guardian_name),
                'sex' => ucfirst($person?->sex ?? $household?->child_sex ?? ''),
                'area' => $item->barangay ?: $household?->barangay,
                'submittedOn' => ($household->submitted_at ?? $item->created_at)?->timezone('Asia/Manila')->format('M j, Y'),
                'caseworker' => $item->assignedCaseworker?->name,
                'caseworkerId' => $item->assigned_caseworker_id,
                'assignUrl' => $director && in_array($item->status, ['pending_review', 'under_review', 'for_assessment', 'needs_information'], true)
                    ? route('applications.assign', $item, absolute: false) : null,
                'status' => $stages->menu($item, $user),
            ];
        })->filter()->values();

        return response()->json([
            'rows' => $rows,
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
            'total' => $page->total(),
            'counts' => collect(ApplicationStage::cases())->map(fn (ApplicationStage $stage): array => [
                'value' => $stage->value, 'label' => $stage->label(), 'count' => $counts[$stage->value] ?? 0,
            ])->filter(fn (array $stage): bool => $stage['count'] > 0 || $stage['value'] === $wanted)->values(),
            'caseworkers' => $director ? User::query()->eligibleCaseworkers()->withCount('assignedBeneficiaries')->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $worker): array => ['id' => $worker->id, 'name' => $worker->name, 'assigned' => $worker->assigned_beneficiaries_count]) : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(
        StorePpiApplicationRequest $request,
        PpiScoringService $scoring,
        PpiApplicationSubmissionService $submissions,
    ): JsonResponse {
        $data = $request->validated();
        $sessionKey = $request->session()->get('ppi_submission_key');
        abort_unless(
            in_array($data['submission_key'], $request->session()->get('ppi_opened_forms', []), true)
            || (is_string($sessionKey) && hash_equals($sessionKey, $data['submission_key'])),
            403,
        );

        $formResults = $request->session()->get('ppi_screening_dates', []);
        $reapplyOn = $formResults[$data['submission_key']] ?? null;
        if (is_string($reapplyOn) && $reapplyOn > today()->toDateString()) {
            return $this->cooldownResponse($reapplyOn, 200);
        }
        $existing = PpiHouseholdApplication::withTrashed()
            ->where('submission_key', $data['submission_key'])
            ->first();

        if ($existing !== null) {
            return $this->submissionResponse($existing, 200);
        }

        $scorecard = $request->attributes->get('ppi_scorecard');
        abort_if($scorecard === null, 503, 'PPI scorecard is not configured.');

        $score = $scoring->score($scorecard, $data['answers']);
        $application = $submissions->submit($data, $scorecard, $score);
        if (is_array($application)) {
            $formResults[$data['submission_key']] = $application['reapply_on'];
            $request->session()->put('ppi_screening_dates', array_slice($formResults, -10, preserve_keys: true));

            return $this->cooldownResponse($application['reapply_on'], $application['created'] ? 201 : 200);
        }

        return $this->submissionResponse($application, $application->wasRecentlyCreated ? 201 : 200);
    }

    private function cooldownResponse(string $reapplyOn, int $status): JsonResponse
    {
        $screening = PpiApplicationStatus::DidNotPassScreening;

        return response()->json([
            'status' => $screening->value,
            'message' => $screening->screeningMessage().' You may apply again on '.$reapplyOn.'.',
            'reapply_on' => $reapplyOn,
        ], $status, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function index(Request $request, ApplicationWorkspace $workspace): Response
    {
        Gate::authorize('viewAny', PpiHouseholdApplication::class);

        $screenedOut = ! $request->has('queue') && $request->query('screening') === 'not-passed';
        $applications = PpiHouseholdApplication::query()
            ->where('status', $screenedOut ? '=' : '!=', PpiApplicationStatus::DidNotPassScreening->value)
            ->when($request->query('queue') === 'unassigned', fn ($query) => $query->needsAssignment())
            ->when($request->query('queue') === 'shortlist', fn ($query) => $query->readyToShortlist())
            ->with('beneficiaryApplication.assignedCaseworker')->withCount('members');

        if (! $request->expectsJson()) {
            $summary = $workspace->prepare($request, $applications, ppi: true);
            $applications = $applications->lowestScoreFirst()->paginate(25)->withQueryString();
            $rounds = DB::table('ppi_intake_rounds')->whereNull('finalized_at')->orderByDesc('id')->get();
            $caseworkers = Gate::allows('viewAny', BeneficiaryApplication::class)
                ? User::query()->eligibleCaseworkers()->orderBy('name')->get(['id', 'name'])
                : collect();

            return response()->view('applications.ppi-index', $summary + compact('applications', 'screenedOut', 'rounds', 'caseworkers'))
                ->header('Cache-Control', 'private, no-store');
        }

        return PpiHouseholdApplicationResource::collection($applications->lowestScoreFirst()->paginate(25)->withQueryString())
            ->response()
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    public function show(Request $request, PpiHouseholdApplication $application): Response
    {
        Gate::authorize('view', $application);

        if ($request->expectsJson() && $request->boolean('sheet')) {
            return response()->json(['sections' => ApplicationSummary::sections($application->beneficiaryApplication, $application)])
                ->header('Cache-Control', 'private, no-store');
        }

        $application->load(['scorecard', 'members', 'answers.question', 'answers.option', 'statusEvents.actor', 'beneficiaryApplication.assignedCaseworker']);

        if (! $request->expectsJson()) {
            PpiDirectorNotification::query()->forRecipient($request->user())->unread()
                ->where('ppi_household_application_id', $application->id)->update(['read_at' => now()]);

            $canAssign = Gate::allows('viewAny', BeneficiaryApplication::class) && $application->canAssignCaseworker();
            $caseworkers = $canAssign
                ? User::query()->eligibleCaseworkers()->orderBy('name')->get(['id', 'name'])
                : collect();

            return response()->view('applications.ppi-show', compact('application', 'caseworkers', 'canAssign'))
                ->header('Cache-Control', 'private, no-store');
        }

        return (new PpiHouseholdApplicationResource($application))
            ->response()
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    public function verifyGuardian(Request $request, PpiHouseholdApplication $application): RedirectResponse
    {
        Gate::authorize('verifyGuardian', $application);
        $data = $request->validate([
            'status' => ['required', 'in:pending,verified,unable_to_verify'],
            'method' => ['required', 'in:in_person,home_visit,phone'],
            'evidence' => ['nullable', 'in:parent_birth_certificate_and_id,court_order_and_id,dswd_document_and_id,parent_authorization_and_barangay_certificate_and_id'],
            'contact_confirmed' => ['sometimes', 'accepted'],
            'applicant_responded' => ['sometimes', 'accepted'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($application, $request, $data): void {
            $case = $application->beneficiaryApplication()->lockForUpdate()->first();
            $record = PpiHouseholdApplication::query()->lockForUpdate()->findOrFail($application->id);
            $record->setRelation('beneficiaryApplication', $case);
            Gate::authorize('verifyGuardian', $record);
            abort_if($case?->status === 'enrolled' || ! $record->requiresGuardianVerification(), 409);

            $evidence = $data['evidence'] ?? null;
            $eligibleEvidence = match ($record->guardian_relationship) {
                'Parent' => ['parent_birth_certificate_and_id'],
                'Guardian' => ['court_order_and_id', 'dswd_document_and_id', 'parent_authorization_and_barangay_certificate_and_id'],
                default => [],
            };
            if ($data['status'] === 'verified' && ($record->guardian_consented_at === null
                || $data['method'] === 'phone' || ! $request->boolean('contact_confirmed')
                || ! in_array($evidence, $eligibleEvidence, true))) {
                throw ValidationException::withMessages([
                    'guardian_verification' => 'Record guardian consent, confirm contact, and check eligible evidence in person or during a home visit.',
                ]);
            }

            DB::table('ppi_guardian_verifications')->insert([
                'ppi_household_application_id' => $record->id,
                'verifier_id' => $request->user()->id,
                'status' => $data['status'],
                'method' => $data['method'],
                'evidence' => $evidence,
                'contact_confirmed' => $request->boolean('contact_confirmed'),
                'remarks' => $data['remarks'] ?? null,
                'recorded_at' => now(),
            ]);
            if ($case !== null && $request->boolean('applicant_responded')) {
                $case->recordApplicantActivity(now()->toImmutable());
                $case->save();
            }
        });

        return back()->with('status', 'Guardian verification recorded.');
    }

    public function beginAssessment(Request $request, PpiHouseholdApplication $application, PpiApplicationStatusService $statuses): Response
    {
        Gate::authorize('updateStatus', $application);

        return redirect()->route('applications.show', $statuses->beginAssessment($application, $request->user()));
    }

    public function updateStatus(
        UpdatePpiApplicationStatusRequest $request,
        PpiHouseholdApplication $application,
        PpiApplicationStatusService $statuses,
    ): Response {
        $updated = $statuses->transition(
            $application,
            PpiApplicationStatus::from((string) $request->validated('status')),
            $request->user(),
            $request->validated('note') !== null ? (string) $request->validated('note') : null,
            manual: true,
        );

        if (! $request->expectsJson()) {
            return redirect()->route('ppi-applications.show', $updated);
        }

        $updated->load(['scorecard', 'members', 'answers.question', 'answers.option', 'statusEvents.actor']);

        return (new PpiHouseholdApplicationResource($updated))
            ->response()
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    private function submissionResponse(PpiHouseholdApplication $application, int $status): JsonResponse
    {
        $screening = $application->status === PpiApplicationStatus::DidNotPassScreening
            ? PpiApplicationStatus::DidNotPassScreening : PpiApplicationStatus::Submitted;
        $result = ['status' => $screening->value, 'message' => $screening->screeningMessage()];
        if ($screening === PpiApplicationStatus::Submitted && PpiScorecardResolver::staging()) {
            $result['message'] = 'Your application was received and is awaiting review. We’ll contact you about the next step.';
        }
        if ($screening === PpiApplicationStatus::Submitted) {
            $result['reference'] = $application->reference;
        }

        return response()->json($result, $status, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
