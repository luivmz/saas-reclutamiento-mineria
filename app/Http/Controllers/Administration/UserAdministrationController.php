<?php

namespace App\Http\Controllers\Administration;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Presenters\AccountHistoryPresenter;
use App\Http\Requests\Administration\StoreManagedUserRequest;
use App\Http\Requests\Administration\UpdateManagedUserRequest;
use App\Http\Resources\ManagedUserResource;
use App\Http\Support\Toast;
use App\Models\User;
use App\Services\Users\UserAdministrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fase 2A (R-09): administración de las cuentas internas de la organización del administrador.
 * Las reglas viven en UserAdministrationService; los permisos, en UserPolicy y en el middleware `role:administrador`.
 */
class UserAdministrationController extends Controller
{
    public function __construct(
        private readonly UserAdministrationService $users,
        private readonly AccountHistoryPresenter $history,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $status = AccountStatus::tryFrom((string) $request->query('estado'));

        $users = User::query()
            ->where('organization_id', $request->user()->organization_id)
            ->when($status === AccountStatus::Active, fn ($query) => $query->active())
            ->when($status === AccountStatus::Deactivated, fn ($query) => $query->whereNotNull('deactivated_at'))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('admin/users/index', [
            'users' => ManagedUserResource::collection($users),
            'filters' => ['estado' => $status?->value],
            'statuses' => AccountStatus::options(),
            'can' => ['create' => $request->user()->can('create', User::class)],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('admin/users/create', [
            'roles' => $this->assignableRoles(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(StoreManagedUserRequest $request): RedirectResponse
    {
        $user = $this->users->create($request->user(), $request->validated());

        Toast::success("Cuenta de {$user->name} creada con el rol {$user->role->label()}.");

        return to_route('admin.users.index');
    }

    public function edit(Request $request, string $managedUser): Response
    {
        $user = $this->users->find($request->user(), $managedUser);
        Gate::authorize('update', $user);

        $isSelf = $request->user()->is($user);

        return Inertia::render('admin/users/edit', [
            'user' => new ManagedUserResource($user),
            'roles' => $this->assignableRoles(),
            'history' => $this->history->for($user),
            'can' => [
                'changeRole' => ! $user->role->isLegacy() && ! ($isSelf && $user->isAdministrator()),
                'deactivate' => $user->isActive() && ! $isSelf,
                'reactivate' => ! $user->isActive(),
            ],
        ]);
    }

    public function update(UpdateManagedUserRequest $request, string $managedUser): RedirectResponse
    {
        $user = $this->users->update($request->user(), $request->managedUser(), $request->validated());

        Toast::success("Cuenta de {$user->name} actualizada.");

        return to_route('admin.users.edit', $user);
    }

    public function deactivate(Request $request, string $managedUser): RedirectResponse
    {
        $user = $this->users->find($request->user(), $managedUser);
        Gate::authorize('deactivate', $user);

        $this->users->deactivate($request->user(), $user);

        Toast::success("Cuenta de {$user->name} desactivada. Sus sesiones abiertas terminan en su próxima acción.");

        return to_route('admin.users.edit', $user);
    }

    public function reactivate(Request $request, string $managedUser): RedirectResponse
    {
        $user = $this->users->find($request->user(), $managedUser);
        Gate::authorize('reactivate', $user);

        $this->users->reactivate($request->user(), $user);

        Toast::success("Cuenta de {$user->name} reactivada.");

        return to_route('admin.users.edit', $user);
    }

    /**
     * @return list<array{value: string, label: string, tone: string}>
     */
    private function assignableRoles(): array
    {
        return array_map(fn (UserRole $role) => $role->present(), UserRole::assignableByAdministrator());
    }
}
