<?php

namespace App\Http\Requests\Vacancies;

use App\Enums\ApplicationDocumentType;
use App\Enums\ContractType;
use App\Enums\CriterionStage;
use App\Enums\EducationLevel;
use App\Enums\VacancyStatus;
use App\Models\Vacancy;
use App\Services\Screening\FilterCriteria;
use App\Services\Vacancies\VacancyService;
use App\Support\MiningFlow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VacancyFormRequest extends FormRequest
{
    /** Fase 2B: fields that are fixed once a direct vacancy is published (VacancyService::EDITABLE_WHEN_PUBLISHED). */
    private const FIXED_WHEN_PUBLISHED = [
        'title', 'area', 'location', 'contract_type', 'positions', 'opens_at', 'target_completion_at', 'job_request_id',
        'profile', 'criteria', 'filter',
    ];

    public function authorize(): bool
    {
        $vacancy = $this->route('vacancy');

        return $vacancy instanceof Vacancy
            ? $this->user()->can('update', $vacancy)
            : $this->user()->can('create', Vacancy::class);
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        if (! MiningFlow::enabled()) {
            return $this->legacyRules();
        }

        $vacancy = $this->route('vacancy');

        // Not editable any more: VacancyService::updateDirect answers with the rule instead of field errors.
        if ($vacancy instanceof Vacancy && ! in_array($vacancy->status, [VacancyStatus::Draft, VacancyStatus::Published], true)) {
            return [];
        }

        if ($vacancy instanceof Vacancy && $vacancy->status === VacancyStatus::Published) {
            // Fase 2B (R-06): only the description and the deadline change once published. Any other field is refused,
            // not silently ignored.
            return [
                'summary' => ['required', 'string', 'max:3000'],
                'closes_at' => ['required', 'date', 'after_or_equal:today'],
                ...array_fill_keys(self::FIXED_WHEN_PUBLISHED, ['prohibited']),
            ];
        }

        return $this->miningRules();
    }

    /**
     * Fase 2B (R-05): direct vacancy of RR. HH. with position, area, place, description, requirements and a mandatory
     * deadline. Only criteria of the initial evaluation; no job request and no operational-risk target (ML-01).
     *
     * @return array<string, array<mixed>>
     */
    private function miningRules(): array
    {
        return [
            'job_request_id' => ['prohibited'],
            'target_completion_at' => ['prohibited'],
            'title' => ['required', 'string', 'max:150'],
            'area' => ['required', 'string', 'max:120'],
            'summary' => ['required', 'string', 'max:3000'],
            'location' => ['required', 'string', 'max:120'],
            'contract_type' => ['required', Rule::enum(ContractType::class)],
            'positions' => ['required', 'integer', 'min:1', 'max:50'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['required', 'date', 'after_or_equal:today', 'after_or_equal:opens_at'],
            ...$this->profileRules(),
            'criteria' => ['required', 'array', 'min:1', 'max:12'],
            ...$this->criterionRules([Rule::in([CriterionStage::Evaluation->value])]),
            // Lote funcional (R-18): criterios mínimos de filtro, todos opcionales.
            'filter' => ['nullable', 'array'],
            'filter.education_min' => ['nullable', Rule::enum(EducationLevel::class)],
            'filter.experience_min_years' => ['nullable', 'integer', 'min:0', 'max:40'],
            'filter.required_documents' => ['nullable', 'array'],
            'filter.required_documents.*' => ['distinct', Rule::in(array_map(fn (ApplicationDocumentType $type) => $type->value, ApplicationDocumentType::requirable()))],
        ];
    }

    /**
     * Lote funcional (R-18): the minimum filter criteria, normalized, or null when the request does not send them.
     *
     * @return array<string, mixed>|null
     */
    public function filterAttributes(): ?array
    {
        return $this->has('filter') ? FilterCriteria::fromArray((array) $this->validated('filter', []))->toArray() : null;
    }

    /**
     * Inherited flow (RF-05 to RF-07): the vacancy comes from an approved job request.
     *
     * @return array<string, array<mixed>>
     */
    private function legacyRules(): array
    {
        $isUpdate = $this->route('vacancy') instanceof Vacancy;

        return [
            'job_request_id' => $isUpdate
                ? ['exclude']
                : ['required', 'integer', Rule::exists('job_requests', 'id')->where('organization_id', $this->user()->organization_id)],
            'title' => ['required', 'string', 'max:150'],
            'summary' => ['required', 'string', 'max:3000'],
            'location' => ['required', 'string', 'max:120'],
            'contract_type' => ['required', Rule::enum(ContractType::class)],
            'positions' => ['required', 'integer', 'min:1', 'max:50'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date', 'after_or_equal:opens_at'],
            // GAP-01: plazo objetivo de cierre del proceso. Opcional -- sin el
            // la vacante funciona igual, solo se queda sin estimacion de
            // riesgo -- y siempre posterior al cierre de postulaciones, igual
            // que el CHECK de la tabla.
            'target_completion_at' => ['nullable', 'date', 'after:closes_at'],
            ...$this->profileRules(),
            'criteria' => ['present', 'array', 'max:12'],
            ...$this->criterionRules([Rule::enum(CriterionStage::class)]),
        ];
    }

    /**
     * @return array<string, array<mixed>>
     */
    private function profileRules(): array
    {
        return [
            'profile' => ['required', 'array'],
            'profile.education' => ['required', 'string', 'max:200'],
            'profile.experience' => ['required', 'string', 'max:200'],
            'profile.functions' => ['required', 'string', 'max:3000'],
            'profile.competencies' => ['required', 'string', 'max:3000'],
        ];
    }

    /**
     * @param  array<mixed>  $stageRules
     * @return array<string, array<mixed>>
     */
    private function criterionRules(array $stageRules): array
    {
        return [
            'criteria.*.name' => ['required', 'string', 'max:120', 'distinct:ignore_case'],
            'criteria.*.stage' => ['required', ...$stageRules],
            'criteria.*.weight' => ['required', 'numeric', 'gt:0', 'max:100'],
            'criteria.*.min_score' => ['required', 'numeric', 'min:0', 'max:1000'],
            'criteria.*.max_score' => ['required', 'numeric', 'gt:criteria.*.min_score', 'max:1000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function vacancyAttributes(): array
    {
        return $this->safe()->only(['title', 'area', 'summary', 'location', 'contract_type', 'positions', 'opens_at', 'closes_at', 'target_completion_at']);
    }

    /**
     * @return array<string, string>|null
     */
    public function profileAttributes(): ?array
    {
        return $this->validated('profile');
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    public function criteriaAttributes(): ?array
    {
        $criteria = $this->validated('criteria');

        return is_array($criteria) ? array_values($criteria) : null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        if (! MiningFlow::enabled()) {
            return [];
        }

        return [
            'closes_at.required' => 'La fecha límite de postulación es obligatoria.',
            'closes_at.after_or_equal' => 'La fecha límite de postulación no puede ser anterior a hoy ni al inicio de postulaciones.',
            'criteria.*.stage.in' => 'En la versión minera los criterios son de evaluación inicial; las entrevistas están fuera del alcance.',
            '*.prohibited' => 'Este dato no se puede modificar con la vacante publicada.',
            'job_request_id.prohibited' => 'En la versión minera la vacante se crea directamente, sin requerimiento.',
            'target_completion_at.prohibited' => 'El plazo objetivo del riesgo operacional (ML-01) está fuera de la versión minera.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $mining = MiningFlow::enabled();

        return [
            'job_request_id' => 'requerimiento aprobado',
            'title' => $mining ? 'cargo' : 'título',
            'area' => 'área',
            'summary' => 'descripción',
            'location' => $mining ? 'ubicación' : 'lugar de trabajo',
            'contract_type' => 'tipo de contrato',
            'positions' => 'plazas',
            'opens_at' => 'inicio de postulaciones',
            'closes_at' => $mining ? 'fecha límite de postulación' : 'cierre de postulaciones',
            'target_completion_at' => 'plazo objetivo de cierre del proceso',
            'profile.education' => 'formación académica',
            'profile.experience' => 'experiencia',
            'profile.functions' => 'funciones',
            'profile.competencies' => 'competencias',
            'criteria' => 'criterios de evaluación',
            'criteria.*.name' => 'nombre del criterio',
            'criteria.*.stage' => 'etapa del criterio',
            'criteria.*.weight' => 'ponderación',
            'criteria.*.min_score' => 'puntaje mínimo',
            'criteria.*.max_score' => 'puntaje máximo',
        ];
    }

    /**
     * Fase 2B: the list of fields that stay editable once published, for the edit page.
     *
     * @return list<string>
     */
    public static function editableWhenPublished(): array
    {
        return VacancyService::EDITABLE_WHEN_PUBLISHED;
    }
}
