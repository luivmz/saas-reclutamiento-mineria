# Fase 2A · Rol administrador y administración de usuarios

> **Estado: CERRADA el 30/11/2026, con pendientes declarados (§8).** Plan y matriz registrados el 29/11/2026 a las 22:45, antes de implementar.
> **Regresión predeterminada en verde:**
> - PHPUnit: 743 aprobadas, 8 omitidas y 0 fallidas.
> - Componentes: 137/137.
> - `tsc` y build: correctos.
> - Cypress `castor`: 31 specs, 186/186.
>
> Todos con código de salida 0.
>
> **R-09 queda parcial.** Los roles heredados siguen activos hasta el lote de estados y flujo. **L-09** está corregido en los formularios nuevos y sigue abierto en tres formularios heredados (§6).

## 1. Plan y matriz de permisos (registrados antes de implementar)

### 1.1 Requisitos explícitos del informe

| Fuente en el informe | Texto |
|---|---|
| R-09 (T28) | «Administrar roles y permisos de administrador, RR.HH. y postulante.» Criterio: «Cada rol supera sus casos permitidos y deniega todos los casos no autorizados.» |
| R-10 (T28) | «Impedir accesos a funciones y datos sin permiso.» Criterio: «Se deniegan solicitudes directas a rutas y recursos ajenos, además de ocultar las opciones no autorizadas.» |
| R-11 (T28) | «Proteger credenciales y datos personales de los usuarios.» Criterio: contraseñas con hash y sal, sin exposición en registros. |
| T4, lit. C | «Acceso mediante roles diferenciados (administrador, RR.HH., postulante).» |
| T4, lit. D | «Gestión de usuarios, roles y permisos.» |
| Objetivo 6 / indicador 6.1 | El 100 % de las cuentas administrativas acceden con autenticación y rol validado. |

El informe no detalla qué hace el administrador más allá de gestionar usuarios, roles y permisos. Todo lo demás de esta fase es una decisión técnica o queda pendiente del equipo.

### 1.2 Plan breve

1. **Modelo y BD.** Añadir el caso `administrador` a `UserRole`, al CHECK `users_role_valid` y a `RoleValue` del frontend. Añadir `users.deactivated_at`. La migración es aditiva, y su `down` se niega a revertir si existen administradores o cuentas desactivadas.
2. **Capas.** La sección cuelga de `/administracion/usuarios` y se implementa por capas:
   - `UserAdministrationController`;
   - Form Requests de alta y edición;
   - `UserPolicy`;
   - `UserAdministrationService`, con bloqueo de la fila de la organización;
   - `User`.
3. **Sesiones.** Cada petición web comprueba que la cuenta siga activa. El acceso con contraseña, con segundo factor y con clave de acceso (*passkey*) rechaza las cuentas desactivadas.
4. **Auditoría.** Cinco acciones nuevas (`usuario.creado`, `usuario.actualizado`, `usuario.rol_cambiado`, `usuario.desactivado`, `usuario.reactivado`). Sus metadatos llevan solo los nombres de los campos y los roles, nunca contraseñas, hashes ni los valores personales.
5. **Interfaz.** Listado con filtro de estado y estados vacíos, alta, edición, desactivación con confirmación y reactivación, historial de la cuenta, y menú propio del administrador.
6. **Demo.** El seeder idempotente `CastorDemoAdminSeeder` crea una cuenta nueva. Solo se ejecuta contra las bases de El Castor y nunca promueve una cuenta existente.
7. **Pruebas.** Pruebas Feature por rol, organización, escalada, sesiones, último administrador y auditoría; pruebas de componente del menú; Cypress E2E-31; y después la regresión completa.

### 1.3 Matriz de permisos de las funciones nuevas

«Admin» es el administrador de la organización A. «Heredados» son solicitante, aprobador y evaluador.

| Acción | Admin (org. A) sobre org. A | Admin de otra org. sobre org. A | RR. HH. | Heredados | Postulante | Invitado |
|---|---|---|---|---|---|---|
| Ver el listado de usuarios internos | Sí: solo los de su organización y sin postulantes | 404 al pedir un usuario ajeno; no aparece en su listado | 403 | 403 | 403 | Redirige al acceso |
| Crear una cuenta de administrador o RR. HH. | Sí | — | 403 | 403 | 403 | Redirige al acceso |
| Crear una cuenta de postulante o de un rol heredado | No (422) | — | 403 | 403 | 403 | Redirige al acceso |
| Elegir la organización de la cuenta | No: siempre la del administrador y se ignora la que envíe el cliente | — | — | — | — | — |
| Editar el nombre y el correo | Sí | 404 | 403 | 403 | 403 | Redirige al acceso |
| Cambiar el rol entre administrador y RR. HH. | Sí, salvo quitarse su propio rol | 404 | 403 | 403 | 403 | Redirige al acceso |
| Cambiar el rol de una cuenta heredada | No en este lote (422; D-02) | 404 | 403 | 403 | 403 | Redirige al acceso |
| Desactivar una cuenta | Sí, salvo la propia y la del último administrador activo | 404 | 403 | 403 | 403 | Redirige al acceso |
| Reactivar una cuenta | Sí | 404 | 403 | 403 | 403 | Redirige al acceso |
| Ver el historial de administración de una cuenta | Sí: solo las acciones de administración de usuarios | 404 | 403 | 403 | 403 | Redirige al acceso |
| Registro público (`/register`) | — | — | — | — | — | Crea solo postulantes, sin organización |

