import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, test } from 'vitest';
import AuthSimpleLayout from '@/layouts/auth/auth-simple-layout';

/**
 * DEF-29: el panel de acceso y registro, que también ven los postulantes,
 * mostraba «(RF-23)». El mensaje se mantiene; el código, no.
 */
describe('Acceso y registro · panel institucional', () => {
    test('explica la decisión humana sin mostrar códigos de requisito', () => {
        const markup = renderToStaticMarkup(
            <AuthSimpleLayout title="Cree su cuenta" description="Registro">
                <form />
            </AuthSimpleLayout>,
        );

        expect(markup).toContain(
            'seleccionar es un acto humano con justificación',
        );
        expect(markup).not.toMatch(/RF-\d+/);
    });

    test('en la versión minera habla de El Castor y del proceso real, sin la institución escolar', () => {
        const markup = renderToStaticMarkup(
            <AuthSimpleLayout
                title="Cree su cuenta"
                description="Registro"
                mining
                name="El Castor"
            >
                <form />
            </AuthSimpleLayout>,
        );

        expect(markup).toContain('El Castor');
        expect(markup).toContain('La preselección la decide una persona');
        expect(markup).toContain('no descarta a nadie automáticamente');
        expect(markup).not.toMatch(/Colegio|colegio|RF-\d+/);
    });
});
