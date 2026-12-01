<?php

namespace App\Http\Controllers;

use App\Enums\PpiApplicationStatus;
use App\Models\BeneficiaryApplication;
use App\Models\PpiHouseholdApplication;
use App\Models\User;
use App\Services\PpiApplicationStatusService;
use App\Services\RetentionDisposal;
use App\Services\RetentionDueDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RetentionReviewController extends Controller
{
    public function execute(Request $request, int $review, RetentionDisposal $disposal): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']]);
        $disposal->execute($review, $request->user());

        return back()->with('status', 'Disposal completed and receipt recorded.');
    }

    public function withdraw(Request $request, BeneficiaryApplication $application, PpiApplicationStatusService $statuses): RedirectResponse
    {
        Gate::authorize('view', $application);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->withdrawApplication($application, $request->user(), $data['reason'], $statuses);

        return back()->with('status', 'Application marked as withdrawn.');
    }

    public function withdrawPpi(Request $request, PpiHouseholdApplication $ppi, PpiApplicationStatusService $statuses): RedirectResponse
    {
        Gate::authorize('view', $ppi);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $case = DB::transaction(function () use ($request, $ppi, $statuses, $data): BeneficiaryApplication {
            $case = $ppi->beneficiaryApplication ?? $statuses->beginAssessment($ppi, $request->user());
            $this->withdrawApplication($case, $request->user(), $data['reason'], $statuses);

            return $case;
        });

        return redirect()->route('applications.show', $case)->with('status', 'Application marked as withdrawn.');
    }

    private function withdrawApplication(BeneficiaryApplication $application, User $actor, string $reason, PpiApplicationStatusService $statuses): void
    {
        DB::transaction(function () use ($application, $actor, $reason, $statuses): void {
            $case = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
            Gate::forUser($actor)->authorize('view', $case);
            abort_unless(in_array($case->status, [
                'pending_review', 'under_review', 'for_assessment', 'needs_information', 'for_decision', 'orientation', 'waitlisted',
            ], true) && $case->beneficiary_id === null, 409);
            $case->status = 'closed';
            $case->withdrawn_at = now();
            $case->retention_classification = 'withdrawn';
            $case->retention_due_at = app(RetentionDueDate::class)->calculate('withdrawn', now()->toImmutable());
            $case->information_needed = $reason;
            $case->save();
            $ppi = $case->ppiApplication;
            if ($ppi?->status->canTransitionTo(PpiApplicationStatus::Closed)) {
                $statuses->transition($ppi, PpiApplicationStatus::Closed, $actor, $reason);
            }
            DB::table('beneficiary_application_audits')->insert([
                'beneficiary_application_id' => $case->id, 'actor_id' => $actor->id,
                'event' => 'withdrawn', 'status' => 'closed', 'created_at' => now(),
            ]);
        });
    }

    public function recordExit(Request $request, BeneficiaryApplication $application, RetentionDueDate $dates): RedirectResponse
    {
        abort_unless($request->user()->isProjectDirector(), 403);
        $data = $request->validate([
            'official_exit_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $application, $data, $dates): void {
            $review = DB::table('retention_reviews')->where('beneficiary_application_id', $application->id)->lockForUpdate()->first();
            $case = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
            abort_unless($case->status === 'enrolled' && $case->beneficiary_id !== null, 409);
            $beneficiary = DB::table('beneficiaries')->lockForUpdate()->find($case->beneficiary_id);
            abort_unless($beneficiary && $beneficiary->retention_disposed_at === null, 409);
            abort_if($data['official_exit_date'] < substr($beneficiary->registered_at, 0, 10), 422);
            if ($beneficiary->official_exit_date === $data['official_exit_date']) {
                return;
            }

            DB::table('beneficiaries')->where('id', $beneficiary->id)->update(['official_exit_date' => $data['official_exit_date'], 'status' => 'inactive']);
            $case->program_exited_at = $data['official_exit_date'];
            $case->retention_classification = 'approved';
            $case->retention_due_at = $dates->calculate('approved', CarbonImmutable::parse($data['official_exit_date']));
            $case->save();
            if ($review) {
                DB::table('retention_reviews')->where('id', $review->id)->update([
                    'due_at' => $case->retention_due_at, 'status' => $review->reviewer_id ? 'assigned' : 'due',
                    'reviewed_at' => null, 'approved_at' => null, 'approver_id' => null, 'updated_at' => now(),
                ]);
            }
            DB::table('retention_exit_events')->insert([
                'beneficiary_id' => $beneficiary->id, 'actor_id' => $request->user()->id,
                'old_date' => $beneficiary->official_exit_date, 'new_date' => $data['official_exit_date'],
                'reason' => $data['reason'], 'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Official program exit recorded.');
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isProjectDirector() || $user->isEligibleCaseworker(), 403);

        $reviews = DB::table('retention_reviews')
            ->leftJoin('retention_holds', function ($join): void {
                $join->on('retention_holds.retention_review_id', '=', 'retention_reviews.id')->whereNull('retention_holds.released_at');
            })
            ->select('retention_reviews.*', 'retention_holds.next_review_at')
            ->when(! $user->isProjectDirector(), fn ($query) => $query->where('reviewer_id', $user->id))
            ->orderBy('due_at')->orderBy('retention_reviews.id')->paginate(25);

        $reviewers = $user->isProjectDirector()
            ? User::query()->where('role', 'caseworker')->orderBy('name')->get()->filter(fn (User $reviewer): bool => $reviewer->isEligibleCaseworker())
            : collect();

        return view('applications.retention', compact('reviews', 'reviewers'));
    }

    public function update(Request $request, int $review): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validate([
            'action' => ['required', Rule::in(['assign', 'review', 'approve', 'return', 'hold', 'release_hold'])],
            'reviewer_id' => ['required_if:action,assign', 'nullable', 'integer'],
            'reason' => ['required_if:action,hold', 'nullable', 'string', 'max:500'],
            'lawful_purpose' => ['required_if:action,hold', 'nullable', 'string', 'max:500'],
            'next_review_at' => ['required_if:action,hold', 'nullable', 'date_format:Y-m-d', 'after:today'],
        ]);

        DB::transaction(function () use ($actor, $review, $data): void {
            $reviews = DB::table('retention_reviews')->where('id', $review);
            $item = $reviews->lockForUpdate()->first();
            abort_unless($item, 404);
            $action = $data['action'];
            abort_unless($action === 'review'
                ? $actor->isEligibleCaseworker() && (int) $item->reviewer_id === $actor->id
                : $actor->isProjectDirector(), 403);

            $holds = DB::table('retention_holds')->where('retention_review_id', $review)->whereNull('released_at');
            $onHold = $holds->exists();
            $now = now();
            $changes = [];
            switch ($action) {
                case 'assign':
                    abort_unless(in_array($item->status, ['due', 'assigned'], true), 409);
                    $reviewer = User::findOrFail($data['reviewer_id']);
                    abort_unless($reviewer->isEligibleCaseworker(), 422);
                    $changes = ['reviewer_id' => $reviewer->id, 'status' => 'assigned'];
                    break;
                case 'review':
                    abort_unless($item->status === 'assigned' && ! $onHold, 409);
                    $changes = ['status' => 'awaiting_approval', 'reviewed_at' => $now];
                    break;
                case 'approve':
                    $current = DB::table('beneficiary_applications')->where('id', $item->beneficiary_application_id)
                        ->where('retention_classification', $item->classification)->where('retention_due_at', $item->due_at)
                        ->where('retention_due_at', '<=', $now)->exists();
                    abort_unless($item->status === 'awaiting_approval' && $item->reviewer_id
                        && (int) $item->reviewer_id !== $actor->id && ! $onHold && $current, 409);
                    $changes = ['status' => 'authorized', 'approver_id' => $actor->id, 'approved_at' => $now];
                    break;
                case 'return':
                    abort_unless(in_array($item->status, ['awaiting_approval', 'authorized'], true), 409);
                    $changes = ['status' => 'assigned', 'reviewed_at' => null, 'approver_id' => null, 'approved_at' => null];
                    break;
                case 'hold':
                    abort_if($onHold, 409);
                    DB::table('retention_holds')->insert([
                        'retention_review_id' => $review,
                        'approved_by' => $actor->id,
                        'approved_at' => $now,
                        'reason' => $data['reason'],
                        'lawful_purpose' => $data['lawful_purpose'],
                        'next_review_at' => $data['next_review_at'],
                    ]);
                    if (in_array($item->status, ['awaiting_approval', 'authorized'], true)) {
                        $changes = ['status' => 'assigned', 'reviewed_at' => null, 'approver_id' => null, 'approved_at' => null];
                    }
                    break;
                case 'release_hold':
                    abort_unless($onHold, 409);
                    $holds->update(['released_at' => $now]);
                    break;
            }

            $reviews->update($changes + ['updated_at' => $now]);
            DB::table('retention_events')->insert([
                'retention_review_id' => $review, 'actor_id' => $actor->id, 'event' => $action, 'created_at' => $now,
            ]);
        });

        return back()->with('status', 'Retention review updated.');
    }
}
