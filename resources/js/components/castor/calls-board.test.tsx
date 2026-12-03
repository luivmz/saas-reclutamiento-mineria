import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, test } from 'vitest';
import { CallsBoard } from '@/components/castor/calls-board';
import { openCallsText } from '@/components/castor/castor-welcome';
import type { Vacancy } from '@/types';

/**
 * Rediseño de El Castor: el tablero de convocatorias de la portada muestra los
 * datos reales que recibe y, sin convocatorias, un estado vacío útil que no
 * inventa ofertas.
 */
const call = {
    id: 7,
    code: 'VAC-2026-0006',
    title: 'Operador(a) de Equipo Pesado - Mina (ficticia)',
    area: 'Operaciones Mina',
    location: 'Unidad minera El Castor (ficticia)',
    closes_at: '2027-01-01',
    contract_type: {
        value: 'plazo_fijo',
        label: 'Plazo fijo',
        tone: 'neutral',
    },
    organization: { id: 1, name: 'El Castor (Demo)' },
} as unknown as Vacancy;

describe('Portada de El Castor · tablero de convocatorias', () => {
    test('cada convocatoria muestra cargo, área, ubicación, organización y fecha límite', () => {
        const markup = renderToStaticMarkup(
            <CallsBoard calls={[call]} total={1} />,
        );

        expect(markup).toContain('Operador(a) de Equipo Pesado - Mina');
        expect(markup).toContain('Operaciones Mina');
        expect(markup).toContain('Unidad minera El Castor');
        expect(markup).toContain('El Castor (Demo)');
        expect(markup).toContain('Postulaciones hasta');
        expect(markup).toContain('href="/empleos/7"');
    });

    test('anuncia cuántas hay en total cuando la portada muestra solo una parte', () => {
        const markup = renderToStaticMarkup(
            <CallsBoard calls={[call]} total={9} />,
        );

        expect(markup).toContain('Ver las 9 convocatorias');
    });

    test('sin convocatorias, un estado vacío que orienta y no inventa ofertas', () => {
        const markup = renderToStaticMarkup(
            <CallsBoard calls={[]} total={0} />,
        );

        expect(markup).toContain('data-cy="landing-calls-empty"');
        expect(markup).toContain('Hoy no hay convocatorias');
        expect(markup).toContain('href="/register"');
        expect(markup).not.toContain('data-cy="landing-call"');
    });

    test('quien ya tiene cuenta no recibe la invitación a registrarse', () => {
        const markup = renderToStaticMarkup(
            <CallsBoard calls={[]} total={0} signedIn />,
        );

        expect(markup).not.toContain('href="/register"');
        expect(markup).toContain('mantener su perfil al día');
    });

    test('el contador usa singular, plural y el caso vacío', () => {
        expect(openCallsText(0)).toBe(
            'Hoy no hay convocatorias recibiendo postulaciones.',
        );
        expect(openCallsText(1)).toBe(
            'Hoy hay 1 convocatoria recibiendo postulaciones.',
        );
        expect(openCallsText(5)).toBe(
            'Hoy hay 5 convocatorias recibiendo postulaciones.',
        );
    });
});
