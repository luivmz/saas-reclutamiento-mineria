<?php

namespace App\Services\Screening;

use App\Enums\ApplicationDocumentType;
use App\Enums\EducationLevel;

/**
 * Criterios mínimos de filtro de una vacante (R-18), configurados por RR. HH. Solo usan datos estructurados del perfil y
 * de la postulación: la formación y los años de experiencia declarados, y los tipos de documento adjuntos. No se lee el
 * contenido de ningún PDF ni se usan criterios médicos, de edad, sexo u otros ajenos al informe. Ningún valor está
 * aprobado por El Castor: los de la demostración son ejemplos.
 */
final readonly class FilterCriteria
{
    /**
     * @param  list<ApplicationDocumentType>  $requiredDocuments
     */
    public function __construct(
        public ?EducationLevel $educationMin = null,
        public ?int $experienceMinYears = null,
        public array $requiredDocuments = [],
    ) {}

    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function fromArray(?array $data): self
    {
        $data ??= [];
        $documents = collect($data['required_documents'] ?? [])
            ->map(fn (mixed $type) => $type instanceof ApplicationDocumentType ? $type : ApplicationDocumentType::tryFrom((string) $type))
            ->filter(fn (?ApplicationDocumentType $type) => $type !== null && $type !== ApplicationDocumentType::Other)
            ->unique(fn (ApplicationDocumentType $type) => $type->value)
            ->sortBy(fn (ApplicationDocumentType $type) => array_search($type, ApplicationDocumentType::cases(), true))
            ->values()
            ->all();
        $years = $data['experience_min_years'] ?? null;

        return new self(
            EducationLevel::tryFrom((string) ($data['education_min'] ?? '')),
            $years === null || $years === '' ? null : max(0, (int) $years),
            $documents,
        );
    }

    /**
     * @return array{education_min: string|null, experience_min_years: int|null, required_documents: list<string>}
     */
    public function toArray(): array
    {
        return [
            'education_min' => $this->educationMin?->value,
            'experience_min_years' => $this->experienceMinYears,
            'required_documents' => array_map(fn (ApplicationDocumentType $type) => $type->value, $this->requiredDocuments),
        ];
    }

    public function isEmpty(): bool
    {
        return $this->educationMin === null && $this->experienceMinYears === null && $this->requiredDocuments === [];
    }

    /**
     * Human-readable list of the configured criteria, for the vacancy and the application file.
     *
     * @return list<string>
     */
    public function describe(): array
    {
        $lines = [];

        if ($this->educationMin !== null) {
            $lines[] = "Formación mínima: {$this->educationMin->label()}";
        }

        if ($this->experienceMinYears !== null) {
            $lines[] = "Experiencia mínima: {$this->experienceMinYears} ".($this->experienceMinYears === 1 ? 'año' : 'años');
        }

        foreach ($this->requiredDocuments as $type) {
            $lines[] = "Documento obligatorio: {$type->label()}";
        }

        return $lines;
    }
}
