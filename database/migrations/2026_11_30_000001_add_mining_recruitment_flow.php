<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2B: El Castor (mining) recruitment flow, compatible with the inherited data.
 *
 * - applications.flujo separates the flows. Every existing application becomes «heredado» and keeps its state;
 *   no inherited state is reinterpreted. The status CHECK only allows each flow its own states.
 * - New mining states (evaluacion_inicial, preseleccionado_final, no_preseleccionado_final) need 30 characters.
 * - vacancies: direct creation by RR. HH. (job_request_id becomes optional), area (backfilled from the job request of
 *   inherited vacancies) and reception closing (R-06) as a state of its own. A direct vacancy must have an area and a
 *   deadline (R-05), also at database level.
 * - initial_evaluations / initial_evaluation_scores: the initial evaluation recorded by RR. HH. (R-20).
 *
 * The rollback refuses to run while mining data exist: undoing it silently would drop evaluations and decisions.
 */
return new class extends Migration
{
    private const LEGACY_STATES = "'postulado', 'preseleccionado', 'en_evaluacion', 'en_entrevista', 'finalista', 'seleccionado', 'no_seleccionado', 'descartado'";

    private const MINING_STATES = "'postulado', 'evaluacion_inicial', 'preseleccionado_final', 'no_preseleccionado_final'";

    public function up(): void
    {
        // Applications: explicit flow; existing rows are inherited.
        DB::statement('ALTER TABLE applications DROP CONSTRAINT applications_status_valid');
        DB::statement('ALTER TABLE applications ALTER COLUMN status TYPE varchar(30)');
        DB::statement("ALTER TABLE applications ADD COLUMN flujo varchar(10) NOT NULL DEFAULT 'heredado'");
        DB::statement("ALTER TABLE applications ADD CONSTRAINT applications_flujo_valid CHECK (flujo IN ('heredado', 'minero'))");
        DB::statement('ALTER TABLE applications ADD CONSTRAINT applications_status_valid CHECK ('
            ."(flujo = 'heredado' AND status IN (".self::LEGACY_STATES.')) OR '
            ."(flujo = 'minero' AND status IN (".self::MINING_STATES.')))');

        DB::statement('ALTER TABLE application_stage_histories ALTER COLUMN from_status TYPE varchar(30)');
        DB::statement('ALTER TABLE application_stage_histories ALTER COLUMN to_status TYPE varchar(30)');

        // Vacancies: direct creation, area and reception closing.
        DB::statement('ALTER TABLE vacancies DROP CONSTRAINT vacancies_status_valid');
        DB::statement('ALTER TABLE vacancies ALTER COLUMN job_request_id DROP NOT NULL');

        Schema::table('vacancies', function (Blueprint $table) {
            $table->string('area', 120)->nullable();
            $table->timestamp('reception_closed_at')->nullable();
            $table->foreignId('reception_closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['status', 'area']);
        });

        DB::statement('UPDATE vacancies SET area = job_requests.area FROM job_requests WHERE job_requests.id = vacancies.job_request_id AND vacancies.area IS NULL');

        DB::statement("ALTER TABLE vacancies ADD CONSTRAINT vacancies_status_valid CHECK (status IN ('borrador', 'publicada', 'recepcion_cerrada', 'cerrada'))");
        DB::statement('ALTER TABLE vacancies ADD CONSTRAINT vacancies_reception_consistent CHECK ('
            ."(status = 'recepcion_cerrada' AND reception_closed_at IS NOT NULL) OR (status <> 'recepcion_cerrada' AND reception_closed_at IS NULL))");
        DB::statement('ALTER TABLE vacancies ADD CONSTRAINT vacancies_direct_has_area_and_deadline CHECK ('
            .'job_request_id IS NOT NULL OR (area IS NOT NULL AND closes_at IS NOT NULL))');

        Schema::create('initial_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('application_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('evaluated_by')->constrained('users')->restrictOnDelete();
            $table->text('observations')->nullable();
            $table->timestamp('completed_at');
            $table->timestamps();
        });

        Schema::create('initial_evaluation_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('initial_evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('evaluation_criterion_id')->constrained('evaluation_criteria')->restrictOnDelete();
            $table->decimal('score', 6, 2);
            $table->string('comment', 500)->nullable();
            $table->timestamps();

            $table->unique(['initial_evaluation_id', 'evaluation_criterion_id']);
        });
    }

    public function down(): void
    {
        $blocking = [
            'postulaciones del flujo minero' => DB::table('applications')->where('flujo', 'minero')->count(),
            'vacantes creadas sin requerimiento' => DB::table('vacancies')->whereNull('job_request_id')->count(),
            'vacantes con la recepción cerrada' => DB::table('vacancies')->where('status', 'recepcion_cerrada')->count(),
            'evaluaciones iniciales' => DB::table('initial_evaluations')->count(),
        ];
        $present = array_filter($blocking);

        if ($present !== []) {
            throw new RuntimeException('No se revierte: existen datos del flujo minero ('
                .implode(', ', array_map(fn (string $what, int $count) => "{$count} {$what}", array_keys($present), $present))
                .'). Revertir los perdería o los dejaría fuera de las restricciones.');
        }

        Schema::dropIfExists('initial_evaluation_scores');
        Schema::dropIfExists('initial_evaluations');

        DB::statement('ALTER TABLE vacancies DROP CONSTRAINT vacancies_direct_has_area_and_deadline');
        DB::statement('ALTER TABLE vacancies DROP CONSTRAINT vacancies_reception_consistent');
        DB::statement('ALTER TABLE vacancies DROP CONSTRAINT vacancies_status_valid');

        Schema::table('vacancies', function (Blueprint $table) {
            $table->dropIndex(['status', 'area']);
            $table->dropConstrainedForeignId('reception_closed_by');
            $table->dropColumn(['area', 'reception_closed_at']);
        });

        DB::statement('ALTER TABLE vacancies ALTER COLUMN job_request_id SET NOT NULL');
        DB::statement("ALTER TABLE vacancies ADD CONSTRAINT vacancies_status_valid CHECK (status IN ('borrador', 'publicada', 'cerrada'))");

        DB::statement('ALTER TABLE application_stage_histories ALTER COLUMN to_status TYPE varchar(20)');
        DB::statement('ALTER TABLE application_stage_histories ALTER COLUMN from_status TYPE varchar(20)');

        DB::statement('ALTER TABLE applications DROP CONSTRAINT applications_status_valid');
        DB::statement('ALTER TABLE applications DROP CONSTRAINT applications_flujo_valid');
        DB::statement('ALTER TABLE applications DROP COLUMN flujo');
        DB::statement('ALTER TABLE applications ALTER COLUMN status TYPE varchar(20)');
        DB::statement('ALTER TABLE applications ADD CONSTRAINT applications_status_valid CHECK (status IN ('.self::LEGACY_STATES.'))');
    }
};
