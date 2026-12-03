# Nota de correcciones a la auditoría de adaptación

**Fecha:** 29/11/2026, durante la Fase 1.

**Alcance.** Esta nota corrige y precisa dos entregables del 29/11/2026: [`REPORTE_ADAPTACION_MINERIA.md`](REPORTE_ADAPTACION_MINERIA.md) y [`MATRIZ_BRECHAS_MINERIA.csv`](MATRIZ_BRECHAS_MINERIA.csv). **Esos archivos no se modifican.** Donde contradigan esta nota, prevalece la nota.

## C-A1 · R-25: una demo local no cumple el requisito

- **Qué decía la auditoría:**
  - La matriz asigna a R-25 «P0 si D-01 exige publicación; si no, P1».
  - La recomendación de D-01 (§9) propone una demo local si la entrega es inminente.
  - El plan (T5.4) marca la publicación como opcional si D-01 no la exige.
- **Corrección:**
  - R-25 es un requisito explícito del informe: matriz de requisitos, §2.5, R-25, prioridad «Alta» del solicitante. Lo respaldan el hito H6 y el paquete 5.1 de la EDT.
  - Exige publicar en **producción**, con datos conciliados y pruebas de humo superadas **antes de la capacitación**.
  - Una demo local, aunque sea reproducible, **no cumple R-25** ni el hito H6. Si la entrega se hace en local, R-25 se declara **NO CUMPLIDO**, con su causa, y no «cumplido de forma alternativa».
  - D-01 decide solo **cuándo y cómo** se intenta la publicación. No decide si el requisito es obligatorio.

## C-A2 · Visibilidad del repositorio: público, pero el informe exige privado

- **Qué decía la auditoría:** ENT-04 figuraba como «NO VERIFICADO» porque no se pudo consultar GitHub.
- **Dato nuevo:** según la captura de GitHub aportada por el equipo, `github.com/luivmz/saas-reclutamiento-mineria` es **público**. No se volvió a comprobar por API en esta fase.
- **Corrección:**
  - ENT-04 pasa a **BRECHA**. El informe exige un «repositorio privado con acceso por roles» (§6.5, tabla de recursos tecnológicos, T60).
  - **En esta fase no se cambia la visibilidad.** La decisión es del equipo.
- **Precaución mientras siga siendo público:**
  - No versionar el DOCX del informe, datos personales de los integrantes ni evidencias con información sensible. Todo lo que se publique quedará expuesto.
  - Los datos de la aplicación deben seguir siendo ficticios.

## C-A3 · El porcentaje de reutilización no está medido

- **Qué decía la auditoría:** el resumen ejecutivo del reporte afirma que la adaptación «es viable reutilizando entre el 60 % y el 70 % del flujo».
- **Corrección:**
  - Esa cifra fue una **estimación cualitativa del auditor**, sin métrica ni medición. **Se retira como dato.**
  - Lo que sí está respaldado es la clasificación por requisito de la matriz: IMPLEMENTADO-NO-VERIFICADO, PARCIAL, AUSENTE, etc.
  - Si se necesita una cifra, hay que definir antes una métrica. Por ejemplo: requisitos de software cuyo módulo existente se conserva sin cambios funcionales, sobre el total de requisitos de software. O bien las líneas y archivos tocados al terminar la adaptación.
  - Esa cifra se calcularía después de la adaptación, no antes.

## C-A4 · Prioridad de implementación y obligatoriedad son conceptos distintos

- **Precisión:**
  - La columna «Prioridad» de la matriz (P0 a P3) es el **orden de trabajo y el riesgo para la entrega** que propone el auditor.
  - **No indica si el compromiso es obligatorio.**
- **Obligatoriedad:**
  - Todos los compromisos con ID R-xx, OBJ-x, ALC-xx y ENT-xx proceden del informe y **son obligatorios** para declarar el cumplimiento completo, sea cual sea su P.
  - Por ejemplo, R-28 (encuesta de satisfacción) tiene P3 y sigue siendo un requisito del informe.
  - La prioridad propia del informe es la del solicitante («Alta» o «Media» en la matriz de requisitos, §2.5). Tampoco convierte en opcional a un requisito «Media».
- **Lo que no es obligatorio por el informe:**
  - Los ENC-xx son requisitos del encargo del equipo.
  - Los REC-xx son recomendaciones.
- **Lectura correcta de «I/O» en el plan (§7 del reporte):** «I» significa indispensable para una entrega mínima defendible. «O» no significa que el informe lo excluya. Cuando una tarea «O» corresponde a un R-xx, su ausencia sigue siendo un incumplimiento que hay que declarar.
- **Propuesta para una próxima versión de la matriz, sin aplicar ahora:** separar dos columnas, «Obligatoriedad (informe / encargo / recomendación)» y «Prioridad de implementación (P0 a P3)».
