/**
 * E2E-33 · Vacantes de la versión minera (Fase 2B, R-05 a R-07).
 *
 * RR. HH. de El Castor crea una vacante directamente, sin requerimiento ni aprobación previa, con cargo, área,
 * ubicación, requisitos y fecha límite obligatoria; la publica; la convocatoria aparece en el portal y se filtra por
 * área; publicada, solo cambian la descripción y la fecha límite; y al cerrar la recepción sale del portal y no admite
 * postulaciones. Los datos son ficticios (CastorDemoFlowSeeder). Los casos van encadenados sobre una restauración.
 */
const TITLE = 'Operador(a) de Grúa Telescópica (E2E-33, ficticio)';
const AREA = 'Izaje y Maniobras';

const inDays = (days) =>
    new Date(Date.now() + days * 86400000).toISOString().slice(0, 10);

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

describe('E2E-33 · Vacantes de la versión minera', () => {
    before(() => {
        cy.resetDatabase();
    });

    it('RR. HH. opera vacantes sin requerimientos', () => {
        cy.loginAs('hrCastor');
        cy.visit('/dashboard');

        cy.dataCy('nav-vacancies').should('be.visible');
        cy.dataCy('nav-job-requests').should('not.exist');
        cy.request({ url: '/requerimientos', failOnStatusCode: false })
            .its('status')
            .should('eq', 404);
    });

    it('crea una vacante directa con sus validaciones y la publica', () => {
        cy.loginAs('hrCastor');
        cy.visit('/vacantes');
        cy.dataCy('new-vacancy').click();

        cy.dataCy('vacancy-job-request').should('not.exist');
        cy.dataCy('vacancy-target-completion-at').should('not.exist');

        cy.dataCy('save-vacancy').click();
        cy.get('#closes_at-error').should('contain', 'obligatoria');
        ['title', 'area', 'location', 'summary'].forEach((field) =>
            cy.get(`#${field}-error`).should('be.visible'),
        );

        cy.dataCy('vacancy-title').type(TITLE);
        cy.dataCy('vacancy-area').type(AREA);
        cy.dataCy('vacancy-summary').type(
            'Operación de grúa telescópica en la unidad minera (convocatoria ficticia).',
        );
        cy.dataCy('vacancy-location').type(
            'Unidad minera El Castor (ficticia)',
        );
        cy.dataCy('vacancy-contract-type').select('plazo_fijo');
        cy.dataCy('vacancy-positions').clear().type('1');
        cy.dataCy('vacancy-closes-at').type(inDays(20));
        cy.dataCy('profile-education').type('Secundaria completa (ficticio)');
        cy.dataCy('profile-experience').type(
            'Dos años operando grúas (ficticio)',
        );
        cy.dataCy('profile-functions').type(
            'Izaje de cargas según el plan (ficticio).',
        );
        cy.dataCy('profile-competencies').type(
            'Seguridad y comunicación (ficticio).',
        );
        cy.dataCy('criterion-stage-0').should('be.disabled');
        cy.dataCy('save-vacancy').click();

        cy.location('pathname').should('match', /^\/vacantes\/\d+$/);
        cy.dataCy('page-title').should('contain', TITLE);
        cy.dataCy('validation-ok').should('be.visible');
        cy.dataCy('publish-vacancy').click();
        cy.get('[data-cy="status-badge"][data-status="publicada"]').should(
            'exist',
        );
        cy.dataCy('vacancy-comparison').should('not.exist');
    });

    it('la convocatoria aparece en el portal y se filtra por área', () => {
        cy.clearAllCookies();
        cy.visit('/empleos');
        cy.dataCy('jobs-filters-toggle').then(($toggle) => {
            if ($toggle.is(':visible')) {
                cy.wrap($toggle).click();
            }
        });
        cy.dataCy('jobs-filter-area').select(AREA);
        cy.dataCy('jobs-submit').click();

        cy.location('search').should('contain', 'area=');
        cy.dataCy('job-card').should('have.length', 1).and('contain', TITLE);
    });

    it('publicada, solo cambian la descripción y la fecha límite', () => {
        cy.loginAs('hrCastor');
        openVacancy(TITLE);
        cy.dataCy('edit-vacancy').click();

        cy.dataCy('vacancy-published-rules').should('be.visible');
        cy.dataCy('vacancy-title').should('be.disabled');
        cy.dataCy('vacancy-area').should('be.disabled');
        cy.dataCy('add-criterion').should('be.disabled');
        cy.dataCy('vacancy-summary')
            .clear()
            .type('Descripción corregida tras la publicación (ficticia).');
        cy.dataCy('vacancy-closes-at').clear().type(inDays(25));
        cy.dataCy('save-vacancy').click();

        cy.location('pathname').should('match', /^\/vacantes\/\d+$/);
        cy.contains('Descripción corregida tras la publicación').should(
            'be.visible',
        );

        // A manual request that also changes a fixed field is refused by the server.
        cy.location('pathname').then((path) => {
            cy.appRequest('PUT', path, {
                summary: 'Intento.',
                closes_at: inDays(30),
                title: 'Cargo cambiado',
            }).then((response) => {
                expect(response.status).to.eq(422);
                expect(response.body.errors).to.have.property('title');
            });
        });
    });

    it('cerrar la recepción la retira del portal e impide postular', () => {
        cy.loginAs('hrCastor');
        openVacancy(TITLE);
        cy.location('pathname').then((path) => {
            const id = path.split('/').pop();

            cy.dataCy('close-reception').click();
            cy.dataCy('confirm-close-reception').click();
            cy.dataCy('reception-closed-notice').should('be.visible');
            cy.get(
                '[data-cy="status-badge"][data-status="recepcion_cerrada"]',
            ).should('exist');

            cy.request({ url: `/empleos/${id}`, failOnStatusCode: false })
                .its('status')
                .should('eq', 404);

            cy.loginAs('candidateMinero2');
            cy.visit('/empleos');
            cy.appRequest('POST', `/empleos/${id}/postular`).then(
                (response) => {
                    expect(response.status).to.eq(422);
                    expect(response.body.message).to.contain(
                        'no está abierta a postulaciones',
                    );
                },
            );
        });
    });

    [360, 768, 1366].forEach((width) => {
        it(`el formulario y la ficha de vacante caben y se usan a ${width} px`, () => {
            cy.viewport(width, 800);
            cy.loginAs('hrCastor');

            cy.visit('/vacantes/crear');
            noPageOverflow();
            insideView('[data-cy="save-vacancy"]');
            insideView('[data-cy="vacancy-closes-at"]');
            insideView('[data-cy="add-criterion"]');

            openVacancy('Operador(a) de Equipo Pesado - Mina (ficticia)');
            noPageOverflow();
            insideView('[data-cy="edit-vacancy"]');
            insideView('[data-cy="close-reception"]');
            insideView('[data-cy="vacancy-applications"]');
            cy.dataCy('close-reception').focus();
            cy.focused().should('have.attr', 'data-cy', 'close-reception');

            cy.visit('/vacantes');
            noPageOverflow();
            insideView('[data-cy="new-vacancy"]');
        });
    });
});
