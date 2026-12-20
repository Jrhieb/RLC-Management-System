<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ang header guard ng registration pages — no-store at related protections.
 *
 * Para saan: hindi ma-cache o ma-leak ang verification flow sa shared browsers.
 */
class ProtectRegistrationResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->is('register', 'register/*', 'account/phone', 'account/phone/*')
            && ! $request->attributes->get('staffEmailPanelRendered')) {
            return $response;
        }

        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
