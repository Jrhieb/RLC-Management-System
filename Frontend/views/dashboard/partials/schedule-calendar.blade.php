@php
    $calendarMonth = $calendarMonth ?? $today->copy()->startOfMonth();
    $calendarActivities = $calendarActivities ?? collect();
    $todayDate = $today->toDateString();
    // Ang kasalukuyang buwan ay nagsisimula sa ngayong araw; ang iba, sa unang may activity.
    $showsToday = $calendarMonth->isSameMonth($today);
    $selectedDate = $showsToday ? $todayDate : $calendarActivities->keys()->first();
    $calendarFilters = array_replace($dashboardFilters, ['week' => null]);
    $leadingDays = $calendarMonth->dayOfWeekIso - 1;
    $lastCell = (int) ceil(($leadingDays + $calendarMonth->daysInMonth) / 7) * 7;
    $calendarWeeks = array_chunk(range(1 - $leadingDays, $lastCell - $leadingDays), 7);
@endphp

<section class="rlc-panel rlc-schedule-calendar rlc-board-schedule" aria-labelledby="dashboard-calendar" x-data="{ selectedDate: @js($selectedDate) }">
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
                            @if ($activityCount || $date === $todayDate)
                                <button type="button" class="rlc-schedule-day" @if ($date >= $todayDate) data-upcoming @endif
                                    aria-label="{{ $day->format('l, F j, Y') }}, {{ $activityCount }} {{ str('activity')->plural($activityCount) }}"
                                    aria-controls="calendar-preview-{{ $date }}" @if ($date === $todayDate) aria-current="date" @endif
                                    x-bind:aria-pressed="selectedDate === @js($date)" x-on:click="selectedDate = @js($date)">
                                    <time datetime="{{ $date }}">{{ $dayNumber }}</time>
                                    @if ($activityCount)<span aria-hidden="true" class="rlc-schedule-dot"></span>@endif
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

    <div class="rlc-schedule-days">
        @if ($showsToday)
            <section class="rlc-schedule-preview" id="calendar-preview-{{ $todayDate }}" aria-labelledby="dashboard-today" x-show="selectedDate === @js($todayDate)">
                <h3 id="dashboard-today">Today’s Activities</h3>
                @forelse ($calendarActivities->get($todayDate, collect()) as $activity)
                    @include('dashboard.partials.schedule-event')
                @empty
                    <p class="rlc-schedule-hint">No activities scheduled today.</p>
                @endforelse
            </section>
        @elseif ($calendarActivities->isEmpty())
            <p class="rlc-schedule-hint">No activities scheduled this month.</p>
        @endif
        @foreach ($calendarActivities->reject(fn ($activities, $date) => $date === $todayDate) as $date => $activities)
            <section class="rlc-schedule-preview" id="calendar-preview-{{ $date }}" x-show="selectedDate === @js($date)" @if ($date !== $selectedDate) x-cloak @endif>
                <h3>{{ $activities->first()->activity_date->format('l, F j') }}</h3>
                @foreach ($activities as $activity)
                    @include('dashboard.partials.schedule-event')
                @endforeach
            </section>
        @endforeach
    </div>
</section>
