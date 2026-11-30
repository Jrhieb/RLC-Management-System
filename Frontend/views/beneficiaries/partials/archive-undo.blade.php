{{-- Lumalabas ang shortcut papuntang archived records kapag may archive feedback at may access ang staff. --}}
@can('viewArchived', \App\Models\Beneficiary::class)
    @if (session('archived_beneficiary_id'))
        <form method="POST" class="rlcr-undo" action="{{ route('beneficiaries.restore', [session('archived_beneficiary_id'), 'return' => $returnTo]) }}">
            @csrf
            <button type="submit" class="rlcr-button rlcr-button-secondary">Undo archive</button>
        </form>
    @endif
@endcan
