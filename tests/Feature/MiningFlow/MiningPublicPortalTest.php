<?php

namespace Tests\Feature\MiningFlow;

use App\Enums\ApplicationFlow;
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
 * Fase 2B (R-06, R-07): the public portal lists only current calls, filters by area, and closing the reception (or a
 * passed deadline) stops new applications.
 */
class MiningPublicPortalTest extends TestCase
{
    use BuildsMiningScenario, RefreshDatabase, UsesMiningFlow;

    private Organization $organization;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->hr = User::factory()->hr($this->organization)->create();
    }

    /**
     * @return list<int>
     */
    private function listed(array $query = []): array
    {
        $ids = [];
        $this->get(route('jobs.index', $query))->assertOk()->assertInertia(function (AssertableInertia $page) use (&$ids) {
            $ids = collect($page->toArray()['props']['vacancies']['data'])->pluck('id')->sort()->values()->all();
        });

        return $ids;
    }

    public function test_only_current_calls_are_listed_and_shown(): void
    {
        $current = $this->miningVacancy($this->organization);
        $closedReception = Vacancy::factory()->for($this->organization)->direct()->configuredForMining()->receptionClosed()->create();
        $expired = $this->miningVacancy($this->organization, ['opens_at' => now()->subDays(20), 'closes_at' => now()->subDay()]);
        $draft = Vacancy::factory()->for($this->organization)->direct()->configuredForMining()->create();

        $this->assertSame([$current->id], $this->listed());

        $this->get(route('jobs.show', $current))->assertOk();
        foreach ([$closedReception, $expired, $draft] as $hidden) {
            $this->get(route('jobs.show', $hidden))->assertNotFound();
        }
    }

    public function test_calls_are_filtered_by_area_and_the_existing_filters_still_combine(): void
    {
        $mina = $this->miningVacancy($this->organization, ['area' => 'Operaciones Mina', 'location' => 'Tajo norte (ficticio)']);
        $mantenimiento = $this->miningVacancy($this->organization, ['area' => 'Mantenimiento', 'location' => 'Tajo norte (ficticio)']);

        $this->assertSame([$mina->id], $this->listed(['area' => 'Operaciones Mina']));
        $this->assertSame([$mantenimiento->id], $this->listed(['area' => 'Mantenimiento', 'ubicacion' => 'Tajo norte (ficticio)']));
        $this->assertSame([], $this->listed(['area' => 'Mantenimiento', 'q' => 'inexistente']));

        $this->get(route('jobs.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('options.areas', [
                ['value' => 'Mantenimiento', 'label' => 'Mantenimiento'],
                ['value' => 'Operaciones Mina', 'label' => 'Operaciones Mina'],
            ]));

        $this->get(route('jobs.index', ['area' => 'Área inexistente']))->assertSessionHasErrors('area');
    }

    public function test_applying_creates_an_application_of_the_mining_flow(): void
    {
        $vacancy = $this->miningVacancy($this->organization);
        $candidate = $this->candidateReadyToApply();

        $this->actingAs($candidate)->post(route('jobs.apply', $vacancy))->assertSessionHasNoErrors();

        $application = Application::query()->sole();
        $this->assertSame(ApplicationFlow::Mining, $application->flujo);
        $this->assertSame(ApplicationStatus::Submitted, $application->status);
    }

    public function test_closing_the_reception_stops_new_applications_but_not_the_evaluation(): void
    {
        $vacancy = $this->miningVacancy($this->organization);
        $applied = $this->miningApplication($vacancy);

        $this->actingAs($this->hr)->post(route('vacancies.reception.close', $vacancy))->assertSessionHasNoErrors();

        $this->actingAs($this->candidateReadyToApply())
            ->post(route('jobs.apply', $vacancy))
            ->assertSessionHasErrors(['workflow' => 'La convocatoria no está abierta a postulaciones.']);
        $this->assertSame(1, Application::query()->count());

        // The application received before the closing is still evaluated and decided.
        $this->actingAs($this->hr)->post(route('applications.initial-evaluation.start', $applied))->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('applications.initial-evaluation.store', $applied), ['scores' => $this->validScores($vacancy)])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)
            ->post(route('applications.initial-evaluation.decide', $applied), ['decision' => 'preseleccionado_final', 'justification' => 'Cumple el perfil de la vacante (ficticio).'])
            ->assertSessionHasNoErrors();

        $this->assertSame(ApplicationStatus::Preselected, $applied->fresh()->status);
    }

    public function test_a_passed_deadline_also_stops_new_applications(): void
    {
        $vacancy = $this->miningVacancy($this->organization, ['opens_at' => now()->subDays(20), 'closes_at' => now()->subDay()]);

        $this->actingAs($this->candidateReadyToApply())
            ->post(route('jobs.apply', $vacancy))
            ->assertSessionHasErrors('workflow');

        $this->assertSame(0, Application::query()->count());
    }

    /**
     * Rediseño y preparación del despliegue: el portal minero muestra solo las convocatorias del flujo minero, las que
     * RR. HH. crea directamente (sin requerimiento). Las vacantes heredadas, nacidas de un requerimiento, se conservan
     * como historial: no se listan, no se muestran, no cuentan en la portada ni admiten postulaciones nuevas.
     */
    public function test_inherited_vacancies_are_not_offered_in_the_mining_portal(): void
    {
        $mining = $this->miningVacancy($this->organization);
        $inherited = Vacancy::factory()->for($this->organization)->configured()->published()->create([
            'opens_at' => now()->subDay(), 'closes_at' => now()->addDays(10),
        ]);
        $this->assertNotNull($inherited->job_request_id);
        $this->assertTrue($inherited->acceptsApplications());

        $this->assertSame([$mining->id], $this->listed());
        $this->get(route('jobs.show', $inherited))->assertNotFound();
        $this->get(route('home'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('convocatoriasAbiertas', 1)
            ->has('convocatorias', 1)
            ->where('convocatorias.0.id', $mining->id));

        $this->actingAs($this->candidateReadyToApply())
            ->post(route('jobs.apply', $inherited))
            ->assertSessionHasErrors('workflow');
        $this->assertSame(0, Application::query()->where('vacancy_id', $inherited->id)->count());
    }

    public function test_the_inherited_mode_keeps_offering_inherited_vacancies(): void
    {
        config(['castor.flujo_minero' => false]);
        $inherited = Vacancy::factory()->for($this->organization)->configured()->published()->create([
            'opens_at' => now()->subDay(), 'closes_at' => now()->addDays(10),
        ]);

        $this->assertContains($inherited->id, $this->listed());
        $this->get(route('jobs.show', $inherited))->assertOk();
    }
}
