import { describe, expect, test } from 'vitest';
import { legacyRoles, navigationFor } from '@/lib/navigation';
import type { RoleValue } from '@/types';

/**
 * Fase 2B: menú de la versión minera. Operan administrador, RR. HH. y
 * postulante; los roles heredados conservan su cuenta sin funciones. El
 * servidor deniega igualmente las rutas (pruebas Feature de MiningFlow): el
 * menú solo oculta lo que el rol no puede usar.
 */
const cys = (role: RoleValue, mining: boolean) =>
    navigationFor(role, 0, mining)
        .flatMap((group) => group.items)
        .map((item) => item.cy);

describe('Navegación · versión minera', () => {
    test('RR. HH. gestiona vacantes y reportes, sin requerimientos', () => {
        const items = cys('rrhh', true);

        expect(items).toContain('vacancies');
        expect(items).toContain('reports');
        expect(items).not.toContain('job-requests');
    });

    test.each(legacyRoles)(
        '%s no tiene funciones en la versión minera',
        (role) => {
            expect(cys(role, true)).toEqual([
                'dashboard',
                'notifications',
                'jobs',
            ]);
        },
    );

    test('el administrador y el postulante conservan su menú', () => {
        expect(cys('administrador', true)).toEqual(cys('administrador', false));
        expect(cys('postulante', true)).toEqual(cys('postulante', false));
    });

    test('el modo heredado conserva el menú anterior', () => {
        expect(cys('rrhh', false)).toContain('job-requests');
        expect(cys('aprobador', false)).toContain('audit');
        expect(cys('evaluador', false)).toContain('assessments');
    });
});
