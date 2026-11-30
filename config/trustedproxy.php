<?php

/**
 * Dito nililimitahan kung aling proxies at forwarded headers ang pinagkakatiwalaan sa pag-resolve ng request.
 */

return [
    'proxies' => env('TRUSTED_PROXIES'),
];
