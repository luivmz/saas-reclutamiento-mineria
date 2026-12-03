# Suite E2E con Cypress (Fase 9)

Suite formal, versionada y reproducible de pruebas end-to-end. **Complementa** a PHPUnit (unitarias, feature, autorización y aislamiento multiempresa) y no lo reemplaza.

## 1. Versión y navegador

| Elemento | Valor |
|---|---|
| Cypress | **15.3.0** (imagen oficial `cypress/included:15.3.0`) |
| Navegador | **Electron 136 (headless)** |
| Ejecución | Servicio `cypress` de Docker Compose (perfil `e2e`) contra el entorno aislado `http://app-e2e:8000` (desde la Fase 10; ver `docs/docker.md`) |
| Reintentos | Ninguno (`retries: 0`): un fallo intermitente se investiga, no se oculta |
| Aislamiento | `testIsolation: true` (cookies y almacenamiento limpios entre tests) |
| Evidencia | Capturas solo en fallos (`cypress/screenshots`, ignorado por Git); sin video |
| Viewport | 1280×800 |

## 2. Instalación y configuración

No se agregan dependencias npm a la aplicación: Cypress se ejecuta desde su imagen oficial.

| Archivo | Propósito |
|---|---|
| `cypress.config.cjs` | Configuración. `baseUrl` por defecto `http://localhost:8001` (`app-e2e` publicado en el host), sobrescrita por `CYPRESS_baseUrl=http://app-e2e:8000` en Docker. El token se lee de `CYPRESS_E2E_TOKEN` o `E2E_TOKEN` (inyectado desde `.env.e2e`) o, para `cypress open` en el host, desde `.env.e2e`. Zona horaria de fechas: `APP_TIMEZONE=America/Lima`. |
| `docker-compose.yml` → servicios `app-e2e`, `queue-e2e`, `cypress` (perfil `e2e`) | Entorno aislado con `APP_ENV=e2e`. `cypress` usa la imagen fijada, `entrypoint` `cypress run --browser electron` (admite `--spec`), `env_file: .env.e2e` y depende de `app-e2e` y `queue-e2e` (healthy). |
| `package.json` | Scripts `e2e:setup`, `e2e:up`, `e2e:reset`, `cy:run` y `cy:open`. |
| `config/e2e.php` | `E2E_ENABLED` (por defecto `false`), `E2E_TOKEN` y `E2E_DATABASE` (por defecto `reclutamiento_e2e`). |

### Variables necesarias (solo en `.env.e2e`, nunca versionado)

`npm run e2e:setup` crea `.env.e2e` desde `.env.e2e.example` con `APP_KEY` y `E2E_TOKEN` aleatorios, sin mostrarlos:

```dotenv
APP_ENV=e2e
DB_DATABASE=reclutamiento_e2e
E2E_ENABLED=true
E2E_TOKEN=<generado>
E2E_DATABASE=reclutamiento_e2e
```

El entorno normal (`.env`) mantiene `E2E_ENABLED=false`, por lo que ahí los endpoints responden 404. La contraseña de los usuarios demo (`password`, ficticia, ver `docs/demo-users.md`) está en la configuración de Cypress como `DEMO_PASSWORD`.

## 3. Preparación y reset de datos

Cada spec empieza desde un **estado conocido** que genera `DemoSeeder` (`docs/demo-users.md`), en la base aislada `reclutamiento_e2e`.

- **`php artisan e2e:reset`** (`npm run e2e:reset`) ejecuta `migrate:fresh --seed`, vacía la cola y limpia la caché (incluidos los contadores de intentos de login). En producción se niega a ejecutarse.
- **`POST /__e2e/reset`** es el mismo reset expuesto para Cypress (`cy.resetDatabase()`).
- **`GET /__e2e/queue`** devuelve los trabajos pendientes en la cola, para `cy.waitForQueue()`.

Seguridad de los endpoints (`EnsureE2eSupportEnabled` y `E2eEnvironment`, cubiertas por `tests/Feature/Testing/E2eSupportTest.php` y `E2eEnvironmentTest.php`, 11 pruebas):

- Responden **404** si `E2E_ENABLED` está desactivado o el entorno es producción.
- Responden **403** sin cabecera `X-E2E-Token` o con un token incorrecto (comparación con `hash_equals`).
- El reset responde **409** (o el comando falla, o el servicio lanza una excepción) si la base activa no es exactamente `E2E_DATABASE` (DEF-13).
- Se registran fuera del grupo `web`, por lo que no usan sesión ni CSRF.

