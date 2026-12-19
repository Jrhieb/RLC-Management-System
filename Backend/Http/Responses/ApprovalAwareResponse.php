<?php

namespace App\Http\Responses;

use App\Services\StaffEmailChallenge;
use Illuminate\Contracts\Support\Responsable;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Contracts\VerifyEmailResponse;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;
use Laravel\Passkeys\Http\Responses\PasskeyLoginResponse as DefaultPasskeyLoginResponse;

/**
 * Ang login response na aware sa approval state — dito naka-route ang user pagkatapos ng login.
 *
 * Para saan: pending/rejected accounts, status page; approved, workspace.
 */
class ApprovalAwareResponse implements LoginResponse, PasskeyLoginResponse, TwoFactorLoginResponse, VerifyEmailResponse
{
    public function __construct(private Responsable $defaultResponse) {}

    public function toResponse($request)
    {
        if ($request->routeIs('login.store') && $request->wantsJson() && $request->header('X-Staff-Login-Modal') === '1') {
            $destination = $request->user()?->requiresAccountReview()
                ? redirect()->route('account.status')
                : redirect()->intended(Fortify::redirects('login'));
            $request->session()->forget('url.intended');

            return response()->json(['redirect' => $destination->getTargetUrl()]);
        }

        if (config('fortify.staff_email_challenge')
            && $this->defaultResponse instanceof DefaultPasskeyLoginResponse && $request->user()?->canAccessStaff()) {
            $request->session()->put(StaffEmailChallenge::VERIFIED_KEY, $request->user()->getKey());
        }

        if (! $request->user()?->requiresAccountReview()) {
            return $this->defaultResponse->toResponse($request);
        }

        $request->session()->forget('url.intended');

        if ($request->wantsJson()) {
            return $this->defaultResponse instanceof DefaultPasskeyLoginResponse
                ? response()->json(['redirect' => route('account.status')])
                : $this->defaultResponse->toResponse($request);
        }

        return redirect()->route('account.status');
    }
}
