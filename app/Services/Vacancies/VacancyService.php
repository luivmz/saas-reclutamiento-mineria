<?php

namespace App\Services\Vacancies;

use App\Enums\AuditAction;
use App\Enums\CriterionStage;
use App\Enums\JobRequestStatus;
use App\Enums\VacancyStatus;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\InvalidStateTransition;
use App\Models\EvaluationCriterion;
use App\Models\JobProfile;
use App\Models\JobRequest;
use App\Models\User;
use App\Models\Vacancy;
use App\Services\Audit\AuditLogger;
use App\Services\Screening\FilterCriteria;
use App\Services\Support\SequentialCodeGenerator;
use Illuminate\Support\Facades\DB;

/**
 * RF-05 to RF-07: vacancy profile, criteria, configuration and publication.
 */
class VacancyService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SequentialCodeGenerator $codes,
        private readonly VacancyValidator $validator,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, string>  $profile
     * @param  list<array<string, mixed>>  $criteria
     */
    public function create(User $hr, JobRequest $jobRequest, array $attributes, array $profile, array $criteria): Vacancy
    {
        if ($jobRequest->status !== JobRequestStatus::Approved) {
            throw new BusinessRuleException('La vacante solo puede generarse desde un requerimiento aprobado.', 'job_request_id');
        }

        if ($jobRequest->vacancy()->exists()) {
            throw new BusinessRuleException('El requerimiento ya tiene una vacante asociada.', 'job_request_id');
        }

        return DB::transaction(function () use ($hr, $jobRequest, $attributes, $profile, $criteria): Vacancy {
            $vacancy = new Vacancy($attributes);
            $vacancy->organization_id = $jobRequest->organization_id;
            $vacancy->job_request_id = $jobRequest->id;
            // Fase 2B: the area of an inherited vacancy is the one of its job request (public filter by area, R-07).
            $vacancy->area = $jobRequest->area;
            $vacancy->created_by = $hr->id;
            $vacancy->code = $this->codes->next(Vacancy::class, 'VAC', $jobRequest->organization_id);
            $vacancy->status = VacancyStatus::Draft;
            $vacancy->save();

            $this->saveProfile($vacancy, $profile);
            $this->syncCriteria($vacancy, $criteria);

            $this->audit->record(AuditAction::VacancyCreated, $vacancy, [
                'code' => $vacancy->code,
                'job_request' => $jobRequest->code,
                // GAP-01: el plazo objetivo queda en la bitacora desde su
                // primer valor, para que su inmutabilidad posterior sea
                // comprobable y no solo declarada.
                'target_completion_at' => $vacancy->target_completion_at?->toIso8601String(),
            ], $hr);

            return $vacancy;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, string>  $profile
     * @param  list<array<string, mixed>>  $criteria
     */
    public function update(Vacancy $vacancy, User $hr, array $attributes, array $profile, array $criteria): Vacancy
    {
        if ($vacancy->status !== VacancyStatus::Draft) {
            throw new BusinessRuleException('Solo se puede configurar una vacante en borrador.');
        }

        return DB::transaction(function () use ($vacancy, $hr, $attributes, $profile, $criteria): Vacancy {
            $vacancy->fill($attributes)->save();
            $this->saveProfile($vacancy, $profile);
            $this->syncCriteria($vacancy, $criteria);

            $this->audit->record(AuditAction::VacancyUpdated, $vacancy, [
                'criteria' => count($criteria),
                'target_completion_at' => $vacancy->target_completion_at?->toIso8601String(),
            ], $hr);

            return $vacancy;
        });
    }

    /**
     * Fase 2B (R-05): RR. HH. creates the vacancy directly, without a job request or a prior approval. Only criteria
     * of the «evaluación» stage: interviews are outside the mining version.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, string>  $profile
     * @param  list<array<string, mixed>>  $criteria
     */
    public function createDirect(User $hr, array $attributes, array $profile, array $criteria, ?array $filter = null): Vacancy
    {
        return DB::transaction(function () use ($hr, $attributes, $profile, $criteria, $filter): Vacancy {
            $vacancy = new Vacancy($attributes);
            $this->applyFilter($vacancy, $filter);
            $vacancy->organization_id = $hr->organization_id;
            $vacancy->job_request_id = null;
            $vacancy->created_by = $hr->id;
            $vacancy->code = $this->codes->next(Vacancy::class, 'VAC', $hr->organization_id);
            $vacancy->status = VacancyStatus::Draft;
            $vacancy->save();

            $this->saveProfile($vacancy, $profile);
            $this->syncCriteria($vacancy, $this->evaluationStageOnly($criteria));

            $this->audit->record(AuditAction::VacancyCreated, $vacancy, ['code' => $vacancy->code, 'channel' => 'directa'], $hr);

            return $vacancy;
        });
    }

    /**
     * Fase 2B (R-06): explicit editing rules of a direct vacancy by state.
     *  - Borrador: every field, the profile and the criteria.
     *  - Publicada: only the description and the deadline (never earlier than today). Title, area, place, contract,
     *    positions, profile and criteria are fixed once candidates can apply and be evaluated against them.
     *  - Recepción cerrada / Cerrada: not editable.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, string>|null  $profile
     * @param  list<array<string, mixed>>|null  $criteria
     */
    public function updateDirect(Vacancy $vacancy, User $hr, array $attributes, ?array $profile, ?array $criteria, ?array $filter = null): Vacancy
    {
        return DB::transaction(function () use ($vacancy, $hr, $attributes, $profile, $criteria, $filter): Vacancy {
            $locked = Vacancy::query()->lockForUpdate()->findOrFail($vacancy->getKey());

            if (! $locked->isDirect()) {
                throw new BusinessRuleException('Esta vacante proviene del flujo heredado y no se modifica en la versión minera.');
            }

            if ($locked->status === VacancyStatus::Draft) {
                $locked->fill($attributes);
                $this->applyFilter($locked, $filter);
                $locked->save();
                $this->saveProfile($locked, $profile ?? []);
                $this->syncCriteria($locked, $this->evaluationStageOnly($criteria ?? []));
                $fields = array_keys($attributes);
            } elseif ($locked->status === VacancyStatus::Published) {
                $editable = array_intersect_key($attributes, array_flip(self::EDITABLE_WHEN_PUBLISHED));
                $locked->fill($editable);
                $fields = array_keys($locked->getDirty());
                $locked->save();
            } else {
                throw new BusinessRuleException("Una vacante en estado «{$locked->status->label()}» ya no se puede modificar.");
            }

            $this->audit->record(AuditAction::VacancyUpdated, $locked, [
                'status' => $locked->status->value,
                'fields' => $fields,
            ], $hr);

            return $locked;
        });
    }

    /**
     * Lote funcional (R-18): minimum filter criteria of a direct vacancy, editable only in draft (like the profile and
     * the evaluation criteria). Every change increments the version that each filter result keeps with its snapshot.
     *
     * @param  array<string, mixed>|null  $filter  null keeps the current criteria
     */
    private function applyFilter(Vacancy $vacancy, ?array $filter): void
    {
        if ($filter === null) {
            return;
        }

        $criteria = FilterCriteria::fromArray($filter);
        $normalized = $criteria->isEmpty() ? null : $criteria->toArray();

        if ($normalized !== $vacancy->filter_criteria) {
            $vacancy->filter_criteria = $normalized;
            $vacancy->filter_version = (int) $vacancy->filter_version + 1;
        }
    }

    /** Fase 2B: fields RR. HH. may still change while the vacancy is published. */
    public const EDITABLE_WHEN_PUBLISHED = ['summary', 'closes_at'];

    /**
     * Fase 2B (R-06): closes the reception of applications. New applications are refused from now on; the evaluation
     * and the preselection of those who already applied go on. It is not the inherited final closure (RF-25), which
     * requires a selection decision and is outside the mining version.
     */
    public function closeReception(Vacancy $vacancy, User $hr): Vacancy
    {
        return DB::transaction(function () use ($vacancy, $hr): Vacancy {
            $locked = Vacancy::query()->lockForUpdate()->findOrFail($vacancy->getKey());

            if ($locked->status === VacancyStatus::ReceptionClosed) {
                throw new BusinessRuleException('La recepción de postulaciones de esta vacante ya está cerrada.');
            }

            if (! $locked->status->canTransitionTo(VacancyStatus::ReceptionClosed)) {
                throw new BusinessRuleException('Solo se puede cerrar la recepción de una vacante publicada.');
            }

            $locked->status = VacancyStatus::ReceptionClosed;
            $locked->reception_closed_at = now();
            $locked->reception_closed_by = $hr->id;
            $locked->save();

            $this->audit->record(AuditAction::VacancyReceptionClosed, $locked, ['code' => $locked->code], $hr);

            return $locked;
        });
    }

    public function publish(Vacancy $vacancy, User $hr): Vacancy
    {
        return DB::transaction(function () use ($vacancy, $hr): Vacancy {
            $locked = Vacancy::query()->lockForUpdate()->findOrFail($vacancy->getKey());

            if (! $locked->status->canTransitionTo(VacancyStatus::Published)) {
                throw InvalidStateTransition::between('la vacante', $locked->status->label(), VacancyStatus::Published->label());
            }

            $issues = $this->validator->issues($locked);
            if ($issues !== []) {
                throw new BusinessRuleException('La vacante no puede publicarse: '.implode(' ', $issues));
            }

            $locked->status = VacancyStatus::Published;
            $locked->published_by = $hr->id;
            $locked->published_at = now();
            $locked->opens_at ??= now()->startOfDay();
            $locked->save();

            $this->audit->record(AuditAction::VacancyPublished, $locked, ['code' => $locked->code], $hr);

            return $locked;
        });
    }

    /**
     * @param  array<string, string>  $data
     */
    /**
     * @param  list<array<string, mixed>>  $criteria
     * @return list<array<string, mixed>>
     */
    private function evaluationStageOnly(array $criteria): array
    {
        return array_map(fn (array $criterion) => ['stage' => CriterionStage::Evaluation->value] + $criterion, array_values($criteria));
    }

    private function saveProfile(Vacancy $vacancy, array $data): void
    {
        $profile = JobProfile::query()->where('vacancy_id', $vacancy->id)->first() ?? new JobProfile;
        $profile->fill($data);
        $profile->organization_id = $vacancy->organization_id;
        $profile->vacancy_id = $vacancy->id;
        $profile->save();
    }

    /**
     * @param  list<array<string, mixed>>  $criteria
     */
    private function syncCriteria(Vacancy $vacancy, array $criteria): void
    {
        $vacancy->criteria()->delete();

        foreach (array_values($criteria) as $position => $data) {
            $criterion = new EvaluationCriterion([
                'name' => trim((string) $data['name']),
                'stage' => $data['stage'],
                'weight' => $data['weight'],
                'min_score' => $data['min_score'],
                'max_score' => $data['max_score'],
                'position' => $position,
            ]);
            $criterion->organization_id = $vacancy->organization_id;
            $criterion->vacancy_id = $vacancy->id;
            $criterion->save();
        }

        $vacancy->unsetRelation('criteria');
    }
}
