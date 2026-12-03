<?php

namespace App\Services\Applications;

use App\Enums\ApplicationStatus;
use App\Enums\AuditAction;
use App\Enums\CriterionStage;
use App\Exceptions\BusinessRuleException;
use App\Models\Application;
use App\Models\EvaluationCriterion;
use App\Models\InitialEvaluation;
use App\Models\InitialEvaluationScore;
use App\Models\User;
use App\Models\Vacancy;
use App\Services\Assessments\ScoreSheetValidator;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fase 2B (R-20, R-21): mining flow of an application, run by RR. HH.
 *
 *   Postulado → En evaluación inicial (start) → evaluation recorded (record) → Preseleccionado / No preseleccionado
 *   (decide, with a justification).
 *
 * Every step is a human action and is recorded in the stage history (author, date, comment) and the audit trail.
 * There is no automatic threshold: the scores inform the decision, they never take it. The decision requires a
 * completed initial evaluation. Each step locks the application row, so a resubmission cannot record it twice.
 * Closing the reception of the vacancy does not stop the evaluation of those who already applied.
 */
class InitialEvaluationService
{
    public const MIN_JUSTIFICATION = 10;

    public function __construct(
        private readonly ApplicationStageService $stages,
        private readonly ScoreSheetValidator $validator,
        private readonly AuditLogger $audit,
    ) {}

    public function start(Application $application, User $hr, ?string $comment = null): Application
    {
        $this->ensureMiningFlow($application);

        return DB::transaction(function () use ($application, $hr, $comment): Application {
            $locked = $this->lock($application);

            if ($locked->status !== ApplicationStatus::Submitted) {
                throw new BusinessRuleException('La evaluación inicial ya se inició para esta postulación.', 'workflow');
            }

            return $this->stages->transition($locked, ApplicationStatus::InitialEvaluation, $hr, $comment);
        });
    }

    /**
     * @param  array<int|string, array{score: mixed, comment?: string|null}>  $scores  keyed by criterion id
     */
    public function record(Application $application, User $hr, array $scores, ?string $observations): InitialEvaluation
    {
        $this->ensureMiningFlow($application);

        try {
            return DB::transaction(function () use ($application, $hr, $scores, $observations): InitialEvaluation {
                $locked = $this->lock($application);
                $vacancy = Vacancy::query()->withoutGlobalScopes()->findOrFail($locked->vacancy_id);

                if ($vacancy->isClosed()) {
                    throw new BusinessRuleException('La convocatoria está cerrada; no se pueden registrar evaluaciones.', 'workflow');
                }

                if (InitialEvaluation::query()->withoutGlobalScopes()->where('application_id', $locked->id)->exists()) {
                    throw new BusinessRuleException('La evaluación inicial de esta postulación ya fue registrada.', 'workflow');
                }

                if ($locked->status !== ApplicationStatus::InitialEvaluation) {
                    throw new BusinessRuleException('Inicie la evaluación inicial antes de registrar los puntajes.', 'workflow');
                }

                $definitions = EvaluationCriterion::definitionsFor($vacancy->id, CriterionStage::Evaluation);

                if ($definitions === []) {
                    throw new BusinessRuleException('La vacante no tiene criterios de evaluación configurados.', 'workflow');
                }

                $errors = $this->validator->validate($definitions, array_map(
                    fn ($entry) => is_array($entry) ? ($entry['score'] ?? null) : null,
                    $scores,
                ));

                if ($errors !== []) {
                    throw ValidationException::withMessages(
                        collect($errors)->mapWithKeys(fn (string $message, int $id) => ["scores.{$id}.score" => $message])->all(),
                    );
                }

                $evaluation = new InitialEvaluation;
                $evaluation->forceFill([
                    'organization_id' => $locked->organization_id,
                    'application_id' => $locked->id,
                    'evaluated_by' => $hr->id,
                    'observations' => $observations,
                    'completed_at' => now(),
                ])->save();

                foreach (array_keys($definitions) as $criterionId) {
                    $score = new InitialEvaluationScore;
                    $score->forceFill([
                        'organization_id' => $locked->organization_id,
                        'initial_evaluation_id' => $evaluation->id,
                        'evaluation_criterion_id' => $criterionId,
                        'score' => (float) $scores[$criterionId]['score'],
                        'comment' => $scores[$criterionId]['comment'] ?? null,
                    ])->save();
                }

                // SEG-04: identifiers and counts only; the scores and observations stay in their own tables.
                $this->audit->record(AuditAction::InitialEvaluationRecorded, $locked, ['criteria' => count($definitions)], $hr);

                return $evaluation;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleException('La evaluación inicial de esta postulación ya fue registrada.', 'workflow');
        }
    }

    public function decide(Application $application, User $hr, ApplicationStatus $decision, string $justification): Application
    {
        $this->ensureMiningFlow($application);

        if (! in_array($decision, [ApplicationStatus::Preselected, ApplicationStatus::NotPreselected], true)) {
            throw new BusinessRuleException('La decisión debe ser «Preseleccionado» o «No preseleccionado».', 'decision');
        }

        if (mb_strlen(trim($justification)) < self::MIN_JUSTIFICATION) {
            throw new BusinessRuleException('La justificación es obligatoria y debe tener al menos '.self::MIN_JUSTIFICATION.' caracteres.', 'justification');
        }

        return DB::transaction(function () use ($application, $hr, $decision, $justification): Application {
            $locked = $this->lock($application);

            if (in_array($locked->status, [ApplicationStatus::Preselected, ApplicationStatus::NotPreselected], true)) {
                throw new BusinessRuleException('La preselección de esta postulación ya fue decidida.', 'workflow');
            }

            if ($locked->status !== ApplicationStatus::InitialEvaluation
                || ! InitialEvaluation::query()->withoutGlobalScopes()->where('application_id', $locked->id)->exists()) {
                throw new BusinessRuleException('Registre la evaluación inicial antes de decidir la preselección.', 'workflow');
            }

            return $this->stages->transition($locked, $decision, $hr, trim($justification));
        });
    }

    private function ensureMiningFlow(Application $application): void
    {
        if (! $application->isMining()) {
            throw new BusinessRuleException('Esta postulación pertenece al flujo heredado y no admite cambios en la versión minera.', 'workflow');
        }
    }

    private function lock(Application $application): Application
    {
        return Application::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($application->getKey());
    }
}
