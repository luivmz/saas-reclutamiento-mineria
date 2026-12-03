import { Filter } from 'lucide-react';
import InputError from '@/components/input-error';
import { Section } from '@/components/page';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Presented } from '@/types';

export type FilterInput = {
    education_min: string;
    experience_min_years: string;
    required_documents: string[];
};

export const emptyFilter: FilterInput = {
    education_min: '',
    experience_min_years: '',
    required_documents: [],
};

/**
 * Lote funcional (R-18): criterios mínimos de filtro de la vacante, todos
 * opcionales. Usan solo datos estructurados del perfil (formación y años de
 * experiencia) y los documentos adjuntos. El filtro clasifica como apto, no
 * apto o sin datos suficientes; es informativo y no descarta a nadie.
 */
export function VacancyFilterFields({
    value,
    onChange,
    educationLevels,
    documentTypes,
    errors,
    locked = false,
}: {
    value: FilterInput;
    onChange: (value: FilterInput) => void;
    educationLevels: { value: string; label: string }[];
    documentTypes: Presented[];
    errors: Record<string, string | undefined>;
    locked?: boolean;
}) {
    const toggle = (type: string, checked: boolean) =>
        onChange({
            ...value,
            required_documents: checked
                ? [...value.required_documents, type]
                : value.required_documents.filter((item) => item !== type),
        });

    return (
        <Section
            title="Filtro de requisitos mínimos"
            description="Opcional. Al postular, el sistema compara estos requisitos con el perfil y los documentos de cada postulante y lo clasifica como apto, no apto o sin datos suficientes. El resultado es solo para RR. HH.: no cambia la etapa ni descarta a nadie. Se fija con la vacante en borrador."
            data-cy="vacancy-filter"
        >
            <div className="grid gap-5 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="filter-education">Formación mínima</Label>
                    <select
                        id="filter-education"
                        className="border-input bg-background h-9 rounded-md border px-3 text-sm disabled:opacity-60"
                        value={value.education_min}
                        disabled={locked}
                        onChange={(event) =>
                            onChange({
                                ...value,
                                education_min: event.target.value,
                            })
                        }
                        aria-invalid={Boolean(errors['filter.education_min'])}
                        aria-describedby="filter-education-error"
                        data-cy="filter-education"
                    >
                        <option value="">Sin requisito</option>
                        {educationLevels.map((level) => (
                            <option key={level.value} value={level.value}>
                                {level.label}
                            </option>
                        ))}
                    </select>
                    <InputError
                        id="filter-education-error"
                        message={errors['filter.education_min']}
                    />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="filter-experience">
                        Experiencia mínima (años)
                    </Label>
                    <Input
                        id="filter-experience"
                        type="number"
                        min={0}
                        max={40}
                        inputMode="numeric"
                        placeholder="Sin requisito"
                        value={value.experience_min_years}
                        disabled={locked}
                        onChange={(event) =>
                            onChange({
                                ...value,
                                experience_min_years: event.target.value,
                            })
                        }
                        aria-invalid={Boolean(
                            errors['filter.experience_min_years'],
                        )}
                        aria-describedby="filter-experience-error"
                        data-cy="filter-experience"
                    />
                    <InputError
                        id="filter-experience-error"
                        message={errors['filter.experience_min_years']}
                    />
                </div>
            </div>
            <fieldset className="mt-5 space-y-3" disabled={locked}>
                <legend className="text-sm font-medium">
                    Documentos obligatorios
                </legend>
                <p className="text-muted-foreground text-xs leading-relaxed">
                    Quien no adjunte un documento marcado queda «sin datos
                    suficientes», no «no apto»: RR. HH. puede revisarlo.
                </p>
                <div className="grid gap-2 sm:grid-cols-2">
                    {documentTypes.map((type) => (
                        <label
                            key={type.value}
                            className="flex items-center gap-2 text-sm"
                        >
                            <Checkbox
                                checked={value.required_documents.includes(
                                    type.value,
                                )}
                                onCheckedChange={(checked) =>
                                    toggle(type.value, checked === true)
                                }
                                data-cy={`filter-document-${type.value}`}
                            />
                            {type.label}
                        </label>
                    ))}
                </div>
                <InputError message={errors['filter.required_documents']} />
            </fieldset>
            {locked && (
                <p
                    className="text-muted-foreground mt-4 flex items-center gap-2 text-xs"
                    data-cy="vacancy-filter-locked"
                >
                    <Filter className="size-3.5" aria-hidden="true" />
                    Con la vacante publicada, los requisitos mínimos ya no se
                    modifican.
                </p>
            )}
        </Section>
    );
}