Desde la Fase 10 el reset **ya no afecta** la base de desarrollo y demostración (`reclutamiento`): la suite usa `app-e2e` con `reclutamiento_e2e` y bases Redis propias (DB 2 y 3).

### Colas y notificaciones

Las notificaciones son `ShouldQueue` y las procesa el servicio `queue-e2e` (worker Redis del entorno aislado), del que depende el servicio `cypress`. Antes de afirmar sobre notificaciones, los specs llaman a `cy.waitForQueue()`. Este comando consulta el tamaño real de la cola cada 250 ms, hasta 40 veces, y falla con un mensaje explícito si no se vacía. No hay esperas fijas.

## 4. Estructura

```text
cypress.config.cjs
cypress/
├── e2e/                      14 specs (*.cy.js): e2e-00 de soporte y E2E-01 a E2E-13 (20 desde la Fase 21; ver §9)
├── fixtures/
│   ├── users.json            correos de usuarios demo por rol (ficticios)
│   ├── demo.json             IDs y nombres que genera DemoSeeder
│   └── cv-ficticio.pdf       CV PDF ficticio para la carga
└── support/
    ├── e2e.js
    ├── commands.js           comandos personalizados
    └── dates.js              appDate(): fechas en la zona horaria de la aplicación (DEF-12)
```

Comandos personalizados (solo los que evitan duplicación):

| Comando | Uso |
|---|---|
| `cy.dataCy(name)` | Selecciona por `data-cy` |
| `cy.resetDatabase()` | Reset al estado conocido |
| `cy.loginAs(role)` | Login real por formulario, una vez por rol, con `cy.session` |
| `cy.waitForQueue()` | Espera por estado real de la cola |
| `cy.appRequest(method, url, body)` | Petición autenticada con CSRF y `Accept: application/json`, para los negativos |
| `cy.idFromPath(regex)` | Obtiene el ID de la URL tras una redirección |

Reglas seguidas:
- Solo selectores `data-cy` o atributos de datos (`data-kind`, `data-status`, `data-action`, `data-position`).
- Sin clases de Tailwind y sin `cy.wait` arbitrarios.
- Se espera a URL, elementos visibles, estado de la interfaz y cola vacía.

## 5. Specs y propósito

| ID | Spec | Propósito | RF | Tests |
|---|---|---|---|---|
| Soporte | `e2e-00-app-dates.cy.js` | Verifica `appDate()`: con un instante fijo de las 21:30 en Lima (ya día siguiente en UTC), las fechas usadas por los specs siguen `America/Lima`. No accede a la aplicación. | DEF-12 | 3 |
| E2E-01 | `e2e-01-login.cy.js` | Login real de los 5 roles, con menú visible y oculto según el rol. Negativo: credenciales inválidas. | RF-08 y roles | 6 |
| E2E-02 | `e2e-02-register-job-request.cy.js` | El área solicitante registra y envía un requerimiento. Negativo: formulario vacío que no crea registros. | RF-01, RF-02 | 2 |
| E2E-03 | `e2e-03-approve-job-request.cy.js` | El aprobador aprueba un requerimiento validado. Negativo: rechazo sin motivo. | RF-03, RF-04 | 2 |
| E2E-04 | `e2e-04-configure-publish-vacancy.cy.js` | RR. HH. genera la vacante desde un requerimiento aprobado, la valida y la publica, y la vacante aparece en el portal. Negativo: ponderaciones que no suman 100, botón deshabilitado y publicación directa rechazada (422). | RF-05 a RF-07, RF-20 | 2 |
| E2E-05 | `e2e-05-candidate-apply.cy.js` | El postulante completa su perfil, carga su CV, postula y recibe la confirmación. | RF-08 a RF-11 | 1 |
| E2E-06 | `e2e-06-shortlist-candidate.cy.js` | RR. HH. revisa y preselecciona, y el postulante es notificado. Negativo: descarte sin motivo. | RF-12 a RF-15 | 2 |
| E2E-07 | `e2e-07-evaluator-records-results.cy.js` | El evaluador registra puntajes; un puntaje fuera de rango no se envía. | RF-19, RF-20 | 1 |
| E2E-08 | `e2e-08-comparison-ranking.cy.js` | RR. HH. consulta el ranking ponderado (orden, totales 85.5 / 83.5 / 68.5, fórmula y aviso). **El ranking no selecciona:** no hay decisión, RR. HH. no puede decidir y nadie queda como «Seleccionado». | RF-21, RF-22 | 1 |
| E2E-09 | `e2e-09-human-final-decision.cy.js` | La decisión exige justificación y confirmación humana. El aprobador elige al **segundo** del ranking y los estados de las postulaciones no cambian. | RF-23 | 2 |
| E2E-10 | `e2e-10-selection-and-closure.cy.js` | Tras la decisión humana, RR. HH. registra la selección y cierra la convocatoria. Los demás quedan como «No seleccionado» y cada candidato recibe su propio resultado. | RF-24 a RF-26 | 1 |
| E2E-11 | `e2e-11-multitenancy.cy.js` | La organización B no ve ni accede a vacantes, postulaciones ni requerimientos de A, y viceversa. La auditoría no se cruza. Las acciones sobre IDs ajenos se rechazan (403/404) sin efectos. | Multiempresa, RF-27 | 4 |
| E2E-12 | `e2e-12-negative-rules.cy.js` | Rol sin permiso (403); postulación a vacante cerrada (404 en el portal, 422 al postular); decisión por RR. HH. o evaluador (403); selección y cierre después del cierre (422). | RF-10, RF-23 a RF-25 | 4 |
| E2E-13 | `e2e-13-full-recruitment-flow.cy.js` | Flujo integral: requerimiento → aprobación → vacante → publicación → postulación → preselección → evaluación → entrevista → ranking (sin decisión automática) → decisión humana → selección → cierre → notificación → auditoría. | RF-01 a RF-27 | 12 |

