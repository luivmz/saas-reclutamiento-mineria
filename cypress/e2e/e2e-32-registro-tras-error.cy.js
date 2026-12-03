/**
 * E2E-32 · Registro público tras un error de validación del servidor (L-09, cierre de pendientes de la Fase 2A).
 *
 * El formulario conservaba el atributo `inert` después de un error del servidor y el postulante no podía corregir el
 * correo sin recargar. Este spec recorre el caso real: correo ya registrado → error visible → campos editables y
 * alcanzables por teclado → corrección → registro correcto, todo sin recargar la página. Durante el envío final el
 * botón queda desactivado, Enter no reenvía y sale una sola petición.
 */
const NEW_CANDIDATE = {
    name: 'Postulante E2E-32 (ficticio)',
    email: 'postulante.e2e32@correo.test',
    password: 'password',
};

describe('E2E-32 · Registro público tras un error de validación', () => {
    before(() => {
        cy.resetDatabase();
    });

    it('corrige el correo repetido sin recargar y crea una sola cuenta', () => {
        cy.fixture('users').then((users) => {
            cy.clearAllCookies();
            cy.visit('/register');
            // Marker on the window: a full page reload would erase it.
            cy.window().then((win) => {
                win.__sinRecarga = true;
            });

            cy.dataCy('register-name').type(NEW_CANDIDATE.name);
            cy.dataCy('register-email').type(users.candidateSubmitted);
            cy.dataCy('register-password').type(NEW_CANDIDATE.password, {
                log: false,
            });
            cy.dataCy('register-password-confirmation').type(
                NEW_CANDIDATE.password,
                { log: false },
            );
            cy.dataCy('register-submit').click();

            cy.contains('[role="alert"]', 'ya está en uso').should(
                'be.visible',
            );
            cy.location('pathname').should('eq', '/register');

            // L-09: the form is usable again. The email takes focus and keyboard input.
            cy.get('form').should('not.have.attr', 'inert');
            cy.dataCy('register-submit').should('not.be.disabled');
            cy.dataCy('register-email').focus();
            cy.focused().should('have.attr', 'data-cy', 'register-email');
            cy.focused().clear().type(NEW_CANDIDATE.email);
            cy.dataCy('register-name').should('have.value', NEW_CANDIDATE.name);
        });

        // Double submission: while the request is in flight the button is disabled and Enter does not resend.
        cy.intercept({ method: 'POST', pathname: '/register' }, (req) => {
            req.on('response', (res) => {
                res.setDelay(1000);
            });
        }).as('registro');
        cy.dataCy('register-submit').click();
        cy.dataCy('register-submit').should('be.disabled');
        cy.dataCy('register-name').type('{enter}');
        cy.wait('@registro');

        cy.location('pathname').should('not.eq', '/register');
        cy.window().its('__sinRecarga').should('eq', true);
        // The intercept was set after the rejected attempt: it counts only the corrected submission and its retries.
        cy.get('@registro.all').should('have.length', 1);

        cy.request({ url: '/dashboard', followRedirect: false })
            .its('status')
            .should('eq', 200);
        // Only a candidate reaches its profile: the new account is a candidate account.
        cy.request({ url: '/mi-perfil', followRedirect: false })
            .its('status')
            .should('eq', 200);
    });
});
