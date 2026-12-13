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
    <section class="staff-login-content" data-auth-panel="email-code">
        <h2 id="staff-auth-email-code-title" data-auth-heading tabindex="-1">Verify your email code</h2>
        <p class="staff-login-subtitle">Enter the six-digit code sent to your staff email.</p>
        @if (session('status'))
            <p class="staff-login-status" role="status">{{ session('status') }}</p>
        @endif
        <form method="POST" action="{{ route('staff-email.verify') }}" class="staff-login-form staff-auth-form">
            @csrf
            <label for="staff-email-verify-code">Sign-in code</label>
            <input id="staff-email-verify-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" minlength="6" maxlength="6" pattern="[0-9]{6}" required
                   @error('code') aria-invalid="true" aria-describedby="staff-email-code-error" @enderror>
            @error('code')
                <p id="staff-email-code-error" class="staff-login-error" role="alert">{{ $message }}</p>
            @enderror
            <button type="submit" class="staff-login-submit">Verify and sign in</button>
        </form>
        <div class="staff-login-options">
            <form method="POST" action="{{ route('staff-email.resend') }}">
                @csrf
                <button type="submit" class="staff-auth-action">Resend code</button>
            </form>
            <a href="{{ route('login') }}" data-auth-switch="login">Back to sign in</a>
        </div>
    </section>
@endif
