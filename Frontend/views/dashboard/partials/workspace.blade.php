{{-- Pinagsasama ang dashboard summary at workflow links na available sa role ng staff. --}}
<x-layouts::app :title="'Dashboard'">
    @php
        $queue = $isCaseworker ? route('applications.assigned') : route('ppi-applications.index', ['queue' => 'all']);
        $beneficiaries = route($isCaseworker ? 'my-caseload.index' : 'beneficiaries.index', ['status' => 'active']);
        $reportDates = ['date_from' => $today->copy()->subDays(6)->toDateString(), 'date_to' => $today->toDateString()];
        $weekStart = $today->copy()->startOfWeek()->addWeeks($weekOffset);
        $cards = [
            ['Activities', $activitiesCount, 'Program activities', 'calendar', 'green', route('activities.index')],
            ['Attendance', $attendanceCount, 'Attendance check-ins', 'radio', 'blue', route('reports.index')],
            ['Assistance', $assistanceReleasesCount, 'Assistance releases', 'document', 'orange', route('reports.index')],
            ['Applications', $pendingApplicationsCount, $isCaseworker ? 'Assigned for assessment' : 'Pending review', 'document', 'violet', $queue],
        ];
    @endphp
    <main class="rlc-dashboard rlcp-dashboard-brand rlc-wire-dashboard"
        @if ($isCaseworker) x-data="caseloadDashboard" data-caseload-dashboard data-endpoint="{{ route('dashboard.caseload', absolute: false) }}" @endif>
        <div class="rlc-wire-main">
            <section class="rlc-panel rlc-wire-hero" aria-labelledby="active-beneficiaries">
                <h2 id="active-beneficiaries">Active Beneficiaries</h2>
                <div class="rlc-wire-hero-content">
                    <p class="rlc-wire-count" @if ($isCaseworker) data-caseload-count="active" @endif>{{ number_format($activeBeneficiariesCount) }}</p>
                    <div>
                        <p>{{ $isCaseworker ? 'Active beneficiaries assigned to you.' : 'Currently registered and active in the program.' }}</p>
                        <a class="rlc-button" href="{{ $beneficiaries }}" wire:navigate>View beneficiaries <x-rlcp-icon name="arrow" /></a>
                    </div>
                </div>
            </section>
            <nav class="rlc-panel rlc-wire-stats" aria-label="Dashboard summary">
                @foreach ($cards as [$label, $count, $description, $icon, $tone, $href])
                    <a href="{{ $href }}" class="rlc-wire-stat rlc-tone-{{ $tone }}" aria-label="{{ $label }} ({{ $description }}), {{ number_format($count) }}" wire:navigate>
                        <span class="rlc-icon-box" aria-hidden="true"><x-rlcp-icon :name="$icon" /></span>
                        <span><span class="rlc-wire-stat-label">{{ $label }}</span><strong>{{ number_format($count) }}</strong></span>
                    </a>
                @endforeach
            </nav>
            <div class="rlc-wire-lower">
                <section class="rlc-panel" aria-labelledby="dashboard-attendance">
                    <div class="rlc-panel-heading">
                        <div class="rlc-heading-title"><div><h2 id="dashboard-attendance">Attendance Overview</h2><p>Last 7 days &middot; Philippine time</p></div></div>
                        <a class="rlc-button rlc-button-small" href="{{ route('reports.index', $reportDates) }}" wire:navigate>View details <x-rlcp-icon name="arrow" /></a>
                    </div>
                    @if ($attendanceRows->isNotEmpty())
                        <table class="rlc-wire-table">
                            <thead><tr><th scope="col">Beneficiary</th><th scope="col">Program</th><th scope="col">Date</th><th scope="col">Status</th></tr></thead>
                            <tbody>
                            @foreach ($attendanceRows as $row)
                                <tr>
                                    <td data-label="Beneficiary">{{ $row->beneficiary?->full_name ?? 'Beneficiary unavailable' }}</td>
                                    <td data-label="Program">{{ $row->activity?->title ?? 'Activity unavailable' }}</td>
                                    <td data-label="Date">{{ $row->checked_in_at->copy()->timezone('Asia/Manila')->format('M j, Y') }}</td>
                                    <td data-label="Status"><span class="rlc-tag">Checked in</span></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="rlc-list"><div class="rlc-empty rlc-empty-compact"><p>No attendance check-ins in the last 7 days.</p></div></div>
                    @endif
                    @isset($attendanceTrend)
                        <p class="rlc-chart-caption">{{ number_format($attendanceTrend->sum('count')) }} check-ins this period</p>
                    @endisset
                </section>
                <section class="rlc-panel" aria-labelledby="dashboard-today">
                    <div class="rlc-heading-title"><div><h2 id="dashboard-today">Today’s Activities</h2><p>Up to 5 scheduled activities</p></div></div>
                    <div class="rlc-list">
                        @forelse ($todaysActivities as $activity)
                            <a href="{{ route('activities.show', $activity) }}" class="rlc-list-card rlc-interactive" wire:navigate>
                                <span class="rlc-dot"></span><div class="rlc-list-copy"><h3>{{ $activity->title }}</h3><p>{{ $activity->start_time ? \Illuminate\Support\Carbon::parse($activity->start_time)->format('g:i A') : 'Time not set' }}</p></div><x-rlcp-icon name="chevron" />
                            </a>
                        @empty
                            <div class="rlc-empty">
                                <x-rlcp-icon name="calendar" /><p>No activities scheduled today.</p>
                                @can('create', \App\Models\ProgramActivity::class)
                                    <a class="rlc-button" href="{{ route('activities.create') }}" wire:navigate>Create activity <x-rlcp-icon name="arrow" /></a>
                                @else
                                    <a class="rlc-button" href="{{ route('activities.index') }}" wire:navigate>View activities <x-rlcp-icon name="arrow" /></a>
                                @endcan
                            </div>
                        @endforelse
                    </div>
                </section>
            </div>
        </div>
        <aside class="rlc-wire-side" aria-label="Dashboard schedule and applications">
            <a class="rlc-panel rlc-wire-profile rlc-interactive" href="{{ route('profile.edit') }}" wire:navigate>
                <span class="rlc-avatar" aria-hidden="true">{{ auth()->user()->initials() }}</span>
                <span class="rlc-list-copy"><strong>{{ auth()->user()->name }}</strong><span>{{ $isCaseworker ? 'Caseworker' : 'Project Director' }}</span></span>
                <x-rlcp-icon name="chevron" />
            </a>
            <section class="rlc-panel" aria-labelledby="dashboard-calendar">
                <div class="rlc-panel-heading rlc-wire-calendar-header">
                    <h2 id="dashboard-calendar">Schedule Calendar</h2>
                    <div class="rlc-wire-week-controls">
                        @if ($weekOffset > -520)<a class="rlc-button rlc-button-small" href="{{ route('dashboard', ['week' => $weekOffset - 1]) }}" aria-label="Previous week" wire:navigate>‹</a>@endif
                        @if ($weekOffset < 520)<a class="rlc-button rlc-button-small" href="{{ route('dashboard', ['week' => $weekOffset + 1]) }}" aria-label="Next week" wire:navigate>›</a>@endif
                        <span>{{ $weekStart->format('M Y') }}</span>
                    </div>
                </div>
                <ol class="rlc-wire-week" aria-label="Days of the week">
                    @foreach (range(0, 6) as $offset)
                        @php($day = $weekStart->copy()->addDays($offset))
                        <li><span aria-hidden="true">{{ $day->format('D') }}</span><time datetime="{{ $day->toDateString() }}" aria-label="{{ $day->format('l, F j, Y') }}" @if ($day->isSameDay($today)) aria-current="date" @endif>{{ $day->day }}</time></li>
                    @endforeach
                </ol>
            </section>
            <section class="rlc-panel" aria-labelledby="dashboard-applications">
                <div class="rlc-panel-heading">
                    <h2 id="dashboard-applications">Work queue</h2>
                    <flux:dropdown position="bottom" align="end">
                        <flux:button icon="ellipsis-horizontal" variant="ghost" size="sm" aria-label="Work queue options" title="Work queue options" />
                        <flux:menu>
                            <flux:menu.item icon="document-text" :href="$queue" wire:navigate>View all applications</flux:menu.item>
                            @if ($isCaseworker)
                                <flux:menu.item icon="calendar" :href="route('applications.assigned', ['queue' => 'today'])" wire:navigate>Today's visits</flux:menu.item>
                            @else
                                <flux:menu.item icon="calendar" :href="route('intake-rounds.index')" wire:navigate>Intake rounds</flux:menu.item>
                            @endif
                        </flux:menu>
                    </flux:dropdown>
                </div>
                <div class="rlc-list">
                    @foreach ($workQueues as $workQueue)
                        <a class="rlc-list-card rlc-interactive" href="{{ $workQueue['url'] }}" wire:navigate>
                            <span class="rlc-avatar"><x-rlcp-icon :name="$workQueue['icon']" /></span>
                            <div class="rlc-list-copy"><h3>{{ $workQueue['label'] }}</h3></div>
                            <span class="rlc-wire-queue-count">{{ number_format($workQueue['count']) }}</span>
                            <x-rlcp-icon name="chevron" />
                        </a>
                    @endforeach
                </div>
            </section>
            <section class="rlc-panel" aria-labelledby="dashboard-follow-ups">
                <div class="rlc-panel-heading"><h2 id="dashboard-follow-ups">Follow-ups</h2><a class="rlc-button rlc-button-small" href="{{ route($isCaseworker ? 'applications.assigned' : 'applications.index', ['queue' => 'scheduled-follow-ups']) }}" aria-label="View all follow-ups" wire:navigate>View all</a></div>
                <div class="rlc-list">
                    @forelse ($followUps as $case)
                        <a class="rlc-list-card rlc-interactive" href="{{ route('applications.show', $case) }}" wire:navigate>
                            <x-rlcp-icon name="calendar" />
                            <div class="rlc-list-copy"><h3>{{ $case->guardian_name }}</h3><p>{{ \Illuminate\Support\Carbon::parse($case->next_follow_up_at, 'UTC')->timezone('Asia/Manila')->format('M j, Y') }}</p></div>
                            @if ($case->follow_up_overdue)
                                <span class="rlc-tag rlc-wire-overdue">Overdue</span>
                            @endif
                            <x-rlcp-icon name="chevron" />
                        </a>
                    @empty
                        <p class="rlc-wire-empty">No scheduled follow-ups.</p>
                    @endforelse
                </div>
            </section>
        </aside>
        @if ($isCaseworker)
            <details class="rlc-panel rlc-wire-caseload">
                <summary>My Caseload</summary>
                <button type="button" class="rlc-button rlc-button-small" x-on:click="refresh(true)" :disabled="refreshing">Refresh caseload</button>
                <div class="rlc-caseload-loading-region" :aria-busy="refreshing.toString()">
                    @include('dashboard.partials.caseload-preview')
                    <x-rlcp-loading-skeleton class="rlc-caseload-skeleton" />
                </div>
                <p class="rlc-caseload-error" role="status" x-cloak x-show="error" x-text="error"></p>
            </details>
        @endif
    </main>
</x-layouts::app>
