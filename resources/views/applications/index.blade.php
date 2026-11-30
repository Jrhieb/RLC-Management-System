{{-- Dito pumipili ang staff ng application na kailangan nilang i-review at i-follow up. --}}
<x-layouts::app :title="__('Applications')">
    <div class="mx-auto max-w-5xl space-y-6">
        @include('applications.queues')
        <flux:heading size="xl">Applications</flux:heading>
        @can('viewAny', \App\Models\PpiHouseholdApplication::class)
            <a class="underline" href="{{ route('ppi-applications.index') }}">Open PPI applications</a>
        @endcan
        <h2 class="text-lg font-semibold">{{ match(request('queue')) {
            'today' => "Today's visits",
            'scheduling' => 'Needs scheduling',
            'follow-up' => 'Follow-up',
            'assessment' => 'Assessments to review',
            default => auth()->user()->isProjectDirector() ? 'All cases' : 'My assigned applications',
        } }}</h2>
        @forelse ($applications as $application)
            <article class="rounded-xl border p-4">
                <a href="{{ route('applications.show', $application) }}">{{ $application->guardian_name }}</a>
                @if ($application->visit_at)
                    <p>{{ \Illuminate\Support\Carbon::parse($application->visit_at, 'UTC')->timezone('Asia/Manila')->format('g:i A') }} Philippine time &middot; {{ $application->barangay }}</p>
                @endif
                @if ($application->contact_number)<p>Phone ending {{ substr($application->contact_number, -4) }}</p>@endif
                <p>Reference: {{ $application->contactReference() }} · {{ $application->status === 'pending_review' ? 'Pending Review' : $application->status }}</p>
            </article>
        @empty
            <p>No applications in this queue.</p>
        @endforelse
        {{ $applications->links() }}
    </div>
</x-layouts::app>
