{{-- Dito binabasa ang household screening details at sinusuri ang available na next steps. --}}
<x-layouts::app :title="$application->reference">
    <div class="mx-auto min-w-0 max-w-screen-2xl space-y-5 wrap-break-word">
        @include('applications.workspace-detail-header', [
            'backUrl' => route('ppi-applications.index'),
            'recordStatus' => $application->beneficiaryApplication?->status ?? $application->status->value,
            'recordReference' => $application->reference,
            'recordName' => trim(implode(' ', array_filter([$application->child_first_name, $application->child_middle_name, $application->child_last_name, $application->child_suffix]))),
            'recordBarangay' => $application->barangay,
            'recordDate' => $application->submitted_at,
            'recordScore' => $application->ppi_score,
            'recordCaseworker' => $application->beneficiaryApplication?->assignedCaseworker?->name,
        ])
        @include('applications.next-application-action', [
            'case' => $application->beneficiaryApplication,
            'household' => $application,
            'fromScreening' => true,
            'canViewBeneficiary' => false,
        ])
        @if (session('status'))
            <p role="status">{{ session('status') }}</p>
        @endif
        @if ($canAssign)
            <section id="ppi-assignment" class="scroll-mt-20 space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900" aria-labelledby="ppi-assignment-title">
                <h2 id="ppi-assignment-title" class="text-lg font-semibold">Assign to caseworker</h2>
                @if ($caseworkers->isEmpty())
                    <p>No eligible caseworkers are available.</p>
                @else
                    <form method="post" action="{{ route('ppi-applications.assign', $application) }}" class="grid max-w-xl gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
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
                @if (! $application->beneficiaryApplication?->ppi_intake_round_id)
                    <p class="text-sm">Add this household to an intake round to open the assessment.</p>
                    <flux:link :href="route('ppi-applications.index', ['queue' => 'shortlist'])">Select for initial shortlist</flux:link>
                @endif
            </section>
        @endif
        <div class="grid gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <section class="space-y-2 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <h2 class="text-lg font-semibold">Household details</h2>
            <p>{{ ucfirst($application->child_sex) }} · Born {{ $application->child_date_of_birth->format('M j, Y') }}</p>
            <p>{{ $application->guardian_name }} ({{ $application->guardian_relationship }}) · {{ $application->contact_number }} @if ($application->email) · {{ $application->email }} @endif</p>
            <p>{{ $application->complete_address }}, {{ $application->barangay }}, {{ $application->city_municipality }}</p>
            <h3 class="font-semibold">Household members</h3>
            @forelse ($application->members as $member)
                <p>{{ $member->name }} @if ($member->relationship) · {{ $member->relationship }} @endif @if ($member->monthly_income !== null) · ₱{{ $member->monthly_income }} monthly @endif</p>
            @empty
                <p>No household members listed.</p>
            @endforelse
        </section>
        <section class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900 lg:row-span-2">
            <h2 class="text-lg font-semibold">Review history</h2>
            <ol class="space-y-3 border-s border-zinc-200 ps-4 text-sm dark:border-zinc-700">
                @forelse ($application->statusEvents->sortByDesc('created_at') as $event)
                    <li>
                        <p class="font-medium">{{ $event->to_status->label() }}</p>
                        <p>{{ $event->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }} PHT @if ($event->actor) · {{ $event->actor->name }} @endif</p>
                        @if ($event->note)<p>{{ $event->note }}</p>@endif
                    </li>
                @empty
                    <li>No review history yet.</li>
                @endforelse
            </ol>
        </section>
        <section class="space-y-2 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <h2 class="text-lg font-semibold">PPI answer breakdown</h2>
            <ol class="list-decimal space-y-2 pl-5">
                @foreach ($application->answers->sortBy(fn ($answer) => $answer->question?->position) as $answer)
                    <li><strong>{{ $answer->question?->prompt }}</strong><br>{{ $answer->option?->label }} · {{ $answer->points_awarded }} points</li>
                @endforeach
            </ol>
        </section>
        </div>
        @includeIf('applications.ppi-communications', ['application' => $application])
        @include('applications.guardian-verification', ['ppi' => $application])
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
        @endif
    </div>
</x-layouts::app>
