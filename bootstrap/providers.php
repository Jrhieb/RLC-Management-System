<?php

/**
 * Inililista ang project service providers na nilo-load sa startup para mai-register ang integrations at framework customizations.
 */

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
];
