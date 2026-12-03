<?php

namespace Tests\Feature\Seeders;

use App\Enums\ApplicationFlow;
use App\Enums\ApplicationStatus;
use App\Enums\ScreeningResult;
use App\Enums\UserRole;
use App\Enums\VacancyStatus;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ApplicationScreening;
use App\Models\InitialEvaluation;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vacancy;
use App\Services\Documents\ApplicationDocumentService;
use App\Services\Screening\ScreeningService;
use Database\Seeders\CastorDemoFlowSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Fase 2B: fictitious, idempotent mining-flow demo data on top of the inherited demo, only on El Castor databases,
 * without promoting or changing existing accounts.
 */
class CastorDemoFlowSeederTest extends TestCase
{
    use RefreshDatabase;

    private function vacancy(string $title): Vacancy
    {
        return Vacancy::query()->withoutGlobalScopes()->where('title', $title)->sole();
    }

    public function test_it_seeds_every_implemented_stage_of_the_mining_flow(): void
    {
        $this->seed(DemoSeeder::class);
        $inheritedApplications = Application::query()->withoutGlobalScopes()->count();

        $this->seed(CastorDemoFlowSeeder::class);

        $hr = User::query()->where('email', CastorDemoFlowSeeder::HR_EMAIL)->sole();
        $this->assertSame(UserRole::HumanResources, $hr->role);
        $this->assertSame('el-castor', $hr->organization->slug);

        $main = $this->vacancy(CastorDemoFlowSeeder::MAIN_VACANCY);
        $this->assertTrue($main->isDirect());
        $this->assertSame(VacancyStatus::Published, $main->status);
        $this->assertEqualsCanonicalizing(
            ['postulado', 'evaluacion_inicial', 'evaluacion_inicial', 'preseleccionado_final', 'no_preseleccionado_final'],
            $main->applications()->withoutGlobalScopes()->get()->map(fn (Application $a) => $a->status->value)->all(),
        );
        $this->assertSame(3, InitialEvaluation::query()->withoutGlobalScopes()->whereIn('application_id', $main->applications()->withoutGlobalScopes()->pluck('id'))->count());

        $closed = $this->vacancy(CastorDemoFlowSeeder::CLOSED_VACANCY);
        $this->assertSame(VacancyStatus::ReceptionClosed, $closed->status);
        $this->assertSame([ApplicationStatus::InitialEvaluation], $closed->applications()->withoutGlobalScopes()->get()->pluck('status')->all());

        $this->assertSame(VacancyStatus::Draft, $this->vacancy(CastorDemoFlowSeeder::DRAFT_VACANCY)->status);
        $this->assertSame('organizacion-demo-b', $this->vacancy(CastorDemoFlowSeeder::OTHER_ORG_VACANCY)->organization->slug);

        // Every new application follows the mining flow; the inherited ones are untouched.
        $this->assertSame($inheritedApplications, Application::query()->withoutGlobalScopes()->where('flujo', ApplicationFlow::Legacy)->count());
        // 7 de la Fase 2B y 3 de la demostración del filtro (lote funcional).
        $this->assertSame(10, Application::query()->withoutGlobalScopes()->where('flujo', ApplicationFlow::Mining)->count());
        $this->assertSame(UserRole::Evaluator, User::query()->where('email', 'evaluador@andino.test')->sole()->role);
    }

    public function test_it_is_idempotent(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(CastorDemoFlowSeeder::class);
        $counts = [User::query()->count(), Vacancy::query()->withoutGlobalScopes()->count(), Application::query()->withoutGlobalScopes()->count()];

        $this->seed(CastorDemoFlowSeeder::class);

        $this->assertSame($counts, [User::query()->count(), Vacancy::query()->withoutGlobalScopes()->count(), Application::query()->withoutGlobalScopes()->count()]);
    }

    /**
     * Preparación del despliegue: los datos mineros viven en la organización propia de El Castor. La organización demo
     * heredada (el colegio) conserva su nombre, sus vacantes y sus postulaciones, y no recibe nada minero.
     */
    public function test_the_mining_data_live_in_el_castor_and_the_inherited_demo_is_untouched(): void
    {
        $this->seed(DemoSeeder::class);
        $inherited = Organization::query()->where('slug', 'colegio-andino-demo')->sole();
        $before = [$inherited->name, Vacancy::query()->withoutGlobalScopes()->where('organization_id', $inherited->id)->count()];

        $this->seed(CastorDemoFlowSeeder::class);

        $castor = Organization::query()->where('slug', 'el-castor')->sole();
        $this->assertSame('El Castor', $castor->name);
        $this->assertSame($before, [$inherited->fresh()->name, Vacancy::query()->withoutGlobalScopes()->where('organization_id', $inherited->id)->count()]);
        $this->assertSame(0, Vacancy::query()->withoutGlobalScopes()->where('organization_id', $inherited->id)->whereNull('job_request_id')->count());
        $this->assertSame(0, Vacancy::query()->withoutGlobalScopes()->where('organization_id', $castor->id)->whereNotNull('job_request_id')->count());
        $this->assertTrue(Vacancy::query()->withoutGlobalScopes()->where('organization_id', $castor->id)->exists());
    }

