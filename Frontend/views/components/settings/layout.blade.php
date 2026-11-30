{{-- Shared ang navigation at content slot para makalipat sa magkakaugnay na settings screens. --}}
<div class="flex items-start max-md:flex-col">
    <div class="me-10 w-full pb-4 md:w-[220px]">
        <flux:navlist aria-label="{{ __('Settings') }}">
            @if (auth()->user()->requiresAccountReview())
                <flux:navlist.item :href="route('account.status')" wire:navigate>{{ __('Account status') }}</flux:navlist.item>
            @else
                <flux:navlist.item :href="route('profile.edit')" wire:navigate>{{ __('Profile') }}</flux:navlist.item>
            @endif
            <flux:navlist.item :href="route('security.edit')" wire:navigate>{{ __('Security') }}</flux:navlist.item>
            @if (! auth()->user()->requiresAccountReview())
                <flux:navlist.item :href="route('appearance.edit')" wire:navigate>{{ __('Appearance') }}</flux:navlist.item>
            @endif
            @can('viewArchived', \App\Models\Beneficiary::class)
                <flux:navlist.item :href="route('beneficiaries.archived')" icon="trash" wire:navigate>{{ __('Trash') }}</flux:navlist.item>
            @endcan
        </flux:navlist>
    </div>

    <flux:separator class="md:hidden" />

    <div class="flex-1 self-stretch max-md:pt-6">
        <flux:heading>{{ $heading ?? '' }}</flux:heading>
        <flux:subheading>{{ $subheading ?? '' }}</flux:subheading>

        <div class="mt-5 w-full max-w-lg">
            {{ $slot }}
        </div>
    </div>
</div>
