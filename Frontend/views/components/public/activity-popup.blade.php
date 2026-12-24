@php
    $activity = config('public-activity');
    $hasPublicUrl = static fn ($url): bool => is_string($url)
        && filter_var($url, FILTER_VALIDATE_URL) !== false
        && in_array(strtolower(parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);

    $today = now('Asia/Manila')->toDateString();
    $startsOn = $activity['starts_on'] ?? null;
    $endsOn = $activity['ends_on'] ?? null;
    $isOver = filled($endsOn) && $today > $endsOn;
    $isOngoing = filled($startsOn) && filled($endsOn) && $today >= $startsOn && ! $isOver;
    $eventDates = filled($startsOn) && filled($endsOn)
        ? implode(' – ', array_unique(array_map(static fn ($date): string => \Illuminate\Support\Carbon::parse($date)->format('M j, Y'), [$startsOn, $endsOn])))
        : null;

    $featuredPost = $activity['featured_post_url'] ?? null;
    $isFeatured = $hasPublicUrl($featuredPost);
    $embedUrl = $isFeatured ? 'https://www.facebook.com/plugins/post.php?href='.rawurlencode($featuredPost).'&show_text=true&width=500' : null;
    $posterUrl = $activity['poster_url'];
    $title = $activity['title'] ?? ($isFeatured ? ($isOngoing ? 'Church Event: happening now' : 'Upcoming Church Event') : null);
    $description = $activity['description'] ?? ($isFeatured ? 'See the latest announcement from Risen Lord Church.' : null);
    $joinUrl = $isFeatured ? $featuredPost : $activity['join_url'];
    $postUrl = $isFeatured ? $featuredPost : $activity['post_url'];
    $hasJoinLink = $hasPublicUrl($joinUrl) && $joinUrl !== $postUrl;

    $facebookIcon = 'M22 12a10 10 0 1 0-11.56 9.88v-6.99H7.9V12h2.54V9.8c0-2.5 1.49-3.89 3.77-3.89 1.09 0 2.23.2 2.23.2v2.45h-1.26c-1.24 0-1.63.77-1.63 1.56V12h2.77l-.44 2.89h-2.33v6.99A10 10 0 0 0 22 12Z';
@endphp

@if (! $isOver && filled($title) && filled($description) && ($embedUrl || $hasPublicUrl($posterUrl)) && $hasPublicUrl($joinUrl))
    <div class="public-empty-state">
        <span class="public-empty-state__icon"><x-public.icon name="calendar" /></span>
        <div>
            <h3>{{ $title }}</h3>
            @if ($eventDates)
                <p><strong>{{ $eventDates }}</strong></p>
            @endif
            <p>{{ $description }}</p>
            <button class="public-button public-button--red" type="button" data-public-activity-open
                aria-haspopup="dialog" aria-controls="public-activity-popup" hidden>View activity</button>
        </div>
    </div>
    <dialog id="public-activity-popup" class="public-activity-popup" data-public-activity-popup
        aria-labelledby="public-activity-title" aria-describedby="public-activity-description">
        <div class="public-activity-popup__content">
            <button class="public-activity-popup__close" type="button" data-public-activity-close aria-label="Close"
                autofocus><x-public.icon name="close" /></button>

            <header class="public-activity-popup__details">
                <h2 id="public-activity-title">{{ $title }}</h2>
                <p id="public-activity-description">{{ $description }}</p>
            </header>

            <div class="public-activity-popup__preview{{ $embedUrl ? ' public-activity-popup__preview--embedded' : '' }}">
                @if ($embedUrl)
                    <iframe class="public-activity-popup__facebook" src="{{ $embedUrl }}"
                        title="Risen Lord Church Facebook post preview" width="500" height="698" loading="lazy"
                        scrolling="no" tabindex="-1" aria-hidden="true" allowfullscreen
                        allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share"></iframe>
                @else
                    <img class="public-activity-popup__poster" src="{{ $posterUrl }}" alt="Poster for {{ $title }}" referrerpolicy="no-referrer">
                @endif
                @if ($hasPublicUrl($postUrl))
                    <a class="public-activity-popup__preview-link" href="{{ $postUrl }}" target="_blank" rel="noopener noreferrer"
                        aria-label="{{ $isFeatured ? 'Open the announcement on Facebook (opens in a new tab)' : 'Open the activity post (opens in a new tab)' }}"></a>
                @endif
            </div>

            <div class="public-activity-popup__actions">
                @if ($hasJoinLink)
                    <a class="public-activity-popup__cta" href="{{ $joinUrl }}" target="_blank" rel="noopener noreferrer">Join now</a>
                @endif
                @if ($hasPublicUrl($postUrl))
                    <a class="{{ $hasJoinLink ? 'public-activity-popup__more' : 'public-activity-popup__cta' }}" href="{{ $postUrl }}"
                        target="_blank" rel="noopener noreferrer">
                        @if ($isFeatured)
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $facebookIcon }}" /></svg>
                            <span>View Facebook Post</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 5h6v6m0-6-9 9m8-1v5a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5" /></svg>
                        @else
                            More details on social media
                        @endif
                    </a>
                @endif
            </div>
        </div>
    </dialog>
@else
    {{ $slot }}
@endif
