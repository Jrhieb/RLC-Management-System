<!DOCTYPE html>
{{-- Dito magkakasama ang staff navigation, shared assets, at main content slot. --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" >
    <head>
        @include('partials.head')
        @if (request()->routeIs('dashboard'))
            @vite('Frontend/js/activity-workspaces.tsx')
        @endif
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
                        [__('My Caseload'), 'user-group', 'my-caseload.folders', request()->routeIs('my-caseload.*')],
                    ] : []),
                    ...($staff->can('reviewAccountRequests', \App\Models\User::class) ? [
                        [__('Account Requests'), 'user-group', 'account-requests.index', request()->routeIs('account-requests.*')],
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

        @if (request()->routeIs('dashboard'))
            @php
                $workspaceLinks = collect($navigationGroups)->flatten(1)
                    ->reject(fn ($item) => in_array($item[2], ['dashboard', 'attendance.index'], true))
                    ->map(fn ($item) => ['label' => $item[0], 'url' => route($item[2], absolute: false)])
                    ->values();
                if ($staff->can('reviewAccountRequests', \App\Models\User::class)) {
                    $workspaceLinks->push(['label' => __('Policy drafts'), 'url' => route('launch-review.privacy', absolute: false)]);
                }
                if ($staff->isProjectDirector() || $staff->isEligibleCaseworker()) {
                    $workspaceLinks->push(['label' => __('Records Retention'), 'url' => route('retention.index', absolute: false)]);
                }
                $workspaceLinks->push(['label' => __('Display and Accessibility'), 'url' => route('appearance.edit', absolute: false)]);
            @endphp
            <header class="rlc-dashboard-topbar rlcp-scheduling">
                <div data-reui-dashboard-navigation
                    data-logo-url="{{ asset('images/branding/rlc-logo.png') }}"
                    data-overview-url="{{ route('dashboard', absolute: false) }}"
                    data-account-name="{{ $staff->name }}"
                    data-account-email="{{ $staff->email }}"
                    data-settings-url="{{ route('profile.edit', absolute: false) }}"
                    data-application-url="{{ route('program-application', absolute: false) }}"
                    data-attendance-url="{{ route('attendance.index', absolute: false) }}"
                    data-workspace-links="{{ $workspaceLinks->toJson() }}"></div>
                @if ($canViewRegistry)
                    <template id="wla-dashboard-search-template"><x-rlcp-beneficiary-search /></template>
                @endif
                <template id="wla-inbox-template"><x-rlcp-notifications inbox /></template>
                @include('activities.partials.workspace-theme-switch')
                <button type="button" data-wla-confirm-logout hidden x-data x-on:click="$flux.modal('confirm-logout').show()"></button>
            </header>
        @else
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
                                :aria-current="$current ? 'page' : null" :wire:navigate="$routeName !== 'attendance.index'">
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
                        :current="request()->routeIs('retention.*', 'profile.*', 'security.*', 'appearance.*', 'launch-review.*')"
                        :aria-label="__('System menu')" class="in-data-flux-sidebar-collapsed-desktop:mx-auto" data-system-menu-trigger>
                        {{ __('System') }}
                    </flux:sidebar.item>

                    <flux:menu class="min-w-56" data-system-menu>
                        @can('reviewAccountRequests', \App\Models\User::class)
                            @if ($hasStaffAccess)
                                <flux:menu.item icon="document-text" :href="route('launch-review.privacy')"
                                    :aria-current="request()->routeIs('launch-review.*') ? 'page' : null" wire:navigate>
                                    {{ __('Policy drafts') }}
                                </flux:menu.item>
                            @endif
                        @endcan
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

        <flux:header class="border-b border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800 lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" aria-controls="staff-sidebar" />
            <flux:spacer />
        </flux:header>
        @endif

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
