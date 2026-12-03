# Auditoría y plan de adaptación del SaaS de Reclutamiento al proyecto minero «El Castor»

| Campo | Valor |
|---|---|
| Fecha de la auditoría | 29/11/2026 |
| Repositorio | `D:\Proyectos\SaaS_Mineria` · remoto `origin` = `github.com/luivmz/saas-reclutamiento-mineria` |
| Rama auditada | `feature/adaptacion-mineria` en `41e33e7a8e279074c187f54766708d2a7c74f97b` (igual a `main` y `origin/main`) |
| Fuente de requisitos | `docs/DireccionProyectos/El_Castor_Informe_Corregido_Verificado_S14.docx` (solo lectura) |
| Matriz complementaria | [`MATRIZ_BRECHAS_MINERIA.csv`](MATRIZ_BRECHAS_MINERIA.csv): 62 filas y 11 columnas, UTF-8 con BOM, separada por comas. En Excel con configuración regional en español, ábrela con *Datos → Desde texto/CSV* y el delimitador «coma» |
| Naturaleza | Auditoría de solo lectura. No se cambió código, configuración, documentos ni el DOCX; no se ejecutaron contenedores, migraciones, seeders ni pruebas |

---

## 1. Resumen ejecutivo

El software heredado del Colegio Andino es una base sólida y reutilizable para gran parte del flujo comprometido en el informe de El Castor. Ya trae autenticación, Policies por rol y organización, publicación de vacantes, portal público, registro y perfil del postulante, carga de CV en PDF, postulación, historial de etapas, notificaciones internas, auditoría de solo inserción y reportes agregados. **Pero hoy no cumple el informe.** Las brechas no son de nombres ni colores: afectan procesos, roles y reglas.

1. **Falta la funcionalidad central del informe.** No existen criterios mínimos de filtrado por vacante ni la clasificación automática «apto / no apto» (R-18), ni la revisión manual que conserva el resultado previo (R-19). En `app/` no hay ninguna coincidencia de «apto» ni de «clasificación». El ranking ponderado, ML-01 y ML-02 **no** sustituyen ese filtro.
2. **El modelo de roles no coincide.** El informe define tres roles (administrador, RR. HH. y postulante). El repositorio tiene cinco (solicitante, RR. HH., aprobador, evaluador y postulante), **no tiene administrador** y no ofrece administración de usuarios ni de roles (R-09).
3. **El orden del proceso está invertido.** En el informe, la evaluación inicial la registra RR. HH. y la preselección es el resultado final (§2.1.3). En el repositorio, «Preseleccionado» es la primera etapa, y la evaluación solo se programa después y la registra un evaluador asignado (`AssessmentScheduler.php:28` y `:138`).
4. **El repositorio excede el alcance.** Tiene requerimientos de personal con aprobación, entrevistas, ranking, decisión final, selección y cierre con selección, además de ML-01 y ML-02. El informe deja fuera todo lo posterior a la preselección (§1.1 B y D). Para cerrar una convocatoria hay que registrar antes una decisión final (`VacancyClosureService.php:44-46`), un paso que en El Castor queda fuera del alcance.
5. **Faltan piezas explícitas:** adjuntos distintos del CV (R-15), exportación de reportes y corte por postulante (R-22), filtro por área (R-07), fecha límite obligatoria (R-05), cifrado en reposo y ausencia de datos personales en los registros (R-11), y medición de rendimiento (R-24).
6. **El entorno no es independiente de Andino.** Proyecto Compose `reclutamiento`, imagen `reclutamiento-php:dev`, volúmenes con el mismo prefijo, puertos 8000/5432/6379/8001 y bases `reclutamiento*` (`docker-compose.yml:1, 8, 40, 65, 79, 97`). Toda la marca, los textos, el vídeo de portada y los datos demo son del colegio.
7. **No hay evidencia de ejecución actual.** El clon no tiene `.env`, `vendor/`, `node_modules/` ni `public/build/`, y Docker no estaba en marcha. Los resultados de pruebas de `docs/PROGRESS.md` (por ejemplo, 426 aprobadas y 8 omitidas, o 94/94 en Cypress) son **históricos de Andino** y no prueban nada sobre El Castor.

**Conclusión:** la adaptación es viable reutilizando entre el 60 % y el 70 % del flujo. Requiere, por orden, ocho decisiones humanas (§9), aislar el entorno, ejecutar una línea base de pruebas y luego cerrar las brechas P0 de la matriz. Ningún ítem puede declararse hoy «implementado y verificado».

---

## 2. Contexto recuperado del informe

### 2.1 Método de lectura y convenciones de cita

- El DOCX se descomprimió en un directorio temporal y se recorrió `word/document.xml` en orden con un analizador XML propio. Se extrajeron 74 tablas, encabezados, pies, notas, cuadros de texto (no hay) e hipervínculos. Las 11 imágenes se revisaron visualmente: la Figura 1 (EDT), las imágenes de §7.1, §7.2, §7.3, §8.1, §8.2 y §8.3, y, por su título, los Gantt y los anexos.
- **Páginas:** no se citan. No hubo una representación paginada verificable (no hay Word ni LibreOffice en el equipo). El valor `Pages=81` de `docProps/app.xml` y los números del índice son cachés de Word, no paginación comprobada.
- **Tablas:** el informe **no numera sus tablas**. Aquí «T*n*» es el ordinal de la tabla en el documento (T1 = primera). Siempre se acompaña de la sección y del identificador propio del informe (R-xx, BL-xx, código EDT, Hx, Ixx).

### 2.2 Identificación

- **Curso:** Dirección de Proyectos, NRC 48315, docente Xiomara Josseline Montero Valerio, Universidad Continental, Huancayo 2026 (portada).
- **Tema:** «Diseño e implementación del aplicativo web de reclutamiento y selección de personal para la empresa El Castor».
- **Equipo:** Carvo Mendez (Director del Proyecto / Product Owner), Peña Arroyo (Scrum Master), y Capcha Poma, Vila Meza y Amao Mendoza (Developers) (T1, T10, T14).
- **Observación:** el curso, el NRC, el docente y el equipo **no coinciden** con los de `README.md` y `CLAUDE.md` (Pruebas y Calidad de Software, NRC 28607, otro docente y otro equipo).

### 2.3 Problema y objetivos

- **Problema (T2, visión):** el reclutamiento manual es lento y propenso a errores, sobrecarga a RR. HH. y retrasa la cobertura de vacantes críticas de la operación minera.
- **Objetivo general (T3; §2.1.1):** implementar entre el 01/09 y el 30/11/2026, con S/ 33 000, un aplicativo web que centralice el reclutamiento y la selección inicial **desde la publicación de vacantes hasta la preselección**.
- **Objetivos específicos (T3, con indicadores en T62, §6.7):**
  1. Digitalizar el 100 % de cinco etapas (publicación, postulación, carga documental, filtrado y evaluación inicial) al 15/11.
  2. Publicar y capacitar al 15/11, y cerrar al 30/11.
  3. Desviación de costo de hasta el 5 % sin aprobación.
  4. Reducir la evaluación inicial de 10 a 5 días hábiles mediante filtros automatizados (meta sujeta a validación).
  5. Trazabilidad del 100 % de vacantes y postulaciones con estados.
  6. Autenticación y RBAC para el 100 % de los usuarios administrativos.
  7. Reportes automatizados (tiempos, vacantes cubiertas y estado de postulantes).
  8. Satisfacción de al menos el 85 % en el primer mes.

