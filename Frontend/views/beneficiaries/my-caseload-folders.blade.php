<x-layouts::app title="My Caseload">
    <div class="rlc-dashboard rlc-registry rlc-registry-index">
        <header class="rlcr-header">
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">My Caseload</h1>
            </div>
        </header>

        <div class="rlcr-tabs"><x-workspace-tabs active="caseload" /></div>
        <section class="rlcr-caseloads" aria-label="My Caseload folders">
            <ul class="rlcr-caseload-grid" aria-label="My Caseload folders">
                @foreach ([
                    ['beneficiaries', 'Assigned Beneficiaries', 'beneficiary', $beneficiaryCount, 'my-caseload.index', 'users'],
                    ['applications', 'Assigned Applications', 'application', $applicationCount, 'program-application', 'document'],
                ] as [$key, $label, $record, $count, $routeName, $icon])
                    <li>
                        <a href="{{ route($routeName) }}" class="rlcr-caseload-card" data-caseload="{{ $key }}">
                            @include('beneficiaries.partials.folder-art', ['folderId' => 'my-'.$key])
                            <div class="rlcr-caseload-person">
                                <span class="rlcr-avatar" aria-hidden="true"><x-rlcp-icon :name="$icon" /></span>
                                <h2 class="min-w-0 text-sm font-semibold">{{ $label }}</h2>
                            </div>
                            <p class="rlcr-caseload-count"><strong>{{ number_format($count) }}</strong> {{ str($record)->plural($count) }}</p>
                            <span class="rlcr-caseload-open">Open folder <x-rlcp-icon name="arrow" /></span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</x-layouts::app>
