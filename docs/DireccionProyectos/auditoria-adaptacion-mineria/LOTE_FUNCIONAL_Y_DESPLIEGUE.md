# Lote funcional y preparación del despliegue de El Castor

- **Rama:** `feature/adaptacion-mineria`.
- **Fecha:** 02/12/2026.
- **Estado:** sin commit, push, merge ni despliegue. No se tocaron Andino, el VPS ni Cloudflare.
- **Evidencias:** [`evidencias-lote-funcional/`](evidencias-lote-funcional/).
- **Respaldo previo** de la base de desarrollo: `D:\Respaldos\SaaS_Mineria\2026-12-02_1901`, con manifiesto y SHA-256.

## 1. Funciones implementadas y cómo probarlas

| Función | Qué hace | Dónde se prueba |
|---|---|---|
| **El Castor, organización propia** | Organización `el-castor`. La escolar conserva su nombre y su historial. `castor:separar-el-castor` traslada, en bases existentes, solo los registros del flujo minero (identificados por relaciones), sin tocar la auditoría. Simula por omisión y es idempotente. | `SeparateElCastorOrganizationTest`. En desarrollo: 2 cuentas y 8 vacantes con todo lo que cuelga de ellas (`01-…`). |
| **Portal minero** | Lista, muestra y admite postulaciones solo a vacantes del flujo minero (creadas por RR. HH., sin requerimiento). Las escolares no aparecen como de El Castor. | `MiningPublicPortalTest`, E2E-35. |
| **Filtro R-18** | RR. HH. fija en el borrador de la vacante una formación mínima, años de experiencia y documentos obligatorios. Al postular, apto, no apto o sin datos suficientes:<br>• con explicación por criterio y la copia de los criterios usados;<br>• separado de la etapa: no descarta ni bloquea la evaluación;<br>• sin leer el contenido de los PDF y sin criterios médicos ni discriminatorios. | Expediente → «Filtro de requisitos mínimos». `ScreeningTest` (conjunto de prueba con resultado esperado), E2E-36. |
| **Revisión R-19** | RR. HH. corrige el resultado («Apto» o «No apto») con justificación. Conserva el resultado previo, el responsable y la fecha.<br>El recálculo es explícito y deja historial.<br>Las tablas del filtro son de solo inserción también en la base. El postulante no ve nada de esto. | Expediente → «Revisión manual» e «Historial del filtro». |
| **Documentos R-15/R-16** | Se adjuntan al postular o después, mientras la postulación esté registrada:<br>• validación en el servidor de tipo, tamaño y pertenencia;<br>• cifrado por la aplicación y almacenamiento privado;<br>• descarga íntegra para el propietario y RR. HH. de la organización: 403 para otros postulantes y el administrador, 404 para otra organización. | Detalle de la convocatoria, «Mis postulaciones» y expediente. `ApplicationDocumentsTest`, E2E-36. |
| **Reportes R-22** | Corte por postulante y botón «Exportar CSV» (UTF-8) con los mismos filtros y permisos que la pantalla. Fórmulas neutralizadas; sin correo, teléfono, puntajes ni justificaciones. | `/reportes`. `MiningReportExportAndNoticesTest`, E2E-36. |
| **Avisos R-17** | Aviso interno a RR. HH. de la organización por cada postulación recibida, procesado por la cola y sin duplicados. En la versión minera todos los avisos son internos, sin correo externo. | `/notificaciones`. Mismas pruebas. |
| **Acceso R-08** | Límite de intentos configurable: 5 por minuto por correo e IP, por omisión. | `LoginThrottleConfigurationTest`. |
| **Proxy y HTTPS** | Desde los proxies declarados (`TRUSTED_PROXIES`, nunca con comodín), Laravel toma el esquema y la IP real del cliente. | `TrustedProxiesTest`. |

**Supuestos del equipo** (el informe no fija los valores; ninguno se atribuye a la profesora ni a El Castor):
- documentos PDF, JPG o PNG, de hasta 5 MB cada uno y como máximo 8 por postulación;
- 5 intentos de acceso por minuto;
- los criterios del filtro de la demostración son ejemplos.

**Cifrado.** Los documentos nuevos se cifran en la aplicación con `APP_KEY`. Eso no acredita el cifrado del disco del VPS, que es de infraestructura. Los CV ya cargados no se transformaron.

## 2. Resultados reales

| Comprobación | Resultado |
|---|---|
| PHPUnit completo | **847 aprobadas, 0 fallidas, 8 omitidas** (`10-…`, con JUnit) |
| Componentes · TypeScript · build · estilo | 149/149 · sin errores · correcto · Pint (63 archivos) y `vp check` (21) correctos (`11-…`) |
| Cypress minero completo (`castor`) | 18 specs, 131 pruebas: **124 aprobadas, 0 fallidas, 7 pendientes** (pantallas heredadas) (`12-…`) |
| Regresión heredada de los specs compartidos (01, 05, 06, 11, 16, 25, 27, 28, 31) | **55 aprobadas, 0 fallidas, 1 pendiente** (el equivalente minero). `.env.e2e` restaurado con el SHA-256 inicial (`13-…`) |
| **Servidor de producción local** (nginx + php-fpm, `docker-compose.prod.yml`, puerto 8280) | Construcción, migración y demo correctas (`03-…` a `05-…`): solo `el-castor`, `APP_ENV=production`, depuración apagada, php-fpm como `www-data`, sin `artisan serve`. |
| Recorrido integrado en producción local, por el puerto publicado (registro → perfil y documentos → postulación → filtro explicado → revisión → evaluación → decisión → historial y avisos → reporte exportado; recepción cerrada; permisos; 360/768/1366 px) | **Primera ejecución: 5/5 en 32 s, sin esperas** (`06-…`).<br>Segunda: pasos 1, 2, 3 y 5 de nuevo sin esperas (`07-…`). El paso 4 no encontró la vacante cuya recepción cerró la primera ejecución, como corresponde: es un límite del guion, no del servidor.<br>En nginx no hubo ningún 5xx ni petición sin respuesta. |

