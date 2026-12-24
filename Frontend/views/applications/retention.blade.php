<x-layouts::app title="Records Retention">
    <div class="staff-page space-y-5">
        <h1 class="text-2xl font-semibold">Records Retention</h1>
        <p>Review records flagged for retention. Any approved disposal requires a separate Director authorization.</p>
        @if (session('status'))
            <p role="status" data-rlc-toast>{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <p role="alert">{{ $errors->first() }}</p>
        @endif
        @forelse ($reviews as $review)
            <section class="space-y-3 rounded-xl border p-4 dark:border-zinc-700">
                <h2 class="font-semibold">Application #{{ $review->beneficiary_application_id }}</h2>
                <p>{{ ucfirst($review->classification) }} · Due {{ $review->due_at ? \Illuminate\Support\Carbon::parse($review->due_at)->format('M j, Y') : 'not set' }} · {{ ucfirst(str_replace('_', ' ', $review->status)) }}</p>
                @if ($review->next_review_at)
                    <p>On hold · Next review {{ $review->next_review_at ? \Illuminate\Support\Carbon::parse($review->next_review_at)->format('M j, Y') : 'not set' }}</p>
                @endif
                @if (auth()->user()->isProjectDirector())
                    @if (in_array($review->status, ['due', 'assigned'], true))
                        <form method="post" action="{{ route('retention.update', $review->id) }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            <label>Records Reviewer
                                <select name="reviewer_id" required>
                                    <option value="">Choose a caseworker</option>
                                    @foreach ($reviewers as $reviewer)
                                        <option value="{{ $reviewer->id }}" @selected($review->reviewer_id === $reviewer->id)>{{ $reviewer->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <flux:button type="submit" name="action" value="assign">Assign reviewer</flux:button>
                        </form>
                    @endif
                    @if (in_array($review->status, ['awaiting_approval', 'authorized'], true))
                        <form method="post" action="{{ route('retention.update', $review->id) }}" class="flex flex-wrap gap-2">
                            @csrf
                            @if ($review->status === 'awaiting_approval' && ! $review->next_review_at)
                                <flux:button type="submit" name="action" value="approve">Authorize disposal</flux:button>
                            @endif
                            <flux:button type="submit" name="action" value="return">Return for review</flux:button>
                        </form>
                    @endif
                    @if ($review->status === 'authorized' && ! $review->next_review_at && (int) $review->approver_id === auth()->id())
                        <details>
                            <summary>Execute approved disposal</summary>
                            <form method="post" action="{{ route('retention.execute', $review->id) }}" class="mt-2 space-y-2">
                                @csrf
                                <label><input type="checkbox" name="confirm" value="1" required> I confirm this disposal is permanent.</label>
                                <flux:button type="submit" variant="danger">Execute disposal</flux:button>
                            </form>
                        </details>
                    @endif
                    @if ($review->next_review_at)
                        <form method="post" action="{{ route('retention.update', $review->id) }}">
                            @csrf
                            <flux:button type="submit" name="action" value="release_hold">Release hold</flux:button>
                        </form>
                    @else
                        <details>
                            <summary>Place a hold</summary>
                            <form method="post" action="{{ route('retention.update', $review->id) }}" class="mt-3 grid max-w-xl gap-3">
                                @csrf
                                <label>Reason <input name="reason" required maxlength="500"></label>
                                <label>Lawful purpose <input name="lawful_purpose" required maxlength="500"></label>
                                <label>Next review date <input type="date" name="next_review_at" required></label>
                                <flux:button type="submit" name="action" value="hold">Place hold</flux:button>
                            </form>
                        </details>
                    @endif
                @elseif ($review->status === 'assigned' && ! $review->next_review_at)
                    <form method="post" action="{{ route('retention.update', $review->id) }}">
                        @csrf
                        <flux:button type="submit" name="action" value="review">Recommend disposal</flux:button>
                    </form>
                @endif
            </section>
        @empty
            <p>No retention reviews are available.</p>
        @endforelse
        {{ $reviews->links() }}
    </div>
</x-layouts::app>
