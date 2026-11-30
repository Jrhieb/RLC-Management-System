{{-- Ang simple layout ang default wrapper para sa auth pages na gumagamit ng component na ito. --}}
<x-layouts::auth.simple :title="$title ?? null">
    {{ $slot }}
</x-layouts::auth.simple>