Acceso del administrador a las funciones existentes (mínimo privilegio): requerimientos, vacantes, postulaciones, CV, evaluaciones, ranking, decisión, reportes, riesgo operacional y la auditoría completa (RF-27) se le **deniegan**. Las Policies existentes enumeran los roles permitidos y el administrador no figura en ninguna.

### 1.4 Decisiones técnicas tomadas en este lote

| ID | Decisión | Motivo |
|---|---|---|
| DT-01 | El administrador pertenece a una organización; no existe un superadministrador global | Contrato multiempresa y alcance pedido |
| DT-02 | El administrador solo puede asignar los roles de cuentas internas del informe (administrador y RR. HH.) | R-09 y T4 lit. C; los roles heredados no se amplían |
| DT-03 | Las cuentas heredadas se listan y se pueden editar, desactivar y reactivar, pero su rol no cambia en este lote | Su retirada exige revisar responsabilidades (D-02); no se reasignan en bloque |
| DT-04 | El administrador no accede a datos de reclutamiento ni a la auditoría completa | Mínimo privilegio; el informe no se lo asigna |
| DT-05 | El administrador fija la contraseña inicial, que se guarda solo con hash y nunca se muestra ni se registra | Sin correo en este alcance (D-07); el correo de restablecimiento escribiría el enlace en el log (L-05) |
| DT-06 | Desactivar en lugar de borrar | Conserva la historia y la auditoría, y es reversible |
| DT-07 | La desactivación se aplica en cada petición, además de al iniciar sesión | El driver de sesión es Redis: no se pueden enumerar las sesiones de un usuario; la comprobación por petición cubre sesiones vigentes y «recordarme» |
| DT-08 | Nadie puede desactivarse ni quitarse su propio rol de administrador, y el cambio que deje a la organización sin administradores activos se rechaza bajo bloqueo de la fila de la organización | Evita quedarse sin administración y las carreras entre dos administradores |
| DT-09 | Un correo ya registrado se rechaza, aunque sea de un postulante o de otra organización; nunca se promueve la cuenta existente | Unicidad global del correo y regla de no asignar privilegios por coincidencia |
| DT-10 | Un usuario de otra organización responde 404, no 403 | Convención del repositorio (`CrossTenantAccessTest`): no revelar existencia |
| DT-11 | Los evaluadores desactivados dejan de ofrecerse y de aceptarse al programar una evaluación | Una cuenta sin acceso no debe recibir trabajo |

### 1.5 Decisiones del equipo que siguen pendientes

| ID | Pendiente | Efecto en este lote |
|---|---|---|
| D-02 | Qué pasa con solicitante, aprobador y evaluador en El Castor | Se conservan y su rol no se cambia desde la administración |
| D-06 | Umbral de bloqueo por intentos fallidos (R-08), política de contraseñas y cambio obligatorio en el primer acceso | Se mantiene el límite heredado de 5 intentos por minuto; sin cambio obligatorio |
| D-07 | Correo de invitación o de alta | Fuera de este lote |
| Nueva (DP-01) | ¿Quién consulta la auditoría completa (RF-27) en El Castor? Hoy solo Dirección (A-33), un rol heredado | El administrador ve solo el historial de administración de cada cuenta |
| Nueva (DP-02) | ¿El administrador gestiona también las cuentas de postulantes (por ejemplo, desactivarlas)? | No en este lote: los postulantes no pertenecen a una organización |
| Nueva (DP-03) | Nombre de la organización demo («Colegio Andino de Huancayo (Demo)») | Se conserva hasta el lote de marca y datos demo |

> La sección 1 se conserva tal como se registró antes de implementar. Las secciones 2 a 10 se añadieron al cerrar el lote, el 30/11/2026.

## 2. Qué cambió y por qué

### 2.1 Rol administrador y desactivación (modelo y BD)

