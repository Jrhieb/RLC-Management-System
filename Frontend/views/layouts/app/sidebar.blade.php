<!DOCTYPE html>
{{-- Dito magkakasama ang staff navigation, shared assets, at main content slot. --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" >
    <head>
        @include('partials.head')
        @vite('Frontend/js/activity-workspaces.tsx')
    </head>
    <body class="rlc-shell rlcp-staff-brand min-h-screen bg-white dark:bg-zinc-800">
        @php
            $staff = auth()->user();
            $hasStaffAccess = $staff->canAccessStaff();
            $currentPage = match (true) {
                request()->routeIs('dashboard') => 'Overview',
                request()->routeIs('program-application', 'applications.*', 'ppi-applications.*', 'intake-rounds.*', 'beneficiaries.*', 'my-caseload.*') => 'Application',
                request()->routeIs('attendance.*', 'activities.*') => 'Attendance',
                request()->routeIs('notifications.index') => 'Notifications',
                default => '',
            };
        @endphp
        <header class="rlc-dashboard-topbar rlcp-scheduling">
            <div data-reui-dashboard-navigation
                data-logo-url="{{ asset('images/branding/rlc-logo.png') }}"
                data-current-page="{{ $currentPage }}"
                data-account-name="{{ $staff->name }}"
                data-account-email="{{ $staff->email }}"
                data-settings-url="{{ route($staff->requiresAccountReview() ? 'security.edit' : 'profile.edit', absolute: false) }}"
                @if ($hasStaffAccess)
                    data-overview-url="{{ route('dashboard', absolute: false) }}"
                    data-application-url="{{ array_values(\App\Services\StaffNavigation::workspaceTabs($staff))[0]['url'] }}"
                    data-attendance-url="{{ route('attendance.index', absolute: false) }}"
                @endif
                @if ($currentPage === 'Notifications') data-notifications-url="{{ route('notifications.index', absolute: false) }}" @endif
                data-workspace-links="{{ json_encode(\App\Services\StaffNavigation::links($staff), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) }}"></div>
            @if ($hasStaffAccess)
                <template id="wla-dashboard-search-template"><x-rlcp-beneficiary-search /></template>
            @endif
            {{-- The notifications page already shows the same panel, so its icon is a plain link there. --}}
            @if ($hasStaffAccess && $currentPage !== 'Notifications')
                <template id="wla-inbox-template"><x-rlcp-notifications inbox /></template>
            @endif
            @include('activities.partials.workspace-theme-switch')
            <button type="button" data-wla-confirm-logout hidden x-data x-on:click="$flux.modal('confirm-logout').show()"></button>
        </header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        <x-logout-confirmation />

        @fluxScripts
    </body>
</html>
