# Cierre técnico de la línea base (Fase 1)

| Campo | Valor |
|---|---|
| Fecha | 29/11/2026, de 19:23 a 19:50 (hora de Lima, UTC−5) |
| Repositorio y rama | `D:\Proyectos\SaaS_Mineria` · `feature/adaptacion-mineria` |
| Commit base | `41e33e7a8e279074c187f54766708d2a7c74f97b`. **Hay cambios locales sin commit** (los de la Fase 1 y los de este cierre, §6). Sin commit, push, merge ni despliegue |
| DOCX del informe | SHA-256 `cfa906c6c4ce06d0057226af590cfcd85a99623082488efe902db238557c7257`, **idéntico** al inicio (19:23) y al final (§7) |
| Reporte de la Fase 1 | [`FASE_1_ENTORNO_Y_LINEA_BASE.md`](FASE_1_ENTORNO_Y_LINEA_BASE.md), conservado sin cambios |
| Evidencias | [`evidencias-cierre/`](evidencias-cierre/) |

> **Advertencia.** Una línea base en verde significa que el **código heredado** pasa sus pruebas en el entorno aislado de El Castor. **No significa que El Castor esté listo** ni que cumpla los requisitos del informe: siguen intactos los roles, estados, marca, datos demo y brechas de la auditoría.

---

## 1. Resultado

**La línea base predeterminada de El Castor quedó en verde, con 8 omisiones heredadas y documentadas:**

| Comprobación | Código de salida | Resultado real |
|---|---|---|
| PHPUnit completo | 0 | **670 pruebas: 662 aprobadas, 0 fallidas, 8 omitidas** (4250 aserciones, 177 s) |
| Cypress, suite predeterminada `castor` | 0 | **30 specs y 178/178 pruebas aprobadas**, 0 fallidas, pendientes u omitidas (9:44) |

**Las 8 omisiones siguen aplicando.** Son 6 de `EmailVerificationTest` y 2 de `VerificationNotificationTest`, con el motivo literal «Fortify feature [email-verification] is not enabled». La verificación de correo está desactivada en `config/fortify.php` (heredado, L-02 de la Fase 1).

**Funcionalidades experimentales fuera de la ejecución predeterminada:**

- **E2E-21** (`e2e-21-evidencias-experimental.cy.js`): flujo de evidencias F37 y ayuda documental ML-02 (BM25) en el navegador. Solo corre en la suite `experimental`, que exige `EXPERIMENTAL_EVIDENCIAS=true`. **No se ejecutó**: ML-02 sigue apagado por instrucción.
- **ML-01 en modo predictivo:** el servicio FastAPI (`ml-service/`) con predicciones reales y su `pytest`. No forman parte de ninguna suite de esta línea base.
  - La suite predeterminada solo cubre ML-01 **apagado**: E2E-15 comprueba el panel sin predicción.
- **`ExperimentalEvidenceSeeder`:** no se ejecutó.

**Qué sí ejercita código experimental, sin activarlo en el entorno.** PHPUnit incluye 253 pruebas que fuerzan la configuración **dentro de la propia prueba**:

| Clase o carpeta | Pruebas | Qué hacen |
|---|---|---|
| `Feature/Evidence` | 60 | `config()->set('experimental.evidencias', true)` |
| `EvidenceClosureConcurrencyTest` | 12 | Ídem, en sus *workers* |
| `Unit/Ml02` | 6 | Pruebas unitarias del BM25 |
| `Feature/Ml` | 175 | Configuran el cliente de ML-01 dentro de la prueba; cuando necesitan el servicio, usan uno falso (`Http::fake`) |

Ninguna enciende una bandera en `.env` ni en `.env.e2e`. Prueban el código, no habilitan la funcionalidad.

---

## 2. L-01 · Pruebas de concurrencia contra `castor_reclutamiento_testing`

### 2.1 Diseño

