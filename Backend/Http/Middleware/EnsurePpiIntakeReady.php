<?php

namespace App\Http\Middleware;

use App\Services\PpiScorecardResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ang gate ng PPI intake — ready ba ang scorecard at privacy config?
 *
 * Para saan: hindi papayagan ang submission kung kulang ang setup o disabled ang intake.
 */
class EnsurePpiIntakeReady
{
    public function __construct(private PpiScorecardResolver $scorecards) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->scorecards->intakeConfigured() && $this->scorecards->allowsApplicant($request->user()), 403);

        $scorecard = $this->scorecards->active();
        abort_if($scorecard === null, 503, 'PPI scorecard is not configured.');

        abort_unless(
            $this->scorecards->readyScorecard($scorecard),
            503,
            'PPI scorecard is incomplete.',
        );

        $request->attributes->set('ppi_scorecard', $scorecard);

        return $next($request);
    }
}