- `UserRole` incorpora `administrador`. Los roles heredados (solicitante, aprobador y evaluador) se identifican con `isLegacy()`. Lo que un administrador puede asignar se define en `assignableByAdministrator()`: solo Administrador y RR. HH.
- La migración `2026_11_29_000001_add_administrator_role_and_account_deactivation`:
  - amplía el CHECK `users_role_valid` y añade `users.deactivated_at`;
  - el administrador queda obligado a pertenecer a una organización por la regla existente `users_role_organization`;
  - su `down` se niega a revertir si hay administradores o cuentas desactivadas.
- `User` añade `isAdministrator()`, `isActive()`, el *scope* `active()` y un valor por defecto `deactivated_at = null`. Sin ese valor, el modo estricto de Eloquent rechazaba leer la columna en modelos recién creados; la primera ejecución tras implementar lo mostró en 63 pruebas.
- En el frontend, `RoleValue` incorpora `'administrador'`.

### 2.2 Administración de usuarios (Controller → Form Request → Policy → Service → Model)

| Capa | Archivo | Responsabilidad |
|---|---|---|
| Rutas | `routes/web.php` | Grupo `role:administrador` bajo `/administracion/usuarios` |
| Controller | `UserAdministrationController` | Listar, crear, editar, desactivar y reactivar. Sin reglas de negocio |
| Form Request | `StoreManagedUserRequest`, `UpdateManagedUserRequest`, `NormalizesAccountEmail` | Validación y mensajes. Solo lee nombre, correo, rol y contraseña. El correo se pasa a minúsculas, como hace el acceso |
| Policy | `UserPolicy` | Solo un administrador activo y con organización, y solo sobre cuentas internas de su organización |
| Service | `UserAdministrationService` | Bloqueo de la fila de la organización, revalidación del actor, reglas de rol, propia cuenta y último administrador, conversión del correo duplicado en error de validación, auditoría |
| Presentación | `ManagedUserResource` (lista blanca de campos) y `AccountHistoryPresenter` (historial de administración desde la auditoría) | Nunca expone hash, secretos de segundo factor ni el token de «recordarme» |

Un usuario de otra organización, o un postulante, no se resuelve (`UserAdministrationService::find`) y responde 404. Para el resto de roles, el grupo de rutas responde 403 antes de buscar nada.

### 2.3 Revocación del acceso

- **En cada petición.** El middleware `EnsureAccountIsActive` va en el grupo `web`, antes de compartir *props*. Si la cuenta cargada desde la sesión o desde «recordarme» está desactivada:
  - cierra la sesión, la invalida y regenera el token;
  - redirige al acceso con el aviso, o responde 401 a una petición JSON.

  Las sesiones viven en Redis y no se pueden enumerar por usuario. Por eso la revocación ocurre en la siguiente petición de esa sesión, sea cual sea.
- **Al iniciar sesión.**
  - `Fortify::authenticateUsing` usa el mismo proveedor y el mismo *rehash* que Fortify, y rechaza la cuenta desactivada solo cuando la contraseña es correcta. Con una contraseña incorrecta, el mensaje sigue siendo el genérico. Fortify ejecuta esa misma función antes del reto de segundo factor.
  - `Passkeys::authorizeLoginUsing` rechaza la clave de acceso de una cuenta desactivada.
- **Al desactivar.** Se rota el token de «recordarme».
- **Trabajo nuevo.** Un evaluador desactivado deja de ofrecerse y de aceptarse al programar una evaluación (DT-11). Afecta a tres consultas: `ApplicationController`, `ScheduleAssessmentRequest` y `AssessmentScheduler`.

### 2.4 Último administrador activo

- **Propia cuenta.** Nadie puede desactivarse ni quitarse su propio rol de administrador. Se responde con un mensaje claro, no con un 403.
- **Cambios entre administradores.** Toda operación bloquea la fila de la organización y vuelve a leer al actor dentro de la transacción. Una petición que ya estaba en curso cuando su autor fue desactivado se rechaza, y un cambio que dejara la organización sin administradores activos también.
- **Eliminación desde el perfil.** El último administrador activo no puede eliminar su cuenta desde «Configuración». La comprobación, el cierre de sesión y el borrado comparten transacción en `ProfileController::destroy`.
- **Organizaciones sin administrador** (las heredadas): siguen funcionando igual.

### 2.5 Interfaz

| Pantalla | Contenido |
|---|---|
| `admin/users/index` | Listado con filtro por estado (Activas, Desactivadas, Todas), marca «heredado», «(usted)» y estado vacío explicado |
| `admin/users/create` | Nombre, correo, rol (Administrador o RR. HH.), contraseña inicial y su confirmación. Aviso de comunicar la contraseña por un canal seguro; nunca se devuelve al formulario |
| `admin/users/edit` | Datos y rol; el rol aparece como texto con su motivo si es heredado o es el propio. Desactivación con diálogo de confirmación, reactivación, aviso de error de la cuenta e historial de administración |