**Total: 14 specs y 43 tests** desde la Fase 10 (en la Fase 9 eran 13 specs y 40 tests, sin `e2e-00`).

### Decisiones de diseño

- **Reset por spec o por test.** Los specs que modifican datos seedeados hacen reset en `beforeEach`. Los de solo lectura, o con tests que no interfieren entre sí (E2E-01, E2E-08, E2E-11, E2E-12), lo hacen una vez en `before`.
- **E2E-13 en un único spec ordenado.** El proceso es secuencial por naturaleza: cada `it` es un traspaso entre roles y pasa IDs al siguiente. Dividirlo duplicaría toda la preparación. Se acepta que un fallo detenga los pasos siguientes, porque el fallo indica exactamente dónde se rompió el flujo.
- **Multiempresa.** La cobertura principal sigue en PHPUnit (`CrossTenantAccessTest`, `OrganizationScopeTest`). E2E-11 solo verifica los casos más visibles de extremo a extremo.
- **Negativos.** Se usan peticiones HTTP autenticadas (`cy.appRequest`) para comprobar el rechazo del servidor y la interfaz para comprobar que la acción no se ofrece. Las matrices exhaustivas de autorización siguen en PHPUnit.

## 6. Comandos

```powershell
# Requisito: Docker Desktop en ejecución. cy:run crea .env.e2e si falta y levanta app-e2e y queue-e2e.
npm run cy:run                              # suite completa (headless, Electron, en Docker)
npm run cy:run -- --spec "cypress/e2e/e2e-10-*.cy.js"   # un spec
npm run e2e:setup                           # solo crear .env.e2e (APP_KEY y E2E_TOKEN aleatorios)
npm run e2e:up                              # solo levantar app-e2e y queue-e2e
npm run e2e:reset                           # reset manual de la base E2E (reclutamiento_e2e)
npm run cy:open                             # Cypress interactivo en el host (npx cypress@15.3.0)
```

Sin npm en el host: `docker compose run --rm --no-deps --entrypoint sh app docker/php/init-e2e-env.sh` y luego `docker compose --profile e2e run --rm cypress`.

Para `cy:open`, el host necesita Node y descarga el binario de Cypress la primera vez. Apunta a `http://localhost:8001` (`app-e2e`) y lee el token desde `.env.e2e`. **`cy:open` no se ejecutó durante la Fase 9** (solo se usó `cy:run` en Docker).

## 7. Resultados reales

### Ejecuciones durante el desarrollo

