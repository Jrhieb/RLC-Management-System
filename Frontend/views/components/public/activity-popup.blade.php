@php
    $activity = config('public-activity');
    $hasPublicUrl = static fn ($url): bool => is_string($url)
        && filter_var($url, FILTER_VALIDATE_URL) !== false
        && in_array(strtolower(parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);

    $featuredPost = $activity['featured_post_url'] ?? null;
    $isFeatured = $hasPublicUrl($featuredPost);
    $posterUrl = $activity['poster_url'] ?? ($isFeatured ? asset('images/homepage/tanglaw-leadership-camp-2026.webp') : null);
    $title = $activity['title'] ?? ($isFeatured ? 'Upcoming Church Event' : null);
    $description = $activity['description'] ?? ($isFeatured ? 'See the latest event announcement from Risen Lord Church on Facebook and stay updated on upcoming activities.' : null);
    $joinUrl = $activity['join_url'] ?? $featuredPost;
    $postUrl = $activity['post_url'] ?? $featuredPost;
    $hasJoinLink = $hasPublicUrl($joinUrl) && $joinUrl !== $postUrl;

    $facebookIcon = 'M22 12a10 10 0 1 0-11.56 9.88v-6.99H7.9V12h2.54V9.8c0-2.5 1.49-3.89 3.77-3.89 1.09 0 2.23.2 2.23.2v2.45h-1.26c-1.24 0-1.63.77-1.63 1.56V12h2.77l-.44 2.89h-2.33v6.99A10 10 0 0 0 22 12Z';
@endphp

@if (filled($title) && filled($description) && $hasPublicUrl($posterUrl) && $hasPublicUrl($joinUrl))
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
            <button class="public-activity-popup__close" type="button" data-public-activity-close aria-label="Close"
                autofocus><x-public.icon name="close" /></button>

            <header class="public-activity-popup__details">
                <h2 id="public-activity-title">{{ $title }}</h2>
                <p id="public-activity-description">{{ $description }}</p>
            </header>

            <div class="public-activity-popup__preview">
                @if ($isFeatured)
                    <div class="public-activity-popup__publisher">
                        <img src="{{ asset('images/homepage/risen-lord-church-facebook.webp') }}" width="64" height="64" alt="">
                        <div>
                            <strong>Risen Lord Church Phils Official</strong>
                            <span>Facebook announcement</span>
                        </div>
                        <svg class="public-activity-popup__brand-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $facebookIcon }}" /></svg>
                    </div>
                @endif
                <img class="public-activity-popup__poster" src="{{ $posterUrl }}"
                    alt="{{ $isFeatured && blank($activity['poster_url']) ? 'Tanglaw Leadership Camp 2026, December 17–18 at Evangel Bible College. Registration fee PHP 300.' : 'Poster for '.$title }}"
                    referrerpolicy="no-referrer">
            </div>

            <div class="public-activity-popup__actions">
                @if ($hasJoinLink)
                    <a class="public-activity-popup__cta" href="{{ $joinUrl }}">Join now</a>
                @endif
                @if ($hasPublicUrl($postUrl))
                    <a class="{{ $hasJoinLink ? 'public-activity-popup__more' : 'public-activity-popup__cta' }}" href="{{ $postUrl }}">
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