El menú del administrador muestra solo **Panel**, **Notificaciones**, **Usuarios** y el portal público.

### 2.6 Auditoría

Se añaden cinco acciones: `usuario.creado`, `usuario.actualizado`, `usuario.rol_cambiado`, `usuario.desactivado` y `usuario.reactivado`.

- **Metadatos:** el rol asignado, el rol anterior y el nuevo, y los **nombres** de los campos cambiados (`name` y `email`). Nunca contraseñas, hashes ni los valores personales.
- **Autor, organización y cuenta afectada:** cada entrada los registra. La tabla sigue siendo de solo inserción.

### 2.7 Datos de demostración

- **Seeder.** `CastorDemoAdminSeeder` crea `admin@elcastor.test` («Administración El Castor (demo)») con la contraseña demo `password`, en la organización demo existente (DP-03). Es idempotente.
- **Salvaguardas:**
  - se niega a ejecutarse fuera de `castor_reclutamiento`, `castor_reclutamiento_e2e` y `castor_reclutamiento_testing`, y en producción;
  - si el correo ya pertenece a otra cuenta, se detiene sin modificarla;
  - no busca cuentas por nombre ni por parecido de correo.
- **Siembra.** `DatabaseSeeder` lo llama después de `DemoSeeder`, así que la cuenta recibe el id 17 y los identificadores fijados en `cypress/fixtures/demo.json` no cambian.
- **Documentación** en `docs/demo-users.md`.

## 3. Matriz de permisos verificada

La matriz de §1.3 quedó implementada como se registró, salvo un ajuste: autodesactivarse o quitarse el propio rol devuelve un error de negocio con su mensaje (en la web, redirección con el error; por JSON, 422), no un 403. La cuenta sigue sin cambios.

| Comprobación | Prueba |
|---|---|
| Operaciones permitidas al administrador, incluido el reenvío duplicado | `UserAdministrationTest` (17) y E2E-31 |
| Denegación a RR. HH., roles heredados y postulante en las 7 rutas, por web y por JSON; invitado al acceso | `UserAdministrationAccessTest` (12) y E2E-31 |
| El administrador no accede a 18 rutas de reclutamiento, auditoría, reportes, riesgo, perfil y postulación (403 o 404) | `UserAdministrationAccessTest` y E2E-31 |
| Cuentas de otra organización y postulantes: 404; la organización enviada por el cliente se ignora | `UserAdministrationTenancyTest` (5) y E2E-31 |
| Escalada de privilegios | `PrivilegeEscalationTest` (14). Cubre:<br>• roles no asignables y desconocidos;<br>• columnas privilegiadas en el alta;<br>• rol heredado;<br>• correo existente sin promoción;<br>• robo de correo al editar;<br>• el perfil;<br>• RR. HH. sobre sí mismo;<br>• el registro público |
| Desactivación y sesiones | `AccountDeactivationTest` (9). Cubre contraseña, mensaje genérico, sesión abierta, 401 JSON, «recordarme», segundo factor, clave de acceso, reactivación y evaluador desactivado |
| Último administrador activo | `LastAdministratorTest` (7). Cubre propia cuenta, propio rol, otros administradores, petición en curso de un administrador recién desactivado, eliminación desde el perfil y organizaciones heredadas |
| Auditoría sin contraseñas | `UserAdministrationAuditTest` (5). Cubre las cinco acciones, metadatos sin contraseña, hash ni valores personales, log de la aplicación sin la contraseña, `old()` sin contraseña y solo inserción |
| Restricción de BD y migración | `UserRoleConstraintTest` (4) |
| Seeder demo | `CastorDemoAdminSeederTest` (8) |
| Menú por rol | `navigation-admin.test.ts` (7, Vitest) |
| Decisión explícita del acceso de cada rol al riesgo operacional (ML-01, apagado) | `OperationalRiskAuthorizationTest`: se añadió el administrador (denegado) |

## 4. Archivos y migraciones

**Nuevos**

- **Backend:**
  - `app/Enums/AccountStatus.php`;
  - `app/Http/Controllers/Administration/UserAdministrationController.php`;
  - `app/Http/Middleware/EnsureAccountIsActive.php`;
  - `app/Http/Presenters/AccountHistoryPresenter.php`;
  - `app/Http/Requests/Administration/` (3);
  - `app/Http/Resources/ManagedUserResource.php`;
  - `app/Policies/UserPolicy.php`;
  - `app/Services/Users/UserAdministrationService.php`.
- **BD:**
  - `database/migrations/2026_11_29_000001_add_administrator_role_and_account_deactivation.php`;
  - `database/seeders/CastorDemoAdminSeeder.php`.
