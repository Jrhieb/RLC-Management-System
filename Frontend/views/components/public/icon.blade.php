{{-- Pinipili ang path ayon sa icon name habang iisa ang SVG markup para sa sizing at kulay. --}}
@props(['name' => 'arrow'])
<svg {{ $attributes }} width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('church')
            <path d="M12 2v6m-3-3h6m-9 8 6-5 6 5v9H6v-9Zm4 9v-6h4v6M3 22V12l3 1m12 0 3-1v10M3 22h18" />
            @break
        @case('growth')
            <path d="M12 22V12M12 16C4 16 3 10 3 5c5 0 9 3 9 9m0 1c0-8 4-11 9-12 0 7-2 12-9 12Zm0 0 5-7M7 10l5 6" />
            @break
        @case('image')
            <rect x="3" y="3" width="18" height="18" rx="2" /><circle cx="15.5" cy="8.5" r="1.5" /><path d="m3 17 5-5 5 5 3-3 5 5" />
            @break
        @case('person')
            <circle cx="12" cy="7" r="4" /><path d="M4 22v-3a8 8 0 0 1 16 0v3" />
            @break
        @case('moon')
            <path d="M20.5 14A8.5 8.5 0 0 1 10 3.5 8.5 8.5 0 1 0 20.5 14Z" />
            @break
        @case('sun')
            <circle cx="12" cy="12" r="4" /><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.4 1.4m11.2 11.2L19 19M5 19l1.4-1.4M17.6 6.4 19 5" />
            @break
        @case('menu')
            <path d="M4 6h16M4 12h16M4 18h16" />
            @break
        @case('faith')
            <path d="M12 5c-3-2-6-2-9-1v15c3-1 6-1 9 1 3-2 6-2 9-1V4c-3-1-6-1-9 1Zm0 0v15M6 7h3M6 10h3M15 7h3M15 10h3" />
            @break
        @case('learning')
            <path d="m2 9 10-5 10 5-10 5L2 9Zm4 3v6c4 3 8 3 12 0v-6M22 9v8" />
            @break
        @case('heart')
            <path d="M20.8 5.6a5.5 5.5 0 0 0-8 .2l-.8.9-.8-.9a5.5 5.5 0 0 0-8-.2c-2 2.2-1.6 5.8.5 7.9L12 22l8.3-8.5c2.1-2.1 2.5-5.7.5-7.9Z" transform="translate(0 -1)" />
            @break
        @case('community')
            <circle cx="12" cy="7" r="3" /><path d="M6 21v-4a6 6 0 0 1 12 0v4H6ZM4 11a3 3 0 0 1 0-6m16 6a3 3 0 0 0 0-6M3 14c-1.5 1-2 2-2 4v2h2m18-6c1.5 1 2 2 2 4v2h-2" />
            @break
        @case('calendar')
            <rect x="3" y="5" width="18" height="16" rx="2" /><path d="M7 3v4m10-4v4M3 11h18M8 15h2m4 0h2m-8 3h2" />
            @break
        @case('home')
            <path d="m2 11 10-8 10 8M5 9v12h5v-7h4v7h5V9" />
            @break
        @case('pin')
            <path d="M20 10c0 5-8 11-8 11s-8-6-8-11a8 8 0 1 1 16 0Z" /><circle cx="12" cy="10" r="2.5" />
            @break
        @case('info')
            <circle cx="12" cy="12" r="9" /><path d="M12 11v5m0-8h.01" />
            @break
        @case('clipboard')
            <path d="M9 4H5v17h14V4h-4M9 3h6v4H9zM8 11h8m-8 4h8m-8 3h4" />
            @break
        @case('shield')
            <path d="M12 22c5-2 8-6 8-11V5l-8-3-8 3v6c0 5 3 9 8 11Z" /><path d="m8 12 3 3 5-6" />
            @break
        @case('close')
            <path d="M6 6l12 12M18 6 6 18" />
            @break
        @case('document-shield')
            <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h5M14 3l5 5v2M14 3v5h5M8 9h4M8 13h3" /><path d="M17.5 14.5l3 1v2.5c0 1.8-1.3 3-3 3.5-1.7-.5-3-1.7-3-3.5V15.5l3-1Z" /><path d="m16 18.2 1 1 2-2" />
            @break
        @case('sound-on')
            <path d="M4 9.5v5h3.5L12 18.5v-13L7.5 9.5H4ZM15.5 9a4.2 4.2 0 0 1 0 6M18 6.5a7.8 7.8 0 0 1 0 11" />
            @break
        @case('sound-off')
            <path d="M4 9.5v5h3.5L12 18.5v-13L7.5 9.5H4ZM16 9.5l5 5m0-5-5 5" />
            @break
        @default
            <path d="M5 12h14m-6-6 6 6-6 6" />
    @endswitch
</svg>
