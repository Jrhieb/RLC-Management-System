@props(['email' => null, 'embedded' => false])
    <img class="registration-form-logo" src="{{ asset('images/branding/rlc-logo.png') }}" alt="RLCP" width="56" height="56">
    <h2 class="registration-title registration-title--center">Create Your Account</h2>
    <p class="registration-lead registration-title--center">Register to request access to the RLC Management System.</p>
    @if (! $embedded && session('status'))
        <p role="status" class="registration-help">{{ session('status') }} <a href="{{ route('registration.code') }}">Enter verification code</a></p>
    @endif
    @if ((! $embedded || session('_old_input.embedded_registration')) && $errors->any())
        <div class="registration-error" role="alert">
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    <form method="POST" action="{{ route($email === null ? 'registration.request' : 'registration.complete.store') }}" data-registration-completion>
        @csrf
        @if ($embedded)<input type="hidden" name="embedded_registration" value="1">@endif
        @if ($email === null)<input type="hidden" name="registration_details" value="1">@endif
        <div class="registration-form-grid">
            @foreach (['first_name' => 'First Name', 'last_name' => 'Last Name'] as $field => $label)
                <div class="registration-field">
                    <label for="registration-{{ $field }}">{{ $label }}</label>
                    <input id="registration-{{ $field }}" name="{{ $field }}" required maxlength="120"
                        autocomplete="{{ $field === 'first_name' ? 'given-name' : 'family-name' }}"
                        value="{{ is_string(old($field)) ? old($field) : '' }}" @error($field) aria-invalid="true" @enderror>
                </div>
            @endforeach
            <div class="registration-field registration-field--wide">
                <label for="registration-email">{{ $email === null ? 'Email Address' : 'Email Address (verified)' }}</label>
                <input id="registration-email" type="email" autocomplete="email" maxlength="255"
                    @if ($email === null) name="email" required @else readonly @endif
                    value="{{ $email ?? (is_string(old('email')) ? old('email') : '') }}" @error('email') aria-invalid="true" @enderror>
            </div>
            <x-registration.password-field name="password" label="Password" />
            <x-registration.password-field name="password_confirmation" label="Confirm Password" />
        </div>
        <div class="registration-acknowledgment">
            <input type="checkbox" name="staff_registration_acknowledged" value="1" required
                aria-labelledby="registration-acknowledgment-text" @checked(old('staff_registration_acknowledged'))>
            <span id="registration-acknowledgment-text">
                I acknowledge the <a href="{{ route('registration.policy', ['policy' => 'privacy']) }}" target="_blank" rel="noopener">Privacy Notice</a>
                and agree to the <a href="{{ route('registration.policy', ['policy' => 'terms']) }}" target="_blank" rel="noopener">Terms of Use</a>.
            </span>
        </div>
        <button class="registration-submit" type="submit" data-test="complete-registration-button">Create Account</button>
        <p class="registration-notice"><strong>Account Approval Required</strong><br>Verify your email when you first sign in. A Project Director must approve your account before you can access a workspace.</p>
    </form>
    <p class="registration-login">Already have an account? <a href="{{ route('login') }}" @if ($embedded) data-staff-login-open @endif>Log In</a></p>
