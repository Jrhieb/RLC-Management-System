{{-- Ginagamit ang isang badge format para madaling makilala ang active status sa listahan. --}}
@props(['status'])
<span class="rlcr-status {{ $status === 'active' ? 'rlcr-status-active' : 'rlcr-status-neutral' }}"><span aria-hidden="true"></span>{{ ucfirst($status) }}</span>
