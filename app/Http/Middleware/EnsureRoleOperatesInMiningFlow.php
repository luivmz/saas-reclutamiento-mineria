<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\MiningFlow;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fase 2B: in the mining version only administrador, RR. HH. and postulante operate. An account with an inherited
 * role (solicitante, aprobador, evaluador) keeps its data, history and session, and can still reach its panel,
 * notifications, settings and the public portal; any other route answers 403. Its accounts are neither deactivated
 * nor converted: their responsibilities must be reviewed one by one (FASE_2B_FLUJO_RECLUTAMIENTO.md).
 */
class EnsureRoleOperatesInMiningFlow
{
    /** Route names an inherited role may still reach in the mining version. */
    private const ALLOWED_ROUTES = [
        'home', 'dashboard', 'notifications.*', 'jobs.index', 'jobs.show',
        'profile.*', 'security.*', 'user-password.*', 'appearance.*', 'well-known.*',
        'login', 'login.*', 'logout', 'password.*', 'two-factor.*', 'passkey.*',
    ];

    public const MESSAGE = 'Su rol pertenece al flujo heredado y no opera en la versión minera de El Castor.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! MiningFlow::operates($user) && ! $request->routeIs(...self::ALLOWED_ROUTES)) {
            abort(Response::HTTP_FORBIDDEN, self::MESSAGE);
        }

        return $next($request);
    }
}
