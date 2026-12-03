/**
 * Capturas del rediseño de El Castor para revisión visual. No es una prueba de regresión ni pertenece a ninguna suite
 * (está fuera de `cypress/e2e`): restaura los datos demo del entorno E2E y fotografía las pantallas principales en
 * escritorio y en móvil. Se lanza a mano con `--config specPattern=cypress/recorrido/**\/*.cy.js`.
 */
const DESKTOP = [1280, 800];
const MOBILE = [390, 844];

const shoot = (name, [width, height], theme = 'light') => {
    cy.viewport(width, height);
    cy.window().then((win) => {
        win.localStorage.setItem('appearance', theme);
        win.document.documentElement.classList.toggle('dark', theme === 'dark');
    });
    cy.get('main').should('be.visible');
    cy.document().then((doc) => {
        expect(
            doc.documentElement.scrollWidth - doc.documentElement.clientWidth,
            `desborde de ${name}`,
        ).to.be.lessThan(2);
    });
    cy.screenshot(name, { capture: 'fullPage' });
};

describe('Capturas del rediseño de El Castor', () => {
    before(() => cy.resetDatabase());

    it('portada, convocatorias y acceso', () => {
        cy.visit('/');
        shoot('01-portada-escritorio', DESKTOP);
        shoot('02-portada-movil', MOBILE);
        shoot('03-portada-escritorio-oscuro', DESKTOP, 'dark');

        cy.visit('/empleos');
        shoot('04-empleos-escritorio', DESKTOP);
        shoot('05-empleos-movil', MOBILE);

        cy.fixture('demo').then(({ mining }) => {
            cy.visit(`/empleos/${mining.vacancies.main.id}`);
            shoot('06-empleo-detalle-escritorio', DESKTOP);
            shoot('07-empleo-detalle-movil', MOBILE);
        });

        cy.visit('/login');
        shoot('08-acceso-escritorio', DESKTOP);
        cy.visit('/register');
        shoot('09-registro-movil', MOBILE);
    });

    it('Recursos Humanos', () => {
        cy.loginAs('hrCastor');
        cy.visit('/dashboard');
        shoot('10-panel-rrhh-escritorio', DESKTOP);
        shoot('11-panel-rrhh-movil', MOBILE);
        shoot('12-panel-rrhh-oscuro', DESKTOP, 'dark');

        cy.visit('/vacantes');
        shoot('13-vacantes-escritorio', DESKTOP);

        cy.fixture('demo').then(({ mining }) => {
            cy.visit(`/vacantes/${mining.vacancies.main.id}`);
            shoot('14-vacante-escritorio', DESKTOP);
            cy.visit(`/vacantes/${mining.vacancies.main.id}/postulaciones`);
            shoot('15-postulaciones-escritorio', DESKTOP);
            cy.visit(`/postulaciones/${mining.applications.evaluated.id}`);
            shoot('16-expediente-escritorio', DESKTOP);
            shoot('17-expediente-movil', MOBILE);
        });

        cy.visit('/vacantes/crear');
        shoot('18-nueva-vacante-escritorio', DESKTOP);
        cy.visit('/reportes');
        shoot('19-reportes-escritorio', DESKTOP);
    });

    it('postulante y administración', () => {
        cy.loginAs('candidateMinero1');
        cy.visit('/dashboard');
        shoot('20-panel-postulante-movil', MOBILE);
        cy.visit('/mis-postulaciones');
        shoot('21-mis-postulaciones-escritorio', DESKTOP);

        cy.loginAs('admin');
        cy.visit('/administracion/usuarios');
        shoot('22-administracion-escritorio', DESKTOP);
    });
});
