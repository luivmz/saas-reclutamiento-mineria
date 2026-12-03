// Cypress E2E suite configuration. See docs/testing/cypress-e2e.md and docs/docker.md.
const fs = require('fs');
const path = require('path');

// Value of a key in an env file of the project root (e.g. .env.e2e), or '' if the file or the key is missing.
function valueFromEnvFile(file, key) {
    try {
        const line = fs
            .readFileSync(path.join(__dirname, file), 'utf8')
            .split(/\r?\n/)
            .find((entry) => entry.startsWith(`${key}=`));

        return line
            ? line
                  .slice(key.length + 1)
                  .trim()
                  .replace(/^"(.*)"$/, '$1')
            : '';
    } catch {
        return '';
    }
}

// Token for the guarded /__e2e/* endpoints of the isolated E2E app: CYPRESS_E2E_TOKEN or E2E_TOKEN (Docker, from
// .env.e2e) or, for `cypress open` on the host, E2E_TOKEN read from .env.e2e.
function tokenFromEnvFile(file) {
    return valueFromEnvFile(file, 'E2E_TOKEN');
}

// Effective value of a flag of the E2E app: the cypress service receives .env.e2e as environment (env_file); on the
// host the file itself is read.
function flagOn(key) {
    const value =
        process.env[key] !== undefined && process.env[key] !== ''
            ? process.env[key]
            : valueFromEnvFile('.env.e2e', key);

    return ['true', '1', 'on', 'yes', '(true)'].includes(
        String(value).trim().toLowerCase(),
    );
}

// Fase 2B: the mining version (CASTOR_FLUJO_MINERO) is on unless the E2E app explicitly turns it off.
function miningFlowOn() {
    const raw =
        process.env.CASTOR_FLUJO_MINERO !== undefined &&
        process.env.CASTOR_FLUJO_MINERO !== ''
            ? process.env.CASTOR_FLUJO_MINERO
            : valueFromEnvFile('.env.e2e', 'CASTOR_FLUJO_MINERO');

    return !['false', '0', 'off', 'no', '(false)'].includes(
        String(raw).trim().toLowerCase(),
    );
}

/*
 * Suites (E2E_SUITE). See docs/testing/cypress-e2e.md, «Suites de El Castor» and §17.
 *  - castor (default): the El Castor mining version (CASTOR_FLUJO_MINERO on), with ML-01 (ML_SERVICE_ENABLED) and
 *    ML-02 / F37 evidence (EXPERIMENTAL_EVIDENCIAS) OFF. Every spec except the experimental and the inherited ones.
 *    It refuses to start if the mining version is off or either flag is on.
 *  - heredada: the full regression of the inherited flow (job requests, evaluator, interviews, ranking, final
 *    decision, selection, ML-01 panel), whose code is kept although the mining version answers it with 404 or 403.
 *    Every spec except the experimental and the mining-only ones; the shared specs take their inherited branch.
 *    It refuses to start unless CASTOR_FLUJO_MINERO=false.
 *  - experimental: only the experimental specs (inherited flow + F37 evidence). It refuses to start unless
 *    EXPERIMENTAL_EVIDENCIAS=true and CASTOR_FLUJO_MINERO=false.
 * The exclusions are explicit and announced on every run: nothing is skipped silently.
 */
const EXPERIMENTAL_SPECS = ['cypress/e2e/e2e-21-evidencias-experimental.cy.js'];
// Fase 2B: specs of inherited operations that the mining version answers with 404 or 403. Each one is listed, with
// the reason and its mining replacement, in FASE_2B_FLUJO_RECLUTAMIENTO.md.
const LEGACY_SPECS = [
    'cypress/e2e/e2e-02-register-job-request.cy.js',
    'cypress/e2e/e2e-03-approve-job-request.cy.js',
    'cypress/e2e/e2e-04-configure-publish-vacancy.cy.js',
    'cypress/e2e/e2e-06-shortlist-candidate.cy.js',
    'cypress/e2e/e2e-07-evaluator-records-results.cy.js',
    'cypress/e2e/e2e-08-comparison-ranking.cy.js',
    'cypress/e2e/e2e-09-human-final-decision.cy.js',
    'cypress/e2e/e2e-10-selection-and-closure.cy.js',
    'cypress/e2e/e2e-13-full-recruitment-flow.cy.js',
    'cypress/e2e/e2e-14-target-completion-form.cy.js',
    'cypress/e2e/e2e-15-operational-risk-panel.cy.js',
    'cypress/e2e/e2e-20-recorrido-demo.cy.js',
    'cypress/e2e/e2e-25-reports.cy.js',
    // Rediseño de El Castor (autorizado por el equipo): escenas retiradas de la portada y del listado heredados
    // (escena 3D, vídeo de la carpeta, anfitrión animado y escena Spline). Sus comprobaciones generales
    // (navegación, accesibilidad, responsive y funcionamiento) se conservan en E2E-35, de la suite «castor».
    'cypress/e2e/e2e-18-profundidad-portada.cy.js',
    'cypress/e2e/e2e-22-portada-visual.cy.js',
    'cypress/e2e/e2e-23-portada-carpeta.cy.js',
    'cypress/e2e/e2e-24-anfitrion-empleos.cy.js',
    'cypress/e2e/e2e-29-proceso-postulacion.cy.js',
];
// Fase 2B: specs of the mining flow only (they need the CastorDemoFlowSeeder data, seeded only in the mining version).
const MINING_SPECS = [
    'cypress/e2e/e2e-33-vacantes-mineras.cy.js',
    'cypress/e2e/e2e-34-flujo-minero.cy.js',
    'cypress/e2e/e2e-35-portada-castor.cy.js',
    'cypress/e2e/e2e-36-filtro-documentos-reportes.cy.js',
];
const SUITES = ['castor', 'heredada', 'experimental'];
const SUITE = process.env.E2E_SUITE || 'castor';
const MINING = miningFlowOn();

