<?php

namespace Tests\Feature\Tenancy;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\ApplicationStageHistory;
use App\Models\AuditLog;
use App\Models\InitialEvaluation;
use App\Models\InitialEvaluationScore;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vacancy;
use App\Services\Applications\InitialEvaluationService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsMiningScenario;
use Tests\Concerns\UsesMiningFlow;
use Tests\TestCase;

/**
 * Preparación del despliegue: en una base existente, los registros mineros de las Fases 2A y 2B vivían en la
 * organización demo heredada (el colegio). El comando los traslada a la organización propia de El Castor,
 * identificándolos por relaciones persistentes (vacantes sin requerimiento y lo que cuelga de ellas; el administrador y
 * las cuentas de RR. HH. sin actividad heredada), nunca por título, nombre o correo. No toca la auditoría ni los
 * registros escolares.
 */
class SeparateElCastorOrganizationTest extends TestCase
{
    use BuildsMiningScenario, RefreshDatabase, UsesMiningFlow;

    private Organization $school;

    private User $admin;

    private User $castorHr;

    private User $schoolHr;

    private Vacancy $mining;

    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DemoSeeder::class);
        $this->school = Organization::query()->where('slug', 'colegio-andino-demo')->sole();
        $this->school->forceFill(['name' => 'El Castor (Demo)'])->save();
        $this->schoolHr = User::query()->where('organization_id', $this->school->id)->where('role', UserRole::HumanResources)->sole();

        // The layout left by Fases 2A and 2B: El Castor's accounts and mining records inside the school organization.
        $this->admin = User::factory()->administrator($this->school)->create();
        $this->castorHr = User::factory()->hr($this->school)->create();
        $this->mining = $this->miningVacancy($this->school, ['created_by' => $this->castorHr->id]);
        $this->application = $this->miningApplication($this->mining);
        $service = app(InitialEvaluationService::class);
        $service->start($this->application, $this->castorHr, 'Inicio (prueba).');
        $service->record($this->application, $this->castorHr, $this->validScores($this->mining), 'Registro (prueba).');
        $service->decide($this->application->fresh(), $this->castorHr, ApplicationStatus::Preselected, 'Decisión humana de prueba.');
    }

    public function test_by_default_it_only_reports_and_changes_nothing(): void
    {
        $this->artisan('castor:separar-el-castor')->assertSuccessful();

        $this->assertSame($this->school->id, $this->mining->fresh()->organization_id);
        $this->assertSame($this->school->id, $this->admin->fresh()->organization_id);
        $this->assertFalse(Organization::query()->where('slug', 'el-castor')->exists());
    }

    public function test_it_moves_only_the_mining_records_and_keeps_the_school_history(): void
    {
        $schoolVacancies = Vacancy::query()->withoutGlobalScopes()->where('organization_id', $this->school->id)->whereNotNull('job_request_id')->pluck('id')->all();
        $audit = AuditLog::query()->withoutGlobalScopes()->orderBy('id')->get(['id', 'organization_id'])->toArray();

        $this->artisan('castor:separar-el-castor', ['--ejecutar' => true])->assertSuccessful();

        $castor = Organization::query()->where('slug', 'el-castor')->sole();
        $this->assertSame('El Castor', $castor->name);
        $this->assertSame('Colegio Andino de Huancayo (Demo)', $this->school->fresh()->name);

        foreach ([$this->admin, $this->castorHr] as $user) {
            $this->assertSame($castor->id, $user->fresh()->organization_id);
        }
        $this->assertSame($this->school->id, $this->schoolHr->fresh()->organization_id);

        $this->assertSame($castor->id, $this->mining->fresh()->organization_id);
        $this->assertSame($castor->id, $this->application->fresh()->organization_id);
        $this->assertSame([$castor->id], ApplicationStageHistory::query()->withoutGlobalScopes()
            ->where('application_id', $this->application->id)->distinct()->pluck('organization_id')->all());
        $evaluation = InitialEvaluation::query()->withoutGlobalScopes()->where('application_id', $this->application->id)->sole();
        $this->assertSame($castor->id, $evaluation->organization_id);
        $this->assertSame([$castor->id], InitialEvaluationScore::query()->withoutGlobalScopes()
            ->where('initial_evaluation_id', $evaluation->id)->distinct()->pluck('organization_id')->all());

        $this->assertSame($schoolVacancies, Vacancy::query()->withoutGlobalScopes()->where('organization_id', $this->school->id)->whereNotNull('job_request_id')->pluck('id')->all());
        $this->assertSame(0, Vacancy::query()->withoutGlobalScopes()->where('organization_id', $this->school->id)->whereNull('job_request_id')->count());
        // The audit trail is append-only: it keeps where each action happened.
        $this->assertSame($audit, AuditLog::query()->withoutGlobalScopes()->orderBy('id')->get(['id', 'organization_id'])->toArray());
    }

    public function test_it_is_idempotent(): void
    {
        $this->artisan('castor:separar-el-castor', ['--ejecutar' => true])->assertSuccessful();
        $state = [Organization::query()->count(), User::query()->where('organization_id', $this->school->id)->count()];

        $this->artisan('castor:separar-el-castor', ['--ejecutar' => true])->assertSuccessful();

        $this->assertSame($state, [Organization::query()->count(), User::query()->where('organization_id', $this->school->id)->count()]);
    }

    public function test_an_rrhh_account_with_inherited_activity_stays_in_the_school(): void
    {
        // The school RR. HH. also created a direct vacancy: the vacancy is mining and moves, the account does not.
        $direct = $this->miningVacancy($this->school, ['created_by' => $this->schoolHr->id]);

        $this->artisan('castor:separar-el-castor', ['--ejecutar' => true])->assertSuccessful();

        $this->assertSame($this->school->id, $this->schoolHr->fresh()->organization_id);
        $this->assertNotSame($this->school->id, $direct->fresh()->organization_id);
    }
}
