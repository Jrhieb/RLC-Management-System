@php
    $officeAddress = trim((string) config('public-contact.address'));
    $officeHours = trim((string) config('public-contact.hours'));
    $phone = trim((string) config('public-contact.phone'));
    $phoneNumber = preg_replace('/[\s().-]/', '', $phone);
    $email = filter_var(config('public-contact.email'), FILTER_VALIDATE_EMAIL);
@endphp
<!DOCTYPE html>
<html lang="en" class="rlcp-public-document">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Contact Risen Lord Church Phils., Inc. for help with beneficiary applications, programs, and community activities.">
    <title>Contact RLCP | Risen Lord Church Phils., Inc.</title>
    <link rel="icon" href="{{ asset('images/branding/rlc-logo.png') }}" type="image/png">
    @fonts
    @vite(['Frontend/css/public-home.css', 'Frontend/js/public-home.js'])
</head>
<body class="rlcp-public public-contact-page" id="page-top" data-public-home>
    <a class="public-skip" href="#main-content">Skip to content</a>
    <x-public.header />
    <main id="main-content" tabindex="-1">
        <section class="public-section" aria-labelledby="contact-heading">
            <div class="public-container">
                <div class="public-section-heading">
                    <h1 id="contact-heading">Contact RLCP</h1>
                    <p>Have a question about the Beneficiary Program, your application, or a community activity? Here’s how to reach us.</p>
                </div>
                <div class="public-contact-page__grid">
                    <section class="public-contact-page__office" aria-labelledby="office-heading">
                        <h2 id="office-heading">Reach the RLCP office</h2>
                        <dl>
                            <div>
                                <dt>Location</dt>
                                <dd>{{ $officeAddress ?: 'Daraga, Albay, Philippines' }}</dd>
                                @if ($officeAddress)
                                    <dd><a href="https://www.google.com/maps/dir/?api=1&amp;destination={{ rawurlencode($officeAddress) }}">Get directions</a></dd>
                                @endif
                            </div>
                            @if (preg_match('/^\+?\d{7,15}$/', $phoneNumber))
                                <div><dt>Phone</dt><dd><a href="tel:{{ $phoneNumber }}">{{ $phone }}</a></dd></div>
                            @endif
                            @if ($email)
                                <div><dt>Email</dt><dd><a href="mailto:{{ $email }}">{{ $email }}</a></dd></div>
                            @endif
                            @if ($officeHours)
                                <div><dt>Office hours</dt><dd>{{ $officeHours }}</dd></div>
                            @endif
                            <div>
                                <dt>Facebook</dt>
                                <dd><a href="{{ config('public-contact.facebook') }}">Risen Lord Church Phils., Inc. on Facebook</a></dd>
                            </div>
                        </dl>
                    </section>
                    <section class="public-contact-page__help" aria-labelledby="application-help">
                        <h2 id="application-help">Application help</h2>
                        <p>Following up on an application? Have your application reference number ready when you contact the office.</p>
                        <p>Keep personal documents and sensitive information out of Facebook messages. Ask the office how to share them securely if needed.</p>
                        <p><a class="public-text-link" href="{{ route('application-status.show') }}">Check your application status</a></p>
                        <a class="public-button public-button--gold" href="{{ route('program-application', ['public' => 1]) }}">Start an Application</a>
                    </section>
                </div>
            </div>
        </section>
    </main>
    <x-public.footer />
    <x-registration.dialog />
    <x-staff-login-dialog />
</body>
</html>
