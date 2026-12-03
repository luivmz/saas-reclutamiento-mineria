<?php

namespace App\Console\Commands;

use App\Enums\ApplicationFlow;
use App\Enums\UserRole;
use App\Models\Organization;
use Database\Seeders\Support\ElCastorOrganization;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Preparación del despliegue. En las bases creadas antes de este lote, las cuentas y los registros mineros de El Castor
 * (Fases 2A y 2B) vivían en la organización demo heredada (el colegio). Este comando los traslada a la organización
 * propia de El Castor, sin tocar los registros escolares.
 *
 * Qué se traslada, siempre por relaciones y atributos persistentes (nunca por título, nombre o correo):
 * - las vacantes del flujo minero de esa organización (sin requerimiento) y lo que cuelga de ellas: perfil, criterios,
 *   postulaciones, historial de etapas y evaluación inicial con sus puntajes;
 * - las cuentas de administrador (rol creado para El Castor en la Fase 2A);
 * - las cuentas de RR. HH. que crearon vacantes mineras y no tienen actividad heredada (vacantes con requerimiento,
 *   cambios de requerimientos ni cambios de etapa de postulaciones heredadas).
 *
 * La auditoría es de solo inserción y no se modifica: conserva la organización donde ocurrió cada acción. Sin
 * `--ejecutar` solo informa. Es idempotente. Si una vacante minera tuviera registros del flujo heredado (evaluaciones,
 * entrevistas, evidencias o decisiones finales), se detiene sin cambiar nada.
 */
class SeparateElCastorOrganization extends Command
{
    protected $signature = 'castor:separar-el-castor {--ejecutar : Aplica el traslado; sin esta opción solo informa}';

    protected $description = 'Traslada los registros mineros de El Castor desde la organización demo heredada a la organización propia de El Castor.';

    private const INHERITED_SLUG = 'colegio-andino-demo';

    /** The name this branch gave the inherited organization in the previous visual batch; it is restored. */
    private const BRAND_NAME_GIVEN = 'El Castor (Demo)';

    private const INHERITED_NAME = 'Colegio Andino de Huancayo (Demo)';

    public function handle(): int
    {
        $school = Organization::query()->where('slug', self::INHERITED_SLUG)->first();

        if ($school === null) {
            $this->info('No existe la organización demo heredada: no hay nada que separar.');

            return self::SUCCESS;
        }

        $plan = $this->plan($school);
        $this->table(['Tabla', 'Registros que pasan a El Castor'], collect($plan)->map(fn (Collection $ids, string $table) => [$table, $ids->count()])->values()->all());

        if ($school->name === self::BRAND_NAME_GIVEN) {
            $this->line(sprintf('La organización heredada recupera su nombre: «%s».', self::INHERITED_NAME));
        }

        if (! $this->option('ejecutar')) {
            $this->info('Simulación: no se cambió nada. Use --ejecutar para aplicar el traslado.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($school, $plan): void {
            $castor = ElCastorOrganization::ensure();

            foreach ($plan as $table => $ids) {
                foreach ($ids->chunk(500) as $chunk) {
                    DB::table($table)->whereIn('id', $chunk->all())->update(['organization_id' => $castor->id]);
                }
            }

            if ($school->name === self::BRAND_NAME_GIVEN) {
                $school->forceFill(['name' => self::INHERITED_NAME])->save();
            }
        });

        $this->info('Traslado aplicado. La auditoría no se modificó.');

        return self::SUCCESS;
    }

    /**
     * Row ids per table that belong to El Castor's mining tenant.
     *
     * @return array<string, Collection<int, int>>
     */
    private function plan(Organization $school): array
    {
        $vacancies = DB::table('vacancies')->where('organization_id', $school->id)->whereNull('job_request_id')->pluck('id');
        $applications = DB::table('applications')->whereIn('vacancy_id', $vacancies)->pluck('id');

        $this->refuseInheritedRecords($vacancies, $applications);

        $evaluations = DB::table('initial_evaluations')->whereIn('application_id', $applications)->pluck('id');
        $legacyApplications = DB::table('applications')->where('organization_id', $school->id)
            ->where('flujo', ApplicationFlow::Legacy->value)->pluck('id');

        $hr = DB::table('users')
            ->where('organization_id', $school->id)
            ->where('role', UserRole::HumanResources->value)
            ->whereIn('id', DB::table('vacancies')->whereIn('id', $vacancies)->select('created_by'))
            ->whereNotIn('id', DB::table('vacancies')->whereNotNull('job_request_id')->whereNotNull('created_by')->select('created_by'))
            ->whereNotIn('id', DB::table('job_request_status_histories')->whereNotNull('changed_by')->select('changed_by'))
            ->whereNotIn('id', DB::table('application_stage_histories')->whereIn('application_id', $legacyApplications)
                ->whereNotNull('changed_by')->select('changed_by'))
            ->pluck('id');
        $administrators = DB::table('users')->where('organization_id', $school->id)
            ->where('role', UserRole::Administrator->value)->pluck('id');

        return [
            'users' => $administrators->merge($hr)->unique()->values(),
            'vacancies' => $vacancies,
            'job_profiles' => DB::table('job_profiles')->whereIn('vacancy_id', $vacancies)->pluck('id'),
            'evaluation_criteria' => DB::table('evaluation_criteria')->whereIn('vacancy_id', $vacancies)->pluck('id'),
            'applications' => $applications,
            'application_stage_histories' => DB::table('application_stage_histories')->whereIn('application_id', $applications)->pluck('id'),
            'initial_evaluations' => $evaluations,
            'initial_evaluation_scores' => DB::table('initial_evaluation_scores')->whereIn('initial_evaluation_id', $evaluations)->pluck('id'),
        ];
    }

    /**
     * @param  Collection<int, int>  $vacancies
     * @param  Collection<int, int>  $applications
     */
    private function refuseInheritedRecords(Collection $vacancies, Collection $applications): void
    {
        $found = [
            'postulaciones heredadas' => DB::table('applications')->whereIn('id', $applications)->where('flujo', ApplicationFlow::Legacy->value)->count(),
            'evaluaciones' => DB::table('evaluations')->whereIn('application_id', $applications)->count(),
            'entrevistas' => DB::table('interviews')->whereIn('application_id', $applications)->count(),
            'evidencias' => DB::table('evidence_items')->whereIn('application_id', $applications)->count(),
            'decisiones finales' => DB::table('selection_decisions')->whereIn('vacancy_id', $vacancies)->count(),
        ];
        $found = array_filter($found);

        if ($found !== []) {
            throw new RuntimeException('Las vacantes mineras tienen registros del flujo heredado ('.implode(', ', array_map(
                fn (string $what, int $count) => "{$count} {$what}",
                array_keys($found),
                $found,
            )).'). No se cambió nada: revíselos antes de separar.');
        }
    }
}
