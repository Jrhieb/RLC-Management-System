<?php

namespace App\Http\Controllers;

use App\Enums\PpiApplicationStatus;
use App\Models\BeneficiaryApplication;
use App\Models\PpiHouseholdApplication;
use App\Services\ApplicationEnrollment;
use App\Services\PpiApplicationStatusService;
use App\Services\RetentionDueDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Ang selection workflow — PPI screening papuntang beneficiary application.
 *
 * Para saan: dito naka-link ang dalawang record bago maging beneficiary.
 */
class PpiSelectionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', BeneficiaryApplication::class);
        $roundId = $request->validate(['round' => ['sometimes', 'required', 'integer', 'min:1']])['round'] ?? null;
        $rounds = DB::table('ppi_intake_rounds')
            ->when($roundId !== null, fn ($query) => $query->where('id', $roundId))
            ->latest('id')->paginate(10)->withQueryString();
        $cases = BeneficiaryApplication::query()->with('ppiApplication')->whereIn('ppi_intake_round_id', $rounds->pluck('id'))
            ->orderBy('verified_ppi_score')->orderBy('id')->get()->groupBy('ppi_intake_round_id');

        return response()->view('applications.rounds', compact('rounds', 'cases', 'roundId'))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', BeneficiaryApplication::class);
        $data = $request->validate(['name' => ['required', 'string', 'max:100', 'unique:ppi_intake_rounds,name'], 'allocation' => ['required', 'integer', 'min:1', 'max:10000']]);
        DB::table('ppi_intake_rounds')->insert($data + ['created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('status', 'Intake round opened.');
    }

    public function shortlist(Request $request, PpiApplicationStatusService $statuses): RedirectResponse
    {
        Gate::authorize('viewAny', BeneficiaryApplication::class);
        $data = $request->validate(['round_id' => ['required', 'integer'], 'selected' => ['required', 'array', 'min:1'], 'selected.*' => ['integer', 'distinct']]);
        DB::transaction(function () use ($request, $data, $statuses): void {
            $round = DB::table('ppi_intake_rounds')->lockForUpdate()->find($data['round_id']);
            abort_unless($round && ! $round->finalized_at, 409);
            $existing = BeneficiaryApplication::query()->with('ppiApplication')->where('ppi_intake_round_id', $round->id)->get();
            $households = PpiHouseholdApplication::query()->whereIn('id', $data['selected'])->orderBy('id')->lockForUpdate()->get();
            $count = $existing->count() + $households->count();
            if ($households->count() !== count($data['selected']) || $count > (int) ceil($round->allocation * 1.2)) {
                throw ValidationException::withMessages(['selected' => "Choose households within the round's initial selection limit."]);
            }
            $total = $existing->sum(fn ($case): int => (int) $case->ppiApplication->ppi_score);
            foreach ($households as $household) {
                $case = $household->beneficiaryApplication;
                if ($household->ppi_score === null || ! in_array($household->status, [PpiApplicationStatus::Submitted, PpiApplicationStatus::UnderReview, PpiApplicationStatus::AssessmentComplete], true)
                    || ($case && ($case->ppi_intake_round_id !== null || ! in_array($case->status, ['under_review', 'for_assessment', 'needs_information', 'for_decision'], true)))) {
                    throw ValidationException::withMessages(['selected' => 'One or more households are unavailable for selection.']);
                }
                $total += $household->ppi_score;
            }
            if ($total > 28 * $count) {
                throw ValidationException::withMessages(['selected' => 'The initial list must have an average original PPI score of 28 or lower.']);
            }
            foreach ($households as $household) {
                $case = $statuses->beginAssessment($household, $request->user());
                $case = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($case->id);
                $case->ppi_intake_round_id = $round->id;
                if ($case->assigned_caseworker_id !== null && $case->status === 'under_review') {
                    $case->status = 'for_assessment';
                }
                $case->save();
                $this->audit($case, $request, 'initial_shortlist');
            }
        });

        return redirect()->route('intake-rounds.index')->with('status', 'Initial shortlist saved. Assign a caseworker to arrange each home visit.');
    }

    public function review(Request $request, BeneficiaryApplication $application): RedirectResponse
    {
        Gate::authorize('viewAny', BeneficiaryApplication::class);
        $data = $request->validate([
            'decision' => ['required', 'in:return,orientation,close'],
            'note' => ['required_unless:decision,orientation', 'nullable', 'string', 'max:3000'],
        ]);
        DB::transaction(function () use ($data, $application, $request): void {
            $round = $data['decision'] === 'orientation' ? DB::table('ppi_intake_rounds')->lockForUpdate()->find($application->ppi_intake_round_id) : null;
            $case = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
            abort_unless($case->ppiApplication && $case->status === 'for_decision', 409);
            if ($data['decision'] === 'orientation') {
                abort_unless($round && ! $round->finalized_at && $case->verified_ppi_score !== null, 409);

            }
            $case->status = match ($data['decision']) {
                'return' => 'needs_information',
                'orientation' => 'orientation',
                'close' => 'closed',
            };
            if ($case->status === 'closed') {
                $this->closePpi($case, $request);
            }
            if ($case->status === 'closed') {
                $case->retention_classification = 'declined';
                $case->retention_due_at = app(RetentionDueDate::class)->calculate('declined', now()->toImmutable());
            }
            $case->information_needed = $data['note'] ?? null;
            if ($case->status === 'needs_information') {
                $case->caseworker_review_status = 'needs_follow_up';
                $case->startIncompleteRetention();
            }
            $case->save();
            $this->audit($case, $request, 'director_'.$data['decision']);
        });

        return back()->with('status', 'Director decision saved.');
    }

    public function consent(Request $request, BeneficiaryApplication $application): RedirectResponse
    {
        Gate::authorize('viewAny', BeneficiaryApplication::class);
        $data = $request->validate(['consent' => ['required', 'in:consented,declined']]);
        DB::transaction(function () use ($application, $data, $request): void {
            $round = DB::table('ppi_intake_rounds')->lockForUpdate()->find($application->ppi_intake_round_id);
            $case = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
            abort_unless($round && ! $round->finalized_at && $case->status === 'orientation', 409);
            $case->orientation_consent = $data['consent'];
            $case->orientation_consent_at = now();
            $case->recordApplicantActivity($case->orientation_consent_at->toImmutable());
            if ($data['consent'] === 'declined') {
                $case->status = 'closed';
                $case->withdrawn_at = $case->orientation_consent_at;
                $case->retention_classification = 'withdrawn';
                $case->retention_due_at = app(RetentionDueDate::class)->calculate('withdrawn', $case->orientation_consent_at->toImmutable());
                $this->closePpi($case, $request);
            }
            $case->save();
            $this->audit($case, $request, 'orientation_'.$data['consent']);
        });

        return back()->with('status', 'Guardian response recorded.');
    }

    public function finalize(Request $request, int $round): RedirectResponse
    {
        Gate::authorize('viewAny', BeneficiaryApplication::class);
        $data = $request->validate(['selected' => ['required', 'array', 'min:1'], 'selected.*' => ['required', 'integer', 'distinct']]);
        DB::transaction(function () use ($round, $data, $request): void {
            $intake = DB::table('ppi_intake_rounds')->lockForUpdate()->find($round);
            abort_unless($intake, 404);
            abort_if($intake->finalized_at, 409);
            $cases = BeneficiaryApplication::query()->where('ppi_intake_round_id', $round)->orderBy('id')->lockForUpdate()->get();
            // Households the Director already approved or declined directly are finished.
            $cases = $cases->whereNotIn('status', ['enrolled', 'declined']);
            if ($cases->contains(fn ($case): bool => ! in_array($case->status, ['orientation', 'closed'], true))) {
                throw ValidationException::withMessages(['selected' => 'Complete the assessment decision for every household before finalizing this round.']);
            }
            $selected = $cases->whereIn('id', $data['selected']);
            if ($selected->count() !== count($data['selected']) || $selected->count() > $intake->allocation
                || $selected->contains(fn ($case): bool => $case->status !== 'orientation' || $case->orientation_consent !== 'consented' || $case->verified_ppi_score === null)) {
                throw ValidationException::withMessages(['selected' => 'Choose consenting households in this round within the allocation.']);
            }
            foreach ($selected as $case) {
                $ppi = $case->ppiApplication()->lockForUpdate()->first();
                if ($ppi !== null && ! $ppi->guardianReadyForApproval()) {
                    throw ValidationException::withMessages(['selected' => 'Verify the guardian of each selected minor before approval.']);
                }
            }
            if ($selected->sum('verified_ppi_score') > 28 * $selected->count()) {
                throw ValidationException::withMessages(['selected' => 'The average verified PPI score must be 28 or lower.']);
            }
            foreach ($cases as $case) {
                $case->status = $selected->contains('id', $case->id) ? 'approved' : 'closed';
                if ($case->status === 'approved') {
                    $case->retention_classification = 'approved';
                    $case->retention_due_at = null;
                } elseif ($case->retention_classification === null || $case->retention_classification === 'incomplete') {
                    $withdrawn = $case->orientation_consent === 'declined';
                    $case->retention_classification = $withdrawn ? 'withdrawn' : 'declined';
                    if ($withdrawn) {
                        $case->withdrawn_at = $case->orientation_consent_at ?? now();
                    }
                    $lifecycleDate = $withdrawn ? CarbonImmutable::parse($case->withdrawn_at) : now()->toImmutable();
                    $case->retention_due_at = app(RetentionDueDate::class)->calculate($case->retention_classification, $lifecycleDate);
                }
                $case->save();
                $this->closePpi($case, $request);
                $this->audit($case, $request, 'round_finalized');
                if ($case->status === 'approved') {
                    app(ApplicationEnrollment::class)->enrollApproved($case, $request->user());
                }
            }
            DB::table('ppi_intake_rounds')->where('id', $round)->update(['finalized_at' => now(), 'updated_at' => now()]);
        }, 3);

        return redirect()->route('beneficiaries.index', ['intake_round' => $round])
            ->with('success', 'Selected applicants approved and enrolled.');
    }

    private function closePpi(BeneficiaryApplication $case, Request $request): void
    {
        $ppi = $case->ppiApplication;
        if ($ppi && $ppi->status->canTransitionTo(PpiApplicationStatus::Closed)) {
            app(PpiApplicationStatusService::class)->transition($ppi, PpiApplicationStatus::Closed, $request->user(), 'Director completed the selection decision.');
        }
    }

    private function audit(BeneficiaryApplication $case, Request $request, string $event): void
    {
        DB::table('beneficiary_application_audits')->insert(['beneficiary_application_id' => $case->id, 'actor_id' => $request->user()->id, 'event' => $event, 'status' => $case->status, 'created_at' => now()]);
    }
}
