<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RetentionReviewController extends Controller
{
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
                    abort_unless($item->status === 'awaiting_approval' && (int) $item->reviewer_id !== $actor->id && ! $onHold && $current, 409);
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
