<!DOCTYPE html>
<html lang="en" class="rlcp-public-document">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Find public pages and services on the RLCP website.">
    <meta name="theme-color" content="#A50021">
    <title>Site Map | RLCP</title>
    <link rel="icon" href="{{ asset('images/branding/rlc-logo.png') }}" type="image/png">
    @fonts
    @vite(['Frontend/css/public-home.css', 'Frontend/js/public-home.js'])
</head>
<body class="rlcp-public" id="page-top" data-public-home>
    <a class="public-skip" href="#main-content">Skip to content</a>
    <x-public.header />

    <main class="public-container public-section public-sitemap" id="main-content" tabindex="-1">
        <h1>Site Map</h1>
        <nav aria-label="Public pages">
            <ul>
                <li><a href="{{ route('home') }}">Home</a></li>
                <li><a href="{{ route('about') }}">About RLCP</a></li>
                <li><a href="{{ route('programs') }}">Programs</a></li>
                <li><a href="{{ route('public.activities.index') }}">Community Activities</a></li>
                <li><a href="{{ route('program-application', ['public' => 1]) }}">Start an Application</a></li>
                <li><a href="{{ route('public.contact') }}">Contact</a></li>
            </ul>
        </nav>
    </main>

    <x-public.footer />
    <x-registration.dialog />
    <x-staff-login-dialog />
</body>
</html>
