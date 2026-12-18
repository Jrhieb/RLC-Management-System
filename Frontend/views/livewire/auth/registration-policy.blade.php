<x-registration.page :title="$policy === 'privacy' ? 'Privacy Notice' : 'Terms of Use'">
    @if ($policy === 'privacy')
        <h2 class="registration-title">Privacy Notice</h2>
        <p class="registration-lead">RLCP uses your name, verified email, and requested role to review your request and manage staff access.</p>
    @else
        <h2 class="registration-title">Terms of Use</h2>
        <p class="registration-lead">Use your own account only for authorized RLCP work. Keep beneficiary information confidential and follow RLCP staff access rules.</p>
    @endif
</x-registration.page>
