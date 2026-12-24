{{-- Dito binabasa ang household screening details at sinusuri ang available na next steps. --}}
<x-layouts::app :title="$application->reference">
    <div class="mx-auto min-w-0 max-w-screen-2xl space-y-5 wrap-break-word">
        @include('applications.workspace-detail-header', [
            'backUrl' => route('program-application'),
            'case' => $application->beneficiaryApplication,
            'household' => $application,
            'recordReference' => $application->reference,
            'recordName' => trim(implode(' ', array_filter([$application->child_first_name, $application->child_middle_name, $application->child_last_name, $application->child_suffix]))),
        ])
        @include('applications.next-application-action', [
            'case' => $application->beneficiaryApplication,
            'household' => $application,
            'fromScreening' => true,
            'canViewBeneficiary' => false,
        ])
        @if (session('status'))
            <p role="status" data-rlc-toast>{{ session('status') }}</p>
        @endif
        <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,5fr)_minmax(0,3fr)]">
        <div class="min-w-0 space-y-5">
        <div class="rlcp-application-sections rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            @include('applications.workspace-sections', ['case' => $application->beneficiaryApplication, 'household' => $application, 'groups' => ['Applicant', 'Parent or guardian']])
            <section class="space-y-2">
            <h2>Household members</h2>
            @forelse ($application->members as $member)
                <p>{{ $member->name }} @if ($member->relationship) · {{ $member->relationship }} @endif @if ($member->monthly_income !== null) · ₱{{ $member->monthly_income }} monthly @endif</p>
            @empty
                <p>No household members listed.</p>
            @endforelse
            </section>
        </div>
        <details class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <summary class="cursor-pointer font-semibold">PPI answers · score {{ $application->ppi_score ?? 'unavailable' }}</summary>
            <div class="mt-4">
            <ol class="list-decimal space-y-2 pl-5">
                @foreach ($application->answers->sortBy(fn ($answer) => $answer->question?->position) as $answer)
                    <li><strong>{{ $answer->question?->prompt }}</strong><br>{{ $answer->option?->label }} · {{ $answer->points_awarded }} points</li>
                @endforeach
            </ol>
            </div>
        </details>
        @includeIf('applications.ppi-communications', ['application' => $application])
        @include('applications.guardian-verification', ['ppi' => $application])
        </div>
        <aside class="min-w-0 space-y-5" aria-label="Case management">
        <div class="rlcp-application-sections rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            @include('applications.workspace-sections', ['case' => $application->beneficiaryApplication, 'household' => $application, 'groups' => ['Application']])
        </div>
        @if ($canAssign)
            <section id="ppi-assignment" class="scroll-mt-20 space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900" aria-labelledby="ppi-assignment-title">
                <h2 id="ppi-assignment-title" class="text-lg font-semibold">Assign to caseworker</h2>
                @if ($caseworkers->isEmpty())
                    <p>No eligible caseworkers are available.</p>
                @else
                    <form method="post" action="{{ route('ppi-applications.assign', $application) }}" class="grid max-w-xl gap-3">
                        @csrf
                        <flux:select name="caseworker_id" label="Caseworker" required>
                            <flux:select.option value="">Choose a caseworker</flux:select.option>
                            @foreach ($caseworkers as $caseworker)
                                <flux:select.option :value="$caseworker->id" :selected="(string) old('caseworker_id', $application->beneficiaryApplication?->assigned_caseworker_id) === (string) $caseworker->id">{{ $caseworker->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:button type="submit" variant="primary">Assign</flux:button>
                    </form>
                @endif
            </section>
        @endif
        <section class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <h2 class="text-lg font-semibold">Review history</h2>
            <ol class="space-y-3 border-s border-zinc-200 ps-4 text-sm dark:border-zinc-700">
                @forelse ($application->statusEvents->sortByDesc('created_at') as $event)
                    <li>
                        <p class="font-medium">{{ $event->to_status->label() }}</p>
                        <p>{{ $event->created_at->timezone('Asia/Manila')->format('M j, Y, g:i A') }} PHT @if ($event->actor) · {{ $event->actor->name }} @endif</p>
                        @if ($event->note)<p>{{ $event->note }}</p>@endif
                    </li>
                @empty
                    <li>No review history yet.</li>
                @endforelse
            </ol>
        </section>
        @if ($application->beneficiaryApplication)
            <a class="underline" href="{{ route('applications.show', $application->beneficiaryApplication) }}">Open staff assessment</a>
        @elseif ($application->status->allowedTransitions() !== [])
            <details>
                <summary>Mark as Withdrawn</summary>
                <form method="post" action="{{ route('ppi-applications.withdraw', $application) }}" class="grid max-w-xl gap-2">
                    @csrf
                    <label>Reason <textarea name="reason" required maxlength="500"></textarea></label>
                    <flux:button type="submit">Confirm withdrawal</flux:button>
                </form>
            </details>
        @endif
        @if (! $application->beneficiaryApplication && $application->status->allowedTransitions() !== [])
            <details @if ($errors->has('status') || $errors->has('note')) open @endif>
                <summary class="cursor-pointer">Change screening status</summary>
            <form method="post" action="{{ route('ppi-applications.status.update', $application) }}" class="space-y-2">
                @csrf
                @method('PATCH')
                <label class="block font-semibold" for="ppi-review-status">Review status</label>
                <select id="ppi-review-status" name="status" required class="rounded border p-2">
                    @foreach ($application->status->allowedTransitions() as $status)
                        <option value="{{ $status->value }}">{{ $status->label() }}</option>
                    @endforeach
                </select>
                @error('status')<p role="alert">{{ $message }}</p>@enderror
                <label class="block font-semibold" for="ppi-review-note">Note (optional)</label>
                <textarea id="ppi-review-note" name="note" maxlength="500" class="block w-full rounded border p-2"></textarea>
                @error('note')<p role="alert">{{ $message }}</p>@enderror
                <button class="rounded border px-4 py-2" type="submit">Save review status</button>
            </form>
            </details>
        @endif
        </aside>
        </div>
    </div>
</x-layouts::app>
