{{-- Ipinapakita rito ang registry breakdown per caseworker para madaling makita ang assigned workload. --}}
<div class="rlcr-caseloads">
    <p class="rlcr-caseloads-description">Open a caseload to view its beneficiaries. Counts include active and inactive beneficiaries and exclude archived records.</p>
    @if ($registryCaseworkers->isEmpty())
        <div class="rlcr-caseloads-empty" role="status">
            <h3>No caseworker accounts yet</h3>
            <p>Beneficiaries without a caseworker are listed in Unassigned.</p>
        </div>
    @endif
    <ul class="rlcr-caseload-grid" aria-label="Caseworker caseloads">
        @foreach ($registryCaseworkers as $account)
            @php
                $caseloadUrl = auth()->user()->can('viewMyCaseload', \App\Models\Beneficiary::class)
                    ? route('my-caseload.index', ['from' => 'registry'])
                    : route('beneficiaries.index', ['caseworker' => $account->id]);
            @endphp
            <li class="rlcr-caseload-with-menu">
                <a href="{{ $caseloadUrl }}" class="rlcr-caseload-card" data-caseload="{{ $account->id }}"
                   @if ($caseworkerFilter === (string) $account->id) aria-current="page" @endif>
                    @include('beneficiaries.partials.folder-art', ['folderId' => $account->id])
                    <div class="rlcr-caseload-person">
                        <span class="rlcr-avatar" aria-hidden="true">{{ $account->initials() }}</span>
                        <h3 title="{{ $account->name }}">{{ $account->name }}</h3>
                    </div>
                    <p class="rlcr-caseload-count"><strong>{{ number_format($account->assigned_beneficiaries_count) }}</strong> {{ $account->assigned_beneficiaries_count === 1 ? 'beneficiary' : 'beneficiaries' }}</p>
                    <span class="rlcr-caseload-open">{{ $account->assigned_beneficiaries_count ? 'Open caseload' : 'No beneficiaries assigned' }} <x-rlcp-icon name="arrow" /></span>
                </a>
                <div class="rlcr-caseload-menu">
                    <x-registry-menu :label="'Actions for '.$account->name.' caseload'" :id="'rlcr-caseload-actions-'.$account->id" horizontal>
                        <a href="{{ $caseloadUrl }}"><x-rlcp-icon name="arrow" /> Open caseload</a>
                        @can('create', \App\Models\Beneficiary::class)
                            <a href="{{ route('beneficiaries.create', ['caseworker' => $account->id]) }}"><flux:icon.plus variant="micro" /> Add beneficiary</a>
                        @endcan
                    </x-registry-menu>
                </div>
            </li>
        @endforeach
        @can('assignCaseworker', \App\Models\Beneficiary::class)
        <li>
            <a href="{{ route('beneficiaries.index', ['caseworker' => 'unassigned']) }}" class="rlcr-caseload-card" data-caseload="unassigned"
               @if ($caseworkerFilter === 'unassigned') aria-current="page" @endif>
                @include('beneficiaries.partials.folder-art', ['folderId' => 'unassigned'])
                <div class="rlcr-caseload-person">
                    <span class="rlcr-avatar" aria-hidden="true"><x-rlcp-icon name="users" /></span>
                    <h3>Unassigned</h3>
                </div>
                <p class="rlcr-caseload-count"><strong>{{ number_format($unassignedCount) }}</strong> {{ $unassignedCount === 1 ? 'beneficiary' : 'beneficiaries' }}</p>
                <span class="rlcr-caseload-open">{{ $unassignedCount ? 'Open caseload' : 'No unassigned beneficiaries' }} <x-rlcp-icon name="arrow" /></span>
            </a>
        </li>
        @endcan
    </ul>
</div>
