<!DOCTYPE html>
{{-- Ipinapakilala rito ang RLCP at ang context ng community work sa public site. --}}
<html lang="en" class="rlcp-public-document">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Explore church stories and community activities from the RLCP Facebook posts.">
    <meta name="theme-color" content="#B91C1C">
    <meta name="robots" content="noindex, nofollow">
    <title>About RLCP | Risen Lord Church Phils., Inc.</title>
    <link rel="icon" href="{{ asset('images/branding/rlc-logo.png') }}" type="image/png">
    @fonts
    @vite(['Frontend/css/public-home.css', 'Frontend/js/public-home.js'])
</head>
<body class="rlcp-public public-about-page" id="page-top" data-public-home>
    <a class="public-skip" href="#main-content">Skip to content</a>
    <div class="about-header"><x-public.header /></div>
    <main id="main-content" tabindex="-1">
        <section class="about-hero" aria-labelledby="about-title">
            <div class="public-container">
                <div class="about-hero__frame">
                    <img class="about-hero__photo" src="{{ asset('images/Image assets/471735445_122219737868015911_1544898421702549143_n.jpg') }}" alt="" fetchpriority="high">
                    <h1 id="about-title">About RLCP</h1>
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

        <section class="public-section about-posts" aria-labelledby="about-posts-title">
            <div class="public-container">
                <h2 id="about-posts-title">Stories &amp; Activities</h2>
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