### 2.4 Organización y actores

- **Interesados (§1.1.1; T50-T51):**
  - Gerencia General (patrocinador).
  - Jefatura de RR. HH. (cliente y usuario clave).
  - Área de TI de El Castor.
  - Equipo del proyecto.
  - Jefaturas solicitantes (usuarias **indirectas**).
  - Postulantes.
  - Proveedores: Cloudflare propuesto (I10), laptop, licencia e imprenta.
  - Competencia: Volcan (I14), solo como referencia.
- **Roles del aplicativo:** administrador, RR. HH. y postulante (T4, literal C; §2.1.2; R-09).

### 2.5 Alcance, exclusiones y supuestos

- **Incluye (T4, literal B; §2.1.2):** publicación de la vacante, postulación, carga de CV y documentos, filtros automáticos, evaluación inicial y preselección. También gestión de usuarios, roles y permisos; reportes; y seguridad y protección de datos (T4, literal D).
- **Excluye (T4, literal B; §2.1.2):** contratación formal, planillas, evaluación de desempeño e integraciones con sistemas externos. La etapa posterior a la preselección «queda fuera del alcance del aplicativo» (T4, literal D).
- **Notificaciones:** se gestionan dentro del aplicativo (§2.1.2). Sin embargo, §1.1.1 menciona proveedores de correo corporativo para las notificaciones: es una ambigüedad (§6, C-07).
- **Supuestos declarados:**
  - La meta de 10 a 5 días está sujeta a validación (T3).
  - Los umbrales (intentos fallidos, tamaños y formatos) se fijan en la etapa de requisitos (§2.5, párrafo previo a T28).
  - Los precios son referenciales (§4.1).
  - El valor ganado y el Kanban son simulaciones o proyecciones (§4.2, §6.8).
  - La red de precedencias es una propuesta (§3.1).
  - El motor de base de datos «se define al aprobar la arquitectura» (T60).

### 2.6 Requisitos

El informe tiene **32 requisitos, R-01 a R-32** (T28, §2.5), con criterio de aceptación y trazabilidad a la EDT y al backlog. No hay una lista separada de RNF: los no funcionales están dentro de la matriz.

| Grupo | Requisitos |
|---|---|
| Datos y diseño | R-01 (modelo de datos, diccionario y scripts) · R-02 a R-04 (prototipos, responsive 360/768/1366 y tareas en menos de 5 min) |
| Vacantes y acceso | R-05 a R-07 (alta, edición, publicación, cierre y consulta por área y ubicación) · R-08 a R-11 (autenticación con límite de intentos, roles admin/RR. HH./postulante, denegación de accesos, protección de credenciales y datos) |
| Postulaciones | R-12 a R-17 (cuenta y perfil, CV en PDF, adjuntos asociados, descarga restringida y avisos internos) |
| Evaluación y reportes | R-18 (criterios mínimos y clasificación automática apto/no apto) · R-19 (revisión manual que conserva el resultado previo) · R-20 (evaluación inicial, puntajes y estados) · R-21 (preselección por vacante) · R-22 (reportes y exportación por vacante, postulante, estado y periodo) |
| Pruebas | R-23 (pruebas de filtros, accesos, seguridad y privacidad al 100 %) · R-24 (consultas en menos de 5 s y disponibilidad) |
| Entrega | R-25 (producción con humo y conciliación) · R-26 a R-28 (material, capacitación y satisfacción) · R-29 a R-32 (manuales, soporte, atenciones y mejoras) |

### 2.7 Procesos y reglas de negocio

**Flujo (T18, §2.1.3):**

1. RR. HH. registra y publica la vacante.
2. El postulante consulta las vacantes vigentes.
3. El postulante se registra, postula y carga el CV y los documentos.
4. El sistema filtra y clasifica.
5. RR. HH. registra la evaluación inicial, los estados y la preselección.
6. RR. HH. consulta y exporta los reportes.

**Reglas explícitas:**

- El cierre impide nuevas postulaciones (R-06).
- El listado muestra solo vacantes vigentes (R-07).
- Solo se aceptan formatos y tamaños aprobados (R-14, R-15).
- Un usuario ajeno recibe acceso denegado (R-16).
- Cada evento genera un aviso sin duplicados ni datos de terceros (R-17).
- El 100 % del conjunto de prueba de la clasificación debe coincidir con lo esperado (R-18).
- La corrección conserva el resultado previo, el responsable y la justificación (R-19).
- Los puntajes respetan los criterios aprobados (R-20).
- La preselección coincide con las decisiones registradas (R-21).
- No se aprueban requisitos por silencio, y un filtro defectuoso se desactiva y se opera con revisión manual controlada (T55, situaciones 1 y 2).
- Las demostraciones se hacen con datos de prueba, y los datos personales circulan solo por canales restringidos (§5.4, §5.5).
- No se desplaza la decisión humana de evaluación (cap. 9).

### 2.8 Entregables, EDT, backlog, cronograma y aceptación

- **EDT (T19 y Figura 1):** 6 fases, 13 entregables y 39 componentes. Los entregables de software son 2.1 (BD), 2.2 (UI/UX), 3.1 (Vacantes), 3.2 (Postulaciones), 3.3 (Evaluación y Reportes), 4.1 (Pruebas), 4.2 (Incidencias), 5.1 (Publicación), 5.2 (Capacitación) y 5.3 (Soporte).
- **Backlog:** BL-01 a BL-66 (T20), en seis sprints (T21-T27).
- **Cronograma:** línea base con 40 actividades críticas y fin el 27/11/2026 (T30-T37, §3.5). Los hitos H1 a H8 (T37) incluyen H4 (versión integrada, 24/10), H5 (pruebas, 07/11), H6 (publicación, 10/11), H7 (capacitación, 12/11) y H8 (cierre, 27/11).
- **Aceptación:** criterio por requisito (T28) y por paquete (T29). La Definition of Done (§1.8.4) exige pruebas superadas, un navegador probado, revisión por otro integrante, demostración al PO y documentación mínima.
- **Contexto temporal:** el 29/11/2026, todas las fechas de H1 a H8 ya pasaron o vencen mañana. El informe las presenta como planificación: la columna «Real» dice «Por registrar» en T39, y el Kanban es una proyección (§6.8).

### 2.9 Arquitectura, metodología, seguridad, calidad y condiciones de entrega

- **Metodología:** enfoque híbrido, con línea base predictiva y ejecución con Scrum (§1.8, §1.9).
- **Herramientas (T56, T60):** Figma, VS Code, Git/GitHub con repositorio privado y acceso por roles, servidor de pruebas separado de producción con restauración comprobable, dominio, hosting y conexión cifrada.
- **Tecnología:** el informe **no nombra** Laravel, React, PostgreSQL, Docker, SaaS, multiempresa, IA ni ML.
- **Riesgos con impacto en el software (§7.1 y §7.2, imágenes):**
  - Vulnerabilidades (alto): autenticación, roles, **cifrado** y pruebas.
  - Fallas en los filtros automáticos (alto): pruebas con distintos perfiles.
  - Errores de integración (alto).
  - Conectividad (aceptar): guardado temporal «si la funcionalidad está disponible».
  - Ataques externos (alto): respaldos, monitoreo de accesos y recuperación.

### 2.10 Consignas y rúbricas del curso

