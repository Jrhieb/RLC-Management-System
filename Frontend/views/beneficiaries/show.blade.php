{{-- Pinagdurugtong dito ang profile at history para masundan ng staff ang case sa iisang record. --}}
<x-layouts::app :title="$beneficiary->full_name">
    @fragment('beneficiary-record')
    <div data-beneficiary-record @class(['mx-auto w-full print:p-0', 'grid content-start gap-6' => $inDrawer, 'max-w-6xl space-y-6 p-4 md:p-8' => ! $inDrawer])>
        @unless ($inDrawer)
        <nav aria-label="Breadcrumb" class="flex flex-wrap gap-2 text-sm print:hidden">
            <a class="font-medium text-red-700 underline underline-offset-4 dark:text-red-300" href="{{ $registryReturn ?? route('beneficiaries.index') }}">Beneficiaries</a>
            <span aria-hidden="true">/</span><span aria-current="page">{{ $beneficiary->full_name }}</span>
        </nav>
        @endunless

        @if (session('success'))
            <div role="status" data-rlc-toast class="rounded-xl border border-green-200 bg-green-50 p-4 text-sm text-green-800">
                {{ session('success') }}
            </div>
        @endif

        @if (session()->has('nfc_card_uid'))
            <section aria-labelledby="card-attendance-title" class="rounded-2xl border border-violet-200 bg-violet-50 p-5 dark:border-violet-900 dark:bg-violet-950">
                <h2 id="card-attendance-title" class="text-lg font-semibold">Record attendance</h2>
                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Card scanned for {{ $beneficiary->full_name }}. Record today's attendance below.</p>
                @if ($cardAttendanceActivities->isEmpty())
                    <p class="mt-4 text-sm font-medium">No activities are scheduled for today.</p>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach ($cardAttendanceActivities as $activity)
                            <li>
                                <form method="POST" action="{{ route('activities.attendance.nfc', $activity) }}" class="flex flex-wrap items-center justify-between gap-3">
                                    @csrf
                                    <input type="hidden" name="nfc_uid" value="{{ $beneficiary->nfc_uid }}">
                                    <input type="hidden" name="scan_method" value="phone">
                                    <span class="font-medium">{{ $activity->title }}</span>
                                    <button type="submit" class="rounded-xl bg-violet-600 px-5 py-3 text-sm font-semibold text-white hover:bg-violet-700">Record attendance</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        <section @class(['rlcr-drawer-profile' => $inDrawer, 'rounded-3xl border border-zinc-200 bg-gradient-to-b from-rose-100 via-white to-white p-5 shadow-sm sm:p-7 dark:border-zinc-700 dark:from-rose-950 dark:via-zinc-900 dark:to-zinc-900' => ! $inDrawer]) aria-labelledby="beneficiary-name">
            <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
                @if ($beneficiary->photo_path)
                    <img src="{{ route('beneficiaries.photo', $beneficiary) }}" alt="Profile photo of {{ $beneficiary->full_name }}"
                         class="aspect-[4/5] w-28 shrink-0 rounded-2xl border-2 border-white bg-zinc-100 object-cover shadow-sm sm:w-36 dark:border-zinc-700">
                @else
                    <div aria-hidden="true" class="grid aspect-[4/5] w-28 shrink-0 place-items-center rounded-2xl border-2 border-white bg-rose-100 text-4xl font-semibold text-red-800 sm:w-36 dark:border-zinc-700 dark:bg-rose-950 dark:text-rose-200">
                        {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($beneficiary->full_name, 0, 1)) }}
                    </div>
                @endif

                <div class="min-w-0 space-y-3">
                    <div>
                        <h1 id="beneficiary-name" class="break-words text-3xl font-bold tracking-tight sm:text-4xl">{{ $beneficiary->full_name }}</h1>
                        <p class="mt-1 text-zinc-600 dark:text-zinc-300">Program Beneficiary</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <x-registry-beneficiary-status :status="$beneficiary->status" />
                        <span class="rounded-full bg-zinc-100 px-3 py-1 dark:bg-zinc-800">ID: {{ $beneficiary->beneficiary_id }}</span>
                        @if ($beneficiary->birthdate)
                            <span class="rounded-full bg-zinc-100 px-3 py-1 dark:bg-zinc-800">{{ $beneficiary->birthdate->age }} yrs</span>
                        @endif
                    </div>
                    @if ($beneficiary->address)
                        <p class="flex items-start gap-2 break-words text-sm text-zinc-600 dark:text-zinc-300">
                            <flux:icon.map-pin variant="micro" class="mt-0.5 shrink-0" />
                            <span class="min-w-0 break-words">{{ $beneficiary->address }}</span>
                        </p>
                    @endif
                </div>
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-2 print:hidden">
                @if (\Illuminate\Support\Facades\Gate::allows('viewArchived', \App\Models\Beneficiary::class) || ($beneficiary->status === 'active' && \Illuminate\Support\Facades\Gate::allows('update', $beneficiary)))
                    <flux:dropdown>
                        <flux:button type="button" icon="ellipsis-horizontal" icon:trailing="chevron-down">More</flux:button>
                        <flux:menu>
                            @can('viewArchived', \App\Models\Beneficiary::class)
                                <flux:menu.item :href="route('beneficiaries.archived')" icon="archive-box">View Trash</flux:menu.item>
                            @endcan
                            @can('update', $beneficiary)
                                @if ($beneficiary->status === 'active')
                                    <flux:menu.item as="button" type="button" icon="plus" aria-haspopup="dialog"
                                        onclick="document.getElementById('assistance-release-dialog').showModal()">Record Assistance Release</flux:menu.item>
                                @endif
                            @endcan
                            @can('delete', $beneficiary)
                                <flux:menu.separator />
                                <flux:menu.item as="button" type="button" variant="danger" icon="archive-box" aria-haspopup="dialog"
                                    onclick="document.getElementById('profile-archive-dialog').showModal()">Delete beneficiary</flux:menu.item>
                            @endcan
                        </flux:menu>
                    </flux:dropdown>
                @endif
                <flux:button type="button" icon="printer" onclick="window.print()">Print / PDF</flux:button>
                @can('update', $beneficiary)
                    <flux:button :href="route('beneficiaries.edit', [$beneficiary, 'return' => $registryReturn])"
                                 variant="primary" color="red" icon="pencil-square">Edit Profile</flux:button>
                @endcan
            </div>
        </section>

        @can('delete', $beneficiary)
            <dialog id="profile-archive-dialog" class="rlcr-archive-dialog rlcr-profile-archive" role="alertdialog" aria-labelledby="profile-archive-title" aria-describedby="profile-trash-description" x-data="{ saving: false }">
    <h2 id="profile-archive-title" class="text-lg font-semibold">Delete beneficiary?</h2>
    <p class="my-3" id="profile-trash-description">{{ $beneficiary->full_name }} will move to Trash. You can restore the profile and its history from there.</p>
    <form method="POST" action="{{ route('beneficiaries.destroy', [$beneficiary, 'return' => $registryReturn]) }}"
          x-on:submit="if (saving) $event.preventDefault(); else saving = true">
                @csrf
                @method('DELETE')

                <button type="button" class="rounded-xl border border-zinc-300 px-5 py-3 text-sm" onclick="this.closest('dialog').close()" autofocus>Cancel</button>
                <button type="submit" :disabled="saving"
                        class="rounded-xl bg-red-600 px-5 py-3 text-sm font-semibold text-white hover:bg-red-700">
                    Move to Trash
                </button>
            </form>
