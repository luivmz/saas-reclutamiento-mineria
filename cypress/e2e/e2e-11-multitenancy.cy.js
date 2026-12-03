// Complements the main tenant-isolation coverage in PHPUnit (CrossTenantAccessTest, OrganizationScopeTest):
// here only the most visible cases are checked through the real UI and HTTP stack.
// Fase 2B: in the mining version (suite «castor») the audit view (Direction only, DP-01) and the ranking are outside
// the product, so those cases check their explicit denial instead; the inherited mode keeps the original checks.
const denied = (status) => expect([403, 404]).to.include(status);
const mining = Cypress.env('CASTOR_FLUJO_MINERO') !== false;

describe('Multitenancy · aislamiento entre organizaciones', () => {
    before(() => cy.resetDatabase());

    beforeEach(() => cy.fixture('demo').as('demo'));

    it('RR. HH. de la organización B solo ve sus vacantes y no accede a recursos de A', function () {
        const { published, ranking } = this.demo.vacancies;

        cy.loginAs('hrOrgB');
        cy.visit('/vacantes');
        // Fase 2B: in the mining version organization B also has the mining vacancy of CastorDemoFlowSeeder.
        cy.dataCy('vacancy-row').should('have.length', mining ? 2 : 1).and('contain', this.demo.vacancies.orgB.title);
        cy.dataCy('vacancies-table').should('not.contain', published.title).and('not.contain', ranking.title);

        cy.request({ url: `/vacantes/${published.id}`, failOnStatusCode: false }).its('status').then(denied);
        cy.request({ url: `/postulaciones/${this.demo.applications.submitted.id}`, failOnStatusCode: false }).its('status').then(denied);
        cy.request({ url: `/requerimientos/${this.demo.requests.validated.id}`, failOnStatusCode: false }).its('status').then(denied);

        if (mining) {
            const { vacancies, applications } = this.demo.mining;

            cy.dataCy('vacancy-row').should('contain', vacancies.demoB.title);
            cy.dataCy('vacancies-table').should('not.contain', vacancies.main.title);
            cy.request({ url: `/vacantes/${vacancies.main.id}`, failOnStatusCode: false }).its('status').then(denied);
            cy.request({ url: `/postulaciones/${applications.submitted.id}`, failOnStatusCode: false }).its('status').then(denied);
        }
    });

    it('RR. HH. de la organización A no ve la vacante de B', function () {
        cy.loginAs('hr');
        cy.visit('/vacantes');
        cy.dataCy('vacancies-table').should('not.contain', this.demo.vacancies.orgB.title);
        cy.request({ url: `/vacantes/${this.demo.vacancies.orgB.id}`, failOnStatusCode: false }).its('status').then(denied);

        if (mining) {
            cy.dataCy('vacancies-table').should('not.contain', this.demo.mining.vacancies.demoB.title);
            cy.request({ url: `/vacantes/${this.demo.mining.vacancies.demoB.id}`, failOnStatusCode: false }).its('status').then(denied);
        }
    });

    it('la auditoría de cada organización no muestra registros de la otra', () => {
        if (mining) {
            // Direction is an inherited role: in the mining version it does not operate and nobody consults the full
            // audit trail yet (DP-01). The isolation of the trail is covered by PHPUnit (AuditLogViewTest).
            ['approverOrgB', 'approver'].forEach((role) => {
                cy.loginAs(role);
                cy.request({ url: '/auditoria', failOnStatusCode: false }).its('status').should('eq', 403);
            });

            return;
        }

        cy.loginAs('approverOrgB');
        cy.visit('/auditoria');
        cy.dataCy('audit-row').should('have.length.at.least', 1);
        cy.dataCy('audit-table').should('contain', 'Ana Torres (demo B)').and('not.contain', 'Luis Paredes (demo)');

        cy.loginAs('approver');
        cy.visit('/auditoria');
        cy.dataCy('audit-table').should('contain', 'Luis Paredes (demo)').and('not.contain', 'Ana Torres (demo B)');
    });

    it('rechaza acciones sobre identificadores de otra organización', function () {
        const application = this.demo.applications.submitted;

        cy.loginAs('hrOrgB');
        cy.visit('/dashboard');
        cy.appRequest('POST', `/postulaciones/${application.id}/preseleccionar`).its('status').then(denied);
        cy.appRequest('POST', `/vacantes/${this.demo.vacancies.ranking.id}/cerrar`).its('status').then(denied);

        if (mining) {
            // Fase 2B: the mining operations on another organization are refused too.
            cy.appRequest('POST', `/postulaciones/${this.demo.mining.applications.submitted.id}/evaluacion-inicial/iniciar`)
                .its('status')
                .then(denied);
            cy.appRequest('POST', `/vacantes/${this.demo.mining.vacancies.main.id}/cerrar-recepcion`).its('status').then(denied);
        }

        cy.loginAs('approverOrgB');
        cy.visit('/dashboard');
        cy.appRequest('POST', `/vacantes/${this.demo.vacancies.ranking.id}/decision`, {
            application_id: this.demo.applications.rankingFirst.id,
            justification: 'Intento desde otra organización.',
            human_confirmation: true,
        })
            .its('status')
            .then(denied);

        cy.loginAs('hr');
        cy.visit(`/postulaciones/${application.id}`);
        cy.dataCy('status-badge').first().should('contain', 'Postulación registrada');

        if (mining) {
            cy.request({ url: `/vacantes/${this.demo.vacancies.ranking.id}/comparacion`, failOnStatusCode: false })
                .its('status')
                .should('eq', 404);
            cy.loginAs('hrCastor');
            cy.visit(`/postulaciones/${this.demo.mining.applications.submitted.id}`);
            cy.get('[data-cy="status-badge"][data-status="postulado"]').should('exist');
            cy.visit(`/vacantes/${this.demo.mining.vacancies.main.id}`);
            cy.get('[data-cy="status-badge"][data-status="publicada"]').should('exist');
        } else {
            cy.visit(`/vacantes/${this.demo.vacancies.ranking.id}/comparacion`);
            cy.dataCy('decision-summary').should('not.exist');
        }
    });
});
