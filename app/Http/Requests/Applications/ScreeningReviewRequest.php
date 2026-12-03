<?php

namespace App\Http\Requests\Applications;

use App\Enums\ScreeningResult;
use App\Services\Screening\ScreeningService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Revisión manual del filtro (R-19): «Apto» o «No apto» con justificación. La autorización la hace el controlador
 * (política `screen`).
 */
class ScreeningReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'result' => ['required', Rule::in(array_map(fn (ScreeningResult $result) => $result->value, ScreeningResult::reviewable()))],
            'justification' => ['required', 'string', 'min:'.ScreeningService::MIN_JUSTIFICATION, 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'result.required' => 'Elija el resultado de su revisión.',
            'result.in' => 'La revisión debe ser «Apto» o «No apto».',
            'justification.required' => 'La justificación es obligatoria.',
            'justification.min' => 'La justificación debe tener al menos '.ScreeningService::MIN_JUSTIFICATION.' caracteres.',
        ];
    }
}
