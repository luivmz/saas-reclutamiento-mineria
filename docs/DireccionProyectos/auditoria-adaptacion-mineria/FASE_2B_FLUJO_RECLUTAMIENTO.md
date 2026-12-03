# Fase 2B — Vacantes, evaluación inicial y preselección de El Castor

- **Rama:** `feature/adaptacion-mineria`. Sin commit, push, merge ni despliegue.
- **Periodo:** del 30/11/2026 al 02/12/2026.
- **Estado:** lote **cerrado con observaciones** (§3). El filtro R-18/R-19 y el rediseño visual no se han iniciado.
- **Evidencias:** carpeta [`evidencias-fase-2b/`](evidencias-fase-2b/).

## 1. Decisiones aplicadas

Son instrucciones de este encargo. No se registran como aprobaciones del docente, del patrocinador ni de otros integrantes.

- La versión minera opera con tres roles:
  - **Administrador:** gestiona solo las cuentas internas, sin acceso a vacantes ni expedientes.
  - **RR. HH.**
  - **Postulante:** ve solo sus postulaciones.
- RR. HH. crea y publica vacantes directamente, sin requerimiento ni aprobación previa.
- RR. HH. registra la evaluación inicial y decide la preselección.
- Quedan **fuera** de la versión minera:
  - requerimientos;
  - el evaluador y sus sesiones;
  - entrevistas;
  - ranking y comparación;
  - decisión final, selección y cierre con selección;
  - el panel ML-01.

  Su código y su historial se conservan.
- ML-01 y ML-02 siguen apagados. La futura clasificación «apto / no apto» será informativa, irá separada del estado y nunca descartará a nadie automáticamente.

## 2. Funciones terminadas

**Vacantes (R-05 a R-07)**

- **Creación directa.** RR. HH. indica cargo, área, ubicación, descripción, requisitos y fecha límite. La fecha límite es obligatoria y también la exige la base de datos (`CHECK`).
- **Edición según el estado.** El borrador se edita entero. Una vez publicada, solo cambian la descripción y la fecha límite. Con la recepción cerrada, no se edita.
- **Publicación y cierre.** Se mantienen las validaciones de publicación.
  - «Cerrar recepción» retira la vacante del portal y rechaza nuevas postulaciones.
  - Quien ya postuló sigue pudiendo ser evaluado.
  - No exige ninguna decisión de contratación.
- **Portal público.** Muestra solo convocatorias vigentes y añade el filtro por área, que se combina con los filtros existentes.

**Postulación, evaluación inicial y preselección (R-20, R-21)**

- **Flujo:** Postulado → En evaluación inicial → Preseleccionado / No preseleccionado. Solo lo opera RR. HH. de la misma organización.
- **Evaluación inicial.**
  - Usa los criterios de la vacante y la validación de puntajes existente (`ScoreSheetValidator`).
  - Registrarla no preselecciona a nadie, y no hay umbral automático.
  - Es obligatoria antes de decidir.
- **Decisión humana.** Registra responsable, fecha y una justificación de al menos 10 caracteres. Queda en el historial de etapas y en la auditoría.
- **Reenvíos y transiciones inválidas.** Se rechazan con un mensaje y no duplican eventos.
- **Postulante.**
  - Ve su etapa, pero no los puntajes ni la justificación.
  - La notificación indica que la comunicación no es una oferta de empleo ni una contratación.
- **Reportes de RR. HH.** Cuentan los estados mineros:
  - «Preseleccionado» cuenta como preselección;
  - la evaluación inicial cuenta como evaluación.

**Funciones excluidas, roles heredados e historial**

- **Bloqueo en el servidor.** Las rutas excluidas responden **404**, también a una URL directa o a un `POST` manual. Ocultar el menú no basta y no es lo único que se hace.
- **Roles heredados** (solicitante, aprobador, evaluador): entran y ven un aviso, pero reciben **403** en todo lo demás. No se cambió ningún rol ni se desactivó ninguna cuenta.
- **Historial heredado.**
  - Cada postulación lleva su flujo (`heredado` o `minero`). Las 13 postulaciones heredadas quedaron en `heredado` y conservan su estado.
  - El «Preseleccionado» heredado no se reinterpreta: en la versión minera muestra el sufijo «(flujo heredado)».
