<?php

namespace App\Http\Requests\Applications;

use App\Enums\ApplicationDocumentType;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Postulación con sus documentos (R-15): `documentos[<tipo>]` es un archivo por tipo de documento. La autorización la
 * hace el controlador (Gate `apply`).
 */
class ApplyRequest extends FormRequest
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
            'documentos' => [
                'sometimes',
                'array',
                'max:'.(int) config('castor.documents.max_per_application'),
                function (string $attribute, mixed $value, Closure $fail): void {
                    foreach (array_keys((array) $value) as $type) {
                        if (ApplicationDocumentType::tryFrom((string) $type) === null) {
                            $fail('Uno de los documentos tiene un tipo que no existe.');

                            return;
                        }
                    }
                },
            ],
            'documentos.*' => DocumentRules::file(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...DocumentRules::messages('documentos.*'),
            'documentos.max' => 'Puede adjuntar como máximo '.(int) config('castor.documents.max_per_application').' documentos.',
        ];
    }

    /**
     * @return array<string, UploadedFile>
     */
    public function documents(): array
    {
        return array_filter((array) $this->file('documentos', []));
    }
}
