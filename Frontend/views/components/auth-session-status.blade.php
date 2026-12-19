{{-- Pinapakita lang ang session feedback kapag may mensaheng ipinasa ang auth flow. --}}
@props([
    'status',
])

@if ($status)
    <div {{ $attributes->merge(['class' => 'font-medium text-sm text-green-600']) }}>
        {{ $status }}
    </div>
@endif