En el repositorio **no hay** consignas, rúbricas ni observaciones docentes del curso Dirección de Proyectos. Se buscaron «Dirección de Proyectos», «48315», «Montero», «rúbrica», «PM4R», «PMBOK», «El Castor» y «minera». La única rúbrica encontrada (`docs/architecture-cypress-reports/requisitos/MATRIZ_RUBRICA.md`) es de otra práctica. **La conformidad con las consignas del curso queda pendiente de verificar.**

---

## 3. Funcionalidades reutilizables (lo que tenemos hoy)

**Ninguna funcionalidad está «implementada y verificada» para El Castor**, porque en esta auditoría no se ejecutó nada. Las clasificaciones son las de la matriz:

| Estado | Significado |
|---|---|
| IMPLEMENTADO-NO-VERIFICADO | Hay código y pruebas automatizadas en el repositorio, pero su ejecución actual no se comprobó |
| PARCIAL | Cubre parte del compromiso |
| AUSENTE | No existe |
| PROPUESTA-DOCUMENTAL | Solo está documentado |
| EXCEDE-ALCANCE | El repositorio hace más de lo que el informe compromete |
| CONFLICTO | Choca con otra parte del informe o con un contrato del repositorio |
| AMBIGUO / NO VERIFICADO | El informe no define el compromiso, o no se pudo comprobar desde el repositorio |
| FUERA-DEL-SOFTWARE | Compromiso de gestión, que se verifica con documentos |

**Cómo leer los ID de la matriz.** Separan lo exigido de lo recomendado:

- R-xx, OBJ-x, ALC-xx y ENT-xx son **compromisos explícitos del informe**.
- ENC-xx son **requisitos de este encargo** que el informe no contiene: entorno independiente, terminología, datos mineros y situación del ML.
- REC-xx son **recomendaciones del auditor**.

En total hay 23 filas P0, 23 P1, 11 P2 y 5 P3.

### 3.1 Correspondencia entre los requisitos del informe y los módulos existentes (sin renumerar RF-01 a RF-27)

| Informe El Castor | Módulo o RF existente en el repositorio | Reutilización |
|---|---|---|
| R-05 a R-07 (vacantes) | RF-05 a RF-07: `VacancyService`, `VacancyValidator`, `PublicVacancyController`, `jobs/*`, `vacancies/*` | Alta, con ajustes (área, fecha obligatoria y criterios estructurados) |
| R-06 (cierre) | RF-25: `VacancyClosureService`, que exige decisión final | Baja: falta el cierre sin selección (A-30 lo dejó sin implementar) |
| R-08, R-10, R-11 (acceso y seguridad) | Fortify (login, 2FA, passkeys y *rate limit*), 9 Policies, `EnsureUserHasRole`, scope de organización, `AuditLogger` y el trigger `audit_logs_append_only` | Alta |
| R-09 (roles) | `UserRole` con 5 roles, sin administrador | Hay que rediseñarlo (§9, D-02) |
| R-12 a R-14 (cuenta, perfil y CV) | RF-08 y RF-09: `CreateNewUser`, `CandidateProfileService`, `CandidateCvRequest` (PDF de hasta 5 MB) | Alta |
| R-15 y R-16 (adjuntos y descarga) | `CandidateDocumentPolicy::download` y `CandidateDocumentDownloadController`, solo para el CV | Media: hay que ampliarlos |
| R-17 (avisos) | RF-11 y RF-15: `ApplicationReceivedNotification` y `ApplicationStageChangedNotification`, por base de datos y correo | Alta, con cambio de textos y eventos |
| R-18 y R-19 (filtro y revisión) | **Sin equivalente.** RF-13 (preselección manual) está cerca, pero no clasifica | Implementación nueva |
| R-20 (evaluación inicial) | RF-16, RF-19 y RF-20: criterios con peso, mínimo y máximo, `ScoreSheetValidator` y `AssessmentResultRecorder` | Media: hay que cambiar el actor y el orden |
| R-21 (preselección final) | RF-13 y RF-14: `ApplicationStageService` e historial de etapas | Media: hay que cambiar la semántica |
| R-22 (reportes) | RF-28 candidato: `RecruitmentReportService` y `/reportes`, solo agregados | Media: faltan la exportación y el corte por postulante |
| Trazabilidad (objetivo 5) | `application_stage_histories`, `job_request_status_histories` y `audit_logs` | Alta |
| Multiempresa | `organization_id`, scope global y `tests/Feature/Tenancy` | Se conserva (REC-01), aunque el informe sea de una sola empresa |
| Fuera del alcance de El Castor | RF-01 a RF-04 (requerimientos), RF-17 a RF-19 (convocatoria y entrevistas), RF-21 y RF-22 (ranking y comparación), RF-23 y RF-24 (decisión y selección), RF-25 y RF-26 (cierre con selección y resultado), RF-29 (ML-01), evidencias F37 y ML-02 | Desactivarlos u ocultarlos sin borrar código (§9, D-03) |

### 3.2 Activos técnicos verificados por lectura (sin ejecutar)

- **Calidad de base:** capas Controller → Form Request → Policy → Service → Model. PostgreSQL con 28 tablas, claves foráneas, CHECK y auditoría de solo inserción.
- **Pruebas presentes (conteo estático, sin ejecutar):** 501 métodos PHPUnit, 30 specs de Cypress con 166 casos `it(`, 21 archivos Vitest y 18 archivos `pytest` del servicio ML.
- **CI:** `.github/workflows/tests.yml` ejecuta build, `tsc` y PHPUnit. No se pudo consultar el estado de GitHub Actions del repositorio minero porque `gh` no está instalado.
- **Banderas:** ML-01 está desactivado por omisión (`config/ml.php:20`) y las evidencias y ML-02 también (`config/experimental.php:13`).

### 3.3 ML-01 y ML-02 frente al informe

- **El informe no exige ML, IA ni modelos entrenados.** No aparecen esas palabras en el documento.
- **ML-01 (RF-29).** Es una regresión logística sobre datos sintéticos que estima el riesgo de demora del **proceso**. El artefacto entrenado no está versionado (`ml-service/artifacts` está vacío) y el servicio corre aparte en el puerto 8008. No clasifica postulantes, así que no sirve para R-18.
- **ML-02.** Es una búsqueda léxica BM25 sin entrenamiento (`app/Services/Ml02/Bm25Retriever.php`), detrás de `EXPERIMENTAL_EVIDENCIAS`, con un Recall@3 de 0 en `test`. Tampoco sirve para R-18.
- **Ranking por reglas (RF-21).** Ordena puntajes ponderados que ya registró una persona. No filtra requisitos mínimos.
- **R-18 pide un filtro por reglas deterministas** (criterios mínimos de la vacante frente a los datos del postulante) y una etiqueta apto/no apto verificable al 100 % con casos acordados. **Recomendación:** dejar ML-01 y ML-02 apagados y fuera de la demostración de El Castor, y no citarlos como cumplimiento.

---

## 4. Brechas y bloqueadores de entrega

Detalle completo en la matriz CSV, con 62 filas y prioridades P0 (bloquea la entrega), P1 (necesario para cumplir), P2 (recomendado) y P3 (opcional).

### 4.1 Bloqueadores (P0)

