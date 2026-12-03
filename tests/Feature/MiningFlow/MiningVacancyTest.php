<?php

namespace Tests\Feature\MiningFlow;

use App\Enums\AuditAction;
use App\Enums\CriterionStage;
use App\Enums\VacancyStatus;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuildsMiningScenario;
use Tests\Concerns\UsesMiningFlow;
use Tests\TestCase;

/**
 * Fase 2B (R-05, R-06): RR. HH. creates, edits with explicit rules by state, publishes and closes the reception of a
 * vacancy directly, without a job request or a prior approval.
 */
class MiningVacancyTest extends TestCase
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

    public function test_rrhh_creates_a_vacancy_directly_without_a_job_request(): void
    {
        $this->actingAs($this->hr)
            ->get(route('vacancies.create'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('vacancies/create')
                ->where('mining', true)
                ->has('jobRequests', 0)
                ->where('stages', [CriterionStage::Evaluation->present()]));

        $this->actingAs($this->hr)
            ->post(route('vacancies.store'), $this->directVacancyPayload())
            ->assertSessionHasNoErrors();

        $vacancy = Vacancy::query()->sole();
        $this->assertNull($vacancy->job_request_id);
        $this->assertSame('Operaciones Mina', $vacancy->area);
        $this->assertSame(VacancyStatus::Draft, $vacancy->status);
        $this->assertSame($this->organization->id, $vacancy->organization_id);
        $this->assertSame(2, $vacancy->criteria()->count());
        $this->assertTrue(AuditLog::query()->where('action', AuditAction::VacancyCreated)->where('auditable_id', $vacancy->id)->exists());
    }

    public function test_position_area_place_description_requirements_and_deadline_are_mandatory(): void
    {
        $this->actingAs($this->hr)
            ->post(route('vacancies.store'), [])
            ->assertSessionHasErrors([
                'title', 'area', 'location', 'summary', 'contract_type', 'positions', 'closes_at',
                'profile.education', 'profile.experience', 'profile.functions', 'profile.competencies', 'criteria',
            ]);

        $this->actingAs($this->hr)
            ->post(route('vacancies.store'), $this->directVacancyPayload(['closes_at' => '']))
            ->assertSessionHasErrors(['closes_at' => 'La fecha límite de postulación es obligatoria.']);

        $this->actingAs($this->hr)
            ->post(route('vacancies.store'), $this->directVacancyPayload(['closes_at' => now()->subDay()->toDateString()]))
            ->assertSessionHasErrors('closes_at');

        $this->assertSame(0, Vacancy::query()->count());
    }

    public function test_interview_criteria_job_requests_and_the_ml_target_are_refused_in_the_mining_version(): void
    {
        $payload = $this->directVacancyPayload();
        $payload['criteria'][1]['stage'] = 'entrevista';

        $this->actingAs($this->hr)->post(route('vacancies.store'), $payload)->assertSessionHasErrors('criteria.1.stage');
        $this->actingAs($this->hr)->post(route('vacancies.store'), $this->directVacancyPayload(['job_request_id' => 1]))->assertSessionHasErrors('job_request_id');
        $this->actingAs($this->hr)
            ->post(route('vacancies.store'), $this->directVacancyPayload(['target_completion_at' => now()->addMonths(2)->toDateTimeString()]))
            ->assertSessionHasErrors('target_completion_at');

        $this->assertSame(0, Vacancy::query()->count());
    }

    public function test_the_database_also_refuses_a_direct_vacancy_without_area_or_deadline(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('vacancies_direct_has_area_and_deadline');

        Vacancy::factory()->for($this->organization)->direct()->create(['area' => null]);
    }

    public function test_a_direct_draft_is_published_and_the_publication_checks_still_apply(): void
    {
        $this->actingAs($this->hr)->post(route('vacancies.store'), $this->directVacancyPayload([
            'criteria' => [['name' => 'Experiencia', 'stage' => 'evaluacion', 'weight' => 50, 'min_score' => 0, 'max_score' => 20]],
        ]));
        $vacancy = Vacancy::query()->sole();

        $this->actingAs($this->hr)->post(route('vacancies.publish', $vacancy))->assertSessionHasErrors('workflow');
        $this->assertSame(VacancyStatus::Draft, $vacancy->fresh()->status);

        $this->actingAs($this->hr)->put(route('vacancies.update', $vacancy), $this->directVacancyPayload())->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('vacancies.publish', $vacancy))->assertSessionHasNoErrors();

        $this->assertSame(VacancyStatus::Published, $vacancy->fresh()->status);
        $this->get(route('jobs.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('vacancies.data.0.id', $vacancy->id));
    }

    /**
     * Lote funcional (R-18): RR. HH. configura los criterios mínimos de filtro de la vacante (todos opcionales). Se
     * guardan normalizados, con una versión que aumenta en cada cambio y solo se editan en borrador.
     */
    public function test_rrhh_configures_the_minimum_filter_criteria_of_the_vacancy(): void
    {
        $this->actingAs($this->hr)->post(route('vacancies.store'), $this->directVacancyPayload([
            'filter' => ['education_min' => 'tecnico', 'experience_min_years' => 2, 'required_documents' => ['licencia_conducir', 'certificado_estudios']],
        ]))->assertSessionHasNoErrors();

        $vacancy = Vacancy::query()->latest('id')->firstOrFail();
        $this->assertEquals(['education_min' => 'tecnico', 'experience_min_years' => 2, 'required_documents' => ['certificado_estudios', 'licencia_conducir']], $vacancy->filter_criteria);
        $this->assertSame(1, $vacancy->filter_version);

        $this->actingAs($this->hr)->put(route('vacancies.update', $vacancy), $this->directVacancyPayload([
            'filter' => ['education_min' => 'bachiller', 'experience_min_years' => null, 'required_documents' => []],
        ]))->assertSessionHasNoErrors();
        $this->assertEquals(['education_min' => 'bachiller', 'experience_min_years' => null, 'required_documents' => []], $vacancy->fresh()->filter_criteria);
        $this->assertSame(2, $vacancy->fresh()->filter_version);

        $this->actingAs($this->hr)->put(route('vacancies.update', $vacancy), $this->directVacancyPayload([
            'filter' => ['education_min' => 'doctorado-honoris', 'experience_min_years' => -1, 'required_documents' => ['historia_clinica']],
        ]))->assertSessionHasErrors(['filter.education_min', 'filter.experience_min_years', 'filter.required_documents.0']);

        $published = $this->miningVacancy($this->organization);
        $this->actingAs($this->hr)->put(route('vacancies.update', $published), [
            'summary' => 'Otra.', 'closes_at' => now()->addDays(40)->toDateString(), 'filter' => ['experience_min_years' => 5],
        ])->assertSessionHasErrors(['filter' => 'Este dato no se puede modificar con la vacante publicada.']);
    }

    public function test_a_published_vacancy_only_changes_its_description_and_deadline(): void
    {
        $vacancy = $this->miningVacancy($this->organization);
        $title = $vacancy->title;

        $this->actingAs($this->hr)
            ->get(route('vacancies.edit', $vacancy))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('editableFields', ['summary', 'closes_at']));

        $this->actingAs($this->hr)
            ->put(route('vacancies.update', $vacancy), ['summary' => 'Descripción corregida (ficticia).', 'closes_at' => now()->addDays(40)->toDateString()])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->hr)
            ->put(route('vacancies.update', $vacancy), ['summary' => 'Otra.', 'closes_at' => now()->addDays(40)->toDateString(), 'title' => 'Cargo cambiado', 'area' => 'Otra área'])
            ->assertSessionHasErrors(['title' => 'Este dato no se puede modificar con la vacante publicada.', 'area']);

        $vacancy->refresh();
        $this->assertSame('Descripción corregida (ficticia).', $vacancy->summary);
        $this->assertSame(now()->addDays(40)->toDateString(), $vacancy->closes_at->toDateString());
        $this->assertSame($title, $vacancy->title);
        $this->assertSame('Operaciones Mina', $vacancy->area);
    }

    public function test_a_vacancy_with_its_reception_closed_is_no_longer_editable(): void
    {
        $vacancy = $this->miningVacancy($this->organization);
        $this->actingAs($this->hr)->post(route('vacancies.reception.close', $vacancy));

        $this->actingAs($this->hr)->get(route('vacancies.edit', $vacancy))->assertRedirect(route('vacancies.show', $vacancy));
        $this->actingAs($this->hr)
            ->put(route('vacancies.update', $vacancy), ['summary' => 'Intento.', 'closes_at' => now()->addDays(40)->toDateString()])
            ->assertSessionHasErrors('workflow');

        $this->assertNotSame('Intento.', $vacancy->fresh()->summary);
    }

    public function test_closing_the_reception_is_recorded_once_and_only_for_published_vacancies(): void
    {
        $vacancy = $this->miningVacancy($this->organization);

        $this->actingAs($this->hr)->post(route('vacancies.reception.close', $vacancy))->assertSessionHasNoErrors();
        $vacancy->refresh();
        $this->assertSame(VacancyStatus::ReceptionClosed, $vacancy->status);
        $this->assertNotNull($vacancy->reception_closed_at);
        $this->assertSame($this->hr->id, $vacancy->reception_closed_by);
        $this->assertNull($vacancy->closure_type);

        $this->actingAs($this->hr)
            ->post(route('vacancies.reception.close', $vacancy))
            ->assertSessionHasErrors(['workflow' => 'La recepción de postulaciones de esta vacante ya está cerrada.']);
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::VacancyReceptionClosed)->count());

        $draft = Vacancy::factory()->for($this->organization)->direct()->configuredForMining()->create();
        $this->actingAs($this->hr)->post(route('vacancies.reception.close', $draft))->assertSessionHasErrors('workflow');
        $this->assertSame(VacancyStatus::Draft, $draft->fresh()->status);
    }

    public function test_the_vacancy_page_offers_the_mining_actions_and_hides_the_inherited_ones(): void
    {
        $vacancy = $this->miningVacancy($this->organization);

        $this->actingAs($this->hr)
            ->get(route('vacancies.show', $vacancy))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('vacancy.area', 'Operaciones Mina')
                ->where('vacancy.is_direct', true)
                ->where('can.update', true)
                ->where('can.closeReception', true)
                ->where('can.viewComparison', false)
                ->where('can.viewOperationalRisk', false));
    }

    public function test_an_inherited_vacancy_is_kept_as_history_and_not_reconfigured(): void
    {
        $inherited = Vacancy::factory()->for($this->organization)->configured()->create();

        $this->actingAs($this->hr)->get(route('vacancies.show', $inherited))->assertOk();
        $this->actingAs($this->hr)->get(route('vacancies.edit', $inherited))->assertForbidden();
        $this->actingAs($this->hr)->post(route('vacancies.publish', $inherited))->assertForbidden();

        $this->assertSame(VacancyStatus::Draft, $inherited->fresh()->status);
    }
}
