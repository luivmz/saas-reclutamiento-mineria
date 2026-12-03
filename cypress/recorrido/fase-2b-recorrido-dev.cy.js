/**
 * Recorrido real de la Fase 2B sobre la aplicación de DESARROLLO de El Castor (puerto publicado 8180).
 *
 * No es una prueba de regresión ni forma parte de ninguna suite (está fuera de `cypress/e2e`): no usa los endpoints
 * /__e2e, no reinicia la base e inicia sesión siempre por la interfaz. Crea datos ficticios nuevos con un sufijo único
 * (vacante y postulante), sin tocar los datos demo de cada etapa. Se lanza a mano; el comando está en
 * docs/DireccionProyectos/auditoria-adaptacion-mineria/FASE_2B_FLUJO_RECLUTAMIENTO.md.
 */
const RUN = Date.now().toString(36).slice(-5);
const TITLE = `Ayudante de Perforación (recorrido ${RUN}, ficticio)`;
const AREA = 'Perforación y Voladura';
const PASSWORD = Cypress.env('DEMO_PASSWORD');
const HR = 'rrhh@elcastor.test';
const OTHER_CANDIDATE = 'postulante.minero4@correo.test';
const LATE_CANDIDATE = 'postulante.minero5@correo.test';
const NEW_CANDIDATE = {
    name: `Postulante Recorrido ${RUN} (ficticio)`,
    email: `postulante.recorrido.${RUN}@correo.test`,
    password: `Recorrido-${RUN}-ficticia`,
};
const JUSTIFICATION =
    'Acredita experiencia en perforación y cumple los requisitos (recorrido, ficticio).';
const JUSTIFICATION_NO =
    'La experiencia declarada no corresponde a perforación (recorrido, ficticio).';
const WIDTHS = [
    [360, 800],
    [768, 1024],
    [1366, 900],
];

const state = {};

const inDays = (days) =>
    new Date(Date.now() + days * 86400000).toISOString().slice(0, 10);

const login = (email, password = PASSWORD) => {
    cy.clearAllCookies();
    cy.visit('/login');
    cy.dataCy('login-email').type(email);
    cy.dataCy('login-password').type(password, { log: false });
    cy.dataCy('login-submit').click();
    cy.location('pathname').should('eq', '/dashboard');
};

const status = (value) =>
    cy.get(`[data-cy="status-badge"][data-status="${value}"]`).should('exist');

// Each modified screen at 360, 768 and 1366 px: no horizontal page scroll, the key controls inside the width, and a
// full-page capture as evidence.
const atWidths = (name, selectors = []) =>
    WIDTHS.forEach(([width, height]) => {
        cy.viewport(width, height);
        cy.get('main').should('be.visible');
        cy.document().then((doc) => {
            const root = doc.documentElement;

            expect(
                root.scrollWidth - root.clientWidth,
                `desborde horizontal de ${name} a ${width} px`,
            ).to.be.lessThan(2);
        });
        selectors.forEach((selector) =>
            cy.get(selector).each(($el) => {
                const rect = $el[0].getBoundingClientRect();
                const vw = $el[0].ownerDocument.documentElement.clientWidth;

                expect(rect.left, `${selector} a ${width} px`).to.be.at.least(
                    0,
                );
                expect(rect.right, `${selector} a ${width} px`).to.be.at.most(
                    vw,
                );
            }),
        );
        cy.screenshot(`${name}-${width}`, { capture: 'fullPage' });
    });

const expectStatus = (method, url, expected, body = {}) =>
    cy
        .appRequest(method, url, body)
        .its('status')
        .should(Array.isArray(expected) ? 'be.oneOf' : 'eq', expected);

