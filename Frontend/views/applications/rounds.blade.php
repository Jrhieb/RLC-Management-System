{{-- Dito inaayos ang intake rounds at makikita kung aling rounds ang available para sa selection. --}}
<x-layouts::app title="Intake rounds">
    <main class="staff-page space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">Intake rounds</h1>
            @if ($roundId !== null)
                <flux:link :href="route('intake-rounds.index')">All intake rounds</flux:link>
            @endif
        </div>
        @if (session('status'))<p role="status" data-rlc-toast>{{ session('status') }}</p>@endif
        @if ($errors->any())<div role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <form data-rlc-form="{{ auth()->id() }}" method="post" action="{{ route('intake-rounds.store') }}" class="space-y-3 rounded-xl border p-4">@csrf
            <h2 class="text-lg font-semibold">Open intake round</h2>
            <label class="block">Round name<input class="block w-full rounded border p-2" required maxlength="100" name="name" value="{{ old('name') }}"></label>
            <label class="block">Allocated places<input class="block w-full rounded border p-2" required type="number" min="1" max="10000" name="allocation" value="{{ old('allocation') }}"></label>
            <button class="rlc-button" type="submit">Open round</button>
        </form>
        @forelse ($rounds as $round)
            @php
                $members = $cases->get($round->id, collect());
                $final = $members->whereIn('status', ['approved','enrolled']);
                $remainingDecisions = $members->whereNotIn('status', ['orientation', 'closed'])->count();
                $orientationMembers = $round->finalized_at ? collect() : $members->where('status', 'orientation');
                $reviewMembers = $orientationMembers->map(fn ($case) => [
                    'id' => (string) $case->id,
                    'label' => $case->guardian_name.' · '.$case->contactReference(),
                    'score' => $case->verified_ppi_score,
                ])->values();
            @endphp
            <section id="round-{{ $round->id }}" class="scroll-mt-6 space-y-4 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900 sm:p-6"
                x-data="{
                    selected: [],
                    reviewing: false,
                    members: @js($reviewMembers),
                    get enrolled() { return this.members.filter(member => this.selected.includes(member.id)); },
                    get closed() { return this.members.filter(member => !this.selected.includes(member.id)); },
                    get scoreTotal() { return this.enrolled.reduce((sum, member) => sum + Number(member.score), 0); },
                    get canFinalize() { return {{ $remainingDecisions }} === 0 && this.selected.length > 0 && this.selected.length <= {{ (int) $round->allocation }} && this.scoreTotal <= 28 * this.selected.length; },
                }">
                <h2 class="text-xl font-semibold">{{ $round->name }}</h2>
                <p>{{ $round->allocation }} allocated places &middot; {{ $members->count() }} of {{ (int) ceil($round->allocation * 1.2) }} initial places selected</p>
                @if (! $round->finalized_at)
                    <a class="underline" href="{{ route('ppi-applications.index', ['queue' => 'shortlist']) }}">Select households for home visits</a>
                @endif
                @if ($members->isNotEmpty())<p>Initial average original PPI score {{ number_format($members->avg(fn ($case) => $case->ppiApplication?->ppi_score), 2) }}</p>@endif
                @if (! $round->finalized_at && $remainingDecisions)
                    <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-950 dark:bg-amber-950 dark:text-amber-100">
                        Complete the assessment decision for {{ $remainingDecisions }} {{ \Illuminate\Support\Str::plural('household', $remainingDecisions) }} before finalizing this round.
                    </p>
                @endif
                @if ($round->finalized_at)
                    <p>Final list &middot; {{ $final->count() }} selected &middot; Average verified PPI score {{ number_format($final->avg('verified_ppi_score'), 2) }}</p>
                    @if ($final->contains('status', 'enrolled'))
                        <flux:link :href="route('beneficiaries.index', ['intake_round' => $round->id])">View enrolled beneficiaries</flux:link>
                    @endif
                @endif
                @forelse ($members as $member)
                    <article class="grid gap-3 border-t border-zinc-200 py-3 dark:border-zinc-700 sm:grid-cols-[minmax(0,1fr)_minmax(12rem,21rem)]">
                        <div class="min-w-0 space-y-1">
                            <a class="font-semibold underline" href="{{ route('applications.show', $member) }}">{{ $member->guardian_name }}</a>
                            <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ $member->contactReference() }} &middot; Verified score {{ $member->verified_ppi_score ?? 'Pending' }}</p>
                            @include('applications.workspace-status', ['status' => $member->status])
                        </div>
                        <div class="space-y-2">
                        @if (! $round->finalized_at && $member->status === 'orientation')
                            @php($needsVerification = $member->ppiApplication && ! $member->ppiApplication->guardianReadyForApproval())
                            <form method="post" action="{{ route('applications.orientation-consent', $member) }}" class="flex flex-wrap items-end gap-2">@csrf
                                <flux:select name="consent" label="Orientation consent" required size="sm">
                                    <flux:select.option value="">Choose response</flux:select.option>
                                    <flux:select.option value="consented" :selected="$member->orientation_consent === 'consented'">Gave consent</flux:select.option>
                                    <flux:select.option value="declined">Declined</flux:select.option>
                                </flux:select>
                                <flux:button type="submit" size="sm">Record response</flux:button>
                            </form>
                            @if ($member->orientation_consent !== 'consented')
                                <p class="text-sm text-amber-800 dark:text-amber-200">Orientation consent pending.</p>
                            @endif
                            @if ($needsVerification)
                                <p class="text-sm text-amber-800 dark:text-amber-200">Guardian verification required.</p>
                            @endif
                            @if ($member->verified_ppi_score === null)
                                <p class="text-sm text-amber-800 dark:text-amber-200">Verified PPI score required.</p>
                            @endif
                            @if ($member->orientation_consent === 'consented' && ! $needsVerification && $member->verified_ppi_score !== null)
                                <label class="flex items-center gap-2 text-sm">
                                    <input type="checkbox" name="selected[]" value="{{ $member->id }}" form="finalize-{{ $round->id }}" x-model="selected" x-on:change="reviewing = false" @disabled($remainingDecisions)>
                                    Include in final list
                                </label>
                            @endif
                        @else
                            @if ($member->status === 'approved')<a class="underline" href="{{ route('applications.enrollment.create', $member) }}">Enroll beneficiary</a>@endif
                        @endif
                        </div>
                    </article>
                @empty
                    <p>No households shortlisted for visits.</p>
                @endforelse
                @if (! $round->finalized_at && $members->isNotEmpty())
                    <form id="finalize-{{ $round->id }}" method="post" action="{{ route('intake-rounds.finalize', $round->id) }}" class="space-y-3 border-t border-zinc-200 pt-4 dark:border-zinc-700">@csrf
                        <h3 class="font-semibold">Final selection</h3>
                        <p class="text-sm" aria-live="polite">
                            <strong x-text="selected.length">0</strong> of {{ $round->allocation }} selected
                            &middot; Average verified PPI score <strong x-text="selected.length ? (scoreTotal / selected.length).toFixed(2) : '—'">—</strong>
                        </p>
                        <p class="text-sm">The final list must fit the allocation and have an average verified PPI score of 28 or lower.</p>
                        <flux:button type="button" variant="primary" x-show="!reviewing" x-on:click="reviewing = true; $nextTick(() => $refs.confirmation.focus())" x-bind:disabled="!canFinalize">Review final selection</flux:button>
                        <div class="space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" x-show="reviewing" x-cloak>
                            <h4 class="font-semibold" tabindex="-1" x-ref="confirmation">Confirm enrollment</h4>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <p class="font-medium">Will be enrolled</p>
                                    <ul class="list-disc ps-5 text-sm">
                                        <template x-for="member in enrolled" x-bind:key="member.id"><li x-text="member.label"></li></template>
                                    </ul>
                                </div>
                                <div>
                                    <p class="font-medium">Will be closed</p>
                                    <p class="text-sm" x-show="closed.length === 0">None</p>
                                    <ul class="list-disc ps-5 text-sm">
                                        <template x-for="member in closed" x-bind:key="member.id"><li x-text="member.label"></li></template>
                                    </ul>
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <flux:button type="submit" variant="primary" x-bind:disabled="!canFinalize">Approve and enroll selected households</flux:button>
                                <flux:button type="button" x-on:click="reviewing = false">Back to selection</flux:button>
                            </div>
                        </div>
                    </form>
                @endif
            </section>
        @empty
            <p class="text-sm text-zinc-600 dark:text-zinc-300">No intake rounds found.</p>
        @endforelse
        {{ $rounds->links() }}
    </main>
</x-layouts::app>