- **Frontend:**
  - `resources/js/pages/admin/users/{index,create,edit}.tsx`;
  - `resources/js/components/admin/account-fields.tsx`;
  - `resources/js/types/admin.ts`;
  - `resources/js/lib/navigation-admin.test.ts`.
- **Pruebas:**
  - `tests/Feature/Administration/` (8 clases);
  - `tests/Feature/Seeders/CastorDemoAdminSeederTest.php`;
  - `cypress/e2e/e2e-31-administracion-usuarios.cy.js`.

**Modificados**

- **Backend:**
  - `app/Enums/UserRole.php` y `AuditAction.php`;
  - `app/Models/User.php`;
  - `app/Providers/FortifyServiceProvider.php` y `AppServiceProvider.php` (patrón numérico de `managedUser`);
  - `bootstrap/app.php`;
  - `routes/web.php`;
  - `app/Http/Controllers/Settings/ProfileController.php`;
  - `app/Http/Controllers/Applications/ApplicationController.php`;
  - `app/Http/Requests/Assessments/ScheduleAssessmentRequest.php`;
  - `app/Services/Assessments/AssessmentScheduler.php`.
- **BD:** `database/factories/UserFactory.php` (`administrator()` y `deactivated()`) y `database/seeders/DatabaseSeeder.php`.
- **Frontend:** `resources/js/lib/navigation.ts` y `resources/js/types/{auth,index}.ts`.
- **Pruebas:**
  - `tests/Feature/Ml/OperationalRiskAuthorizationTest.php`: añade el administrador a la matriz que obliga a decidir el acceso de cada rol;
  - `cypress/fixtures/users.json` y `demo.json`: solo se añaden datos.
- **Documentación:**
  - `docs/demo-users.md`;
  - `docs/testing/cypress-e2e.md` (§15).

**Generados e ignorados por Git:** `resources/js/actions` y `resources/js/routes` (Wayfinder) y `public/build`.

**Migración aplicada a la base de desarrollo** el 29/11/2026, sin `migrate:fresh` (`evidencias-fase-2a/02-migracion-dev.log`).

- Antes se comprobó que la conexión apuntaba a `castor_reclutamiento`.
- La migración amplió el CHECK y añadió la columna. Ninguna cuenta heredada cambió de rol: 2 solicitantes, 2 de RR. HH., 2 aprobadores, 3 evaluadores y 7 postulantes.
- La cuenta demo se añadió después con el seeder, en dos ejecuciones; la segunda no cambió nada (`04-seeder-admin-dev.log`).
- Antes de migrar se tomó un volcado de datos ficticios (`castor_reclutamiento_antes_fase2a.sql`, 145 709 bytes). Está en el directorio temporal de la sesión, que no es duradero ni forma parte del repositorio. La base demo se puede reconstruir con `migrate:fresh --seed`.

## 5. Resultados reales y evidencias

Todas las ejecuciones se hicieron en el entorno aislado de El Castor (`castor-reclutamiento`), en `evidencias-fase-2a/`.

| # | Verificación | Resultado | Código de salida | Evidencia |
|---|---|---|---|---|
| 1 | RED antes de implementar (pruebas nuevas) | 77 fallidas y 2 aprobadas. Las 2 son salvaguardas que ya eran ciertas: rechazo de roles desconocidos y coherencia enum–CHECK | 2 | `01-red-phpunit.log` |
| 2 | Migración en la base de desarrollo | Aplicada y CHECK verificado | 0 | `02-migracion-dev.log` |
| 3 | Pruebas focales tras implementar | 90 aprobadas (551 aserciones) | 0 | `03-green-focales.log` |
| 4 | Seeder demo en desarrollo, dos veces | 16 → 17 usuarios; la segunda ejecución no cambió nada | 0 y 0 | `04-seeder-admin-dev.log` |
| 5 | Primer PHPUnit completo | 741 aprobadas, 8 omitidas y 0 fallidas | 0 | `05-phpunit-completo.log` y `05-phpunit-junit.xml` |
| 6 | Componentes, `tsc` y build (primera pasada) | 137/137; sin errores | 0 | `06-componentes.log` y `07-tsc-build.log` |
| 7 | Primera ejecución de E2E-31 | 5 aprobados y 3 fallidos (el campo seguía `inert` tras el error de validación): así se descubrió L-09 | 3 | `08-cypress-e2e31-aislado.log` |
| 8 | Diagnóstico L-09 | Ver §6 | No registrado (ver §6) | `diagnostico-L09/` |
| 9 | RED de la carrera del correo duplicado (conversión neutralizada temporalmente) | 1 fallida con `UniqueConstraintViolationException` y 1 aprobada | 2 | `09-red-duplicado.log` |
| 10 | Pruebas focales finales | 92 aprobadas (563 aserciones) | 0 | `10-green-focales-final.log` |
| 11 | E2E-31 final, aislado | 8/8 | 0 | `11-cypress-e2e31-final.log` |
| 12 | **PHPUnit completo final** | **743 aprobadas, 8 omitidas y 0 fallidas** (4783 aserciones; 751 casos en JUnit) | **0** | `12-phpunit-completo-final.log` y `12-phpunit-junit-final.xml` |
| 13 | **Componentes, `tsc`, build, `vp check` y Pint** (archivos de la fase) | 137/137, sin errores de tipos, build correcto, 16 archivos sin avisos y 132 archivos PHP sin incidencias | **0 en los cinco** | `13-componentes-tsc-build-estilo.log` |
| 14 | **Cypress predeterminado (`castor`) completo** | **31 specs y 186/186** (E2E-31: 8/8; E2E-30: 5/5) en 10:13, el 30/11/2026 de 10:18 a 10:29. La salida anuncia la suite `castor` con ML-01 y ML-02 desactivados y la exclusión de E2E-21, que no se ejecutó | **0** | `14-cypress-castor-completo.log` |
| 15 | Recorrido con capturas en el navegador (Electron, 1366×900), contra `app-e2e` y fuera de la suite | 1/1. Nueve capturas: panel, listado, validaciones, edición e historial, confirmación, cuenta desactivada, acceso rechazado, propia cuenta protegida y 403 de RR. HH. Al final se reactivó la cuenta desactivada | 0 | `navegador/` (`run.log`, spec, configuración y `out/`) |

