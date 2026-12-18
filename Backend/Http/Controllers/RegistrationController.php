<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Services\EmailRegistrationService;
use App\Support\PhoneNumber;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Ang registration transport — request code, verify, at complete.
 *
 * Para saan: controller lang 'to; 'yung token/expiry/rate-limit logic, nasa EmailRegistrationService.
 */
class RegistrationController extends Controller
{
    use PasswordValidationRules;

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

        $fullForm = $request->boolean('registration_details');
        try {
            $validated = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
            $details = $fullForm ? $this->validatedDetails($request) : null;
        } catch (ValidationException $exception) {
            throw $fullForm ? $exception->redirectTo($this->registrationFormUrl($request)) : $exception;
        }
        if ($details !== null) {
            try {
                $this->registration->createPendingAccount($validated['email'], $details);
            } catch (ValidationException $exception) {
                throw $exception->redirectTo($this->registrationFormUrl($request));
            }

            $request->session()->forget([EmailRegistrationService::SESSION_KEY, 'registration_code_challenge', 'staff_registration_draft']);
            $request->session()->regenerate();
            $request->session()->put('registration_completed', true);

            return $request->boolean('embedded_registration')
                ? redirect()->to(route('about').'#staff-registration')->with('staff_registration_submitted', true)
                : redirect()->route('registration.awaiting-approval');
        }

        $request->session()->forget([EmailRegistrationService::SESSION_KEY, 'registration_completed', 'staff_registration_draft']);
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

        return $this->continueVerifiedRegistration($request, $session);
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

        return $this->continueVerifiedRegistration($request, $session);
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

        return $this->finishRegistration($request, $session, $this->validatedDetails($request));
    }

    private function continueVerifiedRegistration(Request $request, array $session): RedirectResponse
    {
        $draft = $request->session()->pull('staff_registration_draft');
        $verified = $this->registration->activeRequest($session);

        if (is_array($draft) && $verified !== null && $draft['email'] === $verified->email) {
            return $this->finishRegistration($request, $session, $draft['details']);
        }

        return redirect()->route('registration.complete');
    }

    private function registrationFormUrl(Request $request): string
    {
        return $request->boolean('embedded_registration') ? route('about').'#staff-registration' : route('register');
    }

    private function validatedDetails(Request $request): array
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'requested_staff_role' => ['nullable', 'in:caseworker,project_director'],
            'staff_registration_acknowledged' => ['accepted'],
            'password' => $this->passwordRules(),
            'phone_number' => ['nullable', 'string', 'max:40'],
        ]);

        $validated['name'] = $validated['first_name'].' '.$validated['last_name'];

        if (! empty($validated['phone_number'])) {
            $validated['phone_number'] = PhoneNumber::normalize($validated['phone_number']);
        }

        return $validated;
    }

    private function finishRegistration(Request $request, array $session, array $validated): RedirectResponse
    {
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
