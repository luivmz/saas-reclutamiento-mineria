<?php

namespace App\Http\Presenters;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;

/**
 * Fase 2A: administration history of one internal account, built from the audit trail.
 *
 * Only the user-administration actions are shown: the administrator does not get the full audit trail (RF-27 is
 * still Direction's, A-33; who consults it in El Castor is pending decision DP-01).
 */
class AccountHistoryPresenter
{
    /** @var list<AuditAction> */
    public const ACTIONS = [
        AuditAction::UserCreated,
        AuditAction::UserUpdated,
        AuditAction::UserRoleChanged,
        AuditAction::UserDeactivated,
        AuditAction::UserReactivated,
    ];

    private const FIELD_LABELS = [
        'name' => 'nombre',
        'email' => 'correo electrónico',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function for(User $user, int $limit = 20): array
    {
        return AuditLog::query()
            ->where('organization_id', $user->organization_id)
            ->where('auditable_type', $user->getMorphClass())
            ->where('auditable_id', $user->getKey())
            ->whereIn('action', self::ACTIONS)
            ->with('user:id,name')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action->present(),
                'actor' => $log->user?->name,
                'detail' => $this->detail($log),
                'created_at' => $log->created_at->toIso8601String(),
            ])
            ->all();
    }

    private function detail(AuditLog $log): ?string
    {
        $metadata = $log->metadata ?? [];

        return match ($log->action) {
            AuditAction::UserCreated => 'Rol asignado: '.$this->roleLabel($metadata['role'] ?? null),
            AuditAction::UserUpdated => 'Campos modificados: '.implode(', ', array_map(
                fn (string $field) => self::FIELD_LABELS[$field] ?? $field,
                $metadata['fields'] ?? [],
            )),
            AuditAction::UserRoleChanged => $this->roleLabel($metadata['from'] ?? null).' → '.$this->roleLabel($metadata['to'] ?? null),
            default => null,
        };
    }

    private function roleLabel(mixed $value): string
    {
        return is_string($value) ? (UserRole::tryFrom($value)?->label() ?? $value) : '—';
    }
}
