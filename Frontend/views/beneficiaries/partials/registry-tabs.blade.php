<div class="rlcr-tabs">
    <nav aria-label="Registry tabs" class="rlcr-tab-links"
        x-on:click="if ($event.target.closest('a') && $event.button === 0 && !$event.metaKey && !$event.ctrlKey && !$event.shiftKey && !$event.altKey) {{ $tab === 'trash' ? 'clearSelection()' : 'cancelSelection(false)' }}">
        @if ($isMyCaseload)
            <a data-registry-tab href="{{ route($registryRoute, array_diff_key($registryFilters, ['status' => true])) }}" wire:navigate aria-current="page">My Caseload</a>
            <a href="{{ route('beneficiaries.index') }}" wire:navigate>All Beneficiaries</a>
        @else
            <a data-registry-tab href="{{ route('beneficiaries.index', $tab === 'caseloads' ? [] : array_diff_key($registryFilters, ['caseworker' => true, 'status' => true])) }}" wire:navigate @if ($tab === 'beneficiaries' && $caseloadName === null) aria-current="page" @endif>All Beneficiaries</a>
            <a data-caseload-tab href="{{ route('beneficiaries.index', ['tab' => 'caseloads']) }}" wire:navigate @if ($tab === 'caseloads' || $caseloadName !== null) aria-current="page" @endif>Caseworker Caseloads</a>
        @endif
    </nav>
    @if ($tab !== 'trash')
        <span class="rlcr-sort">Name: A&ndash;Z</span>
    @endif
</div>
