<?php

namespace Database\Factories;

use App\Enums\ContractType;
use App\Enums\CriterionStage;
use App\Enums\UserRole;
use App\Enums\VacancyClosureType;
use App\Enums\VacancyStatus;
use App\Models\EvaluationCriterion;
use App\Models\JobProfile;
use App\Models\JobRequest;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Vacancy>
 */
class VacancyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'job_request_id' => fn (array $attributes) => JobRequest::factory()->approved()->state([
                'organization_id' => $attributes['organization_id'],
            ]),
            'created_by' => fn (array $attributes) => User::factory()->state([
                'role' => UserRole::HumanResources,
                'organization_id' => $attributes['organization_id'],
            ]),
            'code' => 'VAC-'.now()->year.'-'.fake()->unique()->numerify('####'),
            'title' => fake()->randomElement(['Docente de Matemática', 'Docente de Comunicación', 'Auxiliar de Educación Inicial']),
            'area' => 'Coordinación Académica',
            'summary' => 'Convocatoria ficticia para pruebas del sistema de reclutamiento.',
            'location' => 'Huancayo, Junín',
            'contract_type' => ContractType::FullTime,
            'positions' => 1,
            'opens_at' => now()->startOfDay(),
            'closes_at' => now()->addDays(15)->startOfDay(),
            'status' => VacancyStatus::Draft,
        ];
    }

    /**
     * GAP-01: plazo objetivo posterior al cierre de postulaciones.
     *
     * No entra en `definition()` a proposito: sin el, una vacante sigue siendo
     * valida y se queda en el panel descriptivo. Las pruebas que necesitan
     * prediccion lo piden explicitamente.
     */
    public function withTargetCompletion(?int $daysAfterClose = 30): static
    {
        return $this->state(fn (array $attributes) => [
            'target_completion_at' => Carbon::parse($attributes['closes_at'] ?? now()->addDays(15))
                ->addDays($daysAfterClose)
                ->setTime(18, 0),
        ]);
    }

    /**
     * Adds a complete job profile and a valid criteria set (40/30/30).
     */
    public function configured(): static
    {
        return $this->afterCreating(function (Vacancy $vacancy): void {
            $profile = new JobProfile([
                'education' => 'Licenciatura en Educación',
                'experience' => 'Mínimo 2 años',
                'functions' => 'Funciones ficticias del puesto.',
                'competencies' => 'Competencias ficticias del puesto.',
            ]);
            $profile->organization_id = $vacancy->organization_id;
            $profile->vacancy_id = $vacancy->id;
            $profile->save();

            foreach ([
                ['Conocimientos pedagógicos', CriterionStage::Evaluation, 40],
                ['Clase modelo', CriterionStage::Evaluation, 30],
                ['Entrevista personal', CriterionStage::Interview, 30],
            ] as $position => [$name, $stage, $weight]) {
                EvaluationCriterion::factory()->create([
                    'organization_id' => $vacancy->organization_id,
                    'vacancy_id' => $vacancy->id,
                    'name' => $name,
                    'stage' => $stage,
                    'weight' => $weight,
                    'position' => $position,
                ]);
            }
        });
    }

    /**
     * Fase 2B (R-05): vacancy created directly by RR. HH. (mining flow), without a job request.
     */
    public function direct(): static
    {
        return $this->state(fn () => [
            'job_request_id' => null,
            'title' => 'Operador(a) de Equipo Pesado (ficticio)',
            'area' => 'Operaciones Mina',
            'location' => 'Unidad minera (ficticia)',
        ]);
    }

    /**
     * Fase 2B: profile and criteria of the initial evaluation only (interviews are outside the mining version).
     */
    public function configuredForMining(): static
    {
        return $this->afterCreating(function (Vacancy $vacancy): void {
            $profile = new JobProfile([
                'education' => 'Secundaria completa (ficticio)',
                'experience' => 'Dos años en operación de equipo pesado (ficticio)',
                'functions' => 'Funciones ficticias del puesto.',
                'competencies' => 'Competencias ficticias del puesto.',
            ]);
            $profile->organization_id = $vacancy->organization_id;
            $profile->vacancy_id = $vacancy->id;
            $profile->save();

            foreach ([['Experiencia en equipo pesado', 60], ['Conocimiento de seguridad minera', 40]] as $position => [$name, $weight]) {
                EvaluationCriterion::factory()->create([
                    'organization_id' => $vacancy->organization_id,
                    'vacancy_id' => $vacancy->id,
                    'name' => $name,
                    'stage' => CriterionStage::Evaluation,
                    'weight' => $weight,
                    'position' => $position,
                ]);
            }
        });
    }

    public function receptionClosed(): static
    {
        return $this->state(fn () => [
            'status' => VacancyStatus::ReceptionClosed,
            'published_at' => now()->subDays(10),
            'reception_closed_at' => now(),
        ]);
    }

    public function published(): static
    {
        return $this->state(fn () => ['status' => VacancyStatus::Published, 'published_at' => now()]);
    }

    public function closed(VacancyClosureType $type = VacancyClosureType::Deserted): static
    {
        return $this->state(fn () => [
            'status' => VacancyStatus::Closed,
            'published_at' => now()->subDays(20),
            'closed_at' => now(),
            'closure_type' => $type,
        ]);
    }
}