    /**
     * Lote funcional: the filter demonstration (R-18, R-19) with valid fictitious documents (R-15).
     */
    public function test_it_seeds_the_filter_demonstration_with_valid_documents(): void
    {
        Storage::fake('local');
        $this->seed(CastorDemoFlowSeeder::class);
        $this->seed(CastorDemoFlowSeeder::class);

        $vacancy = $this->vacancy(CastorDemoFlowSeeder::FILTER_VACANCY);
        $this->assertNotEmpty($vacancy->filter_criteria);
        $screening = app(ScreeningService::class);
        $results = Application::query()->withoutGlobalScopes()->with('candidate')->where('vacancy_id', $vacancy->id)->orderBy('id')->get()
            ->mapWithKeys(fn (Application $application) => [$application->candidate->email => [
                ApplicationScreening::query()->withoutGlobalScopes()->where('application_id', $application->id)->sole()->result,
                $screening->effectiveResult($application),
                $application->status,
            ]])->all();

        $this->assertSame([ScreeningResult::Apt, ScreeningResult::Apt, ApplicationStatus::Preselected], $results['postulante.minero6@correo.test']);
        $this->assertSame([ScreeningResult::NotApt, ScreeningResult::NotApt, ApplicationStatus::InitialEvaluation], $results['postulante.minero7@correo.test']);
        $this->assertSame([ScreeningResult::InsufficientData, ScreeningResult::Apt, ApplicationStatus::Submitted], $results['postulante.minero8@correo.test']);

        $document = ApplicationDocument::query()->withoutGlobalScopes()->firstOrFail();
        $contents = app(ApplicationDocumentService::class)->contents($document);
        $this->assertStringStartsWith('%PDF-1.4', $contents);
        $this->assertStringContainsString('%%EOF', $contents);
        $this->assertSame(hash('sha256', $contents), $document->sha256);
        $this->assertSame(2, ApplicationDocument::query()->withoutGlobalScopes()->count());
    }

    public function test_it_works_on_a_new_database_without_the_inherited_demo(): void
    {
        $this->seed(CastorDemoFlowSeeder::class);
        $this->seed(CastorDemoFlowSeeder::class);

        $this->assertSame(['el-castor'], Organization::query()->pluck('slug')->all());
        $castor = Organization::query()->where('slug', 'el-castor')->sole();
        $this->assertGreaterThanOrEqual(5, Vacancy::query()->withoutGlobalScopes()->where('organization_id', $castor->id)
            ->where('status', VacancyStatus::Published)->count());
        $this->assertSame(UserRole::HumanResources, User::query()->where('email', CastorDemoFlowSeeder::HR_EMAIL)->sole()->role);
        $this->assertSame(0, Vacancy::query()->withoutGlobalScopes()->whereNotNull('job_request_id')->count());
    }

    public function test_it_never_promotes_an_account_that_already_uses_one_of_its_emails(): void
    {
        $this->seed(DemoSeeder::class);
        $existing = User::factory()->candidate()->create(['email' => CastorDemoFlowSeeder::HR_EMAIL]);

        try {
            $this->seed(CastorDemoFlowSeeder::class);
            $this->fail('El seeder no debe aceptar un correo que ya pertenece a otra cuenta.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('no se modifica ni se promueve', $exception->getMessage());
        }

        $this->assertSame(UserRole::Candidate, $existing->fresh()->role);
        $this->assertNull($existing->fresh()->organization_id);
        $this->assertSame(0, Vacancy::query()->withoutGlobalScopes()->whereNull('job_request_id')->count());
    }

    public function test_it_refuses_a_database_that_is_not_one_of_el_castor(): void
    {
        $this->seed(DemoSeeder::class);
        config(['database.connections.'.config('database.default').'.database' => 'reclutamiento']);

        try {
            $this->seed(CastorDemoFlowSeeder::class);
            $this->fail('El seeder debe rechazar una base ajena a El Castor.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('«reclutamiento»', $exception->getMessage());
        }

        $this->assertSame(0, Vacancy::query()->withoutGlobalScopes()->whereNull('job_request_id')->count());
    }
}