describe('Recorrido real de la Fase 2B (aplicación de desarrollo)', () => {
    it('1. RR. HH. crea la vacante directamente, con sus validaciones, y la publica', () => {
        login(HR);
        cy.visit('/vacantes');
        cy.dataCy('nav-job-requests').should('not.exist');
        cy.dataCy('new-vacancy').click();
        cy.dataCy('vacancy-job-request').should('not.exist');
        atWidths('01-formulario-vacante', ['[data-cy="save-vacancy"]']);

        cy.viewport(1366, 900);
        cy.dataCy('save-vacancy').click();
        cy.get('#closes_at-error').should('contain', 'obligatoria');
        ['title', 'area', 'location', 'summary'].forEach((field) =>
            cy.get(`#${field}-error`).should('be.visible'),
        );
        cy.screenshot('02-validaciones-vacante', { capture: 'fullPage' });

        cy.dataCy('vacancy-title').type(TITLE);
        cy.dataCy('vacancy-area').type(AREA);
        cy.dataCy('vacancy-summary').type(
            'Apoyo en la perforación de taladros de la unidad minera (convocatoria ficticia).',
        );
        cy.dataCy('vacancy-location').type(
            'Unidad minera El Castor (ficticia)',
        );
        cy.dataCy('vacancy-contract-type').select('plazo_fijo');
        cy.dataCy('vacancy-positions').clear().type('2');
        cy.dataCy('vacancy-closes-at').type(inDays(15));
        cy.dataCy('profile-education').type('Secundaria completa (ficticio)');
        cy.dataCy('profile-experience').type(
            'Un año en perforación (ficticio)',
        );
        cy.dataCy('profile-functions').type(
            'Apoyo al perforista y control de aceros (ficticio).',
        );
        cy.dataCy('profile-competencies').type(
            'Seguridad y trabajo en equipo (ficticio).',
        );
        cy.dataCy('save-vacancy').click();

        cy.location('pathname')
            .should('match', /^\/vacantes\/\d+$/)
            .then((path) => {
                state.vacancy = Number(path.split('/').pop());
            });
        cy.dataCy('validation-ok').should('be.visible');
        cy.dataCy('publish-vacancy').click();
        status('publicada');
        cy.dataCy('vacancy-comparison').should('not.exist');
        cy.dataCy('operational-risk-panel').should('not.exist');
        atWidths('03-ficha-vacante-publicada', ['[data-cy="close-reception"]']);
    });

    it('2. La convocatoria aparece en el portal público y se filtra por área', () => {
        cy.visit('/empleos');
        cy.dataCy('jobs-filters-toggle').then(($toggle) => {
            if ($toggle.is(':visible')) {
                cy.wrap($toggle).click();
            }
        });
        cy.dataCy('jobs-filter-area').select(AREA);
        cy.dataCy('jobs-submit').click();
        cy.location('search').should('contain', 'area=');
        cy.contains('[data-cy="job-card"]', TITLE).should('be.visible');
        atWidths('04-portal-filtro-area', ['[data-cy="job-card"]']);
    });

    it('3. Un postulante nuevo se registra, completa su perfil y postula', () => {
        cy.clearAllCookies();
        cy.visit('/register');
        cy.dataCy('register-name').type(NEW_CANDIDATE.name);
        cy.dataCy('register-email').type(NEW_CANDIDATE.email);
        cy.dataCy('register-password').type(NEW_CANDIDATE.password, {
            log: false,
        });
        cy.dataCy('register-password-confirmation').type(
            NEW_CANDIDATE.password,
            { log: false },
        );
        cy.dataCy('register-submit').click();
        cy.location('pathname').should('not.eq', '/register');

        cy.visit(`/empleos/${state.vacancy}`);
        cy.dataCy('complete-profile').click();
        cy.location('pathname').should('eq', '/mi-perfil');
        cy.dataCy('profile-phone').type('900000077');
        cy.dataCy('profile-city').type('Cerro de Pasco');
        cy.dataCy('profile-education-level').select(2);
        cy.dataCy('profile-years').type('1');
        cy.dataCy('profile-title').type('Ayudante de perforación (ficticio)');
        cy.dataCy('save-profile').click();
        cy.dataCy('cv-input').selectFile('cypress/fixtures/cv-ficticio.pdf');
        cy.dataCy('upload-cv').click();
        cy.dataCy('profile-complete').should('be.visible');

        cy.visit(`/empleos/${state.vacancy}`);
        cy.dataCy('apply-button').click();
        cy.location('pathname')
            .should('match', /^\/mis-postulaciones\/\d+$/)
            .then((path) => {
                state.application = Number(path.split('/').pop());
            });
        status('postulado');
    });

    it('4. Un postulante con cuenta también postula antes del cierre', () => {
        login(OTHER_CANDIDATE);
        cy.visit(`/empleos/${state.vacancy}`);
        cy.dataCy('apply-button').click();
        cy.location('pathname')
            .should('match', /^\/mis-postulaciones\/\d+$/)
            .then((path) => {
                state.otherApplication = Number(path.split('/').pop());
            });
        status('postulado');
    });

    it('5. RR. HH. inicia y registra la evaluación inicial y preselecciona con justificación', () => {
        login(HR);
        cy.visit(`/vacantes/${state.vacancy}/postulaciones`);
        atWidths('05-lista-postulaciones', [
            '[data-cy="application-code-link"]',
        ]);
        cy.viewport(1366, 900);

        cy.visit(`/postulaciones/${state.application}`);
        cy.dataCy('initial-evaluation-form').should('not.exist');
        cy.dataCy('start-initial-evaluation').click();
        status('evaluacion_inicial');

        cy.get('[data-cy="initial-score-row"] input[type="number"]')
            .first()
            .type('25');
        cy.get('[data-cy="initial-score-row"] input[type="number"]')
            .last()
            .type('14');
        cy.dataCy('record-initial-evaluation').click();
        cy.get('[data-cy="initial-score-row"] [role="alert"]').should(
            'be.visible',
        );
        cy.screenshot('06-evaluacion-con-error', { capture: 'fullPage' });
        cy.get('[data-cy="initial-score-row"] input[type="number"]')
            .first()
            .clear()
            .type('17');
        cy.dataCy('record-initial-evaluation').click();
        cy.dataCy('initial-evaluation-result').should('be.visible');
        // Recording the evaluation does not preselect anybody.
        status('evaluacion_inicial');

        cy.dataCy('decide-preselection').click();
        cy.get('#justification-error').should('be.visible');
        cy.dataCy('decision-preseleccionado_final').check();
        cy.dataCy('decision-justification').type(JUSTIFICATION);
        cy.dataCy('decide-preselection').click();
        status('preseleccionado_final');
        cy.dataCy('preselection-decision')
            .should('contain', JUSTIFICATION)
            .and('contain', 'RR. HH. El Castor (demo)');
        cy.dataCy('status-timeline')
            .should('contain', JUSTIFICATION)
            .find('li')
            .should('have.length', 3);
        atWidths('07-expediente-preseleccionado', [
            '[data-cy="preselection-decision"]',
        ]);
    });

    it('6. El postulante ve su estado sin puntajes, sin justificación y sin anuncio de contratación', () => {
        login(NEW_CANDIDATE.email, NEW_CANDIDATE.password);
        cy.visit(`/mis-postulaciones/${state.application}`);
        status('preseleccionado_final');
        cy.get('body')
            .should('not.contain', JUSTIFICATION)
            .and('not.contain', '17 /');
        atWidths('08-mi-postulacion');

        // The notification goes through the real queue worker of the development app.
        const notified = (attempt = 0) => {
            cy.visit('/notificaciones');
            cy.get('main').then(($main) => {
                if (
                    !$main.text().includes('fue preseleccionada') &&
                    attempt < 10
                ) {
                    cy.wait(2000);
                    notified(attempt + 1);
                }
            });
        };
        notified();
        cy.contains('fue preseleccionada para la siguiente etapa').should(
            'exist',
        );
        cy.contains('no es una oferta de empleo ni una contratación').should(
            'exist',
        );
        cy.get('body')
            .invoke('text')
            .should('not.match', /contratad[oa]|bienvenid[oa] al equipo/i);
    });

    it('7. Cerrar la recepción impide nuevas postulaciones, pero no evaluar a quien ya postuló', () => {
        login(HR);
        cy.visit(`/vacantes/${state.vacancy}`);
        cy.dataCy('close-reception').click();
        cy.dataCy('confirm-close-reception').click();
        status('recepcion_cerrada');
        cy.dataCy('reception-closed-notice').should('be.visible');
        cy.screenshot('09-recepcion-cerrada', { capture: 'fullPage' });

        cy.clearAllCookies();
        cy.visit('/empleos');
        cy.get('main').should('not.contain', TITLE);
        cy.request({
            url: `/empleos/${state.vacancy}`,
            failOnStatusCode: false,
        })
            .its('status')
            .should('eq', 404);

        login(LATE_CANDIDATE);
        cy.appRequest('POST', `/empleos/${state.vacancy}/postular`).then(
            (response) => {
                expect(response.status).to.be.oneOf([404, 422]);
            },
        );
        cy.visit('/mis-postulaciones');
        cy.get('main').should('not.contain', TITLE);

        login(HR);
        cy.visit(`/postulaciones/${state.otherApplication}`);
        cy.dataCy('start-initial-evaluation').click();
        status('evaluacion_inicial');
        cy.get('[data-cy="initial-score-row"] input[type="number"]').each(
            ($input) => cy.wrap($input).type('12'),
        );
        cy.dataCy('record-initial-evaluation').click();
        cy.dataCy('initial-evaluation-result').should('be.visible');
        cy.dataCy('decision-no_preseleccionado_final').check();
        cy.dataCy('decision-justification').type(JUSTIFICATION_NO);
        cy.dataCy('decide-preselection').click();
        status('no_preseleccionado_final');
        cy.dataCy('status-timeline')
            .should('contain', JUSTIFICATION_NO)
            .find('li')
            .should('have.length', 3);
        cy.screenshot('10-no-preseleccionado-tras-cierre', {
            capture: 'fullPage',
        });
    });

    it('8. Las funciones excluidas y los accesos indebidos se bloquean también por URL directa', () => {
        const vacancy = state.vacancy;
        const application = state.application;

        login(HR);
        [
            '/requerimientos',
            '/requerimientos/crear',
            `/vacantes/${vacancy}/comparacion`,
            `/vacantes/${vacancy}/riesgo-operacional`,
            '/mis-evaluaciones',
        ].forEach((url) =>
            cy
                .request({ url, failOnStatusCode: false })
                .its('status')
                .should('eq', 404),
        );
        [
            `/postulaciones/${application}/preseleccionar`,
            `/postulaciones/${application}/descartar`,
            `/postulaciones/${application}/evaluaciones`,
            `/postulaciones/${application}/entrevistas`,
            `/vacantes/${vacancy}/decision`,
            `/vacantes/${vacancy}/seleccion`,
            `/vacantes/${vacancy}/cerrar`,
        ].forEach((url) => expectStatus('POST', url, 404));
        // A decided application does not change again.
        expectStatus(
            'POST',
            `/postulaciones/${application}/preseleccion`,
            422,
            {
                decision: 'no_preseleccionado_final',
                justification: 'Reenvío que no debe registrarse (recorrido).',
            },
        );

        login('admin@elcastor.test');
        ['/vacantes', `/postulaciones/${application}`, '/reportes'].forEach(
            (url) =>
                cy
                    .request({ url, failOnStatusCode: false })
                    .its('status')
                    .should('eq', 403),
        );

        login('direccion@andino.test');
        cy.dataCy('legacy-role-notice').should('be.visible');
        ['/vacantes', '/auditoria', `/postulaciones/${application}`].forEach(
            (url) =>
                cy
                    .request({ url, failOnStatusCode: false })
                    .its('status')
                    .should('eq', 403),
        );

        login('evaluador@andino.test');
        cy.request({ url: '/mis-evaluaciones', failOnStatusCode: false })
            .its('status')
            .should('eq', 403);

        login('rrhh@demob.test');
        [`/vacantes/${vacancy}`, `/postulaciones/${application}`].forEach(
            (url) =>
                cy
                    .request({ url, failOnStatusCode: false })
                    .its('status')
                    .should('eq', 404),
        );
        expectStatus(
            'POST',
            `/postulaciones/${state.otherApplication}/evaluacion-inicial/iniciar`,
            [403, 404],
        );

        login(NEW_CANDIDATE.email, NEW_CANDIDATE.password);
        ['/vacantes', `/postulaciones/${application}`].forEach((url) =>
            cy
                .request({ url, failOnStatusCode: false })
                .its('status')
                .should('eq', 403),
        );
        cy.request({
            url: `/mis-postulaciones/${state.otherApplication}`,
            failOnStatusCode: false,
        })
            .its('status')
            .should('be.oneOf', [403, 404]);

        cy.clearAllCookies();
        cy.request({ url: '/vacantes', followRedirect: false })
            .its('redirectedToUrl')
            .should('match', /\/login$/);
    });
});
