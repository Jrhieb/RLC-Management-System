<!DOCTYPE html>
{{-- Dito magkakasama ang staff navigation, shared assets, at main content slot. --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" >
    <head>
        @include('partials.head')
    </head>
    <body class="rlc-shell rlcp-staff-brand min-h-screen bg-white dark:bg-zinc-800">
        @php
            $staff = auth()->user();
            $hasStaffAccess = $staff->canAccessStaff();
            $canReviewApplications = $staff->can('viewAny', \App\Models\BeneficiaryApplication::class);
            $canViewRegistry = $staff->can('viewAny', \App\Models\Beneficiary::class);
            $canViewActivities = $staff->can('viewAny', \App\Models\ProgramActivity::class);

            $navigationGroups = $hasStaffAccess ? [
                __('Overview') => [
                    [__('Dashboard'), 'home', 'dashboard', request()->routeIs('dashboard')],
                ],
                __('Beneficiary Management') => [
                    ...($canReviewApplications || $staff->isEligibleCaseworker() ? [
                        [__('Applications'), 'document-text', $canReviewApplications ? 'ppi-applications.index' : 'applications.assigned', request()->routeIs('applications.*', 'ppi-applications.*', 'intake-rounds.*')],
                    ] : []),
                    [__('Beneficiary Registry'), 'users', 'beneficiaries.index', request()->routeIs('beneficiaries.*')],
                    ...($staff->can('viewMyCaseload', \App\Models\Beneficiary::class) ? [
                        [__('My Caseload'), 'user-group', 'my-caseload.index', request()->routeIs('my-caseload.*')],
                    ] : []),
                    ...($staff->can('reviewAccountRequests', \App\Models\User::class) ? [
                        [__('Caseworkers'), 'user-group', 'account-requests.index', request()->routeIs('account-requests.*')],
                    ] : []),
                    ...($canReviewApplications ? [
                        [__('Deployment Event'), 'clipboard-document-check', 'deployment-event', request()->routeIs('deployment-event')],
                    ] : []),
                ],
                __('Program Operations') => [
                    ...($canViewActivities ? [
                        [__('Attendance'), 'calendar-days', 'attendance.index', request()->routeIs('attendance.*')],
                        [__('Activities'), 'calendar', 'activities.index', request()->routeIs('activities.*')],
                    ] : []),
                    [__('Notifications'), 'bell', 'notifications.index', request()->routeIs('notifications.index')],
                    ...($canViewRegistry ? [
                        [__('NFC Lookup'), 'magnifying-glass', 'nfc.index', request()->routeIs('nfc.*')],
                    ] : []),
                ],
                __('Reports & Analytics') => $canViewRegistry && $canViewActivities ? [
                    [__('Reports'), 'chart-bar', 'reports.index', request()->routeIs('reports.*')],
                ] : [],
            ] : [
                __('Overview') => [
                    [__('Account status'), 'user-circle', 'account.status', request()->routeIs('account.status')],
                ],
            ];
        @endphp

        <flux:sidebar sticky collapsible id="staff-sidebar"
            class="rlc-sidebar border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900"
            x-on:flux-sidebar-toggle.window="
                if ($event.target.matches?.('[data-flux-sidebar-toggle]')) {
                    requestAnimationFrame(() => {
                        if ($el.matches('[data-flux-sidebar-on-mobile]:not([data-flux-sidebar-collapsed-mobile])')) {
                            $el.querySelector('[data-flux-sidebar-item]')?.focus({ preventScroll: true });
                        }
                    });
                }
            "
            x-on:keydown.escape.window.capture="
                const systemMenu = $el.querySelector('[data-system-menu]:popover-open');
                if (systemMenu) {
                    $event.preventDefault();
                    $event.stopPropagation();
                    systemMenu.hidePopover();
                    requestAnimationFrame(() => $el.querySelector('[data-system-menu-trigger]')?.focus({ preventScroll: true }));
                    return;
                }
                if (!$event.defaultPrevented && $el.matches('[data-flux-sidebar-on-mobile]:not([data-flux-sidebar-collapsed-mobile])')) {
                    $event.preventDefault();
                    const trigger = document.querySelector('[data-flux-sidebar-toggle][aria-controls=staff-sidebar]');
                    trigger?.click();
                    requestAnimationFrame(() => trigger?.focus({ preventScroll: true }));
                }
            ">
            <flux:sidebar.header>
                <div class="rlc-brand rlc-brand-desktop">
                    <span class="rlc-brand-mark rlc-brand-toggle">
                        <img src="{{ asset('images/branding/rlc-logo.png') }}" alt="" width="300" height="300">
                        <flux:sidebar.collapse data-logo-sidebar-toggle tooltip="{{ __('Toggle sidebar') }}"
                            data-label="{{ __('Toggle sidebar') }}" x-init="$el.querySelector('button').setAttribute('aria-label', $el.dataset.label)" />
                    </span>
                    <span class="rlc-brand-copy"><strong>{{ __('RLC Management System') }}</strong></span>
                </div>
                <a class="rlc-brand rlc-brand-mobile" href="{{ route($hasStaffAccess ? 'dashboard' : 'account.status') }}" aria-label="{{ __('RLC Management System') }}" wire:navigate>
                    <span class="rlc-brand-mark"><img src="{{ asset('images/branding/rlc-logo.png') }}" alt="" width="300" height="300"></span>
                    <span class="rlc-brand-copy"><strong>{{ __('RLC Management System') }}</strong></span>
                </a>
                <flux:sidebar.collapse class="lg:hidden" tooltip="{{ __('Collapse or expand sidebar') }}" />
            </flux:sidebar.header>

            <flux:sidebar.nav aria-label="{{ __('Staff navigation') }}">
                @foreach ($navigationGroups as $heading => $items)
                    @continue($items === [])
                    <div class="rlc-sidebar-section" role="group" aria-label="{{ $heading }}">
                        <div class="rlc-sidebar-heading" aria-hidden="true">{{ $heading }}</div>
                        @foreach ($items as [$label, $icon, $routeName, $current])
                            <flux:sidebar.item :$icon :href="route($routeName)" :$current :aria-label="$label"
                                :aria-current="$current ? 'page' : null" wire:navigate>
                                {{ $label }}
                            </flux:sidebar.item>
                        @endforeach
                    </div>
                @endforeach
            </flux:sidebar.nav>

            <flux:spacer />

            <flux:sidebar.nav class="rlc-sidebar-footer" aria-label="{{ __('System') }}">
                <flux:dropdown position="top" align="start" class="block w-full">
                    <flux:sidebar.item icon="cog" icon:trailing="chevron-up" type="button"
                        :current="request()->routeIs('retention.*', 'profile.*', 'security.*', 'appearance.*')"
                        :aria-label="__('System menu')" class="in-data-flux-sidebar-collapsed-desktop:mx-auto" data-system-menu-trigger>
                        {{ __('System') }}
                    </flux:sidebar.item>

                    <flux:menu class="min-w-56" data-system-menu>
                        @if ($hasStaffAccess && ($staff->isProjectDirector() || $staff->isEligibleCaseworker()))
                            <flux:menu.item icon="archive-box" :href="route('retention.index')"
                                :aria-current="request()->routeIs('retention.*') ? 'page' : null" wire:navigate>
                                {{ __('Records Retention') }}
                            </flux:menu.item>
                        @endif

                        <flux:menu.item icon="cog" :href="route($staff->requiresAccountReview() ? 'security.edit' : 'profile.edit')"
                            :aria-current="request()->routeIs('profile.*', 'security.*') ? 'page' : null" wire:navigate>
                            {{ __('Settings and Privacy') }}
                        </flux:menu.item>

                        @if ($hasStaffAccess)
                            <flux:menu.item icon="sun" :href="route('appearance.edit')"
                                :aria-current="request()->routeIs('appearance.*') ? 'page' : null" wire:navigate>
                                {{ __('Display and Accessibility') }}
                            </flux:menu.item>
                        @endif

                        <flux:menu.separator />

                        <flux:menu.item icon="arrow-right-start-on-rectangle" as="button" type="button"
                            x-data x-on:click="$flux.modal('confirm-logout').show()">
                            {{ __('Logout') }}
                        </flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            </flux:sidebar.nav>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        @php($isDashboard = request()->routeIs('dashboard'))
        @php($mobileOnlyHeader = request()->routeIs('beneficiaries.*', 'applications.*', 'ppi-applications.*', 'notifications.index', 'account-requests.index'))
        <flux:header class="border-b border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800" :class="$mobileOnlyHeader ? 'lg:hidden' : ($isDashboard ? 'rlc-dashboard-header' : '')">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" aria-controls="staff-sidebar" />

            @if (request()->routeIs('dashboard'))
                <nav class="rlc-dashboard-breadcrumb" aria-label="{{ __('Breadcrumb') }}">
                    <span class="hidden lg:inline">{{ __('System') }}</span>
                    <flux:icon.chevron-right class="hidden size-4 lg:block" aria-hidden="true" />
                    <span aria-current="page">{{ __('Dashboard') }}</span>
                </nav>
            @endif
            <flux:spacer />

            @unless ($mobileOnlyHeader)
                @can('viewAny', \App\Models\Beneficiary::class)
                    <div class="rlc-dashboard-header-search"><x-rlcp-beneficiary-search /></div>
                @endcan
            @endunless
            @if ($isDashboard)
                <button type="button" role="switch" class="rlc-dashboard-theme" x-data
                    x-on:click="$flux.dark = ! $flux.dark"
                    aria-label="{{ __('Dark mode') }}" x-bind:aria-checked="$flux.dark.toString()">
                    <span class="rlc-theme-track" aria-hidden="true">
                        <span class="rlc-theme-thumb"></span>
                        <flux:icon.sun class="rlc-theme-sun size-4" />
                        <flux:icon.moon class="rlc-theme-moon size-4" />
                    </span>
                </button>
            @endif

            @unless ($mobileOnlyHeader)
                <x-rlcp-notifications />
            @endunless

            <flux:dropdown position="bottom" align="end" class="lg:hidden">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route(auth()->user()->requiresAccountReview() ? 'security.edit' : 'profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.item
                        as="button"
                        type="button" x-data x-on:click="$flux.modal('confirm-logout').show()"
                        icon="arrow-right-start-on-rectangle"
                        class="w-full cursor-pointer"
                        data-test="logout-button"
                    >
                        {{ __('Log out') }}
                    </flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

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
