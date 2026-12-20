@props(['page', 'image', 'searchId' => null])
<div class="photo-masthead">
    <x-public.header />
    <section class="photo-banner {{ strtolower($page) }}-hero public-container" aria-labelledby="{{ strtolower($page) }}-title">
        <img src="{{ asset('images/Image assets/'.$image) }}" alt="" fetchpriority="high">
        <h1 id="{{ strtolower($page) }}-title">Risen Lord <em>{{ $page }}</em></h1>
        <p>{{ $slot }}</p>
        @if ($searchId)
            <button class="banner-action" type="button" aria-haspopup="dialog" aria-controls="{{ $searchId }}" hidden>
                <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <circle cx="10.5" cy="10.5" r="7.5" /><path d="m16 16 5 5" />
                </svg>
                Search
            </button>
        @endif
    </section>
</div>
@if ($searchId)
    <dialog class="banner-search" id="{{ $searchId }}" aria-labelledby="{{ $searchId }}-title">
        <form method="dialog">
            <h2 id="{{ $searchId }}-title">Search {{ strtolower($page) }}</h2>
            <button aria-label="Close search"><x-public.icon name="close" /></button>
        </form>
        <input type="search" autofocus aria-label="Search {{ strtolower($page) }}" placeholder="Search by title, topic or keyword">
        <p role="status"></p>
        <div class="search-matches"></div>
    </dialog>
@endif
