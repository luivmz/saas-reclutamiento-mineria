<?php

namespace Database\Seeders;

use App\Enums\ApplicationDocumentType;
use App\Enums\ApplicationStatus;
use App\Enums\ContractType;
use App\Enums\CriterionStage;
use App\Enums\EducationLevel;
use App\Enums\ScreeningResult;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\CandidateProfile;
use App\Models\EvaluationCriterion;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vacancy;
use App\Services\Applications\ApplicationService;
use App\Services\Applications\InitialEvaluationService;
use App\Services\Screening\ScreeningService;
use App\Services\Vacancies\VacancyService;
use Database\Seeders\Concerns\GuardsElCastorDatabase;
use Database\Seeders\Support\ElCastorOrganization;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Fase 2B: minimal, fictitious and idempotent data to walk through the mining flow (docs/demo-users.md).
 *
 * - RR. HH. de El Castor and five candidates, all new accounts with `.test` emails. An existing email is reused only
 *   if it already has the expected role and organization; otherwise the seeder stops. It never promotes or edits an
 *   existing account and never looks accounts up by name.
 * - In the own organization of El Castor (slug `el-castor`, created if missing; the inherited demo organization keeps
 *   its name and its data): a published mining vacancy with
 *   applications in every implemented stage, a second one with its reception closed and an application still in
 *   initial evaluation, and a draft one.
 * - More published calls of other areas and locations.
 * - In «Organización Demo B», only if it exists (DemoSeeder): a published mining vacancy with one application, to check
 *   the isolation. On a new database without the inherited demo the seeder works the same.
 *
 * Everything goes through the real services, so states, history, audit and notifications are consistent. Each vacancy
 * is created only if no vacancy with its title exists in its organization, so running it again adds nothing. It does
 * not delete or convert inherited data. Only the El Castor databases, never production.
 */
class CastorDemoFlowSeeder extends Seeder
{
    use GuardsElCastorDatabase;

    public const HR_EMAIL = 'rrhh@elcastor.test';

    public const HR_NAME = 'RR. HH. El Castor (demo)';

    public const MAIN_VACANCY = 'Operador(a) de Equipo Pesado - Mina (ficticia)';

    public const CLOSED_VACANCY = 'Técnico(a) de Mantenimiento Mecánico (ficticia)';

    public const DRAFT_VACANCY = 'Supervisor(a) de Seguridad y Salud Ocupacional (ficticia)';

    public const OTHER_ORG_VACANCY = 'Asistente de Almacén (Demo B, ficticia)';

    /**
     * Published calls of other areas and locations: title => [area, location, contract, positions, days open, profile].
     *
     * @var array<string, array{0: string, 1: string, 2: ContractType, 3: int, 4: int, 5: array<string, string>}>
     */
    private const MORE_CALLS = [
        'Ayudante de Perforación (ficticia)' => ['Perforación y Voladura', 'Tajo Norte - Unidad minera El Castor (ficticia)', ContractType::FixedTerm, 3, 25, [
            'education' => 'Secundaria completa (dato ficticio)',
            'experience' => 'Un año como ayudante en perforación (dato ficticio)',
            'functions' => 'Apoyar al perforista en la preparación y el control de la perforación (ficticio).',
            'competencies' => 'Trabajo en equipo y cumplimiento de estándares de seguridad (ficticio).',
        ]],
        'Electricista de Mantenimiento (ficticia)' => ['Mantenimiento Eléctrico', 'Planta concentradora El Castor (ficticia)', ContractType::FullTime, 1, 20, [
            'education' => 'Técnico en electricidad industrial (dato ficticio)',
            'experience' => 'Dos años en mantenimiento eléctrico industrial (dato ficticio)',
            'functions' => 'Mantenimiento de tableros, motores e instalaciones de la planta (ficticio).',
            'competencies' => 'Diagnóstico de fallas y trabajo seguro con energía eléctrica (ficticio).',
        ]],
        'Asistente de Recursos Humanos (ficticia)' => ['Recursos Humanos', 'Oficina Huancayo (ficticia)', ContractType::FullTime, 1, 35, [
            'education' => 'Bachiller en administración o psicología (dato ficticio)',
            'experience' => 'Un año en procesos de selección (dato ficticio)',
            'functions' => 'Apoyar la publicación de convocatorias y la revisión de postulaciones (ficticio).',
            'competencies' => 'Organización, reserva de la información y comunicación (ficticio).',
        ]],
        'Conductor(a) de Camión Cisterna (ficticia)' => ['Transporte', 'Unidad minera El Castor (ficticia)', ContractType::FixedTerm, 2, 15, [
            'education' => 'Secundaria completa y licencia de conducir profesional (dato ficticio)',
            'experience' => 'Dos años conduciendo vehículos pesados (dato ficticio)',
            'functions' => 'Riego de vías y abastecimiento de agua en la operación (ficticio).',
            'competencies' => 'Manejo defensivo y respeto de las normas de tránsito interno (ficticio).',
        ]],
    ];

