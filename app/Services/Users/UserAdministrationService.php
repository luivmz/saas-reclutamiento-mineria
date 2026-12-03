<?php

namespace App\Services\Users;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Exceptions\BusinessRuleException;
use App\Models\Organization;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fase 2A (R-09): administration of the internal accounts of one organization.
 *
 * Every change runs in a transaction that first locks the organization row and re-reads the acting administrator.
 * Two administrators acting at the same time are therefore serialized, and a request that was already in flight when
 * its author was deactivated or demoted is refused. With the lock held, a change that would leave the organization
 * without an active administrator is rejected.
 *
 * Audit metadata carry roles and the names of the changed fields, never passwords, hashes or personal values.
 */
class UserAdministrationService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Internal account of the actor's organization, or 404: candidates (no organization) and accounts of other
     * organizations are never resolved, so their existence is not revealed.
     */
    public function find(User $actor, int|string $id): User
    {
        return User::query()
            ->whereKey($id)
            ->whereNotNull('organization_id')
            ->where('organization_id', $actor->organization_id)
            ->firstOrFail();
    }

    /**
     * @param  array{name: string, email: string, role: string, password: string}  $data
     */
    public function create(User $actor, array $data): User
    {
        $role = UserRole::from($data['role']);
        $this->ensureAssignable($role);

        return $this->withUniqueEmail(fn (): User => DB::transaction(function () use ($actor, $data, $role): User {
            $this->lockAdministration($actor);

            $user = new User([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
            $user->role = $role;
            $user->organization_id = $actor->organization_id;
            $user->save();

            $this->audit->record(AuditAction::UserCreated, $user, ['role' => $role->value, 'channel' => 'administracion'], $actor);

            return $user;
        }));
    }

    /**
     * @param  array{name: string, email: string, role?: string}  $data
     */
    public function update(User $actor, User $target, array $data): User
    {
        return $this->withUniqueEmail(fn (): User => DB::transaction(function () use ($actor, $target, $data): User {
            $this->lockAdministration($actor);
            $target = $this->lockTarget($actor, $target);

            $from = $target->role;
            $to = isset($data['role']) ? UserRole::from($data['role']) : $from;

            if ($to !== $from) {
                $this->ensureRoleChangeIsAllowed($actor, $target, $to);
            }

            $target->fill(['name' => $data['name'], 'email' => $data['email']]);
            $fields = array_keys($target->getDirty());

            if ($target->isDirty('email')) {
                $target->email_verified_at = null;
            }

            $target->role = $to;
            $target->save();

            if ($fields !== []) {
                $this->audit->record(AuditAction::UserUpdated, $target, ['fields' => $fields], $actor);
            }

            if ($to !== $from) {
                $this->audit->record(AuditAction::UserRoleChanged, $target, ['from' => $from->value, 'to' => $to->value], $actor);
            }

            return $target;
        }));
    }

    public function deactivate(User $actor, User $target): User
    {
        return DB::transaction(function () use ($actor, $target): User {
            $this->lockAdministration($actor);
            $target = $this->lockTarget($actor, $target);

            if ($actor->is($target)) {
                throw new BusinessRuleException('No puede desactivar su propia cuenta. Pida a otro administrador que lo haga.', 'account');
            }

            if (! $target->isActive()) {
                throw new BusinessRuleException('La cuenta ya está desactivada.', 'account');
            }

            if ($target->isAdministrator()) {
                $this->ensureAnotherActiveAdministrator($target);
            }

            $target->deactivated_at = now();
            // «Remember me» cookies stop working; open sessions end on their next request (EnsureAccountIsActive).
            $target->setRememberToken(Str::random(60));
            $target->save();

            $this->audit->record(AuditAction::UserDeactivated, $target, ['role' => $target->role->value], $actor);

            return $target;
        });
    }

    public function reactivate(User $actor, User $target): User
    {
        return DB::transaction(function () use ($actor, $target): User {
            $this->lockAdministration($actor);
            $target = $this->lockTarget($actor, $target);

            if ($target->isActive()) {
                throw new BusinessRuleException('La cuenta ya está activa.', 'account');
            }

            $target->deactivated_at = null;
            $target->save();

            $this->audit->record(AuditAction::UserReactivated, $target, ['role' => $target->role->value], $actor);

            return $target;
        });
    }

    /**
     * Self-deletion from the profile (Settings\ProfileController): the last active administrator cannot delete
     * their account. Call it inside the transaction that deletes the account, so the lock covers the deletion.
     */
    public function ensureOwnAccountCanBeDeleted(User $user): void
    {
        if (! $user->isAdministrator() || ! $user->isActive()) {
            return;
        }

        Organization::query()->whereKey($user->organization_id)->lockForUpdate()->first();
        $this->ensureAnotherActiveAdministrator($user);
    }

    /**
     * The form validation checks that the email is free, but two submissions can pass it at the same time (a double
     * click, two administrators). The unique index then rejects the second insert: it is reported as a validation error
     * on the email, never as a server error, and the existing account is left as it was.
     *
     * @param  Closure(): User  $operation
     */
    private function withUniqueEmail(Closure $operation): User
    {
        try {
            return $operation();
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleException('Ya existe una cuenta con este correo. Las cuentas existentes no se convierten en cuentas internas.', 'email');
        }
    }

    private function ensureAssignable(UserRole $role): void
    {
        if (! in_array($role, UserRole::assignableByAdministrator(), true)) {
            throw new BusinessRuleException('Solo se pueden asignar los roles Administrador y Recursos Humanos.', 'role');
        }
    }

    private function ensureRoleChangeIsAllowed(User $actor, User $target, UserRole $to): void
    {
        if ($target->role->isLegacy()) {
            throw new BusinessRuleException(
                'El rol de las cuentas heredadas no se cambia todavía: se revisará con sus responsabilidades al adaptar el proceso.',
                'role',
            );
        }

        $this->ensureAssignable($to);

        if ($target->isAdministrator()) {
            if ($actor->is($target)) {
                throw new BusinessRuleException('No puede quitarse su propio rol de administrador. Pida a otro administrador que lo haga.', 'role');
            }

            $this->ensureAnotherActiveAdministrator($target);
        }
    }

    private function ensureAnotherActiveAdministrator(User $leaving): void
    {
        $remains = User::query()
            ->where('organization_id', $leaving->organization_id)
            ->where('role', UserRole::Administrator)
            ->active()
            ->whereKeyNot($leaving->getKey())
            ->exists();

        if (! $remains) {
            throw new BusinessRuleException('La organización debe conservar al menos un administrador activo.', 'account');
        }
    }

    /**
     * Serializes the administration of one organization and re-checks the actor with the lock held.
     */
    private function lockAdministration(User $actor): void
    {
        $organization = Organization::query()->whereKey($actor->organization_id)->lockForUpdate()->first();
        $current = User::query()->whereKey($actor->getKey())->first();

        if ($organization === null
            || $current === null
            || ! $current->isAdministrator()
            || ! $current->isActive()
            || $current->organization_id !== $organization->id) {
            throw new BusinessRuleException('Su cuenta ya no puede administrar usuarios.', 'account');
        }
    }

    private function lockTarget(User $actor, User $target): User
    {
        return User::query()
            ->whereKey($target->getKey())
            ->whereNotNull('organization_id')
            ->where('organization_id', $actor->organization_id)
            ->lockForUpdate()
            ->firstOrFail();
    }
}
