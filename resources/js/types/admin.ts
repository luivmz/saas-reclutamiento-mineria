import type { RoleValue } from './auth';
import type { Presented } from './recruitment';

/**
 * Fase 2A (R-09): cuenta interna tal como la ve el administrador de su
 * organización (ManagedUserResource). Nunca incluye contraseña ni secretos.
 */
export type ManagedUser = {
    id: number;
    name: string;
    email: string;
    role: Presented<RoleValue>;
    legacy_role: boolean;
    status: Presented<'activa' | 'desactivada'>;
    deactivated_at: string | null;
    created_at: string | null;
    is_self: boolean;
};

/** Entrada del historial de administración de una cuenta (auditoría). */
export type AccountHistoryEntry = {
    id: number;
    action: Presented;
    actor: string | null;
    detail: string | null;
    created_at: string;
};
