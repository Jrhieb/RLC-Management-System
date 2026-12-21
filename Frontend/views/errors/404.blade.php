<!DOCTYPE html>
<html lang="en" class="rlcp-public-document">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Page not found | RLCP</title>
    <link rel="icon" href="{{ asset('images/branding/rlc-logo.png') }}" type="image/png">
    @vite(['Frontend/css/public-home.css', 'Frontend/js/public-home.js'])
</head>
<body class="rlcp-public">
    <main class="public-container public-section">
        <x-public.brand :href="route('home')" />
        <div class="public-section">
            <h1>Page not found</h1>
            <p>This link may be out of date, or the page may have moved.</p>
            <p class="public-actions">
                <a class="public-button public-button--gold" href="{{ route('home') }}">Back to homepage</a>
            </p>
        </div>
    </main>
</body>
</html>
