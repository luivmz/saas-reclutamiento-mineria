<?php

namespace App\Http\Requests\Applications;

use App\Enums\ApplicationStatus;
use App\Services\Applications\InitialEvaluationService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Fase 2B (R-21): human preselection decision of RR. HH., always with a justification.
 */
class PreselectionDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('evaluateInitially', $this->route('application'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in([ApplicationStatus::Preselected->value, ApplicationStatus::NotPreselected->value])],
            'justification' => ['required', 'string', 'min:'.InitialEvaluationService::MIN_JUSTIFICATION, 'max:2000'],
        ];
    }

    public function decision(): ApplicationStatus
    {
        return ApplicationStatus::from($this->validated('decision'));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'decision.required' => 'Elija «Preseleccionado» o «No preseleccionado».',
            'decision.in' => 'Elija «Preseleccionado» o «No preseleccionado».',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['decision' => 'decisión', 'justification' => 'justificación'];
    }
}
