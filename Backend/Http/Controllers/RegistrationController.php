<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Services\EmailRegistrationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Ang registration transport — request code, verify, at complete.
 *
 * Para saan: controller lang 'to; 'yung token/expiry/rate-limit logic, nasa EmailRegistrationService.
 */
class RegistrationController extends Controller
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(private EmailRegistrationService $registration) {}

    public function show(): View
    {
        return view('livewire.auth.register');
    }

    public function requestLink(Request $request): RedirectResponse|JsonResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        $validated = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $request->session()->forget([EmailRegistrationService::SESSION_KEY, 'registration_completed']);
        $challenge = $this->registration->requestLink($validated['email']);
        $request->session()->put('registration_code_challenge', $challenge);

        $message = 'If this email is available, a verification email has been queued. Check your inbox shortly.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 202);
        }

        return redirect()->route('register')->withInput($request->only('email'))
            ->with('status', $message);
    }

    public function showCode(): View
    {
        return view('livewire.auth.registration-code');
    }

    public function verifyCode(Request $request): RedirectResponse
    {
        $validated = $request->validate(['code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/']]);
        $session = $this->registration->verifyCode($request->session()->get('registration_code_challenge'), $validated['code']);
        if ($session === null) {
            return redirect()->route('registration.code')->withErrors([
                'code' => 'The code is incorrect, expired, already used, or has too many attempts. Request a new code if needed.',
            ]);
        }

        $request->session()->regenerate();
        $request->session()->forget(['registration_code_challenge', 'registration_completed']);
        $request->session()->put(EmailRegistrationService::SESSION_KEY, $session);

        return redirect()->route('registration.complete');
    }

    public function verify(Request $request, string $token): RedirectResponse
    {
        $session = $this->registration->verify($token);

        if ($session === null) {
            return redirect()->route('register')->withErrors([
                'registration' => 'This verification link is invalid, expired, or already used. Request a new link.',
            ]);
        }

        $request->session()->regenerate();
        $request->session()->forget('registration_completed');
        $request->session()->put(EmailRegistrationService::SESSION_KEY, $session);

        return redirect()->route('registration.complete');
    }

    public function showComplete(Request $request): View|RedirectResponse
    {
        $registration = $this->registration->activeRequest($request->session()->get(EmailRegistrationService::SESSION_KEY));

        if ($registration === null) {
            return $this->invalidSession($request);
        }

        return view('livewire.auth.complete-registration', ['email' => $registration->email]);
    }

    public function complete(Request $request): RedirectResponse
    {
        $session = $request->session()->get(EmailRegistrationService::SESSION_KEY);

        if ($this->registration->activeRequest($session) === null) {
            return $this->invalidSession($request);
        }

        $validated = $request->validate([
            'name' => $this->nameRules(),
            'password' => $this->passwordRules(),
            'phone_number' => config('services.brevo.sms_enabled') ? ['nullable', 'string', 'max:40'] : ['prohibited'],
        ]);

        $this->registration->complete($session, $validated);
        $request->session()->forget(EmailRegistrationService::SESSION_KEY);
        $request->session()->regenerate();
        $request->session()->put('registration_completed', true);

        return redirect()->route('registration.awaiting-approval');
    }

    public function awaitingApproval(Request $request): View|RedirectResponse
    {
        return $request->session()->get('registration_completed') === true
            ? view('livewire.auth.registration-awaiting-approval')
            : redirect()->route('register');
    }

    private function invalidSession(Request $request): RedirectResponse
    {
        $request->session()->forget(EmailRegistrationService::SESSION_KEY);

        return redirect()->route('register')->withErrors(['registration' => EmailRegistrationService::INVALID_SESSION]);
    }
}
