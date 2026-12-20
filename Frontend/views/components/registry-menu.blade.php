{{-- Shared ang row action menu kaya pare-pareho ang open at close interaction sa registry. --}}
@props(['label', 'id', 'horizontal' => false])

<details class="rlcr-more" x-data="{
    pointer: null,
    positionMenu() {
        const trigger = this.$refs.trigger.getBoundingClientRect();
        const menu = this.$refs.menu;
        const bounds = menu.getBoundingClientRect();
        const left = this.pointer?.x ?? trigger.right - bounds.width;
        const below = this.pointer?.y ?? trigger.bottom + 8;
        const above = (this.pointer?.y ?? trigger.top - 8) - bounds.height;
        const top = below + bounds.height + 12 <= window.innerHeight ? below : above;
        menu.style.left = Math.max(12, Math.min(left, window.innerWidth - bounds.width - 12)) + 'px';
        menu.style.top = Math.max(12, Math.min(top, window.innerHeight - bounds.height - 12)) + 'px';
    }
}"
         x-on:registry-open-row-menu="pointer = $event.detail; if ($el.open) positionMenu(); else $el.open = true"
         x-on:toggle.self="if ($el.open) { $refs.menu.showPopover(); positionMenu(); } else { pointer = null; $refs.menu.hidePopover(); }"
         x-on:click.outside="$el.open = false" x-on:keydown.escape.stop.prevent="if ($el.open) { $el.open = false; $refs.trigger.focus(); }"
         x-on:resize.window="if ($el.open) positionMenu()" x-on:scroll.window="$el.open = false">
    <summary x-ref="trigger" aria-label="{{ $label }}" aria-controls="{{ $id }}" title="{{ $label }}">
        <svg @if ($horizontal) class="rotate-90" @endif width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <circle cx="12" cy="5" r="2" /><circle cx="12" cy="12" r="2" /><circle cx="12" cy="19" r="2" />
        </svg>
    </summary>
    <div id="{{ $id }}" class="rlcr-menu" popover="auto" x-ref="menu"
         x-on:toggle="if ($event.newState === 'closed') $el.closest('details').open = false">
        {{ $slot }}
    </div>
</details>
