# Fase 1 · Entorno independiente y línea base de El Castor

| Campo | Valor |
|---|---|
| Fecha | 29/11/2026, de 18:51 a 19:16 (hora de Lima, UTC−5) |
| Repositorio y rama | `D:\Proyectos\SaaS_Mineria` · `feature/adaptacion-mineria` |
| Commit base | `41e33e7a8e279074c187f54766708d2a7c74f97b` (sin commits nuevos) |
| Remoto | `origin` = `https://github.com/luivmz/saas-reclutamiento-mineria.git` (público según la captura del equipo; ver la [nota de correcciones](NOTA_CORRECCIONES_AUDITORIA.md), C-A2) |
| DOCX del informe | SHA-256 `cfa906c6c4ce06d0057226af590cfcd85a99623082488efe902db238557c7257` al inicio (18:51) y al final (19:16): **idéntico** |
| Evidencias | [`evidencias-fase-1/`](evidencias-fase-1/) |

> **Advertencia.** Esta es una **línea base técnica del código heredado de Andino**, ejecutada en un entorno propio de El Castor. Los datos de demostración (Colegio Andino de Huancayo y Organización Demo B), la marca, los roles y los procesos son los heredados. **Superar esta línea base no significa que El Castor esté listo** ni que cumpla ningún requisito del informe. Las brechas siguen siendo las de la auditoría (`REPORTE_ADAPTACION_MINERIA.md` y `MATRIZ_BRECHAS_MINERIA.csv`), con las precisiones de [`NOTA_CORRECCIONES_AUDITORIA.md`](NOTA_CORRECCIONES_AUDITORIA.md).

---

## 1. Estado inicial

- **Rama y commit:** `feature/adaptacion-mineria` en `41e33e7`, igual que `main` y `origin/main`. No hay *stash* ni rama `develop`. Hay un solo *worktree*.
- **Cambios locales al empezar** (todos conservados, ninguno modificado):
  - `docs/DireccionProyectos/El_Castor_Informe_Corregido_Verificado_S14.docx`
  - `docs/DireccionProyectos/auditoria-adaptacion-mineria/REPORTE_ADAPTACION_MINERIA.md`
  - `docs/DireccionProyectos/auditoria-adaptacion-mineria/MATRIZ_BRECHAS_MINERIA.csv`
- **Docker:** Docker Desktop estaba detenido y lo inicié. Al arrancar se levantó solo, por su política `restart: unless-stopped`, **un stack de Andino con el mismo proyecto Compose `reclutamiento`**:

  | Elemento | Valor del stack de Andino |
  |---|---|
  | Directorio de origen | `D:\bt\saas-main` |
  | Contenedores | `reclutamiento-app-1`, `-queue-1`, `-postgres-1` y `-redis-1` |
  | Imagen | `reclutamiento-php:dev` (`e82b46340b28`) |
  | Volúmenes | `reclutamiento_*` |
  | Puertos | 8000 en todas las interfaces, más 5432 y 6379 en loopback |

  Hay además volúmenes de otros proyectos: `anfitrion_*`, `entregafinalqa_*`, `experimental_*`, `filtros_*`, `postulacion3d_*` y `responsiveqa_*`. **No se detuvo, modificó ni borró nada de ellos.**

**Riesgo confirmado.** Con la configuración heredada, `docker compose up` en este repositorio habría usado el **mismo proyecto `reclutamiento`**, y con ello:

- habría recreado los contenedores de Andino montando este repositorio;
- habría reutilizado su volumen de PostgreSQL y migrado su base;
- habría sobrescrito la etiqueta de imagen `reclutamiento-php:dev`.

Cambiar solo el puerto no habría bastado.

---

## 2. Archivos modificados y motivo