| ID | Bloqueador | Evidencia principal |
|---|---|---|
| R-18 / R-19 | Sin criterios mínimos, clasificación apto/no apto ni revisión manual trazable | Búsqueda sin resultados en `app/`. Ranking, ML-01 y ML-02 no lo cubren |
| R-09 / ALC-02 / OBJ-6 | Sin rol administrador ni administración de usuarios y roles. Los roles no coinciden | `app/Enums/UserRole.php`; CHECK `users_role_valid` (migración `…_000002:18`). No hay rutas de usuarios |
| R-20 / R-21 / ALC-01 | Orden y actor de la evaluación inicial y de la preselección invertidos | `AssessmentScheduler.php:28, 138`; `ApplicationStatus` |
| ALC-03 | Módulos fuera de alcance activos (decisión final, selección, entrevistas, requerimientos) | `routes/web.php` (RF-01 a RF-04 y RF-16 a RF-25) |
| R-06 | No hay cierre de convocatoria sin decisión final | `VacancyClosureService.php:44-46` |
| R-05 | Fecha límite opcional, área fuera de la vacante, requisitos en texto libre y vacante atada a un requerimiento aprobado | `VacancyFormRequest.php:39`; `VacancyService.php:38` |
| R-15 | Solo se admite el CV, sin adjuntos asociados a la postulación | `DocumentType.php:7`; CHECK `candidate_documents_type_valid` |
| R-22 | Reportes sin exportación ni corte por postulante | `RecruitmentReportService` |
| R-10 | Las Policies existen, pero hay que revalidarlas con los nuevos roles | `app/Policies/*`; `tests/Feature/Tenancy` |
| R-23 / ENT-01 | Sin plan, ejecución ni evidencia de pruebas trazadas a R-xx, ni informe de incidencias de El Castor | `docs/defects.md` y `docs/tdd-evidence.md` son de Andino |
| R-29 | Sin manual de usuario ni manual técnico de El Castor | — |
| R-25 | Sin despliegue, respaldo ni humo (bloqueador si la entrega exige publicación, §9 D-01) | `docs/docker.md:192` |
| ENC-01 | Entorno Docker no independiente de Andino | `docker-compose.yml:1, 8, 40, 65, 79, 97`; `docker/postgres/init/*.sql` |
| ENC-02 / ENC-03 | Marca, textos, vídeo y datos demo del colegio | `welcome.tsx:170`, `auth-simple-layout.tsx:77`, `hero-folder-video.tsx:14-15`, `DemoSeeder.php:52`, `DemoJobOffersSeeder`, `EvaluationType.php:12` |
| REC-04 | Sin línea base de ejecución en este clon | No hay `.env`, `vendor/`, `node_modules/` ni `public/build/` |

### 4.2 Brechas P1 relevantes

- **R-03:** no se prueba en 360 px ni en 1366 px. Cypress usa 390 × 844, 768 × 900 y 1280 × 800.
- **R-07:** no hay filtro por área.
- **R-08:** el umbral no está aprobado. Además, es una limitación de 5 intentos por minuto, no un bloqueo de cuenta.
- **R-11:** no hay cifrado en reposo; `SESSION_ENCRYPT=false`; `MAIL_MAILER=log` deja los correos en el registro.
- **R-12 y R-14:** hay que confirmar los campos y el límite de 5 MB.
- **R-16:** solo cubre el CV.
- **R-17:** cambian los eventos y hay que decidir el canal de correo.
- **R-24:** no hay medición de rendimiento.
- **R-26:** el material de capacitación es de Andino.
- **R-01:** no hay diccionario de datos y el PDM es anterior a las tablas de evidencias.
- **ENT-02, ENT-03 y ENT-06:** versión etiquetada, restauración comprobada y DoD, respectivamente.
- **OBJ-5 y OBJ-7:** trazar los eventos nuevos y definir «vacantes cubiertas».
- **REC-01 a REC-03:** multiempresa, correspondencia R ↔ RF e instrucciones del proyecto.

### 4.3 Afirmaciones sin evidencia que no deben trasladarse al informe ni a la presentación

- Que el producto está «probado» o «verificado»: las cifras de `PROGRESS.md` son de Andino y de otras máquinas.
- Que «cumple la normativa de protección de datos»: no hay análisis normativo (ALC-06).
- Que el aplicativo «está publicado en producción», que la capacitación ocurrió el 12/11 o que el soporte se dio entre el 12 y el 21/11: no hay evidencia en el repositorio (R-25 y R-27 a R-31).
- Que ML-01 o ML-02 implementan la clasificación de candidatos.

---

## 5. Recursos y diagramas aprovechables

| Recurso (ruta) | Formato editable | Qué representa | ¿Coincide con el código actual? | Reutilización | Dónde incorporarlo (propuesta) |
|---|---|---|---|---|---|
| `docs/v1.1/powerdesigner/models/saas-recruitment-v1.1-oom.oom` + `exports/*.png\|svg` | PowerDesigner OOM 16.6 | 19 diagramas UML de F22: CL-01, UC-01, PK-01, CO-01, DE-01, SEQ-01 a 08, AC-01, AC-02, ST-01 a 04 | Sí para v1.1 (sept. 2026). No incluye reportes RF-28, filtros públicos, evidencias ni la adaptación minera | CO-01, PK-01 y DE-01 casi directos (renombrar). UC-01, AC-01 y ST-03 requieren adaptación (3 roles y estados nuevos). SEQ-01 (registrar postulación) es útil para el paso 3 | Nuevo anexo C «Arquitectura del aplicativo»; §2.1.3 (flujo); EDT 2.1 y 3.x |
| `docs/v1.1/powerdesigner/models/saas-recruitment-v1.1-pdm.pdm` + PDM-01 y PDM-02 | PowerDesigner PDM | Esquema físico de 27 tablas (ingeniería inversa de F23) | Parcial: el esquema actual crea 28 tablas (se añadieron `evidence_items` y `evidence_events` el 10/11). Faltarán las tablas nuevas de El Castor | Regenerar por ingeniería inversa tras la Fase 3 | Anexo del modelo de datos que respalda R-01 (EDT 2.1) |
| `docs/v1.1/uml/puml/*.puml` (19) | PlantUML (texto) | Fuentes de F22 de los mismos diagramas | Igual que el OOM | Es la vía más barata para adaptar actores y estados | Igual que el OOM |
| `docs/metologia/diagramas/fuentes/01_ARQUITECTURA_GENERAL_SAAS.drawio`, `02_DESPLIEGUE_DOCKER.drawio`, `06_MAPA_MODULOS_SAAS.drawio` | draw.io | Arquitectura, despliegue Docker y mapa de módulos | Sí al 03/11/2026, salvo nombres y puertos de Andino. Las exportaciones PNG/SVG de `exportados/` son auxiliares, no nativas | Adaptar nombres, puertos y módulos fuera de alcance | Anexo C; T60 (§6.5, recursos tecnológicos) |
| `…/04_PROCESO_RECLUTAMIENTO_TO_BE.drawio`, `05_CASOS_DE_USO_GENERAL.drawio` | draw.io | Proceso TO-BE y 20 CU del colegio | No: son de Andino | Plantilla. Rehacer con el flujo de T18 y 3 roles | §2.1.3 y §8.3 (el antes y después del informe) |
| `…/03_PROCESO_RECLUTAMIENTO_AS-IS.drawio` | draw.io | AS-IS del colegio (pendiente de validación) | No aplica a El Castor | No reutilizar el contenido | — |
| `…/11_ESTRATEGIA_PRUEBAS_CALIDAD.drawio`, `15_REQUISITO_A_EVIDENCIA.drawio`, `16_FLUJO_GIT_DESARROLLO.drawio` | draw.io | Estrategia QA, cadena requisito → evidencia y flujo Git | Genéricos y vigentes | Reutilizables con ajustes de IDs (R-xx) | EDT 4.1 y 4.2 (informe de pruebas); §1.8.4 (DoD) |
| `…/07_*`, `08_*`, `09_*`, `12_*`, `13_*`, `14_*` | draw.io | Metodología IA, AI-DLC, trazabilidad académica, Sonar, artículos y variables | Propios de los cursos de Andino | No aplican | — |
| `docs/architecture-cypress-reports/arquitectura/diagramas/17_MODULO_REPORTES_COMPONENTES.drawio` | draw.io + PNG + SVG | Componentes de `/reportes` | Sí | Actualizarlo tras añadir la exportación (R-22) | EDT 3.3.3 |
| `docs/academico/powerdesigner/models/F29_BPM_Academico.bpm`, `F29_UML_Academico.oom` + `exports/` (F3 BPMN AS-IS, F5 BPMN TO-BE, F8 CU, ARQ-01) | PowerDesigner BPM/OOM | Procesos y CU académicos de Andino | No | Solo como plantilla de notación | — |
| `docs/rf-implementation-matrix.md`, `docs/final-report/traceability-master.md` | Markdown | RF ↔ código ↔ pruebas (Andino) | Sí, para RF-01 a RF-27 | Base para la correspondencia R-xx ↔ RF (REC-02) | Anexo de trazabilidad de T28 |
| `docs/metologia/entregables-finales/MATRIZ_*.xlsx` | Excel | Matrices de requisitos, trazabilidad y cumplimiento (Andino) | Contenido de Andino | Reutilizar la estructura de columnas | Anexo de trazabilidad |
| `docs/testing/cypress-e2e.md`, `docs/manual-smoke-test.md`, `docs/entrega-final/RESPONSIVE_QA.md` | Markdown | Guía E2E, humo manual y QA responsive | Vigentes para el código; contenido de Andino | Base del informe de pruebas y del humo de R-25 | EDT 4.1, 5.1.3 |
| `docs/docker.md` | Markdown | Entorno, Docker, HTTPS tras Caddy y limitaciones | Sí, salvo los nombres de Andino | Base del manual técnico (R-29) | EDT 5.3.1 |
| `docs/defects.md`, `docs/tdd-evidence.md`, `docs/assumptions.md` | Markdown | Defectos, evidencia TDD y decisiones (Andino) | Históricos | Reutilizar el formato, no el contenido | EDT 4.2 (informe de incidencias) |
| `docs/entrega-final/guion-demo.md`, `docs/demo-users.md` | Markdown | Guion de demostración y usuarios ficticios | Andino | Plantilla para R-26 | EDT 5.2.1 |

