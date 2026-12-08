{{-- Pinagsasama ang dashboard summary at workflow links na available sa role ng staff. --}}
<x-layouts::app :title="'Dashboard'">
    @php
        $queue = $isCaseworker ? route('applications.assigned') : route('ppi-applications.index', ['queue' => 'all']);
        $beneficiaries = route($isCaseworker ? 'my-caseload.index' : 'beneficiaries.index', ['status' => 'active']);
        $reportDates = ['date_from' => $today->copy()->subDays(6)->toDateString(), 'date_to' => $today->toDateString()];
        $weekStart = $today->copy()->startOfWeek()->addWeeks($weekOffset);
        $monthDates = ['date_from' => $today->copy()->startOfMonth()->toDateString(), 'date_to' => $today->toDateString()];
        $releaseTotal = $assistanceDistribution->sum();
        $cards = [
            ['Active Beneficiaries', $activeBeneficiariesCount, 'users', $beneficiaries, null],
            ['Activities This Month', $activitiesThisMonth, 'calendar', route('activities.index'), $previousActivities],
            ['Assistance Released This Month', $releaseTotal, 'gift', route('reports.index', $monthDates), $previousAssistance],
            ['Pending Applications', $pendingApplicationsCount, 'document-text', $queue, null],
        ];
        $chartStep = max(1, (int) ceil(max(array_column($participation, 'count')) / 3));
        $chartMax = $chartStep * 3;
        $points = [];
        foreach ($participation as $index => $month) {
            $points[] = (12 + 576 * $index / (count($participation) - 1)).','.(132 - 120 * $month['count'] / $chartMax);
        }
        $chartPoints = implode(' ', $points);
        $categories = ['education' => 'Education', 'healthcare' => 'Healthcare', 'gifts' => 'Gifts', 'other' => 'Other'];
        $colors = ['#b91c1c', '#d88a00', '#e78792', '#7663a8'];
        $stops = [];
        $offset = 0;
        foreach ($assistanceDistribution as $category => $count) {
            $end = $offset + $count / $releaseTotal * 100;
            $stops[] = $colors[count($stops) % count($colors)].' '.$offset.'% '.$end.'%';
            $offset = $end;
        }
    @endphp
    <main class="rlc-dashboard rlcp-dashboard-brand rlc-staff-dashboard"
        @if ($isCaseworker) x-data="caseloadDashboard" data-caseload-dashboard data-endpoint="{{ route('dashboard.caseload', absolute: false) }}" @endif>
        <header class="rlc-staff-intro">
            <div><h1>Staff Dashboard</h1><p>Welcome back, {{ $isCaseworker ? 'Caseworker' : 'Project Director' }}.</p></div>
            <time datetime="{{ $today->toDateString() }}"><flux:icon.calendar class="size-5" />{{ $today->format('D, M j, Y') }}</time>
        </header>

        <nav class="rlc-staff-metrics" aria-label="Dashboard summary">
            @foreach ($cards as [$label, $count, $icon, $href, $previous])
                <a href="{{ $href }}" class="rlc-wire-stat rlc-staff-metric" wire:navigate>
                    <flux:icon :name="$icon" class="size-7" />
                    <span>
                        <strong @if ($isCaseworker && $loop->first) data-caseload-count="active" @endif>{{ number_format($count) }}</strong>
                        <span class="rlc-wire-stat-label">{{ $label }}</span>
                        @if ($previous !== null)
                            @php($change = $previous > 0 ? round(($count - $previous) / $previous * 100, 1) : $count)
                            <small>{{ $change > 0 ? '+' : '' }}{{ number_format($change, $previous > 0 ? 1 : 0) }}{{ $previous > 0 ? '%' : '' }} vs. this time last month</small>
                        @endif
                    </span>
                </a>
            @endforeach
        </nav>

        <div class="rlc-staff-charts">
            <section class="rlc-panel" aria-labelledby="participation-heading">
                <div class="rlc-panel-heading">
                    <div><h2 id="participation-heading">Program Participation</h2><p>Attendance check-ins</p></div>
                    <flux:dropdown position="bottom" align="end">
                        <flux:button size="sm" icon:trailing="chevron-down" aria-label="Participation range, last {{ $dashboardFilters['range'] }} months">Last {{ $dashboardFilters['range'] }} months</flux:button>
                        <flux:menu>
                            @foreach ([3, 6, 12] as $months)
                                <flux:menu.item :href="route('dashboard', array_replace($dashboardFilters, ['range' => $months]))"
                                    :aria-current="$dashboardFilters['range'] === $months ? 'true' : null" wire:navigate>Last {{ $months }} months</flux:menu.item>
                            @endforeach
                        </flux:menu>
                    </flux:dropdown>
                </div>
                @if (array_sum(array_column($participation, 'count')) > 0)
                    <div class="rlc-chart-plot" aria-hidden="true">
                        <div class="rlc-chart-scale">
                            @foreach ([$chartMax, $chartStep * 2, $chartStep, 0] as $tick)<span>{{ number_format($tick) }}</span>@endforeach
                        </div>
                    <svg class="rlc-participation-plot" viewBox="0 0 600 144" preserveAspectRatio="none" aria-hidden="true">
                        <path class="rlc-chart-grid" d="M0 12H600 M0 52H600 M0 92H600 M0 132H600" />
                        <polygon class="rlc-chart-area" points="12,132 {{ $chartPoints }} 588,132" />
                        <polyline class="rlc-chart-line" points="{{ $chartPoints }}" />
                    </svg>
                    <div class="rlc-chart-months" aria-hidden="true">
                        @foreach ($participation as $month)
                            @if (count($participation) <= 6 || $loop->first || $loop->last || $loop->index % 2 === 0)
                                <span>{{ substr($month['label'], 0, 3) }}</span>
                            @endif
                        @endforeach
                    </div>
                    </div>
                    <details class="rlc-chart-values">
                        <summary>View monthly counts</summary>
                        <dl>@foreach ($participation as $month)<div><dt>{{ $month['label'] }}</dt><dd>{{ number_format($month['count']) }}</dd></div>@endforeach</dl>
                    </details>
                @else
                    <p class="rlc-wire-empty" role="status">No attendance check-ins in this period.</p>
                @endif
            </section>

            <section class="rlc-panel" aria-labelledby="distribution-heading">
                <div class="rlc-panel-heading"><div><h2 id="distribution-heading">Assistance Distribution</h2><p>{{ $today->format('F Y') }}</p></div></div>
                @if ($releaseTotal > 0)
                    <div class="rlc-distribution">
                        <div class="rlc-distribution-ring" style="--distribution: conic-gradient({{ implode(', ', $stops) }})" aria-hidden="true">
                            <span><strong>{{ number_format($releaseTotal) }}</strong>Releases</span>
                        </div>
                        <ul aria-label="Assistance releases by category">
                            @foreach ($assistanceDistribution as $category => $count)
                                <li><span class="rlc-distribution-dot" style="--category-color: {{ $colors[$loop->index % count($colors)] }}" aria-hidden="true"></span><span>{{ $categories[$category] ?? \Illuminate\Support\Str::headline($category) }}</span><strong>{{ number_format($count) }}</strong><span>{{ number_format($count / $releaseTotal * 100, 1) }}%</span></li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    <p class="rlc-wire-empty" role="status">No assistance releases recorded this month.</p>
                @endif
            </section>
        </div>

        <section class="rlc-staff-workspace" aria-label="Activity workspace">
            <p class="sr-only" role="status">{{ ['recent' => 'Recent activities', 'upcoming' => 'Upcoming activities', 'pending' => 'Pending actions'][$dashboardFilters['tab']] }}{{ $dashboardFilters['area'] && $dashboardFilters['tab'] !== 'pending' ? ', '.$areas[$dashboardFilters['area']] : '' }}</p>
            <div class="rlc-staff-toolbar">
                <nav aria-label="Activity views">
                    @foreach (['recent' => 'Recent Activities', 'upcoming' => 'Upcoming Activities', 'pending' => 'Pending Actions'] as $tab => $label)
                        <a href="{{ route('dashboard', array_replace($dashboardFilters, ['tab' => $tab])) }}"
                            @if ($dashboardFilters['tab'] === $tab) aria-current="page" @endif wire:navigate>{{ $label }}</a>
                    @endforeach
                </nav>
                <div class="rlc-staff-tools">
                    @if ($dashboardFilters['tab'] !== 'pending')
                        <flux:dropdown position="bottom" align="end">
                            <flux:button icon="funnel" size="sm"> {{ $areas[$dashboardFilters['area']] ?? 'Filter' }} </flux:button>
                            <flux:menu>
                                @foreach (['' => 'All areas'] + $areas as $area => $label)
                                    <flux:menu.item :href="route('dashboard', array_replace($dashboardFilters, ['area' => $area ?: null]))"
                                        :aria-current="($dashboardFilters['area'] ?? '') === $area ? 'true' : null" wire:navigate>{{ $label }}</flux:menu.item>
                                @endforeach
                            </flux:menu>
                        </flux:dropdown>
                    @endif
                    @can('create', \App\Models\ProgramActivity::class)
                        <flux:modal.trigger name="dashboard-add-activity">
                            <flux:button type="button" variant="primary" icon="plus" size="sm" data-dashboard-add-activity>Add Activity</flux:button>
                        </flux:modal.trigger>
                    @endcan
                </div>
            </div>
            @if ($dashboardFilters['tab'] !== 'pending')
                <div class="rlc-panel rlc-staff-activity-list">
                    @if ($dashboardActivities->isNotEmpty())
                        <table class="rlc-wire-table">
                            <thead><tr><th scope="col">Activity</th><th scope="col">Check-ins</th><th scope="col">Date</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                            <tbody>
                                @foreach ($dashboardActivities as $activity)
                                    @php($status = $activity->activity_date->isSameDay($today) ? 'Today' : ($activity->activity_date->toDateString() > $today->toDateString() ? 'Upcoming' : 'Past'))
                                    <tr>
                                        <th scope="row"><a href="{{ route('activities.show', $activity) }}" wire:navigate>{{ $activity->title }}</a></th>
                                        <td data-label="Check-ins">{{ number_format($activity->attendances_count) }}</td>
                                        <td data-label="Date"><time datetime="{{ $activity->activity_date->toDateString() }}">{{ $activity->activity_date->format('M j, Y') }}</time></td>
                                        <td data-label="Status"><span class="rlc-activity-status" data-status="{{ strtolower($status) }}">{{ $status }}</span></td>
                                        <td class="rlc-activity-actions">
                                            <flux:dropdown position="bottom" align="end">
                                                <flux:button icon="ellipsis-horizontal" variant="ghost" size="sm" aria-label="Actions for {{ $activity->title }}" />
                                                <flux:menu>
                                                    <flux:menu.item :href="route('activities.show', $activity)" wire:navigate>View activity</flux:menu.item>
                                                    @can('update', $activity)
                                                        <flux:menu.item :href="route('activities.edit', $activity)" wire:navigate>Edit activity</flux:menu.item>
                                                    @endcan
                                                </flux:menu>
                                            </flux:dropdown>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <a class="rlc-staff-view-all" href="{{ route('activities.index') }}" wire:navigate>View all activities</a>
                    @else
                        <div class="rlc-wire-empty" role="status">
                            <p>{{ $dashboardFilters['area'] ? 'No activities match this filter.' : ($dashboardFilters['tab'] === 'upcoming' ? 'No upcoming activities are scheduled.' : 'No recent activities to show.') }}</p>
                            @if ($dashboardFilters['area'])
                                <a href="{{ route('dashboard', array_replace($dashboardFilters, ['area' => null])) }}" wire:navigate>Clear filters</a>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        @if ($dashboardFilters['tab'] === 'pending')
            <div class="rlc-wire-main">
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
                            <span class="rlc-avatar">
                                <flux:icon :name="$workQueue['icon'] === 'document' ? 'document-text' : $workQueue['icon']" class="size-5" />
                            </span>
                            <div class="rlc-list-copy"><h3>{{ $workQueue['label'] }}</h3></div>
                            <span class="rlc-wire-queue-count">{{ number_format($workQueue['count']) }}</span>
                            <flux:icon.chevron-right class="size-5" />
                        </a>
                    @endforeach
                </div>
            </section>
            <section class="rlc-panel" aria-labelledby="dashboard-follow-ups">
                <div class="rlc-panel-heading"><h2 id="dashboard-follow-ups">Follow-ups</h2><a class="rlc-button rlc-button-small" href="{{ route($isCaseworker ? 'applications.assigned' : 'applications.index', ['queue' => 'scheduled-follow-ups']) }}" aria-label="View all follow-ups" wire:navigate>View all</a></div>
                <div class="rlc-list">
                    @forelse ($followUps as $case)
                        <a class="rlc-list-card rlc-interactive" href="{{ route('applications.show', $case) }}" wire:navigate>
                            <flux:icon.calendar class="size-5" />
                            <div class="rlc-list-copy"><h3>{{ $case->guardian_name }}</h3><p>{{ \Illuminate\Support\Carbon::parse($case->next_follow_up_at, 'UTC')->timezone('Asia/Manila')->format('M j, Y') }}</p></div>
                            @if ($case->follow_up_overdue)
                                <span class="rlc-tag rlc-wire-overdue">Overdue</span>
                            @endif
                            <flux:icon.chevron-right class="size-5" />
                        </a>
                    @empty
                        <p class="rlc-wire-empty">No scheduled follow-ups.</p>
                    @endforelse
                </div>
            </section>
        </div>
        @endif
        </section>
        <aside class="rlc-wire-side" aria-label="Dashboard schedule">
            <section class="rlc-panel" aria-labelledby="dashboard-calendar">
                <div class="rlc-panel-heading rlc-wire-calendar-header">
                    <h2 id="dashboard-calendar">Schedule Calendar</h2>
                    <div class="rlc-wire-week-controls">
                        @if ($weekOffset > -520)<a class="rlc-button rlc-button-small" href="{{ route('dashboard', array_replace($dashboardFilters, ['week' => $weekOffset - 1])) }}" aria-label="Previous week" wire:navigate><flux:icon.chevron-left class="size-5" /></a>@endif
                        @if ($weekOffset < 520)<a class="rlc-button rlc-button-small" href="{{ route('dashboard', array_replace($dashboardFilters, ['week' => $weekOffset + 1])) }}" aria-label="Next week" wire:navigate><flux:icon.chevron-right class="size-5" /></a>@endif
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
            <section class="rlc-panel" aria-labelledby="dashboard-today">
                    <div class="rlc-heading-title"><div><h2 id="dashboard-today">Today’s Activities</h2><p>{{ $today->format('D, M j') }}</p></div></div>
                    <div class="rlc-list">
                        @forelse ($todaysActivities as $activity)
                            <a href="{{ route('activities.show', $activity) }}" class="rlc-list-card rlc-interactive" wire:navigate>
                                <span class="rlc-dot"></span><div class="rlc-list-copy"><h3>{{ $activity->title }}</h3><p>{{ $activity->start_time ? \Illuminate\Support\Carbon::parse($activity->start_time)->format('g:i A') : 'Time not set' }}</p></div><flux:icon.chevron-right class="size-5" />
                            </a>
                        @empty
                            <div class="rlc-empty">
                                <p>No activities scheduled today.</p>
                                @can('create', \App\Models\ProgramActivity::class)
                                    <a class="rlc-button" href="{{ route('activities.create') }}" wire:navigate>Create activity <flux:icon.arrow-right class="size-5" /></a>
                                @else
                                    <a class="rlc-button" href="{{ route('activities.index') }}" wire:navigate>View activities <flux:icon.arrow-right class="size-5" /></a>
                                @endcan
                            </div>
                        @endforelse
                    </div>
                </section>
        </aside>
        <section class="rlc-panel rlc-wire-attendance" aria-labelledby="dashboard-attendance">
                <div class="rlc-panel-heading">
                    <div class="rlc-heading-title"><div><h2 id="dashboard-attendance">Attendance Overview</h2><p>Last 7 days &middot; Philippine time</p></div></div>
                    <a class="rlc-button rlc-button-small" href="{{ route('reports.index', $reportDates) }}" wire:navigate>View details <flux:icon.arrow-right class="size-5" /></a>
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
        @can('create', \App\Models\ProgramActivity::class)
            <flux:modal name="dashboard-add-activity" class="w-full max-w-xl" :dismissible="false" aria-labelledby="dashboard-add-activity-title">
                <div class="space-y-4">
                    <div>
                        <flux:heading id="dashboard-add-activity-title" size="lg">Add Activity</flux:heading>
                        <flux:text class="mt-1">Fields marked * are required.</flux:text>
                    </div>

                    @include('activities.create-form', ['inModal' => true])
                </div>
            </flux:modal>
            @if (old('_activity_modal'))
                <div data-reopen-activity="true" x-data x-init="$nextTick(() => $flux.modal('dashboard-add-activity').show())"></div>
            @endif
        @endcan
    </main>
</x-layouts::app>
