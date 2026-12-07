<?php

namespace App\Exceptions;

use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ang duplicate-household error ng PPI intake — may ready response para sa applicant.
 *
 * Para saan: kapag existing na ang household application, malinaw ang balik
 * kaysa generic 500 error.
 */
class DuplicatePpiHouseholdException extends RuntimeException
{
    public function render(Request $request): Response
    {
        return response()->json(
            ['message' => 'An application for this child is already pending.'],
            422,
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'],
        );
    }
}