Las incorporaciones al informe son **propuestas**. No se editó el DOCX ni se copiaron anexos.

---

## 6. Correcciones propuestas para el informe (no aplicadas)

Ninguna modifica requisitos para acomodarlos al software. Las que afectan al alcance requieren una decisión del Product Owner o del patrocinador (§1.5, función 3).

| N.º | Ubicación | Hallazgo | Propuesta |
|---|---|---|---|
| C-01 | Índice («CONTENIDO») | Desactualizado. El 6.8 figura como «1 Tablero ágil Kanban». Los capítulos 7 y 8 no tienen página y sus títulos no coinciden con el cuerpo: 7.1 «Identificación de riesgos» frente a «Matriz de identificación de riesgos»; 7.3 «Monitoreo y control» frente a «Seguimiento y control»; 8 «Adaptaciones y mejora» frente a «Adaptaciones del proyecto»; 8.1 y 8.2 con otros nombres | Actualizar el campo del índice tras las correcciones de estilo |
| C-02 | §8.1, §8.2 y §8.3 | Las URL de Google Sheets usan el estilo «Título 1»: aparecen como capítulos en el panel de navegación y en el índice | Aplicarles el estilo de párrafo normal o de hipervínculo |
| C-03 | Figuras | Hay una Figura 1 (EDT) y luego las Figuras 3 y 4 (Gantt): falta la Figura 2. Las imágenes de §7.1 a §8.3 y los anexos no tienen número, título ni fuente. Las tablas no están numeradas | Renumerar las figuras y añadir pies con fuente; valorar la numeración de tablas |
| C-04 | §7.1 | Repite literalmente el texto de estrategias de §7.2 | Sustituirlo por la descripción de la matriz de identificación |
| C-05 | Cap. 9 frente a §7.1 y T6 | El cap. 9 dice «doce riesgos: diez amenazas y dos oportunidades», pero la matriz de §7.1 tiene 12 amenazas y ninguna oportunidad. El acta (T6) lista 3 riesgos positivos que no están en el registro | Conciliar las cifras y el registro |
| C-06 | R-18 y T4, literal D, frente al cap. 9 y T55 (situación 2) | «Clasificación automática apto/no apto» puede leerse como descarte automático. El cap. 9 exige no desplazar la decisión humana | Precisar: «el sistema propone la clasificación; RR. HH. la confirma o corrige (R-19); ninguna postulación se descarta automáticamente» |
| C-07 | §2.1.2 frente a §1.1.1 | Las notificaciones son «dentro del aplicativo», pero se citan proveedores de correo, sin partida presupuestaria | Declarar si el correo está dentro o fuera del alcance |
| C-08 | Objetivo 7 (T3, T62) frente al alcance | «Vacantes cubiertas» se mide después de la contratación, que está fuera del alcance | Redefinirlo (por ejemplo, «vacantes con preselección completada») |
| C-09 | R-08, R-14, R-15 y R-18 | Los umbrales, el límite de tamaño, la lista de formatos y el conjunto de casos «aprobados» no se fijan en el documento, aunque el texto previo a T28 exige que no queden indefinidos | Añadir un anexo con los valores aprobados y su fecha |
| C-10 | T60 y la ausencia de anexo técnico | El informe no describe la arquitectura real (Laravel 13, React 19, PostgreSQL 17, Redis 7, Docker). Dice que «el motor se define al aprobar la arquitectura» | Añadir el anexo C de arquitectura (CO-01, DE-01, PDM) y una decisión registrada del motor |
| C-11 | I10 (Cloudflare) y 5-HOS | Cloudflare aporta DNS, TLS y túneles, pero no ejecuta PHP, PostgreSQL ni Redis por sí mismo: hace falta un servidor (¿el 5-SRV o un VPS?) | Verificar la compatibilidad y aclarar el servicio |
| C-12 | T39, T63-T73 y §4.2 | Son proyecciones y simulaciones; las fechas ya vencieron | En la versión final, sustituirlas por datos reales o mantener la etiqueta de proyección, sin presentar ejecución no acreditada |
| C-13 | Metadatos del DOCX | El título interno es «Informe integrado Semana 12» (el archivo es S14) y el idioma es `en-US` | Actualizar las propiedades del documento |
| C-14 | Alcance frente al producto real (si el equipo decide conservar entrevistas, ranking o decisión final) | El producto tendría funciones posteriores a la preselección, excluidas del alcance | Tramitar una solicitud de cambio (§1.5, función 3) o desactivarlas. No reinterpretar el alcance en silencio |

---

## 7. Plan por fases

Cada tarea tiene alcance, módulos y una condición verificable de cierre. **I** = indispensable para entregar; **O** = opcional o mejora. Tamaño relativo: S (pequeño), M (medio) o L (grande).

### Fase 0 · Decisiones previas (bloquea las Fases 2 y 3, no la 1)

