<template id="wla-theme-switch-template">
    <button type="button" class="wla-theme-switch" role="switch" aria-label="{{ __('Dark mode') }}"
        title="{{ __('Toggle light or dark mode') }}" x-data x-bind:aria-checked="$flux.dark ? 'true' : 'false'"
        x-on:click="$flux.dark = ! $flux.dark">
        <span class="wla-theme-light" aria-hidden="true"><flux:icon.sun class="size-4" /></span>
        <span class="wla-theme-dark" aria-hidden="true"><flux:icon.moon class="size-4" /></span>
    </button>
</template>
