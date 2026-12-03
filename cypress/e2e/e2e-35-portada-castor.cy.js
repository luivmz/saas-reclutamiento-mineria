/**
 * E2E-35 · Portada y portal de empleos de El Castor (rediseño minero).
 *
 * Comprueba en la aplicación real, en la versión minera:
 *  - la portada: un solo h1, las tres acciones (convocatorias, crear cuenta, iniciar sesión) por teclado y con foco
 *    visible, las convocatorias reales con cargo, área, ubicación y fecha límite, el proceso real en cuatro etapas y
 *    los requisitos para postular;
 *  - que no descarga vídeo, escenas 3D ni Spline, que no pide nada a otros dominios y que el movimiento reducido no
 *    oculta nada;
 *  - que se lee en claro y en oscuro y que no se desborda a 320, 360, 768 y 1366 px;
 *  - el listado y el detalle de empleos con la identidad nueva, los filtros a la vista y sin el anfitrión animado.
 * Datos ficticios (CastorDemoFlowSeeder). Solo aplica a la versión minera.
 */
const mining = Cypress.env('CASTOR_FLUJO_MINERO') !== false;

/**
 * Contraste WCAG entre el color de un elemento y el fondo opaco que tiene detrás (el mismo método que E2E-19: los
 * colores del sistema son oklch y un lienzo de 1×1 los convierte a sRGB tal como los pinta el navegador).
 */
