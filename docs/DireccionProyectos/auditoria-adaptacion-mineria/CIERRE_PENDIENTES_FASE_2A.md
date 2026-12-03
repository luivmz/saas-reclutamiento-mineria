# Cierre de pendientes verificables de la Fase 2A

> **Estado: CERRADO el 30/11/2026.**
> - Las cuatro tareas autorizadas están completas, con resultados reales (§6).
> - `FASE_2A_ADMINISTRACION_USUARIOS.md` se conserva sin cambios; este documento lo complementa.
> - La Fase 2B **no** se ha iniciado. La propuesta de §9 no está implementada.

## 1. Resumen

| Pendiente | Resultado |
|---|---|
| L-07 · responsive de administración | **No se reproduce como desbordamiento real.** A 360, 768 y 1366 px ninguna pantalla de administración (ni el acceso, el panel o la 403) es más ancha que la vista, nada queda fuera ni recortado y todas las acciones se alcanzan por teclado dentro de la vista. La barra de las capturas anteriores venía del ejecutor de Cypress: su ventana de 1280 × 720 era más pequeña que la vista de 1366 × 900. No se cambió código de interfaz; se añadió una prueba de regresión en los tres anchos. |
| L-09 · registro público | **Corregido.** El formulario ya no queda inutilizable tras un error del servidor y el doble envío sigue bloqueado. RED observado y GREEN en E2E-32. La causa del defecto sigue **sin confirmar**. Los formularios de requerimientos siguen pendientes, como se indicó. |
| Último administrador activo | **Prueba de concurrencia real**: dos procesos PHP con conexiones PostgreSQL independientes. Dentro de una organización, la segunda operación espera a la primera y recibe un rechazo controlado (422); siempre queda un administrador activo. Organizaciones distintas no se esperan entre sí. Sin el bloqueo, la prueba falla. **No apareció ninguna carrera** que corregir en el código actual. |
| Respaldo duradero | En `D:\Respaldos\SaaS_Mineria\2026-11-30_1047\`: respaldo previo conservado y respaldo actual, con SHA-256. El actual se restauró en una base nueva y temporal y coincide en las 29 tablas. Fuera de Git. |

## 2. L-07: diagnóstico y verificación del responsive de administración

### 2.1 Cómo se diagnosticó

`evidencias-cierre-2a/l07-diagnostico/` contiene el spec, la configuración, `run-diagnostico.log`, `resumen.txt`, los JSON y las capturas. El spec se ejecuta fuera de la suite, contra `app-e2e`.

Para cada página y ancho registra:

- el ancho visible y el `scrollWidth` del documento;
- los elementos más externos que se salen de la vista sin estar dentro de un contenedor con desplazamiento;
- los elementos recortados por un contenedor con `overflow` oculto;
- las métricas de las regiones de tabla;
- en el listado, el alta y la edición, 40 pulsaciones de tabulador que comprueban si cada control enfocado queda dentro de la vista.

Se midieron 7 páginas a 360, 768 y 1366 px: acceso, panel, usuarios, alta, edición propia, edición de RR. HH. y la página 403. La ventana del navegador se agrandó a 1600 × 1100 para que el ejecutor no recortara la vista.

### 2.2 Resultado (21 de 21 casos, código de salida 0)

- **Desplazamiento horizontal.** Ninguna de las 21 combinaciones lo tiene: `scrollWidth` es igual al ancho visible. A 360 y a 768 px el ancho visible es 15 px menor por la barra vertical, y el documento no lo supera.
- **Elementos fuera de la vista:** ninguno.
- **Contenido recortado.** Solo aparece la fila de encabezados de la tabla a 360 px. Es intencionado: `DataTable` la oculta con `sr-only` en móvil y repite la etiqueta en cada celda (diseño en tarjetas). Sigue disponible para lectores de pantalla.
- **Tabla.** Se presenta en una región `role="region"` con `aria-label` y `tabindex="0"`. Si necesitara desplazamiento horizontal, ocurriría dentro de ella. En los tres anchos el contenido de la región no supera su ancho.
- **Teclado.** Se recorrieron 37 a 39 controles por página y ancho, y todos quedaron dentro de la vista. A 360 px el recorrido incluye: «Saltar al contenido», menú, notificaciones, tema, «Nueva cuenta», los tres filtros, la región de la tabla y el enlace de cada cuenta.
- **Capturas** de `out/screenshots/`, del tamaño exacto de la vista:
  - `usuarios-1366.png`: «Nueva cuenta» y la columna «Alta» completas, sin barra horizontal;
  - `usuarios-360.png`: filas como tarjetas;
  - `edicion-rrhh-360.png`: formulario en una columna y botones visibles.

### 2.3 Por qué se veía la barra

En la evidencia de la Fase 2A (`evidencias-fase-2a/navegador/`), las capturas salían a 1280 × 720 con una vista de 1366 × 900. La ventana de Electron por defecto es más pequeña que la vista, así que el ejecutor recorta la vista y dibuja barras de desplazamiento propias. El primer intento de este diagnóstico, con la ventana por defecto, ya midió `scrollWidth` igual al ancho visible (`out-primer-intento/`). En ese intento, 8 casos fallaron por el límite de 5 accesos por minuto, que es un límite del propio diagnóstico y no de la aplicación.

### 2.4 Regresión añadida

E2E-31 incluye tres casos nuevos («las pantallas de administración caben y se usan a 360/768/1366 px»). En el listado, el alta y la edición comprueban:

- que el documento no es más ancho que la vista;
- que «Nueva cuenta», los filtros, el enlace enfocado, «Crear cuenta», la confirmación de contraseña, «Guardar cambios» y «Desactivar cuenta» quedan dentro de la vista;
- que la tabla está en una región etiquetada y enfocable;
- que «Desactivar cuenta» recibe el foco del teclado.

## 3. L-09: registro público

**Cambio** (`resources/js/pages/auth/register.tsx`). Se aplica la misma solución comprobada en la administración:

- se retira `disableWhileProcessing`;
- el botón «Crear cuenta de postulante» queda `disabled` mientras se procesa (antes no lo estaba: la protección contra el doble envío dependía solo del `inert`).

No cambian dependencias ni la configuración del compilador.

**Verificación (E2E-32, `cypress/e2e/e2e-32-registro-tras-error.cy.js`).** Recorre: correo ya registrado → error visible («ya está en uso») → formulario sin `inert` y botón activo → el correo recibe el foco del teclado y se corrige → registro correcto. Además comprueba:

- que no hubo recarga: una marca en `window` se conserva;
- que durante un envío retrasado 1 s el botón está desactivado, Enter no reenvía y sale una sola petición;
- que la cuenta nueva es de postulante: llega a `/mi-perfil`.

| Ejecución | Resultado | Código de salida | Evidencia |
|---|---|---|---|
| RED con el `register.tsx` de `HEAD`, compilado | 0/1. «expected `<form>` not to have attribute `inert`» | 1 | `03-red-e2e32-registro.log` |
| GREEN con la corrección | 1/1 | 0 | `04-green-e2e31-e2e32.log` |

El archivo corregido se restauró tras el RED con SHA-256 idéntico y se recompiló.

**Causa: sigue sin confirmar.** La hipótesis del React Compiler no se ha comprobado (ver §6 del reporte de la Fase 2A).

**Pendiente, por indicación:** `job-requests/create.tsx` y `job-requests/edit.tsx` siguen con `disableWhileProcessing`, porque son módulos que el flujo minero retirará.

## 4. Último administrador activo bajo concurrencia real

**Prueba.** `tests/Feature/Concurrency/LastAdministratorConcurrencyTest.php`, con el *worker* `tests/Feature/Concurrency/Support/admin-worker.php`.

- **Infraestructura reutilizada.** Usa `UsesIsolatedTestDatabase` e `IsolatedTestWorker`:
  - solo `castor_reclutamiento_testing`, verificada antes de cualquier operación destructiva;
  - los *workers* abortan antes de conectar si la configuración no es la validada;
  - limpieza destructiva en `tearDown` solo tras la verificación.
- **Orden determinista sin ganchos en la aplicación.** Una tercera conexión (barrera) toma `LOCK TABLE audit_logs IN ACCESS EXCLUSIVE MODE`. El primer proceso solo la encuentra al insertar su auditoría, es decir, después de sus comprobaciones y de su `UPDATE`, todavía dentro de la transacción.
- **Qué observa.** La prueba confirma con `pg_stat_activity` y `pg_blocking_pids` dónde espera el primero. Después lanza el segundo y registra a quién espera: al primero (serializado), a la barrera (pasó sus comprobaciones a la vez) o a nadie.
- **Respuesta controlada.** El *worker* convierte el rechazo en la respuesta que daría la capa HTTP a un cliente JSON (`BusinessRuleException::render`).

**Resultados con el código actual** (`01-concurrencia-admin.log`, 4/4, 74 aserciones, código de salida 0):

| Escenario | El segundo proceso esperó a | Resultado |
|---|---|---|
| A desactiva a B mientras B desactiva a A (misma organización) | Al primero, en `select … from "organizations" … for update` | A: correcto. B: `BusinessRuleException` «Su cuenta ya no puede administrar usuarios.», 422. Queda 1 administrador activo y 1 sola auditoría de desactivación |
| A quita el rol a B mientras B quita el rol a A | Al primero | A sigue administrador, B pasa a RR. HH. y el rechazo es controlado (422). Queda 1 administrador |
| A quita el rol a B mientras B desactiva a A | Al primero | A sigue activo y administrador; rechazo controlado (422) |
| Organizaciones distintas: A1 desactiva a B1 mientras A2 desactiva a B2 | A la barrera, **no** al primero | Ambas correctas: no se serializan organizaciones distintas y cada una conserva 1 administrador |

**RED** (`02-red-concurrencia-sin-bloqueo.log`, código de salida 1). Se neutralizó temporalmente solo el `lockForUpdate()` de la organización en `UserAdministrationService::lockAdministration()`. Los 3 escenarios de la misma organización fallaron:

- cada proceso actualizó la fila del otro;
- la inserción en auditoría provocó un *deadlock* de PostgreSQL (`SQLSTATE 40P01`);
- uno de los dos terminó con una `QueryException` no controlada, que en HTTP sería un error 500.

El escenario de organizaciones distintas siguió pasando. Después, el servicio se restauró con SHA-256 idéntico.

**Conclusión.** El bloqueo existente de la fila de la organización es el que serializa y convierte el conflicto en una respuesta controlada. No se encontró ninguna carrera con el código actual y **no hubo que cambiarlo**.

## 5. Respaldo duradero

**Carpeta** `D:\Respaldos\SaaS_Mineria\2026-11-30_1047\`, fuera del repositorio. Contiene `MANIFIESTO.md` y `verificacion_restauracion.log`.

| Archivo | Origen | Fecha | SHA-256 |
|---|---|---|---|
| `castor_reclutamiento_antes_fase2a.sql` (145 709 bytes) | `pg_dump` en texto plano de `castor_reclutamiento`, antes de la migración de la Fase 2A. Copiado conservando su fecha desde el directorio temporal de la sesión, que seguía disponible | 29/11/2026, 22:51 | `7ec1191ced3281c2bbbfa101ecbed523fcb2eb26e3f0f886627e8ccded8666b4` |
| `castor_reclutamiento_2026-11-30_1047.dump` (127 442 bytes) | `pg_dump -Fc` 17.11 de `castor_reclutamiento`, servicio `postgres` del proyecto `castor-reclutamiento` (PostgreSQL 17.11) | 30/11/2026, 10:47 | `361cd7c8731fb81a233144262c403472bdf3c981ba55ffdd3cbb30a806ee378d` |

**Restauración comprobada.**

- La copia duradera (mismo SHA-256) se restauró con `pg_restore --exit-on-error` en una base nueva, `castor_restore_check_20261130_1047`, del servidor de El Castor. Salida 0.
- Las 29 tablas tienen el mismo número de filas que el origen. Entre ellas: 17 usuarios, 120 entradas de auditoría, 13 postulaciones y 20 migraciones.
- Se restauraron el CHECK de roles con `administrador`, el disparador `audit_logs_append_only` y la cuenta `admin@elcastor.test`.
- Después se eliminó solo esa base temporal. La lista de bases del servidor quedó igual que antes: `castor_reclutamiento`, `castor_reclutamiento_e2e`, `castor_reclutamiento_testing`, `postgres` y `reclutamiento_testing`.
- No se escribió en las bases de aplicación, PHPUnit ni Cypress.

**Contenido y alcance.**

- Los respaldos contienen solo datos ficticios, incluidos los hashes bcrypt de las cuentas demo.
- Están fuera de Git y no se han copiado al repositorio.
- El respaldo previo en texto plano no se sometió a una prueba de restauración.

## 6. Resultados reales y evidencias

Las evidencias están en `evidencias-cierre-2a/`.

| # | Verificación | Resultado | Código de salida | Evidencia |
|---|---|---|---|---|
| 1 | Concurrencia del último administrador (código actual) | 4/4 (74 aserciones) | 0 | `01-concurrencia-admin.log` |
| 2 | RED de concurrencia sin el bloqueo de la organización | 3 fallidas (*deadlock* 40P01, `QueryException`) y 1 aprobada | 1 | `02-red-concurrencia-sin-bloqueo.log` |
| 3 | RED de E2E-32 con el registro original | 0/1 (`inert`) | 1 | `03-red-e2e32-registro.log` |
| 4 | E2E-31 (11 tests, con 3 responsive) y E2E-32 (1) | 12/12 | 0 | `04-green-e2e31-e2e32.log` |
| 5 | **PHPUnit completo** | **747 aprobadas, 8 omitidas y 0 fallidas** (4857 aserciones; 755 casos en JUnit, 4 de ellos de concurrencia del administrador) | **0** | `05-phpunit-completo.log` y `05-phpunit-junit.xml` |
| 6 | **Componentes, `tsc`, build, `vp check` y Pint** (archivos del cierre) | 137/137; sin errores de tipos; build correcto; 6 archivos de frontend y 3 de PHP sin avisos | **0 en los cinco** | `06-componentes-tsc-build-estilo.log` |
| 7 | **Cypress predeterminado (`castor`) completo** | **32 specs y 190/190** (E2E-30: 5; E2E-31: 11; E2E-32: 1) en 10:11, el 30/11/2026 de 11:05 a 11:16. Anuncia la suite `castor` con ML-01 y ML-02 desactivados y excluye E2E-21, que no se ejecutó | **0** | `07-cypress-castor-completo.log` |
| 8 | Diagnóstico L-07 (fuera de la suite) | 21/21 | 0 | `l07-diagnostico/` |
| 9 | Restauración del respaldo actual | 29/29 tablas coincidentes | 0 | `D:\Respaldos\SaaS_Mineria\2026-11-30_1047\verificacion_restauracion.log` |

**Las 8 omisiones** son las mismas de la línea base: 6 en `EmailVerificationTest` y 2 en `VerificationNotificationTest`, porque la característica de Fortify `email-verification` no está habilitada.

**Respecto al cierre de la Fase 2A**, que tenía 743 aprobadas y 8 omitidas:

- **PHPUnit:** 4 pruebas nuevas (concurrencia).
- **Cypress:** 4 tests nuevos (3 responsive en E2E-31 y E2E-32).
- No se eliminó ni se debilitó ninguna comprobación.

## 7. Archivos

**Modificado (versionado):** `resources/js/pages/auth/register.tsx`.

**Nuevos o modificados sin seguimiento:**
- `tests/Feature/Concurrency/LastAdministratorConcurrencyTest.php` (nuevo);
- `tests/Feature/Concurrency/Support/admin-worker.php` (nuevo);
- `cypress/e2e/e2e-32-registro-tras-error.cy.js` (nuevo);
- `cypress/e2e/e2e-31-administracion-usuarios.cy.js` (3 tests responsive añadidos);
- `docs/testing/cypress-e2e.md` (§16);
- este documento y `evidencias-cierre-2a/`.

**Sin cambios:**
- `app/` (el servicio se restauró tras el RED con SHA-256 idéntico);
- dependencias, configuración del compilador, migraciones y datos demo;
- `FASE_2A_ADMINISTRACION_USUARIOS.md` y los reportes históricos.

**Fuera del repositorio:** `D:\Respaldos\SaaS_Mineria\2026-11-30_1047\`.

## 8. Pendientes restantes

- **L-09, otros formularios.**
  - Los formularios de requerimientos siguen afectados. Por indicación no se corrigieron, porque se retirarán del flujo minero.
  - La causa sigue sin confirmar.
  - Cualquier formulario nuevo de la Fase 2B debe evitar `disableWhileProcessing` o probar la corrección tras un error del servidor.
- **L-07, resto de la aplicación.** Queda cerrado solo para las pantallas de administración, el acceso, el panel y la 403. La portada y `/vacantes`, donde se observó en la Fase 1, no se volvieron a medir.
- **Capturas de la suite.** La configuración principal de Cypress mantiene la vista de 1280 × 800 con la ventana por defecto de 1280 × 720, así que las capturas de fallo pueden mostrar barras del ejecutor. No se cambió.
- **Concurrencia.** Se cubren la desactivación y el cambio de rol. La eliminación desde el perfil usa el mismo bloqueo, pero no tiene prueba de dos procesos.
- **Respaldo previo.** No se probó su restauración.
- **Heredados de la Fase 2A** (ver §8 del reporte):
  - D-02 a D-06, DP-01 a DP-03;
  - cambio de contraseña en el primer acceso;
  - L-05;
  - CI de GitHub sin ejecutar;
  - R-09 parcial.

## 9. Propuesta para la Fase 2B (no implementada)

Es solo una propuesta. Depende de decisiones del equipo que no se han tomado (D-02, D-03, D-04, D-05 y D-06) y no constituye una aprobación.

### 9.1 Tres conceptos distintos

| Concepto | Qué es | Quién lo produce | Dónde quedaría |
|---|---|---|---|
| Estado de la postulación | Etapa trazable del proceso | El postulante (al postular) y RR. HH. (transiciones) | `applications.status` con su historial (`application_stage_histories`), como hoy |
| Resultado informativo del filtro | «Apto» o «No apto» según los criterios mínimos de la vacante (R-18) | Cálculo del sistema, versionado por regla | Registro propio (por ejemplo, `application_screenings`: resultado, versión de la regla, detalle por criterio y fecha). **No cambia el estado** (contrato 2; D-04) |
| Decisión humana de preselección | «Preseleccionado» o «No preseleccionado», con justificación (R-21) | Solo RR. HH. | Transición de estado con autor, fecha y justificación. La revisión manual del filtro (R-19) conserva el resultado previo, el responsable y la justificación |

### 9.2 Transiciones y permisos propuestos

| Paso | De → A | Quién | Condición | Registro |
|---|---|---|---|---|
| Publicación | Vacante en borrador → publicada | RR. HH. (D-05) | Campos obligatorios y fecha límite (R-05, R-06) | Auditoría y visible en `/empleos` |
| Postulación y documentos | — → **Postulado** | Postulante | Vacante publicada y vigente, perfil completo y CV PDF (R-12, R-14, R-15) | Historial, auditoría y aviso (R-17) |
| Clasificación | (sin cambio de estado) → resultado Apto/No apto | Sistema | Al postular o al recalcular con una versión nueva de criterios | Resultado y versión de la regla; visible solo para RR. HH. |
| Revisión del filtro | Apto/No apto → corregido | RR. HH. | Justificación obligatoria (R-19) | Conserva el resultado previo, el responsable y la justificación |
| Evaluación inicial | Postulado → **En evaluación inicial** | RR. HH. | Decisión humana, con el resultado del filtro a la vista | Historial |
| Puntajes | (sin cambio) | RR. HH. | Criterios aprobados (R-20) | Puntajes ligados a postulante y vacante |
| Preselección | En evaluación inicial → **Preseleccionado** o **No preseleccionado** | RR. HH. | Justificación; nunca automática | Historial, auditoría y aviso (R-17) |
| Cierre de recepción | Vacante publicada → cerrada | RR. HH. | Impide nuevas postulaciones (R-06) | Auditoría |

**Permisos:**
- el postulante ve solo sus postulaciones y documentos;
- RR. HH. ve y decide solo en su organización;
- el administrador no accede a postulaciones;
- el sistema solo calcula el resultado del filtro.

Hoy el orden heredado es «Postulado → Preseleccionado → En evaluación». La propuesta lo invierte a «Postulado → En evaluación inicial → Preseleccionado / No preseleccionado» y deja inalcanzables en El Castor las etapas posteriores (entrevista, finalista, seleccionado), según D-03.

### 9.3 Retirada de solicitante, aprobador y evaluador conservando el historial

1. **No asignar más.** Ya ocurre: la administración solo asigna Administrador y RR. HH.
2. **Desactivar en lugar de borrar o convertir.** Las cuentas heredadas se desactivan una a una (`deactivated_at`), con auditoría. Sus filas siguen referenciadas por requerimientos, evaluaciones, decisiones y auditoría, así que la integridad y la trazabilidad se conservan.
3. **Trabajo pendiente.** Se cierra o se reasigna de forma explícita por RR. HH. y queda auditado. Nunca se reasigna por coincidencia de nombre o correo.
4. **Valores del rol.** Se mantienen en el enum y en el CHECK mientras existan filas históricas, marcados como heredados. La conversión de una cuenta concreta a RR. HH. sería una decisión individual registrada (D-02), no una migración masiva.
5. **Funciones y pruebas.** Las rutas y pantallas exclusivas de esos roles (requerimientos, entrevistas, ranking y decisión final) se desactivan mediante configuración en El Castor, sin borrar código (D-03). Las pruebas que enumeran roles se actualizarían para exigir que los roles heredados no tengan acceso en El Castor.
6. **Datos demo.** Su sustitución va en el lote de marca y datos demo, con respaldo previo como el de §5.

## 10. Estado de Git y del DOCX

**Git** (30/11/2026, 11:16):

- **Rama y commit.** Rama `feature/adaptacion-mineria`; `HEAD` = `41e33e7`. Sin commits, push, merge ni despliegue.
- **Cambios sin commit.** Hay 36 archivos versionados modificados (35 del estado anterior más `register.tsx`) y 26 entradas sin seguimiento. Todos los cambios previos de la Fase 1, el cierre de la línea base y la Fase 2A se conservan.
- **Stash.** No hay ninguno.
- **Fuera del repositorio.** Ningún respaldo, secreto ni documento privado entró en él; los respaldos están en `D:\Respaldos\SaaS_Mineria\`.

**DOCX** `docs/DireccionProyectos/El_Castor_Informe_Corregido_Verificado_S14.docx`, SHA-256 `cfa906c6c4ce06d0057226af590cfcd85a99623082488efe902db238557c7257`. El valor es idéntico al inicio de este cierre (10:47) y al terminar (11:16).

**Reportes sin modificar en este cierre:**

| Reporte | Última modificación |
|---|---|
| `REPORTE_ADAPTACION_MINERIA.md` | 29/11, 18:46 |
| `MATRIZ_BRECHAS_MINERIA.csv` | 29/11, 18:46 |
| `NOTA_CORRECCIONES_AUDITORIA.md` | 29/11, 18:56 |
| `FASE_1_ENTORNO_Y_LINEA_BASE.md` | 29/11, 19:15 |
| `CIERRE_LINEA_BASE.md` | 29/11, 19:50 |
| `FASE_2A_ADMINISTRACION_USUARIOS.md` | 30/11, 10:31, al cerrar la Fase 2A y antes de empezar este cierre |

**Entorno:**

- ML-01 y ML-02 siguieron apagados.
- Andino y el VPS no se tocaron.
- No se cambiaron dependencias, la configuración del compilador, los estados de las postulaciones ni el filtro.