- **Tareas heredadas.** Quedan visibles en la base de datos y pendientes de decisión del equipo; ninguna se trató en masa:
  - 4 requerimientos sin cerrar (borrador, enviado, observado y validado);
  - 2 evaluaciones programadas de `evaluador@andino.test`;
  - 1 decisión final registrada;
  - 7 cuentas de roles heredados.

  Detalle: `evidencias-fase-2b/01-inventario-heredado-antes.txt`.
- **Migración.** Una sola, nueva y aditiva: `2026_11_30_000001_add_mining_recruitment_flow`. Su `down()` se niega a revertir mientras existan datos mineros.
  - Antes se respaldó la base de desarrollo en `D:\Respaldos\SaaS_Mineria\2026-11-30_2053`, con su `MANIFIESTO.md` y su SHA-256 verificado.
  - Después no hubo migraciones nuevas, así que no se generó otro respaldo.
- **Modo heredado.** `CASTOR_FLUJO_MINERO=false` conserva el comportamiento anterior para la regresión. En producción la versión minera es siempre obligatoria.

## 3. Resultados reales y límites

| Verificación | Resultado |
|---|---|
| PHPUnit completo | 796 aprobadas, 0 fallidas, 8 omitidas (las mismas de antes) · `10-phpunit-completo.log`, `10-phpunit-junit.xml` |
| Componentes · TypeScript · build | 143/143 · sin errores · build correcto (repetidos tras la corrección del §3.1) |
| Estilo de los archivos de la fase | Pint correcto en 59 archivos PHP · `vp check` correcto en 28 archivos JS/TS · `11-componentes-tsc-build-estilo.log` |
| Cypress `castor` completo (predeterminado), tras la corrección del §3.1 | 21 specs, 155 pruebas: **148 aprobadas, 0 fallidas, 7 pendientes**; 14 specs excluidos · `19-cypress-castor-completo-final.log` (la corrida previa a la corrección dio el mismo resultado: `12-…`) |
| Cypress heredado acotado a los 12 specs compartidos (01, 06, 11, 12, 16, 17, 19, 25, 26, 28, 30, 31) | **80 aprobadas, 0 fallidas, 4 pendientes** (los equivalentes mineros) · `20-…-final.log`. La corrida previa (`17-…`, `18-…`) detectó el defecto del §3.1. `CASTOR_FLUJO_MINERO=false` fue temporal y `.env.e2e` quedó con el SHA-256 inicial |
| Recorrido real en el puerto 8180 | Ver §4 |

- **Pruebas pendientes (7) en `castor`.** Son pantallas que no existen en la versión minera:
  - E2E-16: requerimientos, ranking, auditoría y evaluaciones asignadas;
  - E2E-17: panel ML-01;
  - E2E-19: alerta de rechazo de requerimientos, en claro y en oscuro.

  En modo heredado se ejecutan y pasan. Equivalentes mineros que corren en `castor`:
  - E2E-16 audita la tabla de postulaciones de una vacante minera y la de cuentas del administrador;
  - E2E-19 mide el contraste de la alerta de error del flujo minero.

  El panel ML-01 no tiene equivalente porque ML-01 está apagado.
- **Specs excluidos de `castor` (14).** E2E-21, que es experimental, y 13 del flujo heredado: E2E-02, 03, 04, 06, 07, 08, 09, 10, 13, 14, 15, 20 y 25. Pertenecen a la suite `heredada` y no se han borrado.
- **Ejecución interrumpida.** `09-cypress-castor-INTERRUMPIDA.log` (30/11; antes `09-cypress-castor-final.log`) **no cuenta como resultado**. El proceso que lo envolvía se detuvo por falta de memoria: no hay código de salida ni hora de fin.
- **Primera corrida completa (30/11).** `07-cypress-castor-primera.log` dio 32 fallos en 11 specs. Eran funciones heredadas retiradas o datos demo nuevos; se adaptaron con su justificación en cada spec.
- **TDD.** Las pruebas se escribieron junto a la implementación. Solo hubo un RED previo documentado: los reportes no contaban los estados mineros (`MiningReportTest`). Las pruebas detectaron tres defectos de esta fase, todos corregidos:
  1. el formulario de puntajes no mostraba los errores del servidor (`noValidate`);
  2. a 768 px no se alcanzaba el expediente desde la tabla;
  3. **§3.1**, el siguiente.

### 3.1 Defecto corregido: clic perdido en las tablas

El ajuste que mostraba entero el control enfocado de una tabla desplazaba la página también al enfocar con el ratón. Si el botón estaba parcialmente tapado, se movía entre la pulsación y el clic, y el clic se perdía. Lo detectó E2E-30 en modo heredado.

