<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ang gate ng staff workspace — verified at eligible ka ba?
 *
 * Para saan: Director o approved Caseworker lang ang makakapasok.
 */
class EnsureStaffAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->canAccessStaff(), 403);

        if (config('fortify.require_staff_two_factor') && ! $user->hasEnabledTwoFactorAuthentication()) {
            $message = 'Set up two-factor authentication in Security settings to access the staff workspace.';
            if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                abort(403, $message);
            }

            return redirect()->route('security.edit');
        }

        return $next($request);
    }
}
