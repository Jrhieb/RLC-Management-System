{{-- Binubuksan ulit ang login dialog kapag may auth feedback na dapat makita ng user. --}}
@props(['panel' => 'login', 'emailVerification' => null])
@php
    if ($panel === 'login'
        && session(\App\Services\StaffEmailChallenge::PANEL_KEY) === request()->getPathInfo()
        && session()->has(\App\Services\StaffEmailChallenge::SESSION_KEY)) {
        $panel = 'email-code';
        $emailVerification = app(\App\Services\StaffEmailChallenge::class)->presentation(request());
        request()->attributes->set('staffEmailPanelRendered', true);
    }
    $openLoginDialog = $panel !== 'login' || $errors->has('email') || $errors->has('password') || session('status');
    $invalidCredentials = $panel === 'login' && in_array(__('auth.failed'), $errors->get('email'), true);
    $headingId = 'staff-auth-'.$panel.'-title';
@endphp
<dialog id="staff-login-dialog" class="staff-login-dialog" aria-labelledby="{{ $headingId }}" data-auth-initial="{{ $panel }}" @if ($panel !== 'login') open @endif @if ($openLoginDialog) data-open-on-load @endif>
    <button type="button" class="staff-login-close" aria-label="Close staff sign-in">×</button>
    <div class="staff-login-grid">
        <div class="staff-login-art" aria-hidden="true">
            <p class="staff-login-message"><span>You</span> <span>can</span> <span>serve</span> <span>better.</span></p>
            <img class="staff-login-laptop" src="{{ asset('images/homepage/staff-login-laptop.png') }}" width="1080" height="1350" alt="" loading="lazy" decoding="async">
            <img class="staff-login-mobile" src="{{ asset('images/homepage/staff-login-mobile.png') }}" width="1080" height="1350" alt="" loading="lazy" decoding="async">
            @if ($panel === 'email-code')
                <img class="staff-code-devices" src="{{ asset('images/homepage/management-system-devices.png') }}" width="1080" height="1350" alt="" loading="lazy" decoding="async">
            @endif
            <p class="staff-login-tagline">Driven by Faith.<br><span>Powered by Innovation.</span></p>
        </div>
        <section class="staff-login-content" data-auth-panel="login" @if ($panel !== 'login') hidden @endif>
            <img class="staff-login-logo" src="{{ asset('images/branding/rlc-logo.png') }}" width="60" height="60" alt="Risen Lord Church Phils., Inc.">
            <h2 id="staff-auth-login-title" data-auth-heading tabindex="-1">Log In</h2>
            @if (session('status'))
                <p class="staff-login-status" role="status">{{ session('status') }}</p>
            @endif
            <form method="POST" action="{{ route('login.store') }}" class="staff-login-form">
                @csrf
                <input type="hidden" name="login_return_to" value="{{ request()->getRequestUri() }}">
                <label for="staff-login-email">Email address</label>
                <input id="staff-login-email" name="email" type="email" autocomplete="username" placeholder="you@example.com" value="{{ old('email') }}" @if ($errors->has('email') && ! $invalidCredentials) aria-invalid="true" aria-describedby="staff-login-email-error" @endif required>
                @if ($errors->has('email') && ! $invalidCredentials)
                    <p id="staff-login-email-error" class="staff-login-error" role="alert">{{ $errors->first('email') }}</p>
                @endif
                <label for="staff-login-password">Password</label>
                <div class="staff-login-password" @if ($invalidCredentials) data-login-rejected @endif>
                    <input id="staff-login-password" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" @if ($invalidCredentials || $errors->has('password')) aria-invalid="true" aria-describedby="staff-login-password-error" @endif required>
                    <button type="button" aria-label="Show password" aria-pressed="false" data-login-password-toggle><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="staff-password-eye-slash" d="m3 3 18 18" stroke-linecap="round"/></svg></button>
                </div>
                @if ($invalidCredentials || $errors->has('password'))
                    <p id="staff-login-password-error" class="staff-login-error" role="alert">
                        @if ($invalidCredentials)
                            {{ __('The login information you entered is incorrect.') }}
                        @else
                            {{ $errors->first('password') }}
                        @endif
                    </p>
                @endif
                <div class="staff-login-options">
                    @unless (config('fortify.staff_email_challenge'))
                        <label><input type="checkbox" name="remember" @checked(old('remember'))> Remember me</label>
                    @endunless
                    @if (Route::has('password.request'))
                        <a href="{{ route('password.request') }}" data-auth-switch="forgot">Forgot password?</a>
                    @endif
                </div>
                <button class="staff-login-submit" type="submit" data-login-submit>
                    <span data-login-submit-idle>Log In</span>
                    <span data-login-submit-pending hidden>Logging in&hellip;</span>
                </button>
            </form>
            <div class="staff-login-apply"><p>Don't have an account? <a href="{{ route('register') }}" data-registration-open>Create an account</a></p></div>
            <p class="staff-login-security"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/></svg> Authorized staff access only.</p>
        </section>
        @include('components.staff-auth-panels')
    </div>
</dialog>
