@php($compact ??= false)
@if ($errors->any())
    <div role="alert" class="rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-800">
        <p class="font-semibold">Please check the following:</p>
        <ul class="mt-2 list-inside list-disc">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form data-rlc-form="{{ auth()->id() }}" method="POST" action="{{ route('activities.store') }}"
      class="{{ $compact ? 'grid grid-cols-2 gap-3' : ($inModal ? 'space-y-4' : 'space-y-5 rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900') }}">
    @csrf
    @if ($inModal)
        <input type="hidden" name="_activity_modal" value="1">
    @endif

    <div @class(['col-span-2' => $compact])>
        <label for="title" class="mb-2 block text-sm font-medium">Activity title *</label>
        <input id="title" name="title" type="text" required maxlength="255"
               value="{{ old('title') }}"
               class="w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-600 dark:bg-zinc-800">
    </div>

    <div class="{{ $compact ? 'contents' : 'grid gap-5 md:grid-cols-2' }}">
        <div>
            <label for="activity_date" class="mb-2 block text-sm font-medium">Date *</label>
            <input id="activity_date" name="activity_date" type="date" required
                   value="{{ old('activity_date') }}"
                   class="w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-600 dark:bg-zinc-800">
        </div>

        <div>
            <label for="start_time" class="mb-2 block text-sm font-medium">Start time</label>
            <input id="start_time" name="start_time" type="time"
                   value="{{ old('start_time') }}"
                   class="w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-600 dark:bg-zinc-800">
        </div>
    </div>

    <div>
        <label for="development_area" class="mb-2 block text-sm font-medium">
            Development area *
        </label>
        <select id="development_area" name="development_area" required
                class="w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-600 dark:bg-zinc-800">
            <option value="">Select an area</option>
            <option value="physical" @selected(old('development_area') === 'physical')>Physical</option>
            <option value="cognitive" @selected(old('development_area') === 'cognitive')>Cognitive</option>
            <option value="socio_emotional" @selected(old('development_area') === 'socio_emotional')>Socio-emotional</option>
            <option value="spiritual" @selected(old('development_area') === 'spiritual')>Spiritual</option>
        </select>
    </div>

    <div>
        <label for="location" class="mb-2 block text-sm font-medium">Location</label>
        <input id="location" name="location" type="text" maxlength="255"
               value="{{ old('location') }}"
               class="w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-600 dark:bg-zinc-800">
    </div>

    <div @class(['col-span-2' => $compact])>
        <label for="description" class="mb-2 block text-sm font-medium">Description</label>
        <textarea id="description" name="description" rows="{{ $compact ? 2 : 5 }}" maxlength="5000"
                  class="w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-600 dark:bg-zinc-800">{{ old('description') }}</textarea>
    </div>

    <div @class(['flex flex-wrap gap-3 border-t border-zinc-200 dark:border-zinc-700', 'col-span-2 justify-end pt-3' => $compact, 'pt-5' => ! $compact])>
        <button type="submit"
                class="rounded-xl bg-violet-600 px-6 py-3 text-sm font-semibold text-white hover:bg-violet-700">
            Save Activity
        </button>
        @if ($inModal)
            <flux:modal.close>
                <flux:button type="button">Cancel</flux:button>
            </flux:modal.close>
        @else
            <a href="{{ route('activities.index') }}"
               class="rounded-xl border border-zinc-300 px-6 py-3 text-sm dark:border-zinc-600">
                Cancel
            </a>
        @endif
    </div>
</form>
