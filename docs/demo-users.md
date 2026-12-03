# Usuarios y escenarios de demostración

Todos los datos son **ficticios** (nombres, correos con dominios `.test`, teléfonos y CV de ejemplo). No corresponden a personas ni al personal real del Colegio Andino.

En una base demo recién migrada, carga `docker compose exec app php artisan db:seed --class=DemoSeeder --force`. Usa el nombre del proyecto de tu entorno si corresponde. Consulta la [guía de entrega](entrega-final/ENTREGA_INTEGRADA.md) para las ofertas adicionales y la carga opcional de evidencias.

**Contraseña de todos los usuarios demo:** `password` (solo para desarrollo/demostración).

## Organización «Colegio Andino de Huancayo (Demo)»

| Rol | Nombre | Correo |
|---|---|---|
| Área solicitante | Carmen Rojas (demo) | `solicitante@andino.test` |
| Recursos Humanos | Luis Paredes (demo) | `rrhh@andino.test` |
| Aprobador / Dirección | Rosa Huamán (demo) | `direccion@andino.test` |
| Evaluador | Jorge Salazar (demo) | `evaluador@andino.test` |
| Evaluador | Elena Quispe (demo) | `evaluador2@andino.test` |

### Administración de El Castor (Fase 2A)

| Rol | Nombre | Correo |
|---|---|---|
| Administrador | Administración El Castor (demo) | `admin@elcastor.test` |

- **Contraseña:** la misma contraseña demo, `password`. Es ficticia y solo sirve para desarrollo.
- **Origen:** la crea `CastorDemoAdminSeeder`, que `DatabaseSeeder` ejecuta después de `DemoSeeder`.
- **Organización:** desde el lote funcional, El Castor tiene su propia organización (`el-castor`, «El Castor»). El colegio conserva su nombre, sus cuentas y su historial.
  - En una base existente, el comando `php artisan castor:separar-el-castor --ejecutar` traslada los registros mineros que vivían en la organización escolar, sin tocar la auditoría.
  - Sin `--ejecutar`, el comando solo informa de lo que haría.
- **Base ya sembrada:** `docker compose exec app php artisan db:seed --class=CastorDemoAdminSeeder --force` añade solo esta cuenta.
- **Salvaguardas del seeder:**
  - se niega a ejecutarse fuera de las bases de El Castor (`castor_reclutamiento`, `castor_reclutamiento_e2e`, `castor_reclutamiento_testing`) y en producción;
  - no hace nada si la cuenta ya existe;
  - nunca convierte ni promueve otra cuenta: si el correo pertenece a otra, se detiene con un error.
- **Alcance de la cuenta:** administra las cuentas internas de El Castor en `/administracion/usuarios`. No accede a las funciones de reclutamiento.
- **Roles heredados:** las cuentas de solicitante, aprobador y evaluador del colegio se conservan para la regresión, en su organización.

### Flujo minero de El Castor (Fase 2B)

`CastorDemoFlowSeeder` (`DatabaseSeeder` lo llama después de `CastorDemoAdminSeeder`) crea datos ficticios para recorrer el flujo nuevo:

```
Postulado → En evaluación inicial → Preseleccionado / No preseleccionado
```

Funciona igual que el seeder del administrador:

- **Bases permitidas:** solo las de El Castor.
- **Producción:** solo con `CASTOR_DEMO_SEED=true` y una contraseña demo propia (`CASTOR_DEMO_PASSWORD`). En producción, `DatabaseSeeder` siembra solo El Castor (`ElCastorSeeder`), sin los datos del colegio.
- **Base nueva:** funciona también sobre una base sin `DemoSeeder`.
- **Idempotente:** cada vacante se crea solo si no existe una con su título en su organización.
- **Cuentas:** nunca promueve ni modifica una cuenta existente.
- **Datos heredados:** no borra ni convierte ninguno.

Para una base ya sembrada: `docker compose exec app php artisan db:seed --class=CastorDemoFlowSeeder --force`.

