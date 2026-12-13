{{-- Dito pumipili ang staff ng application na kailangan nilang i-review at i-follow up. --}}
<x-layouts::app :title="__('Applications')">
    <div class="mx-auto min-w-0 max-w-screen-2xl space-y-5">
        @if (request()->routeIs('applications.assigned'))
            <flux:link :href="route('my-caseload.folders')">Back to My Caseload</flux:link>
        @endif
        @include('applications.workspace-summary', ['title' => match (request('queue')) {
            'today' => "Today's visits",
            'scheduling' => 'Needs scheduling',
            'follow-up' => 'Follow-up',
            'assessment' => 'Assessments to review',
            default => auth()->user()->isProjectDirector() ? 'Existing applications' : 'My assigned applications',
        }])
        @include('applications.queues')
        @can('viewAny', \App\Models\PpiHouseholdApplication::class)
            <a class="underline" href="{{ route('ppi-applications.index') }}">Open PPI applications</a>
        @endcan
        @include('applications.workspace-table')
    </div>
</x-layouts::app>
