{{-- Dito nagse-set up ng activity para may schedule at attendance target na magagamit ng staff. --}}
<x-layouts::app :title="'Add Activity'">
    <div class="staff-page staff-page--form space-y-6">
        <div>
            <a href="{{ route('activities.index') }}"
               class="text-sm text-violet-600 dark:text-violet-400">
                &larr; Back to activities
            </a>
            <h1 class="mt-3 text-3xl font-bold">Add Activity</h1>
            <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                Fields marked * are required.
            </p>
        </div>

        @include('activities.create-form', ['inModal' => false])
    </div>
</x-layouts::app>