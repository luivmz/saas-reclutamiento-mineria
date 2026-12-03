<?php

namespace Tests\Feature\MiningFlow;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuildsMiningScenario;
use Tests\Concerns\UsesMiningFlow;
use Tests\TestCase;

/**
 * Fase 2B: the RR. HH. reports are a view affected by the new states. A mining «Preseleccionado» reached the
 * preselection, an application in initial evaluation is under evaluation, and «No preseleccionado» never reached it.
 * Everything runs through the real HTTP flow, so the stage history is the one the product records.
 */
class MiningReportTest extends TestCase
{
    use BuildsMiningScenario, RefreshDatabase, UsesMiningFlow;

    private User $hr;

    private Vacancy $vacancy;

    protected function setUp(): void
    {
        parent::setUp();

        $organization = Organization::factory()->create();
        $this->hr = User::factory()->hr($organization)->create();
        $this->vacancy = $this->miningVacancy($organization);
    }

    private function decide(ApplicationStatus $decision): Application
    {
        $application = $this->miningApplication($this->vacancy);
        $this->actingAs($this->hr)->post(route('applications.initial-evaluation.start', $application))->assertSessionHasNoErrors();
        $this->actingAs($this->hr)
            ->post(route('applications.initial-evaluation.store', $application), [
                'scores' => $this->validScores($this->vacancy),
                'observations' => 'Observación ficticia.',
            ])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->hr)
            ->post(route('applications.initial-evaluation.decide', $application), [
                'decision' => $decision->value,
                'justification' => 'Justificación ficticia de la decisión humana.',
            ])
            ->assertSessionHasNoErrors();

        return $application->refresh();
    }

    public function test_mining_stages_count_in_the_preselection_and_evaluation_indicators(): void
    {
        $this->miningApplication($this->vacancy);
        $inEvaluation = $this->miningApplication($this->vacancy);
        $this->actingAs($this->hr)->post(route('applications.initial-evaluation.start', $inEvaluation))->assertSessionHasNoErrors();
        $preselected = $this->decide(ApplicationStatus::Preselected);
        $notPreselected = $this->decide(ApplicationStatus::NotPreselected);

        $this->assertSame(ApplicationStatus::Preselected, $preselected->status);
        $this->assertSame(ApplicationStatus::NotPreselected, $notPreselected->status);

        $this->actingAs($this->hr)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('indicators.applications', 4)
                // Only the mining «Preseleccionado»: «No preseleccionado» never reached the preselection.
                ->where('indicators.reached_shortlist', 1)
                ->where('indicators.shortlist_rate', 25)
                // The application in initial evaluation (the decided ones are no longer under evaluation).
                ->where('indicators.in_assessment', 1)
                // The decision date is recorded in the stage history, so the time to preselection is known.
                ->whereNot('indicators.average_days_to_shortlist', null)
                ->where('by_status', fn ($statuses) => collect($statuses)
                    ->pluck('count', 'value')
                    ->only(['postulado', 'evaluacion_inicial', 'preseleccionado_final', 'no_preseleccionado_final'])
                    ->all() === [
                        'postulado' => 1,
                        'evaluacion_inicial' => 1,
                        'preseleccionado_final' => 1,
                        'no_preseleccionado_final' => 1,
                    ]));
    }
}
