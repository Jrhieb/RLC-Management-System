{{-- Shared ang home link at RLCP branding sa public layouts. --}}
@props(['href' => '#home'])
<a class="public-brand" href="{{ $href }}" aria-label="RLCP — Risen Lord Church Phils., Inc. — Home">
    {{-- Use the supplied transparent original only; never substitute a recreated emblem. --}}
    <img class="public-brand__emblem" src="{{ asset('images/branding/rlc-logo.png') }}" alt="" width="300" height="300">
    <span class="public-brand__wordmark"><strong>RLCP</strong><span>Risen Lord Church Phils., Inc.</span></span>
</a>