| Ejecución | Specs | Tests | Passed | Failed | Causa y corrección |
|---|---|---|---|---|---|
| E2E-01 a E2E-05 | 5 | 13 | 12 | 1 | E2E-04, negativo: el test esperaba que el botón «Publicar» no existiera. La aplicación lo muestra **deshabilitado** (`disabled` si la validación falla), lo que es correcto. El test ahora afirma `be.disabled` y además verifica que el servidor rechaza la publicación directa (422). |
| E2E-04, E2E-06 a E2E-10 | 6 | 9 | 8 | 1 | E2E-10: el test buscaba el texto «no seleccionado» en la notificación. El texto real de RF-26 es «…en esta oportunidad **no ha sido seleccionado(a)**». Se corrigió la aserción; la aplicación es correcta. |
| E2E-10 (reejecución) | 1 | 1 | 1 | 0 | — |
| E2E-11 a E2E-13 | 3 | 20 | 20 | 0 | — |

### Suite completa: primera corrida

Cypress 15.3.0 · Electron 136 (headless) · **13 specs · 40 tests · 40 passed · 0 failed · 0 pending · 0 skipped · 04:01**

### Suite completa: segunda corrida (estabilidad)

Cypress 15.3.0 · Electron 136 (headless) · **13 specs · 40 tests · 40 passed · 0 failed · 0 pending · 0 skipped · 03:56**

| Spec | Tests | 1.ª corrida | 2.ª corrida |
|---|---|---|---|
| e2e-01-login | 6 | 6/6 · 00:15 | 6/6 · 00:15 |
| e2e-02-register-job-request | 2 | 2/2 · 00:19 | 2/2 · 00:18 |
| e2e-03-approve-job-request | 2 | 2/2 · 00:15 | 2/2 · 00:15 |
| e2e-04-configure-publish-vacancy | 2 | 2/2 · 00:23 | 2/2 · 00:21 |
| e2e-05-candidate-apply | 1 | 1/1 · 00:12 | 1/1 · 00:12 |
| e2e-06-shortlist-candidate | 2 | 2/2 · 00:18 | 2/2 · 00:18 |
| e2e-07-evaluator-records-results | 1 | 1/1 · 00:10 | 1/1 · 00:09 |
| e2e-08-comparison-ranking | 1 | 1/1 · 00:08 | 1/1 · 00:08 |
| e2e-09-human-final-decision | 2 | 2/2 · 00:15 | 2/2 · 00:15 |
| e2e-10-selection-and-closure | 1 | 1/1 · 00:17 | 1/1 · 00:17 |
| e2e-11-multitenancy | 4 | 4/4 · 00:17 | 4/4 · 00:17 |
| e2e-12-negative-rules | 4 | 4/4 · 00:21 | 4/4 · 00:20 |
| e2e-13-full-recruitment-flow | 12 | 12/12 · 00:46 | 12/12 · 00:46 |

Las dos corridas completas pasaron sin reintentos: no se observó flakiness.

### Fase 10: entorno E2E aislado

| Corrida | Entorno | Specs | Tests | Passed | Failed | Skipped | Duración |
|---|---|---|---|---|---|---|---|
| Instalación limpia | Clon nuevo del repositorio, volúmenes nuevos (`-p reclutamiento-clean`) | 14 | 43 | 43 | 0 | 0 | 03:26 |
| Entorno principal | `app-e2e` y `queue-e2e` junto al entorno de desarrollo | 14 | 43 | 43 | 0 | 0 | 03:34 |

Ambas corridas usaron Cypress 15.3.0 y Electron 136 headless, sin reintentos.

**QA final (Fase 12, 2026-09-13):** suite completa en el entorno principal: 14 specs · 43/43 · 0 failed · 0 skipped · 03:32 · Electron 136. `e2e-00-app-dates` (3 tests) se agregó en esta fase.

**Aislamiento verificado con datos:**
- En la instalación limpia, la base de desarrollo conservó el seed intacto (11 requerimientos, 5 vacantes) mientras la E2E recibió los datos de las pruebas.
- En el entorno principal, la base de desarrollo tenía 12 requerimientos, 6 vacantes y 16 usuarios antes de la suite y los mismos valores después.

### Defectos

- **Defectos reales de la aplicación encontrados por la suite: ninguno.**
- **Tests corregidos por expectativas erróneas:** E2E-04 (negativo) y E2E-10 (texto de RF-26), descritos arriba.
- **Ajuste de diseño antes de la primera ejecución:** el negativo de E2E-02 dependía del texto del mensaje de validación y se cambió por una verificación de estado (el número de requerimientos no cambia).
- **Soporte agregado a la interfaz:** atributo `data-status` en la fila de asignaciones del evaluador (`assessments/index.tsx`), para seleccionar sesiones programadas sin depender de textos.

