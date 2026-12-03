<?php

namespace App\Http\Middleware;

use App\Support\MiningFlow;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fase 2B: operations of the inherited flow that are outside the mining version (job requests, evaluations with an
 * evaluator, interviews, ranking, final decision, selection, closure with selection and operational risk ML-01).
 * Their code and history are kept, but in the mining version the routes answer 404, as if they did not exist; hiding
 * the menu is not enough. They only run in the inherited mode used for the regression of that code.
 */
class EnsureLegacyFlowEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(MiningFlow::enabled(), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
