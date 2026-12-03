/**
 * E2E-30 · Funcionalidad experimental desactivada (suite predeterminada de El Castor).
 *
 * Contraparte de E2E-21. Con EXPERIMENTAL_EVIDENCIAS=false (evidencias F37 y ayuda documental ML-02 apagadas,
 * como exige la suite predeterminada), comprueba en la aplicación real, sin simular la configuración, que:
 *  - ni el expediente de RR. HH. y Dirección ni la sesión del evaluador asignado ofrecen el acceso a evidencias;
 *  - las rutas experimentales de la postulación responden 404, también la de escritura con un token CSRF válido
 *    (un control positivo demuestra que el token se acepta, así que el 404 no oculta un 419).
 *
 * La misma postulación (POS-00003) es la que E2E-21 usa con la bandera encendida.
 */
const POSTULACION = 3;
const EXPEDIENTE = `/postulaciones/${POSTULACION}`;
const EVIDENCIAS = `${EXPEDIENTE}/evidencias`;

const csrfHeaders = () =>
    cy.getCookie('XSRF-TOKEN').then((cookie) => {
        if (cookie === null) {
            throw new Error(
                'Falta la cookie XSRF-TOKEN: no se puede enviar un token CSRF válido.',
            );
        }

        return {
            'X-XSRF-TOKEN': decodeURIComponent(cookie.value),
            Accept: 'text/html',
        };
    });

// Fase 2B: en la versión minera Dirección y el evaluador son roles heredados que no operan (403); la suite «heredada»
// comprueba su vista. En su lugar se comprueba el expediente minero de RR. HH.
const minero = Cypress.env('CASTOR_FLUJO_MINERO') !== false;

describe('E2E-30 · Funcionalidad experimental desactivada', () => {
    before(() => {
        cy.resetDatabase();
    });

    it('RR. HH. no ve el acceso a evidencias en el expediente', () => {
        cy.loginAs('hr');
        cy.visit(EXPEDIENTE);

        cy.dataCy('application-cv').should('be.visible');
        cy.dataCy('open-evidence').should('not.exist');
    });

    it('Dirección no ve el acceso a evidencias en el expediente', () => {
        cy.loginAs('approver');

        if (minero) {
            cy.request({ url: EXPEDIENTE, failOnStatusCode: false })
                .its('status')
                .should('eq', 403);

            return;
        }
        cy.visit(EXPEDIENTE);

        cy.dataCy('application-cv').should('be.visible');
        cy.dataCy('open-evidence').should('not.exist');
    });

    it('el evaluador asignado no ve el acceso a evidencias en su sesión', () => {
        cy.loginAs('evaluator');

        if (minero) {
            cy.request({ url: '/mis-evaluaciones', failOnStatusCode: false })
                .its('status')
                .should('be.oneOf', [403, 404]);

            return;
        }
        cy.visit('/mis-evaluaciones');
        cy.dataCy('open-assignment').first().click();

        cy.dataCy('session-cv').should('be.visible');
        cy.dataCy('open-evidence').should('not.exist');
    });

    (minero ? it : it.skip)(
        'RR. HH. no ve el acceso a evidencias en un expediente minero',
        () => {
            cy.loginAs('hrCastor');
            cy.fixture('demo').then(({ mining }) => {
                cy.visit(`/postulaciones/${mining.applications.evaluated.id}`);
                cy.dataCy('application-cv').should('be.visible');
                cy.dataCy('initial-evaluation-panel').should('be.visible');
                cy.dataCy('open-evidence').should('not.exist');
                cy.request({
                    url: `/postulaciones/${mining.applications.evaluated.id}/evidencias`,
                    failOnStatusCode: false,
                })
                    .its('status')
                    .should('eq', 404);
            });
        },
    );

    it('las rutas de consulta de evidencias responden 404', () => {
        cy.loginAs('hr');

        [EVIDENCIAS, `${EVIDENCIAS}/historial`].forEach((url) => {
            cy.request({ url, failOnStatusCode: false })
                .its('status')
                .should('eq', 404);
        });
    });

    it('la ruta de registro responde 404 con un token CSRF válido', () => {
        cy.loginAs('hr');
        cy.visit(EXPEDIENTE);

        csrfHeaders().then((headers) => {
            // Control positivo: el mismo token es aceptado por una ruta normal (no responde 419).
            cy.request({
                method: 'POST',
                url: '/notificaciones/leer-todas',
                headers,
                followRedirect: false,
                failOnStatusCode: false,
            })
                .its('status')
                .should('be.oneOf', [302, 303]);

            cy.request({
                method: 'POST',
                url: EVIDENCIAS,
                headers,
                body: {
                    type: 'certificado',
                    source: 'documento_presentado',
                    description: '[SINTÉTICO] intento con la bandera apagada',
                },
                followRedirect: false,
                failOnStatusCode: false,
            })
                .its('status')
                .should('eq', 404);
        });
    });
});
