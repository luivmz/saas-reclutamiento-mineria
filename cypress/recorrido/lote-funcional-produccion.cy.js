/**
 * Recorrido integrado del lote funcional sobre el SERVIDOR DE PRODUCCIÓN preparado localmente (nginx + php-fpm,
 * docker-compose.prod.yml), por su puerto publicado. No es una prueba de regresión ni pertenece a ninguna suite: no usa
 * /__e2e, inicia sesión por la interfaz y crea datos ficticios nuevos con un sufijo único. La contraseña demo propia de
 * producción llega por CYPRESS_DEMO_PASSWORD y nunca se escribe en el registro.
 *
 * registro → perfil y documentos → postulación → filtro explicado → revisión manual → evaluación → decisión →
 * historial y avisos → reporte exportado; recepción cerrada; permisos; pantallas a 360, 768 y 1366 px.
 */
const RUN = Date.now().toString(36).slice(-5);
const PASSWORD = Cypress.env('DEMO_PASSWORD');
const CANDIDATE = {
    name: `Postulante Producción ${RUN} (ficticio)`,
    email: `postulante.prod.${RUN}@correo.test`,
    password: `Prod-${RUN}-ficticia-2026`,
};
const FILTER_VACANCY = 'Ayudante de Perforación (ficticia)';
const CLOSING_VACANCY = 'Conductor(a) de Camión Cisterna (ficticia)';
const REVIEW =
    'La experiencia como practicante se verificó con la constancia (recorrido, ficticio).';
const DECISION =
    'Cumple los requisitos tras la revisión y obtuvo buen puntaje (recorrido, ficticio).';
const WIDTHS = [
    [360, 800],
    [768, 1024],
    [1366, 900],
];
const state = {};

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

const atWidths = (name) =>
    WIDTHS.forEach(([width, height]) => {
        cy.viewport(width, height);
        cy.get('main').should('be.visible');
        cy.document().then((doc) => {
            expect(
                doc.documentElement.scrollWidth -
                    doc.documentElement.clientWidth,
                `desborde de ${name} a ${width} px`,
            ).to.be.lessThan(2);
        });
        cy.screenshot(`${name}-${width}`, { capture: 'fullPage' });
    });

const vacancyId = (title) =>
    cy
        .visit(`/empleos?q=${encodeURIComponent(title.split(' (')[0])}`)
        .then(() =>
            cy
                .contains('[data-cy="job-card"]', title)
                .find('[data-cy="job-detail-link"]')
                .invoke('attr', 'href')
                .then((href) => Number(href.split('/').pop())),
        );

