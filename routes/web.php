<?php

use App\Http\Controllers\Administration\UserAdministrationController;
use App\Http\Controllers\Applications\ApplicationController;
use App\Http\Controllers\Applications\ApplicationStageController;
use App\Http\Controllers\Applications\InitialEvaluationController;
use App\Http\Controllers\Applications\ScreeningController;
use App\Http\Controllers\Applications\VacancyApplicationController;
use App\Http\Controllers\Assessments\AssessmentAssignmentController;
use App\Http\Controllers\Assessments\AssessmentScheduleController;
use App\Http\Controllers\Assessments\EvaluationController;
use App\Http\Controllers\Assessments\InterviewController;
use App\Http\Controllers\Audit\AuditLogController;
use App\Http\Controllers\Candidates\ApplyController;
use App\Http\Controllers\Candidates\CandidateApplicationController;
use App\Http\Controllers\Candidates\CandidateApplicationDocumentController;
use App\Http\Controllers\Candidates\CandidateCvController;
use App\Http\Controllers\Candidates\CandidateProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Documents\ApplicationDocumentDownloadController;
use App\Http\Controllers\Documents\CandidateDocumentDownloadController;
use App\Http\Controllers\Evidence\ApplicationEvidenceController;
use App\Http\Controllers\Evidence\EvidenceItemController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\JobRequests\JobRequestController;
use App\Http\Controllers\JobRequests\JobRequestTransitionController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PublicVacancyController;
use App\Http\Controllers\Reports\RecruitmentReportController;
use App\Http\Controllers\Reports\RecruitmentReportExportController;
use App\Http\Controllers\Selection\FinalDecisionController;
use App\Http\Controllers\Selection\SelectionRegistrationController;
use App\Http\Controllers\Selection\VacancyClosureController;
use App\Http\Controllers\Selection\VacancyComparisonController;
use App\Http\Controllers\Vacancies\VacancyController;
use App\Http\Controllers\Vacancies\VacancyOperationalRiskController;
use App\Http\Controllers\Vacancies\VacancyPublicationController;
use App\Http\Controllers\Vacancies\VacancyReceptionController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('empleos', [PublicVacancyController::class, 'index'])->name('jobs.index');
Route::get('empleos/{vacancy}', [PublicVacancyController::class, 'show'])->whereNumber('vacancy')->name('jobs.show');

