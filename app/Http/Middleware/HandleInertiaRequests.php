<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\MiningFlow;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'role' => $user instanceof User ? $user->role->present() : null,
                'organization' => $user instanceof User && $user->organization_id !== null
                    ? ['id' => $user->organization_id, 'name' => $user->organization?->name]
                    : null,
            ],
            'notifications' => [
                'unread' => $user instanceof User ? $user->unreadNotifications()->count() : 0,
            ],
            // Fase 2B: the interface follows the mining version (menu, forms and actions); the server enforces it.
            'flujoMinero' => MiningFlow::enabled(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
