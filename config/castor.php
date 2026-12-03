<?php

/*
|--------------------------------------------------------------------------
| El Castor: versión minera del flujo de reclutamiento (Fase 2B)
|--------------------------------------------------------------------------
|
| flujo_minero = true (valor por omisión y siempre en producción, ver App\Support\MiningFlow):
|   - tres roles operativos: administrador, RR. HH. y postulante. Solicitante, aprobador y evaluador no operan;
|   - RR. HH. crea y publica vacantes directamente, registra la evaluación inicial y decide la preselección;
|   - requerimientos, evaluaciones con evaluador, entrevistas, ranking, decisión final, selección, cierre con
|     selección y riesgo operacional (ML-01) quedan bloqueados en el servidor (404), con su código e historial
|     conservados.
|
| flujo_minero = false solo existe para ejecutar la regresión del código heredado conservado (PHPUnit y la suite
| Cypress «heredada») en entornos que no son de producción.
|
*/

return [
    'flujo_minero' => filter_var(env('CASTOR_FLUJO_MINERO', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,

    /*
    | Documentos adjuntos a la postulación (R-15, R-16). El informe pide respetar «la lista de formatos y tamaños
    | aprobada», pero no la fija: estos valores son una configuración explícita del equipo, no una aprobación de
    | El Castor (supuesto registrado en el informe del lote). PDF e imágenes, hasta 5 MB cada uno, como el CV.
    */
    'documents' => [
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
        'max_kb' => (int) env('CASTOR_DOCUMENT_MAX_KB', 5120),
        'max_per_application' => (int) env('CASTOR_DOCUMENTS_PER_APPLICATION', 8),
    ],

    /*
    | Límite de intentos fallidos de acceso (R-08). El informe deja el umbral para la etapa de requisitos y no hay un
    | valor aprobado (D-06): se configura aquí. Por omisión, 5 intentos por minuto para cada correo y dirección IP.
    */
    'login' => [
        'max_attempts' => max(1, (int) env('CASTOR_LOGIN_MAX_ATTEMPTS', 5)),
        'decay_minutes' => max(1, (int) env('CASTOR_LOGIN_DECAY_MINUTES', 1)),
    ],

    /*
    | Datos demo en producción. Los seeders demo nunca se ejecutan en producción salvo que se habilite expresamente y se
    | indique una contraseña demo propia (nunca la de desarrollo). Ver docs/DireccionProyectos/.../DESPLIEGUE.
    */
    'demo' => [
        'allow_in_production' => filter_var(env('CASTOR_DEMO_SEED', false), FILTER_VALIDATE_BOOL),
        'password' => env('CASTOR_DEMO_PASSWORD'),
    ],
];
