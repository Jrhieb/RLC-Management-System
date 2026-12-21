{{-- Magkasama rito ang mabilis na record preview at ang confirmation bago mag-archive. --}}
<dialog class="rlcr-record-drawer" data-registry-drawer aria-labelledby="rlcr-drawer-title">
    <div class="rlcr-drawer-heading print:hidden">
        <h2 id="rlcr-drawer-title">Beneficiary details</h2>
        <form method="dialog"><flux:button type="submit" size="sm" variant="ghost" icon="x-mark" aria-label="Close beneficiary details" autofocus /></form>
    </div>
    <p data-drawer-state role="status" aria-live="polite"></p>
    <x-rlcp-loading-skeleton data-drawer-loading hidden />
    <div data-drawer-record hidden></div>
    <button type="button" class="rlcr-button rlcr-button-secondary" data-drawer-retry hidden>Try again</button>
</dialog>

@can('viewArchived', \App\Models\Beneficiary::class)
    <dialog class="rlcr-archive-dialog" data-record-archive-dialog role="alertdialog" aria-labelledby="rlcr-record-archive-title" aria-describedby="rlcr-record-trash-description">
        <h2 id="rlcr-record-archive-title">Delete beneficiary?</h2>
        <p id="rlcr-record-trash-description"><strong data-record-archive-name></strong> will move to Trash. You can restore the profile and its history from there.</p>
        <form method="POST" data-record-archive-form>
            @csrf
            @method('DELETE')
            <div class="rlcr-actions">
                <button type="button" class="rlcr-button rlcr-button-secondary" data-record-archive-cancel autofocus>Cancel</button>
                <button type="submit" class="rlcr-button rlcr-menu-danger">Move to Trash</button>
            </div>
        </form>
    </dialog>
@endcan