function contrast(el) {
    const win = el.ownerDocument.defaultView;
    const canvas = el.ownerDocument.createElement('canvas');

    canvas.width = canvas.height = 1;

    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    const rgba = (css) => {
        ctx.clearRect(0, 0, 1, 1);
        ctx.fillStyle = css;
        ctx.fillRect(0, 0, 1, 1);

        const [r, g, b, a] = ctx.getImageData(0, 0, 1, 1).data;

        return [r, g, b, a / 255];
    };
    const over = (top, below) =>
        [0, 1, 2]
            .map((i) => top[i] * top[3] + below[i] * (1 - top[3]))
            .concat(1);
    const luminance = (c) => {
        const [r, g, b] = c.slice(0, 3).map((v) => {
            const s = v / 255;

            return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
        });

        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    const layers = [];

    for (let node = el; node; node = node.parentElement) {
        const c = rgba(win.getComputedStyle(node).backgroundColor);

        if (c[3] > 0) layers.push(c);
        if (c[3] >= 1) break;
    }

    const back = layers.reduceRight(
        (below, top) => over(top, below),
        [255, 255, 255, 1],
    );
    const text = over(rgba(win.getComputedStyle(el).color), back);
    const [l1, l2] = [luminance(text), luminance(back)].sort((a, b) => b - a);

    return (l1 + 0.05) / (l2 + 0.05);
}

const noOverflow = () =>
    cy.document().then((doc) => {
        expect(
            doc.documentElement.scrollWidth - doc.documentElement.clientWidth,
            'desborde horizontal',
        ).to.be.lessThan(2);
    });

describe('E2E-35 · Portada y portal de empleos de El Castor', () => {
    before(function () {
        if (!mining) {
            this.skip();
        }

        cy.resetDatabase();
    });

    it('presenta El Castor con un solo h1, sus tres acciones y las convocatorias reales', () => {
        cy.visit('/');
        cy.title().should('contain', 'El Castor');
        cy.get('h1').should('have.length', 1).and('contain', 'minera');
        cy.get('body')
            .invoke('text')
            .should('not.match', /Colegio|colegio/);

        cy.dataCy('cta-jobs').should('have.attr', 'href', '/empleos');
        cy.dataCy('cta-register').should('have.attr', 'href', '/register');
        cy.dataCy('cta-login').should('have.attr', 'href', '/login');

        cy.dataCy('open-vacancies-count')
            .invoke('text')
            .then((text) => {
                const open = Number(text.match(/\d+/)?.[0] ?? 0);

                cy.dataCy('landing-call').should(
                    'have.length',
                    Math.min(open, 6),
                );
            });
        cy.fixture('demo').then(({ mining: demo }) => {
            cy.contains('[data-cy="landing-call"]', demo.vacancies.main.title)
                .should('contain', 'Operaciones Mina')
                .and('contain', 'Postulaciones hasta')
                .find('[data-cy="landing-call-link"]')
                .should(
                    'have.attr',
                    'href',
                    `/empleos/${demo.vacancies.main.id}`,
                );
            // The draft and the call with its reception closed are not offered.
            cy.dataCy('landing-calls')
                .should('not.contain', demo.vacancies.draft.title)
                .and('not.contain', demo.vacancies.receptionClosed.title);
        });
        cy.dataCy('landing-all-calls').click();
        cy.location('pathname').should('eq', '/empleos');
    });

    it('explica el proceso real en cuatro etapas, sin anunciar funciones que no existen', () => {
        cy.visit('/');
        cy.dataCy('landing-step').should('have.length', 4);
        [
            'Registro',
            'Postulación',
            'Evaluación inicial',
            'Preselección',
        ].forEach((title, index) =>
            cy.dataCy('landing-step').eq(index).should('contain', title),
        );
        cy.dataCy('landing-process')
            .should('contain', 'no es una oferta de empleo ni una contratación')
            .invoke('text')
            .should(
                'not.match',
                /filtro autom|clasificaci|ranking|entrevista|etapas siguientes/i,
            );
        cy.dataCy('landing-requirements').should(
            'contain',
            'PDF de hasta 5 MB',
        );
        cy.dataCy('landing-register').should('have.attr', 'href', '/register');
        cy.dataCy('mine-illustration')
            .should('have.attr', 'aria-hidden', 'true')
            .and('have.css', 'pointer-events', 'none');
    });

    it('las acciones se recorren con el teclado y muestran el foco', () => {
        cy.viewport(1280, 800);
        cy.visit('/');
        const visibleFocus = (cy_) =>
            cy
                .focused()
                .should('have.attr', 'data-cy', cy_)
                .then(($el) => {
                    const style = getComputedStyle($el[0]);

                    expect(
                        style.outlineStyle !== 'none' ||
                            style.boxShadow !== 'none',
                        `foco visible en ${cy_}`,
                    ).to.eq(true);
                });

        cy.dataCy('cta-jobs').focus();
        visibleFocus('cta-jobs');
        cy.press(Cypress.Keyboard.Keys.TAB);
        visibleFocus('cta-register');
        cy.press(Cypress.Keyboard.Keys.TAB);
        visibleFocus('cta-login');
    });

    it('no descarga vídeo, escenas ni recursos de otros dominios', () => {
        const requests = [];

        cy.intercept({ url: '**' }, (req) => {
            requests.push(req.url);
        });
        cy.visit('/');
        cy.scrollTo('bottom');
        cy.visit('/empleos');
        cy.fixture('demo').then(({ mining: demo }) => {
            cy.visit(`/empleos/${demo.vacancies.main.id}`);
        });
        cy.get('video').should('not.exist');
        cy.dataCy('job-host').should('not.exist');
        cy.wrap(requests).should((urls) => {
            const base = new URL(Cypress.config('baseUrl')).host;

            urls.forEach((url) => {
                const { host, pathname } = new URL(url);

                expect(host, url).to.eq(base);
                expect(url).not.to.match(
                    /\.(mp4|webm|splinecode|glb)(\?|$)|spline/i,
                );
                if (pathname.startsWith('/media/')) {
                    expect(pathname).to.match(
                        /^\/media\/castor\/(portada|proceso)-(escritorio|movil)\.webp$/,
                    );
                }
            });
        });
    });

    it('con movimiento reducido no queda nada oculto', () => {
        cy.visit('/', {
            onBeforeLoad: (win) => {
                cy.stub(win, 'matchMedia')
                    .callThrough()
                    .withArgs('(prefers-reduced-motion: reduce)')
                    .returns({
                        matches: true,
                        media: '(prefers-reduced-motion: reduce)',
                        addEventListener() {},
                        removeEventListener() {},
                        addListener() {},
                        removeListener() {},
                    });
            },
        });
        cy.get('[data-reveal="hidden"]').should('not.exist');
        cy.dataCy('landing-process').should('be.visible');
    });

    ['light', 'dark'].forEach((theme) => {
        it(`se lee en tema ${theme === 'light' ? 'claro' : 'oscuro'}`, () => {
            cy.visit('/', {
                onBeforeLoad: (win) =>
                    win.localStorage.setItem('appearance', theme),
            });
            cy.get('h1').then(($h1) =>
                expect(contrast($h1[0]), 'h1').to.be.at.least(4.5),
            );
            cy.dataCy('open-vacancies-count').then(($el) =>
                expect(contrast($el[0]), 'contador').to.be.at.least(4.5),
            );
            cy.dataCy('cta-jobs').then(($el) =>
                expect(contrast($el[0]), 'acción principal').to.be.at.least(
                    4.5,
                ),
            );
            cy.get('#convocatorias-vigentes').then(($el) =>
                expect(contrast($el[0]), 'título de sección').to.be.at.least(
                    4.5,
                ),
            );
            cy.get('#como-postular').then(($el) =>
                expect(contrast($el[0]), 'título de proceso').to.be.at.least(
                    4.5,
                ),
            );
            cy.dataCy('landing-call')
                .first()
                .find('p')
                .first()
                .then(($area) =>
                    expect(contrast($area[0]), 'área').to.be.at.least(4.5),
                );
        });
    });

    [320, 360, 768, 1366].forEach((width) => {
        it(`a ${width} px la portada, el listado y el detalle no se desbordan`, () => {
            cy.viewport(width, 900);
            cy.visit('/');
            noOverflow();
            cy.dataCy('cta-jobs').should('be.visible');
            const variant = width < 1024 ? 'movil' : 'escritorio';

            [
                ['mine-illustration', 'portada'],
                ['process-illustration', 'proceso'],
            ].forEach(([selector, asset]) => {
                cy.dataCy(selector)
                    .find('img')
                    .scrollIntoView()
                    .should(($img) => {
                        const img = $img[0];
                        const { width, height } = img.getBoundingClientRect();

                        expect(img.naturalWidth, asset).to.be.greaterThan(0);
                        expect(new URL(img.currentSrc).pathname).to.eq(
                            `/media/castor/${asset}-${variant}.webp`,
                        );
                        expect(img.alt).to.eq('');
                        expect(width / height, asset).to.be.closeTo(
                            168 / 95,
                            0.01,
                        );
                    });
            });
            cy.visit('/empleos');
            noOverflow();
            cy.fixture('demo').then(({ mining: demo }) => {
                cy.visit(`/empleos/${demo.vacancies.main.id}`);
                noOverflow();
                cy.dataCy('apply-panel').should('exist');
            });
        });
    });

    it('el listado muestra el área de cada convocatoria y los filtros a la vista', () => {
        cy.viewport(1366, 900);
        cy.visit('/empleos');
        cy.dataCy('page-title').should('contain', 'Convocatorias');
        cy.dataCy('jobs-filter-area').should('be.visible');
        cy.fixture('demo').then(({ mining: demo }) => {
            cy.contains(
                '[data-cy="job-card"]',
                demo.vacancies.main.title,
            ).should('contain', 'Operaciones Mina');
            cy.visit(`/empleos/${demo.vacancies.main.id}`);
            cy.dataCy('page-title').should(
                'contain',
                demo.vacancies.main.title,
            );
            cy.contains('dt', 'Área').should('exist');
        });
    });

    // Comprobaciones generales que hacían E2E-18, 22, 23, 24 y 29 sobre la portada heredada (Fase de rediseño:
    // esos specs pasaron a la suite «heredada» en lo que prueban sus escenas retiradas).
    ['light', 'dark'].forEach((theme) => {
        it(`búsqueda, ida a una oferta y regreso conservan la consulta, en tema ${theme === 'light' ? 'claro' : 'oscuro'}`, () => {
            cy.viewport(1280, 800);
            cy.visit('/empleos', {
                onBeforeLoad: (win) =>
                    win.localStorage.setItem('appearance', theme),
            });
            cy.dataCy('jobs-search').type('Operador{enter}');
            cy.location('search').should('contain', 'q=Operador');
            cy.dataCy('job-card').should('have.length.at.least', 1);
            cy.dataCy('job-detail-link')
                .first()
                .then(($link) => {
                    const title = $link.text().trim();

                    cy.wrap($link).click();
                    cy.dataCy('page-title').should('have.text', title);
                });
            // El detalle: contenido en HTML y acceso que conserva la convocatoria (DEF-30).
            cy.contains('La convocatoria').should('be.visible');
            cy.contains('Perfil del puesto').should('be.visible');
            cy.contains('Criterios de evaluación').should('be.visible');
            cy.get('body')
                .invoke('text')
                .should('not.match', /REQ-\d{4}-\d+/);
            cy.location('pathname').then((path) => {
                cy.dataCy('apply-login')
                    .focus()
                    .should('be.focused')
                    .and(
                        'have.attr',
                        'href',
                        `/login?convocatoria=${path.split('/').pop()}`,
                    );
            });
            cy.dataCy('apply-register').should('be.visible');
            cy.go('back');
            cy.location('search').should('contain', 'q=Operador');
        });
    });

    it('a 320 px el detalle conserva sus acciones', () => {
        cy.viewport(320, 640);
        cy.fixture('demo').then(({ mining: demo }) => {
            cy.visit(`/empleos/${demo.vacancies.main.id}`);
        });
        noOverflow();
        cy.dataCy('apply-register').scrollIntoView().should('be.visible');
        cy.dataCy('apply-login').scrollIntoView().should('be.visible');
    });

    it('las ilustraciones son decorativas y el SVG respalda la cabecera', () => {
        cy.viewport(1366, 900);
        cy.intercept('/media/castor/portada-escritorio.webp', {
            statusCode: 404,
        }).as('missingHero');
        cy.visit('/');
        cy.wait('@missingHero');
        cy.dataCy('mine-illustration')
            .should('match', 'svg')
            .should('have.attr', 'aria-hidden', 'true')
            .find('a, button, input, [tabindex]')
            .should('not.exist');
        cy.dataCy('mine-illustration').should(($svg) => {
            const { width, height } = $svg[0].getBoundingClientRect();

            expect(width / height).to.be.closeTo(168 / 95, 0.01);
        });
        cy.dataCy('process-illustration')
            .should('have.attr', 'aria-hidden', 'true')
            .find('a, button, input, [tabindex]')
            .should('not.exist');
    });

    it('a 320 px y con movimiento reducido, el proceso es HTML estático y se recorre con el teclado', () => {
        cy.viewport(320, 640);
        cy.visit('/', {
            onBeforeLoad: (win) => {
                cy.stub(win, 'matchMedia')
                    .callThrough()
                    .withArgs('(prefers-reduced-motion: reduce)')
                    .returns({
                        matches: true,
                        media: '(prefers-reduced-motion: reduce)',
                        addEventListener() {},
                        removeEventListener() {},
                        addListener() {},
                        removeListener() {},
                    });
            },
        });
        noOverflow();
        cy.dataCy('landing-process')
            .find('canvas, video, iframe')
            .should('not.exist');
        cy.dataCy('landing-step')
            .should('have.length', 4)
            .each(($step) => {
                expect(
                    $step[0].getBoundingClientRect().width,
                ).to.be.greaterThan(0);
            });
        cy.dataCy('landing-register').focus();
        cy.focused().should('have.attr', 'data-cy', 'landing-register');
    });
});
