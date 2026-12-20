<x-registry-menu :label="'Actions for '.$caseload['name'].' caseload'" :id="'rlcr-caseload-actions-'.$caseload['id']" :horizontal="$horizontal">
    <a href="{{ $caseload['url'] }}"><x-rlcp-icon name="arrow" /> Open caseload</a>
    @if ($caseload['id'] !== 'unassigned')
        @can('create', \App\Models\Beneficiary::class)
            <a href="{{ route('beneficiaries.create', ['caseworker' => $caseload['id']]) }}"><flux:icon.plus variant="micro" /> Add beneficiary</a>
        @endcan
    @endif
</x-registry-menu>
