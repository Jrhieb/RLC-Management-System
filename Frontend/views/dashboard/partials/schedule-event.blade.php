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
