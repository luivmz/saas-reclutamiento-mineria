<?php

namespace App\Services\Applications;

use App\Enums\ApplicationDocumentType;
use App\Enums\ApplicationFlow;
use App\Enums\ApplicationStatus;
use App\Enums\AuditAction;
use App\Enums\ScreeningOrigin;
use App\Enums\UserRole;
use App\Exceptions\BusinessRuleException;
use App\Models\Application;
use App\Models\ApplicationStageHistory;
use App\Models\CandidateProfile;
use App\Models\User;
use App\Models\Vacancy;
use App\Notifications\ApplicationReceivedNotification;
use App\Notifications\NewApplicationForHumanResourcesNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Documents\ApplicationDocumentService;
use App\Services\Screening\ScreeningService;
use App\Support\MiningFlow;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * RF-10 and RF-11: register an application and confirm it to the candidate.
 */
class ApplicationService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ApplicationDocumentService $documents,
        private readonly ScreeningService $screening,
    ) {}

    /**
     * @param  array<string, UploadedFile>  $documents  attachments of the application, keyed by ApplicationDocumentType value (R-15)
     */
    public function apply(User $candidate, Vacancy $vacancy, array $documents = []): Application
    {
        try {
            [$application, $locked] = DB::transaction(function () use ($candidate, $vacancy): array {
                $locked = Vacancy::query()->withoutGlobalScopes()->with('organization:id,name')->lockForUpdate()->findOrFail($vacancy->getKey());

                if (! $locked->acceptsApplications()) {
                    throw new BusinessRuleException('La convocatoria no está abierta a postulaciones.');
                }

                // In the mining version only the calls of the mining flow receive applications; the inherited
                // vacancies are history.
                if (MiningFlow::enabled() && ! $locked->isDirect()) {
                    throw new BusinessRuleException('Esta convocatoria pertenece al flujo heredado y no recibe postulaciones en la versión minera.');
                }

                $profile = CandidateProfile::query()->with('latestCv')->where('user_id', $candidate->id)->first();

                if ($profile === null || ! $profile->isComplete()) {
                    throw new BusinessRuleException('Complete su perfil de postulante antes de postular.');
                }

                if ($profile->latestCv === null) {
                    throw new BusinessRuleException('Cargue su CV en formato PDF antes de postular.');
                }

                if ($this->alreadyApplied($candidate, $locked)) {
                    throw new BusinessRuleException('Ya registró una postulación para esta vacante.');
                }

                $application = new Application;
                $application->forceFill([
                    'organization_id' => $locked->organization_id,
                    'vacancy_id' => $locked->id,
                    'candidate_id' => $candidate->id,
                    'candidate_document_id' => $profile->latestCv->id,
                    'status' => ApplicationStatus::Submitted,
                    // Fase 2B: explicit flow. In the mining version every new application follows the mining flow.
                    'flujo' => MiningFlow::enabled() ? ApplicationFlow::Mining : ApplicationFlow::Legacy,
                    'applied_at' => now(),
                    'stage_changed_at' => now(),
                ])->save();

                $history = new ApplicationStageHistory;
                $history->forceFill([
                    'organization_id' => $application->organization_id,
                    'application_id' => $application->id,
                    'from_status' => null,
                    'to_status' => ApplicationStatus::Submitted,
                    'changed_by' => $candidate->id,
                ])->save();

                $this->audit->record(AuditAction::ApplicationSubmitted, $application, ['vacancy' => $locked->code], $candidate);

                return [$application, $locked];
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleException('Ya registró una postulación para esta vacante.');
        }

        // Lote funcional: the documents sent with the application, then the deterministic filter (R-18) with them.
        // Neither changes the stage; the result is internal to RR. HH.
        foreach ($documents as $type => $file) {
            $this->documents->attach($application, $candidate, ApplicationDocumentType::from($type), $file);
        }

        $this->screening->classify($application, ScreeningOrigin::Application);

        $candidate->notify(new ApplicationReceivedNotification($application, $locked->title, $locked->organization->name));

        // Lote funcional (R-17): internal notice to the active RR. HH. accounts of the vacancy's organization.
        if (MiningFlow::enabled()) {
            Notification::send(
                User::query()->where('organization_id', $locked->organization_id)
                    ->where('role', UserRole::HumanResources)->active()->get(),
                new NewApplicationForHumanResourcesNotification($application, $locked->code, $locked->title),
            );
        }

        return $application;
    }

    private function alreadyApplied(User $candidate, Vacancy $vacancy): bool
    {
        return Application::query()
            ->withoutGlobalScopes()
            ->where('vacancy_id', $vacancy->id)
            ->where('candidate_id', $candidate->id)
            ->exists();
    }
}