| Archivo | Cambio | Motivo |
|---|---|---|
| `docker-compose.yml` | `name: castor-reclutamiento`; imagen `castor-reclutamiento-php:dev`; puerto de app `${APP_PORT:-127.0.0.1:8180}`; valores por defecto de PostgreSQL (`castor_reclutamiento`, usuario `castor`, puerto 55432), Redis (56379) y E2E (8181); comentario de aislamiento | Separar proyecto, imagen, volúmenes, red y puertos de Andino. El puerto de la app antes escuchaba en **todas las interfaces** (`8000`); ahora solo en loopback. Se mantiene el formato `APP_PORT=127.0.0.1:PUERTO` que ya documentaba la guía HTTPS de `docs/docker.md` |
| `docker/postgres/init/01-create-testing-db.sql` | `CREATE DATABASE castor_reclutamiento_testing` | Base de PHPUnit propia |
| `docker/postgres/init/02-create-e2e-db.sql` | `CREATE DATABASE castor_reclutamiento_e2e` | Base de Cypress propia |
| `.env.example` | `APP_URL`/`APP_PORT` a 127.0.0.1:8180; `DB_DATABASE`/`DB_USERNAME`; `FORWARD_DB_PORT=55432`; `FORWARD_REDIS_PORT=56379`; `SESSION_COOKIE`, `CACHE_PREFIX` y `REDIS_PREFIX` propios; `E2E_DATABASE` y `E2E_APP_PORT=8181` | Plantilla del entorno aislado. **Sin secretos nuevos**: la contraseña de desarrollo sigue siendo el marcador de siempre |
| `.env.e2e.example` | Base `castor_reclutamiento_e2e`, usuario `castor`, `SESSION_COOKIE`, `CACHE_PREFIX`, `REDIS_PREFIX` y `E2E_DATABASE` propios | Entorno E2E aislado. `EXPERIMENTAL_EVIDENCIAS` sigue en `false` |
| `phpunit.xml` | `DB_DATABASE=castor_reclutamiento_testing` | PHPUnit contra su base propia |
| `.github/workflows/tests.yml` | Servicio PostgreSQL de CI con `castor_reclutamiento_testing` y usuario `castor` | Debe coincidir con `phpunit.xml`; si no, el CI fallaría. Credenciales ficticias de CI, como antes |
| `cypress.config.cjs` | `baseUrl` del host a `http://127.0.0.1:8181` | Solo afecta a `cy:open` en el host. Dentro de Docker manda `CYPRESS_baseUrl=http://app-e2e:8000` |
| `docs/docker.md` | Aviso al inicio con los nombres y puertos de El Castor | Evitar que alguien siga la guía heredada y abra `localhost:8000`, que en este equipo es **Andino** |

**Archivos nuevos versionables:**

- este documento;
- [`NOTA_CORRECCIONES_AUDITORIA.md`](NOTA_CORRECCIONES_AUDITORIA.md);
- [`evidencias-fase-1/`](evidencias-fase-1/).

**Archivos locales ignorados por Git** (`.gitignore`):

- `.env`, copiado de `.env.example` y con `APP_KEY` generada.
- `.env.e2e`, creado por `docker/php/init-e2e-env.sh` con `APP_KEY` y `E2E_TOKEN` aleatorios.
- `public/build/`.

No se copió ningún archivo ni secreto de Andino.

