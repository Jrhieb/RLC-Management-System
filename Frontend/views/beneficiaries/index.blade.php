{{-- Iisang registry view ito para sa full list at assigned caseload depende sa context ng request. --}}
@php
    $isMyCaseload = $isMyCaseload ?? false;
    $registryRoute = $isMyCaseload ? 'my-caseload.index' : 'beneficiaries.index';
    $registryReturn = request()->getRequestUri();
    $gridView = ($registryFilters['view'] ?? '') === 'grid';
    $clearFilters = array_intersect_key($registryFilters, array_flip(['caseworker', 'view', 'from']));
@endphp
<x-layouts::app :title="$isMyCaseload ? 'My Caseload' : 'Beneficiary Registry'">
    @php
        $pageBeneficiaries = $beneficiaries?->getCollection() ?? collect();
        $canArchive = \Illuminate\Support\Facades\Gate::allows('viewArchived', \App\Models\Beneficiary::class);
        $canAssign = \Illuminate\Support\Facades\Gate::allows('assignCaseworker', \App\Models\Beneficiary::class);
        $archiveIds = ($canArchive ? $pageBeneficiaries : collect())
            ->filter(fn ($beneficiary) => \Illuminate\Support\Facades\Gate::allows('delete', $beneficiary))
            ->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
        $assignmentRecords = ($canAssign ? $pageBeneficiaries : collect())
            ->filter(fn ($beneficiary) => \Illuminate\Support\Facades\Gate::allows('assignCaseworker', $beneficiary))
            ->mapWithKeys(fn ($beneficiary) => [(string) $beneficiary->id => [
                'name' => $beneficiary->full_name,
                'beneficiary_id' => $beneficiary->beneficiary_id,
                'caseworker_name' => $beneficiary->caseworker?->name ?? 'Unassigned',
                'caseworker_id' => $beneficiary->caseworker_id,
            ]])->all();
        $selectableIds = $pageBeneficiaries->filter(fn ($beneficiary) => in_array((string) $beneficiary->id, $archiveIds, true)
            || array_key_exists($beneficiary->id, $assignmentRecords))
            ->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
        $selectionRecords = $pageBeneficiaries->filter(fn ($beneficiary) => in_array((string) $beneficiary->id, $selectableIds, true))
            ->mapWithKeys(fn ($beneficiary) => [(string) $beneficiary->id => [
                'name' => $beneficiary->full_name,
                'beneficiary_id' => $beneficiary->beneficiary_id,
                'caseworker_name' => $beneficiary->caseworker?->name ?? 'Unassigned',
                'caseworker_id' => $beneficiary->caseworker_id,
                'canArchive' => in_array((string) $beneficiary->id, $archiveIds, true),
                'canAssign' => array_key_exists($beneficiary->id, $assignmentRecords),
            ]])->all();
        $canSelect = $canArchive || $canAssign;
        $createParameters = $tab === 'beneficiaries' && $caseworkers->contains(fn ($account) => (string) $account->id === $caseworkerFilter)
            ? ['caseworker_id' => $caseworkerFilter] : [];
        $createUrl = \Illuminate\Support\Facades\Gate::allows('create', \App\Models\Beneficiary::class)
            ? route('beneficiaries.create', $createParameters) : null;
    @endphp
    <div class="rlc-dashboard rlc-registry rlc-registry-index" data-registry-selection x-data="{
        mode: 'list', selecting: false, selected: [], pending: [], saving: false, refreshing: false,
        @if ($createUrl)
        createDialogOpened: @js(old('beneficiary_dialog') === '1'),
        openCreateDialog(event) {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            const registry = event.currentTarget.closest('[data-registry-selection]');
            const form = registry.querySelector('[data-beneficiary-create-form]');
            const caseworker = form.elements.namedItem('caseworker_id');
            if (!this.createDialogOpened && caseworker) {
                const href = registry.querySelector('[data-registry-create]').href;
                caseworker.value = new URL(href).searchParams.get('caseworker_id') ?? '';
                form.dispatchEvent(new Event('beneficiary-form-prefilled'));
            }
            this.createDialogOpened = true;
            this.$flux.modal('registry-add-beneficiary').show();
        },
        @endif
        records: {{ \Illuminate\Support\Js::from($selectionRecords) }}, selectionLimit: 100, selectionNotice: '',
        pageIds: {{ \Illuminate\Support\Js::from($archiveIds) }},
        assignmentPageIds: {{ \Illuminate\Support\Js::from(array_map('strval', array_keys($assignmentRecords))) }},
        selectablePageIds: {{ \Illuminate\Support\Js::from($selectableIds) }},
        get allSelected() { return this.selectablePageIds.length > 0 && this.selectablePageIds.every(id => this.selected.includes(id)); },
        get partlySelected() { return this.selectablePageIds.some(id => this.selected.includes(id)) && !this.allSelected; },
        get canArchiveSelection() { return !this.refreshing && this.selected.length > 0 && this.selected.every(id => this.records[id]?.canArchive); },
        get canAssignSelection() { return !this.refreshing && this.selected.length > 0 && this.selected.every(id => this.records[id]?.canAssign); },
        selectionChanged() { this.$dispatch('registry-selection-changed'); },
        updatePage(page) {
            const retained = Object.fromEntries(this.selected.filter(id => this.records[id]).map(id => [id, this.records[id]]));
            for (const id of this.selected) {
                if (page.visibleIds?.includes(id) && retained[id] && !page.selectionRecords[id])
                    retained[id] = { ...retained[id], canArchive: false, canAssign: false };
            }
            this.records = { ...retained, ...page.selectionRecords };
            this.pageIds = page.archiveIds;
            this.assignmentPageIds = Object.keys(page.assignmentRecords);
            this.selectablePageIds = page.selectableIds;
            this.selectionChanged();
        },
        startSelection() {
            if (this.refreshing || !this.selectablePageIds.length) return;
            this.selecting = true;
            this.selectionChanged();
            this.$nextTick(() => requestAnimationFrame(() => {
                Array.from(this.$el.closest('[data-registry-selection]').querySelectorAll('[data-select-all]'))
                    .find(input => input.getClientRects().length)?.focus();
            }));
        },
        toggleSelection(id, checked) {
            if (this.refreshing || !this.selecting || !this.selectablePageIds.includes(id)) return;
            if (!checked) { this.removeSelected(id); return; }
            if (this.selected.includes(id)) return;
            if (this.selected.length >= this.selectionLimit) { this.selectionNotice = 'Select up to 100 records per bulk action.'; return; }
            this.selected = [...this.selected, id];
            this.selectionNotice = '';
            this.selectionChanged();
        },
        removeSelected(id) {
            this.selected = this.selected.filter(selectedId => selectedId !== id);
            this.selectionNotice = '';
            this.selectionChanged();
        },
        selectAll(checked = true) {
            if (this.refreshing) return;
            this.selecting = true;
            this.selectionNotice = '';
            if (checked) {
                const combined = [...new Set([...this.selected, ...this.selectablePageIds])];
                this.selected = combined.slice(0, this.selectionLimit);
                if (combined.length > this.selectionLimit) this.selectionNotice = 'Select up to 100 records per bulk action.';
            } else this.selected = this.selected.filter(id => !this.selectablePageIds.includes(id));
            this.selectionChanged();
        },
        clearSelection() { this.selected = []; this.pending = []; this.selectionNotice = ''; },
        cancelSelection(restoreFocus = true) {
            this.clearSelection(); this.selecting = false;
            this.selectionChanged();
            if (restoreFocus) this.$nextTick(() => this.$el.closest('[data-registry-selection]').querySelector('[aria-controls=rlcr-selection-menu]')?.focus());
        },
        escapeSelection(event) {
            if (!this.selecting || event.repeat || this.$el.ownerDocument.querySelector('dialog[open]')) return;
            event.preventDefault();
            event.stopPropagation();
            const filter = this.$el.querySelector('.rlcr-filter-disclosure[open]');
            if (filter) {
                filter.open = false;
                filter.querySelector('summary')?.focus();
                return;
            }
            this.$el.querySelectorAll('.rlcr-more[open]').forEach(menu => { menu.open = false; });
            this.cancelSelection();
        },
        selectRow(event, id) {
            if (event.target.closest('a, button, input, label, details') || window.getSelection()?.toString()) return;
            this.toggleSelection(id, !this.selected.includes(id));
        },
        openRowActions(event) {
            if (event.target.closest('.rlcr-menu')) return;
            const menu = event.currentTarget.querySelector('.rlcr-row-actions details');
            if (!menu) return;
            event.preventDefault();
            const point = event.type === 'contextmenu' && event.button === 2 ? { x: event.clientX, y: event.clientY } : null;
            menu.dispatchEvent(new CustomEvent('registry-open-row-menu', { detail: point }));
            menu.querySelector('summary')?.focus({ preventScroll: true });
        },
        confirmArchive(ids) { this.pending = [...ids]; this.$refs.archiveDialog.showModal(); }
    }"
         data-registry-selection-key="rlcp.registry.selection.v1.{{ auth()->id() }}"
         data-registry-selection-complete="{{ session('registry_selection_complete') ? 'true' : 'false' }}"
         x-init="mode = $el.querySelector('[name=view]')?.value === 'grid' ? 'cards' : 'list'; $dispatch('registry-selection-ready')"
         x-on:keydown.escape.window.capture="escapeSelection($event)"
         x-on:pageshow.window="saving = false; $refs.archiveDialog?.close()">
        <header class="rlcr-header">
            <div>
                <h1>{{ ! auth()->user()->isProjectDirector() ? 'Beneficiary Records' : ($tab === 'caseloads' ? 'Caseworker Assignments' : 'Beneficiary Registry') }}</h1>
                @if ($isMyCaseload)
                    <a href="{{ route('applications.assigned') }}" class="mt-4 inline-flex min-h-11 items-center gap-2 rounded-xl border border-zinc-200 bg-white px-4 py-2 text-sm font-semibold hover:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-offset-2 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:bg-zinc-800">
                        <flux:icon.folder class="size-5" aria-hidden="true" />
                        Assigned Applications
                    </a>
                @endif
            </div>
            <div class="rlcr-header-actions">
                @can('createCaseworker', \App\Models\User::class)
                    @include('beneficiaries.partials.add-caseworker-dialog')
                @endcan
                @can('create', \App\Models\Beneficiary::class)
                    <a data-registry-create x-on:click="openCreateDialog($event)" href="{{ route('beneficiaries.create', $createParameters) }}" class="rlcr-button rlcr-button-primary">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 4v16M4 12h16" /></svg>
                        Add Beneficiary
                    </a>
                @endcan
            </div>
        </header>

        @if (session('success'))
            {{-- A message with an Undo button stays in the page. --}}
        <div class="rlcr-success" role="status" @if (! session('archived_beneficiary_id')) data-rlc-toast @endif><span>{{ session('success') }}</span>
                @include('beneficiaries.partials.archive-undo', ['returnTo' => $registryReturn])
            </div>
        @endif
        @if (session('error'))
            <div role="alert" data-rlc-toast class="rlcr-bulk-error">{{ session('error') }}</div>
        @endif

        <section aria-labelledby="rlcr-directory-title">
            <h2 id="rlcr-directory-title" class="rlcr-sr-only">{{ $isMyCaseload ? 'My Caseload' : ($tab === 'caseloads' ? 'Caseworker Assignments' : 'All Beneficiaries') }}</h2>
            @include('beneficiaries.partials.registry-tabs')
                @if ($tab === 'caseloads')
                    <div class="rlcr-directory rlcr-directory-results">
                    @include('beneficiaries.partials.caseworker-caseloads')
                    </div>
                @else
                @fragment('registry-caseload')
                <div data-registry-caseload-heading>
                @if ($caseloadName !== null)
                    <div class="rlcr-caseload-heading" data-selected-caseload>
                        <div>
                            <p>Selected caseload</p>
                            <h3>{{ $caseloadName }}</h3>
                        </div>
                        <a href="{{ $caseloadBackUrl ?? route('beneficiaries.index', ['tab' => 'caseloads']) }}" class="rlcr-button rlcr-button-secondary">{{ $caseloadBackLabel ?? 'Back to Caseloads' }}</a>
                    </div>
                @endif
                </div>
                @endfragment
                <div class="rlcr-directory rlcr-directory-results">
                <div class="rlcr-filter-row">
                    <form method="GET" action="{{ route($registryRoute) }}" class="rlcr-search-form">
                        @if (isset($registryFilters['from']))
                            <input name="from" type="hidden" value="{{ $registryFilters['from'] }}">
                        @endif
                        @if (isset($registryFilters['intake_round']))
                            <input name="intake_round" type="hidden" value="{{ $registryFilters['intake_round'] }}">
                        @endif
                        <x-registry-search :value="$search" />
                        <input type="hidden" name="view" value="{{ $gridView ? 'grid' : '' }}">
                        <details class="rlcr-filter-disclosure" x-data
                                 x-on:click.outside="$el.open = false"
                                 x-on:keydown.escape="if ($el.open) { $event.stopPropagation(); $el.open = false; $refs.filters.focus(); }">
                            <summary x-ref="filters" aria-controls="rlcr-filter-options" title="Filters">
                                <flux:icon.funnel class="size-5" />
                                <span>Filters</span>
                            </summary>
                            <div id="rlcr-filter-options" class="rlcr-filter-options" data-phone-drawer>
                                <div class="rlcr-filter-heading"><h2>Filters</h2>
                                    <button type="button" aria-label="Close filters" x-on:click="$el.closest('details').open = false; $refs.filters.focus()"><flux:icon.x-mark class="size-5" /></button></div>
                                @if (! $isMyCaseload && $canAssign)
                                <div class="rlcr-choice-filter rlcr-caseworker-filter">
                                    <label for="rlcr-caseworker">Caseworker:</label>
                                    <select id="rlcr-caseworker" name="caseworker">
                                        <option value="" @selected($caseworkerFilter === '')>All Caseworkers</option>
                                        <option value="unassigned" @selected($caseworkerFilter === 'unassigned')>Unassigned</option>
                                        @foreach ($registryCaseworkers as $account)
                                            <option value="{{ $account->id }}" @selected($caseworkerFilter === (string) $account->id)>{{ $account->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                @endif
                                <div class="rlcr-choice-filter rlcr-status-filter">
                                    <label for="rlcr-status">Status:</label>
                                    <select id="rlcr-status" name="status">
                                        <option value="" @selected($status === '')>All statuses</option>
                                        <option value="active" @selected($status === 'active')>Active</option>
                                        <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                                    </select>
                                </div>
                                <p class="rlcr-sort-note">Sorted by name, A&ndash;Z</p>
                                <a data-registry-clear-filters data-registry-navigation href="{{ route($registryRoute, $clearFilters) }}">Clear filters</a>
                            </div>
                        </details>
                    </form>
                    <div class="rlcr-tools">
                        <div class="rlcr-view-switch" role="group" aria-label="Registry view">
                            <button type="button" x-bind:disabled="refreshing" x-on:click="$dispatch('registry-view-change', 'list')" :aria-pressed="(mode === 'list').toString()"
                                    :class="{ 'is-selected': mode === 'list' }" aria-pressed="{{ $gridView ? 'false' : 'true' }}" aria-label="List view" title="List view">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M8 6h13M8 12h13M8 18h13M3 6h1M3 12h1M3 18h1" /></svg>
                            </button>
                            <button type="button" x-bind:disabled="refreshing" x-on:click="$dispatch('registry-view-change', 'cards')" :aria-pressed="(mode === 'cards').toString()"
                                    :class="{ 'is-selected': mode === 'cards' }" aria-pressed="{{ $gridView ? 'true' : 'false' }}" aria-label="Grid view" title="Grid view">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5" /><rect x="14" y="3" width="7" height="7" rx="1.5" /><rect x="3" y="14" width="7" height="7" rx="1.5" /><rect x="14" y="14" width="7" height="7" rx="1.5" /></svg>
                            </button>
                        </div>
                        @if ($canSelect)
                            <x-registry-menu label="Selection options" id="rlcr-selection-menu">
                                <button type="button" data-start-selection x-show="!selecting" :disabled="refreshing || !selectablePageIds.length"
                                        aria-controls="rlcr-results" x-on:click="startSelection(); $el.closest('details').open = false">Select records</button>
                                <button type="button" x-cloak x-show="selecting" :disabled="refreshing || !selectablePageIds.length"
                                        x-on:click="selectAll(); $el.closest('details').open = false">Select all on this page</button>
                                <button type="button" data-cancel-selection x-cloak x-show="selecting"
                                        x-on:click="cancelSelection(); $el.closest('details').open = false">Cancel selection</button>
                                @if ($canArchive)
                                    <a href="{{ route('beneficiaries.archived') }}" wire:navigate
                                        x-on:click="if ($event.button === 0 && !$event.metaKey && !$event.ctrlKey && !$event.shiftKey && !$event.altKey) { cancelSelection(false); $el.closest('details').open = false; }">Trash</a>
                                @endif
                            </x-registry-menu>
                        @endif
                    </div>
                </div>

                <div class="rlcr-live-feedback" aria-live="polite" aria-atomic="true">
                    <div data-registry-loading hidden>
                        <x-rlcp-loading-skeleton />
                        <p class="rlc-still-loading" role="status">{{ __('Still loading…') }}</p>
                    </div>
                    <span data-registry-error hidden>Unable to update records. Showing previous results. <button type="button" data-registry-retry>Retry</button></span>
                </div>

                @if ($canSelect)
                    <div x-cloak x-show="selecting && mode === 'cards'">
                        <label class="rlcr-select-page">
                            <input type="checkbox" data-select-all class="rlcr-checkbox" aria-label="Select all on this page"
                                   :checked="allSelected" x-effect="$el.indeterminate = partlySelected"
                                   x-on:change="selectAll($event.target.checked)" :disabled="refreshing || !selectablePageIds.length">
                            Select all on this page
                        </label>
                    </div>
                    <span class="rlcr-sr-only" role="status" aria-live="polite" x-text="selectionNotice || (selecting ? selected.length + ' selected' : '')"></span>
                @endif

                @fragment('registry-results')
                <div id="rlcr-results" class="rlcr-results" data-registry-results data-registry-clear-url="{{ route($registryRoute, $clearFilters) }}" data-registry-page="{{ json_encode([
                    'archiveIds' => $archiveIds, 'assignmentRecords' => $assignmentRecords, 'selectableIds' => $selectableIds,
                    'visibleIds' => $pageBeneficiaries->pluck('id')->map(fn ($id) => (string) $id)->values()->all(),
                    'selectionRecords' => $selectionRecords, 'createUrl' => $createUrl,
                ]) }}">
                @if (isset($registryFilters['intake_round']))
                    <p class="rlcr-search-summary">
                        Showing beneficiaries enrolled through this intake round.
                        <flux:link :href="route('beneficiaries.index')">View all beneficiaries</flux:link>
                    </p>
                @endif
                @if ($search !== '' || $status !== '' || $caseworkerFilter !== '')
                    <p role="status" class="rlcr-sr-only">
                        {{ number_format($beneficiaries->total()) }} {{ $beneficiaries->total() === 1 ? 'result' : 'results' }}
                        @if ($search !== '') for <strong>&ldquo;{{ $search }}&rdquo;</strong> @endif
                        @if ($status !== '') &middot; {{ ucfirst($status) }} @endif
                        @if ($caseloadName !== null) &middot; {{ $caseloadName }} @endif
                    </p>
                @endif

                @if ($errors->has('beneficiary_ids') || $errors->has('beneficiary_ids.*'))
                    <div class="rlcr-bulk-error" role="alert">{{ $errors->first('beneficiary_ids') ?: $errors->first('beneficiary_ids.*') }}</div>
                @endif

                @if ($beneficiaries->count())
                    <div @class(['rlcr-table-wrap', 'rlcr-cards' => $gridView]) :class="{ 'rlcr-cards': mode === 'cards', 'is-selecting': selecting }" tabindex="0" role="region" aria-label="Beneficiary results"
                         x-on:scroll="$el.querySelectorAll('[popover]').forEach(menu => menu.hidePopover())">
                        <table class="rlcr-table">
                            <caption class="rlcr-sr-only">Beneficiaries sorted A to Z by full name, then record ID.</caption>
                            <thead>
                                <tr>
                                    @if ($canSelect)
                                        <th scope="col" class="rlcr-selection-cell" x-cloak x-show="selecting">
                                            <input type="checkbox" data-select-all class="rlcr-checkbox" aria-label="Select all on this page"
                                                   :checked="allSelected" x-effect="$el.indeterminate = partlySelected"
                                                   x-on:change="selectAll($event.target.checked)" :disabled="refreshing || !selectablePageIds.length">
                                        </th>
                                    @endif
                                    <th scope="col">Beneficiary</th>
                                    <th scope="col">Beneficiary ID</th>
                                    <th scope="col">Caseworker</th>
                                    <th scope="col">Location</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Age</th>
                                    <th scope="col" class="rlcr-actions-heading">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($beneficiaries as $beneficiary)
                                    @php($rowIsSelected = "selecting && selected.includes('{$beneficiary->id}')")
                                    <tr data-registry-record-row :class="{ 'is-selected': {{ $rowIsSelected }} }"
                                        x-on:click="selectRow($event, '{{ $beneficiary->id }}')"
                                        x-on:contextmenu="openRowActions($event)"
                                        x-on:keydown.shift.f10="openRowActions($event)">
                                        @if ($canSelect)
                                        <td class="rlcr-selection-cell" x-cloak x-show="selecting">
                                            @if (in_array((string) $beneficiary->id, $selectableIds, true))
                                                <input class="rlcr-checkbox" type="checkbox" value="{{ $beneficiary->id }}" :checked="selected.includes('{{ $beneficiary->id }}')"
                                                       x-on:change="toggleSelection('{{ $beneficiary->id }}', $event.target.checked); $event.target.checked = selected.includes('{{ $beneficiary->id }}')"
                                                       :disabled="!selecting || refreshing" aria-label="{{ 'Select '.$beneficiary->full_name }}">
                                            @endif
                                        </td>
                                        @endif
                                        <td class="rlcr-person-cell">
                                            <x-registry-beneficiary-person :beneficiary="$beneficiary" :registry-return="$registryReturn" :link-avatar="true" />
                                        </td>
                                        <td data-label="Beneficiary ID"><span class="rlcr-id">{{ $beneficiary->beneficiary_id }}</span></td>
                                        <td data-label="Caseworker" class="rlcr-caseworker-cell">
                                            @if ($beneficiary->caseworker)
                                                <div class="rlcr-person">
                                                    <span class="rlcr-avatar rlcr-caseworker-avatar" aria-hidden="true">{{ $beneficiary->caseworker->initials() }}</span>
                                                    <span class="rlcr-caseworker-name">{{ $beneficiary->caseworker->name }}</span>
                                                </div>
                                            @else
                                                <span class="rlcr-unassigned">Unassigned</span>
                                            @endif
                                        </td>
                                        <td data-label="Location"><span class="rlcr-location">{{ filled($beneficiary->address) ? $beneficiary->address : 'Not recorded' }}</span></td>
                                        <td data-label="Status"><x-registry-beneficiary-status :status="$beneficiary->status" /></td>
                                        <td data-label="Age">{{ $beneficiary->birthdate?->age ?? 'Not recorded' }}</td>
                                        <td class="rlcr-row-actions">
                                            <x-registry-menu :label="'Actions for '.$beneficiary->full_name" :id="'rlcr-actions-'.$beneficiary->id">
                                                @if ($canSelect)
                                                    @if ($canAssign)
                                                        <button type="button" data-assignment-bulk x-cloak x-show="({{ $rowIsSelected }}) && canAssignSelection"
                                                            aria-haspopup="dialog" aria-controls="rlcr-assignment-dialog" :disabled="!canAssignSelection"
                                                            x-on:click="const opener = $el.closest('details').querySelector('summary'); $el.closest('details').open = false; $dispatch('open-caseworker-assignment', { ids: [...selected], opener })"><x-rlcp-icon name="users" /> Assign Caseworker</button>
                                                    @endif
                                                    @if ($canArchive)
                                                        <button type="button" data-archive-bulk class="rlcr-menu-danger" x-cloak x-show="({{ $rowIsSelected }}) && canArchiveSelection"
                                                            aria-haspopup="dialog" :disabled="!canArchiveSelection"
                                                            x-on:click="$el.closest('details').open = false; confirmArchive(selected)"><x-rlcp-icon name="archive" /> Move to Trash</button>
                                                    @endif
                                                    <p class="px-2 py-1 text-xs" x-cloak x-show="({{ $rowIsSelected }}) && !canAssignSelection && !canArchiveSelection">No bulk actions available.</p>
                                                @endif
                                                @can('view', $beneficiary)
                                                    <a x-show="! ({{ $rowIsSelected }})" data-registry-preview
                                                       data-registry-record-link href="{{ route('beneficiaries.show', [$beneficiary, 'return' => $registryReturn]) }}"><x-rlcp-icon name="document" /> View details</a>
                                                @endcan
                                                @can('update', $beneficiary)
                                                    <a x-show="! ({{ $rowIsSelected }})" data-registry-record-link href="{{ route('beneficiaries.edit', [$beneficiary, 'return' => $registryReturn]) }}"><x-rlcp-icon name="pencil" /> Edit profile</a>
                                                @endcan
                                                @can('assignCaseworker', $beneficiary)
                                                    <button type="button" data-assignment-row x-show="! ({{ $rowIsSelected }})" aria-haspopup="dialog" aria-controls="rlcr-assignment-dialog"
                                                            x-on:click="$el.closest('details').open = false; $dispatch('open-caseworker-assignment', { ids: ['{{ $beneficiary->id }}'], opener: $el.closest('details').querySelector('summary') })"><x-rlcp-icon name="users" /> Assign caseworker</button>
                                                @endcan
                                                @can('delete', $beneficiary)
                                                    <hr x-show="! ({{ $rowIsSelected }})">
                                                    <button type="button" class="rlcr-menu-danger" x-show="! ({{ $rowIsSelected }})" data-registry-archive="{{ route('beneficiaries.destroy', [$beneficiary, 'return' => $registryReturn]) }}"
                                                            data-registry-record-name="{{ $beneficiary->full_name }}"><x-rlcp-icon name="archive" /> Delete beneficiary</button>
                                                @endcan
                                            </x-registry-menu>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <footer class="rlcr-pagination">
                        <p>Showing {{ $beneficiaries->firstItem() }}&ndash;{{ $beneficiaries->lastItem() }} of {{ number_format($beneficiaries->total()) }} beneficiaries</p>
                        @if (! $beneficiaries->hasMorePages())
                            <span class="rlcr-end-of-results">End of results</span>
                        @endif
                        @if ($beneficiaries->hasPages())
                            {{ $beneficiaries->onEachSide(1)->links('beneficiaries.partials.registry-pagination') }}
                        @endif
                    </footer>
                @else
                    <div class="rlcr-empty">
                        <span class="rlcr-empty-icon"><x-rlcp-icon name="users" /></span>
                        <h3>{{ $isMyCaseload && $search === '' && $status === '' && $beneficiaries->total() === 0 ? 'No assigned beneficiaries yet.' : 'No beneficiaries found' }}</h3>
                        @if ($beneficiaries->total() > 0)
                            <p>There are no beneficiaries on this page.</p>
                            <a data-registry-navigation href="{{ route($registryRoute, $registryFilters) }}" class="rlcr-button rlcr-button-secondary">Return to first page</a>
                        @elseif ($search !== '' || $status !== '')
                            <p>{{ $isMyCaseload ? 'Try another name, beneficiary ID, or status.' : 'Try another name, beneficiary ID, caseworker, or status.' }}</p>
                            <a data-registry-navigation href="{{ route($registryRoute, $clearFilters) }}" class="rlcr-button rlcr-button-secondary">Clear filters</a>
                        @elseif ($isMyCaseload)
                            <p>A Director can assign beneficiaries to your caseload.</p>
                        @elseif (! $isMyCaseload && $caseloadName !== null)
                            <p>{{ $caseworkerFilter === 'unassigned' ? 'There are no unassigned beneficiaries.' : 'No non-archived beneficiaries are assigned to '.$caseloadName.'.' }}</p>
                            <a href="{{ route('beneficiaries.index', ['tab' => 'caseloads']) }}" class="rlcr-button rlcr-button-secondary">Back to Caseloads</a>
                        @else
                            @can('create', \App\Models\Beneficiary::class)
                                <p>Register an approved beneficiary to get started.</p>
                                <a href="{{ $createUrl }}" x-on:click="openCreateDialog($event)" class="rlcr-button rlcr-button-primary">Add Beneficiary</a>
                            @else
                                <p>A Director can assign beneficiaries to your caseload.</p>
                            @endcan
                        @endif
                    </div>
                @endif
                </div>
                @endfragment
                </div>
                @endif
        </section>

        @include('beneficiaries.partials.record-dialogs')

        @if ($tab === 'beneficiaries')
        @can('assignCaseworker', \App\Models\Beneficiary::class)
            @include('beneficiaries.partials.assign-caseworker-dialog')
        @endcan

        @can('viewArchived', \App\Models\Beneficiary::class)
            <dialog x-ref="archiveDialog" class="rlcr-archive-dialog" role="alertdialog" aria-labelledby="rlcr-archive-title" aria-describedby="rlcr-bulk-trash-description"
                    x-on:cancel="if (saving) $event.preventDefault()">
                <h2 id="rlcr-archive-title">Delete selected beneficiaries?</h2>
                <p id="rlcr-bulk-trash-description"><strong x-text="pending.length"></strong> selected. Their profiles and history will be kept in Trash, where you can restore them.</p>
                <form method="POST" action="{{ route('beneficiaries.bulk-archive') }}"
                      x-on:submit="if (saving) { $event.preventDefault(); } else { saving = true; }">
                    @csrf
                    <template x-for="id in pending" :key="id"><input type="hidden" name="beneficiary_ids[]" :value="id"></template>
                    <div class="rlcr-actions">
                        <button type="button" class="rlcr-button rlcr-button-secondary" :disabled="saving" x-on:click="$refs.archiveDialog.close()">Cancel</button>
                        <button type="submit" class="rlcr-button rlcr-button-primary" :disabled="saving || !pending.length" :aria-busy="saving">
                            <span x-cloak x-show="saving" class="rlcr-saving-spinner" aria-hidden="true"></span>
                            <span x-text="saving ? 'Moving to Trash...' : 'Move to Trash'"></span>
                        </button>
                    </div>
                    <p role="status" x-cloak x-show="saving">Saving changes. Please wait...</p>
                </form>
            </dialog>
        @endcan
        @endif

        @if ($createUrl)
            <flux:modal name="registry-add-beneficiary" class="w-full max-w-4xl" :dismissible="false" aria-labelledby="registry-add-beneficiary-title">
                <div class="space-y-6">
                    <div>
                        <flux:heading id="registry-add-beneficiary-title" size="lg">Add Beneficiary</flux:heading>
                        <flux:text class="mt-1">Register an RLCP-approved beneficiary. Fields marked * are required.</flux:text>
                    </div>
                    @include('beneficiaries.partials.create-form', [
                        'inCreateModal' => true,
                        'application' => null,
                        'selectedCaseworkerId' => $createParameters['caseworker_id'] ?? null,
                        'preselectionUnavailable' => false,
                    ])
                </div>
            </flux:modal>

            @if (old('beneficiary_dialog') === '1')
                <div data-reopen-beneficiary-create x-init="$nextTick(() => $flux.modal('registry-add-beneficiary').show())"></div>
            @endif
        @endif
    </div>
</x-layouts::app>