**Las 8 omisiones** son las de siempre: las 6 de `EmailVerificationTest` y las 2 de `VerificationNotificationTest`, porque la característica de Fortify `email-verification` no está habilitada. Son las mismas de la línea base.

**Respecto a la línea base**, que tenía 662 aprobadas y 8 omitidas:

- **PHPUnit:** 81 pruebas nuevas; 2 existentes se adaptaron solo para incluir el rol nuevo.
- **Componentes:** 7 pruebas nuevas.
- **Cypress:** 1 spec nuevo, con 8 tests.
- No se eliminó ni se debilitó ninguna comprobación.

**Avisos de estilo previos, fuera de esta fase y sin tocar:**

- Pint marca `app/Models/Vacancy.php`, `AssessmentResultRecorder.php`, `DemoSeeder.php`, dos pruebas heredadas y `bootstrap/cache`.
- `vp check` marca `resources/js/lib/format.ts`, `job-request-fields.tsx` y `cypress/fixtures/demo.json`. Este último ya fallaba en `HEAD`; se conservó su estilo.

## 6. L-09: formularios que quedan inutilizables tras un error del servidor

**Qué se observó.**

- En los formularios con `disableWhileProcessing` de `@inertiajs/react` 3.7.1, el `<form>` conserva el atributo `inert` después de una respuesta con errores de validación.
- El botón de envío vuelve a habilitarse, pero los campos ya no reciben foco ni clics. El usuario no puede corregir el error sin recargar la página.
- Las pruebas E2E heredadas nunca escribían después de un error de validación, por eso el defecto no había aparecido.

**Reproducción** (`diagnostico-L09/`): un spec fuera de la suite y su configuración, `run.log` (3 de 3 specs ejecutados) y `resultados.txt`. A los 2,5 s del error mide tres cosas:

- el atributo del `<form>`;
- el estado del botón;
- si el centro del campo es el propio campo (`elementFromPoint`).

| Formulario | Origen | `inert` | Botón desactivado | Campo alcanzable |
|---|---|---|---|---|
| Registro público de postulante (`/register`) | Heredado | Sí | No | **No** |
| Nuevo requerimiento (`/requerimientos/crear`) | Heredado | Sí | No | **No** |
| Nueva cuenta interna (`/administracion/usuarios/crear`) | Fase 2A | No | No | Sí |

- **Código de salida del diagnóstico.** La ejecución terminó y escribió sus tres resultados, con 3 de 3 specs, antes de una interrupción de la sesión. El código de salida que se iba a anexar no quedó registrado. No se repitió porque la reproducción ya era suficiente.
- **Causa.** No está confirmada. La gestión de `isMounted` de Inertia y el tratamiento de `inert` en React 19.3 se revisaron y parecen correctos. La hipótesis abierta es que el React Compiler, configurado en `vite.config.ts`, memorice el elemento `<form>` del componente de Inertia. **No se ha comprobado** y no se cambió ni la configuración del compilador ni ninguna dependencia.

**Qué se corrigió (Fase 2A).**