## 8. Limitaciones conocidas

- **Resueltas en la Fase 10:**
  - La base compartida con desarrollo (DEF-13): ahora hay entorno aislado `app-e2e` con `reclutamiento_e2e`.
  - Las fechas en UTC (DEF-12): ahora se usa `appDate()` en `America/Lima`.
- **Almacenamiento compartido:** los CV que se cargan en las pruebas se guardan en el mismo `storage/app/private` que el entorno normal (nombres UUID, sin colisiones), y el reset no los borra (A-35).
- **Un solo navegador:** solo se ejecutó Electron 136; Chrome, Firefox y Edge no se probaron.
- **Worker obligatorio:** las aserciones de notificaciones requieren `queue-e2e` en ejecución (dependencia declarada del servicio `cypress`).
- **Rango de puntajes:** en E2E-07 lo impide la validación nativa del navegador (`max`). El rechazo en el servidor está cubierto por PHPUnit (`ScoreSheetValidatorTest`).
- **Duración:** cada reset tarda unos 6 s, por lo que la suite completa dura unos 4 min en serie.
- **Ruido en logs:** los mensajes `dbus` de Electron dentro del contenedor no afectan los resultados.
- **Alcance:** sin métricas de cobertura E2E ni integración continua (fuera del alcance de la Fase 9).

## 9. v1.1: specs añadidos después de la Fase 12

*Sección añadida en la Fase 25. Las secciones anteriores describen la suite de v1.0 y se conservan como estaban.*

| Spec | Fase | Qué verifica | Tests |
|---|---|---|---|
| `e2e-14-target-completion-form.cy.js` | 17 | RR. HH. captura el plazo objetivo del proceso (GAP-01) | 4 |
| `e2e-15-operational-risk-panel.cy.js` | 17 | Panel de riesgo operacional `<<experimental>>` (RF-29): sin estimación inventada, declara que no decide, no habla de candidatos ni ranking, no aparece en borrador, acceso por rol y por organización | 8 |
| `e2e-16-tabla-accesible-movil.cy.js` | 18 (ampliado en la 25) | La tabla conserva su semántica en móvil; **desde la Fase 25, cada ficha cabe en el viewport** y se incluye la tabla de evaluaciones asignadas | 7 |
| `e2e-17-motion-accesible.cy.js` | 19 | Movimiento reducido, teclado y foco | 8 |
| `e2e-18-profundidad-portada.cy.js` | 20 | Portada 3D (CSS) y póster de respaldo | 8 |
| `e2e-19-qa-visual-accesible.cy.js` | 21 | Regresiones visuales y de accesibilidad de la Fase 21 | 7 |

**Total vigente: 20 specs y 85 tests.** Resultado de la Fase 25 (`npm run cy:run`, Cypress 15.3.0, Electron 136 headless): **85/85, 0 failed, 0 pending, 0 skipped, 5:24**. Antes de ampliar `e2e-16` eran 84 tests (84/84, 5:13). Detalle: [`../v1.1/phase-25-final-qa.md`](../v1.1/phase-25-final-qa.md).

## 10. Entrega académica: E2E-20

*Sección añadida el 07/11/2026, en la rama local `feature/entrega-academica-demo`.*

| Spec | Qué verifica | Tests |
|---|---|---|
| `e2e-20-recorrido-demo.cy.js` | El recorrido del [guion de exposición](../entrega-final/guion-demo.md) sobre los datos demo: la portada con roles, límites y la nota de ML-01, con contraste de al menos 4.5:1 en tema claro y oscuro, reflujo a 320 px y un solo `h1`; el panel de riesgo de la vacante del escenario, sin estimación inventada; el ranking con su cálculo; la decisión humana de Dirección con justificación y confirmación; y su registro en la auditoría. Con una respuesta predictiva simulada en el navegador (`cy.intercept`, copiada de la verificación en vivo), comprueba la cifra, la línea del modelo, el umbral y el *freeze*, sin lenguaje sobre personas. Desde la rama de continuación (08/11/2026) comprueba también el **cronograma del proceso** del detalle de la vacante: los cuatro hitos con su estado, un solo hito en curso (`aria-current="step"`), ninguno en una vacante cerrada, las fechas previstas en borrador, contraste de al menos 4.5:1 con el tema claro y el oscuro aplicados de verdad, y el apilado vertical a 320 px sin desbordarse | 12 |