| Tarea | Alcance | Cierre verificable | I/O |
|---|---|---|---|
| T0.1 | Resolver D-01 a D-08 (§9) y registrarlas como decisiones (por ejemplo, en un `assumptions` de El Castor) | Documento de decisiones con fecha, responsable y opción elegida | I |
| T0.2 | Fijar los valores pendientes: umbral de acceso, tamaño del CV, formatos y tamaños de adjuntos, criterios mínimos de filtrado y conjunto de casos apto/no apto con resultados esperados (R-08, R-14, R-15, R-18) | Anexo de valores aprobado; casos en formato tabla (entrada → resultado esperado) | I |

### Fase 1 · Preparación del entorno independiente

| Tarea | Alcance | Módulos | Cierre verificable | Tamaño | I/O |
|---|---|---|---|---|---|
| T1.1 | Aislar de Andino: `name:` de Compose, nombre de imagen, bases (`*_testing`, `*_e2e`), puertos por defecto, `CACHE_PREFIX` y `REDIS_PREFIX`, `APP_NAME` (que define la cookie de sesión) | `docker-compose.yml`, `docker/postgres/init/*.sql`, `.env.example`, `.env.e2e.example`, `docs/docker.md` | `docker compose config` sin nombres `reclutamiento*`; `docker volume ls` sin colisiones; si Andino existe en el equipo, ambos levantan a la vez | S | I |
| T1.2 | Línea base **antes de modificar**: crear `.env` local sin versionarlo, levantar, migrar y sembrar **en el entorno nuevo** y ejecutar PHPUnit, `tsc`, build y Vitest | Entorno | Resultados reales registrados con fecha y commit. Los fallos quedan anotados, no ocultos | S | I |
| T1.3 | Línea base de Cypress en el entorno E2E aislado | `cypress/`, `app-e2e` | Informe de specs aprobadas y fallidas | S | I |
| T1.4 | Adaptar las instrucciones del proyecto a El Castor (curso, equipo, contratos aplicables y rama base, porque no existe `develop`) con autorización del equipo | `CLAUDE.md`, `AGENTS.md`, `README.md`, `.claude/skills/*` | Instrucciones aprobadas por el equipo | M | I |
| T1.5 | Verificar en GitHub el CI del repositorio minero y su visibilidad privada (T60) | GitHub | Captura o enlace del último *run* y de la configuración de visibilidad | S | O |

### Fase 2 · Adaptación funcional obligatoria (depende de T0.1 y T1.2)

| Tarea | Alcance | Módulos | Cierre verificable | Tamaño | I/O |
|---|---|---|---|---|---|
| T2.1 | Modelo de roles del informe: añadir `administrador`; asignar a RR. HH. lo que hoy hacen los roles extra según D-02; ocultar o desactivar los roles fuera de alcance | `UserRole`, nueva migración del CHECK, `User`, Policies, `HandleInertiaRequests` (menú), seeders | Pruebas Feature con matriz rol × acción (permitidos y denegados) y cross-tenant en verde | M | I |
| T2.2 | Administración de usuarios internos: alta, rol, desactivación, sin datos reales y con auditoría (R-09) | Controlador, Form Request, Policy, `pages/admin/*`, `AuditAction` | RED → GREEN; un administrador de otra organización recibe 403 o 404 | M | I |
| T2.3 | Vacante (R-05, R-06): fecha límite obligatoria, área en la vacante, alta directa por RR. HH. si D-05 lo decide, cierre de recepción sin decisión final y reglas de edición tras publicar | `VacancyFormRequest`, `VacancyService`, `VacancyValidator`, `VacancyClosureService`, `VacancyClosureType`, migración, `vacancy-form.tsx`, `vacancies/show.tsx` | Pruebas: sin fecha → 422; cerrar → postular rechazado; publicación visible en `/empleos` al momento | M | I |
| T2.4 | Máquina de estados de El Castor: Postulado → (resultado del filtro) → En evaluación inicial → Preseleccionado / No preseleccionado; desactivar las etapas posteriores según D-03 sin borrar código | `ApplicationStatus`, `ApplicationStageService`, `AssessmentScheduler`, `AssessmentResultRecorder`, `applications/*`, notificaciones | Pruebas de transiciones válidas e inválidas; historial con fecha y responsable | L | I |
| T2.5 | Terminología y marca: El Castor, sector minero; retirar el colegio de la portada, el acceso, los *placeholders*, el vídeo y `EvaluationType::ModelClass` | `welcome.tsx`, `auth-simple-layout.tsx`, `hero-folder-video.tsx`, `public/media/*`, `job-request-fields.tsx`, `jobs-filters.tsx`, `EvaluationType`, `README.md` | Búsqueda de «andino\|colegio\|docente\|clase modelo» sin resultados en el código de producción (las pruebas se adaptan) | M | I |
| T2.6 | Datos demo ficticios: «El Castor (Demo)» y una segunda organización minera ficticia para pruebas cross-tenant, cargos mineros ficticios y personas ficticias; sin empresas reales (no usar Volcan) | `DemoSeeder`, `DemoJobOffersSeeder`, factories, `docs/demo-users.md` | `migrate:fresh --seed` en el entorno nuevo; prueba de seeders en verde; revisión de que no hay PII real | M | I |
| T2.7 | ML-01 y ML-02 apagados y fuera de la demo; documentar que R-18 se resuelve por reglas | `.env.example`, la demo y la documentación | Con las banderas en `false`, las rutas experimentales responden 404 y no se muestran tarjetas de ML | S | I |

### Fase 3 · Funcionalidades faltantes (depende de la Fase 2)

| Tarea | Alcance | Módulos | Cierre verificable | Tamaño | I/O |
|---|---|---|---|---|---|
| T3.1 | Criterios mínimos estructurados por vacante (R-18, configuración), solo con los campos aprobados en T0.2 | Migración, modelo, `VacancyFormRequest`, `vacancy-form.tsx` | Validación de criterios; criterios visibles en la vacante | M | I |
| T3.2 | Servicio determinista de clasificación apto / no apto / incompleto, con explicación por criterio y versión de la regla; **no cambia estados ni descarta** | `app/Services/Screening/*` (nuevo), `ApplicationService`, `applications/index` y `show` | Prueba unitaria con el conjunto de T0.2: el 100 % coincide (R-18) | M | I |
| T3.3 | Revisión manual de solo inserción: resultado previo, nuevo, responsable y justificación obligatoria (R-19) | Migración, servicio, Policy, `AuditLogger`, UI | Pruebas: sin justificación → 422; el historial conserva el valor previo; otro rol u otra organización → 403 | M | I |
| T3.4 | Evaluación inicial por RR. HH. (puntajes y observaciones) y lista de preselección por vacante (R-20, R-21) | `AssessmentResultRecorder`, `ScoreSheetValidator`, Policies, vista de la lista | La lista coincide con las decisiones registradas; puntajes fuera de rango → 422 | M | I |
| T3.5 | Adjuntos de sustento con tipos, formatos y tamaños aprobados, asociación con la postulación y descarga restringida (R-15, R-16) | `DocumentType`, migración (CHECK y tabla de asociación), `CandidateProfileService`, `ApplicationService`, `CandidateDocumentPolicy`, UI | Pruebas: el adjunto pertenece a la postulación correcta; formato o tamaño inválido rechazado; descarga íntegra (mismo hash); un ajeno recibe 403 | M | I |
| T3.6 | Reportes y exportación por vacante, postulante, estado y periodo; indicador de días hábiles (R-22, objetivos 4 y 7). CSV sin dependencia nueva; XLSX o PDF solo con autorización | `RecruitmentReportService`, controlador, Policy, `reports/index.tsx` | Prueba de conciliación: totales y filas exportadas = registros de prueba por filtro | M | I |
| T3.7 | Seguridad R-11 y R-08: umbral aprobado, cifrado en reposo de los datos definidos como sensibles, *mailer* que no escriba PII en el registro y sesión cifrada si se decide | `CandidateProfile` (casts), `config/filesystems.php`, `.env.example`, `FortifyServiceProvider` | Prueba: la columna cruda en BD no está en texto plano; búsqueda de correos y nombres en `storage/logs` tras E2E sin resultados | M | I |
| T3.8 | Avisos de El Castor: eventos nuevos y aviso a RR. HH. de nuevas postulaciones si se decide (R-17) | `app/Notifications/*` | Prueba: un aviso por evento y destinatario, sin datos de terceros | S | I (eventos) / O (aviso a RR. HH.) |
| T3.9 | Guardado temporal del registro si se cae la conexión (riesgo 11, §7.2, condicional) | Perfil del postulante | — | M | O |

