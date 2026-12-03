<?php

namespace Tests\Feature\MiningFlow;

use App\Models\Application;
use App\Models\Organization;
use App\Models\Vacancy;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\BuildsMiningScenario;
use Tests\TestCase;

/**
 * Fase 2B: the database keeps the two flows apart (no inherited state in a mining application and vice versa), keeps
 * the reception closing consistent, and the migration refuses to roll back while mining data exist.
 */
class MiningFlowSchemaTest extends TestCase
{
    use BuildsMiningScenario, RefreshDatabase;

    private const MIGRATION = '2026_11_30_000001_add_mining_recruitment_flow.php';

    private function assertRejectedBy(string $constraint, callable $statement): void
    {
        try {
            DB::transaction($statement);
            $this->fail("La sentencia debía violar {$constraint}.");
        } catch (QueryException $exception) {
            $this->assertStringContainsString($constraint, $exception->getMessage());
        }
    }

    public function test_each_flow_only_accepts_its_own_states(): void
    {
        $vacancy = $this->miningVacancy(Organization::factory()->create());
        $mining = $this->miningApplication($vacancy);
        $inherited = Application::factory()->for($vacancy)->create();

        $this->assertRejectedBy('applications_status_valid', fn () => DB::table('applications')->where('id', $mining->id)->update(['status' => 'preseleccionado']));
        $this->assertRejectedBy('applications_status_valid', fn () => DB::table('applications')->where('id', $mining->id)->update(['status' => 'finalista']));
        $this->assertRejectedBy('applications_status_valid', fn () => DB::table('applications')->where('id', $inherited->id)->update(['status' => 'preseleccionado_final']));
        $this->assertRejectedBy('applications_flujo_valid', fn () => DB::table('applications')->where('id', $inherited->id)->update(['flujo' => 'otro']));

        DB::table('applications')->where('id', $mining->id)->update(['status' => 'no_preseleccionado_final']);
        $this->assertSame('no_preseleccionado_final', DB::table('applications')->where('id', $mining->id)->value('status'));
    }

    public function test_the_reception_closing_and_the_direct_vacancy_rules_hold_in_the_database(): void
    {
        $vacancy = $this->miningVacancy(Organization::factory()->create());

        $this->assertRejectedBy('vacancies_reception_consistent', fn () => DB::table('vacancies')->where('id', $vacancy->id)->update(['status' => 'recepcion_cerrada']));
        $this->assertRejectedBy('vacancies_direct_has_area_and_deadline', fn () => DB::table('vacancies')->where('id', $vacancy->id)->update(['closes_at' => null]));
        $this->assertRejectedBy('vacancies_status_valid', fn () => DB::table('vacancies')->where('id', $vacancy->id)->update(['status' => 'archivada']));

        DB::table('vacancies')->where('id', $vacancy->id)->update(['status' => 'recepcion_cerrada', 'reception_closed_at' => now()]);
        $this->assertSame('recepcion_cerrada', DB::table('vacancies')->where('id', $vacancy->id)->value('status'));
    }

    public function test_an_inherited_vacancy_keeps_its_job_request_and_takes_its_area(): void
    {
        $inherited = Vacancy::factory()->configured()->create();

        $this->assertNotNull($inherited->job_request_id);
        $this->assertFalse($inherited->fresh()->isDirect());
    }

    public function test_the_migration_refuses_to_roll_back_while_mining_data_exist(): void
    {
        $migration = require database_path('migrations/'.self::MIGRATION);
        $this->miningApplication($this->miningVacancy(Organization::factory()->create()));

        try {
            $migration->down();
            $this->fail('La migración no debe revertirse con datos del flujo minero.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('No se revierte', $exception->getMessage());
            $this->assertStringContainsString('postulaciones del flujo minero', $exception->getMessage());
        }

        $this->assertTrue(DB::getSchemaBuilder()->hasTable('initial_evaluations'));
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('applications', 'flujo'));
    }
}
