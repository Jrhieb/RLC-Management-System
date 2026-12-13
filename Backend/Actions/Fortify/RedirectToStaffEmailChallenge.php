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
        if (! config('fortify.staff_email_challenge')) {
            return parent::handle($request, $next);
        }

        $user = $this->validateCredentials($request);
        if (! $user instanceof User || ! $user->canAccessStaff() || ! $user->hasVerifiedEmail()) {
            return parent::handle($request, $next);
        }

        try {
            app(StaffEmailChallenge::class)->start($request, $user);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['email' => $exception->errors()['code'][0]]);
        }

        return $request->wantsJson()
            ? response()->json(['two_factor' => true, 'redirect' => route('staff-email.challenge')])
            : redirect()->route('staff-email.challenge');
    }
}
