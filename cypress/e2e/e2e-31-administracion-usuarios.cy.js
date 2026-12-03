/**
 * E2E-31 · Administración de usuarios (Fase 2A, R-09 y R-10).
 *
 * Recorrido real en el navegador del administrador ficticio de El Castor
 * (CastorDemoAdminSeeder): listado de las cuentas internas de su organización,
 * alta con validaciones, acceso de la cuenta nueva con su rol, desactivación
 * que corta la sesión abierta y el acceso, reactivación, protección de la
 * propia cuenta, y denegación a los demás roles y entre organizaciones.
 *
 * Los casos van encadenados sobre la misma base (se restablece una sola vez):
 * la cuenta creada en el segundo caso es la que se desactiva después.
 */
const ADMIN_USERS = '/administracion/usuarios';

const NEW_ACCOUNT = {
    name: 'Cuenta E2E de RR. HH. (ficticia)',
    email: 'rrhh.e2e@castor.test',
    password: 'Temporal-E2E-2026',
};

const loginWith = (email, password) => {
    cy.visit('/login');
    cy.dataCy('login-email').type(email);
    cy.dataCy('login-password').type(password, { log: false });
    cy.dataCy('login-submit').click();
};

// Session of the account created by this spec. No `validate`: after the deactivation the cached cookies must be
// restored as they are, to prove that the server ends that open session.
const asNewAccount = () =>
    cy.session(['e2e31-cuenta-nueva'], () => {
        loginWith(NEW_ACCOUNT.email, NEW_ACCOUNT.password);
        cy.location('pathname').should('eq', '/dashboard');
    });

const accountRow = (email) =>
    cy.get(`[data-cy="account-row"][data-email="${email}"]`);