Route::middleware(['auth'])->group(function () {
    // Rediseño de El Castor: el panel calcula indicadores permitidos para cada rol.
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('notificaciones', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notificaciones/leer-todas', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::post('notificaciones/{notification}/leer', [NotificationController::class, 'markAsRead'])->whereUuid('notification')->name('notifications.read');

    Route::get('documentos/{document}/descargar', CandidateDocumentDownloadController::class)->name('documents.download');

    // RF-01 a RF-04 (flujo heredado). Fase 2B: fuera de la versión minera; RR. HH. crea las vacantes directamente.
    Route::middleware('flujo.heredado')->group(function () {
        Route::resource('requerimientos', JobRequestController::class)
            ->except('destroy')
            ->parameters(['requerimientos' => 'jobRequest'])
            ->names('job-requests');

        Route::controller(JobRequestTransitionController::class)
            ->prefix('requerimientos/{jobRequest}')
            ->name('job-requests.')
            ->group(function () {
                Route::post('enviar', 'submit')->name('submit');
                Route::post('observar', 'observe')->name('observe');
                Route::post('validar', 'validate')->name('validate');
                Route::post('decision', 'decide')->name('decide');
            });
    });

    // RF-05 a RF-07
    Route::resource('vacantes', VacancyController::class)
        ->except('destroy')
        ->parameters(['vacantes' => 'vacancy'])
        ->names('vacancies');

    Route::post('vacantes/{vacancy}/publicar', VacancyPublicationController::class)->name('vacancies.publish');

    // Fase 2B (R-06): cierre de la recepción de postulaciones; la evaluación de quienes ya postularon continúa.
    Route::post('vacantes/{vacancy}/cerrar-recepcion', VacancyReceptionController::class)->name('vacancies.reception.close');

    // Fase 16: riesgo operacional del proceso. Experimental, informativo y
    // limitado a RR. HH. y Aprobador de la misma organizacion.
    // Fase 2B: ML-01 trata el proceso heredado; fuera de la versión minera.
    Route::get('vacantes/{vacancy}/riesgo-operacional', VacancyOperationalRiskController::class)
        ->middleware('flujo.heredado')
        ->name('vacancies.operational-risk');

    // RF-08 a RF-11 (postulante)
    Route::post('empleos/{vacancy}/postular', ApplyController::class)->whereNumber('vacancy')->name('jobs.apply');

    Route::middleware('role:postulante')->group(function () {
        Route::get('mi-perfil', [CandidateProfileController::class, 'edit'])->name('candidate.profile.edit');
        Route::put('mi-perfil', [CandidateProfileController::class, 'update'])->name('candidate.profile.update');
        Route::post('mi-perfil/cv', CandidateCvController::class)->name('candidate.cv.store');
        Route::get('mis-postulaciones', [CandidateApplicationController::class, 'index'])->name('candidate.applications.index');
        Route::get('mis-postulaciones/{application}', [CandidateApplicationController::class, 'show'])->name('candidate.applications.show');
        // Lote funcional (R-15): documentos que el postulante añade a su postulación.
        Route::post('mis-postulaciones/{application}/documentos', CandidateApplicationDocumentController::class)->name('candidate.applications.documents.store');
    });

    // Lote funcional (R-16): descarga autorizada de un documento adjunto (propietario o RR. HH. de la organización).
    Route::get('documentos-postulacion/{document}/descargar', ApplicationDocumentDownloadController::class)->name('application-documents.download');

    // RF-12 a RF-15
    Route::get('vacantes/{vacancy}/postulaciones', VacancyApplicationController::class)->name('vacancies.applications.index');
    Route::get('postulaciones/{application}', ApplicationController::class)->name('applications.show');

    // Fase 2B (R-20, R-21): flujo minero de la postulación, solo RR. HH. de la organización.
    Route::controller(InitialEvaluationController::class)
        ->prefix('postulaciones/{application}')
        ->name('applications.initial-evaluation.')
        ->group(function () {
            Route::post('evaluacion-inicial/iniciar', 'start')->name('start');
            Route::post('evaluacion-inicial', 'store')->name('store');
            Route::post('preseleccion', 'decide')->name('decide');
        });

    // Lote funcional (R-18, R-19): recálculo explícito del filtro y revisión manual, solo RR. HH. de la organización.
    Route::controller(ScreeningController::class)
        ->prefix('postulaciones/{application}/filtro')
        ->name('applications.screening.')
        ->group(function () {
            Route::post('recalcular', 'recalculate')->name('recalculate');
            Route::post('revision', 'review')->name('review');
        });

    // Flujo heredado (RF-13 a RF-25): preselección previa, evaluaciones con evaluador, entrevistas, ranking, decisión
    // final, selección y cierre con selección. Fase 2B: fuera de la versión minera (404); se conservan el código y el
    // historial.
    Route::middleware('flujo.heredado')->group(function () {
        Route::controller(ApplicationStageController::class)
            ->prefix('postulaciones/{application}')
            ->name('applications.')
            ->group(function () {
                Route::post('preseleccionar', 'shortlist')->name('shortlist');
                Route::post('descartar', 'discard')->name('discard');
                Route::post('etapa', 'change')->name('stage');
            });

        // RF-16 a RF-19
        Route::post('postulaciones/{application}/evaluaciones', [AssessmentScheduleController::class, 'evaluation'])->name('applications.evaluations.store');
        Route::post('postulaciones/{application}/entrevistas', [AssessmentScheduleController::class, 'interview'])->name('applications.interviews.store');

        Route::get('mis-evaluaciones', AssessmentAssignmentController::class)->middleware('role:evaluador')->name('assessments.index');

        Route::get('evaluaciones/{evaluation}', [EvaluationController::class, 'show'])->name('evaluations.show');
        Route::post('evaluaciones/{evaluation}/resultados', [EvaluationController::class, 'recordResult'])->name('evaluations.results.store');
        Route::get('entrevistas/{interview}', [InterviewController::class, 'show'])->name('interviews.show');
        Route::post('entrevistas/{interview}/resultados', [InterviewController::class, 'recordResult'])->name('interviews.results.store');

        // RF-20 a RF-25
        Route::get('vacantes/{vacancy}/comparacion', VacancyComparisonController::class)->name('vacancies.comparison');
        Route::post('vacantes/{vacancy}/decision', FinalDecisionController::class)->name('vacancies.decision.store');
        Route::post('vacantes/{vacancy}/seleccion', SelectionRegistrationController::class)->name('vacancies.selection.store');
        Route::post('vacantes/{vacancy}/cerrar', VacancyClosureController::class)->name('vacancies.close');
    });

    // Fase 2A (R-09, R-10): cuentas internas de la organización, solo para su administrador. El rol se exige aquí y
    // de nuevo en UserPolicy; una cuenta de otra organización responde 404 (UserAdministrationService::find).
    Route::middleware('role:administrador')
        ->prefix('administracion/usuarios')
        ->name('admin.users.')
        ->controller(UserAdministrationController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('crear', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('{managedUser}/editar', 'edit')->name('edit');
            Route::put('{managedUser}', 'update')->name('update');
            Route::post('{managedUser}/desactivar', 'deactivate')->name('deactivate');
            Route::post('{managedUser}/reactivar', 'reactivate')->name('reactivate');
        });

    // RF-27 (solo lectura)
    Route::get('auditoria', [AuditLogController::class, 'index'])->name('audit.index');

    // RF-28 (candidato): reportes operativos del proceso, solo lectura y agregados.
    Route::get('reportes', RecruitmentReportController::class)->name('reports.index');
    // Lote funcional (R-22): exportación CSV con los mismos filtros y permisos que el listado.
    Route::get('reportes/exportar', RecruitmentReportExportController::class)->name('reports.export');

    // EXPERIMENTAL (rama local exp/evidencias-ml02): flujo de evidencias ficticias y ayuda documental ML-02.
    // Responde 404 salvo con EXPERIMENTAL_EVIDENCIAS=true (config/experimental.php). No es la integración formal
    // en el SaaS, que sigue condicionada a la G0 real, un ADR y la decisión N5 (EI-23). F37-SBX sigue BLOQUEADA.
    Route::middleware('experimental:evidencias')->group(function () {
        Route::get('postulaciones/{application}/evidencias', [ApplicationEvidenceController::class, 'index'])->name('applications.evidence.index');
        Route::get('postulaciones/{application}/evidencias/historial', [ApplicationEvidenceController::class, 'history'])->name('applications.evidence.history');
        Route::post('postulaciones/{application}/evidencias', [ApplicationEvidenceController::class, 'store'])->name('applications.evidence.store');

        Route::controller(EvidenceItemController::class)
            ->prefix('evidencias/{evidence}')
            ->name('evidence.')
            ->group(function () {
                Route::post('enlaces', 'link')->name('link');
                Route::delete('enlaces/{criterion}', 'unlink')->whereNumber('criterion')->name('unlink');
                Route::post('revision', 'review')->name('review');
                Route::post('correccion', 'correct')->name('correct');
                Route::post('retiro', 'withdraw')->name('withdraw');
            });
    });
});

require __DIR__.'/settings.php';
