<?php

namespace App\Http\Requests\Applications;

/**
 * Reglas y mensajes comunes de los documentos adjuntos (R-15): formatos y tamaño de `config('castor.documents')`,
 * validados en el servidor por el contenido del archivo, no por su nombre.
 */
final class DocumentRules
{
    /**
     * @return list<string>
     */
    public static function file(): array
    {
        return [
            'file',
            'mimes:'.implode(',', config('castor.documents.mimes')),
            'max:'.(int) config('castor.documents.max_kb'),
        ];
    }

    public static function limitText(): string
    {
        $kb = (int) config('castor.documents.max_kb');

        return $kb % 1024 === 0 ? ($kb / 1024).' MB' : $kb.' KB';
    }

    /**
     * @return array<string, string>
     */
    public static function messages(string $attribute): array
    {
        return [
            "{$attribute}.file" => 'El documento no se pudo cargar. Vuelva a seleccionarlo.',
            "{$attribute}.uploaded" => 'El documento no se pudo cargar. Compruebe que no supere '.self::limitText().'.',
            "{$attribute}.mimes" => 'El documento debe ser PDF, JPG o PNG.',
            "{$attribute}.max" => 'El documento no debe superar '.self::limitText().'.',
        ];
    }
}