describe('E2E-31 · Administración de usuarios', () => {
    before(() => {
        cy.resetDatabase();
    });

    it('el administrador ve solo la administración y las cuentas internas de su organización', () => {
        cy.loginAs('admin');
        cy.visit('/dashboard');

        cy.dataCy('nav-admin-users').should('be.visible');
        [
            'nav-vacancies',
            'nav-job-requests',
            'nav-audit',
            'nav-reports',
        ].forEach((cy_) => cy.dataCy(cy_).should('not.exist'));

        cy.dataCy('nav-admin-users').click();
        cy.location('pathname').should('eq', ADMIN_USERS);
        cy.dataCy('page-title').should(
            'contain',
            'Usuarios de la organización',
        );

        // Lote funcional: El Castor es una organización propia. Su administrador ve solo sus cuentas: él mismo y, en la
        // versión minera, RR. HH. de El Castor (CastorDemoFlowSeeder). Las del colegio y de Demo B son de otras
        // organizaciones.
        const mining = Cypress.env('CASTOR_FLUJO_MINERO') !== false;

        cy.dataCy('account-row').should('have.length', mining ? 2 : 1);

        if (mining) {
            accountRow('rrhh@elcastor.test')
                .find('[data-cy="legacy-role"]')
                .should('not.exist');
        }

        accountRow('admin@elcastor.test').should('contain', '(usted)');
        accountRow('evaluador@andino.test').should('not.exist');
        accountRow('rrhh@andino.test').should('not.exist');
        accountRow('rrhh@demob.test').should('not.exist');
        accountRow('postulante1@correo.test').should('not.exist');

        cy.dataCy('filter-desactivada').click();
        cy.dataCy('empty-state').should(
            'contain',
            'No hay cuentas desactivadas',
        );
    });

    it('valida el alta, deja corregir por teclado y crea la cuenta una sola vez', () => {
        cy.loginAs('admin');
        cy.visit(ADMIN_USERS);
        cy.dataCy('new-account').click();
        cy.location('pathname').should('eq', `${ADMIN_USERS}/crear`);

        cy.dataCy('save-account').click();
        ['name', 'email', 'role', 'password'].forEach((field) =>
            cy.get(`#${field}-error`).should('be.visible'),
        );

        // L-09: after a server-side validation error the form stays usable. Fields keep focus and keyboard input, and
        // the error is announced through aria-describedby/aria-invalid.
        cy.get('form').should('not.have.attr', 'inert');
        cy.dataCy('account-name')
            .should('have.attr', 'aria-invalid', 'true')
            .and('have.attr', 'aria-describedby')
            .and('contain', 'name-error');
        cy.dataCy('account-name').focus().type(NEW_ACCOUNT.name);
        cy.focused().should('have.attr', 'data-cy', 'account-name');
        cy.press(Cypress.Keyboard.Keys.TAB);
        cy.focused().should('have.attr', 'data-cy', 'account-email');
        cy.focused().type('rrhh@andino.test');
        cy.dataCy('account-role').select('Recursos Humanos');
        cy.dataCy('account-password').type(NEW_ACCOUNT.password, {
            log: false,
        });
        cy.dataCy('account-password-confirmation').type(NEW_ACCOUNT.password, {
            log: false,
        });
        cy.dataCy('save-account').click();
        cy.get('#email-error').should(
            'contain',
            'Ya existe una cuenta con este correo',
        );
        // The password is never sent back to the form.
        cy.dataCy('account-password').should('have.value', '');
        cy.dataCy('account-name').should('have.value', NEW_ACCOUNT.name);

        cy.get('form').should('not.have.attr', 'inert');
        cy.dataCy('account-email').focus().clear().type(NEW_ACCOUNT.email);
        cy.dataCy('account-password').type(NEW_ACCOUNT.password, {
            log: false,
        });
        cy.dataCy('account-password-confirmation').type(NEW_ACCOUNT.password, {
            log: false,
        });

        // Double submission: while the request is in flight the button is disabled and Enter does not submit again.
        cy.intercept({ method: 'POST', pathname: ADMIN_USERS }, (req) => {
            req.on('response', (res) => {
                res.setDelay(1000);
            });
        }).as('alta');
        cy.dataCy('save-account').click();
        cy.dataCy('save-account').should('be.disabled');
        cy.dataCy('account-name').type('{enter}');
        cy.wait('@alta').its('response.statusCode').should('eq', 302);

        cy.location('pathname').should('eq', ADMIN_USERS);
        cy.get('@alta.all').should('have.length', 1);
        cy.get(`[data-cy="account-row"][data-email="${NEW_ACCOUNT.email}"]`)
            .should('have.length', 1)
            .and('contain', 'Recursos Humanos')
            .and('contain', 'Activa');
    });

    it('la edición muestra el error, deja corregir y guarda', () => {
        cy.loginAs('admin');
        cy.visit(ADMIN_USERS);
        accountRow(NEW_ACCOUNT.email).find('[data-cy="account-link"]').click();

        cy.dataCy('account-name').clear();
        cy.dataCy('update-account').click();
        cy.get('#name-error').should('be.visible');
        cy.get('form').first().should('not.have.attr', 'inert');

        cy.dataCy('account-name').focus().type(`${NEW_ACCOUNT.name} corregida`);
        cy.dataCy('update-account').should('not.be.disabled').click();
        cy.dataCy('page-title').should('contain', 'corregida');
        cy.get('#name-error').should('not.exist');
        cy.get(
            '[data-cy="account-history-entry"][data-action="usuario.actualizado"]',
        ).should('contain', 'nombre');
    });

    it('la cuenta nueva entra con su rol y no llega a la administración', () => {
        asNewAccount();
        cy.visit('/dashboard');
        cy.dataCy('nav-vacancies').should('be.visible');
        cy.dataCy('nav-admin-users').should('not.exist');

        cy.request({ url: ADMIN_USERS, failOnStatusCode: false })
            .its('status')
            .should('eq', 403);
    });

    it('al desactivarla pierde la sesión abierta y el acceso; al reactivarla vuelve a entrar', () => {
        asNewAccount();
        cy.visit('/dashboard');
        cy.location('pathname').should('eq', '/dashboard');

        cy.loginAs('admin');
        cy.visit(ADMIN_USERS);
        accountRow(NEW_ACCOUNT.email).find('[data-cy="account-link"]').click();
        cy.dataCy('deactivate-account').click();
        cy.dataCy('confirm-deactivate-account').click();
        cy.dataCy('reactivate-account').should('be.visible');
        cy.get(
            '[data-cy="account-history-entry"][data-action="usuario.desactivado"]',
        ).should('exist');
        cy.get(
            '[data-cy="account-history-entry"][data-action="usuario.creado"]',
        ).should('exist');

        // The session opened before the deactivation ends on its next request.
        asNewAccount();
        cy.visit('/dashboard');
        cy.location('pathname').should('eq', '/login');
        cy.get('[role="status"]').should(
            'contain',
            'Esta cuenta está desactivada',
        );

        // And the correct password no longer lets it in.
        loginWith(NEW_ACCOUNT.email, NEW_ACCOUNT.password);
        cy.dataCy('login-error').should(
            'contain',
            'Esta cuenta está desactivada',
        );
        cy.location('pathname').should('eq', '/login');

        cy.loginAs('admin');
        cy.visit(ADMIN_USERS);
        cy.dataCy('filter-desactivada').click();
        accountRow(NEW_ACCOUNT.email).find('[data-cy="account-link"]').click();
        cy.dataCy('reactivate-account').click();
        cy.dataCy('deactivate-account').should('be.visible');

        cy.clearAllCookies();
        loginWith(NEW_ACCOUNT.email, NEW_ACCOUNT.password);
        cy.location('pathname').should('eq', '/dashboard');
    });

    it('el administrador no puede desactivarse ni quitarse su rol', () => {
        cy.loginAs('admin');
        cy.fixture('demo').then(({ users }) => {
            cy.visit(`${ADMIN_USERS}/${users.admin.id}/editar`);
            cy.dataCy('self-deactivation-note').should('be.visible');
            cy.dataCy('deactivate-account').should('not.exist');
            cy.dataCy('account-role-locked').should('contain', 'Administrador');

            // A manual request gets the same rule from the server, not just a hidden button.
            cy.appRequest(
                'POST',
                `${ADMIN_USERS}/${users.admin.id}/desactivar`,
            ).then((response) => {
                expect(response.status).to.eq(422);
                expect(response.body.message).to.contain(
                    'No puede desactivar su propia cuenta',
                );
            });
        });
    });

    it('los demás roles no llegan a la administración por URL ni por petición manual', () => {
        cy.fixture('demo').then(({ users }) => {
            ['hr', 'approver', 'evaluator', 'requester', 'candidate'].forEach(
                (role) => {
                    cy.loginAs(role);
                    cy.visit('/dashboard');
                    cy.dataCy('nav-admin-users').should('not.exist');

                    cy.request({ url: ADMIN_USERS, failOnStatusCode: false })
                        .its('status')
                        .should('eq', 403);
                    cy.appRequest(
                        'POST',
                        `${ADMIN_USERS}/${users.hrA.id}/desactivar`,
                    )
                        .its('status')
                        .should('eq', 403);
                },
            );
        });

        // The refused requests changed nothing: the target account still signs in.
        cy.loginAs('hr');
        cy.request({ url: '/dashboard', followRedirect: false })
            .its('status')
            .should('eq', 200);
    });

    it('el administrador no accede a otra organización ni al reclutamiento', () => {
        cy.loginAs('admin');

        cy.fixture('demo').then(({ users }) => {
            cy.request({
                url: `${ADMIN_USERS}/${users.hrOrgB.id}/editar`,
                failOnStatusCode: false,
            })
                .its('status')
                .should('eq', 404);
            cy.appRequest(
                'POST',
                `${ADMIN_USERS}/${users.hrOrgB.id}/desactivar`,
            )
                .its('status')
                .should('eq', 404);
        });

        ['/vacantes', '/auditoria', '/reportes'].forEach((url) => {
            cy.request({ url, failOnStatusCode: false })
                .its('status')
                .should('eq', 403);
        });
        // Lote funcional: vacancy 2 is of the school organization, another one for the administrator of El Castor.
        cy.request({
            url: '/vacantes/2/postulaciones',
            failOnStatusCode: false,
        })
            .its('status')
            .should('eq', 404);

        // Fase 2B: the job requests do not exist in the mining version (404 for everybody); in the inherited mode the
        // administrator is refused (403).
        const mining = Cypress.env('CASTOR_FLUJO_MINERO') !== false;

        cy.request({ url: '/requerimientos', failOnStatusCode: false })
            .its('status')
            .should('eq', mining ? 404 : 403);

        if (mining) {
            cy.fixture('demo').then((demo) => {
                cy.request({
                    url: `/postulaciones/${demo.mining.applications.evaluated.id}`,
                    failOnStatusCode: false,
                })
                    .its('status')
                    .should('eq', 403);
                cy.appRequest(
                    'POST',
                    `/postulaciones/${demo.mining.applications.inEvaluation.id}/evaluacion-inicial/iniciar`,
                )
                    .its('status')
                    .should('eq', 403);
            });
        }
    });

    // L-07 (cierre de pendientes de la Fase 2A): the page never scrolls horizontally and every action stays inside
    // the visible width, also when reached with the keyboard. The table may only scroll inside its own region.
    [360, 768, 1366].forEach((width) => {
        it(`las pantallas de administración caben y se usan a ${width} px`, () => {
            cy.viewport(width, 800);
            cy.loginAs('admin');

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

            cy.visit(ADMIN_USERS);
            noPageOverflow();
            insideView('[data-cy="new-account"]');
            insideView('[data-cy="status-filters"] button');
            // If the table ever needs horizontal scrolling, it happens inside this focusable, labelled region.
            cy.dataCy('accounts-table')
                .closest('[role="region"]')
                .should('have.attr', 'tabindex', '0')
                .and('have.attr', 'aria-label');
            cy.dataCy('account-link').first().focus();
            insideView('[data-cy="account-link"]:focus');

            cy.visit(`${ADMIN_USERS}/crear`);
            noPageOverflow();
            insideView('[data-cy="save-account"]');
            insideView('[data-cy="account-password-confirmation"]');

            // Lote funcional: an account of El Castor (the school's belong to another organization): the one created
            // in this spec, active again after its reactivation.
            cy.visit(ADMIN_USERS);
            accountRow(NEW_ACCOUNT.email)
                .find('[data-cy="account-link"]')
                .click();
            cy.location('pathname').should('match', /\/editar$/);
            noPageOverflow();
            insideView('[data-cy="update-account"]');
            insideView('[data-cy="deactivate-account"]');
            cy.dataCy('deactivate-account').focus();
            cy.focused().should('have.attr', 'data-cy', 'deactivate-account');
        });
    });
});