| Pieza | Archivo | Función |
|---|---|---|
| Fuente única de verdad | `tests/Support/IsolatedTestDatabase.php` (nuevo) | Ver detalle debajo de la tabla |
| *Trait* del proceso principal | `tests/Concerns/UsesIsolatedTestDatabase.php` (nuevo) | `verifyIsolatedTestDatabase()` comprueba la configuración **antes de conectar** y el servidor efectivo **después**. Solo entonces marca la base como verificada. `isolatedWorkerEnvironment()` entrega a los *workers* la conexión ya validada y la huella del servidor, y se niega a hacerlo si la base no está verificada |
| Guardián de los *workers* | `tests/Support/IsolatedTestWorker.php` (nuevo) | `verifyOrAbort()` aborta (código 3, evento `abort` con etapa y problemas) en dos momentos. Antes de abrir conexión: si falta la configuración o es incoherente. Después de conectar: si la base efectiva o el servidor no son los validados por el proceso principal |
| Clases adaptadas | `DecisionStageConcurrencyTest.php`, `EvidenceClosureConcurrencyTest.php` | Ver detalle debajo de la tabla |
| *Workers* adaptados | `Support/seg02-worker.php`, `Support/evidence-worker.php` | Sustituyen su comprobación local por `IsolatedTestWorker::verifyOrAbort()` |

`IsolatedTestDatabase` reúne:

- la base autorizada (`castor_reclutamiento_testing`), como lista blanca explícita;
- el entorno `testing`;
- las bases prohibidas: aplicación y E2E de El Castor, y `reclutamiento`, `reclutamiento_testing` y `reclutamiento_e2e` de Andino;
- las comprobaciones, que son puras: reciben valores y devuelven problemas, sin conexiones.

Las dos clases adaptadas cambian así:

- sin literales propios;
- `setUp()` usa `verifyIsolatedTestDatabase()` antes de `migrate:fresh`;
- los *workers* reciben `isolatedWorkerEnvironment()`;
- **`tearDown()` solo limpia de forma destructiva si la base quedó verificada.**

### 2.2 Salvaguardas pedidas y cómo se cumplen

| Exigencia | Implementación |
|---|---|
| Entorno de pruebas explícito | `APP_ENV` debe ser `testing` en el proceso principal y en cada *worker* |
| Base autorizada comprobada antes de cualquier operación destructiva | Antes de conectar, la base de la conexión resuelta debe ser `IsolatedTestDatabase::NAME`. Después de conectar, `current_database()` también. Ambas comprobaciones ocurren antes del primer `migrate:fresh` |
| Rechazo de las bases de aplicación, E2E y Andino | Lista `FORBIDDEN`, más la base E2E configurada (`e2e.database`) aunque no esté en la lista |
| *Workers* con la misma configuración validada | El proceso principal les pasa `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD` de su conexión validada, más la huella del servidor (dirección y arranque del postmaster) en `ISOLATED_TEST_DATABASE_SERVER`. El *worker* exige encontrar ese mismo servidor |
| Configuración ausente o incoherente: abortar | Abortan: `DB_DATABASE` ausente, `DB_DATABASE` distinto de la conexión resuelta (por ejemplo, un `DB_URL` hacia otra base) o la huella ausente. El *worker* aborta sin abrir conexión |
| No compararse consigo mismo | La lista blanca es independiente de `phpunit.xml`. El valor declarado y el resuelto deben coincidir con ella y entre sí |
| No aceptar cualquier `*_testing` | Solo se acepta el nombre exacto. Lo prueban `otro_testing`, `castor_testing` y `castor_reclutamiento_testing_2` |
| Sin literales duplicados | El nombre y la lista viven solo en `IsolatedTestDatabase`. Las clases, los *workers* y las pruebas los referencian |
| No reducir comprobaciones | Se conservan todas las anteriores: entorno, base configurada, base efectiva, comparación del evento `config` del *worker* y `datname` del backend bloqueado. Se añaden coherencia, lista prohibida, base E2E y servidor heredado |

### 2.3 Defecto adicional encontrado y corregido: limpieza destructiva tras un `setUp` fallido

**Defecto.** PHPUnit ejecuta `tearDown()` aunque falle `setUp()`. Las dos clases hacían `migrate:fresh` y `pg_terminate_backend` en `tearDown()` **sin condiciones**. Si la salvaguarda del `setUp` fallaba por apuntar a una base equivocada, la limpieza la vaciaba igualmente.

**Corrección.** Esas operaciones solo se ejecutan si `isolatedDatabaseVerified()` es verdadero. Matar los procesos y deshacer la barrera, que no destruyen datos, se mantiene incondicional.