| Rol | Nombre | Correo |
|---|---|---|
| Recursos Humanos | RR. HH. El Castor (demo) | `rrhh@elcastor.test` |
| Postulante | Ana Quispe (ficticia) | `postulante.minero1@correo.test` |
| Postulante | Benito Huamán (ficticio) | `postulante.minero2@correo.test` |
| Postulante | Carla Ramos (ficticia) | `postulante.minero3@correo.test` |
| Postulante | Daniel Torres (ficticio) | `postulante.minero4@correo.test` |
| Postulante | Elena Mayta (ficticia) | `postulante.minero5@correo.test` |
| Postulante | Fernando Rojas (ficticio) | `postulante.minero6@correo.test` |
| Postulante | Gabriela Inga (ficticia) | `postulante.minero7@correo.test` |
| Postulante | Hugo Salazar (ficticio) | `postulante.minero8@correo.test` |

**Contraseña:** en desarrollo y pruebas, la contraseña demo `password`, ficticia. En producción, la contraseña propia que fije `CASTOR_DEMO_PASSWORD`.

**Vacantes de El Castor** (creadas directamente por RR. HH., sin requerimiento):

| Vacante | Estado | Postulaciones |
|---|---|---|
| «Operador(a) de Equipo Pesado - Mina (ficticia)» (Operaciones Mina) | Publicada | Una en cada etapa implementada:<br>• Ana: postulado;<br>• Benito: en evaluación inicial, sin puntajes;<br>• Carla: evaluación registrada, decisión pendiente;<br>• Daniel: preseleccionado;<br>• Elena: no preseleccionada. |
| «Técnico(a) de Mantenimiento Mecánico (ficticia)» (Mantenimiento) | Recepción cerrada | Ana, en evaluación inicial: muestra que cerrar la recepción no impide evaluar. |
| «Supervisor(a) de Seguridad y Salud Ocupacional (ficticia)» | Borrador | Ninguna. Sirve para publicarla y recibir postulaciones. |
| «Ayudante de Perforación (ficticia)» (Perforación y Voladura) | Publicada | Tiene criterios mínimos de **ejemplo**, no aprobados por El Castor: secundaria, 1 año de experiencia y certificado de estudios. Casos del filtro, con documentos PDF ficticios:<br>• Fernando: apto, preseleccionado;<br>• Gabriela: no apto, pero en evaluación inicial (el filtro no bloquea);<br>• Hugo: sin datos suficientes, revisado por RR. HH. como apto. |
| «Electricista de Mantenimiento», «Asistente de Recursos Humanos» y «Conductor(a) de Camión Cisterna» (ficticias) | Publicadas | Otras áreas y ubicaciones, para el portal y sus filtros. |

**Organización Demo B:** «Asistente de Almacén (Demo B, ficticia)», publicada por `rrhh@demob.test`, con una postulación de Elena. Sirve para comprobar el aislamiento.

**Cuentas heredadas en la versión minera:**

- Las cuentas de solicitante, aprobador y evaluador (`*@andino.test`, `*@demob.test`) entran y ven un aviso en su panel, pero no operan.
- Los datos que crea `DemoSeeder` pertenecen al flujo heredado y se conservan como historial.
- El portal minero no ofrece las vacantes heredadas, las que nacieron de un requerimiento: solo las del flujo minero.

## Organización «Organización Demo B» (aislamiento multiempresa)

| Rol | Nombre | Correo |
|---|---|---|
| Área solicitante | Pedro Castro (demo B) | `solicitante@demob.test` |
| Recursos Humanos | Ana Torres (demo B) | `rrhh@demob.test` |
| Aprobador / Dirección | Mario Díaz (demo B) | `direccion@demob.test` |
| Evaluador | Sofía Ramos (demo B) | `evaluador@demob.test` |

## Postulantes (cuentas globales)

| Nombre | Correo | Perfil / CV |
|---|---|---|
| Andrea Poma (ficticia) | `postulante1@correo.test` | Completo, CV ficticio |
| Bruno Cárdenas (ficticio) | `postulante2@correo.test` | Completo, CV ficticio |
| Claudia Vilca (ficticia) | `postulante3@correo.test` | Completo, CV ficticio |
| Diego Mendoza (ficticio) | `postulante4@correo.test` | Completo, CV ficticio |
| Estela Ñahui (ficticia) | `postulante5@correo.test` | Completo, CV ficticio |
| Fabio Llanos (ficticio) | `postulante6@correo.test` | Completo, CV ficticio |
| Gabriela Nueva (ficticia) | `postulante.nuevo@correo.test` | Sin perfil ni CV (para completar y postular) |

