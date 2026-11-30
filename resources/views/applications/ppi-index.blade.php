{{-- Dito nagsisimula ang staff review ng PPI household applications gamit ang listahan at mga filter. --}}
<x-layouts::app title="PPI Applications">
    <div class="mx-auto max-w-5xl space-y-6">
        @include('applications.queues')
        <h1 class="text-2xl font-semibold">{{ match (request('queue')) { 'unassigned' => 'Needs assignment', 'all' => 'All PPI applications', 'shortlist' => 'Initial shortlist', default => 'PPI Applications' } }}</h1>
        <nav aria-label="Application lists" class="flex flex-wrap gap-4">
            <a class="underline" href="{{ route('ppi-applications.index') }}" @unless ($screenedOut) aria-current="page" @endunless>Review queue</a>
            <a class="underline" href="{{ route('ppi-applications.index', ['screening' => 'not-passed']) }}" @if ($screenedOut) aria-current="page" @endif>Did not pass screening</a>
            <a class="underline" href="{{ route('applications.index') }}">Existing applications</a>
        </nav>
        @unless ($screenedOut)<p>Applications are ordered from lowest to highest PPI score.</p>@endunless
        @if (request('queue') === 'shortlist')
            @if ($errors->any())<div role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
            <form id="initial-shortlist" method="post" action="{{ route('intake-rounds.shortlist') }}" class="space-y-2 rounded-xl border p-4">@csrf
                <h2 class="font-semibold">Choose households for home visits</h2>
                <p>Select up to the allocation plus 20%. The initial list's average original PPI score must be 28 or lower.</p>
                <label>Intake round<select required name="round_id"><option value="">Choose a round</option>@foreach ($rounds as $round)<option value="{{ $round->id }}">{{ $round->name }}</option>@endforeach</select></label>
                <button type="submit" class="rlc-button">Add selected households</button>
            </form>
        @endif
        @forelse ($applications as $application)
            <article class="rounded-xl border p-4">
                @if (request('queue') === 'shortlist')<label class="block"><input form="initial-shortlist" type="checkbox" name="selected[]" value="{{ $application->id }}"> Select {{ $application->reference }}</label>@endif
                <a class="font-semibold underline" href="{{ route('ppi-applications.show', $application) }}">{{ $application->child_first_name }} {{ $application->child_last_name }}</a>
                <p>{{ $application->barangay }} &middot; Phone ending {{ substr($application->contact_number, -4) }}</p>
                <p>{{ $application->reference }} · {{ $application->beneficiaryApplication ? ucwords(str_replace('_', ' ', $application->beneficiaryApplication->status)) : $application->status->label() }} · PPI score {{ $application->ppi_score ?? 'Unavailable' }}</p>
            </article>
        @empty
            <p>No applications in this list.</p>
        @endforelse
        {{ $applications->links() }}
    </div>
</x-layouts::app>
