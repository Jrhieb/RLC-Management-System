{{-- Parehong presentation ng beneficiary ang gamit sa registry rows habang naipapasa ang return context. --}}
@props(['beneficiary', 'registryReturn' => null, 'linkAvatar' => false])
@php
    $initials = \Illuminate\Support\Str::of($beneficiary->full_name)->trim()->explode(' ')
        ->filter()->take(2)->map(fn ($part) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))->implode('');
@endphp
@php($linkPerson = $linkAvatar && Gate::allows('view', $beneficiary))
@if ($linkPerson)
    <a class="rlcr-person rlcr-person-link" data-registry-record-link data-registry-preview
       href="{{ route('beneficiaries.show', [$beneficiary, 'return' => $registryReturn]) }}">
@else
    <div class="rlcr-person">
@endif
    <div class="rlcr-avatar" x-data="{ failed: false }">
        @if ($beneficiary->photo_path)
            <img src="{{ route('beneficiaries.photo', $beneficiary) }}" alt="" loading="lazy" width="40" height="40"
                 x-show="!failed" x-on:error="failed = true">
            <span x-cloak x-show="failed">{{ $initials }}</span>
        @else
            <span>{{ $initials }}</span>
        @endif
    </div>
    @if ($linkPerson)
        <span class="rlcr-person-name">{{ $beneficiary->full_name }}</span>
    </a>
    @else
        <div class="rlcr-person-name">
            @can('view', $beneficiary)
                <a data-registry-record-link href="{{ route('beneficiaries.show', [$beneficiary, 'return' => $registryReturn]) }}">{{ $beneficiary->full_name }}</a>
            @else
                <strong>{{ $beneficiary->full_name }}</strong>
            @endcan
        </div>
    </div>
    @endif