## Escenarios cargados (Colegio Andino)

| Escenario | Datos | RF |
|---|---|---|
| Requerimientos en cada estado | Borrador (Educación Física), enviado (Arte), observado (Psicólogo/a Escolar), validado pendiente de Dirección (Matemática), rechazado (Asistente de Biblioteca), aprobado sin vacante (Religión) | RF-01 a RF-04 |
| Vacante en borrador válida | «Docente de Inglés - Primaria», lista para publicar | RF-05 a RF-07 |
| Vacante publicada con postulaciones | «Docente de Comunicación - Secundaria»: postulante1 postulado, postulante2 preseleccionado, postulante3 en evaluación con evaluación programada para `evaluador@andino.test` | RF-10 a RF-17, RF-19 |
| Ranking y decisión pendiente | «Auxiliar de Educación Inicial»: postulante4 (85.5), postulante5 (83.5) y postulante6 (68.5) finalistas con resultados completos | RF-20 a RF-23 |
| Proceso concluido | «Coordinador(a) de Tutoría»: decisión de Dirección, selección de postulante5, cierre; postulante6 y postulante1 no seleccionados; notificaciones de resultado y auditoría | RF-23 a RF-27 |
| Organización Demo B | «Asistente Administrativo (Demo B)» publicada con una postulación de postulante2 | Aislamiento |
| Riesgo operacional (ML-01, experimental) | «Docente de Ciencia y Tecnología - Secundaria»: proceso ficticio reproducido en el pasado. Se publicó hace 30 días, cerró postulaciones hace 10, sigue abierto y tiene un plazo objetivo a 30 días. Tiene postulaciones de postulante1, postulante3 y postulante6, con postulante1 preseleccionado y sin evaluaciones asignadas. Con el servicio ML levantado y `ML_SERVICE_ENABLED=true`, su panel muestra una estimación; sin el servicio, el modo descriptivo | RF-29 (candidato, experimental) |

## Ofertas adicionales para el listado público (opcional)

Diez ofertas ficticias más, para que `/empleos` tenga varias páginas y más tarjetas que explorar. No las carga `DemoSeeder` ni el entorno E2E: se añaden a mano, sobre una base ya sembrada con `DemoSeeder`.

```
docker compose exec app php artisan db:seed --class=DemoJobOffersSeeder --force
```

- **Idempotente:** la primera ejecución añade exactamente diez y las siguientes no añaden nada. Cada oferta lleva en su requerimiento la clave estable `clave demo-ofertas-NN`.
- **Flujo real:** cada oferta pasa por requerimiento aprobado, vacante con perfil y criterios (ponderaciones que suman 100) y publicación. Abre el día de la carga y cierra entre 30 y 45 días después.
- **Sin postulaciones:** no crea postulaciones, evaluaciones ni decisiones.
- **Códigos:** dependen de lo que ya existe, porque son secuenciales por organización y año. Sobre una base recién sembrada son `VAC-2026-0006` a `VAC-2026-0011` (Colegio Andino) y `VAC-2026-0002` a `VAC-2026-0005` (Demo B).

| Organización | Ofertas |
|---|---|
| Colegio Andino de Huancayo (Demo) | Docente de Matemática - Secundaria (2 plazas) · Docente de Inglés - Primaria · Docente de Educación Física · Psicólogo/a educativo/a · Bibliotecario/a escolar · Asistente de soporte informático |
| Organización Demo B | Analista de Recursos Humanos · Asistente de Contabilidad (2 plazas) · Coordinador/a de Operaciones · Técnico/a de Soporte TI |

«Docente de Inglés - Primaria» coincide en título con la vacante en borrador de `DemoSeeder` (RF-05 a RF-07). Son dos vacantes distintas: la nueva está publicada y tiene su propio código.
