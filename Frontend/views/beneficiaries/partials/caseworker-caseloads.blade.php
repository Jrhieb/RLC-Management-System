{{-- Ipinapakita rito ang registry breakdown per caseworker para madaling makita ang assigned workload. --}}
@php
    $caseloads = $registryCaseworkers->map(fn ($account) => [
        'id' => $account->id,
        'name' => $account->name,
        'email' => $account->email,
        'initials' => $account->initials(),
        'count' => $account->assigned_beneficiaries_count,
        'url' => auth()->user()->can('viewMyCaseload', \App\Models\Beneficiary::class)
            ? route('my-caseload.index', ['from' => 'registry'])
            : route('beneficiaries.index', ['caseworker' => $account->id]),
    ]);
    if ($canAssign) {
        $caseloads->push([
            'id' => 'unassigned',
            'name' => 'Unassigned',
            'email' => null,
            'initials' => null,
            'count' => $unassignedCount,
            'url' => route('beneficiaries.index', ['caseworker' => 'unassigned']),
        ]);
    }
    $caseloads = $caseloads->filter(fn ($caseload) => $search === '' || mb_stripos($caseload['name'], $search) !== false);
    $caseloadView = $gridView ? 'grid' : 'list';
@endphp

<form method="GET" action="{{ route('beneficiaries.index') }}" class="rlcr-filter-row" data-caseload-search aria-label="Caseworker caseload controls">
    <input type="hidden" name="tab" value="caseloads">
    <div class="rlcr-search-form">
        <x-registry-search :value="$search" label="Search caseworker caseloads" placeholder="Search by caseworker name" results="rlcr-caseload-results" />
        <button type="submit" name="view" value="{{ $caseloadView }}" data-caseload-default-view hidden>Search</button>
    </div>
    <div class="rlcr-tools">
        <div class="rlcr-view-switch" role="group" aria-label="Caseload view">
            <button type="submit" name="view" value="list" @class(['is-selected' => ! $gridView])
                    aria-pressed="{{ $gridView ? 'false' : 'true' }}" aria-label="List view" title="List view">
                <flux:icon.list-bullet class="size-5" />
            </button>
            <button type="submit" name="view" value="grid" @class(['is-selected' => $gridView])
                    aria-pressed="{{ $gridView ? 'true' : 'false' }}" aria-label="Grid view" title="Grid view">
                <flux:icon.squares-2x2 class="size-5" />
            </button>
        </div>
    </div>
</form>

<div class="rlcr-live-feedback" aria-live="polite" aria-atomic="true">
    <div data-registry-loading hidden>
        <x-rlcp-loading-skeleton />
        <p class="rlc-still-loading" role="status">{{ __('Still loading…') }}</p>
    </div>
    <span data-registry-error hidden>Unable to update caseloads. Showing previous results. <button type="button" data-registry-retry>Retry</button></span>
</div>

@fragment('registry-caseload-results')
<div id="rlcr-caseload-results" class="rlcr-results" data-registry-results>
    @if ($search !== '' && $caseloads->isEmpty())
        <div class="rlcr-caseloads-empty" role="status">
            <h3>No caseloads match your search</h3>
            <a data-registry-navigation class="rlcr-button rlcr-button-secondary" href="{{ route('beneficiaries.index', ['tab' => 'caseloads', 'view' => $caseloadView]) }}">Clear search</a>
        </div>
    @else
        @if ($search === '' && $registryCaseworkers->isEmpty())
            <div class="rlcr-caseloads-empty" role="status">
                <h3>No caseworker accounts yet</h3>
                <p>Beneficiaries without a caseworker are listed in Unassigned.</p>
            </div>
        @endif
        @if ($gridView)
            <div class="rlcr-caseloads" tabindex="0" role="region" aria-label="Caseworker caseload results">
                <ul class="rlcr-caseload-grid" aria-label="Caseworker caseloads">
                    @foreach ($caseloads as $caseload)
                        <li @class(['rlcr-caseload-with-menu' => $caseload['id'] !== 'unassigned'])>
                            <a href="{{ $caseload['url'] }}" class="rlcr-caseload-card" data-caseload="{{ $caseload['id'] }}"
                               @if ($caseworkerFilter === (string) $caseload['id']) aria-current="page" @endif>
                                @include('beneficiaries.partials.folder-art', ['folderId' => $caseload['id']])
                                <div class="rlcr-caseload-person">
                                    <span class="rlcr-avatar" aria-hidden="true">
                                        @if ($caseload['initials'] !== null){{ $caseload['initials'] }}@else<x-rlcp-icon name="users" />@endif
                                    </span>
                                    <h3 title="{{ $caseload['name'] }}">{{ $caseload['name'] }}</h3>
                                </div>
                                <p class="rlcr-caseload-count"><strong>{{ number_format($caseload['count']) }}</strong> {{ $caseload['count'] === 1 ? 'beneficiary' : 'beneficiaries' }}</p>
                                <span class="rlcr-caseload-open">{{ $caseload['count'] ? 'Open caseload' : ($caseload['id'] === 'unassigned' ? 'No unassigned beneficiaries' : 'No beneficiaries assigned') }} <x-rlcp-icon name="arrow" /></span>
                            </a>
                            @if ($caseload['id'] !== 'unassigned')
                                <div class="rlcr-caseload-menu">
                                    @include('beneficiaries.partials.caseload-actions', ['horizontal' => true])
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @elseif ($caseloads->isNotEmpty())
            <div class="rlcr-table-wrap" tabindex="0" role="region" aria-label="Caseworker caseload results">
                {{-- Reuse the server-rendered registry table so caseload links work without JavaScript. --}}
                <table class="rlcr-table rlcr-caseload-table">
                    <caption class="rlcr-sr-only">Caseworker caseloads</caption>
                    <thead><tr><th scope="col">Caseworker</th><th scope="col">Email</th><th scope="col">Beneficiaries</th><th scope="col">Actions</th></tr></thead>
                    <tbody>
                        @foreach ($caseloads as $caseload)
                            <tr>
                                <td>
                                    <a class="rlcr-person" data-caseload="{{ $caseload['id'] }}" href="{{ $caseload['url'] }}">
                                        <span class="rlcr-avatar" aria-hidden="true">
                                            @if ($caseload['initials'] !== null){{ $caseload['initials'] }}@else<x-rlcp-icon name="users" />@endif
                                        </span>
                                        <strong class="rlcr-person-name">{{ $caseload['name'] }}</strong>
                                    </a>
                                </td>
                                <td><span class="rlcr-caseworker-email">{{ $caseload['email'] ?? '—' }}</span></td>
                                <td>{{ number_format($caseload['count']) }}</td>
                                <td class="rlcr-row-actions">
                                    @include('beneficiaries.partials.caseload-actions', ['horizontal' => false])
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</div>
@endfragment