**Comprobación real** (`03-teardown-protegido.log`):

1. Ejecuté una prueba de cada clase contra `reclutamiento_testing`, la base de diagnóstico del servidor de El Castor, que ahora está prohibida.
2. Ambas fallaron en la salvaguarda («la base «reclutamiento_testing» está prohibida»).
3. Los OID de `migrations`, `users`, `applications` y `vacancies` de esa base fueron **idénticos antes y después**: no hubo `migrate:fresh`. La comprobación fue solo de lectura.

### 2.4 Casos negativos verificados sin tocar bases ajenas

**Pruebas unitarias puras** (`tests/Unit/Support/IsolatedTestDatabaseTest.php`, 20 pruebas, sin conexión) cubren:

- entornos distintos de `testing`, vacíos o ausentes;
- las 5 bases prohibidas;
- 3 nombres `*_testing` no autorizados;
- la base E2E personalizada;
- la configuración ausente;
- `DB_DATABASE` distinto de la conexión resuelta;
- la base efectiva distinta;
- el servidor no identificable, distinto o sin huella;
- la invariante de que la base autorizada no está en la lista prohibida.

**Procesos reales** (`tests/Feature/Concurrency/IsolatedWorkerGuardTest.php`, 16 pruebas):

- Cada *worker* se lanza con 7 configuraciones inválidas y el host inexistente `guarda-de-pruebas.invalid` (RFC 6761):
  - entorno `local`;
  - base de la aplicación;
  - base E2E;
  - base de Andino;
  - `otro_testing`;
  - `DB_URL` incoherente;
  - sin la huella del servidor.
- Si un *worker* intentara conectarse, moriría con un error de red en lugar del aborto esperado. Todos abortan en la etapa «configuración», con código 3 y sin continuar.
- El caso restante se conecta **solo** a la base autorizada con una huella falsa: el *worker* aborta en la etapa «conexión», antes de cualquier operación.

### 2.5 Base de diagnóstico

`reclutamiento_testing` **se conserva**, sin borrar, dentro del servidor PostgreSQL de El Castor. No pertenece a Andino. Ahora está en la lista prohibida, así que ninguna prueba puede usarla.

Para retirarla, cuando el equipo lo decida:

```bash
docker compose exec -T postgres psql -U castor -d castor_reclutamiento -c "DROP DATABASE reclutamiento_testing"
```

---

## 3. L-08 · Organización de Cypress por funcionalidades habilitadas

| Suite | Comando | Incluye | Excluye | Banderas exigidas (`.env.e2e`) |
|---|---|---|---|---|
| `castor` (predeterminada) | `npm run cy:run` | `e2e-00` a `e2e-20` y `e2e-22` a `e2e-30`: **30 specs** | `e2e-21-evidencias-experimental.cy.js` (anunciado en cada ejecución) | `EXPERIMENTAL_EVIDENCIAS=false`; `ML_SERVICE_ENABLED` ausente o `false` |
| `experimental` | `npm run cy:run:experimental` | Solo `e2e-21-evidencias-experimental.cy.js` | Todos los demás | `EXPERIMENTAL_EVIDENCIAS=true` |

- **`cypress.config.cjs`:** elige la suite con `E2E_SUITE` y define `specPattern` y `excludeSpecPattern` explícitos. Anuncia en la salida la suite y lo que excluye. **Se niega a arrancar**, con un mensaje explícito, en tres casos:
  - `castor` con ML-01 o ML-02 encendidos;
  - `experimental` con la bandera apagada;
  - un valor desconocido de `E2E_SUITE`.
- **E2E-21:** no se borró ni se modificó, y no se marcó como omitido. Pertenece a la suite `experimental`.
- **`e2e-30-experimental-desactivado.cy.js` (nuevo):** comprueba en la aplicación real, con la bandera apagada, tres cosas:
  - RR. HH., Dirección y el evaluador asignado no ven `open-evidence`;
  - `GET /postulaciones/3/evidencias` y `/historial` responden 404;
  - `POST /postulaciones/3/evidencias` responde 404 con un token CSRF válido. Un control positivo (`POST /notificaciones/leer-todas`, 302/303) prueba que el token se acepta, así que el 404 no oculta un 419.
