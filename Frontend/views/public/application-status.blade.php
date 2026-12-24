<!DOCTYPE html>
<html lang="en" class="rlcp-public-document">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="description" content="Check the status of your RLCP beneficiary program application.">
    <title>Check your application | RLCP</title>
    <link rel="icon" href="{{ asset('images/branding/rlc-logo.png') }}" type="image/png">
    @fonts
    @vite(['Frontend/css/public-home.css', 'Frontend/js/public-home.js'])
</head>
<body class="rlcp-public public-application-page ppi-page" data-public-home>
    <a class="public-skip" href="#main-content">Skip to content</a>
    <x-public.header />
    <main id="main-content" tabindex="-1">
        <div class="public-container">
            <section class="ppi-card ppi-status-card" aria-labelledby="status-heading">
                @if ($result)
                    <p class="ppi-status-reference">Reference No. {{ $result['reference'] }}</p>
                    <h1 id="status-heading">{{ $result['title'] }}</h1>
                    <p>{{ $result['text'] }}</p>
                    <ol class="ppi-status-steps">
                        @foreach ($result['steps'] as $step)
                            <li @class(['is-done' => $step['done']])>
                                <strong>{{ $step['label'] }}</strong><span class="public-sr-only">{{ $step['done'] ? ', done' : ', not yet' }}</span>
                                @if ($step['date'])<span class="ppi-status-date">{{ $step['date'] }}</span>@endif
                            </li>
                        @endforeach
                    </ol>
                    <div class="ppi-actions">
                        <a class="ppi-secondary" href="{{ route('application-status.show') }}">Check another</a>
                        <a class="ppi-button" href="{{ route('public.contact') }}">Contact the office</a>
                    </div>
                @else
                    <h1 id="status-heading">Check your application</h1>
                    <p>Enter the reference number you received and the last 4 digits of the contact number on the form.</p>
                    <form method="POST" action="{{ route('application-status.check') }}">
                        @csrf
                        @if ($errors->any())
                            <p class="ppi-status-error" id="status-error" role="alert">{{ $errors->first() }}</p>
                        @endif
                        <label class="ppi-field" for="status-reference">Reference No.
                            <input id="status-reference" name="reference" value="{{ is_string(old('reference')) ? old('reference') : '' }}" placeholder="PH0437-0000" maxlength="64" autocomplete="off" autocapitalize="characters" spellcheck="false" required @if ($errors->has('reference')) aria-invalid="true" aria-describedby="status-error" @endif>
                        </label>
                        <label class="ppi-field" for="status-last4">Last 4 digits of the contact number
                            <input id="status-last4" name="contact_last4" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="off" required @if ($errors->has('contact_last4')) aria-invalid="true" aria-describedby="status-error" @endif>
                        </label>
                        <div class="ppi-actions"><button type="submit" class="ppi-button">Check status</button></div>
                    </form>
                @endif
            </section>
        </div>
    </main>
</body>
</html>
