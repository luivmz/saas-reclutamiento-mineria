<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fase 2A: a deactivated account loses access on its very next request.
 *
 * Sessions live in Redis and cannot be listed per user, so instead of hunting them down at deactivation time every
 * web request checks the account loaded from the session (or the «remember me» cookie). Sign-in itself rejects
 * deactivated accounts in FortifyServiceProvider (password, two-factor and passkey).
 */
class EnsureAccountIsActive
{
    public const MESSAGE = 'Esta cuenta está desactivada. Comuníquese con el administrador de su organización.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->isActive()) {
            return $next($request);
        }

        Auth::guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => self::MESSAGE], Response::HTTP_UNAUTHORIZED);
        }

        return redirect()->route('login')->with('status', self::MESSAGE);
    }
}
