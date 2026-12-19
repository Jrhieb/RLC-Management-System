<!DOCTYPE html>
{{-- Ipinapakilala rito ang RLCP at ang context ng community work sa public site. --}}
<html lang="en" class="rlcp-public-document">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Risen Lord Church Phils., Inc. — growing in faith and supporting children and families through learning and community care in Daraga, Albay.">
    <meta name="theme-color" content="#B91C1C">
    <title>Risen Lord Church Management System | RLCP</title>
    <link rel="canonical" href="{{ route('home') }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ route('home') }}">
    <meta property="og:title" content="Risen Lord Church Management System">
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
<body class="rlcp-public public-landing-page" id="page-top" data-public-home>
    <a class="public-skip" href="#main-content">Skip to content</a>
    <x-public.header :landing="true" />
    <main id="main-content" tabindex="-1">
        <section class="landing-hero" aria-labelledby="landing-title">
            <div class="public-container landing-hero__inner">
                <div class="landing-hero__copy">
                    <h1 id="landing-title">Risen Lord Church <span>Management System</span></h1>
                    <p class="landing-hero__tagline">DRIVEN BY FAITH. POWERED BY INNOVATION.</p>
                    <p class="landing-hero__description">A centralized digital platform that simplifies beneficiary management, streamlines program monitoring, and supports efficient assistance tracking and reporting.</p>
                    <div class="public-actions">
                        <a class="public-button landing-secondary" href="{{ route('programs') }}">Explore Our Programs</a>
                        <a class="public-button public-button--red" href="{{ route('program-application') }}">Start an Application</a>
                    </div>
                </div>
                <div class="landing-hero__art">
                    <img src="{{ asset('images/homepage/management-system-devices.png') }}" width="1080" height="1350" alt="RLCP staff dashboard preview on a laptop and phone" fetchpriority="high">
                </div>
            </div>
        </section>

        <section class="public-section public-container" id="how-we-help" aria-labelledby="help-title">
            <h2 id="help-title">How We Help</h2>
            <div class="landing-programs">
                @foreach ([
                    ['Education & Learning', 'Support for children as they learn and develop.', 'education-learning'],
                    ['Health & Well-being', 'Activities that support children and families in everyday life.', 'health-wellbeing'],
                    ['Faith & Community', 'Opportunities for worship, fellowship, and service.', 'faith-community'],
                ] as [$title, $description, $anchor])
                    <a class="landing-program" href="{{ route('about') }}#{{ $anchor }}">
                        <h3>{{ $title }}</h3>
                        <p>{{ $description }}</p>
                        <x-public.icon name="arrow" />
                    </a>
                @endforeach
            </div>
        </section>

        <section class="public-section landing-stories" aria-labelledby="landing-stories-title">
            <div class="public-container" data-landing-slider>
                <div class="landing-section-heading">
                    <h2 id="landing-stories-title">Stories &amp; Activities</h2>
                    <a class="public-button landing-secondary" href="{{ route('public.activities.index') }}#activity-list">View All Activities</a>
                </div>
                @php($stories = array_slice(config('about-posts'), 0, 3))
                <ul class="landing-slides" id="landing-slides" data-landing-slides>
                    @foreach ($stories as $story)
                        <li>
                            <img src="{{ asset('images/about-posts/'.$story['image']) }}" alt="" width="{{ $story['width'] }}" height="{{ $story['height'] }}" loading="lazy" decoding="async">
                            <div class="landing-slide__copy">
                                <h3>{{ $story['title'] }}</h3>
                                <p>{{ $story['summary'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <div class="landing-slider-controls" data-landing-controls hidden>
                    <button type="button" data-landing-direction="-1" aria-controls="landing-slides" aria-label="Previous story">&larr;</button>
                    @foreach ($stories as $story)
                        <button type="button" data-landing-slide="{{ $loop->index }}" aria-controls="landing-slides" aria-label="{{ $story['title'] }}">{{ $loop->iteration }}</button>
                    @endforeach
                    <button type="button" data-landing-direction="1" aria-controls="landing-slides" aria-label="Next story">&rarr;</button>
                </div>
            </div>
        </section>

        <section class="public-section public-container landing-help" aria-labelledby="application-help-title">
            <div>
                <h2 id="application-help-title">Application Help</h2>
                <p>Apply for the Beneficiary Program or contact RLCP if you need help with an application.</p>
            </div>
            <div class="public-actions">
                <a class="public-button public-button--gold" href="{{ route('program-application') }}">Start an Application</a>
                <a class="public-button landing-secondary" href="{{ route('public.contact') }}">Contact RLCP</a>
            </div>
        </section>
    </main>
    <x-public.footer />
    <x-registration.dialog />
    <x-staff-login-dialog :panel="$staffAuthPanel ?? 'login'" />
</body>
</html>