- **`package.json`:** nuevo script `cy:run:experimental`. Sin cambios en dependencias ni en `package-lock.json`.
- **`docs/testing/cypress-e2e.md`:** nueva §14 «Suites de El Castor», que sustituye la indicación previa de encender la bandera para incluir E2E-21.

---

## 4. Comandos reproducibles

Todos desde la raíz del repositorio.

> **En Git Bash:** antepón `MSYS_NO_PATHCONV=1` a cualquier comando que pase al contenedor una ruta que empiece por `/`.

```bash
# Estado e integridad
git rev-parse HEAD && git status --porcelain=v1 -uall
sha256sum docs/DireccionProyectos/El_Castor_Informe_Corregido_Verificado_S14.docx

# Pruebas de la salvaguarda y de concurrencia
MSYS_NO_PATHCONV=1 docker compose exec -T app php artisan test tests/Unit/Support/IsolatedTestDatabaseTest.php tests/Feature/Concurrency/IsolatedWorkerGuardTest.php
MSYS_NO_PATHCONV=1 docker compose exec -T app php artisan test tests/Feature/Concurrency

# PHPUnit completo
MSYS_NO_PATHCONV=1 docker compose exec -T app php artisan test --log-junit /tmp/phpunit-junit-cierre.xml

# Cypress: suite predeterminada de El Castor (E2E-21 excluido y anunciado)
npm run cy:run
# Sin Node en el host: docker compose --profile e2e run --rm cypress

# Suite experimental: debe negarse a arrancar mientras EXPERIMENTAL_EVIDENCIAS=false
npm run cy:run:experimental

# Estilo de los archivos tocados
MSYS_NO_PATHCONV=1 docker compose exec -T app vendor/bin/pint --test tests/Support/IsolatedTestDatabase.php tests/Support/IsolatedTestWorker.php \
  tests/Concerns/UsesIsolatedTestDatabase.php tests/Unit/Support/IsolatedTestDatabaseTest.php \
  tests/Feature/Concurrency/IsolatedWorkerGuardTest.php tests/Feature/Concurrency/DecisionStageConcurrencyTest.php \
  tests/Feature/Concurrency/EvidenceClosureConcurrencyTest.php tests/Feature/Concurrency/Support/seg02-worker.php \
  tests/Feature/Concurrency/Support/evidence-worker.php
MSYS_NO_PATHCONV=1 docker compose exec -T app npx vp check cypress.config.cjs cypress/e2e/e2e-30-experimental-desactivado.cy.js
```

---

## 5. Resultados de cada comprobación

| N.º | Comprobación | Salida | Resultado | Evidencia |
|---|---|---|---|---|
| 1 | Salvaguarda: unitarias y de proceso | 0 | 36/36 (105 aserciones): 20 unitarias y 16 de proceso | `01-guarda.log` |
| 2 | Pruebas de concurrencia (`tests/Feature/Concurrency`) | 0 | 41/41 (403 aserciones): `DecisionStageConcurrencyTest` 10, `DecisionStageSequentialTest` 3, `EvidenceClosureConcurrencyTest` 12 e `IsolatedWorkerGuardTest` 16 | `02-concurrencia.log` |
| 3 | `tearDown` protegido con la base prohibida | 1, esperado | 2 fallos en la salvaguarda; tablas intactas, con OID iguales | `03-teardown-protegido.log` |
| 4 | Lógica de suites de `cypress.config.cjs` (Node en el host, sin pruebas) | — | Las 7 combinaciones se comportan como se espera: 3 aceptadas y 4 rechazadas | `04-config-suites.log` |
| 5 | Estilo | Pint 0; `vp check` 0 | Pint: 9 archivos PASS. `vp check`: formato y *lint* sin avisos tras aplicar `--fix` a los dos archivos JS nuevos o tocados (cambios solo de formato) | `05-estilo.log` |
| 6 | E2E-30 aislado | 0 | 5/5 | `06-e2e30-aislado.log` |
| 7 | PHPUnit completo | 0 | 670: 662 aprobadas, 0 fallidas, 8 omitidas (4250 aserciones) | `07-phpunit.log`, `07-phpunit-junit.xml` |
| 8 | Cypress `castor` completo | 0 | 30 specs, 178/178 | `08-cypress-castor.log` |
| 9 | Cypress `experimental` con la bandera apagada | 1, esperado | Se niega a arrancar: «La suite experimental (E2E-21) exige EXPERIMENTAL_EVIDENCIAS=true…». E2E-21 no se ejecuta | `09-cypress-experimental-rechazo.log` |

