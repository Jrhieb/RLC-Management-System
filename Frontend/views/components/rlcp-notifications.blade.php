{{-- Ikinokonekta ang notification bell sa Alpine at pinipili kung kasama ang staff activity feed. --}}
@props(['activityFeed' => null, 'inline' => false, 'dashboard' => false, 'inbox' => false])
@php($activityFeed ??= auth()->user()->canAccessStaff())
<div @class(['rlc-notifications', 'rlc-notifications-inline' => $inline]) x-data="accountNotificationBell"
     data-endpoint="{{ route('account.notifications.index', absolute: false) }}"
     data-count-endpoint="{{ route('account.notifications.count', absolute: false) }}"
     data-read-all-endpoint="{{ route('account.notifications.read-all', absolute: false) }}"
     data-csrf="{{ csrf_token() }}"
     @if ($activityFeed) data-activity-endpoint="{{ route('dashboard.notifications', absolute: false) }}" @endif
     @if ($inline)
     x-init="toggle()"
     @else
     x-on:click.outside="close()" x-on:keydown.escape="if (open && !$event.defaultPrevented && !$event.target.closest('ui-menu')) { $event.stopPropagation(); close(); $refs.bell.focus(); }"
     x-on:focusout="if (!$el.contains($event.relatedTarget)) close()"
     @endif
>
    @unless ($inline)
    <button type="button" @class(['rlc-notification-button', 'rlc-theme-button' => ! $dashboard && ! $inbox]) aria-label="Notifications"
            x-ref="bell" @unless ($inbox) title="Notifications" @endunless :aria-label="unreadLabel"
            aria-controls="rlc-notification-panel" :aria-expanded="open.toString()" x-on:click="toggle()">
        <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            @if ($inbox)
                <path d="M22 12h-6l-2 3h-4l-2-3H2" />
                <path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11Z" />
            @else
                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" />
            @endif
        </svg>
        <span class="rlc-notification-count" x-cloak x-show="unreadCount > 0" x-text="unreadBadge" aria-hidden="true"></span>
        <span class="sr-only" role="status" aria-live="polite" x-text="`${unreadCount} unread notifications`"></span>
    </button>
    @endunless
    <section id="rlc-notification-panel" class="rlc-notification-panel" aria-label="Notifications"
             x-cloak x-show="open" x-transition.opacity.duration.150ms>
        <div class="rlc-notification-heading">
            <div><h2>Notifications</h2><p>{{ auth()->user()->isEligibleCaseworker() ? 'Account and caseload updates' : 'Account updates' }}</p></div>
            <flux:dropdown align="end">
                <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" aria-label="Notification actions" title="Notification actions" />
                <flux:menu>
                    <flux:menu.item icon="arrow-path" x-on:click="refresh()" x-bind:disabled="loading">Refresh notifications</flux:menu.item>
                    <flux:menu.item icon="check" x-show="unreadCount > 0" x-on:click="markRead()" x-bind:disabled="marking">Mark all as read</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        </div>
        <section class="rlc-notification-section" aria-labelledby="rlc-account-notifications-title">
            <div class="rlc-notification-section-heading">
                <h3 id="rlc-account-notifications-title">Your notifications</h3>
            </div>
            <p class="rlc-notification-message" role="status" aria-live="polite"
               x-show="loading || error || countError || (items.length === 0)"
               :class="{ 'sr-only': loading }"
               x-text="loading ? 'Loading notifications...' : (error || countError || 'No notifications yet.')"></p>
            <x-rlcp-loading-skeleton x-cloak x-show="open &amp;&amp; loading &amp;&amp; items.length === 0" />
            <ul :aria-busy="loading.toString()">
                <template x-for="item in items" :key="item.id">
                    <li class="rlc-notification-item" :class="!item.read_at && 'rlc-notification-unread'">
                        <a :href="item.url" x-on:click.prevent="visit(item)">
                            <strong x-text="item.title"></strong>
                            <span x-text="item.message"></span>
                            <small x-text="item.time"></small>
                        </a>
                        <flux:dropdown align="end" x-show="!item.read_at">
                            <flux:button variant="ghost" size="sm" icon="ellipsis-vertical" x-bind:aria-label="`Actions for ${item.title}`" title="Notification actions" />
                            <flux:menu>
                                <flux:menu.item icon="check" x-bind:disabled="marking" x-on:click="if (await markRead(item)) $el.closest('li').querySelector('a').focus()">Mark as read</flux:menu.item>
                            </flux:menu>
                        </flux:dropdown>
                    </li>
                </template>
            </ul>
        </section>
        @if ($activityFeed)
            <section class="rlc-notification-section" aria-labelledby="rlc-activity-feed-title">
                <div class="rlc-notification-section-heading"><h3 id="rlc-activity-feed-title">Activity feed</h3></div>
                <p class="rlc-notification-message" role="status" x-show="activityLoading || activityError || activity.length === 0"
                   :class="{ 'sr-only': activityLoading }"
                   x-text="activityLoading ? 'Loading activity...' : (activityError || 'No recorded activity yet.')"></p>
                <x-rlcp-loading-skeleton x-cloak x-show="open &amp;&amp; activityLoading &amp;&amp; activity.length === 0" />
                <ul :aria-busy="activityLoading.toString()">
                    <template x-for="item in activity" :key="item.id">
                        <li><a :href="item.url"><strong x-text="item.title"></strong><span x-text="item.detail"></span><small x-text="item.time"></small></a></li>
                    </template>
                </ul>
            </section>
        @endif
        <p class="rlc-notification-footer">Latest 20 notifications. Unread count refreshes while this page is visible.</p>
    </section>
</div>