**Sin cambios en:** código de `app/`, rutas, migraciones, seeders, pruebas (`tests/`, `cypress/e2e/`), `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `CLAUDE.md`, `AGENTS.md`, las skills, el DOCX y los entregables originales de la auditoría.

**Sin cambios funcionales:** filtro, roles, estados, marca y ML siguen como estaban.

---

## 3. Recursos aislados (sin secretos)

| Recurso | El Castor (`castor-reclutamiento`) | Andino (`reclutamiento`, intacto) |
|---|---|---|
| Proyecto Compose | `castor-reclutamiento` | `reclutamiento` (`D:\bt\saas-main`) |
| Imagen PHP | `castor-reclutamiento-php:dev` (`46b7559dcae8`) | `reclutamiento-php:dev` (`e82b46340b28`, sin cambios) |
| Red | `castor-reclutamiento_default` (PostgreSQL en 172.18.0.2) | `reclutamiento_default` (PostgreSQL en 172.21.0.3) |
| Volúmenes | `castor-reclutamiento_pgdata`, `_redisdata`, `_vendor` y `_node_modules` | `reclutamiento_*` |
| Bind mounts | Solo `D:\Proyectos\SaaS_Mineria` (código, `docker/postgres/init`, `cypress/`). No hay volúmenes externos ni `container_name` fijos | `D:\bt\saas-main` |
| Base de la aplicación | `castor_reclutamiento` | — |
| Base de PHPUnit | `castor_reclutamiento_testing` | — |
| Base de Cypress | `castor_reclutamiento_e2e` | — |
| Base de diagnóstico | `reclutamiento_testing`, **dentro del servidor de El Castor** (ver §5.4) | — |
| Usuario de BD | `castor` (contraseña de desarrollo de la plantilla; no se muestra) | — |
| App web | `127.0.0.1:8180` | `0.0.0.0:8000` |
| App E2E | `127.0.0.1:8181` (perfil `e2e`) | — |
| PostgreSQL y Redis en el host | `127.0.0.1:55432` y `127.0.0.1:56379` | `127.0.0.1:5432` y `127.0.0.1:6379` |
| Cookie de sesión | `castor_reclutamiento_session` (E2E: `castor_reclutamiento_e2e_session`) | `saas-reclutamiento-session`, valor heredado |
| Prefijos de Redis y caché | `castor-reclutamiento-database-` y `castor-reclutamiento` (E2E: `castor-reclutamiento-e2e*`, Redis DB 2 y 3) | Heredados |
| Banderas | `ML_SERVICE_ENABLED=false` (ML-01) y `EXPERIMENTAL_EVIDENCIAS=false` (ML-02) en app y E2E. `E2E_ENABLED` solo en E2E | — |

**Verificación previa a migrar** (evidencia [`03-conexion-efectiva.txt`](evidencias-fase-1/03-conexion-efectiva.txt)):

- Con la app, PHPUnit y E2E en marcha, la conexión efectiva apuntaba al servidor 172.18.0.2 (El Castor), cada uno a su base.
- Las tres bases tenían 0 tablas.
- El servidor nuevo solo contenía las bases `castor_*`, además de `postgres` y las plantillas.
- **No se ejecutó `migrate:fresh` contra ninguna base preexistente.**

La migración inicial la hizo el *entrypoint* sobre `castor_reclutamiento`, recién creada. Los datos demo se cargaron con `db:seed`, no con `migrate:fresh --seed`. El `RefreshDatabase` de PHPUnit y el *reset* E2E solo actúan sobre bases creadas en esta fase.

**Exposición:** desde la IP de red del equipo, el puerto 8180 no responde (HTTP 000). Solo se accede por loopback.

---

## 4. Comandos reproducibles

Todos se ejecutan desde la raíz del repositorio.

> **En Git Bash:** antepón `MSYS_NO_PATHCONV=1` a cualquier comando que pase al contenedor una ruta que empiece por `/`. Si no, Git Bash la reescribe como ruta de Windows (ver la incidencia I-05).

```bash
# 0. Estado inicial
git branch --show-current && git rev-parse HEAD && git status --porcelain=v1 -uall
sha256sum docs/DireccionProyectos/El_Castor_Informe_Corregido_Verificado_S14.docx

# 1. Configuración local (no versionada) y comprobación del aislamiento
[ -f .env ] || cp .env.example .env
docker compose config           # name: castor-reclutamiento; puertos en 127.0.0.1; volúmenes castor-reclutamiento_*

# 2. Imagen propia y servicios base
docker compose build app
docker compose up -d --wait postgres redis
docker compose exec -T postgres psql -U castor -d castor_reclutamiento -Atc "select datname from pg_database"

# 3. .env.e2e (APP_KEY y E2E_TOKEN aleatorios) y dependencias desde composer.lock, sin migrar
docker compose run --rm --no-deps --entrypoint sh app docker/php/init-e2e-env.sh
docker compose run --rm --no-deps --entrypoint sh app -c "composer install --no-interaction --prefer-dist --no-progress && php artisan key:generate --force"

# 4. Conexión efectiva antes de migrar (no muestra contraseñas)
docker compose run --rm --no-deps --entrypoint php app artisan db:show
docker compose run --rm --no-deps -e APP_ENV=e2e --entrypoint php app artisan db:show

# 5. Arranque completo: npm ci desde package-lock.json, build, migrate de la base nueva y serve
docker compose up -d --wait

# 6. Datos demo heredados (solo sobre la base recién migrada)
docker compose exec -T app php artisan db:seed --force

# 7. Verificaciones
curl -sS http://127.0.0.1:8180/health
docker compose exec -T app npx tsc --noEmit
docker compose exec -T app npx vp test --run
docker compose exec -T app npm run build
docker compose exec -T app php artisan test
npm run cy:run                  # sin Node en el host: docker compose --profile e2e run --rm cypress