if (!SUITES.includes(SUITE)) {
    throw new Error(
        `E2E_SUITE desconocida «${SUITE}». Valores admitidos: castor (predeterminada), heredada y experimental.`,
    );
}

if (
    SUITE === 'castor' &&
    (!MINING ||
        flagOn('EXPERIMENTAL_EVIDENCIAS') ||
        flagOn('ML_SERVICE_ENABLED'))
) {
    throw new Error(
        'La suite predeterminada de El Castor exige la versión minera (CASTOR_FLUJO_MINERO ausente o true), EXPERIMENTAL_EVIDENCIAS=false y ML_SERVICE_ENABLED=false en .env.e2e.',
    );
}

if (SUITE === 'heredada' && MINING) {
    throw new Error(
        'La suite heredada exige CASTOR_FLUJO_MINERO=false en .env.e2e: sus operaciones están fuera de la versión minera.',
    );
}

if (
    SUITE === 'experimental' &&
    (!flagOn('EXPERIMENTAL_EVIDENCIAS') || MINING)
) {
    throw new Error(
        'La suite experimental (E2E-21) exige EXPERIMENTAL_EVIDENCIAS=true y CASTOR_FLUJO_MINERO=false en .env.e2e. El Castor mantiene ambas cosas fuera por omisión.',
    );
}

console.log(
    {
        castor: `[E2E] Suite «castor» (predeterminada): versión minera, ML-01 y ML-02 desactivados. Excluye: ${EXPERIMENTAL_SPECS.join(', ')} (suite «experimental») y ${LEGACY_SPECS.length} specs del flujo heredado (suite «heredada»): ${LEGACY_SPECS.join(', ')}.`,
        heredada: `[E2E] Suite «heredada»: regresión del flujo heredado con CASTOR_FLUJO_MINERO=false. Excluye: ${EXPERIMENTAL_SPECS.join(', ')} (suite «experimental») y los specs solo mineros ${MINING_SPECS.join(', ')}.`,
        experimental: `[E2E] Suite «experimental»: solo ${EXPERIMENTAL_SPECS.join(', ')}, con EXPERIMENTAL_EVIDENCIAS=true y el flujo heredado.`,
    }[SUITE],
);

const SPEC_PATTERNS = {
    castor: 'cypress/e2e/**/*.cy.js',
    heredada: 'cypress/e2e/**/*.cy.js',
    experimental: EXPERIMENTAL_SPECS,
};
const EXCLUDED = {
    castor: [...EXPERIMENTAL_SPECS, ...LEGACY_SPECS],
    heredada: [...EXPERIMENTAL_SPECS, ...MINING_SPECS],
    experimental: [],
};

module.exports = {
    e2e: {
        // app-e2e published on the host; overridden by CYPRESS_baseUrl (http://app-e2e:8000 inside Docker Compose).
        baseUrl: 'http://127.0.0.1:8181',
        specPattern: SPEC_PATTERNS[SUITE],
        excludeSpecPattern: ['*.hot-update.js', ...EXCLUDED[SUITE]],
        supportFile: 'cypress/support/e2e.js',
        fixturesFolder: 'cypress/fixtures',
        screenshotsFolder: 'cypress/screenshots',
        videosFolder: 'cypress/videos',
        screenshotOnRunFailure: true,
        video: false,
        testIsolation: true,
        viewportWidth: 1280,
        viewportHeight: 800,
        defaultCommandTimeout: 10000,
        pageLoadTimeout: 60000,
        // No automatic retries: an intermittent failure must be investigated, not hidden.
        retries: { runMode: 0, openMode: 0 },
        env: {
            E2E_SUITE: SUITE,
            CASTOR_FLUJO_MINERO: MINING,
            APP_TIMEZONE: 'America/Lima',
            DEMO_PASSWORD: 'password',
            E2E_TOKEN:
                process.env.CYPRESS_E2E_TOKEN ||
                process.env.E2E_TOKEN ||
                tokenFromEnvFile('.env.e2e'),
        },
    },
};