describe('Recorrido integrado del lote funcional (servidor de producción local)', () => {
    it('1. registro, perfil y documentos, y postulación con un documento', () => {
        cy.visit('/');
        atWidths('01-portada');
        vacancyId(FILTER_VACANCY).then((id) => {
            state.filterVacancy = id;
        });

        cy.clearAllCookies();
        cy.visit('/register');
        cy.dataCy('register-name').type(CANDIDATE.name);
        cy.dataCy('register-email').type(CANDIDATE.email);
        cy.dataCy('register-password').type(CANDIDATE.password, { log: false });
        cy.dataCy('register-password-confirmation').type(CANDIDATE.password, {
            log: false,
        });
        cy.dataCy('register-submit').click();
        cy.location('pathname').should('not.eq', '/register');

        cy.visit('/mi-perfil');
        cy.dataCy('profile-phone').type('900000099');
        cy.dataCy('profile-city').type('Huancayo');
        cy.dataCy('profile-education-level').select('secundaria');
        cy.dataCy('profile-years').type('0');
        cy.dataCy('profile-title').type('Ayudante de obra (ficticio)');
        cy.dataCy('save-profile').click();
        cy.dataCy('cv-input').selectFile('cypress/fixtures/cv-ficticio.pdf');
        cy.dataCy('upload-cv').click();
        cy.dataCy('profile-complete').should('be.visible');

        cy.then(() => cy.visit(`/empleos/${state.filterVacancy}`));
        atWidths('02-detalle-con-documentos');
        cy.viewport(1366, 900);
        cy.dataCy('apply-document-certificado_estudios').selectFile(
            'cypress/fixtures/cv-ficticio.pdf',
        );
        cy.dataCy('apply-button').click();
        cy.location('pathname')
            .should('match', /^\/mis-postulaciones\/\d+$/)
            .then((path) => {
                state.application = Number(path.split('/').pop());
            });
        status('postulado');
        cy.dataCy('candidate-documents')
            .find('[data-cy="application-document"]')
            .should('have.length', 1);
        cy.get('body')
            .invoke('text')
            .should(
                'not.match',
                /No apto|Sin datos suficientes|Filtro de requisitos/,
            );
    });

    it('2. RR. HH.: filtro explicado, documento, recálculo, revisión, evaluación y decisión', () => {
        login('rrhh@elcastor.test');
        cy.then(() => cy.visit(`/postulaciones/${state.application}`));
        cy.get('[data-cy="screening-result"][data-result="no_apto"]').should(
            'exist',
        );
        cy.get('[data-cy="screening-detail"][data-outcome="no_cumple"]').should(
            'contain',
            'Experiencia mínima',
        );
        cy.dataCy('document-download')
            .invoke('attr', 'href')
            .then((href) => {
                state.documentUrl = href;
                cy.request(href).its('body').should('contain', '%PDF');
            });
        cy.dataCy('recalculate-screening').click();
        cy.dataCy('screening-history').find('li').should('have.length', 2);
        cy.dataCy('review-result-apto').check();
        cy.dataCy('review-justification').type(REVIEW);
        cy.dataCy('submit-screening-review').click();
        cy.get('[data-cy="screening-result"][data-result="apto"]').should(
            'exist',
        );
        status('postulado');

        cy.dataCy('start-initial-evaluation').click();
        status('evaluacion_inicial');
        cy.get('[data-cy="initial-score-row"] input[type="number"]').each(
            ($input) => cy.wrap($input).type('16'),
        );
        cy.dataCy('record-initial-evaluation').click();
        cy.dataCy('initial-evaluation-result').should('be.visible');
        cy.dataCy('decision-preseleccionado_final').check();
        cy.dataCy('decision-justification').type(DECISION);
        cy.dataCy('decide-preselection').click();
        status('preseleccionado_final');
        cy.dataCy('status-timeline')
            .should('contain', DECISION)
            .find('li')
            .should('have.length', 3);
        atWidths('03-expediente-filtro-decision');
    });

    it('3. el postulante ve su estado y sus avisos; RR. HH. recibe el suyo y exporta el reporte', () => {
        login(CANDIDATE.email, CANDIDATE.password);
        cy.then(() => cy.visit(`/mis-postulaciones/${state.application}`));
        status('preseleccionado_final');
        cy.get('body')
            .should('not.contain', DECISION)
            .and('not.contain', REVIEW);
        atWidths('04-mi-postulacion');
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
        cy.contains('no es una oferta de empleo ni una contratación').should(
            'exist',
        );

        login('rrhh@elcastor.test');
        cy.visit('/notificaciones');
        cy.contains('Nueva postulación recibida').should('exist');
        cy.visit('/reportes');
        cy.dataCy('report-filter-postulante')
            .find('option')
            .contains(CANDIDATE.name)
            .then(($option) => {
                cy.dataCy('report-filter-postulante').select($option.val());
            });
        cy.dataCy('report-filter-apply').click();
        cy.dataCy('kpi-applications').should('have.attr', 'data-value', '1');
        cy.dataCy('report-export')
            .invoke('attr', 'href')
            .then((href) => {
                cy.request(href).then((response) => {
                    expect(response.headers['content-type']).to.contain(
                        'text/csv',
                    );
                    expect(response.body).to.contain(
                        `POS-${String(state.application).padStart(5, '0')}`,
                    );
                    expect(response.body).not.to.contain(CANDIDATE.email);
                });
            });
        atWidths('05-reportes');
    });

    it('4. cerrar la recepción impide postular y permite evaluar a quien ya postuló', () => {
        vacancyId(CLOSING_VACANCY).then((id) => {
            state.closing = id;
        });
        login('postulante.minero1@correo.test');
        cy.then(() => cy.visit(`/empleos/${state.closing}`));
        cy.dataCy('apply-button').click();
        cy.location('pathname')
            .should('match', /^\/mis-postulaciones\/\d+$/)
            .then((path) => {
                state.earlyApplication = Number(path.split('/').pop());
            });

        login('rrhh@elcastor.test');
        cy.then(() => cy.visit(`/vacantes/${state.closing}`));
        cy.dataCy('close-reception').click();
        cy.dataCy('confirm-close-reception').click();
        status('recepcion_cerrada');

        login('postulante.minero2@correo.test');
        cy.then(() =>
            cy
                .appRequest('POST', `/empleos/${state.closing}/postular`)
                .its('status')
                .should('be.oneOf', [404, 422]),
        );
        cy.then(() =>
            cy
                .request({
                    url: `/empleos/${state.closing}`,
                    failOnStatusCode: false,
                })
                .its('status')
                .should('eq', 404),
        );

        login('rrhh@elcastor.test');
        cy.then(() => cy.visit(`/postulaciones/${state.earlyApplication}`));
        cy.dataCy('start-initial-evaluation').click();
        status('evaluacion_inicial');
    });

    it('5. permisos y aislamiento por URL directa', () => {
        login('admin@elcastor.test');
        [
            '/vacantes',
            `/postulaciones/${state.application}`,
            '/reportes',
            '/reportes/exportar',
        ].forEach((url) =>
            cy
                .request({ url, failOnStatusCode: false })
                .its('status')
                .should('eq', 403),
        );
        cy.then(() =>
            cy
                .request({ url: state.documentUrl, failOnStatusCode: false })
                .its('status')
                .should('eq', 403),
        );

        login('postulante.minero1@correo.test');
        [
            '/vacantes',
            `/postulaciones/${state.application}`,
            '/requerimientos',
        ].forEach((url) =>
            cy
                .request({ url, failOnStatusCode: false })
                .its('status')
                .should('be.oneOf', [403, 404]),
        );
        cy.then(() =>
            cy
                .request({ url: state.documentUrl, failOnStatusCode: false })
                .its('status')
                .should('eq', 403),
        );
        cy.then(() =>
            cy
                .request({
                    url: `/mis-postulaciones/${state.application}`,
                    failOnStatusCode: false,
                })
                .its('status')
                .should('be.oneOf', [403, 404]),
        );

        cy.clearAllCookies();
        cy.request({ url: '/vacantes', followRedirect: false })
            .its('redirectedToUrl')
            .should('match', /\/login$/);
        cy.request({ url: state.documentUrl, followRedirect: false })
            .its('redirectedToUrl')
            .should('match', /\/login$/);
    });
});