    /** @var array<string, array{string, string, int, string}> email => [name, title, years, city] */
    private const CANDIDATES = [
        'postulante.minero1@correo.test' => ['Ana Quispe (ficticia)', 'Operadora de equipo pesado', 4, 'Huancayo'],
        'postulante.minero2@correo.test' => ['Benito Huamán (ficticio)', 'Operador de cargador frontal', 6, 'La Oroya'],
        'postulante.minero3@correo.test' => ['Carla Ramos (ficticia)', 'Técnica en maquinaria pesada', 3, 'Jauja'],
        'postulante.minero4@correo.test' => ['Daniel Torres (ficticio)', 'Operador de volquete', 8, 'Cerro de Pasco'],
        'postulante.minero5@correo.test' => ['Elena Mayta (ficticia)', 'Mecánica de mantenimiento', 5, 'Tarma'],
    ];

    /** Lote funcional: vacancy with example minimum filter criteria (R-18), not approved by El Castor. */
    public const FILTER_VACANCY = 'Ayudante de Perforación (ficticia)';

    /**
     * Candidates of the filter demonstration: email => [name, title, education, years, city, attaches the study
     * certificate].
     *
     * @var array<string, array{0: string, 1: string, 2: EducationLevel, 3: int, 4: string, 5: bool}>
     */
    private const FILTER_CANDIDATES = [
        'postulante.minero6@correo.test' => ['Fernando Rojas (ficticio)', 'Ayudante de perforación', EducationLevel::Technical, 3, 'Huancayo', true],
        'postulante.minero7@correo.test' => ['Gabriela Inga (ficticia)', 'Auxiliar de almacén', EducationLevel::Secondary, 0, 'Concepción', true],
        'postulante.minero8@correo.test' => ['Hugo Salazar (ficticio)', 'Técnico en perforación', EducationLevel::Bachelor, 2, 'Chupaca', false],
    ];

    public function __construct(
        private readonly VacancyService $vacancies,
        private readonly ApplicationService $applications,
        private readonly InitialEvaluationService $flow,
        private readonly ScreeningService $screening,
    ) {}

    public function run(): void
    {
        $this->ensureElCastorEnvironment();

        $castor = ElCastorOrganization::ensure();
        $demoB = Organization::query()->where('slug', 'organizacion-demo-b')->first();

        // The mining flow is the one being seeded, whatever mode this process runs in.
        $previous = [config('castor.flujo_minero'), config('queue.default')];
        config(['castor.flujo_minero' => true, 'queue.default' => 'sync']);

        try {
            DB::transaction(function () use ($castor, $demoB): void {
                $hr = $this->account(self::HR_EMAIL, self::HR_NAME, UserRole::HumanResources, $castor);
                $candidates = $this->candidates();

                $this->mainVacancy($castor, $hr, $candidates);
                $this->closedReceptionVacancy($castor, $hr, $candidates);
                $this->draftVacancy($castor, $hr);

                // Isolation case, only when the other demo organization exists (by its slug and the role of its
                // RR. HH. account, never by name).
                $hrB = $demoB === null ? null : User::query()->where('organization_id', $demoB->id)
                    ->where('role', UserRole::HumanResources)->orderBy('id')->first();

                if ($demoB !== null && $hrB !== null) {
                    $this->otherOrganizationVacancy($demoB, $hrB, $candidates);
                }

                $this->moreCalls($castor, $hr);
                $this->filterDemonstration($castor, $hr);
            });
        } finally {
            config(['castor.flujo_minero' => $previous[0], 'queue.default' => $previous[1]]);
        }

        $this->command?->info('Datos demo del flujo minero listos (idempotente).');
    }

