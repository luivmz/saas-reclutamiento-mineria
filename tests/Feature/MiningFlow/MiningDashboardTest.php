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
 * Rediseño de El Castor: el panel muestra indicadores calculados con datos reales y permitidos para cada rol.
 * RR. HH. ve solo su organización; el postulante, solo sus postulaciones; los demás roles, ninguno.
 */
class MiningDashboardTest extends TestCase
{
    use BuildsMiningScenario, RefreshDatabase, UsesMiningFlow;

    private Organization $castor;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->castor = Organization::factory()->create();
        $this->hr = User::factory()->hr($this->castor)->create();
    }

    private function inStatus(Vacancy $vacancy, ApplicationStatus $status): Application
    {
        $application = $this->miningApplication($vacancy);
        $application->forceFill(['status' => $status])->save();

        return $application;
    }

    public function test_rrhh_sees_the_indicators_of_its_own_organization_only(): void
    {
        $vacancy = $this->miningVacancy($this->castor);
        Vacancy::factory()->for($this->castor)->direct()->configuredForMining()->create();
        $this->miningApplication($vacancy);
        $this->inStatus($vacancy, ApplicationStatus::InitialEvaluation);
        $this->inStatus($vacancy, ApplicationStatus::InitialEvaluation);
        $this->inStatus($vacancy, ApplicationStatus::Preselected);

        $other = Organization::factory()->create();
        $otherVacancy = $this->miningVacancy($other);
        $this->miningApplication($otherVacancy);
        $this->inStatus($otherVacancy, ApplicationStatus::NotPreselected);

        $this->actingAs($this->hr)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('dashboard')
                ->where('indicadores.rol', 'rrhh')
                ->where('indicadores.vacantes_vigentes', 1)
                ->where('indicadores.vacantes_borrador', 1)
                ->where('indicadores.postulaciones.postulado', 1)
                ->where('indicadores.postulaciones.evaluacion_inicial', 2)
                ->where('indicadores.postulaciones.preseleccionado_final', 1)
                ->where('indicadores.postulaciones.no_preseleccionado_final', 0));
    }

    public function test_the_candidate_sees_only_its_own_applications(): void
    {
        $vacancy = $this->miningVacancy($this->castor);
        $candidate = $this->candidateReadyToApply();
        $mine = $this->miningApplication($vacancy, $candidate);
        $mine->forceFill(['status' => ApplicationStatus::Preselected])->save();
        $this->miningApplication($this->miningVacancy($this->castor), $candidate);
        $this->miningApplication($vacancy);

        $this->actingAs($candidate)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('indicadores.rol', 'postulante')
                ->where('indicadores.postulaciones', 2)
                ->where('indicadores.en_curso', 1));
    }

    public function test_other_roles_get_no_indicators(): void
    {
        foreach ([User::factory()->administrator($this->castor)->create(), User::factory()->approver($this->castor)->create()] as $user) {
            $this->actingAs($user)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->where('indicadores', null));
        }
    }

    public function test_the_inherited_mode_keeps_the_dashboard_without_indicators(): void
    {
        config(['castor.flujo_minero' => false]);

        $this->actingAs($this->hr)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('indicadores', null));
    }

    public function test_guests_are_sent_to_the_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }
}
