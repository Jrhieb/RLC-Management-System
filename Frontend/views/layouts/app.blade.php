{{-- Dinadaan ang page content sa shared staff sidebar layout para iisa ang navigation shell. --}}
<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main>
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