**Comparación con la línea base de la Fase 1:**

| Suite | Fase 1 | Cierre | Qué cambió |
|---|---|---|---|
| PHPUnit | 604 aprobadas, **22 fallidas** (L-01), 8 omitidas, sobre 634 | 662 aprobadas, 0 fallidas, 8 omitidas, sobre 670 | Las 22 fallidas pasan. Se suman 36 pruebas de la salvaguarda |
| Cypress | 173/183 en 30 specs, con **10 fallos de E2E-21** (L-08) | 178/178 en 30 specs | E2E-21 pasa a su suite. Se suma E2E-30 (5 pruebas) |

En los logs se buscaron las claves y el token generados, sin hallazgos.

---

## 6. Archivos de este cierre

**Modificados:**

- `tests/Feature/Concurrency/DecisionStageConcurrencyTest.php`
- `tests/Feature/Concurrency/EvidenceClosureConcurrencyTest.php`
- `tests/Feature/Concurrency/Support/seg02-worker.php`
- `tests/Feature/Concurrency/Support/evidence-worker.php`
- `cypress.config.cjs`
- `package.json`: solo un script
- `docs/testing/cypress-e2e.md`: §14

**Nuevos:**

- `tests/Support/IsolatedTestDatabase.php`
- `tests/Support/IsolatedTestWorker.php`
- `tests/Concerns/UsesIsolatedTestDatabase.php`
- `tests/Unit/Support/IsolatedTestDatabaseTest.php`
- `tests/Feature/Concurrency/IsolatedWorkerGuardTest.php`
- `cypress/e2e/e2e-30-experimental-desactivado.cy.js`
- este documento y `evidencias-cierre/`

**Sin cambios en:** código de `app/`, rutas, migraciones, seeders y datos demo, roles, estados, filtro, marca, el resto de specs (incluido E2E-21), `phpunit.xml`, dependencias y *lock*, el DOCX, los entregables de la auditoría y el reporte de la Fase 1.

**Siguen sin commit los cambios de la Fase 1:** configuración Docker, plantillas de entorno, `phpunit.xml`, CI, la `baseUrl` de Cypress y el aviso en `docs/docker.md`.

---

## 7. Limitaciones

- **RED no observado.** Las pruebas de la salvaguarda se escribieron con la corrección ya aplicada. Se diseñaron para que el orden antiguo («consultar y luego validar») fallara con un error de conexión, pero no se ejecutaron contra el código anterior.
- **CI no ejecutado.** El flujo de GitHub Actions modificado en la Fase 1 (base `castor_reclutamiento_testing`) no se ha probado en GitHub, porque no hubo push.
- **Suite experimental no ejecutada.** Su ejecución real exige encender ML-02 en `.env.e2e`, fuera del alcance de El Castor por ahora.
- **Una sola ejecución.** Cada suite se ejecutó una vez, salvo E2E-30, que también se ejecutó aislado. No se repitió para medir estabilidad.
- **Node del host.** La comprobación de la lógica de suites usó Node 20.16 en el host; Cypress corre con Node 22.20 en su contenedor.
- **Fuera de esta fase:** pendientes de la Fase 1 que no correspondían a este cierre: L-05 (correos en los registros), L-07 (barra horizontal), marca y datos heredados. Siguen abiertos.

**Integridad final:** SHA-256 del DOCX a las 19:50: `cfa906c6c4ce06d0057226af590cfcd85a99623082488efe902db238557c7257`, idéntico al inicial. `FASE_1_ENTORNO_Y_LINEA_BASE.md` no se modificó en este cierre (última modificación a las 19:15). Tampoco el reporte ni la matriz de la auditoría (18:46).

---

## 8. Siguiente paso

La línea base técnica queda cerrada. **No se inició la Fase 2.** Para empezarla siguen pendientes las decisiones del equipo D-02, D-03, D-04 y D-06 del reporte de auditoría: roles, alcance posterior a la preselección, semántica de «no apto» y valores pendientes.
