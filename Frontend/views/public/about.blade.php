<!DOCTYPE html>
{{-- Ipinapakilala rito ang RLCP at ang context ng community work sa public site. --}}
<html lang="en" class="rlcp-public-document">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Risen Lord Church Phils., Inc. — growing in faith and supporting children and families through learning and community care in Daraga, Albay.">
    <meta name="theme-color" content="#B91C1C">
    <title>RLC| Growing. Building Brighter Futures.</title>
    <link rel="canonical" href="{{ route('about') }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ route('about') }}">
    <meta property="og:title" content="RLCP | Growing in Faith. Building Brighter Futures.">
    <meta property="og:description" content="Supporting children and families through faith, learning, and community care in Daraga, Albay.">
    <meta property="og:image" content="{{ asset('images/branding/rlcp-social-preview.jpg') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Risen Lord Church Phils., Inc. emblem beside Growing in Faith. Building Brighter Futures.">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="{{ asset('images/branding/rlcp-social-preview.jpg') }}">
    <meta name="twitter:image:alt" content="Risen Lord Church Phils., Inc. emblem beside Growing in Faith. Building Brighter Futures.">
    <link rel="icon" href="{{ asset('images/branding/rlc-logo.png') }}" type="image/png">
    @fonts
    @vite(['Frontend/css/public-home.css', 'Frontend/js/public-home.js'])
</head>
<body class="rlcp-public public-about-page" id="page-top" data-public-home>
    <a class="public-skip" href="#main-content">Skip to content</a>
    <div class="about-header"><x-public.header /></div>
    <main id="main-content" tabindex="-1">
        <section class="about-hero" aria-labelledby="about-page-title">
            <div class="public-container">
                <div class="about-hero__frame">
                    <img class="about-hero__photo" src="{{ asset('images/Image assets/471735445_122219737868015911_1544898421702549143_n.jpg') }}" alt="" fetchpriority="high">
                    <h1 id="about-page-title">About RLCP</h1>
                </div>
            </div>
        </section>

        <section class="public-section about-story" aria-labelledby="about-story-title">
            <div class="public-container about-story__grid" data-public-reveal>
                <h2 id="about-story-title"><span>Rooted in Faith.</span><br>Serving Our Community.</h2>
                <figure class="about-community-photo">
                    <img class="about-community-photo__image" src="{{ asset('images/Image assets/475705819_1028373129331586_3566612749568777442_n.jpg') }}" alt="A group gathers at the front of a church hall" loading="lazy" decoding="async">
                    <figcaption class="sr-only">Community photo</figcaption>
                </figure>
            </div>
        </section>

        @include('welcome')
    </main>
    <x-public.footer />
    <x-registration.dialog />
    <x-staff-login-dialog :panel="$staffAuthPanel ?? 'login'" />
</body>
</html>
