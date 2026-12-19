<x-layouts::app :title="__('Notifications')">
    <main class="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-8">
        <h1 class="text-2xl font-semibold tracking-tight">{{ __('Notifications') }}</h1>
        <x-rlcp-notifications inline />
    </main>
</x-layouts::app>