    /**
     * @param  array<string, User>  $candidates
     */
    private function mainVacancy(Organization $castor, User $hr, array $candidates): void
    {
        if ($this->exists($castor, self::MAIN_VACANCY)) {
            return;
        }

        $vacancy = $this->publishedVacancy($hr, self::MAIN_VACANCY, 'Operaciones Mina', [
            'education' => 'Secundaria completa y licencia de conducir profesional (dato ficticio)',
            'experience' => 'Dos años operando equipo pesado en minería (dato ficticio)',
            'functions' => 'Operar equipo pesado en tajo abierto según el plan de minado y los estándares de seguridad (ficticio).',
            'competencies' => 'Trabajo en equipo, orden y cumplimiento de procedimientos de seguridad (ficticio).',
        ]);
        [$c1, $c2, $c3, $c4, $c5] = array_values($candidates);

        // Postulado.
        $this->applications->apply($c1, $vacancy);

        // En evaluación inicial, sin puntajes todavía.
        $this->flow->start($this->applications->apply($c2, $vacancy), $hr, 'Cumple los requisitos documentales (demo).');

        // Evaluación inicial registrada, decisión pendiente.
        $this->evaluated($this->applications->apply($c3, $vacancy), $hr, [15, 14]);

        // Preseleccionado y no preseleccionado: decisiones humanas con justificación.
        $this->flow->decide($this->evaluated($this->applications->apply($c4, $vacancy), $hr, [18, 17]), $hr,
            ApplicationStatus::Preselected, 'Experiencia sólida en equipo pesado y buen dominio de seguridad (decisión de demostración).');
        $this->flow->decide($this->evaluated($this->applications->apply($c5, $vacancy), $hr, [9, 11]), $hr,
            ApplicationStatus::NotPreselected, 'La experiencia acreditada no corresponde al equipo requerido (decisión de demostración).');
    }

    /**
     * @param  array<string, User>  $candidates
     */
    private function closedReceptionVacancy(Organization $castor, User $hr, array $candidates): void
    {
        if ($this->exists($castor, self::CLOSED_VACANCY)) {
            return;
        }

        $vacancy = $this->publishedVacancy($hr, self::CLOSED_VACANCY, 'Mantenimiento', [
            'education' => 'Técnico en mecánica de maquinaria pesada (dato ficticio)',
            'experience' => 'Un año en mantenimiento de equipos mineros (dato ficticio)',
            'functions' => 'Mantenimiento preventivo y correctivo de equipos (ficticio).',
            'competencies' => 'Diagnóstico de fallas y registro de mantenimiento (ficticio).',
        ]);
        $candidates = array_values($candidates);

        $this->flow->start($this->applications->apply($candidates[0], $vacancy), $hr, 'Inicio de evaluación (demo).');

        // The reception closes, but the application already received keeps its evaluation open.
        $this->vacancies->closeReception($vacancy, $hr);
    }

    private function draftVacancy(Organization $castor, User $hr): void
    {
        if ($this->exists($castor, self::DRAFT_VACANCY)) {
            return;
        }

        $this->vacancies->createDirect($hr, $this->attributes(self::DRAFT_VACANCY, 'Seguridad y Salud Ocupacional'), [
            'education' => 'Ingeniería de minas o de seguridad industrial (dato ficticio)',
            'experience' => 'Tres años supervisando seguridad en operación minera (dato ficticio)',
            'functions' => 'Supervisar el cumplimiento del programa de seguridad (ficticio).',
            'competencies' => 'Liderazgo y gestión de riesgos (ficticio).',
        ], $this->criteria());
    }

