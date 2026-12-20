<!DOCTYPE html>
<html lang="en" class="rlcp-public-document">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Stories and activity highlights from the RLCP community.">
    <meta name="robots" content="noindex, nofollow">
    <title>Activities | RLCP</title>
    <link rel="icon" href="{{ asset('images/branding/rlc-logo.png') }}" type="image/png">
    @fonts
    @vite(['Frontend/css/public-home.css', 'Frontend/js/public-home.js'])
</head>
<body class="rlcp-public public-activities-page" id="page-top" data-public-home>
    <a class="public-skip" href="#main-content">Skip to content</a>
    @php($posts = config('about-posts'))
    <x-public.photo-banner page="Activities" search-id="activity-search" image="727989354_1012679021503653_5867712375901649104_n.jpg">
        Explore the camps, gatherings, and outreach that bring our church together.
    </x-public.photo-banner>
    <main id="main-content" tabindex="-1">
        <div id="activity-list" class="public-container">
            <x-public.activities.overview :posts="$posts" />
        </div>
        <x-public.activities.featured :posts="array_slice($posts, 0, 7)" />
        <x-public.activities.contact />
        <x-public.activities.preview :posts="$posts" />
    </main>
    <x-public.footer />
    <x-registration.dialog />
    <x-staff-login-dialog />
</body>
</html>
