@php
    $activity = config('public-activity');
    $hasPublicUrl = static fn ($url): bool => is_string($url)
        && filter_var($url, FILTER_VALIDATE_URL) !== false
        && in_array(strtolower(parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
@endphp

@if (filled($activity['title']) && filled($activity['description'])
    && $hasPublicUrl($activity['poster_url']) && $hasPublicUrl($activity['join_url']))
    <div class="public-empty-state">
        <span class="public-empty-state__icon"><x-public.icon name="calendar" /></span>
        <div>
            <h3>{{ $activity['title'] }}</h3>
            <p>{{ $activity['description'] }}</p>
            <button class="public-button public-button--red" type="button" data-public-activity-open
                aria-haspopup="dialog" aria-controls="public-activity-popup" hidden>View activity</button>
        </div>
    </div>
    <dialog id="public-activity-popup" class="public-activity-popup" data-public-activity-popup
        aria-labelledby="public-activity-title" aria-describedby="public-activity-description">
        <div class="public-activity-popup__content">
            <button class="public-activity-popup__close" type="button" data-public-activity-close autofocus>Close</button>
            <img src="{{ $activity['poster_url'] }}" alt="Poster for {{ $activity['title'] }}" referrerpolicy="no-referrer">
            <div class="public-activity-popup__details">
                <h2 id="public-activity-title">{{ $activity['title'] }}</h2>
                <p id="public-activity-description">{{ $activity['description'] }}</p>
                <div class="public-activity-popup__actions">
                    <a class="public-button public-button--red" href="{{ $activity['join_url'] }}">Join now</a>
                    @if ($hasPublicUrl($activity['post_url']))
                        <a class="public-activity-popup__more" href="{{ $activity['post_url'] }}">More details on social media</a>
                    @endif
                </div>
            </div>
        </div>
    </dialog>
@else
    {{ $slot }}
@endif
