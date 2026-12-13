{{-- Dito inaayos ang intake rounds at makikita kung aling rounds ang available para sa selection. --}}
<x-layouts::app title="Intake rounds">
    <main class="mx-auto max-w-4xl space-y-6">
        <h1 class="text-2xl font-semibold">Intake rounds</h1>
        @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<div role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <form method="post" action="{{ route('intake-rounds.store') }}" class="space-y-3 rounded-xl border p-4">@csrf
            <h2 class="text-lg font-semibold">Open intake round</h2>
            <label class="block">Round name<input class="block w-full rounded border p-2" required maxlength="100" name="name" value="{{ old('name') }}"></label>
            <label class="block">Allocated places<input class="block w-full rounded border p-2" required type="number" min="1" max="10000" name="allocation" value="{{ old('allocation') }}"></label>
            <button class="rlc-button" type="submit">Open round</button>
        </form>
        @foreach ($rounds as $round)
            @php
                $members = $cases->get($round->id, collect());
                $final = $members->whereIn('status', ['approved','enrolled']);
            @endphp
            <section class="space-y-4 rounded-xl border p-4">
                <h2 class="text-xl font-semibold">{{ $round->name }}</h2>
                <p>{{ $round->allocation }} allocated places &middot; {{ $members->count() }} of {{ (int) ceil($round->allocation * 1.2) }} initial places selected</p>
                @if (! $round->finalized_at)
                    <a class="underline" href="{{ route('ppi-applications.index', ['queue' => 'shortlist']) }}">Select households for home visits</a>
                @endif
                @if ($members->isNotEmpty())<p>Initial average original PPI score {{ number_format($members->avg(fn ($case) => $case->ppiApplication->ppi_score), 2) }}</p>@endif
                @if ($round->finalized_at)
                    <p>Final list &middot; {{ $final->count() }} selected &middot; Average verified PPI score {{ number_format($final->avg('verified_ppi_score'), 2) }}</p>
                    @if ($final->contains('status', 'enrolled'))
                        <flux:link :href="route('beneficiaries.index', ['intake_round' => $round->id])">View enrolled beneficiaries</flux:link>
                    @endif
                @endif
                @forelse ($members as $member)
                    <article class="space-y-2 border-t pt-3">
                        <a class="font-semibold underline" href="{{ route('applications.show', $member) }}">{{ $member->guardian_name }}</a>
                        <p>{{ $member->contactReference() }} &middot; Verified score {{ $member->verified_ppi_score }} &middot; {{ ucfirst($member->orientation_consent ?? 'Consent pending') }}</p>
                        @if (! $round->finalized_at && $member->status === 'orientation')
                            <form method="post" action="{{ route('applications.orientation-consent', $member) }}">@csrf
                                <label>Guardian response<select required name="consent"><option value="">Choose response</option><option value="consented">Gave consent</option><option value="declined">Declined</option></select></label>
                                <button class="rlc-button" type="submit">Record response</button>
                            </form>
                            @if ($member->orientation_consent === 'consented')
                                <label><input type="checkbox" name="selected[]" value="{{ $member->id }}" form="finalize-{{ $round->id }}"> Include in final list</label>
                            @endif
                        @else
                            <p>{{ ucfirst($member->status) }}</p>
                            @if ($member->status === 'approved')<a class="underline" href="{{ route('applications.enrollment.create', $member) }}">Enroll beneficiary</a>@endif
                        @endif
                    </article>
                @empty
                    <p>No households shortlisted for visits.</p>
                @endforelse
                @if (! $round->finalized_at && $members->isNotEmpty())
                    <form id="finalize-{{ $round->id }}" method="post" action="{{ route('intake-rounds.finalize', $round->id) }}">@csrf
                        <p>The final list must fit the allocation and have an average verified PPI score of 28 or lower.</p>
                        <button class="rlc-button" type="submit">Approve and enroll selected households</button>
                    </form>
                @endif
            </section>
        @endforeach
        {{ $rounds->links() }}
    </main>
</x-layouts::app>
