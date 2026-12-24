{{-- Pinagdurugtong ng navigation na ito ang magkakaugnay na intake queues para madaling lumipat ang staff. --}}
<nav aria-label="Application queues" class="flex flex-wrap gap-3 rounded-xl border p-4">
    @if (auth()->user()->isProjectDirector())
        <a class="rlc-button" href="{{ route('ppi-applications.index', ['queue' => 'unassigned']) }}">Needs assignment</a>
        <a class="rlc-button" href="{{ route('program-application', ['status' => 'for_approval']) }}">Assessments to review</a>
        <a class="rlc-button" href="{{ route('ppi-applications.index', ['queue' => 'all']) }}">All PPI applications</a>
        <a class="rlc-button" href="{{ route('ppi-applications.index', ['queue' => 'shortlist']) }}">Initial shortlist</a>
        <a class="rlc-button" href="{{ route('intake-rounds.index') }}">Intake rounds</a>
    @else
        <a class="rlc-button" href="{{ route('applications.assigned', ['queue' => 'today']) }}">Today's visits</a>
        <a class="rlc-button" href="{{ route('applications.assigned', ['queue' => 'scheduling']) }}">Needs scheduling</a>
        <a class="rlc-button" href="{{ route('applications.assigned', ['queue' => 'follow-up']) }}">Follow-up</a>
        <a class="rlc-button" href="{{ route('applications.assigned') }}">All assigned applications</a>
    @endif
</nav>
