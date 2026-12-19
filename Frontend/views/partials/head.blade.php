{{-- Shared ang metadata at frontend assets para pare-pareho ang setup ng pages na nag-i-include nito. --}}
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="{{ asset('images/branding/rlc-logo.png') }}" type="image/png">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts

@vite(['Frontend/css/app.css', 'Frontend/js/app.js'])
@fluxAppearance
