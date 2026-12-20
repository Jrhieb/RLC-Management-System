<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\StaffEmailChallenge;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;

class RedirectToStaffEmailChallenge extends RedirectIfTwoFactorAuthenticatable
{
    public function handle($request, $next): mixed
    {
        $user = $this->validateCredentials($request);
        $initialVerification = $user instanceof User && $user->needsStaffEmailEnrollment();

        if (! $initialVerification && (! config('fortify.staff_email_challenge') || ! $user instanceof User || ! $user->canAccessStaff())) {
            return parent::handle($request, $next);
        }

        try {
            app(StaffEmailChallenge::class)->start($request, $user);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['email' => $exception->errors()['code'][0]]);
        }

        $request->session()->put(StaffEmailChallenge::ORIGIN_KEY, StaffEmailChallenge::publicLoginOrigin($request));

        return $request->wantsJson()
            ? response()->json(['two_factor' => true, 'redirect' => route('staff-email.challenge')])
            : redirect()->to(StaffEmailChallenge::panelDestination($request));
    }
}