- Los formularios de alta y edición de cuentas ya no usan `disableWhileProcessing`. Mientras se envía, se desactiva solo el botón.
- E2E-31 comprueba, después del error:
  - que el formulario no está `inert`;
  - que el campo tiene `aria-invalid` y `aria-describedby` con el error;
  - que se puede enfocar y escribir, y pasar de campo con Tab;
  - que el reenvío corregido funciona;
  - que, durante un envío retrasado 1 s, el botón está desactivado, Enter no reenvía y solo sale **una** petición.
- En el servidor, dos altas o ediciones con el mismo correo que superen a la vez la validación ya no producen un error 500: la segunda recibe el error de validación del correo. RED (`09-red-duplicado.log`) y GREEN en `UserAdministrationTest`.

**Qué queda heredado y sin corregir (fuera del alcance de este lote).**

- **Afectados.** `auth/register.tsx`, `job-requests/create.tsx` y `job-requests/edit.tsx` usan el mismo mecanismo. Los dos primeros están medidos; `job-requests/edit.tsx` no se midió.
- **Impacto.** El caso más sensible es el registro público. Un postulante que escribe un correo ya registrado o una contraseña inválida no puede corregir el formulario sin recargar. Esto afecta a R-12 y a R-04 (interfaz simple).
- **Corrección recomendada.** Hay dos opciones:
  - retirar `disableWhileProcessing` en esos tres formularios, como en la administración, con una prueba E2E que escriba tras el error;
  - o confirmar la causa y corregirla de raíz, lo que exige revisar la configuración del compilador. Esa revisión queda pendiente de autorización.

## 7. Cómo abrir y probar la administración

1. Levante El Castor con `docker compose up -d --wait` (proyecto `castor-reclutamiento`).
2. Abra **http://127.0.0.1:8180/administracion/usuarios**. El entorno E2E usa **http://127.0.0.1:8181**.
3. Inicie sesión con `admin@elcastor.test`, contraseña demo `password` (ficticia, `docs/demo-users.md`).
   - Si la base de desarrollo no tiene la cuenta: `docker compose exec app php artisan db:seed --class=CastorDemoAdminSeeder --force`. Solo añade esa cuenta.
4. Recorrido sugerido:
   1. **Usuarios → Nueva cuenta.** Envíe vacío para ver las validaciones, corrija y cree una cuenta de RR. HH. con contraseña inicial.
   2. **Inicio de sesión de la cuenta nueva.** Hágalo en otra ventana privada. Ve el menú de RR. HH. y `/administracion/usuarios` responde 403.
   3. **Desactivación.** Como administrador, abra la cuenta y desactívela. En la ventana de la cuenta, la siguiente acción la devuelve al acceso con el aviso, y la contraseña correcta ya no entra.
   4. **Reactivación.** Reactívela y compruebe que vuelve a entrar. El historial de la cuenta muestra cada operación.
   5. **Propia cuenta.** Abra «(usted)»: no ofrece desactivar ni cambiar su rol.
   6. **Otra organización.** Con el administrador, `/administracion/usuarios/7/editar` (RR. HH. de la Organización Demo B) responde 404.
5. Prueba automatizada:
   - `npm run cy:run -- --spec cypress/e2e/e2e-31-administracion-usuarios.cy.js`;
   - `docker compose exec app php artisan test tests/Feature/Administration`.

## 8. Requisitos cubiertos y pendientes

| Requisito | Estado tras la Fase 2A |
|---|---|
| R-09 | **Parcial.** Existen el rol administrador por organización y la gestión de cuentas internas: alta, datos, rol entre Administrador y RR. HH., desactivación y reactivación. **No** está completo el modelo de tres roles: solicitante, aprobador y evaluador siguen activos para la regresión (D-02). |
| R-10 | **Verificado para las funciones nuevas.** Las rutas directas y las peticiones manuales se deniegan a los demás roles y entre organizaciones, y el menú oculta lo no autorizado. **No** se ha revalidado toda la aplicación con el modelo final de roles. |
| R-11 | **Parcial.** La contraseña inicial se guarda con hash y sal (bcrypt) y no aparece en páginas, auditoría, log de la aplicación ni datos devueltos al formulario. Siguen pendientes el cifrado en reposo, HTTPS en la publicación y L-05 (correos en el log del *mailer*). |
| R-08 | Sin cambios: el límite heredado es de 5 intentos por minuto y el umbral aprobado depende de D-06. |
| OBJ-6 (indicador 6.1) | Las cuentas administrativas entran con autenticación y rol validado, y las desactivadas no entran. El indicador no se ha medido. |

**Pendientes de este alcance:**

