# Rediseño visual de El Castor

- **Rama:** `feature/adaptacion-mineria`.
- **Fecha:** 02/12/2026.
- **Estado:** sin commit, push, merge ni despliegue.
- **Alcance:** lote visual. No implementa el filtro R-18/R-19, no cambia el esquema y no amplía funciones.
- **Evidencias:** [`evidencias-rediseno/`](evidencias-rediseno/).
- **Decisión pendiente:** ver §4.

## 1. Qué cambió

**Identidad**

- **Paleta.** Grafito y grises de roca, con el cobre como color de marca y el ámbar de señalización como acento (franja de seguridad). Los modos claro y oscuro se conservan. El vocabulario de estados no cambia: es el mismo sistema de tokens, con otros valores.
- **Tipografía.** IBM Plex Sans Condensed en los títulos. Se descarga en el build y se sirve desde el propio dominio; no es una dependencia nueva.
- **Marca.** Logotipo propio: las banquetas escalonadas de un tajo. Se regeneraron el favicon (SVG, ICO y PNG de iOS), el nombre de la aplicación «El Castor» y las páginas de error.
- **Ilustración.** La portada y el acceso llevan un dibujo propio en SVG (tajo, volquete y castillete): unos KB y sin imágenes externas. No se usaron las imágenes de las plantillas PPTX: son ilustraciones caricaturescas y su licencia de uso web no es clara. De las plantillas solo se tomó la referencia de color y tipografía.
- **Organización demo.** En la versión minera se llama «El Castor (Demo)». Lo hace `CastorDemoFlowSeeder`, que sustituye solo el nombre heredado; sin cambio de esquema. El modo heredado conserva el nombre escolar. En la base de desarrollo cambió solo el nombre (`evidencias-rediseno/01-…`).

**Pantallas** (versión minera; el modo heredado conserva sus pantallas)

- **Portada.**
  - Mensaje sobre empleo en minería y tres acciones: «Ver convocatorias», «Crear cuenta» e «Iniciar sesión».
  - Tablero con hasta seis convocatorias reales (cargo, área, ubicación, organización y fecha límite), las que cierran antes primero, y estado vacío útil.
  - El proceso real en cuatro etapas: registro → postulación → evaluación inicial → preselección.
  - Requisitos para postular.
  - Sin vídeo, escena 3D, Spline ni anfitrión animado. No inventa cifras, clientes ni testimonios.
- **Convocatorias y detalle.** Cabecera de marca y filtros en un panel visible. Cada tarjeta muestra el área, y el detalle incluye el área como dato. Sin el vídeo de la carpeta ni el anfitrión.
- **Acceso y registro.** Panel de El Castor con el proceso real. Se conservan las correcciones tras los errores y la protección contra el doble envío.
- **Panel.** Indicadores con datos reales, calculados en el servidor y filtrados por rol:
  - **RR. HH.:** vacantes vigentes, borradores y postulaciones del flujo minero por etapa, solo de su organización.
  - **Postulante:** sus postulaciones y cuántas siguen en curso.
  - **Administrador y roles heredados:** ninguno.
- **RR. HH. y administración.** Heredan la identidad: barra lateral grafito, títulos, tablas, estados y botones. Se quitaron de los textos visibles los códigos de requisito («RF-12», «R-21»…); la trazabilidad sigue en los atributos `data-rf`. «Cerrar recepción» indica que afecta a toda la convocatoria y no decide sobre ninguna postulación.

**Sin cambios de comportamiento**

- El flujo, los permisos, el aislamiento, las validaciones, el historial y la decisión humana son los de la Fase 2B.
- Las funciones excluidas siguen bloqueadas en el servidor.
- ML-01 y ML-02 siguen apagados.

## 2. Cómo revisarlo

1. Abra **http://127.0.0.1:8180**. La contraseña demo es `password`.
2. Use estas cuentas:
   - `rrhh@elcastor.test`: panel, vacantes, expediente y reportes.
   - `postulante.minero1@correo.test`: panel y «Mis postulaciones».
   - `admin@elcastor.test`: administración de cuentas.
   - O registre un postulante nuevo en `/register`.
3. Detalle de cuentas y datos: [`docs/demo-users.md`](../../demo-users.md) y `FASE_2B_FLUJO_RECLUTAMIENTO.md` §5.

**Capturas:** `evidencias-rediseno/capturas/`, en escritorio (1280 px), móvil (390 px) y oscuro.

## 3. Comprobaciones