    /**
     * @param  array<string, User>  $candidates
     */
    private function otherOrganizationVacancy(Organization $demoB, User $hrB, array $candidates): void
    {
        if ($this->exists($demoB, self::OTHER_ORG_VACANCY)) {
            return;
        }

        $vacancy = $this->publishedVacancy($hrB, self::OTHER_ORG_VACANCY, 'Logística', [
            'education' => 'Secundaria completa (dato ficticio)',
            'experience' => 'Un año en almacén (dato ficticio)',
            'functions' => 'Recepción y despacho de materiales (ficticio).',
            'competencies' => 'Orden y control de inventarios (ficticio).',
        ]);

        $this->applications->apply(array_values($candidates)[4], $vacancy);
    }

    /**
     * More published calls of El Castor, in other areas and locations, so the portal and its filters have content.
     */
    private function moreCalls(Organization $castor, User $hr): void
    {
        foreach (self::MORE_CALLS as $title => [$area, $location, $contract, $positions, $days, $profile]) {
            if ($this->exists($castor, $title)) {
                continue;
            }

            $this->publishedVacancy($hr, $title, $area, $profile, [
                'location' => $location,
                'contract_type' => $contract->value,
                'positions' => $positions,
                'closes_at' => now()->addDays($days)->toDateString(),
            ], $title === self::FILTER_VACANCY ? [
                // Example values for the demonstration (R-18), not approved by El Castor.
                'education_min' => EducationLevel::Secondary->value,
                'experience_min_years' => 1,
                'required_documents' => [ApplicationDocumentType::StudyCertificate->value],
            ] : null);
        }
    }