**Corrección.** El ajuste se aplica solo con foco de teclado o programático, en horizontal y dentro de la región de la tabla.

**Límite.** No hay entorno DOM en las pruebas de componente y añadirlo sería una dependencia nueva. La cobertura está en Cypress: E2E-30 en modo heredado para el clic y E2E-34 a 768 px para el foco.

## 4. Recorrido real en la aplicación de desarrollo

**Cómo se hizo.** Electron (Cypress 15.3.0 del proyecto) contra el puerto publicado 8180, usando `host.docker.internal:8180` desde el contenedor. Inicio de sesión siempre por la interfaz, sin los endpoints de E2E. Script: `cypress/recorrido/fase-2b-recorrido-dev.cy.js`, fuera de toda suite. Antes se reinició **solo** el worker de colas de desarrollo de El Castor (`13-reinicio-worker-colas-dev.log`).

**Pasos comprobados:**

1. RR. HH. crea la vacante (primero con errores de validación) y la publica.
2. La vacante aparece en el portal filtrada por área.
3. Un postulante **nuevo** se registra, completa su perfil, carga su CV y postula.
4. Un segundo postulante postula.
5. RR. HH. inicia la evaluación, corrige un puntaje fuera de rango y la registra. Después preselecciona con justificación; sin justificación, se rechaza.
6. El postulante ve su estado sin puntajes ni justificación, y recibe la notificación por la cola real.
7. RR. HH. cierra la recepción: la vacante sale del portal, su detalle responde 404 y un tercer postulante no puede postular. Aun así, RR. HH. evalúa y «no preselecciona» al segundo postulante.
8. Bloqueos por URL directa:
   - **RR. HH., funciones excluidas:** 404 en vistas y `POST`.
   - **Administrador, Dirección y evaluador heredados:** 403.
   - **RR. HH. de otra organización:** 404.
   - **Postulante en rutas de RR. HH.:** 403.
   - **Invitado:** redirigido al inicio de sesión.

En los pasos 1, 2, 5 y 6 se comprueban las pantallas modificadas a 360, 768 y 1366 px: sin desplazamiento horizontal de la página y con los controles clave dentro del ancho. Las capturas están en `recorrido-intento-1/` y `recorrido-intento-2/`.

**Resultado.**

- Hubo dos intentos (`14-recorrido-dev-8180.log` y `15-…-reintento.log`). Cada uno tuvo **un** paso sin cargar en 60 s: el 7 en el primero y el 6 en el segundo.
- El registro del servidor muestra el `/login` servido y una petición de recurso colgada 60 s. Es el servidor de desarrollo (`php artisan serve`) alcanzado por el puerto publicado; la suite E2E, que va por la red interna de Docker, no lo tuvo en ninguna prueba.
- **Entre los dos intentos, los 8 pasos pasaron al menos una vez.** No se repitió más.
- La base de desarrollo confirma el resultado (`16-estado-dev-tras-recorrido.txt`):
  - las dos vacantes son directas;
  - cada decisión la registró RR. HH. con justificación;
  - cada postulación decidida tiene 3 eventos;
  - la auditoría tiene cada operación.

**Momento del recorrido.** Se hizo antes de la corrección del §3.1. Esa corrección solo afecta al foco dentro de las tablas, y la verifican las suites posteriores (`19-…` y `20-…`).

**Riesgo para la publicación con dominio.** Conviene servir la aplicación con un servidor web de producción, no con `php artisan serve`. El despliegue queda fuera de este lote.

## 5. Cómo probarlo

1. Levante El Castor: `docker compose up -d --wait`.
2. Abra **http://127.0.0.1:8180**. La contraseña demo de todas las cuentas es `password` (ficticia, [`docs/demo-users.md`](../../demo-users.md)).

