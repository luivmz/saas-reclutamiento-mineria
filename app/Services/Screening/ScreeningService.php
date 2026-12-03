<?php

namespace App\Services\Screening;

use App\Enums\AuditAction;
use App\Enums\ScreeningOrigin;
use App\Enums\ScreeningResult;
use App\Exceptions\BusinessRuleException;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ApplicationScreening;
use App\Models\CandidateProfile;
use App\Models\ScreeningReview;
use App\Models\User;
use App\Models\Vacancy;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Filtro determinista de requisitos mínimos (R-18) y su revisión manual (R-19).
 *
 * - Cada criterio configurado da «cumple», «no cumple» o «sin información». El resultado es «No apto» si alguno no se
 *   cumple, «Sin datos suficientes» si falta información y ninguno se incumple, y «Apto» si todos se cumplen. Sin
 *   criterios configurados no hay resultado.
 * - El resultado se guarda aparte, con la instantánea de los criterios y la explicación: no cambia la etapa, no descarta
 *   y no impide evaluar. El postulante nunca lo recibe.
 * - Un recálculo es explícito (RR. HH.) y añade un resultado nuevo; el anterior se conserva.
 * - La revisión manual conserva el resultado previo, el responsable, la fecha y la justificación.
 */
class ScreeningService
{
    public const MIN_JUSTIFICATION = 10;

    public const MET = 'cumple';

    public const UNMET = 'no_cumple';

    public const UNKNOWN = 'sin_informacion';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Classification on application (automatic) or on an explicit recalculation by RR. HH.
     */
    public function classify(Application $application, ScreeningOrigin $origin, ?User $by = null): ?ApplicationScreening
    {
        $vacancy = Vacancy::query()->withoutGlobalScopes()->findOrFail($application->vacancy_id);
        $criteria = FilterCriteria::fromArray($vacancy->filter_criteria);

        if ($criteria->isEmpty()) {
            if ($origin === ScreeningOrigin::Recalculation) {
                throw new BusinessRuleException('La vacante no tiene criterios mínimos de filtro configurados.');
            }

            return null;
        }

        $profile = CandidateProfile::query()->where('user_id', $application->candidate_id)->first();
        $attached = ApplicationDocument::query()->withoutGlobalScopes()
            ->where('application_id', $application->id)
            ->pluck('type')
            ->map(fn ($type) => $type->value)
            ->all();

        $details = [];

        if ($criteria->educationMin !== null) {
            $actual = $profile?->education_level;
            $details[] = [
                'key' => 'education_min',
                'label' => 'Formación mínima',
                'expected' => $criteria->educationMin->label(),
                'actual' => $actual?->label() ?? 'No declarada',
                'outcome' => $actual === null ? self::UNKNOWN
                    : ($actual->rank() >= $criteria->educationMin->rank() ? self::MET : self::UNMET),
            ];
        }

        if ($criteria->experienceMinYears !== null) {
            $actual = $profile?->years_of_experience;
            $details[] = [
                'key' => 'experience_min_years',
                'label' => 'Experiencia mínima',
                'expected' => $this->years($criteria->experienceMinYears),
                'actual' => $actual === null ? 'No declarada' : $this->years((int) $actual),
                'outcome' => $actual === null ? self::UNKNOWN
                    : ((int) $actual >= $criteria->experienceMinYears ? self::MET : self::UNMET),
            ];
        }

        foreach ($criteria->requiredDocuments as $type) {
            $present = in_array($type->value, $attached, true);
            $details[] = [
                'key' => 'document:'.$type->value,
                'label' => 'Documento obligatorio',
                'expected' => $type->label(),
                'actual' => $present ? 'Adjuntado' : 'No adjuntado',
                'outcome' => $present ? self::MET : self::UNKNOWN,
            ];
        }

        $outcomes = array_column($details, 'outcome');
        $result = match (true) {
            in_array(self::UNMET, $outcomes, true) => ScreeningResult::NotApt,
            in_array(self::UNKNOWN, $outcomes, true) => ScreeningResult::InsufficientData,
            default => ScreeningResult::Apt,
        };

        $screening = new ApplicationScreening;
        $screening->forceFill([
            'organization_id' => $application->organization_id,
            'application_id' => $application->id,
            'result' => $result,
            'criteria_version' => $vacancy->filter_version,
            'criteria' => $criteria->toArray(),
            'details' => $details,
            'origin' => $origin,
            'computed_by' => $by?->id,
        ])->save();

        $this->audit->record(AuditAction::ScreeningComputed, $application, [
            'result' => $result->value,
            'origin' => $origin->value,
            'criteria_version' => $vacancy->filter_version,
        ], $by);

        return $screening;
    }

    public function recalculate(Application $application, User $hr): ApplicationScreening
    {
        return DB::transaction(function () use ($application, $hr): ApplicationScreening {
            Application::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($application->id);

            return $this->classify($application, ScreeningOrigin::Recalculation, $hr)
                ?? throw new BusinessRuleException('La vacante no tiene criterios mínimos de filtro configurados.');
        });
    }

    public function review(Application $application, User $hr, ScreeningResult $result, string $justification): ScreeningReview
    {
        $justification = trim($justification);

        if (! in_array($result, ScreeningResult::reviewable(), true)) {
            throw new BusinessRuleException('La revisión debe ser «Apto» o «No apto».', 'result');
        }

        if (mb_strlen($justification) < self::MIN_JUSTIFICATION) {
            throw new BusinessRuleException('La justificación es obligatoria y debe tener al menos '.self::MIN_JUSTIFICATION.' caracteres.', 'justification');
        }

        return DB::transaction(function () use ($application, $hr, $result, $justification): ScreeningReview {
            Application::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($application->id);
            [$screening, $review] = $this->current($application);

            if ($screening === null) {
                throw new BusinessRuleException('La postulación no tiene un resultado del filtro que revisar.');
            }

            $previous = $review?->result ?? $screening->result;

            if ($previous === $result) {
                throw new BusinessRuleException('El resultado revisado es igual al vigente: no hay nada que corregir.', 'result');
            }

            $new = new ScreeningReview;
            $new->forceFill([
                'organization_id' => $application->organization_id,
                'application_id' => $application->id,
                'application_screening_id' => $screening->id,
                'previous_result' => $previous,
                'result' => $result,
                'justification' => $justification,
                'reviewed_by' => $hr->id,
            ])->save();

            $this->audit->record(AuditAction::ScreeningReviewed, $application, [
                'previous_result' => $previous->value,
                'result' => $result->value,
            ], $hr);

            return $new;
        });
    }

    /**
     * The latest result and, if RR. HH. reviewed it, its latest review.
     *
     * @return array{0: ApplicationScreening|null, 1: ScreeningReview|null}
     */
    public function current(Application $application): array
    {
        $screening = ApplicationScreening::query()->withoutGlobalScopes()
            ->where('application_id', $application->id)
            ->latest('id')
            ->first();

        $review = $screening === null ? null : ScreeningReview::query()->withoutGlobalScopes()
            ->where('application_screening_id', $screening->id)
            ->latest('id')
            ->first();

        return [$screening, $review];
    }

    public function effectiveResult(Application $application): ?ScreeningResult
    {
        [$screening, $review] = $this->current($application);

        return $review?->result ?? $screening?->result;
    }

    private function years(int $years): string
    {
        return $years === 1 ? '1 año' : "{$years} años";
    }
}