| Verificación | Resultado |
|---|---|
| PHPUnit completo | **804 aprobadas, 0 fallidas, 8 omitidas** (`02-…`). Pruebas nuevas, con RED observado antes de implementar: portada con convocatorias reales, indicadores del panel por rol (incluido el aislamiento entre organizaciones) y nombre de la organización demo. |
| Componentes · TypeScript · build · estilo | 149/149 · sin errores · correcto · Pint (8 archivos) y `vp check` (38) correctos |
| Cypress relacionado con lo modificado (versión minera) | E2E-35 12/12; E2E-26 10/10; E2E-19 8 aprobadas y sus 2 pendientes de siempre; E2E-01, 05, 16, 27, 28, 31, 32, 33 y 34 sin fallos (`03-…` y `04-…`) |
| Modo heredado (portada escolar y specs compartidos) | E2E-18, 22, 24, 26, 27, 28 y 29 sin fallos. E2E-23 tuvo un fallo intermitente de temporización del vídeo y pasó 13/13 aislado (`08-…`, `09-…`). `.env.e2e` volvió a su contenido exacto. |
| Cypress `castor` completo, una sola vez al final | 22 specs, 167 pruebas: **115 aprobadas, 45 fallidas, 7 pendientes** (`10-…`). Los 45 fallos están todos en E2E-18, 22, 23, 24 y 29 (portada heredada, §4); los otros 17 specs, E2E-35 incluido, pasan sin fallos. |
| Recorrido real (registro → postulación → evaluación → decisión → cierre → bloqueos, a 360, 768 y 1366 px) | **8/8 por la red interna de Docker** sobre la app y la base de desarrollo (`07-…`). Por el puerto publicado 8180 (`05-…`, `06-…`), algunas peticiones no llegaron al servidor o su respuesta no llegó al navegador: el registro del servidor lo muestra. Es un problema del reenvío del puerto publicado del equipo, no de la aplicación ni del diseño. Se repitió una sola vez. |

**Problemas detectados y corregidos en el lote:** con el texto al 200 % y 320 px, la portada nueva se desbordaba (E2E-19). Se midió el elemento culpable y se corrigió.

**Efecto en datos ficticios de desarrollo.** En el primer intento por el puerto 8180, la decisión del paso 5 no llegó. Por eso la comprobación de reenvío del paso 8 registró «No preseleccionado» en la postulación 25. Los recorridos crearon además vacantes y postulantes ficticios nuevos.

## 4. Decisión pendiente: specs de la portada heredada

E2E-18, 22, 23, 24 y 29 prueban las decoraciones de la portada escolar:
- la escena 3D;
- el vídeo de la carpeta;
- el anfitrión animado;
- la escena Spline.

La versión minera ya no las monta, porque el encargo excluye vídeo, Spline y efectos 3D. En modo heredado siguen pasando. Su cobertura minera equivalente es **E2E-35**.

Intenté moverlas a la suite `heredada`, pero el control de permisos lo bloqueó: excluir pruebas de la suite predeterminada requiere su decisión. Mientras tanto fallan en la suite `castor` (§3). Opciones:
1. **Recomendada:** moverlas a `LEGACY_SPECS` (suite `heredada`), donde pasan, y que E2E-35 cubra la portada minera.
2. Conservar las decoraciones también en la versión minera, en contra del encargo.

## 5. Pendiente antes de publicar

1. **Datos de la publicación.**
   - **Problema:** la organización de El Castor conserva como historial las vacantes del colegio. Como algunas siguen vigentes, el portal minero muestra, por ejemplo, «Docente de Comunicación - Secundaria» bajo «El Castor (Demo)».
   - **Decisión necesaria**, de datos o de regla, no visual:
     - sembrar la publicación solo con datos de El Castor (sin `DemoSeeder`); o
     - que el portal minero liste solo las vacantes creadas en el flujo minero.
2. **Funciones del informe aún no implementadas:**
   - filtro por criterios mínimos y revisión manual (R-18, R-19);
   - documentos adjuntos (R-15, R-16);
   - exportación de reportes (R-22);
   - aviso a RR. HH. de nuevas postulaciones (R-17);
   - umbral de intentos, cifrado en reposo y HTTPS (R-08, R-11);
   - publicación en el dominio con un servidor web de producción, no con `php artisan serve` (R-24, R-25).
3. **Tareas y cuentas heredadas:** decidir qué hacer con ellas (Fase 2B §2).

El informe no está cumplido en su totalidad.
