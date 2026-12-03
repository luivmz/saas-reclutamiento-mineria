<?php

namespace Tests\Concerns;

use App\Enums\CriterionStage;
use App\Models\Application;
use App\Models\CandidateProfile;
use App\Models\EvaluationCriterion;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vacancy;

/**
 * Fase 2B: fictitious mining-flow scenario for feature tests (organization, RR. HH., direct published vacancy with
 * initial-evaluation criteria, candidates with a complete profile and a CV).
 */
trait BuildsMiningScenario
{
    protected function miningVacancy(Organization $organization, array $state = []): Vacancy
    {
        return Vacancy::factory()->for($organization)->direct()->configuredForMining()->published()->create($state);
    }

    protected function candidateReadyToApply(): User
    {
        return User::factory()->candidate()->has(CandidateProfile::factory()->withCv(), 'candidateProfile')->create();
    }

    protected function miningApplication(Vacancy $vacancy, ?User $candidate = null): Application
    {
        return Application::factory()
            ->for($vacancy)
            ->forCandidate($candidate ?? $this->candidateReadyToApply())
            ->mining()
            ->create();
    }

    /**
     * Valid scores for every initial-evaluation criterion of the vacancy, keyed by criterion id.
     *
     * @return array<int, array{score: int, comment: string|null}>
     */
    protected function validScores(Vacancy $vacancy, int $score = 15): array
    {
        return EvaluationCriterion::query()->withoutGlobalScopes()
            ->where('vacancy_id', $vacancy->id)
            ->where('stage', CriterionStage::Evaluation)
            ->pluck('id')
            ->mapWithKeys(fn (int $id) => [$id => ['score' => $score, 'comment' => null]])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function directVacancyPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'title' => 'Operador(a) de Perforadora (ficticio)',
            'area' => 'Operaciones Mina',
            'summary' => 'Convocatoria ficticia para la versión minera.',
            'location' => 'Unidad minera (ficticia)',
            'contract_type' => 'plazo_fijo',
            'positions' => 2,
            'opens_at' => now()->toDateString(),
            'closes_at' => now()->addDays(20)->toDateString(),
            'profile' => [
                'education' => 'Secundaria completa (ficticio)',
                'experience' => 'Dos años en perforación (ficticio)',
                'functions' => 'Operar la perforadora según el plan (ficticio).',
                'competencies' => 'Seguridad y trabajo en equipo (ficticio).',
            ],
            'criteria' => [
                ['name' => 'Experiencia en perforación', 'stage' => 'evaluacion', 'weight' => 70, 'min_score' => 0, 'max_score' => 20],
                ['name' => 'Seguridad minera', 'stage' => 'evaluacion', 'weight' => 30, 'min_score' => 0, 'max_score' => 20],
            ],
        ], $overrides);
    }
}