### Fase 4 · Validación de seguridad, calidad y aceptación

| Tarea | Alcance | Cierre verificable | I/O |
|---|---|---|---|
| T4.1 | Plan de pruebas de El Castor: matriz R-xx → caso → prueba automática o manual. RED antes de implementar cada regla nueva | Matriz completa; cada R de software tiene al menos un caso | I |
| T4.2 | Regresión completa: PHPUnit, Vitest, `tsc`, build y Cypress, más una spec E2E del flujo minero completo de T18 | Todo en verde, o fallos registrados en el informe de incidencias | I |
| T4.3 | Seguridad y privacidad: matriz de roles, cross-tenant, URL directas, descarga de documentos, fuerza bruta y PII en los registros (R-10, R-11, R-23) | El 100 % de los casos ejecutados, con evidencia y referencia a R-xx | I |
| T4.4 | Responsive en 360, 768 y 1366 px en los cinco flujos (R-03) | Spec de Cypress sin desbordes horizontales | I |
| T4.5 | Rendimiento: definir la carga y medir las consultas principales en menos de 5 s (R-24) | Script reproducible y percentiles documentados | I |
| T4.6 | Informe de incidencias con severidad, corrección, revisión por otro integrante y regresión (EDT 4.2) | Registro de incidencias de El Castor cerrado | I |
| T4.7 | Usabilidad y aceptación: tareas en menos de 5 min y validación por el usuario clave o su representante académico, declarado como tal (R-04, T29) | Acta con fecha real; sin afirmar participación real de RR. HH. si no la hubo | I |

### Fase 5 · Documentación, demostración y entrega

| Tarea | Alcance | Cierre verificable | I/O |
|---|---|---|---|
| T5.1 | Trazabilidad R-01 a R-32 ↔ RF ↔ código ↔ pruebas ↔ evidencia (REC-02), sin renumerar RF-01 a RF-27 | Documento en `docs/DireccionProyectos/` | I |
| T5.2 | Diagramas derivados del código final: casos de uso con 3 roles, flujo TO-BE, estados de la postulación, componentes, despliegue y PDM regenerado; diccionario de datos (R-01) | Diagramas editables y exportados; el diccionario cubre el 100 % de las tablas de dominio | I (CU, flujo, PDM y diccionario) / O (resto) |
| T5.3 | Manual de usuario (postulante, RR. HH. y administrador) y manual técnico (instalación, configuración, respaldo y restauración) (R-29) | Manuales revisados por un integrante distinto | I |
| T5.4 | Publicación según D-01: si hay hosting, imagen o stack de producción (`APP_DEBUG=false`, servidor web, usuario no root, `E2E_ENABLED=false`), HTTPS, respaldo y restauración probados, y humo (R-25) | Checklist de humo con fecha real; restauración comprobada | I si D-01 exige publicación; si no, O |
| T5.5 | Material de capacitación, ejercicios y guion de demo con datos ficticios mineros (R-26) | Material cubre vacantes, postulaciones, evaluación y reportes | I |
| T5.6 | Aplicar en el DOCX las correcciones de §6 que el equipo apruebe (tarea separada, fuera de esta auditoría) | Nueva versión del informe con control de cambios | I (C-06, C-09, C-10, C-12, C-14) / O (resto) |
| T5.7 | Versión de entrega identificada; tag solo con autorización explícita (T29, paquete 5.1) | Commit o tag de entrega acordado | I (identificación) |

**Ruta crítica:** T0.1 y T0.2 → T2.1, T2.4 → T3.1 a T3.4 → T4.1 a T4.3 → T5.1, T5.3. La Fase 1 puede empezar ya, en paralelo con la Fase 0.

---

## 8. Lista de comprobación para la entrega

- [ ] El DOCX sigue intacto (SHA-256 igual al de §10) o su nueva versión está aprobada por el equipo.
- [ ] El entorno Docker es independiente: nombres, volúmenes, puertos y bases propios, verificados con `docker compose config` y `docker volume ls`.
- [ ] Hay una línea base de pruebas antes de los cambios y una regresión final con resultados reales (PHPUnit, Vitest, `tsc`, build y Cypress).
- [ ] Hay tres roles operativos (administrador, RR. HH. y postulante) y una matriz rol × acción probada, incluido el cross-tenant.
- [ ] El flujo de T18 se recorre de punta a punta en E2E: publicar → consultar → registrarse, postular y adjuntar → clasificar → evaluar → preseleccionar → reportar y exportar.
- [ ] La clasificación apto/no apto coincide al 100 % con el conjunto aprobado, y ninguna postulación cambia de estado de forma automática.
- [ ] La revisión manual conserva el resultado previo, el responsable y la justificación.
- [ ] El cierre impide nuevas postulaciones, y la vacante exige cargo, área, requisitos y fecha límite.
- [ ] El CV y los adjuntos cumplen los formatos y tamaños aprobados, con descarga restringida.
- [ ] Las exportaciones de reportes concilian con los registros fuente.
- [ ] Los umbrales están aprobados y documentados (intentos, tamaños y formatos).
- [ ] No hay PII en los registros; los datos sensibles están protegidos en reposo y el transporte es HTTPS si se publica.
- [ ] El responsive está verificado en 360, 768 y 1366 px; el rendimiento, por debajo de 5 s con la carga aprobada.
- [ ] No queda texto, imagen ni dato del colegio en la interfaz, los seeders ni el README, y los datos demo son ficticios y mineros.
- [ ] ML-01 y ML-02 están apagados y ausentes de la demo y del informe como cumplimiento.
- [ ] Los módulos fuera de alcance están desactivados u ocultos, o bien hay un cambio de alcance aprobado.
- [ ] Existen el informe de pruebas, el informe de incidencias, los manuales, el material de capacitación, la trazabilidad R ↔ RF, los diagramas y el diccionario.
- [ ] Hay evidencia real (no proyectada) de publicación, capacitación y soporte, o bien una declaración explícita de lo que no se realizó.
- [ ] Ningún secreto está versionado; no hubo *push*, *merge*, *tag* ni *release* sin autorización.

---

## 9. Dudas que requieren decisión humana

