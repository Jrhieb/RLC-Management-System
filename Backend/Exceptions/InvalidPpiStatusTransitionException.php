<?php

namespace App\Exceptions;

use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ang error kapag invalid ang status jump — halimbawa, submitted papuntang assessment complete agad.
 *
 * Para saan: malinaw ang review error sa UI, hindi basta generic failure.
 */
class InvalidPpiStatusTransitionException extends RuntimeException
{
    public function render(Request $request): Response
    {
        return response()->json(
            ['message' => 'The requested status change is not allowed.'],
            409,
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'],
        );
    }
}
