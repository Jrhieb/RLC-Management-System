<!DOCTYPE html>
<html lang="en" class="rlcp-public-document">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>No access | RLCP</title>
    <link rel="icon" href="{{ asset('images/branding/rlc-logo.png') }}" type="image/png">
    @fonts
    @vite(['Frontend/css/public-home.css', 'Frontend/js/public-home.js'])
</head>
<body class="rlcp-public">
    <main class="public-container public-section">
        <x-public.brand :href="route('home')" />
        <div class="public-section">
            <h1>You can’t open this page</h1>
            <p>{{ in_array($exception->getMessage(), ['', 'Forbidden', 'This action is unauthorized.'], true)
                ? 'Your account doesn’t have access to it. If you need it for your work, ask the Project Director.' : $exception->getMessage() }}</p>
            <p class="public-actions">
                @if (auth()->user()?->canAccessStaff())
                    <a class="public-button public-button--gold" href="{{ route('dashboard') }}">Go to Overview</a>
                @else
                    <a class="public-button public-button--gold" href="{{ route('home') }}">Back to homepage</a>
                @endif
                @if (url()->previous() !== url()->current() && str_starts_with(url()->previous(), url('/')))
                    <a class="public-text-link" href="{{ url()->previous() }}">Go back</a>
                @endif
            </p>
        </div>
    </main>
</body>
</html>
