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
    <div class="activities-masthead">
        <x-public.header />
        <section class="activities-hero public-container" aria-labelledby="activities-title">
            <h1 id="activities-title">Community in Action</h1>
            <nav class="activities-breadcrumb" aria-label="Breadcrumb">
                <a href="{{ route('home') }}">Home</a><span aria-hidden="true">/</span><span aria-current="page">Activities</span>
            </nav>
        </section>
    </div>

    <main id="main-content" tabindex="-1">
        <section class="public-section about-posts" id="activity-list" aria-labelledby="activities-stories-title">
            <div class="public-container">
                <h2 id="activities-stories-title">Stories &amp; Activities</h2>
                <div class="about-posts__grid">
                    @foreach (config('about-posts') as $post)
                        <article class="about-post">
                            <a href="{{ $post['url'] }}">
                                <img src="{{ asset('images/about-posts/'.$post['image']) }}" alt="" width="{{ $post['width'] }}" height="{{ $post['height'] }}" loading="lazy" decoding="async">
                                <div class="about-post__content">
                                    <h3>{{ $post['title'] }}</h3>
                                    @isset($post['summary'])
                                        <p>{{ $post['summary'] }}</p>
                                    @endisset
                                    <span class="about-post__source">View on Facebook</span>
                                </div>
                            </a>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
    </main>
    <x-public.footer />
    <x-registration.dialog />
    <x-staff-login-dialog />
</body>
</html>