**Total: 21 specs y 92 tests.** Los resultados de la ejecución completa están en el [informe de la entrega](../entrega-final/informe-final.md).

**En la rama de continuación: 21 specs y 97 tests.** Allí no se ejecutó la suite completa: solo E2E-20 y los specs que visitan el detalle de la vacante. Los resultados están en el [informe de la continuación](../entrega-final/informe-continuacion.md).

## 11. Presentación: E2E-23

*Sección añadida el 22/11/2026, en la rama `design/presentacion-higgsfield`.*

| Spec | Qué verifica | Tests |
|---|---|---|
| `e2e-23-portada-carpeta.cy.js` | El vídeo de la portada avanza al bajar y retrocede al subir, sin `play()` ni búsquedas solapadas; imagen fija si el vídeo no llega, con movimiento reducido (al cargar y con la página abierta) y a 390 y 320 px; los dos temas; la carpeta de «Cómo avanza un proceso» se abre al bajar y se cierra al subir, con paralaje del cursor independiente; sin desplazamiento horizontal | 10 |

En la misma rama, E2E-18 y E2E-22 se desplazan hasta la carpeta antes de comprobar la escena, que ya no está en la portada, sin cambiar sus aserciones ni sus `data-cy`. E2E-22 suma la regresión de VIS-L01 (8 tests). **Total: 24 specs.** Resultados en [`../presentacion/incremento-visual-higgsfield.md`](../presentacion/incremento-visual-higgsfield.md).

## 13. Reportes en la entrega integrada

El spec vigente es `cypress/e2e/e2e-25-reports.cy.js`. Verifica acceso de RR. HH. y Dirección, rechazo a roles ajenos, filtros, totales y aislamiento entre las dos organizaciones demo. En la práctica de macOS del 09/11/2026 se llamaba `e2e-20-reports.cy.js`. Las capturas y logs de ese corte conservan su nombre. E2E-20 sigue identificando el recorrido demo.

Para incluir E2E-21 en la suite completa, habilita `EXPERIMENTAL_EVIDENCIAS=true` en el `.env.e2e` ignorado por Git del proyecto de pruebas. Consulta la [guía de entrega integrada](../entrega-final/ENTREGA_INTEGRADA.md) para comprobar el aislamiento antes de ejecutar la suite.

## 14. Suites de El Castor (29/11/2026)

Desde el cierre de la línea base de El Castor (`docs/DireccionProyectos/auditoria-adaptacion-mineria/CIERRE_LINEA_BASE.md`), `cypress.config.cjs` elige la suite con la variable `E2E_SUITE`. **Esta sección sustituye la indicación anterior de encender `EXPERIMENTAL_EVIDENCIAS` para incluir E2E-21 en la suite completa:** ahora esa combinación se rechaza.

| Suite | Comando | Specs | Banderas exigidas en `.env.e2e` |
|---|---|---|---|
| `castor` (predeterminada) | `npm run cy:run` (sin Node en el host: `docker compose --profile e2e run --rm cypress`) | Todos los de `cypress/e2e/**/*.cy.js` **excepto** `e2e-21-evidencias-experimental.cy.js`. Incluye `e2e-30-experimental-desactivado.cy.js` | `EXPERIMENTAL_EVIDENCIAS=false` y `ML_SERVICE_ENABLED` ausente o `false` |
| `experimental` | `npm run cy:run:experimental` (o `docker compose --profile e2e run --rm -e E2E_SUITE=experimental cypress`) | Solo `e2e-21-evidencias-experimental.cy.js` | `EXPERIMENTAL_EVIDENCIAS=true` |

- **Nada se omite en silencio.** Al cargar la configuración, Cypress anuncia en la salida la suite elegida y los specs que excluye. E2E-21 no se borra ni se marca como omitido: pertenece a otra suite.
- **Banderas incoherentes:** la configuración se niega a arrancar, con un mensaje explícito, en estos casos:
  - la suite `castor` con ML-01 o ML-02 encendidos;
  - la suite `experimental` con la bandera apagada;
  - un valor desconocido de `E2E_SUITE`.
- **E2E-30** comprueba en la aplicación real, con la bandera apagada, dos cosas:
  - que ni el expediente (RR. HH. y Dirección) ni la sesión del evaluador ofrecen `open-evidence`;
  - que las rutas `/postulaciones/{id}/evidencias` y `/historial` y el registro por POST responden 404. El POST lleva un token CSRF válido, con un control positivo.
