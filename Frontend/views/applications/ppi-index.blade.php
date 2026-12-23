{{-- Dito nagsisimula ang staff review ng PPI household applications gamit ang listahan at mga filter. --}}
<x-layouts::app title="PPI Applications">
    <div class="mx-auto min-w-0 max-w-screen-2xl space-y-5">
        @include('applications.workspace-summary', ['title' => match (request('queue')) { 'unassigned' => 'Needs assignment', 'all' => 'All PPI applications', 'shortlist' => 'Initial shortlist', default => 'PPI Applications' }])
        @include('applications.queues')
        <nav aria-label="Application lists" class="flex flex-wrap gap-4">
            <a class="underline" href="{{ route('ppi-applications.index') }}" @unless ($screenedOut) aria-current="page" @endunless>Review queue</a>
            <a class="underline" href="{{ route('ppi-applications.index', ['screening' => 'not-passed']) }}" @if ($screenedOut) aria-current="page" @endif>Did not pass screening</a>
            <a class="underline" href="{{ route('program-application') }}">Existing applications</a>
        </nav>
        @unless ($screenedOut)<p class="text-sm text-zinc-600 dark:text-zinc-300">Within each stage, applications start with the lowest PPI score.</p>@endunless
        @if (request('queue') === 'shortlist')
            @if ($errors->any())<div role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
            <form id="initial-shortlist" method="post" action="{{ route('intake-rounds.shortlist') }}" class="space-y-2 rounded-xl border p-4">@csrf
                <h2 class="font-semibold">Choose households for home visits</h2>
                <p>Select up to the allocation plus 20%. The initial list's average original PPI score must be 28 or lower.</p>
                <label>Intake round<select required name="round_id"><option value="">Choose a round</option>@foreach ($rounds as $round)<option value="{{ $round->id }}">{{ $round->name }}</option>@endforeach</select></label>
                <button type="submit" class="rlc-button">Add selected households</button>
            </form>
        @endif
        @include('applications.workspace-table', ['isPpi' => true])
    </div>
</x-layouts::app>
