@if (\Laravel\Fortify\Features::enabled(\Laravel\Fortify\Features::resetPasswords()))
    <section class="staff-login-content" data-auth-panel="forgot" @if ($panel !== 'forgot') hidden @endif>
        <h2 id="staff-auth-forgot-title" data-auth-heading tabindex="-1">Forgot password</h2>
        <p class="staff-login-subtitle">Enter your email to receive a password reset link.</p>
        <p class="staff-login-status" data-recovery-status role="status" @if ($panel !== 'forgot' || ! session('status')) hidden @endif>{{ $panel === 'forgot' ? session('status') : '' }}</p>
        <form method="POST" action="{{ route('password.email') }}" class="staff-login-form staff-auth-form" data-recovery-form>
            @csrf
            <label for="staff-recovery-email">Email address</label>
            <input id="staff-recovery-email" name="email" type="email" autocomplete="email" value="{{ $panel === 'forgot' ? old('email') : '' }}" aria-describedby="staff-recovery-error" required>
            <p id="staff-recovery-error" class="staff-login-error" role="alert" data-recovery-error @if ($panel !== 'forgot' || ! $errors->any()) hidden @endif>{{ $panel === 'forgot' ? $errors->first() : '' }}</p>
            <button type="submit" class="staff-login-submit" data-test="email-password-reset-link-button">Email password reset link</button>
        </form>
        <a class="staff-auth-back" href="{{ route('login') }}" data-auth-switch="login">Back to sign in</a>
    </section>
@endif

@if ($panel === 'reset')
    <section class="staff-login-content" data-auth-panel="reset">
        <h2 id="staff-auth-reset-title" data-auth-heading tabindex="-1">Set a new password</h2>
        <p class="staff-login-subtitle">Choose a new password for your staff account.</p>
        @if ($errors->has('email') || $errors->has('token'))
            <p class="staff-login-error" role="alert">This reset link could not be used. It may be invalid, expired, or already used. Request a new reset email to continue.</p>
        @endif
        <form method="POST" action="{{ route('password.update') }}" class="staff-login-form staff-auth-form">
            @csrf
            <input type="hidden" name="token" value="{{ request()->route('token') }}">
            <label for="staff-reset-email">Email address</label>
            <input id="staff-reset-email" name="email" type="email" autocomplete="email" value="{{ old('email', is_string(request()->query('email')) ? request()->query('email') : '') }}" required>
            <label for="staff-reset-password">New password</label>
            <input id="staff-reset-password" name="password" type="password" autocomplete="new-password" required
                   passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}">
            <label for="staff-reset-confirmation">Confirm new password</label>
            <input id="staff-reset-confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
            @error('password')
                <p class="staff-login-error" role="alert">{{ $message }}</p>
            @enderror
            <button type="submit" class="staff-login-submit" data-test="reset-password-button">Reset password</button>
        </form>
        <a class="staff-auth-back" href="{{ route('password.request') }}" data-auth-switch="forgot">Request a new reset email</a>
    </section>
@endif

@if ($panel === 'email-code')
    <section class="staff-login-content staff-code" data-auth-panel="email-code">
        <span class="staff-code-icon"><flux:icon.envelope /></span>
        <h2 id="staff-auth-email-code-title" data-auth-heading tabindex="-1">Check<br> your inbox</h2>
        <p id="staff-email-code-help" class="staff-login-subtitle">
            @if ($emailVerification)
                Enter the 6-digit code sent to<br><strong>{{ $emailVerification['email'] }}</strong>
            @else
                Enter the 6-digit code sent to your staff email.
            @endif
        </p>
        @if (session('status'))
            <p class="staff-login-status" role="status">{{ session('status') }}</p>
        @endif
        <form method="POST" action="{{ route('staff-email.verify') }}" class="staff-login-form staff-auth-form" data-staff-code-form>
            @csrf
            <label class="public-sr-only" for="staff-email-verify-code">Six-digit verification code</label>
            <div class="staff-code-field">
                <input id="staff-email-verify-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" minlength="6" maxlength="6" pattern="[0-9]{6}" required dir="ltr"
                    aria-describedby="staff-email-code-help{{ $errors->has('code') ? ' staff-email-code-error' : '' }}" @error('code') aria-invalid="true" @enderror>
                <div class="staff-code-slots" aria-hidden="true" hidden>
                    @for ($digit = 0; $digit < 6; $digit++)
                        <span></span>
                    @endfor
                </div>
            </div>
            @error('code')
                <p id="staff-email-code-error" class="staff-login-error" role="alert">{{ $message }}</p>
            @enderror
            <button type="submit" class="staff-login-submit">
                <span data-code-idle>Verify email</span>
                <span data-login-submit-pending hidden>Verifying&hellip;</span>
            </button>
        </form>
        <form method="POST" action="{{ route('staff-email.resend') }}" class="staff-code-resend">
            @csrf
            <span>Didn’t get it?</span>
            <button type="submit" class="staff-auth-action" data-code-resend="{{ $emailVerification['resendIn'] ?? 0 }}">Resend code</button>
        </form>
        <a class="staff-code-back" href="{{ route('login') }}" data-auth-switch="login">Back to sign in</a>
    </section>
@endif
