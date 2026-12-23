{{-- Switches between the applications and beneficiaries views this role may open. --}}
@props(['active', 'recordsUrl' => null])
<nav aria-label="Beneficiary views" x-data x-init="$el.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'center' })" {{ $attributes->class('rlcp-workspace-tabs') }}>
    @foreach (\App\Services\StaffNavigation::workspaceTabs(auth()->user()) as $key => $tab)
        <a href="{{ $key === 'records' && $recordsUrl ? $recordsUrl : $tab['url'] }}" wire:navigate.hover
            @if ($key === 'records') data-registry-tab @elseif ($key === 'assignments') data-caseload-tab @endif
            @if ($active === $key) aria-current="page" @endif>{{ $tab['label'] }}</a>
    @endforeach
</nav>