**Las esperas de 60 s por el puerto 8180.** Se observaron con `php artisan serve`. Con nginx y php-fpm, por la misma ruta de puerto publicado, no reaparecieron en dos ejecuciones. No basta para afirmar la causa: se registra como observación.

**Correcciones durante el lote.** Detectadas por las pruebas y corregidas:
- un enum existente (`DocumentType` del CV) que había sobrescrito: se restauró y el nuevo se llama `ApplicationDocumentType`;
- una vista de errores de la prueba;
- un formato heredado que Pint había alterado: se restauró.

**TDD.** RED observado antes de implementar en:
- el portal minero;
- los seeders;
- el traslado de organización;
- el panel de RR. HH.;
- el aviso;
- la IP detrás del proxy.

Otras pruebas (filtro, documentos y exportación) se escribieron junto con el código.

## 3. Cuentas y casos demo

Detalle en [`docs/demo-users.md`](../../demo-users.md).

| Cuenta | Para qué sirve |
|---|---|
| `rrhh@elcastor.test` | Vacantes, filtro, expediente, reportes y avisos. |
| `admin@elcastor.test` | Cuentas internas de El Castor. |
| `postulante.minero1@correo.test` … `minero8` | Postulantes con postulaciones en cada etapa. Los casos del filtro están en «Ayudante de Perforación»:<br>• `minero6`: apto, preseleccionado;<br>• `minero7`: no apto, en evaluación;<br>• `minero8`: sin datos, revisado como apto. |
| Registro en `/register` | Recorrido completo desde cero. |

**Contraseña:** `password` en desarrollo y pruebas. En producción, la que fije `CASTOR_DEMO_PASSWORD` (no se versiona).

## 4. Pendientes antes de cumplir el informe o desplegar

1. **Despliegue en el VPS.** Pendiente de autorización:
   - crear `.env.production` real, con clave y contraseñas nuevas;
   - construir y levantar con `docker-compose.prod.yml`;
   - migrar y sembrar la demo si se decide;
   - añadir el bloque de Caddy;
   - comprobar HTTPS en el dominio.

   Nada de esto se ha hecho ni verificado.
2. **R-11 y R-14.** Falta acreditar el cifrado del disco del servidor. El límite de tamaño de los archivos y el umbral de acceso siguen sin aprobación.
3. **R-23 a R-25.** Pruebas aceptadas por El Castor, rendimiento y publicación con datos conciliados.
4. **Correo.** La recuperación de contraseña necesita un SMTP real en producción (hoy `MAIL_MAILER=array`).
5. **Cuentas y tareas heredadas.** Siguen en la organización escolar, bloqueadas en el flujo minero y pendientes de decisión.
6. **R-26 a R-32.** Capacitación, manuales y soporte: fuera del código.

## 5. Configuración de producción preparada

| Archivo | Para qué |
|---|---|
| `docker/prod/Dockerfile` | Objetivos:<br>• `app`: php-fpm sin dependencias de desarrollo, con assets compilados y usuario `www-data`;<br>• `web`: nginx;<br>• `seeder`: siembra de la demo bajo demanda. |
| `docker/prod/nginx.conf` · `docker/prod/php.ini` · `docker/prod/entrypoint.sh` | nginx: límite de 48 MB, cabeceras de seguridad, archivos ocultos bloqueados y caché de assets. OPcache de producción. Cachés de Laravel al arrancar (sin migrar). |
| `docker-compose.prod.yml` | Proyecto `castor-produccion`, separado de desarrollo:<br>• `web` publicado solo en `127.0.0.1:8180`;<br>• `app`, `queue`, `postgres`, `redis` y `seeder` (perfil `demo`);<br>• volúmenes propios y red `172.31.80.0/24`. |
| `.env.production.example` | Variables de producción sin secretos: `APP_URL` del dominio, `TRUSTED_PROXIES`, cookies seguras, Redis, ML apagado y demo con contraseña propia. |
| `docker/prod/Caddyfile.example` | Bloque de ejemplo para el Caddy del host. No aplicado. |

**Pasos en el servidor** (no ejecutados):

```
cp .env.production.example .env.production   # y completar APP_KEY, contraseñas y CASTOR_DEMO_PASSWORD
docker compose -f docker-compose.prod.yml --env-file .env.production up -d --build --wait
docker compose -f docker-compose.prod.yml --env-file .env.production exec app php artisan migrate --force
docker compose -f docker-compose.prod.yml --env-file .env.production --profile demo run --rm seeder   # opcional, con CASTOR_DEMO_SEED=true
```

El desarrollo (`docker-compose.yml`, puerto 8180 local) y las pruebas no cambian. La validación local usó un `.env.production` propio (ignorado por Git) en el puerto 8280, con HTTP y cookies no seguras porque en local no hay TLS.
