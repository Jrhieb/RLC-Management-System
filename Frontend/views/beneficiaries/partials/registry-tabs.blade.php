<div class="rlcr-tabs">
    <x-workspace-tabs
        :active="$tab === 'caseloads' || $caseloadName !== null ? 'assignments' : ($tab === 'trash' ? null : 'records')"
        :records-url="$isMyCaseload ? null : route('beneficiaries.index', $tab === 'caseloads' ? [] : array_diff_key($registryFilters, ['caseworker' => true, 'status' => true]), absolute: false)"
        x-on:click="if ($event.target.closest('a') && $event.button === 0 && !$event.metaKey && !$event.ctrlKey && !$event.shiftKey && !$event.altKey) {{ $tab === 'trash' ? 'clearSelection()' : 'cancelSelection(false)' }}" />
    @if ($tab !== 'trash')
        <span class="rlcr-sort">Name: A&ndash;Z</span>
    @endif
</div>