| ID | Decisión | Por qué no puede resolverse técnicamente | Recomendación del auditor |
|---|---|---|---|
| D-01 | ¿Cuál es la fecha real de entrega y qué se entrega: una demo local o el aplicativo publicado con dominio y HTTPS (R-25, H6)? | Las fechas del informe vencieron o vencen el 30/11. Publicar implica costo, proveedor y credenciales | Si la entrega es inminente, una demo local reproducible y declarar R-25 como no ejecutado, con evidencia honesta |
| D-02 | ¿Se adoptan exactamente los tres roles del informe? ¿Qué pasa con solicitante, aprobador y evaluador? | Cambia permisos, datos y pruebas, y quizá el informe | Tres roles; RR. HH. asume la evaluación inicial; los otros roles quedan desactivados sin borrar código |
| D-03 | ¿Las funciones posteriores a la preselección (entrevistas, ranking, decisión final, selección y cierre con selección) se desactivan o se tramita un cambio de alcance? | Es alcance contractual del informe (T4, literal D) | Desactivarlas mediante configuración en la versión de El Castor |
| D-04 | ¿«No apto» es una etiqueta informativa con confirmación humana, o cambia el estado de forma automática? | Choca con el contrato 2 de `CLAUDE.md` y con el cap. 9 del informe | Etiqueta informativa; RR. HH. confirma o corrige (R-19) |
| D-05 | ¿RR. HH. crea vacantes directamente o se conserva el requerimiento previo de la jefatura? | Las jefaturas son usuarias indirectas (§1.1.1) y no tienen rol en el informe | Alta directa por RR. HH., conservando el campo área |
| D-06 | Valores aprobados: umbral de intentos o bloqueo, tamaño del CV, formatos y tamaños de adjuntos, campos de criterios mínimos, conjunto de casos apto/no apto y qué datos son «sensibles» para cifrarlos | El informe los deja para la etapa de requisitos y exige no dejarlos indefinidos | Proponer valores por defecto (5 intentos por minuto, PDF de hasta 5 MB, nivel educativo y años de experiencia) y aprobarlos por escrito |
| D-07 | ¿Reporte por postulante con datos personales? ¿Exportación en CSV o en XLSX/PDF (con dependencia nueva)? ¿Correo además del aviso interno? | Equilibrio entre privacidad, alcance y nuevas dependencias | CSV con datos mínimos; solo avisos internos; correo fuera del alcance |
| D-08 | ¿Las instrucciones y contratos de Andino (`CLAUDE.md`: F34E, G0, RF-01 a RF-27, flujo `develop`) rigen este repositorio? No existe una rama `develop` local | Es gobierno del repositorio | Conservar los contratos 2 y 4 a 8 y redefinir los de historia y fases para El Castor |

---

## 10. Límites de la auditoría y hashes del DOCX

**Integridad del DOCX:**

| Momento | SHA-256 de `El_Castor_Informe_Corregido_Verificado_S14.docx` (2 435 197 bytes) |
|---|---|
| Antes (inicio de la auditoría) | `cfa906c6c4ce06d0057226af590cfcd85a99623082488efe902db238557c7257` |
| Antes de escribir los entregables | `cfa906c6c4ce06d0057226af590cfcd85a99623082488efe902db238557c7257` |
| Después (tras crear los dos archivos) | `cfa906c6c4ce06d0057226af590cfcd85a99623082488efe902db238557c7257`: **idéntico, el DOCX permanece intacto** |

**Estado inicial de Git:**

- Rama `feature/adaptacion-mineria`, que sigue a `origin/feature/adaptacion-mineria`, en `41e33e7`, igual que `main` y `origin/main`.
- Único cambio local: el DOCX sin seguimiento. No había *stash* ni existe una rama `develop` local.
- Esta auditoría solo añade los dos archivos de `docs/DireccionProyectos/auditoria-adaptacion-mineria/`, también sin seguimiento. No se hizo *add*, *commit*, *push*, *checkout* ni borrado.

**Límites:**

1. **No se ejecutó nada del producto.** No hubo contenedores (Docker Desktop no estaba activo), migraciones, seeders ni suites. Todo lo «implementado» procede de lectura de código y conteo estático.
2. **Paginación no verificada.** Las citas son por sección, identificador y ordinal de tabla.
3. **Imágenes no revisadas en detalle.** El Gantt (Figuras 3 y 4) y las capturas de presupuesto (anexos A y B) se identificaron por su pie y no se transcribieron: son de gestión y no cambian los requisitos de software.
4. **Enlaces externos no consultados.** No se abrieron los enlaces de Canva, Google Drive ni Google Sheets del informe, ni GitHub Actions.
5. **Consignas del curso no localizadas.** La conformidad con ellas queda pendiente.
6. **No se leyeron secretos.** No existen `.env` ni `.env.e2e` en el clon. De `.env.example` solo se leyeron nombres de claves y valores no secretos (banderas, puertos y *drivers*), y no se transcribió ninguna contraseña de demo.
7. **Coexistencia con Andino no comprobada.** No se encontró el repositorio de Andino en `D:\Proyectos`, así que no se pudo comprobar en vivo una colisión de volúmenes. El riesgo se deduce de los nombres idénticos.

---

## 11. Cierre

**1. Qué tenemos hoy.**

- Un monolito Laravel + React multiempresa, bien estructurado.
- Código, con pruebas, para autenticación, Policies, vacantes, portal público, perfil y CV, postulación, historial de etapas, avisos internos, auditoría y reportes agregados.
- Módulos que exceden el alcance: requerimientos, entrevistas, ranking, decisión final, ML-01 y ML-02.
- Una identidad, unos datos y un entorno Docker que siguen siendo los del Colegio Andino.
- Ninguna ejecución verificada en este clon.

**2. Qué falta para cumplir el informe.**

- La clasificación apto/no apto con criterios mínimos y la revisión manual trazable (R-18, R-19).
- El rol administrador y la gestión de usuarios (R-09).
- Reordenar la evaluación inicial y la preselección para que las registre RR. HH. (R-20, R-21).
- Adjuntos (R-15), exportación y reporte por postulante (R-22), filtro por área (R-07), fecha límite obligatoria y cierre sin decisión final (R-05, R-06).
- Cifrado en reposo y registros sin PII (R-11), medición de rendimiento (R-24), responsive en 360 y 1366 px (R-03).
- Desactivar lo que está fuera del alcance.
- Entorno y datos mineros propios.
- Pruebas, incidencias, manuales, capacitación y, según D-01, la publicación (R-23, R-25, R-29, ENT-01).

**3. Qué debemos hacer primero.**

1. Tomar las decisiones D-01 a D-04 y D-06 (T0.1 y T0.2), porque condicionan el modelo de datos y los estados.
2. En paralelo, aislar el entorno Docker (T1.1) y obtener una línea base real de pruebas antes de tocar código (T1.2 y T1.3).
3. Después, los roles (T2.1) y la máquina de estados (T2.4), que son los cimientos de R-18 a R-21.

**4. Qué evidencias faltan para declarar el producto listo.**

- Resultados reales y fechados de PHPUnit, Vitest, `tsc`, build y Cypress sobre el código de El Castor.
- El conjunto de casos apto/no apto aprobado y su prueba al 100 %.
- La matriz de roles y las pruebas cross-tenant ejecutadas.
- La exportación conciliada.
- Mediciones de responsive (360/768/1366) y de rendimiento (menos de 5 s).
- Ausencia de PII en los registros y la protección en reposo comprobada.
- La trazabilidad R-01 a R-32 con evidencia.
- El informe de incidencias, los manuales, el material de capacitación y las actas de aceptación con fechas reales.
- Según D-01, el humo, el respaldo y la restauración en el entorno publicado.