# 8. Comprobación por navegador de la app principal (solo lectura; fuera de la suite del proyecto).
#    Sustituye <contraseña-demo> por la de docs/demo-users.md. Escribe las capturas en navegador/out/.
MSYS_NO_PATHCONV=1 docker run --rm --network castor-reclutamiento_default \
  -v "$PWD/docs/DireccionProyectos/auditoria-adaptacion-mineria/evidencias-fase-1/navegador:/smoke-run" -w /smoke-run \
  -e CYPRESS_DEMO_PASSWORD='<contraseña-demo>' -e CYPRESS_HR_EMAIL=rrhh@andino.test \
  -e CYPRESS_CANDIDATE_EMAIL=postulante1@correo.test \
  --entrypoint cypress cypress/included:15.3.0 run --config-file cypress.config.cjs --browser electron
```

---

## 5. Resultados

### 5.1 Resumen

| Comprobación | Resultado real | Evidencia |
|---|---|---|
| Imagen propia | Construida (`castor-reclutamiento-php:dev`). La de Andino no cambió | `01-build.log`, `09-versiones-y-recursos.txt` |
| Dependencias | Composer: 137 paquetes desde `composer.lock`, 0 actualizaciones. npm: 286 paquetes con `npm ci` desde `package-lock.json`. Los archivos *lock* no cambiaron (`git diff` vacío) | `02-composer.log`, `05-app-boot.log` |
| Migración | 19 migraciones aplicadas sobre `castor_reclutamiento` (29 tablas con `migrations`) | `05-app-boot.log` |
| Siembra (`DemoSeeder`, heredada) | 2 organizaciones (**Colegio Andino de Huancayo (Demo)** y **Organización Demo B**), 16 usuarios, 12 requerimientos, 6 vacantes, 13 postulaciones, 7 evaluaciones, 5 entrevistas, 120 registros de auditoría y 0 evidencias F37 | `06-seed.log`, `07-seed-counts.txt` |
| Servicios | `app`, `queue`, `postgres` y `redis` en estado *healthy* | `04-up.log`, `09-versiones-y-recursos.txt` |
| `/health` | **200** `{"status":"ok","checks":{"database":"ok","redis":"ok"}}` | `08-http-checks.txt` |
| HTTP | `/`, `/empleos`, `/login` y `/register`: 200; `/dashboard` sin sesión: 302 a `/login`; los recursos de `/build/assets/*` responden 200 | `08-http-checks.txt` |
| Navegador real | **4/4** (Electron de `cypress/included:15.3.0`, contra el servicio `app`): portada, empleos, sesión de RR. HH. con `/vacantes` y sesión de postulante con `/mis-postulaciones`. Solo lectura; 5 capturas | `navegador/` |
| TypeScript | **0 errores** (`tsc --noEmit`, 9 s) | `10-tsc.log` (vacío = sin errores) |
| Componentes (Vitest) | **21 archivos, 130/130** (16 s) | `11-vitest.log` |
| Build | **Correcto**: 2515 módulos. Avisos heredados: `fontaine` opcional y *chunks* de más de 500 kB | `12-build.log` |
| PHPUnit | **634 pruebas: 604 aprobadas, 22 fallidas y 8 omitidas** (3845 aserciones, 141,6 s) | `13-phpunit.log`, `13-phpunit-junit.xml` |
| PHPUnit, diagnóstico de las 22 fallidas | **25/25** pruebas de concurrencia aprobadas (269 aserciones) cuando su salvaguarda se cumple | `14-phpunit-concurrency-diag.log` |
| Cypress (entorno E2E aislado) | **30 specs y 183 pruebas: 173 aprobadas y 10 fallidas** (las 10 en E2E-21, por la bandera ML-02 apagada), 0 pendientes y 0 omitidas, en 10:34. Specs en verde: 29/30 | `15-cypress.log`, `cypress-e2e21-fallos/` |

### 5.2 Versiones efectivas

| Componente | Versión |
|---|---|
| PHP | 8.4.25 |
| Composer | 2.10.3 |
| Node / npm | 22.23.2 / 10.9.8 |
| Laravel | 13.31.0 |
| PostgreSQL | 17.11 |
| Redis | 7.4.11 |
| Docker Engine / Compose | 29.7.2 / v5.5.1 |
| Cypress | 15.3.0 (Electron) |

En el host hay Node 20.16 y npm 10.8.1, que solo sirven para el atajo `npm run cy:run`. Ese atajo invoca `docker compose`.

### 5.3 Clasificación de fallos, omisiones y avisos

| ID | Hallazgo | Clase | Detalle | Acción propuesta (no ejecutada) |
|---|---|---|---|---|
| L-01 | 22 pruebas PHPUnit fallidas: `DecisionStageConcurrencyTest` (10) y `EvidenceClosureConcurrencyTest` (12) | **Configuración, introducida por el aislamiento** | Las dos clases y sus *workers* (`tests/Feature/Concurrency/Support/*-worker.php`) tienen fijado `reclutamiento_testing` como salvaguarda («ENTORNO: la conexión no apunta a la base de pruebas aislada»). Con la base renombrada se niegan a correr. **No es un defecto funcional:** con una base que cumple la salvaguarda pasan 25/25 (§5.4) | En la Fase 2, con autorización, hacer que la salvaguarda lea el nombre configurado en `phpunit.xml` en lugar de un literal (cambio de prueba). Alternativa sin tocar pruebas: volver a llamar `reclutamiento_testing` a la base de PHPUnit, dentro del servidor aislado |
| L-02 | 8 pruebas omitidas: `EmailVerificationTest` (6) y `VerificationNotificationTest` (2) | **Heredado, por diseño** | `skipUnlessFortifyHas(Features::emailVerification())`: la verificación de correo está desactivada en `config/fortify.php` | Ninguna en esta fase. Valorar si El Castor exige verificar el correo (no consta en el informe) |
| L-03 | Avisos del build: `fontaine` opcional y *chunks* de más de 500 kB | **Heredado** | Ya registrado como aceptado en v1.1 (F26) | Ninguna |
| L-04 | `PHP_CLI_SERVER_WORKERS` ignorado («only creating a single server») | **Heredado** | `php artisan serve` sin `--no-reload` crea un solo proceso. Imagen de desarrollo (A-36) | Revisar junto con R-24 y R-25 (rendimiento y publicación) |
| L-05 | Los correos de notificación completos (destinatario y texto) se escriben en los registros | **Brecha de adaptación (R-11)**, heredada | `MAIL_MAILER=log` + `LOG_STACK=single,stderr`: la siembra registró 55 correos con destinatarios ficticios | Fase de seguridad (T3.7 del plan) |
| L-06 | La interfaz y los datos muestran «Colegio Andino de Huancayo» y vacantes docentes | **Brecha de adaptación (ENC-02, ENC-03)** | Visible en las capturas `01-portada.png` y `04-vacantes-rrhh.png`. Son datos heredados y temporales de la línea base | Fase 2 (T2.5, T2.6) |
| L-07 | Barra de desplazamiento horizontal visible a 1280 × 720 en las capturas | **Observación sin diagnosticar** (posible heredado) | Aparece en la portada y en `/vacantes`. Puede deberse a un desborde real o al ancho de la barra vertical | Verificar en la tarea responsive (R-03, T4.4) |
| L-08 | 10 pruebas Cypress fallidas, todas en `e2e-21-evidencias-experimental.cy.js` | **Configuración esperada: bandera desactivada por instrucción** | E2E-21 exige `EXPERIMENTAL_EVIDENCIAS=true` (`docs/testing/cypress-e2e.md` y `.env.e2e.example`). Con ML-02 apagado, las rutas de evidencias responden 404 y no aparece el enlace `open-evidence`: es el comportamiento esperado con la bandera apagada. No se reejecutó con la bandera encendida | Ninguna mientras ML-02 siga fuera del alcance de El Castor (ENC-04). Si se retira la funcionalidad, retirar o excluir el spec con autorización |

### 5.4 Diagnóstico de L-01 (sin modificar pruebas)

1. Creé la base `reclutamiento_testing` **dentro del servidor PostgreSQL de El Castor** (`castor-reclutamiento-postgres-1`). No existía allí. No es la base de Andino, que vive en otro contenedor y otro volumen.
2. Ejecuté solo `tests/Feature/Concurrency` con una copia temporal de `phpunit.xml` en `/tmp` del contenedor, que solo cambia `DB_DATABASE` y usa rutas absolutas.
3. Resultado: **OK (25 tests, 269 assertions)**.

La base de diagnóstico se dejó creada (vacía tras `RefreshDatabase`). Puede eliminarla el equipo con `docker compose exec -T postgres psql -U castor -d castor_reclutamiento -c "DROP DATABASE reclutamiento_testing"` si no se adopta la alternativa de L-01.

### 5.5 Cypress en el entorno aislado

- **Ejecución:** `npm run cy:run`, que invoca `docker compose --profile e2e run --rm cypress`.
  - Levanta `app-e2e` y `queue-e2e` (imagen propia, base `castor_reclutamiento_e2e`, Redis DB 2 y 3).
  - Antes de cada spec, el *reset* (`/__e2e/*`, protegido por token) ejecuta `migrate:fresh --seed` **solo** sobre `castor_reclutamiento_e2e`. La salvaguarda del código (`E2eEnvironment`) exige que la base activa sea `E2E_DATABASE`.
- **Resultado:** 29 de 30 specs en verde. Fallan las 10 pruebas de E2E-21 (L-08).
  - Pasan los specs del flujo completo (E2E-13: 12/12), el multiempresa (E2E-11: 4/4), las reglas negativas (E2E-12: 4/4), los reportes (E2E-25: 9/9) y los de accesibilidad y móvil (E2E-16: 7/7; E2E-19: 8/8).
  - También pasa E2E-15 (panel de riesgo operacional, 8/8) con ML-01 apagado.
  - Todo esto valida el **código heredado**, no los requisitos de El Castor.
- **Capturas:**
  - Las 10 capturas de fallo de E2E-21 están copiadas en [`cypress-e2e21-fallos/`](evidencias-fase-1/cypress-e2e21-fallos/).
  - Las capturas intencionales de E2E-23, E2E-24 y E2E-25 quedaron en `cypress/screenshots/`, que Git ignora.
- **Al terminar** se detuvieron `app-e2e` y `queue-e2e` de El Castor.

---

## 6. Incidencias y limitaciones

| ID | Incidencia o limitación | Tratamiento |
|---|---|---|
| I-01 | Docker Desktop estaba detenido. Al iniciarlo se levantaron automáticamente los contenedores de Andino (`restart: unless-stopped`), que ocupan el puerto 8000 | No se tocaron. El Castor usa otros puertos. **Abrir El Castor siempre en `http://127.0.0.1:8180`** |
| I-02 | El nombre de proyecto heredado (`reclutamiento`) coincidía con el de Andino: habría compartido contenedores, volúmenes, base e imagen | Corregido con el aislamiento (§2). Confirmado con `docker compose config` y `docker volume ls` |
| I-03 | El puerto de la app heredado escuchaba en todas las interfaces | Ahora solo en 127.0.0.1 (comprobado desde la IP de red) |
| I-04 | La cookie `XSRF-TOKEN` tiene nombre fijo en Laravel. Los navegadores comparten cookies entre puertos del mismo host | La cookie de sesión ya es propia. Para usar Andino y El Castor a la vez en el mismo navegador, abre El Castor en `127.0.0.1` y Andino en `localhost` (hosts distintos), o usa perfiles de navegador separados |
| I-05 | En Git Bash, `--log-junit /tmp/…` se convirtió en una ruta de Windows. El contenedor escribió **por error** `C:/Users/…/phpunit-junit.xml` dentro del repositorio | Lo creé yo en esta sesión. Lo moví a `/tmp` del contenedor, eliminé los directorios vacíos creados por el error y recuperé el informe JUnit. `git status` quedó como antes. Desde entonces uso `MSYS_NO_PATHCONV=1` |
| I-06 | La salida de la siembra incluía 55 correos completos (L-05) | En las evidencias se guarda un resumen (`06-seed.log`), no los correos |
| I-07 | No se verificó la visibilidad del repositorio en GitHub por API | Se registra según la captura del equipo (C-A2) |
| I-08 | Los datos son los heredados de Andino; no hay datos mineros | Esperado en la línea base (ENC-03) |
| I-09 | No se ejecutó el servicio ML (`ml-service/`, `pytest`) | Está fuera del alcance de esta fase y ML-01 está apagado |

**Limitaciones:**

- Las pruebas se ejecutaron una sola vez cada una, salvo el diagnóstico de L-01. No se midió rendimiento.
- No se revisó accesibilidad ni aspecto visual más allá de las capturas.
- No se probó el arranque en frío tras reiniciar el equipo.

---

## 7. Acceso local, arranque y parada

- **Aplicación:** `http://127.0.0.1:8180` · **Salud:** `http://127.0.0.1:8180/health`.
- **Usuarios demo:** heredados y ficticios, en `docs/demo-users.md`. Las cuentas son de Andino (por ejemplo, `rrhh@andino.test`); la contraseña no se reproduce aquí.
- **App E2E (solo pruebas):** `http://127.0.0.1:8181`, con el perfil `e2e`.

| Acción | Comando |
|---|---|
| Arrancar | `docker compose up -d --wait` |
| Estado | `docker compose ps` |
| Logs | `docker compose logs -f app` |
| Parar, conservando los datos | `docker compose stop` (o `docker compose down`, que conserva los volúmenes) |
| Arrancar o parar el entorno E2E | `docker compose --profile e2e up -d --wait app-e2e queue-e2e` · `docker compose --profile e2e stop app-e2e queue-e2e` |
| Recargar datos demo | Solo sobre `castor_reclutamiento`, tras confirmar con `docker compose exec -T app php artisan db:show` que la base es esa: `docker compose exec -T app php artisan migrate:fresh --seed --force` |

**Prohibido en este equipo:**

- `docker compose -p reclutamiento …`, porque actuaría sobre Andino.
- `docker compose down -v` sin querer borrar los datos de El Castor.
- Cualquier acción sobre los contenedores o volúmenes `reclutamiento_*`.

Al terminar esta fase quedan en marcha `app`, `queue`, `postgres` y `redis` de El Castor. `app-e2e` y `queue-e2e` quedan detenidos, con sus datos conservados. Los contenedores de Andino siguen en marcha, tal como los levantó Docker Desktop.

---

## 8. Instrucciones heredadas de Andino que interfieren con esta fase

| Instrucción (fuente) | Conflicto | Cómo se aplicó |
|---|---|---|
| «Crea `feature/*` desde `develop`; nunca trabajes en `main`/`develop`» (`CLAUDE.md`, `AGENTS.md`:50, skill `project-guardian`) | No existe `develop`. La rama `feature/adaptacion-mineria` sale de `main` | Se trabajó en la rama autorizada. **No se creó `develop`** |
| «Árbol limpio; si hay cambios ajenos, detente» (`project-guardian`) y «árbol limpio tras el commit» (`AGENTS.md`:68) | Hay archivos sin seguimiento del equipo y de la auditoría, y esta fase prohíbe hacer commit | Se conservaron. Sin commit, como se ordenó |
| Datos demo con `migrate:fresh --seed` (`docs/docker.md` §4, `CLAUDE.md`) | Esta fase prohíbe `migrate:fresh` contra bases preexistentes | Se usó `db:seed` sobre la base recién migrada. `migrate:fresh` solo actuó, vía PHPUnit y el *reset* E2E, sobre bases creadas en esta fase |
| Puertos 8000, 8001, 5432 y 6379 y nombres `reclutamiento*` (`docs/docker.md`, `CLAUDE.md` «Comandos habituales») | Chocan con Andino en este equipo | Nuevos valores (§3) y aviso en `docs/docker.md` |
| Identidad del proyecto (curso, NRC, docente, equipo, estado F34E/G0) (`CLAUDE.md`, `README.md`) | Describe Andino, no El Castor | Sin efecto en esta fase. Queda pendiente (REC-03 y D-08), sin reescribir skills |
| Pruebas de concurrencia con base fija `reclutamiento_testing` (`tests/Feature/Concurrency`) | Impiden renombrar la base de PHPUnit sin tocar pruebas | Documentado como L-01; no se modificaron las pruebas |

---

## 9. Siguiente fase recomendada

1. **Antes de adaptar** (decisiones del equipo, sin código):
   - Resolver L-01: autorizar el ajuste de la salvaguarda de las pruebas de concurrencia o adoptar la alternativa de configuración.
   - Tomar las decisiones D-01 a D-08 del reporte de auditoría.
   - Prioridad: roles (D-02), alcance posterior a la preselección (D-03), semántica de «no apto» (D-04) y valores pendientes (D-06).
2. **Fase 2 · adaptación funcional obligatoria**, en este orden y con prueba RED → GREEN en cada regla:
   1. roles y administración de usuarios (T2.1 y T2.2);
   2. máquina de estados de El Castor (T2.4);
   3. vacante: área, fecha límite y cierre de recepción (T2.3);
   4. desactivar las funciones fuera de alcance;
   5. después, marca y datos mineros ficticios (T2.5 y T2.6).

   Repetir esta línea base al final (mismos comandos del §4) y comparar.
3. Cuando el equipo decida sobre la visibilidad del repositorio (C-A2), **no versionar** el DOCX ni evidencias con datos personales mientras siga público.
