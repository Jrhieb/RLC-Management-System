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
                    <p class="landing-hero__tagline">Driven by faith. Powered by innovation.</p>
                    <h1 id="landing-title">Risen Lord Church <span>Management System</span></h1>
                    <p class="landing-hero__description">Discover our community programs, explore church activities, and apply for beneficiary assistance in Daraga, Albay.</p>
                    <div class="public-actions">
                        <a class="public-button public-button--red" href="{{ route('program-application', ['public' => 1]) }}">Start an Application <x-public.icon name="arrow" /></a>
                        <a class="public-button landing-secondary" href="{{ route('programs') }}">Explore Our Programs</a>
                    </div>
                </div>
                <figure class="landing-hero__art">
                    <img src="{{ asset('images/homepage/management-system-banner.webp') }}" width="1300" height="1000" alt="RLCP staff dashboard preview on a laptop and phone" fetchpriority="high">
                    <video data-src="{{ asset('images/homepage/management-system-banner.webm') }}" width="1300" height="1000" muted loop playsinline preload="none" aria-hidden="true"></video>
                    <button class="landing-hero__sound" type="button" aria-pressed="false" aria-label="Play video with sound" title="Play video with sound" hidden><x-public.icon name="sound-off" /><x-public.icon name="sound-on" /></button>
                </figure>
            </div>
        </section>

        <section class="staff-showcase" id="mobile-dashboard" aria-labelledby="mobile-dashboard-title">
            <header class="public-container" data-public-reveal="lines">
                <h2 id="mobile-dashboard-title">The staff dashboard in your pocket</h2>
                <p>From a family visit to a church activity, RLCP staff can check records, take attendance, and track assistance from their phones.</p>
                <a class="staff-access" href="{{ route('login') }}" data-staff-login-open>
                    Staff login <span><x-public.icon name="arrow" /></span>
                </a>
            </header>
            <div class="public-container staff-scene">
                <img src="{{ asset('images/homepage/staff-dashboard-phone.png') }}" width="1091" height="1442"
                    alt="A hand holding a phone showing the RLCP staff dashboard" loading="lazy" decoding="async">
                @foreach ([
                    ['community', 'Beneficiary records', 'Find a family by name or beneficiary ID.', 'How to apply', '#application-guide'],
                    ['calendar', 'Activity attendance', 'Check in participants and review attendance.', 'View activities', route('public.activities.index').'#activity-list'],
                    ['clipboard', 'Assistance tracking', 'Review what each family received and when.', 'Explore programs', route('programs')],
                ] as [$icon, $title, $description, $label, $href])
                    <article class="staff-feature staff-feature--{{ $icon }}">
                        <span><x-public.icon :name="$icon" /></span>
                        <div>
                            <h3>{{ $title }}</h3>
                            <p>{{ $description }}</p>
                            <a href="{{ $href }}">{{ $label }} <x-public.icon name="arrow" /></a>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        <nav class="home-shortcuts" aria-label="Quick actions">
            <a href="{{ route('public.contact') }}">Contact RLCP</a>
            <a class="public-button public-button--red" href="{{ route('program-application', ['public' => 1]) }}">Apply now</a>
        </nav>

        <section class="public-section public-container" id="how-we-help" aria-labelledby="help-title">
            @php
                $programs = [
                    ['learning', 'Education & Learning', 'At Vacation Bible School in Anislag, children explored Bible stories through a treasure hunt. Older students can take part in leadership camps.', '484810440_1064942369007995_1951277791144367540_n.jpg'],
                    ['heart', 'Health & Well-being', 'A free dental care workshop for mothers and a jogging group at Sawangan Park give families and young adults practical ways to care for their health.', '475819601_1032137408955158_7026391996698759231_n.jpg'],
                    ['church', 'Faith & Community', 'From Sunday worship to youth fellowship and mission trips to Burias Island, people find ways to pray together, make friends, and serve others.', '471772935_122219736140015911_6425249909733377481_n.jpg'],
                ];
                $impact = Illuminate\Support\Facades\Cache::store('file')->get('public-impact', []);
                $figures = ['Years of fellowship' => '32+', 'Areas of support' => count($programs)]
                    + ($impact ?: ['Community stories shared' => count(config('about-posts'))]);
            @endphp
            <div class="landing-support">
                <div>
                    <p class="support-place"><x-public.icon name="pin" /> Daraga, Albay</p>
                    <h2 id="help-title">How We Help</h2>
                    <p class="support-intro">See how our church supports children and families, from their first Bible lessons to serving their neighbors.</p>
                    @foreach ($programs as [$icon, $title, $description])
                        <details class="support-row" name="home-support" data-topic="{{ $icon }}">
                            <summary><x-public.icon :name="$icon" />{{ $title }}<span aria-hidden="true"></span></summary>
                            <p>{{ $description }}</p>
                        </details>
                    @endforeach
                </div>
                <div class="support-gallery" aria-hidden="true">
                    <img class="support-art" src="{{ asset('images/Image assets/729161181_1012679638170258_3389181057336795605_n.jpg') }}" alt="" width="600" height="540" loading="lazy">
                    @foreach ($programs as [$icon, , , $photo])
                        <img class="support-art" data-art="{{ $icon }}" src="{{ asset('images/Image assets/'.$photo) }}" alt="" width="600" height="540" loading="lazy">
                    @endforeach
                </div>
            </div>
            <section class="landing-impact" aria-labelledby="impact-title">
                <h3 id="impact-title">Our Impact</h3>
                <dl>
                    @foreach ($figures as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </section>
        </section>

        <nav class="home-shortcuts" aria-label="Quick actions">
            <a href="{{ route('public.contact') }}">Contact RLCP</a>
            <a class="public-button public-button--red" href="{{ route('program-application', ['public' => 1]) }}">Apply now</a>
        </nav>

        <section id="application-guide" class="public-section public-container" aria-labelledby="application-help-title">
            <div class="home-guide">
                <div>
                    <p class="support-place">Beneficiary program</p>
                    <h2 id="application-help-title">How to Apply</h2>
                    <ol>
                        <li>Prepare the child and guardian information.</li>
                        <li>Enter your household and contact details.</li>
                        <li>Answer 10 questions about your household.</li>
                        <li>Review your answers and submit the application.</li>
                    </ol>
                    <a class="public-button public-button--red" href="{{ route('program-application', ['public' => 1]) }}">Start an Application <x-public.icon name="arrow" /></a>
                </div>
                <details class="home-checklist" open>
                    <summary>Preparation checklist</summary>
                    <p>Check off what you have ready. This list resets when you reload the page.</p>
                    @foreach (['Child’s name, sex, and date of birth', 'Guardian’s name and relationship to the child', 'Mobile number and preferred contact method', 'Full address, barangay, and city or municipality'] as $item)
                        <label><input type="checkbox" autocomplete="off">{{ $item }}</label>
                    @endforeach
                    <output hidden></output>
                    <progress hidden aria-label="Preparation progress"></progress>
                </details>
            </div>
        </section>

        <section class="public-container home-faq" aria-labelledby="faq-title">
            <div>
                <h2 id="faq-title">Frequently Asked Questions</h2>
                <input type="search" aria-label="Search questions" placeholder="Search questions" hidden maxlength="100">
            </div>
            <div>
                @foreach ([
                    'Who can apply?' => 'Families seeking support for a child can submit household information for RLCP to review. Submitting an application does not guarantee assistance.',
                    'What should I prepare?' => 'Have the child and guardian details, your mobile number, and full address ready. You will also answer questions about your household.',
                    'Is guardian consent required?' => 'For applicants under 18, a parent or legally authorized guardian must consent to the processing of the child’s information.',
                    'Do I need to list every household member?' => 'No. You can skip the household member list. Monthly income is also optional.',
                    'How can I get help with an application?' => 'Use Contact RLCP below to reach the church team with your questions.',
                ] as $question => $answer)
                    <details class="support-row">
                        <summary>{{ $question }}<span aria-hidden="true"></span></summary>
                        <p>{{ $answer }}</p>
                    </details>
                @endforeach
                <p role="status" hidden>No matching questions. Try another search or contact RLCP.</p>
            </div>
        </section>
        <section class="public-container landing-help" aria-labelledby="home-contact">
            <div data-public-reveal="lines"><h2 id="home-contact">Need help applying?</h2><p>Talk to our team in Daraga, Albay.</p></div>
            <a class="public-button public-button--gold" href="{{ route('public.contact') }}">Contact RLCP <x-public.icon name="arrow" /></a>
        </section>
    </main>
    <x-public.footer />
    <x-registration.dialog />
    <x-staff-login-dialog :panel="$staffAuthPanel ?? 'login'" />
</body>
</html>
