{{-- Dinadaan ang page content sa shared staff sidebar layout para iisa ang navigation shell. --}}
<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main>
        @if (auth()->user()?->canAccessStaff())
            <div class="rlc-workspace-loading">
                <div class="rlc-workspace-loading-panel">
                    <x-rlcp-loading-skeleton />
                    <p class="rlc-still-loading" role="status">{{ __('Still loading…') }}</p>
                </div>
            </div>
        @endif
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
