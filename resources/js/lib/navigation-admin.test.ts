import { describe, expect, test } from 'vitest';
import { navigationFor } from '@/lib/navigation';
import type { RoleValue } from '@/types';

/**
 * Fase 2A (R-09, R-10): el menú del administrador ofrece la administración de
 * usuarios y nada del reclutamiento; ningún otro rol ve la administración.
 * El servidor deniega igualmente las rutas (pruebas Feature de Administration):
 * el menú solo oculta lo que el rol no puede usar.
 */
const itemsOf = (role: RoleValue) =>
    navigationFor(role).flatMap((group) => group.items);

const recruitment = [
    'job-requests',
    'new-job-request',
    'vacancies',
    'reports',
    'audit',
    'assessments',
    'candidate-profile',
    'my-applications',
];

describe('Navegación · administrador', () => {
    test('el administrador ve la administración de usuarios', () => {
        const users = itemsOf('administrador').find(
            (item) => item.cy === 'admin-users',
        );

        expect(users?.title).toBe('Usuarios');
        expect(users?.rf).toEqual(['R-09', 'R-10']);
    });

    test('el administrador no ve funciones de reclutamiento', () => {
        const cys = itemsOf('administrador').map((item) => item.cy);

        for (const cy of recruitment) {
            expect(cys).not.toContain(cy);
        }
    });

    test.each<RoleValue>([
        'rrhh',
        'solicitante',
        'aprobador',
        'evaluador',
        'postulante',
    ])('%s no ve la administración de usuarios', (role) => {
        expect(itemsOf(role).map((item) => item.cy)).not.toContain(
            'admin-users',
        );
    });
});
