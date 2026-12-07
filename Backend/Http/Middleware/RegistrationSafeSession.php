<?php

namespace App\Http\Middleware;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;

/**
 * Ang session starter ng registration — pinipigilan ang unsafe previous URL.
 *
 * Para saan: 'yung back link, registration pages lang ang pwedeng pag-stayan.
 */
class RegistrationSafeSession extends StartSession
{
    public function __construct(SessionManager $sessions, CacheFactory $cache)
    {
        parent::__construct($sessions, static fn (): CacheFactory => $cache);
    }

    protected function storeCurrentUrl($request, $session)
    {
        if ($request->routeIs('registration.verify')) {
            // Never persist a bearer link as the session's previous URL or redirect back to it.
            $session->setPreviousUrl(route('register'));
            $session->setPreviousRoute('register');

            return;
        }

        parent::storeCurrentUrl($request, $session);
    }
}
