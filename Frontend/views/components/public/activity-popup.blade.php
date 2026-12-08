@php
    $activity = config('public-activity');
    $hasPublicUrl = static fn ($url): bool => is_string($url)
        && filter_var($url, FILTER_VALIDATE_URL) !== false
        && in_array(strtolower(parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);

    $posterUrl = $activity['poster_url'];
    $embeddedPost = $activity['embedded_post_url'] ?? null;
    $embedUrl = $hasPublicUrl($embeddedPost)
        ? 'https://www.facebook.com/plugins/post.php?'.http_build_query(['href' => $embeddedPost, 'show_text' => 'true', 'width' => 500], '', '&', PHP_QUERY_RFC3986)
        : null;
    $title = $activity['title'] ?? ($embedUrl ? 'Latest church activity' : null);
    $description = $activity['description'] ?? ($embedUrl ? 'See the latest activity from Risen Lord Church on Facebook.' : null);
    $joinUrl = $activity['join_url'] ?? ($embedUrl ? $embeddedPost : null);
    $postUrl = $activity['post_url'] ?? ($embedUrl ? $embeddedPost : null);
@endphp

@if (filled($title) && filled($description) && ($embedUrl || $hasPublicUrl($posterUrl)) && $hasPublicUrl($joinUrl))
    <div class="public-empty-state">
        <span class="public-empty-state__icon"><x-public.icon name="calendar" /></span>
        <div>
            <h3>{{ $title }}</h3>
            <p>{{ $description }}</p>
            <button class="public-button public-button--red" type="button" data-public-activity-open
                aria-haspopup="dialog" aria-controls="public-activity-popup" hidden>View activity</button>
        </div>
    </div>
    <dialog id="public-activity-popup" class="public-activity-popup" data-public-activity-popup
        aria-labelledby="public-activity-title" aria-describedby="public-activity-description">
        <div class="public-activity-popup__content">
            <button class="public-activity-popup__close" type="button" data-public-activity-close autofocus>Close</button>
            @if ($hasPublicUrl($posterUrl))
                <img src="{{ $posterUrl }}" alt="Poster for {{ $title }}" referrerpolicy="no-referrer">
            @endif
            <div class="public-activity-popup__details">
                <h2 id="public-activity-title">{{ $title }}</h2>
                <p id="public-activity-description">{{ $description }}</p>
                <div class="public-activity-popup__actions">
                    <a class="public-button public-button--red" href="{{ $joinUrl }}">{{ $embedUrl && $joinUrl === $embeddedPost ? 'View Facebook post' : 'Join now' }}</a>
                    @if ($hasPublicUrl($postUrl) && $postUrl !== $joinUrl)
                        <a class="public-activity-popup__more" href="{{ $postUrl }}">More details on social media</a>
                    @endif
                </div>
            </div>
            @if ($embedUrl)
                <iframe class="public-activity-popup__facebook" data-public-activity-embed="{{ $embedUrl }}"
                    title="Risen Lord Church Facebook activity post" width="500" height="698"
                    allow="encrypted-media; picture-in-picture; web-share" allowfullscreen></iframe>
            @endif
        </div>
    </dialog>
@else
    {{ $slot }}
@endif
