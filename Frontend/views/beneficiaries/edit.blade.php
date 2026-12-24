{{-- Dito ina-update ang profile ng existing beneficiary habang visible pa rin ang validation feedback. --}}
<x-layouts::app :title="'Edit Beneficiary'">
    <div class="staff-page staff-page--form space-y-6">
        <div>
            <nav aria-label="Breadcrumb" class="flex flex-wrap gap-2 text-sm">
                <a class="underline" href="{{ $registryReturn ?? route('beneficiaries.index') }}">Beneficiaries</a><span aria-hidden="true">/</span>
                <a class="underline" href="{{ route('beneficiaries.show', [$beneficiary, 'return' => $registryReturn]) }}">{{ $beneficiary->full_name }}</a>
                <span aria-hidden="true">/</span><span aria-current="page">Edit</span>
            </nav>
            <h1 class="mt-3 text-3xl font-bold">Edit Beneficiary</h1>
            <p class="mt-1 text-sm text-zinc-500">
                Update profile information. Fields marked * are required.
            </p>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-800">
                <p class="font-semibold">Please check the following:</p>
                <ul class="mt-2 list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach

                <flux:select name="sex" label="Sex">
                    <flux:select.option value="">Unspecified</flux:select.option>
                    <flux:select.option value="female" :selected="old('sex', $beneficiary->sex) === 'female'">Female</flux:select.option>
                    <flux:select.option value="male" :selected="old('sex', $beneficiary->sex) === 'male'">Male</flux:select.option>
                </flux:select>
                </ul>
            </div>
        @endif

        <form method="POST" data-beneficiary-unsaved data-rlc-form="{{ auth()->id() }}" x-data="{ saving: false }"
              x-on:submit="if (saving) $event.preventDefault(); else saving = true"
              x-on:pageshow.window="saving = false"
              action="{{ route('beneficiaries.update', [$beneficiary, 'return' => $registryReturn]) }}"
              enctype="multipart/form-data"
              class="space-y-6 rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            @csrf
            @method('PUT')

            <section class="space-y-3">
                <h2 class="text-lg font-semibold">Profile photo</h2>

                @if ($beneficiary->photo_path)
                    <img src="{{ route('beneficiaries.photo', $beneficiary) }}"
                         alt="Current beneficiary photo"
                         width="80" height="80"
                         style="width:80px;height:80px;object-fit:cover;border-radius:50%;">
                @else
                    <p class="text-sm text-zinc-500">No photo uploaded yet.</p>
                @endif

                <label for="photo" class="block text-sm font-medium">
                    Upload a replacement photo
                </label>
                <input id="photo" name="photo" type="file"
                       accept="image/jpeg,image/png,image/webp"
                       aria-describedby="photo-help"
                       class="block w-full rounded-xl border border-zinc-300 p-3 text-sm dark:border-zinc-600">
                <p id="photo-help" class="text-xs text-zinc-500">
                    Leave empty to keep the current photo.
                    JPG, PNG, or WebP, maximum 10 MB.
                    Select the file again if validation fails.
                </p>
            </section>

            @php
                $fields = [
                    'beneficiary_id' => ['Beneficiary ID', 'text', 50, true],
                    'full_name' => ['Full name', 'text', 255, true],
                    'registered_at' => ['Registration date', 'date', null, true],
                    'birthdate' => ['Birthdate', 'date', null, false],
                    'guardian_name' => ['Parent / guardian name', 'text', 255, false],
                    'guardian_contact' => ['Guardian contact number', 'tel', 30, false],
                    'school' => ['School', 'text', 255, false],
                    'grade_level' => ['Grade level', 'text', 50, false],
                ];
            @endphp

            <div class="grid gap-4 md:grid-cols-2">
                @foreach ($fields as $name => $field)
                    @php
                        $savedValue = $field[1] === 'date'
                            ? $beneficiary->{$name}?->format('Y-m-d')
                            : $beneficiary->{$name};
                    @endphp

                    <div>
                        <label for="{{ $name }}" class="mb-2 block text-sm font-medium">
                            {{ $field[0] }}{{ $field[3] ? ' *' : '' }}
                        </label>
                        <input id="{{ $name }}" name="{{ $name }}"
                               type="{{ $field[1] }}"
                               value="{{ old($name, $savedValue) }}"
                               @required($field[3])
                               @if ($field[2]) maxlength="{{ $field[2] }}" @endif
                               @if ($name === 'birthdate') max="{{ now()->toDateString() }}" @endif
                               @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
                               class="w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-600 dark:bg-zinc-800">
                        @error($name) <p id="{{ $name }}-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                    </div>
                @endforeach

                <flux:select name="sex" label="Sex">
                    <flux:select.option value="">Unspecified</flux:select.option>
                    <flux:select.option value="female" :selected="old('sex', $beneficiary->sex) === 'female'">Female</flux:select.option>
                    <flux:select.option value="male" :selected="old('sex', $beneficiary->sex) === 'male'">Male</flux:select.option>
                </flux:select>

                <div class="md:col-span-2">
                    <label for="address" class="mb-2 block text-sm font-medium">
                        Address
                    </label>
                    <textarea id="address" name="address" rows="3" maxlength="1000"
                              @error('address') aria-invalid="true" aria-describedby="address-error" @enderror
                              class="w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-600 dark:bg-zinc-800">{{ old('address', $beneficiary->address) }}</textarea>
                    @error('address') <p id="address-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex flex-wrap gap-3 border-t border-zinc-200 pt-6 dark:border-zinc-700">
                <button type="submit" :disabled="saving" :aria-busy="saving"
                        class="rounded-xl bg-violet-600 px-6 py-3 text-sm font-semibold text-white hover:bg-violet-700">
                    Save Changes
                </button>
                <a href="{{ route('beneficiaries.show', [$beneficiary, 'return' => $registryReturn]) }}"
                   class="rounded-xl border border-zinc-300 px-6 py-3 text-sm dark:border-zinc-600">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</x-layouts::app>
