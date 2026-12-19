@php
    $calendarMonth = $calendarMonth ?? $today->copy()->startOfMonth();
    $calendarActivities = $calendarActivities ?? collect();
    $todayDate = $today->toDateString();
    $selectedDate = $calendarActivities->keys()->first(fn ($date) => $date >= $todayDate);
    $calendarFilters = array_replace($dashboardFilters, ['week' => null]);
    $leadingDays = $calendarMonth->dayOfWeekIso - 1;
    $lastCell = (int) ceil(($leadingDays + $calendarMonth->daysInMonth) / 7) * 7;
    $calendarWeeks = array_chunk(range(1 - $leadingDays, $lastCell - $leadingDays), 7);
@endphp

<section class="rlc-panel rlc-schedule-calendar" aria-labelledby="dashboard-calendar" x-data="{ selectedDate: @js($selectedDate) }">
    <div class="rlc-panel-heading rlc-wire-calendar-header">
        <h2 id="dashboard-calendar">Schedule Calendar</h2>
        <div class="rlc-schedule-navigation">
            @if ($calendarMonth->format('Y-m') !== '1000-01')
                <flux:button variant="ghost" size="sm" icon="chevron-left" aria-label="Previous month"
                    :href="route('dashboard', array_replace($calendarFilters, ['month' => $calendarMonth->copy()->subMonth()->format('Y-m')]), false).'#dashboard-calendar'" wire:navigate />
            @endif
            <time datetime="{{ $calendarMonth->format('Y-m') }}">{{ $calendarMonth->format('M Y') }}</time>
            @if ($calendarMonth->format('Y-m') !== '9999-12')
                <flux:button variant="ghost" size="sm" icon="chevron-right" aria-label="Next month"
                    :href="route('dashboard', array_replace($calendarFilters, ['month' => $calendarMonth->copy()->addMonth()->format('Y-m')]), false).'#dashboard-calendar'" wire:navigate />
            @endif
        </div>
    </div>

    <table class="rlc-schedule-grid" aria-label="{{ $calendarMonth->format('F Y') }} schedule">
        <thead>
            <tr>
                @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                    <th scope="col">{{ $weekday }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($calendarWeeks as $week)
                <tr>
                    @foreach ($week as $dayNumber)
                        @if ($dayNumber < 1 || $dayNumber > $calendarMonth->daysInMonth)
                            <td></td>
                            @continue
                        @endif
                        @php
                            $day = $calendarMonth->copy()->addDays($dayNumber - 1);
                            $date = $day->toDateString();
                            $activityCount = $calendarActivities->get($date)?->count() ?? 0;
                        @endphp
                        <td>
                            @if ($activityCount)
                                <button type="button" class="rlc-schedule-day" @if ($date >= $todayDate) data-upcoming @endif
                                    aria-label="{{ $day->format('l, F j, Y') }}, {{ $activityCount }} {{ str('activity')->plural($activityCount) }}"
                                    aria-controls="calendar-preview-{{ $date }}" @if ($date === $todayDate) aria-current="date" @endif
                                    x-bind:aria-pressed="selectedDate === @js($date)" x-on:click="selectedDate = @js($date)">
                                    <time datetime="{{ $date }}">{{ $dayNumber }}</time>
                                    <span aria-hidden="true" class="rlc-schedule-dot"></span>
                                </button>
                            @else
                                <time class="rlc-schedule-day" datetime="{{ $date }}" @if ($date === $todayDate) aria-current="date" @endif>{{ $dayNumber }}</time>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($calendarActivities->isEmpty())
        <p class="rlc-schedule-hint">No activities scheduled this month.</p>
    @else
        <p class="rlc-schedule-hint" x-show="!selectedDate" @if ($selectedDate) x-cloak @endif>Select a marked date to preview its activities.</p>
        @foreach ($calendarActivities as $date => $activities)
            <section class="rlc-schedule-preview" id="calendar-preview-{{ $date }}" x-show="selectedDate === @js($date)" @if ($date !== $selectedDate) x-cloak @endif>
                <h3>{{ $activities->first()->activity_date->format('l, F j') }}</h3>
                @foreach ($activities as $activity)
                    <details class="rlc-schedule-event">
                        <summary>
                            <span>
                                <strong>{{ $activity->title }}</strong>
                                <span>{{ $activity->start_time ? \Illuminate\Support\Carbon::parse($activity->start_time)->format('g:i A') : 'Time not set' }}</span>
                            </span>
                            <flux:icon.chevron-down variant="mini" class="size-4" aria-hidden="true" />
                        </summary>
                        <div class="rlc-schedule-event-details">
                            <p>{{ $activity->location ?: 'Location not set' }}</p>
                            @if ($activity->description)<p>{{ $activity->description }}</p>@endif
                            <flux:link :href="route('activities.show', $activity)" wire:navigate>View activity</flux:link>
                        </div>
                    </details>
                @endforeach
            </section>
        @endforeach
    @endif
</section>