| Cuenta | Qué probar |
|---|---|
| `rrhh@elcastor.test` | Opciones de RR. HH.:<br>• **Vacantes → Nueva vacante:** creación directa.<br>• `/vacantes/9`: borrador listo para publicar.<br>• `/vacantes/7/postulaciones`: una postulación en cada etapa.<br>• `/postulaciones/14`: iniciar la evaluación.<br>• `/postulaciones/15`: registrar los puntajes.<br>• `/postulaciones/16`: decidir la preselección.<br>• `/vacantes/8`: recepción cerrada; se sigue evaluando la `/postulaciones/19`.<br>• `/vacantes/11`: vacante del recorrido, publicada; postulación 22 sin evaluar.<br>• `/reportes`. |
| `postulante.minero1@correo.test` … `minero5` | **Mis postulaciones**: estado sin puntajes, y avisos en **Notificaciones**. También puede registrar una cuenta nueva en `/register` y postular desde `/empleos`. |
| Invitado | En `/empleos`: solo vacantes vigentes y filtro por área. |
| `admin@elcastor.test` | `/administracion/usuarios`. Recibe 403 en `/vacantes` y `/postulaciones/14`. |
| `direccion@andino.test`, `evaluador@andino.test`, `solicitante@andino.test` | Ven el aviso de rol heredado y reciben 403 en las funciones. |
| `rrhh@demob.test` | Otra organización: recibe 404 en `/vacantes/7` y `/postulaciones/14`. |

**Funciones excluidas (404 para RR. HH.):**

- `/requerimientos`
- `/vacantes/7/comparacion`
- `/vacantes/7/riesgo-operacional`
- `/mis-evaluaciones`

**Pruebas automatizadas:**

- `npm run cy:run`: suite minera completa.
- `npm run cy:run -- --spec cypress/e2e/e2e-33-vacantes-mineras.cy.js,cypress/e2e/e2e-34-flujo-minero.cy.js`
- `docker compose exec app php artisan test tests/Feature/MiningFlow`
- **Recorrido sobre desarrollo** (crea datos ficticios nuevos):

  ```
  docker compose --profile e2e run --rm -e CYPRESS_baseUrl=http://host.docker.internal:8180 cypress --spec cypress/recorrido/fase-2b-recorrido-dev.cy.js --config "specPattern=cypress/recorrido/**/*.cy.js"
  ```

## 6. Pendientes funcionales del informe

| Requisito | Pendiente |
|---|---|
| **R-18, R-19** | Filtro por criterios mínimos y revisión manual autorizada. Es el siguiente lote (§7). |
| **R-15, R-16** | Adjuntar documentos a la postulación; hoy solo existe el CV, que se ve como descarga. |
| **R-17** | RR. HH. no recibe aviso de nuevas postulaciones, y el canal de correo excede lo indicado. |
| **R-22** | Exportación de reportes y corte por postulante. |
| **R-08, R-11, R-14** | Umbral de intentos (D-06), cifrado en reposo y HTTPS, y límite del CV pendiente de aprobación. |
| **R-02, R-03** | Rediseño visual minero, en un lote posterior. El responsive de las pantallas de esta fase está verificado. |
| **R-23 a R-25** | Casos de prueba trazados a R-xx, rendimiento y publicación en el dominio. El VPS no se tocó. |
| **Tareas heredadas** | Decidir qué hacer con lo listado en §2: cerrar o archivar requerimientos, cancelar evaluaciones y tratar las cuentas. |

## 7. Propuesta breve para el lote del filtro (R-18, R-19). No implementado

**Criterios mínimos por vacante, configurables por RR. HH. antes de publicar:**

- nivel de formación mínimo;
- años de experiencia mínimos;
- CV cargado;
- ubicación o disponibilidad;
- documentos obligatorios, cuando exista R-15.

**Clasificación.**

- Al postular se calcula «apto» o «no apto», con la lista de criterios no cumplidos.
- Se guarda **separada del estado**, junto con una copia de los criterios usados.
- Si faltan datos, el resultado es «sin datos suficientes», no «no apto».
- Es informativa: nunca cambia el estado, nunca descarta y el postulante no la ve.

**Revisión manual (R-19).** RR. HH. consulta el resultado y registra su revisión con justificación y autoría. Puede evaluar a cualquiera, sea cual sea la clasificación. La revisión queda auditada.

**Casos de prueba mínimos:**

1. Validación de la configuración de criterios.
2. «Apto» cuando se cumplen todos los criterios.
3. «No apto» indica qué criterio falta.
4. «Sin datos suficientes» cuando faltan datos.
5. Ninguna clasificación cambia el estado ni bloquea la evaluación inicial.
6. La revisión exige justificación y queda en el historial y la auditoría.
7. El postulante no ve la clasificación.
8. Aislamiento entre organizaciones y 403 para el administrador.
9. Cambiar los criterios después de publicar no reclasifica en silencio: el recálculo es explícito y queda auditado.
