<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\StaffEmailChallenge;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Contracts\LoginResponse;

class StaffEmailChallengeController extends Controller
{
    public function show(Request $request, StaffEmailChallenge $challenge): Response|RedirectResponse
    {
        abort_unless(config('fortify.staff_email_challenge') || $request->session()->has(StaffEmailChallenge::SESSION_KEY), 404);
        if (! $request->session()->has(StaffEmailChallenge::SESSION_KEY)) {
            return redirect()->route('login');
        }

        return response()->view('public.about', [
            'staffAuthPanel' => 'email-code',
            'staffEmailVerification' => $challenge->presentation($request),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function verify(Request $request, StaffEmailChallenge $challenge): LoginResponse
    {
        abort_unless(config('fortify.staff_email_challenge') || $request->session()->has(StaffEmailChallenge::SESSION_KEY), 404);
        $validated = $request->validate(['code' => ['required', 'string', 'digits:6']]);
        $user = $challenge->verify($request, $validated['code']);

        Auth::guard(config('fortify.guard'))->login($user);
        $request->session()->forget([StaffEmailChallenge::SESSION_KEY, StaffEmailChallenge::ORIGIN_KEY]);
        $request->session()->regenerate();
        $request->session()->put(StaffEmailChallenge::VERIFIED_KEY, $user->getKey());

        return app(LoginResponse::class);
    }

    public function resend(Request $request, StaffEmailChallenge $challenge): RedirectResponse
    {
        abort_unless(config('fortify.staff_email_challenge') || $request->session()->has(StaffEmailChallenge::SESSION_KEY), 404);
        $challenge->resend($request);

        return redirect()->to(StaffEmailChallenge::panelDestination($request))->with('status', 'A new sign-in code was sent.');
    }
}