- **Concurrencia.** No hay una prueba con dos procesos concurrentes del bloqueo por organización. La serialización se cubre con la prueba de la petición en curso de un administrador recién desactivado y con el razonamiento del bloqueo (`SELECT … FOR UPDATE` sobre la organización y relectura del actor).
- **Primer acceso.** No hay cambio obligatorio de contraseña en el primer acceso (D-06).
- **Fuera del alcance del administrador.** No gestiona postulantes (DP-02) ni consulta la auditoría completa (DP-01).
- **Enumeración de correos.** Como el correo es único en toda la plataforma, un administrador puede deducir que un correo ya existe en otra organización o es de un postulante: el formulario lo rechaza sin decir de quién es. Es un riesgo menor de enumeración.
- **Responsabilidades de cuentas desactivadas.** Un evaluador desactivado conserva sus sesiones ya asignadas: no se reasignan.
- **No verificado:** la eliminación desde el perfil de una cuenta de personal con registros que restringen el borrado (por ejemplo, `vacancies.created_by`) no se probó en esta fase. Es comportamiento heredado.
- **Integración continua:** el CI de GitHub no se ha ejecutado.
- **Desbordamiento horizontal (L-07, heredado).** En las capturas a 1366 px hay barra de desplazamiento horizontal en todas las páginas, también en el acceso y en la 403. En el listado de usuarios eso recorta el botón «Nueva cuenta» y la columna «Alta», aunque se alcanzan desplazando. No se corrigió en este lote (no rediseñar). Las pantallas nuevas **no** se han verificado a 360, 768 y 1366 px (R-03).
- **Marca.** El acceso y la barra lateral siguen mostrando «Colegio Andino de Huancayo» (DP-03, lote de marca).

## 9. Preparación para el siguiente lote (estados y flujo)

1. **Decisiones previas del equipo:**
   - D-02: qué responsabilidades de solicitante, aprobador y evaluador pasan a RR. HH. o se retiran;
   - D-03: funciones posteriores a la preselección;
   - D-04: «no apto» informativo o con cambio de estado;
   - D-05: alta directa de vacantes por RR. HH.;
   - D-06: valores aprobados.
2. **Retirada de los roles heredados.** Debe ir con migración de datos explícita y revisada, nunca por coincidencia de nombre o correo. Hay que revisar sus Policies y sus pruebas, y la regla de `UserAdministrationService` que hoy bloquea el cambio de rol de las cuentas heredadas.
3. **Pruebas que enumeran roles.** Ya incluyen al administrador:
   - `OperationalRiskAuthorizationTest`;
   - `UserRoleConstraintTest`, que compara el enum con el CHECK;
   - `navigation-admin.test.ts`.

   Al retirar un rol, estas pruebas obligan a decidir explícitamente.
4. **L-09 antes de tocar formularios.** Corregirlo, al menos en el registro público, antes o junto con los formularios de estados y filtro.
5. **Cuentas desactivadas.** Excluirlas de cualquier selección nueva de responsables que añada el flujo, como ya se hace con los evaluadores.

## 10. Estado de Git y del DOCX

**Git** (30/11/2026, 10:30):

- **Rama y commit.** Rama `feature/adaptacion-mineria`; `HEAD` = `41e33e7`. Sin commits, push, merge ni despliegue.
- **Cambios sin commit.** Hay 35 archivos versionados modificados y 23 entradas sin seguimiento (directorios agrupados). Incluyen los cambios de la Fase 1 y del cierre de la línea base, que se conservan, y los de esta fase (§4).
- **Stash.** No hay ninguno.

**DOCX** `docs/DireccionProyectos/El_Castor_Informe_Corregido_Verificado_S14.docx`, SHA-256 `cfa906c6c4ce06d0057226af590cfcd85a99623082488efe902db238557c7257`. El valor es idéntico en tres momentos:

- al inicio de la fase (29/11, 22:31);
- al retomar tras la interrupción (30/11, 10:10);
- al cerrar (30/11, 10:30).

**Reportes históricos sin modificar.** Fechas de modificación, todas anteriores al inicio de esta fase:

| Reporte | Última modificación |
|---|---|
| `REPORTE_ADAPTACION_MINERIA.md` | 29/11, 18:46 |
| `MATRIZ_BRECHAS_MINERIA.csv` | 29/11, 18:46 |
| `NOTA_CORRECCIONES_AUDITORIA.md` | 29/11, 18:56 |
| `FASE_1_ENTORNO_Y_LINEA_BASE.md` | 29/11, 19:15 |
| `CIERRE_LINEA_BASE.md` | 29/11, 19:50 |

**Entorno:**

- ML-01 y ML-02 siguieron apagados en toda la fase.
- Andino, el VPS y los demás proyectos no se tocaron. Al arrancar Docker Desktop, la pila de Andino arrancó sola por su política de reinicio y se dejó como estaba.
- No se cambiaron los estados de las postulaciones ni se implementó el filtro. La Fase 2B no se ha iniciado.
