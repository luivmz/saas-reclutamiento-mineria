<?php

namespace App\Http\Requests\Applications;

use App\Enums\ApplicationDocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Documento que el postulante añade a su postulación ya registrada (R-15). La autorización la hace el controlador
 * (política `attachDocument`).
 */
class ApplicationDocumentRequest extends FormRequest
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
            'tipo' => ['required', Rule::enum(ApplicationDocumentType::class)],
            'archivo' => ['required', ...DocumentRules::file()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...DocumentRules::messages('archivo'),
            'tipo.required' => 'Elija el tipo de documento.',
            'tipo.enum' => 'Elija un tipo de documento de la lista.',
            'archivo.required' => 'Seleccione el archivo del documento.',
        ];
    }
}
