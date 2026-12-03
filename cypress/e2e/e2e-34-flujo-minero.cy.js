/**
 * E2E-34 · Postulación, evaluación inicial y preselección en la versión minera (Fase 2B, R-20 y R-21).
 *
 * Recorrido real: un postulante postula a una vacante minera vigente; RR. HH. inicia la evaluación inicial, registra
 * los puntajes (con validación y corrección tras el error) y decide la preselección con su justificación; el
 * postulante ve el resultado sin puntajes, sin justificación y sin anuncio de contratación. También comprueba que se
 * rechazan las transiciones inválidas y los reenvíos, que cerrar la recepción no impide evaluar, que lo excluido de la
 * versión minera responde 404 y que los roles heredados y otras organizaciones no operan. Datos ficticios
 * (CastorDemoFlowSeeder); los casos van encadenados sobre una restauración.
 */
const DRAFT = 'Supervisor(a) de Seguridad y Salud Ocupacional (ficticia)';
const CLOSED = 'Técnico(a) de Mantenimiento Mecánico (ficticia)';
const CANDIDATE = 'Ana Quispe (ficticia)';
const JUSTIFICATION =
    'Experiencia acreditada en supervisión de seguridad (decisión E2E, ficticia).';

const noPageOverflow = () =>
    cy.document().then((doc) => {
        expect(
            doc.documentElement.scrollWidth,
            'ancho del documento',
        ).to.be.at.most(doc.documentElement.clientWidth);
    });

const insideView = (selector) =>
    cy.get(selector).each(($el) => {
        const rect = $el[0].getBoundingClientRect();
        const vw = $el[0].ownerDocument.documentElement.clientWidth;
        expect(rect.width, selector).to.be.greaterThan(0);
        expect(rect.left, selector).to.be.at.least(0);
        expect(rect.right, selector).to.be.at.most(vw);
    });

const openVacancy = (title) => {
    cy.visit('/vacantes');
    cy.contains('[data-cy="vacancy-row"]', title)
        .find('[data-cy="vacancy-link"]')
        .click();
    cy.dataCy('page-title').should('contain', title);
};

const openApplication = (title, candidate) => {
    openVacancy(title);
    cy.dataCy('vacancy-applications').click();
    cy.contains('[data-cy="application-row"]', candidate)
        .find('[data-cy="application-link"]')
        .click();
    cy.dataCy('page-title').should('contain', candidate);
};

