{{-- Magkasama rito ang registration dialog at notice na ginagamit sa public page. --}}
<dialog class="rlcp-registration rlcp-registration-dialog" id="caseworker-registration-dialog" aria-labelledby="registration-team-title" aria-describedby="registration-dialog-description" data-registration-dialog>
    <button class="registration-close" type="button" aria-label="Close registration" data-registration-close>×</button>
    <p class="registration-sr-only" id="registration-dialog-description">Enter your staff registration details. Email verification and administrator approval are required.</p>
        <x-registration.panel>
        @if (session('staff_registration_submitted'))
            <h2 class="registration-title">Account request submitted</h2>
            <p class="registration-lead">Your account is pending approval. Sign in to verify your email.</p>
            <a href="{{ route('login') }}" data-staff-login-open>Log In</a>
        @else
            <x-registration.account-form :embedded="true" />
        @endif
    </x-registration.panel>
</dialog>
<div class="rlcp-registration registration-notice" data-registration-notice hidden>
    <p role="status" aria-live="polite" aria-atomic="true" data-registration-notice-text></p>
    <a href="{{ route('register') }}" data-registration-open>View registration request</a>
    <button type="button" aria-label="Dismiss request status" data-registration-notice-dismiss>×</button>
</div>