    /**
     * @param  array<string, string>  $profile
     * @param  array<string, mixed>  $overrides
     */
    private function publishedVacancy(User $hr, string $title, string $area, array $profile, array $overrides = [], ?array $filter = null): Vacancy
    {
        $vacancy = $this->vacancies->createDirect($hr, [...$this->attributes($title, $area), ...$overrides], $profile, $this->criteria(), $filter);

        return $this->vacancies->publish($vacancy, $hr);
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(string $title, string $area): array
    {
        return [
            'title' => $title,
            'area' => $area,
            'summary' => "Convocatoria ficticia de El Castor para demostrar el flujo de reclutamiento minero: {$title}.",
            'location' => 'Unidad minera El Castor (ficticia)',
            'contract_type' => ContractType::FixedTerm->value,
            'positions' => 2,
            'opens_at' => now()->toDateString(),
            'closes_at' => now()->addDays(30)->toDateString(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function criteria(): array
    {
        return [
            ['name' => 'Experiencia en el puesto', 'stage' => CriterionStage::Evaluation->value, 'weight' => 60, 'min_score' => 0, 'max_score' => 20],
            ['name' => 'Conocimiento de seguridad minera', 'stage' => CriterionStage::Evaluation->value, 'weight' => 40, 'min_score' => 0, 'max_score' => 20],
        ];
    }

    /**
     * @param  list<int>  $scores  one per criterion, in their order
     */
    private function evaluated(Application $application, User $hr, array $scores): Application
    {
        $this->flow->start($application, $hr, 'Inicio de evaluación (demo).');

        $criteria = EvaluationCriterion::query()->withoutGlobalScopes()
            ->where('vacancy_id', $application->vacancy_id)
            ->orderBy('position')
            ->pluck('id')
            ->all();

        $this->flow->record($application, $hr, array_combine($criteria, array_map(
            fn (int $score) => ['score' => $score, 'comment' => null],
            $scores,
        )), 'Evaluación inicial de demostración.');

        return $application;
    }

    /**
     * Lote funcional (R-15, R-18, R-19): three applications to the vacancy with filter criteria, with fictitious but
     * valid PDF documents. «Apto» goes on to the initial evaluation and the preselection; «No apto» still enters the
     * evaluation (the filter never blocks it); «Sin datos suficientes» gets a justified manual review. Only once: an
     * existing application of a candidate to that vacancy is left as it is.
     */
    private function filterDemonstration(Organization $castor, User $hr): void
    {
        $vacancy = Vacancy::query()->withoutGlobalScopes()->where('organization_id', $castor->id)
            ->where('title', self::FILTER_VACANCY)->first();

        if ($vacancy === null) {
            return;
        }

        foreach (self::FILTER_CANDIDATES as $email => [$name, $title, $education, $years, $city, $certificate]) {
            $candidate = $this->account($email, $name, UserRole::Candidate, null);

            if (! CandidateProfile::query()->where('user_id', $candidate->id)->exists()) {
                CandidateProfile::factory()->withCv()->create([
                    'user_id' => $candidate->id,
                    'phone' => '902'.str_pad((string) $candidate->id, 6, '0', STR_PAD_LEFT),
                    'city' => $city,
                    'education_level' => $education,
                    'professional_title' => $title,
                    'years_of_experience' => $years,
                    'summary' => 'Perfil profesional ficticio creado para la demostración del filtro.',
                ]);
            }

            if (Application::query()->withoutGlobalScopes()->where('vacancy_id', $vacancy->id)->where('candidate_id', $candidate->id)->exists()) {
                continue;
            }

            $application = $this->applications->apply($candidate, $vacancy, $certificate
                ? [ApplicationDocumentType::StudyCertificate->value => $this->fictitiousPdf('certificado-de-estudios-ficticio.pdf', $name)]
                : []);

            match ($this->screening->effectiveResult($application)) {
                ScreeningResult::Apt => $this->flow->decide($this->evaluated($application, $hr, [16, 15]), $hr,
                    ApplicationStatus::Preselected, 'Cumple los requisitos mínimos y obtuvo buen puntaje en la evaluación inicial (demostración).'),
                ScreeningResult::NotApt => $this->flow->start($application, $hr, 'El filtro es informativo: RR. HH. revisa igualmente la postulación (demostración).'),
                ScreeningResult::InsufficientData => $this->screening->review($application, $hr, ScreeningResult::Apt,
                    'RR. HH. verificó la constancia de estudios con la institución educativa (demostración).'),
                default => null,
            };
        }
    }

    /**
     * A small, valid and fictitious PDF to attach as a document.
     */
    private function fictitiousPdf(string $name, string $holder): UploadedFile
    {
        $text = 'Documento ficticio de demostracion - '.preg_replace('/[^A-Za-z ]/', '', $holder);
        $stream = "BT /F1 12 Tf 72 720 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= str_pad((string) $offset, 10, '0', STR_PAD_LEFT)." 00000 n \n";
        }

        $pdf .= 'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
        $path = tempnam(sys_get_temp_dir(), 'castor-doc-');
        file_put_contents($path, $pdf);

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    private function exists(Organization $organization, string $title): bool
    {
        return Vacancy::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('title', $title)
            ->exists();
    }

    /**
     * @return array<string, User>
     */
    private function candidates(): array
    {
        $candidates = [];

        foreach (self::CANDIDATES as $email => [$name, $title, $years, $city]) {
            $user = $this->account($email, $name, UserRole::Candidate, null);

            if (! CandidateProfile::query()->where('user_id', $user->id)->exists()) {
                CandidateProfile::factory()->withCv()->create([
                    'user_id' => $user->id,
                    'phone' => '901'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT),
                    'city' => $city,
                    'education_level' => EducationLevel::Technical,
                    'professional_title' => $title,
                    'years_of_experience' => $years,
                    'summary' => 'Perfil profesional ficticio creado para la demostración minera.',
                ]);
            }

            $candidates[$email] = $user;
        }

        return $candidates;
    }

    /**
     * Existing account with the expected role and organization, or a new one. Never promotes or changes an account.
     */
    private function account(string $email, string $name, UserRole $role, ?Organization $organization): User
    {
        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null) {
            if ($existing->role === $role && $existing->organization_id === $organization?->id) {
                return $existing;
            }

            throw new RuntimeException("El correo {$email} ya pertenece a otra cuenta (id {$existing->id}); no se modifica ni se promueve.");
        }

        return User::factory()->create([
            'name' => $name,
            'email' => $email,
            'role' => $role,
            'organization_id' => $organization?->id,
            ...$this->demoAccountAttributes(),
        ]);
    }
}