describe('E2E-34 · Evaluación inicial y preselección', () => {
    before(() => {
        cy.resetDatabase();
    });

    // First, on the restored data: the main vacancy has one application in each implemented stage.
    it('los reportes de RR. HH. cuentan las etapas mineras sin mezclar organizaciones', () => {
        cy.fixture('demo').then(({ mining }) => {
            const main = mining.vacancies.main;

            cy.loginAs('hrCastor');
            cy.visit(`/reportes?vacante=${main.id}`);
            cy.dataCy('kpi-applications').should(
                'have.attr',
                'data-value',
                '5',
            );
            // Only the mining «Preseleccionado» reached the preselection; «No preseleccionado» did not.
            cy.dataCy('kpi-reached-shortlist')
                .should('have.attr', 'data-value', '1')
                .and('contain', '20 %');
            cy.dataCy('kpi-in-assessment').should(
                'have.attr',
                'data-value',
                '2',
            );
            [
                ['postulado', '1'],
                ['evaluacion_inicial', '2'],
                ['preseleccionado_final', '1'],
                ['no_preseleccionado_final', '1'],
            ].forEach(([status, count]) =>
                cy
                    .get(`[data-cy=chart-status-row][data-status=${status}]`)
                    .should('have.attr', 'data-count', count),
            );
            cy.dataCy('report-by-vacancy').should('contain', main.title);

            cy.loginAs('hrOrgB');
            cy.visit('/reportes');
            cy.dataCy('report-by-vacancy')
                .should('contain', mining.vacancies.demoB.title)
                .and('not.contain', main.title);
        });
    });

    it('el postulante postula a una vacante minera vigente', () => {
        cy.loginAs('hrCastor');
        openVacancy(DRAFT);
        cy.dataCy('publish-vacancy').click();
        cy.get('[data-cy="status-badge"][data-status="publicada"]').should(
            'exist',
        );

        cy.loginAs('candidateMinero1');
        cy.visit('/empleos');
        cy.contains('[data-cy="job-card"]', DRAFT)
            .find('[data-cy="job-detail-link"]')
            .click();
        cy.dataCy('apply-button').click();

        cy.location('pathname').should('match', /^\/mis-postulaciones\/\d+$/);
        cy.get('[data-cy="status-badge"][data-status="postulado"]').should(
            'exist',
        );
    });

    it('RR. HH. evalúa, corrige el error de validación y decide con justificación', () => {
        cy.loginAs('hrCastor');
        openApplication(DRAFT, CANDIDATE);

        cy.dataCy('initial-evaluation-form').should('not.exist');
        cy.dataCy('start-initial-evaluation').click();
        cy.get(
            '[data-cy="status-badge"][data-status="evaluacion_inicial"]',
        ).should('exist');

        // A score above the range: visible error, the form stays usable (L-09) and the value is corrected.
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
        cy.dataCy('initial-evaluation-form').should('not.have.attr', 'inert');
        cy.get('[data-cy="initial-score-row"] input[type="number"]')
            .first()
            .focus()
            .clear()
            .type('17');
        cy.dataCy('record-initial-evaluation').click();

        cy.dataCy('initial-evaluation-result').should('be.visible');
        cy.dataCy('initial-score')
            .should('have.length', 2)
            .first()
            .should('contain', '17');
        // Recording the evaluation does not preselect.
        cy.get(
            '[data-cy="status-badge"][data-status="evaluacion_inicial"]',
        ).should('exist');

        cy.dataCy('decide-preselection').click();
        cy.get('#justification-error').should('be.visible');
        cy.dataCy('decision-preseleccionado_final').check();
        cy.dataCy('decision-justification').type(JUSTIFICATION);
        cy.dataCy('decide-preselection').click();

        cy.dataCy('preselection-decision')
            .should('contain', JUSTIFICATION)
            .and('contain', 'RR. HH. El Castor (demo)');
        cy.get(
            '[data-cy="status-badge"][data-status="preseleccionado_final"]',
        ).should('exist');
        cy.dataCy('status-timeline').should('contain', JUSTIFICATION);
    });

    it('el postulante ve el resultado sin puntajes, justificación ni anuncio de contratación', () => {
        cy.loginAs('candidateMinero1');
        cy.visit('/mis-postulaciones');
        cy.contains(DRAFT).click();

        cy.get(
            '[data-cy="status-badge"][data-status="preseleccionado_final"]',
        ).should('exist');
        cy.get('body')
            .should('not.contain', JUSTIFICATION)
            .and('not.contain', '17 /');

        cy.waitForQueue();
        cy.visit('/notificaciones');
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

    it('rechaza transiciones inválidas, reenvíos y lo que está fuera de la versión minera', () => {
        cy.loginAs('hrCastor');
        openApplication(DRAFT, CANDIDATE);

        cy.location('pathname').then((path) => {
            cy.appRequest('POST', `${path}/preseleccion`, {
                decision: 'no_preseleccionado_final',
                justification: 'Reenvío que no debe registrarse (E2E).',
            }).then((response) => {
                expect(response.status).to.eq(422);
                expect(response.body.message).to.contain('ya fue decidida');
            });
            cy.appRequest('POST', `${path}/evaluacion-inicial/iniciar`)
                .its('status')
                .should('eq', 422);
            cy.appRequest('POST', `${path}/preseleccionar`)
                .its('status')
                .should('eq', 404);
            cy.appRequest('POST', `${path}/evaluaciones`)
                .its('status')
                .should('eq', 404);
        });

        cy.fixture('demo').then(({ mining }) => {
            // Decision without an initial evaluation.
            cy.appRequest(
                'POST',
                `/postulaciones/${mining.applications.submitted.id}/preseleccion`,
                {
                    decision: 'preseleccionado_final',
                    justification: 'Intento sin evaluación inicial (E2E).',
                },
            ).then((response) => {
                expect(response.status).to.eq(422);
                expect(response.body.message).to.contain(
                    'Registre la evaluación inicial',
                );
            });
            cy.request({
                url: `/vacantes/${mining.vacancies.main.id}/comparacion`,
                failOnStatusCode: false,
            })
                .its('status')
                .should('eq', 404);
        });

        // No rejected request added an event: the file still shows the three real ones.
        cy.reload();
        cy.dataCy('status-timeline').find('li').should('have.length', 3);
    });

    it('cerrar la recepción no impide evaluar a quien ya postuló', () => {
        cy.loginAs('hrCastor');
        openApplication(CLOSED, CANDIDATE);

        cy.get('[data-cy="initial-score-row"] input[type="number"]').each(
            ($input) => cy.wrap($input).type('12'),
        );
        cy.dataCy('record-initial-evaluation').click();
        cy.dataCy('initial-evaluation-result').should('be.visible');
        cy.dataCy('decision-no_preseleccionado_final').check();
        cy.dataCy('decision-justification').type(
            'La experiencia no corresponde al equipo de la vacante (E2E, ficticio).',
        );
        cy.dataCy('decide-preselection').click();
        cy.get(
            '[data-cy="status-badge"][data-status="no_preseleccionado_final"]',
        ).should('exist');
    });

    it('los roles heredados, el administrador y otras organizaciones no operan', () => {
        cy.loginAs('approver');
        cy.visit('/dashboard');
        cy.dataCy('legacy-role-notice').should('be.visible');
        cy.dataCy('nav-vacancies').should('not.exist');
        cy.request({ url: '/vacantes', failOnStatusCode: false })
            .its('status')
            .should('eq', 403);

        cy.loginAs('evaluator');
        cy.request({ url: '/mis-evaluaciones', failOnStatusCode: false })
            .its('status')
            .should('be.oneOf', [403, 404]);

        cy.loginAs('admin');
        cy.request({ url: '/vacantes', failOnStatusCode: false })
            .its('status')
            .should('eq', 403);

        cy.loginAs('hrCastor');
        cy.fixture('demo').then(({ mining }) => {
            cy.request({
                url: `/vacantes/${mining.vacancies.demoB.id}`,
                failOnStatusCode: false,
            })
                .its('status')
                .should('eq', 404);
            cy.request({
                url: `/postulaciones/${mining.applications.demoB.id}`,
                failOnStatusCode: false,
            })
                .its('status')
                .should('eq', 404);
        });
    });

    [360, 768, 1366].forEach((width) => {
        it(`el expediente minero cabe y se usa a ${width} px`, () => {
            cy.viewport(width, 800);
            cy.loginAs('hrCastor');

            cy.fixture('demo').then(({ mining }) => {
                // Evaluation recorded, decision pending: the decision form is on screen.
                cy.visit(`/postulaciones/${mining.applications.evaluated.id}`);
                noPageOverflow();
                insideView('[data-cy="decide-preselection"]');
                insideView('[data-cy="decision-justification"]');
                insideView('[data-cy="initial-score"]');

                // Initial evaluation started: the scores form is on screen.
                cy.visit(
                    `/postulaciones/${mining.applications.inEvaluation.id}`,
                );
                noPageOverflow();
                insideView('[data-cy="record-initial-evaluation"]');
                insideView(
                    '[data-cy="initial-score-row"] input[type="number"]',
                );
                cy.get('[data-cy="initial-score-row"] input[type="number"]')
                    .first()
                    .focus();
                cy.focused().should('have.attr', 'type', 'number');

                // The listing may scroll horizontally inside its own labelled region (never the page); every
                // action stays reachable: focusing it brings it into view.
                cy.visit(`/vacantes/${mining.vacancies.main.id}/postulaciones`);
                noPageOverflow();
                cy.dataCy('applications-table')
                    .closest('[role="region"]')
                    .should('have.attr', 'tabindex', '0');
                insideView('[data-cy="application-code-link"]');
                cy.get('[data-cy="application-link"]').each(($link) => {
                    cy.wrap($link).focus();
                    cy.focused().then(($focused) => {
                        const rect = $focused[0].getBoundingClientRect();
                        const vw =
                            $focused[0].ownerDocument.documentElement
                                .clientWidth;
                        expect(rect.left, 'enlace enfocado').to.be.at.least(0);
                        expect(rect.right, 'enlace enfocado').to.be.at.most(vw);
                    });
                });
            });
        });
    });
});
