<flux:modal name="confirm-logout" class="w-full max-w-sm" aria-labelledby="logout-confirmation-title">
    <div class="space-y-5">
        <div>
            <flux:heading id="logout-confirmation-title" size="lg">{{ __('Log out?') }}</flux:heading>
            <flux:text class="mt-2">{{ __('You’ll need to sign in again to access your account.') }}</flux:text>
        </div>

        <div class="flex flex-wrap justify-end gap-2">
            <flux:modal.close>
                <flux:button type="button" autofocus>{{ __('Cancel') }}</flux:button>
            </flux:modal.close>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <flux:button type="submit" variant="danger" data-test="confirm-logout-button">{{ __('Log out') }}</flux:button>
            </form>
        </div>
    </div>
</flux:modal>