- **ML-01** se cubre en la suite predeterminada con el servicio apagado mediante E2E-15 (panel sin predicción).
- **Ejecutar la suite experimental exige encender ML-02 en el entorno E2E.** En El Castor está fuera del alcance mientras no lo decida el equipo (ENC-04 de la auditoría).

## 15. Administración de usuarios de El Castor: E2E-31 (Fase 2A, 30/11/2026)

`cypress/e2e/e2e-31-administracion-usuarios.cy.js` forma parte de la suite `castor` (predeterminada). Usa la cuenta `admin` de `cypress/fixtures/users.json` (`admin@elcastor.test`, creada por `CastorDemoAdminSeeder` al final de `DatabaseSeeder`). También usa el bloque `users` de `cypress/fixtures/demo.json`: `hrA` (id 2), `hrOrgB` (id 7) y `admin` (id 17). Los identificadores anteriores no cambian.

Comprueba en el navegador:

- el menú y el listado del administrador: solo cuentas internas de su organización, con los roles heredados marcados;
- el alta con validaciones y la corrección por teclado tras el error;
- el reenvío y la protección frente al doble envío;
- el acceso de la cuenta nueva con su rol;
- la desactivación, que corta la sesión abierta y el acceso, y la reactivación;
- la protección de la propia cuenta;
- la denegación por URL y petición manual a RR. HH., a los roles heredados y al postulante;
- el 404 entre organizaciones y el 403 a las funciones de reclutamiento.

Los casos van encadenados sobre una sola restauración de la base. Detalle y resultados: `docs/DireccionProyectos/auditoria-adaptacion-mineria/FASE_2A_ADMINISTRACION_USUARIOS.md`.

## 16. Cierre de pendientes de la Fase 2A: E2E-32 y responsive (30/11/2026)

- **E2E-32** (`cypress/e2e/e2e-32-registro-tras-error.cy.js`, suite `castor`) cubre el defecto L-09 en el registro público. Recorre:
  - correo ya registrado y error visible;
  - formulario sin `inert`, con el correo enfocable por teclado y corregible;
  - registro correcto sin recargar la página.

  Durante el envío final comprueba que el botón está desactivado, que Enter no reenvía y que sale una sola petición.
- **E2E-31** añade tres casos responsive, a 360, 768 y 1366 px. En el listado, el alta y la edición de cuentas comprueban:
  - que el documento no es más ancho que la vista;
  - que las acciones quedan dentro de ella;
  - que la tabla está en una región etiquetada y enfocable.
- **Capturas.** La ventana de Electron por defecto (1280 × 720) es más pequeña que una vista de 1366 × 900 o de 1280 × 800. Las capturas de fallo pueden mostrar barras de desplazamiento del ejecutor que no son de la página. Para medir el desbordamiento real, use `scrollWidth` frente a `clientWidth`, o agrande la ventana en `before:browser:launch`.

Detalle: `docs/DireccionProyectos/auditoria-adaptacion-mineria/CIERRE_PENDIENTES_FASE_2A.md`.

## 17. Versión minera de El Castor: suites, E2E-33 y E2E-34 (Fase 2B, 02/12/2026)

Esta sección sustituye a la 14 en lo que la contradiga. Detalle y resultados: `docs/DireccionProyectos/auditoria-adaptacion-mineria/FASE_2B_FLUJO_RECLUTAMIENTO.md`.

| Suite | Comando | Specs | Exige en `.env.e2e` |
|---|---|---|---|
| `castor` (predeterminada) | `npm run cy:run` | Todos, salvo E2E-21 (experimental) y los 13 del flujo heredado: E2E-02, 03, 04, 06, 07, 08, 09, 10, 13, 14, 15, 20 y 25 | Versión minera encendida: `CASTOR_FLUJO_MINERO` ausente o `true`. ML-01 y ML-02 apagados |
| `heredada` | `npm run cy:run:heredada` | Regresión del código conservado: todos, salvo E2E-21, E2E-33 y E2E-34 | `CASTOR_FLUJO_MINERO=false` |
| `experimental` | `npm run cy:run:experimental` | Solo E2E-21 | `EXPERIMENTAL_EVIDENCIAS=true` y `CASTOR_FLUJO_MINERO=false` |