</dialog>
        @endcan

        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Program summary">
            @foreach ([
                ['clock', 'Years in program', $beneficiary->registered_at ? trans_choice(':count year|:count years', $beneficiary->registered_at->age) : 'Not recorded'],
                ['calendar-days', 'Date registered', $beneficiary->registered_at?->format('M j, Y') ?? 'Not recorded'],
                ['check-circle', 'Program status', ucfirst($beneficiary->status)],
                ['clipboard-document-check', 'Attendance check-ins', number_format($attendances->total())],
            ] as [$icon, $label, $value])
                <div class="flex items-center gap-3 rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-rose-100 text-red-700 dark:bg-rose-950 dark:text-rose-200">
                        <flux:icon :name="$icon" />
                    </span>
                    <div class="min-w-0">
                        <dt class="text-sm text-zinc-600 dark:text-zinc-300">{{ $label }}</dt>
                        <dd class="break-words font-semibold tabular-nums">{{ $value }}</dd>
                    </div>
                </div>
            @endforeach
        </dl>

        <nav aria-label="Beneficiary record sections" class="rlcr-detail-tabs print:hidden">
            @foreach (['profile' => ['Profile', 'user'], 'attendance' => ['Attendance', 'calendar-days'], 'assistance' => ['Assistance', 'heart']] as $key => [$label, $icon])
                <a class="inline-flex items-center gap-2" href="{{ route('beneficiaries.show', [$beneficiary, 'tab' => $key, 'return' => $registryReturn]) }}"
                   @if ($detailsTab === $key) aria-current="page" @endif><flux:icon :name="$icon" variant="micro" />{{ $label }}</a>
            @endforeach
        </nav>

        @if ($detailsTab === 'profile')
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 print:hidden" aria-label="Activity overview">
                <a href="{{ route('beneficiaries.show', [$beneficiary, 'tab' => 'attendance', 'return' => $registryReturn]) }}"
                   class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm hover:border-rose-400 dark:border-zinc-700 dark:bg-zinc-900">
                    <span class="block text-sm font-semibold">Attendance</span>
                    <span class="block text-3xl font-bold tabular-nums">{{ number_format($attendances->total()) }}</span>
                    <span class="text-sm text-zinc-600 dark:text-zinc-300">Recorded check-ins</span>
                </a>
                <a href="{{ route('beneficiaries.show', [$beneficiary, 'tab' => 'assistance', 'return' => $registryReturn]) }}"
                   class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm hover:border-rose-400 dark:border-zinc-700 dark:bg-zinc-900">
                    <span class="block text-sm font-semibold">Assistance</span>
                    <span class="block text-3xl font-bold tabular-nums">{{ number_format($assistanceTransactions->total()) }}</span>
                    <span class="text-sm text-zinc-600 dark:text-zinc-300">Recorded releases</span>
                </a>
            </div>
        @endif
        <div class="grid gap-6 lg:grid-cols-2" @if ($detailsTab !== 'profile') hidden @endif>
            <section class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <h2 class="mb-5 text-lg font-semibold">Personal information</h2>

                <dl class="space-y-4">
                    <div>
                        <dt class="text-sm text-zinc-500">Registration date</dt>
                        <dd class="mt-1 font-medium">
                            {{ $beneficiary->registered_at?->format('M j, Y') ?? 'Not recorded' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm text-zinc-500">Birthdate</dt>
                        <dd class="mt-1 font-medium">
                            {{ $beneficiary->birthdate?->format('M j, Y') ?? 'Not recorded' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm text-zinc-500">Age</dt>
                        <dd class="mt-1 font-medium">
                            {{ $beneficiary->birthdate ? $beneficiary->birthdate->age . ' years old' : 'Not recorded' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm text-zinc-500">Address</dt>
                        <dd class="mt-1 whitespace-pre-line break-words font-medium">{{ $beneficiary->address ?: 'Not recorded' }}</dd>
                    </div>
                </dl>
            </section>

            <div class="space-y-6">
                <section class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h2 class="mb-5 text-lg font-semibold">Parent or guardian</h2>

                    <dl class="space-y-4">
                        <div>
                            <dt class="text-sm text-zinc-500">Name</dt>
                            <dd class="mt-1 break-words font-medium">
                                {{ $beneficiary->guardian_name ?: 'Not recorded' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-sm text-zinc-500">Contact number</dt>
                            <dd class="mt-1 font-medium">
                                {{ $beneficiary->guardian_contact ?: 'Not recorded' }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h2 class="mb-5 text-lg font-semibold">Education</h2>

                    <dl class="space-y-4">
                        <div>
                            <dt class="text-sm text-zinc-500">School</dt>
                            <dd class="mt-1 break-words font-medium">
                                {{ $beneficiary->school ?: 'Not recorded' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-sm text-zinc-500">Grade level</dt>
                            <dd class="mt-1 font-medium">
                                {{ $beneficiary->grade_level ?: 'Not recorded' }}
                            </dd>
                        </div>
                    </dl>
                </section>
            </div>
        </div>
        <section class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900" @if ($detailsTab !== 'attendance') hidden @endif>
            <h2 class="text-lg font-semibold">Attendance History</h2>
            <p class="mt-1 text-sm text-zinc-500">
                Activities attended by this beneficiary ({{ $attendances->total() }}).
            </p>

            <div class="mt-5 space-y-3">
                @forelse ($attendances as $attendance)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                        <div>
                            <a href="{{ route('activities.show', $attendance->activity) }}"
                               class="font-semibold text-violet-600 hover:underline dark:text-violet-400">
                                {{ $attendance->activity->title }}
                            </a>
                            <p class="text-sm text-zinc-500">
                                {{ ucwords(str_replace('_', ' ', $attendance->activity->development_area)) }}
                                · Activity date: {{ $attendance->activity->activity_date->format('M j, Y') }}
                            </p>
                        </div>
                        <div class="text-sm text-zinc-500">
                            <p>Checked in: {{ $attendance->checked_in_at->timezone('Asia/Manila')->format('M j, Y, g:i A') }} PHT</p>
                            <p>Via {{ match ($attendance->source) { 'nfc' => 'NFC', 'nfc_test' => 'Test UID', default => ucfirst($attendance->source) } }}</p>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-zinc-500">No attendance recorded yet.</p>
                @endforelse
            </div>

            <div class="mt-5">{{ $attendances->links() }}</div>
        </section>
        <section class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900" @if ($detailsTab !== 'assistance') hidden @endif>
            <h2 class="text-lg font-semibold">Assistance History</h2>
            <p class="mt-1 text-sm text-zinc-500">
                Recorded releases for this beneficiary ({{ $assistanceTransactions->total() }}).
            </p>

            <div class="mt-5 space-y-3">
                @forelse ($assistanceTransactions as $transaction)
                    <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="font-semibold">{{ $transaction->item_name }}</p>
                                <p class="text-sm text-zinc-500">
                                    {{ ucfirst($transaction->category) }}
                                    · Quantity: {{ $transaction->quantity }}
                                </p>
                            </div>
                            <p class="text-sm text-zinc-500">
                                {{ $transaction->released_at->timezone('Asia/Manila')->format('M j, Y, g:i A') }} PHT
                            </p>
                        </div>

                        @if ($transaction->notes)
                            <p class="mt-3 whitespace-pre-line text-sm">{{ $transaction->notes }}</p>
                        @endif

                        <p class="mt-3 text-xs text-zinc-500">
                            Recorded by {{ $transaction->recorder?->name ?? 'Former staff member' }}
                        </p>
                    </div>
                @empty
                    <p class="text-sm text-zinc-500">No assistance releases recorded yet.</p>
                @endforelse
            </div>

            <div class="mt-5">{{ $assistanceTransactions->links() }}</div>
        </section>
        {{-- rlc-beneficiary-nfc --}}
        @can('update', $beneficiary)
            <section data-nfc-registration
                     @if ($detailsTab !== 'profile') hidden @endif
                     data-config="{{ json_encode(['url' => route('beneficiaries.nfc.update', $beneficiary), 'nfcUid' => $beneficiary->nfc_uid, 'cardUrl' => $beneficiary->nfc_uid ? route('nfc.card', $beneficiary->nfc_uid) : null]) }}"
                     class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <h2 class="text-lg font-semibold">NFC Card</h2>
                <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                    Register an NFC card for this beneficiary.
                </p>

                <p class="mt-4 text-sm">
                    Current UID:
                    <span data-nfc-linked-uid class="break-all font-mono font-semibold">{{ $beneficiary->nfc_uid ?? 'No card linked' }}</span>
                </p>

                @error('nfc_uid')
                    <p role="alert" class="mt-3 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror

                <button type="button" data-nfc-open disabled
                        class="mt-5 rounded-xl bg-violet-600 px-5 py-3 text-sm font-semibold text-white hover:bg-violet-700 disabled:opacity-50">
                    Register NFC Card
                </button>

                <button type="button" data-nfc-write-link @if (! $beneficiary->nfc_uid) hidden @endif
                        class="mt-4 rounded-xl border border-violet-300 px-5 py-3 text-sm font-semibold text-violet-700 hover:bg-violet-50 dark:border-violet-700 dark:text-violet-300 dark:hover:bg-violet-950">
                    Write profile link to card
                </button>
                <p data-nfc-write-status role="status" class="mt-2 text-sm text-zinc-600 dark:text-zinc-400"></p>
                <div data-nfc-unlink class="mt-4" @if (! $beneficiary->nfc_uid) hidden @endif>
                    <button type="button" aria-haspopup="dialog" aria-controls="nfc-unlink-dialog"
                            onclick="document.getElementById('nfc-unlink-dialog').showModal()"
                            class="rounded-xl border border-red-300 px-5 py-3 text-sm font-semibold text-red-600 hover:bg-red-50 dark:border-red-700 dark:text-red-400 dark:hover:bg-red-950">
                        Unlink Card
                    </button>
                    <dialog id="nfc-unlink-dialog" class="rlcr-archive-dialog rlcr-profile-archive"
                            aria-labelledby="nfc-unlink-title" aria-describedby="nfc-unlink-description" x-data="{ saving: false }">
                        <h2 id="nfc-unlink-title" class="text-lg font-semibold">Are you sure you want to unlink this card?</h2>
                        <p id="nfc-unlink-description" class="my-3">This card will no longer work for this beneficiary’s attendance check-in. Previous attendance records will stay in place.</p>
                        <form method="POST" action="{{ route('beneficiaries.nfc.destroy', $beneficiary) }}"
                              class="flex flex-wrap justify-end gap-2"
                              x-on:submit="if (saving) $event.preventDefault(); else saving = true">
                            @csrf
                            @method('DELETE')

                            <button type="button" class="rounded-xl border border-zinc-300 px-5 py-3 text-sm"
                                    onclick="this.closest('dialog').close()" autofocus>Cancel</button>
                            <button type="submit" :disabled="saving"
                                    class="rounded-xl bg-red-600 px-5 py-3 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-60">
                                Unlink card
                            </button>
                        </form>
                    </dialog>
                </div>
                @include('beneficiaries.partials.nfc-registration-dialog', [
                    'nfcUrl' => route('beneficiaries.nfc.update', $beneficiary),
                    'nfcName' => $beneficiary->full_name,
                    'nfcPending' => false,
                ])
            </section>
        @endcan

        {{-- rlc-assistance-modal --}}
        @can('update', $beneficiary)
            @if ($beneficiary->status === 'active')
                <dialog id="assistance-release-dialog"
                        aria-labelledby="assistance-dialog-title"
                        x-data
                        @if ($errors->hasAny(['category', 'item_name', 'quantity', 'released_at', 'notes', 'submission_token']))
                            x-init="$el.showModal()"
                        @endif
                        class="m-auto max-h-[90vh] w-[calc(100%-2rem)] max-w-2xl overflow-y-auto rounded-2xl border border-zinc-200 bg-white p-6 text-zinc-900 shadow-xl backdrop:bg-black/60 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
                    <div class="mb-5 flex items-start justify-between gap-4">
                        <div>
                            <h2 id="assistance-dialog-title" class="text-xl font-bold">Record Assistance Release</h2>
                            <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                                {{ $beneficiary->full_name }} ({{ $beneficiary->beneficiary_id }})
                            </p>
                        </div>
                        <button type="button" aria-label="Close assistance form"
                                onclick="this.closest('dialog').close()"
                                class="rounded-lg px-3 py-2 text-xl hover:bg-zinc-100 dark:hover:bg-zinc-800">
                            &times;
                        </button>
                    </div>

                    @if ($errors->hasAny(['category', 'item_name', 'quantity', 'released_at', 'notes', 'submission_token']))
                        <div role="alert" class="mb-5 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-800">
                            <p class="font-semibold">Please check the following:</p>
                            <ul class="mt-2 list-inside list-disc">
                                @foreach (['category', 'item_name', 'quantity', 'released_at', 'notes', 'submission_token'] as $field)
                                    @foreach ($errors->get($field) as $message)
                                        <li>{{ $message }}</li>
                                    @endforeach
                                @endforeach
                            </ul>
                        </div>
                    @endif
<form x-data="{ submitting: false }"
      @submit="if (submitting) { $event.preventDefault(); } else { submitting = true; }" method="POST"
              action="{{ route('beneficiaries.assistance.store', $beneficiary) }}"
              class="space-y-5 rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
            @csrf
            <input type="hidden" name="submission_token"
                   value="{{ old('submission_token', (string) \Illuminate\Support\Str::uuid()) }}">

            <div>
                <label for="category" class="mb-2 block text-sm font-medium">Category *</label>
                <select id="category" name="category" required
                        class="w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-600 dark:bg-zinc-800">
                    <option value="">Select category</option>
                    <option value="education" @selected(old('category') === 'education')>Education</option>
                    <option value="healthcare" @selected(old('category') === 'healthcare')>Healthcare</option>
                    <option value="gifts" @selected(old('category') === 'gifts')>Gifts</option>
                    <option value="other" @selected(old('category'  ) === 'other')>Other</option>
                </select>
            </div>

            <div>
                <label for="item_name" class="mb-2 block text-sm font-medium">Assistance or item name *</label>
                <input id="item_name" name="item_name" type="text" required maxlength="255"
                       value="{{ old('item_name') }}" placeholder="e.g. School supplies"
                       class="w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-600 dark:bg-zinc-800">
            </div>

            <div class="grid gap-5 md:grid-cols-2">
                <div>
                    <label for="quantity" class="mb-2 block text-sm font-medium">Quantity *</label>
                    <input id="quantity" name="quantity" type="number" required min="1" max="100000"
                           value="{{ old('quantity', 1) }}"
                           class="w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-600 dark:bg-zinc-800">
                </div>
                <div>
                    <label for="released_at" class="mb-2 block text-sm font-medium">Release date and time (PHT) *</label>
                    <input id="released_at" name="released_at" type="datetime-local" required
                           value="{{ old('released_at', \Illuminate\Support\Carbon::now('Asia/Manila')->format('Y-m-d\TH:i')) }}"
                           class="w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-600 dark:bg-zinc-800">
                </div>
            </div>

            <div>
                <label for="notes" class="mb-2 block text-sm font-medium">Notes</label>
                <textarea id="notes" name="notes" rows="4" maxlength="5000"
                          class="w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-600 dark:bg-zinc-800">{{ old('notes') }}</textarea>
            </div>

            <div class="flex flex-wrap gap-3 border-t border-zinc-200 pt-5 dark:border-zinc-700">
                <button type="submit" :disabled="submitting" :aria-busy="submitting"
        class="inline-flex items-center justify-center gap-2 rounded-xl bg-violet-600 px-6 py-3 text-sm font-semibold text-white hover:bg-violet-700 disabled:cursor-wait disabled:opacity-60">
    <svg x-show="submitting" style="display:none;" class="size-5 animate-spin"
         viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" class="opacity-25" />
        <path fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
    </svg>
    <span x-text="submitting ? 'Saving...' : 'Record Release'">Record Release</span>
</button>
                <button type="button" onclick="this.closest('dialog').close()"
        class="rounded-xl border border-zinc-300 px-6 py-3 text-sm dark:border-zinc-600">
    Cancel
</button>
            </div>
        {{-- rlc-assistance-saving-animation --}}
<div x-show="submitting" style="display:none;"
     class="fixed inset-0 z-50 flex items-center justify-center bg-black/60">
    <div role="status" aria-live="polite"
         class="rounded-2xl bg-white p-8 text-center shadow-xl dark:bg-zinc-800">
        <svg class="mx-auto mb-4 size-12 animate-spin text-violet-600"
             viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" class="opacity-25" />
            <path fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
        </svg>
        <p class="text-lg font-semibold">Saving release...</p>
        <p class="mt-2 text-sm text-zinc-500">Please wait.</p>
    </div>
</div>
</form>
                </dialog>
            @endif
        @endcan
    </div>
    @endfragment
</x-layouts::app>
