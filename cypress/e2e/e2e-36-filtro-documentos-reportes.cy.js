/**
 * E2E-36 · Lote funcional de El Castor: documentos (R-15, R-16), filtro de requisitos mínimos y su revisión (R-18,
 * R-19), avisos a RR. HH. (R-17) y reporte exportado (R-22), en la aplicación real y con la cola real.
 *
 * Recorrido encadenado sobre una restauración: un postulante completa su perfil, postula con un documento a la vacante
 * con criterios de ejemplo y queda «no apto» (le falta experiencia); RR. HH. ve el resultado y su explicación, descarga
 * el documento, recalcula, revisa con justificación y evalúa igualmente; el postulante no ve nada de eso; RR. HH. recibe
 * el aviso y exporta el reporte del postulante. Datos ficticios (CastorDemoFlowSeeder).
 */
const mining = Cypress.env('CASTOR_FLUJO_MINERO') !== false;
const JUSTIFICATION =
    'La experiencia como practicante se verificó con la constancia (E2E-36, ficticio).';

const noPageOverflow = () =>
    cy.document().then((doc) => {
        expect(
            doc.documentElement.scrollWidth - doc.documentElement.clientWidth,
            'desborde horizontal',
        ).to.be.lessThan(2);
    });

describe('E2E-36 · Filtro, documentos, avisos y reporte', () => {
    const state = {};

    before(function () {
        if (!mining) {
            this.skip();
        }

        cy.resetDatabase();
    });

    beforeEach(() => cy.fixture('demo').as('demo'));

    it('el postulante completa su perfil y postula con un documento', function () {
        const vacancy = this.demo.mining.vacancies.filter;

        cy.loginAs('candidateNew');
        cy.visit('/mi-perfil');
        cy.dataCy('profile-phone').type('900000036');
        cy.dataCy('profile-city').type('Huancayo');
        cy.dataCy('profile-education-level').select('secundaria');
        cy.dataCy('profile-years').type('0');
        cy.dataCy('profile-title').type('Ayudante de obra (ficticio)');
        cy.dataCy('save-profile').click();
        cy.dataCy('cv-input').selectFile('cypress/fixtures/cv-ficticio.pdf');
        cy.dataCy('upload-cv').click();
        cy.dataCy('profile-complete').should('be.visible');

        cy.visit(`/empleos/${vacancy.id}`);
        cy.dataCy('apply-documents').should(
            'contain',
            'Certificado o constancia de estudios',
        );
        // An invalid file is refused with a clear message and nothing is registered.
        cy.dataCy('apply-document-certificado_estudios').selectFile({
            contents: Cypress.Buffer.from('MZ ejecutable ficticio'),
            fileName: 'programa.exe',
            mimeType: 'application/x-msdownload',
        });
        cy.dataCy('apply-button').click();
        cy.contains('El documento debe ser PDF, JPG o PNG.').should(
            'be.visible',
        );
        cy.location('pathname').should('eq', `/empleos/${vacancy.id}`);

        cy.dataCy('apply-document-certificado_estudios').selectFile(
            'cypress/fixtures/cv-ficticio.pdf',
        );
        cy.dataCy('apply-button').click();
        cy.location('pathname')
            .should('match', /^\/mis-postulaciones\/\d+$/)
            .then((path) => {
                state.application = Number(path.split('/').pop());
            });
        cy.dataCy('candidate-documents')
            .find('[data-cy="application-document"]')
            .should('have.length', 1)
            .and('have.attr', 'data-type', 'certificado_estudios');
        // The internal classification never reaches the candidate.
        cy.get('body')
            .invoke('text')
            .should(
                'not.match',
                /No apto|Sin datos suficientes|Filtro de requisitos/,
            );
    });

    it('RR. HH. ve el resultado explicado, descarga el documento, recalcula, revisa y evalúa igualmente', function () {
        const vacancy = this.demo.mining.vacancies.filter;

        cy.loginAs('hrCastor');
        cy.visit(`/vacantes/${vacancy.id}`);
        cy.dataCy('vacancy-filter-summary')
            .should('contain', 'Formación mínima')
            .and('contain', 'Experiencia mínima')
            .and('contain', 'Documento obligatorio');

        cy.visit(`/vacantes/${vacancy.id}/postulaciones`);
        cy.get('[data-cy="application-screening"]').should(
            'have.length.at.least',
            4,
        );

        cy.visit(`/postulaciones/${state.application}`);
        cy.get('[data-cy="screening-result"][data-result="no_apto"]').should(
            'exist',
        );
        cy.get('[data-cy="screening-detail"][data-outcome="no_cumple"]').should(
            'contain',
            'Experiencia mínima',
        );
        cy.get('[data-cy="screening-detail"][data-outcome="cumple"]').should(
            'have.length',
            2,
        );

        cy.dataCy('document-download')
            .should('have.attr', 'href')
            .then((href) => {
                cy.request(href).then((response) => {
                    expect(response.status).to.eq(200);
                    expect(response.body).to.contain('%PDF');
                });
            });

        cy.dataCy('recalculate-screening').click();
        cy.dataCy('screening-history').find('li').should('have.length', 2);

        cy.dataCy('submit-screening-review').click();
        cy.get(
            '#screening-justification-error, [data-cy="screening-review-form"] [role="alert"]',
        ).should('exist');
        cy.dataCy('review-result-apto').check();
        cy.dataCy('review-justification').type(JUSTIFICATION);
        cy.dataCy('submit-screening-review').click();
        cy.get('[data-cy="screening-result"][data-result="apto"]').should(
            'exist',
        );
        cy.dataCy('screening-history')
            .should('contain', JUSTIFICATION)
            .find('li')
            .should('have.length', 3);
        // The filter never moved the stage, and the initial evaluation is still available.
        cy.get('[data-cy="status-badge"][data-status="postulado"]').should(
            'exist',
        );
        cy.dataCy('start-initial-evaluation').click();
        cy.get(
            '[data-cy="status-badge"][data-status="evaluacion_inicial"]',
        ).should('exist');
    });

    it('RR. HH. recibe el aviso por la cola y exporta el reporte del postulante', function () {
        cy.loginAs('hrCastor');
        cy.waitForQueue();
        cy.visit('/notificaciones');
        cy.contains('Nueva postulación recibida').should('exist');

        cy.visit('/reportes');
        cy.dataCy('report-filter-postulante')
            .find('option')
            .contains('Gabriela Nueva')
            .then(($option) => {
                cy.dataCy('report-filter-postulante').select($option.val());
            });
        cy.dataCy('report-filter-apply').click();
        cy.location('search').should('contain', 'postulante=');
        cy.dataCy('kpi-applications').should('have.attr', 'data-value', '1');
        cy.dataCy('report-export')
            .should('have.attr', 'href')
            .and('contain', 'postulante=')
            .then((href) => {
                cy.request(href).then((response) => {
                    expect(response.status).to.eq(200);
                    expect(response.headers['content-type']).to.contain(
                        'text/csv',
                    );
                    expect(response.body).to.contain('Código de postulación');
                    expect(response.body).to.contain(
                        `POS-${String(state.application).padStart(5, '0')}`,
                    );
                    expect(response.body).not.to.contain('@correo.test');
                });
            });
    });

    it('nadie ajeno descarga el documento ni opera el filtro', function () {
        cy.loginAs('hrCastor');
        cy.visit(`/postulaciones/${state.application}`);
        cy.dataCy('document-download')
            .invoke('attr', 'href')
            .then((href) => {
                cy.loginAs('candidateMinero1');
                cy.request({ url: href, failOnStatusCode: false })
                    .its('status')
                    .should('eq', 403);
                cy.loginAs('hrOrgB');
                cy.request({ url: href, failOnStatusCode: false })
                    .its('status')
                    .should('eq', 404);
                cy.loginAs('admin');
                cy.request({ url: href, failOnStatusCode: false })
                    .its('status')
                    .should('eq', 403);
                cy.visit('/dashboard');
                cy.appRequest(
                    'POST',
                    `/postulaciones/${state.application}/filtro/recalcular`,
                )
                    .its('status')
                    .should('eq', 403);
            });
    });

    [360, 768, 1366].forEach((width) => {
        it(`las pantallas del lote caben y se usan a ${width} px`, () => {
            cy.viewport(width, 900);
            cy.loginAs('hrCastor');
            cy.visit(`/postulaciones/${state.application}`);
            noPageOverflow();
            cy.dataCy('screening-panel').should('be.visible');
            cy.visit('/reportes');
            noPageOverflow();
            cy.dataCy('report-export').should('be.visible');

            cy.loginAs('candidateNew');
            cy.visit(`/mis-postulaciones/${state.application}`);
            noPageOverflow();
            cy.dataCy('candidate-documents').should('be.visible');
        });
    });
});