- **Specs compartidos.** Toman su rama según `Cypress.env('CASTOR_FLUJO_MINERO')`.
- **Pendientes a la vista.** En `castor` quedan pendientes 7 casos de pantallas que no existen en la versión minera:
  - E2E-16: requerimientos, ranking, auditoría y evaluaciones asignadas;
  - E2E-17: panel ML-01;
  - E2E-19: alerta de rechazo de requerimientos, en claro y en oscuro.

  La suite `heredada` los ejecuta. Sus equivalentes mineros se ejecutan en `castor`: E2E-16 audita la tabla de postulaciones de una vacante minera y la de cuentas internas, y E2E-19 mide la alerta de error del flujo minero.
- **Datos.** `CastorDemoFlowSeeder` solo se carga con la versión minera. Sus identificadores están en el bloque `mining` de `cypress/fixtures/demo.json`.
- **Memoria del ejecutor.** Si el equipo anda justo de memoria, añada `-- --config numTestsKeptInMemory=0`. No cambia pruebas ni aserciones.
- **Recorrido sobre desarrollo.** `cypress/recorrido/` queda fuera de toda suite. Se lanza a mano contra la aplicación de desarrollo; el comando está en el informe de la Fase 2B.

## 18. Rediseño visual de El Castor: E2E-35 (02/12/2026)

- **E2E-35** cubre la portada y el portal de la versión minera:
  - un solo h1, las tres acciones con teclado y foco visible;
  - convocatorias reales, el proceso en cuatro etapas y los requisitos;
  - sin vídeo, Spline ni recursos de otros dominios;
  - movimiento reducido y contraste en claro y oscuro;
  - sin desbordamiento a 320, 360, 768 y 1366 px.

  En modo heredado queda pendiente.
- **Pendiente de decisión.** E2E-18, 22, 23, 24 y 29 prueban las decoraciones de la portada heredada, que la versión minera ya no monta. Pasan en la suite `heredada` y fallan en `castor`. Moverlas a `LEGACY_SPECS` requiere la decisión del equipo (`REDISENO_VISUAL_EL_CASTOR.md` §4).
- **Capturas.** `cypress/recorrido/rediseno-capturas.cy.js` hace capturas de revisión fuera de toda suite.

## 19. Lote funcional (02/12/2026): distribución de suites, E2E-36 y recorrido de producción

Esta sección sustituye la nota «Pendiente de decisión» de la sección 18.

- **Portada heredada.** Con la autorización del equipo, E2E-18, 22, 23, 24 y 29 están en `LEGACY_SPECS` (suite `heredada`). Prueban las escenas retiradas de la portada y del listado heredados. Sus comprobaciones generales están en E2E-35, en la suite `castor`:
  - navegación y búsqueda con vuelta atrás;
  - detalle y accesos a 320 px;
  - foco y teclado;
  - movimiento reducido;
  - ilustración decorativa.
- **E2E-36** (solo minero) recorre el lote en la aplicación real y con la cola:
  1. Perfil y postulación con documento; un archivo inválido se rechaza.
  2. El filtro «no apto» explicado, con descarga del documento, recálculo, revisión con justificación y evaluación igualmente posible.
  3. El aviso a RR. HH. y el reporte exportado por postulante.
  4. El bloqueo de ajenos: otro postulante (403), otra organización (404) y el administrador (403).
  5. Las pantallas a 360, 768 y 1366 px.
- **Datos.** El Castor es una organización propia (`el-castor`). El portal minero ofrece solo vacantes del flujo minero, así que E2E-05, 27 y 28 usan en modo minero las convocatorias de `CastorDemoFlowSeeder`. E2E-31 refleja que el administrador gestiona solo las cuentas de El Castor.
- **Recorrido sobre producción local.** `cypress/recorrido/lote-funcional-produccion.cy.js`, fuera de las suites. Se ejecuta contra `docker-compose.prod.yml` con la contraseña demo propia en `CYPRESS_DEMO_PASSWORD`:

  ```
  docker compose --profile e2e run --rm -e CYPRESS_baseUrl=http://host.docker.internal:8280 -e CYPRESS_DEMO_PASSWORD cypress --spec cypress/recorrido/lote-funcional-produccion.cy.js --config "specPattern=cypress/recorrido/**/*.cy.js"
  ```

  Su paso 4 cierra la recepción de una vacante demo: para repetirlo hay que volver a sembrar la base.
