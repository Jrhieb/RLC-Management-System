<x-layouts::app :title="__('Account Requests')">
    <div class="staff-page flex flex-col gap-6">
        <div>
            <flux:heading size="xl" level="1">Account Requests</flux:heading>
            <flux:subheading>Review and manage staff registrations.</flux:subheading>
        </div>
        @if (session('status'))<p role="status" data-rlc-toast class="text-sm">{{ session('status') }}</p>@endif
        <nav aria-label="Request status" class="grid grid-cols-3 gap-3">
            @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Declined'] as $key => $label)
                <a href="{{ route('account-requests.index', ['status' => $key]) }}" @if ($status === $key) aria-current="page" @endif
                    class="rounded-xl border border-zinc-200 p-3 dark:border-zinc-700 sm:p-4">
                    <span class="block text-sm">{{ $label }}</span>
                    <strong class="mt-2 block text-2xl">{{ $counts[$key] ?? 0 }}</strong>
                </a>
            @endforeach
        </nav>
        <div class="flex items-center justify-between gap-3 border-t border-zinc-200 pt-5 dark:border-zinc-700">
            <flux:heading level="2">Staff registrations</flux:heading>
            <a class="text-sm underline" href="{{ route('account-requests.index', ['status' => 'all']) }}">All requests ({{ $counts->sum() }})</a>
        </div>
        <table class="w-full table-fixed text-left text-sm">
            <thead><tr class="border-b border-zinc-200 dark:border-zinc-700"><th scope="col" class="w-1/2 pb-3">Applicant</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
            <tbody>
                @forelse ($accounts as $account)
                    <tr class="border-b border-zinc-200 dark:border-zinc-700">
                        <td class="break-words py-3 pr-2"><strong>{{ $account->name }}</strong><br><span class="text-zinc-500 dark:text-zinc-400">{{ $account->email }}</span></td>
                        <td><flux:badge :color="match ($account->approval_status) { 'approved' => 'green', 'rejected' => 'red', default => 'amber' }">{{ $account->approval_status === 'rejected' ? 'Declined' : ucfirst($account->approval_status) }}</flux:badge></td>
                        <td>
                            @if ($account->approval_status === 'pending')
                                <flux:modal.trigger :name="'review-request-'.$account->id">
                                    <flux:button type="button" size="sm" :aria-label="'Review '.$account->name">Review</flux:button>
                                </flux:modal.trigger>
                            @elseif ($account->isApproved())
                                {{ $account->isProjectDirector() ? 'Project Director' : 'Caseworker' }}
                            @else
                                <span class="break-words">{{ $account->rejection_reason ?? '—' }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="py-6 text-center">No account requests match this status.</td></tr>
                @endforelse
            </tbody>
        </table>
        {{ $accounts->links() }}

        @foreach ($accounts->where('approval_status', 'pending') as $account)
            @php($retry = (int) session('review_account_id') === $account->id)
            <flux:modal :name="'review-request-'.$account->id" variant="flyout" position="right" class="w-full max-w-none sm:max-w-xl"
                x-data x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'review-request-{{ $account->id }}')">
                <form method="POST" action="{{ route('account-requests.review', ['user' => $account, 'status' => $status, 'page' => $accounts->currentPage()]) }}"
                    class="space-y-6" x-data="{ declining: @js($retry && old('decision') === 'reject'), role: @js($retry ? old('assigned_role', '') : '') }">
                    @csrf
                    <input type="hidden" name="confirmed" value="1">
                    <flux:heading size="lg" level="2" id="review-request-{{ $account->id }}">Review Account Request</flux:heading>
                    <div class="flex flex-wrap items-start justify-between gap-3 border-y border-zinc-200 py-5 dark:border-zinc-700">
                        <div class="min-w-0 break-words"><strong>{{ $account->name }}</strong><br>{{ $account->email }}</div>
                        <flux:badge :color="$account->hasVerifiedEmail() ? 'green' : 'amber'">{{ $account->hasVerifiedEmail() ? 'Verified email' : 'Email unverified' }}</flux:badge>
                    </div>
                    @if ($retry && $errors->any())
                        <ul class="text-sm text-red-600 dark:text-red-400" role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    @endif
                    <fieldset class="space-y-3" x-show="!declining" :disabled="declining">
                        <legend class="mb-3 font-medium">Assign role</legend>
                        @foreach (['caseworker' => ['Caseworker', 'Manage assigned beneficiaries and program work.'], 'project_director' => ['Project Director', 'Manage staff access and program oversight.']] as $value => [$label, $description])
                            <label class="flex items-start gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                                <input type="radio" name="assigned_role" value="{{ $value }}" x-model="role" required @checked($retry && old('assigned_role') === $value)>
                                <span><strong>{{ $label }}</strong><br><span class="text-sm">{{ $description }}</span></span>
                            </label>
                        @endforeach
                        <p class="text-sm">Workspace access requires approval and verified email.</p>
                    </fieldset>
                    <div x-show="declining" x-cloak>
                        <label for="review-reason-{{ $account->id }}" class="block font-medium">Reason for declining</label>
                        <textarea id="review-reason-{{ $account->id }}" name="rejection_reason" rows="4" maxlength="2000"
                            class="mt-2 w-full rounded-lg border border-zinc-400 bg-transparent p-3" :required="declining" :disabled="!declining">{{ $retry ? old('rejection_reason') : '' }}</textarea>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:button type="button" variant="danger" x-show="!declining" x-on:click="declining = true; $nextTick(() => $el.closest('form').querySelector('textarea').focus())">Decline</flux:button>
                        <flux:button type="button" x-show="declining" x-cloak x-on:click="declining = false">Back</flux:button>
                        <span class="flex-1"></span>
                        <flux:modal.close><flux:button type="button">Cancel</flux:button></flux:modal.close>
                        <flux:button type="submit" name="decision" value="approve" variant="primary" x-show="!declining" x-bind:disabled="!role || declining">Approve Account</flux:button>
                        <flux:button type="submit" name="decision" value="reject" variant="danger" x-show="declining" x-cloak x-bind:disabled="!declining">Confirm decline</flux:button>
                    </div>
                </form>
            </flux:modal>
            @if ($retry && $errors->any())
                <div x-data x-init="$nextTick(() => $flux.modal('review-request-{{ $account->id }}').show())"></div>
            @endif
        @endforeach
    </div>
</x-layouts::app>
