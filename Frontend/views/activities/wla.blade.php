<!doctype html>
<html lang="en" data-wla>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ !empty($applicationSheet) ? 'Application' : (!empty($assistanceSheet) ? 'Assistance' : 'Attendance') }} - RLC System</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @fonts
    @vite(['Frontend/css/app.css', 'Frontend/js/activity-workspaces.tsx', 'Frontend/js/app.js'])
    @livewireStyles
    @fluxAppearance
</head>
<body class="rlcp-staff-brand">
    @include('partials.splash')
    <main data-reui-wla
        data-logo-url="{{ asset('images/branding/rlc-logo.png') }}"
        data-account-name="{{ auth()->user()->name }}"
        data-account-email="{{ auth()->user()->email }}"
        data-settings-url="{{ route('profile.edit', absolute: false) }}"
        data-workspace-links="{{ json_encode(\App\Services\StaffNavigation::links(auth()->user()), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) }}"
        data-mark-url="{{ route('wla.mark', [0, 0], absolute: false) }}"
        data-url="{{ !empty($applicationSheet) ? route('program-application', absolute: false) : (!empty($assistanceSheet) ? route('assistance.index', absolute: false) : route('wla', absolute: false)) }}"
        data-application-url="{{ array_values(\App\Services\StaffNavigation::workspaceTabs(auth()->user()))[0]['url'] }}"
        data-overview-url="{{ route('dashboard', absolute: false) }}"
        data-attendance-url="{{ route('attendance.index', absolute: false) }}"
        @if (!empty($applicationSheet)) data-application-sheet @endif
        @if (!empty($assistanceSheet)) data-assistance-sheet
            data-release-url="{{ route('assistance.release', absolute: false) }}"
            data-release-history-url="{{ route('assistance.history', 0, absolute: false) }}" @endif
        data-workspace-tabs="{{ json_encode(!empty($applicationSheet) ? array_values(\App\Services\StaffNavigation::workspaceTabs(auth()->user())) : \App\Services\StaffNavigation::activityTabs(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) }}"
        data-export-url="{{ !empty($assistanceSheet) ? route('assistance.export', absolute: false) : route('wla.export', absolute: false) }}"
        data-history-url="{{ route('attendance.beneficiary.history', 0, absolute: false) }}"
        data-identity-url="{{ route('wla.identity', 0, absolute: false) }}"
        data-scan-url="{{ route('activities.attendance.nfc', 0, absolute: false) }}"
        data-check-in-url="{{ route('activities.attendance.store', 0, absolute: false) }}"
        data-finalize-url="{{ route('wla.finalize', 0, absolute: false) }}"
        data-session-url="{{ route('wla.session', absolute: false) }}"
        data-check-ins-url="{{ route('wla.check-ins', absolute: false) }}"
        data-card-lookup-url="{{ route('wla.card-lookup', absolute: false) }}"
    ></main>
    <template id="wla-inbox-template"><x-rlcp-notifications inbox /></template>
    @include('activities.partials.workspace-theme-switch')
    <form method="POST" action="{{ route('logout') }}" data-wla-logout hidden>@csrf</form>
    <noscript>Enable JavaScript to open this workspace.</noscript>
    @livewireScripts
    @fluxScripts
</body>
</html>
