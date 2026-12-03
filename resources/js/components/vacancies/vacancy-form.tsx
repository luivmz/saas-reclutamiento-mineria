import { Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import VacancyController from '@/actions/App/Http/Controllers/Vacancies/VacancyController';
import { FormField, NativeSelect } from '@/components/form-controls';
import InputError from '@/components/input-error';
import { Section } from '@/components/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Presented, Vacancy } from '@/types';
import {
    emptyFilter,
    VacancyFilterFields,
    type FilterInput,
} from '@/components/vacancies/vacancy-filter-fields';

export type JobRequestOption = {
    id: number;
    code: string;
    position_title: string;
    area: string;
    headcount: number;
    contract_type: string;
};

type CriterionInput = {
    name: string;
    stage: string;
    weight: string;
    min_score: string;
    max_score: string;
};

type ProfileInput = {
    education: string;
    experience: string;
    functions: string;
    competencies: string;
};

export type VacancyFormData = {
    job_request_id: string;
    title: string;
    /** Fase 2B: área de la vacante. */
    area: string;
    summary: string;
    location: string;
    contract_type: string;
    positions: string;
    opens_at: string;
    closes_at: string;
    /** GAP-01: plazo objetivo de cierre del proceso (datetime-local). */
    target_completion_at: string;
    profile: ProfileInput;
    criteria: CriterionInput[];
    /** Lote funcional (R-18): criterios mínimos de filtro. */
    filter: FilterInput;
};

/** Fase 2B: criterios sugeridos de la versión minera, solo de evaluación inicial. */
const suggestedMiningCriteria: CriterionInput[] = [
    {
        name: 'Experiencia en el puesto',
        stage: 'evaluacion',
        weight: '60',
        min_score: '0',
        max_score: '20',
    },
    {
        name: 'Conocimiento de seguridad minera',
        stage: 'evaluacion',
        weight: '40',
        min_score: '0',
        max_score: '20',
    },
];

const suggestedCriteria: CriterionInput[] = [
    {
        name: 'Conocimientos pedagógicos',
        stage: 'evaluacion',
        weight: '40',
        min_score: '0',
        max_score: '20',
    },
    {
        name: 'Clase modelo',
        stage: 'evaluacion',
        weight: '30',
        min_score: '0',
        max_score: '20',
    },
    {
        name: 'Entrevista personal',
        stage: 'entrevista',
        weight: '30',
        min_score: '0',
        max_score: '20',
    },
];

export function initialVacancyData(
    vacancy?: Vacancy,
    jobRequest?: JobRequestOption,
    mining = false,
): VacancyFormData {
    if (vacancy) {
        return {
            job_request_id: String(vacancy.job_request?.id ?? ''),
            title: vacancy.title,
            area: vacancy.area ?? '',
            summary: vacancy.summary,
            location: vacancy.location,
            contract_type: vacancy.contract_type.value,
            positions: String(vacancy.positions),
            opens_at: vacancy.opens_at ?? '',
            closes_at: vacancy.closes_at ?? '',
            // El backend lo entrega en ISO 8601; el input datetime-local necesita
            // `YYYY-MM-DDTHH:mm`, sin zona.
            target_completion_at:
                vacancy.target_completion_at?.slice(0, 16) ?? '',
            profile: {
                education: vacancy.profile?.education ?? '',
                experience: vacancy.profile?.experience ?? '',
                functions: vacancy.profile?.functions ?? '',
                competencies: vacancy.profile?.competencies ?? '',
            },
            criteria: (vacancy.criteria ?? []).map((criterion) => ({
                name: criterion.name,
                stage: criterion.stage.value,
                weight: String(criterion.weight),
                min_score: String(criterion.min_score),
                max_score: String(criterion.max_score),
            })),
            filter: filterInput(vacancy),
        };
    }

    if (mining) {
        return {
            job_request_id: '',
            title: '',
            area: '',
            summary: '',
            location: '',
            contract_type: '',
            positions: '1',
            opens_at: '',
            closes_at: '',
            target_completion_at: '',
            profile: {
                education: '',
                experience: '',
                functions: '',
                competencies: '',
            },
            criteria: suggestedMiningCriteria,
            filter: filterInput(vacancy),
        };
    }

    return {
        job_request_id: jobRequest ? String(jobRequest.id) : '',
        title: jobRequest?.position_title ?? '',
        area: jobRequest?.area ?? '',
        summary: '',
        location: 'Huancayo, Junín',
        contract_type: jobRequest?.contract_type ?? '',
        positions: jobRequest ? String(jobRequest.headcount) : '1',
        opens_at: '',
        closes_at: '',
        target_completion_at: '',
        profile: {
            education: '',
            experience: '',
            functions: '',
            competencies: '',
        },
        criteria: suggestedCriteria,
        filter: filterInput(vacancy),
    };
}

/** Lote funcional (R-18): criterios mínimos de la vacante, o vacíos. */
function filterInput(vacancy?: Vacancy): FilterInput {
    const criteria = vacancy?.filter?.criteria;

    return criteria
        ? {
              education_min: criteria.education_min ?? '',
              experience_min_years:
                  criteria.experience_min_years === null
                      ? ''
                      : String(criteria.experience_min_years),
              required_documents: criteria.required_documents,
          }
        : { ...emptyFilter };
}

type Props = {
    mode: 'create' | 'edit';
    vacancyId?: number;
    initial: VacancyFormData;
    jobRequests?: JobRequestOption[];
    contractTypes: Presented[];
    stages: Presented[];
    requiredWeightTotal: number | null;
    /** Fase 2B: versión minera (alta directa, área y solo evaluación inicial). */
    mining?: boolean;
    /** Fase 2B: con la vacante publicada, los únicos campos editables. */
    editableFields?: string[] | null;
    /** Lote funcional (R-18): opciones de los criterios mínimos de filtro. */
    educationLevels?: { value: string; label: string }[];
    documentTypes?: Presented[];
};

export function VacancyForm({
    mode,
    vacancyId,
    initial,
    jobRequests = [],
    contractTypes,
    stages,
    requiredWeightTotal,
    mining = false,
    editableFields = null,
    educationLevels = [],
    documentTypes = [],
}: Props) {
    const form = useForm<VacancyFormData>(initial);
    // Fase 2B: con la vacante publicada solo se envían y editan los campos
    // permitidos; el servidor rechaza cualquier otro.
    const locked = (field: string) =>
        editableFields !== null && !editableFields.includes(field);
    const criteriaLocked = editableFields !== null;
    const errors = form.errors as Record<string, string | undefined>;
    const totalWeight = form.data.criteria.reduce(
        (sum, criterion) => sum + (Number.parseFloat(criterion.weight) || 0),
        0,
    );
    const weightOk =
        requiredWeightTotal === null ||
        Math.abs(totalWeight - requiredWeightTotal) <= 0.01;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (mode === 'create') {
            form.post(VacancyController.store.url());
        } else if (vacancyId !== undefined) {
            if (editableFields !== null) {
                form.transform(
                    (data) =>
                        Object.fromEntries(
                            editableFields.map((field) => [
                                field,
                                data[field as keyof VacancyFormData],
                            ]),
                        ) as unknown as VacancyFormData,
                );
            }

            form.put(VacancyController.update.url(vacancyId));
        }
    };

    const setField = (
        field: Exclude<keyof VacancyFormData, 'profile' | 'criteria'>,
        value: string,
    ) => form.setData(field, value);

    const setProfile = (field: keyof ProfileInput, value: string) =>
        form.setData('profile', { ...form.data.profile, [field]: value });

    const setCriterion = (
        index: number,
        field: keyof CriterionInput,
        value: string,
    ) =>
        form.setData(
            'criteria',
            form.data.criteria.map((criterion, i) =>
                i === index ? { ...criterion, [field]: value } : criterion,
            ),
        );

    const selectJobRequest = (id: string) => {
        const jobRequest = jobRequests.find(
            (option) => String(option.id) === id,
        );
        form.setData({
            ...form.data,
            job_request_id: id,
            title: jobRequest?.position_title ?? form.data.title,
            contract_type: jobRequest?.contract_type ?? form.data.contract_type,
            positions: jobRequest
                ? String(jobRequest.headcount)
                : form.data.positions,
        });
    };

    return (
        <form onSubmit={submit} className="space-y-6" data-cy="vacancy-form">
            {editableFields !== null && (
                <p
                    className="bg-tone-info text-tone-info-foreground ring-tone-info-edge rounded-lg px-4 py-3 text-sm ring-1 ring-inset"
                    data-cy="vacancy-published-rules"
                >
                    La vacante ya está publicada: solo se pueden cambiar la
                    descripción y la fecha límite de postulación. El cargo, el
                    área, los requisitos y los criterios quedan fijos porque se
                    evalúa con ellos a quienes postularon.
                </p>
            )}
            <Section
                title="Datos de la convocatoria"
                description={
                    mining
                        ? 'Cargo, área, ubicación, descripción y fecha límite.'
                        : 'Configuración pública de la vacante (RF-06).'
                }
                contentClassName="grid gap-5 px-5 py-5 md:grid-cols-2"
            >
                {mode === 'create' && !mining && (
                    <FormField
                        label="Requerimiento aprobado"
                        htmlFor="job_request_id"
                        error={errors.job_request_id}
                        className="md:col-span-2"
                    >
                        <NativeSelect
                            id="job_request_id"
                            value={form.data.job_request_id}
                            onChange={(event) =>
                                selectJobRequest(event.target.value)
                            }
                            placeholder="Seleccione un requerimiento…"
                            options={jobRequests.map((jobRequest) => ({
                                value: String(jobRequest.id),
                                label: `${jobRequest.code} — ${jobRequest.position_title} (${jobRequest.headcount} plaza/s)`,
                            }))}
                            data-cy="vacancy-job-request"
                        />
                    </FormField>
                )}
                <FormField
                    label={mining ? 'Cargo' : 'Título'}
                    htmlFor="title"
                    error={errors.title}
                    className={mining ? undefined : 'md:col-span-2'}
                >
                    <Input
                        id="title"
                        value={form.data.title}
                        disabled={locked('title')}
                        onChange={(e) => setField('title', e.target.value)}
                        data-cy="vacancy-title"
                    />
                </FormField>
                {mining && (
                    <FormField label="Área" htmlFor="area" error={errors.area}>
                        <Input
                            id="area"
                            value={form.data.area}
                            disabled={locked('area')}
                            placeholder="Ej. Operaciones Mina"
                            onChange={(e) => setField('area', e.target.value)}
                            data-cy="vacancy-area"
                        />
                    </FormField>
                )}
                <FormField
                    label="Descripción pública"
                    htmlFor="summary"
                    error={errors.summary}
                    className="md:col-span-2"
                >
                    <Textarea
                        id="summary"
                        rows={4}
                        value={form.data.summary}
                        onChange={(e) => setField('summary', e.target.value)}
                        data-cy="vacancy-summary"
                    />
                </FormField>
                <FormField
                    label={mining ? 'Ubicación' : 'Lugar de trabajo'}
                    htmlFor="location"
                    error={errors.location}
                >
                    <Input
                        id="location"
                        value={form.data.location}
                        disabled={locked('location')}
                        onChange={(e) => setField('location', e.target.value)}
                        data-cy="vacancy-location"
                    />
                </FormField>
                <FormField
                    label="Tipo de contrato"
                    htmlFor="contract_type"
                    error={errors.contract_type}
                >
                    <NativeSelect
                        id="contract_type"
                        value={form.data.contract_type}
                        disabled={locked('contract_type')}
                        onChange={(e) =>
                            setField('contract_type', e.target.value)
                        }
                        options={contractTypes}
                        placeholder="Seleccione…"
                        data-cy="vacancy-contract-type"
                    />
                </FormField>
                <FormField
                    label="Plazas"
                    htmlFor="positions"
                    error={errors.positions}
                >
                    <Input
                        id="positions"
                        type="number"
                        min={1}
                        max={50}
                        value={form.data.positions}
                        disabled={locked('positions')}
                        onChange={(e) => setField('positions', e.target.value)}
                        data-cy="vacancy-positions"
                    />
                </FormField>
                <div className="grid gap-5 sm:grid-cols-2">
                    <FormField
                        label="Inicio de postulaciones"
                        htmlFor="opens_at"
                        error={errors.opens_at}
                    >
                        <Input
                            id="opens_at"
                            type="date"
                            value={form.data.opens_at}
                            disabled={locked('opens_at')}
                            onChange={(e) =>
                                setField('opens_at', e.target.value)
                            }
                            data-cy="vacancy-opens-at"
                        />
                    </FormField>
                    <FormField
                        label={
                            mining
                                ? 'Fecha límite de postulación'
                                : 'Cierre de postulaciones'
                        }
                        htmlFor="closes_at"
                        error={errors.closes_at}
                        required={mining}
                    >
                        <Input
                            id="closes_at"
                            type="date"
                            value={form.data.closes_at}
                            onChange={(e) =>
                                setField('closes_at', e.target.value)
                            }
                            data-cy="vacancy-closes-at"
                        />
                    </FormField>
                </div>
                {!mining && (
                    <FormField
                        label="Plazo objetivo del proceso (opcional)"
                        htmlFor="target_completion_at"
                        error={errors.target_completion_at}
                        hint="Fecha límite para cerrar la selección. Debe ser posterior al cierre de postulaciones y no podrá modificarse una vez publicada la vacante."
                    >
                        <Input
                            id="target_completion_at"
                            type="datetime-local"
                            min={
                                form.data.closes_at
                                    ? `${form.data.closes_at}T00:01`
                                    : undefined
                            }
                            value={form.data.target_completion_at}
                            onChange={(e) =>
                                setField('target_completion_at', e.target.value)
                            }
                            data-cy="vacancy-target-completion-at"
                        />
                    </FormField>
                )}
            </Section>

            <Section
                title={mining ? 'Requisitos del puesto' : 'Perfil del puesto'}
                description={
                    mining
                        ? 'Formación, experiencia, funciones y competencias requeridas.'
                        : 'Requisitos y funciones del puesto (RF-05).'
                }
                contentClassName="grid gap-5 px-5 py-5 md:grid-cols-2"
            >
                <FormField
                    label="Formación académica"
                    htmlFor="profile-education"
                    error={errors['profile.education']}
                >
                    <Input
                        id="profile-education"
                        value={form.data.profile.education}
                        disabled={locked('profile')}
                        onChange={(e) =>
                            setProfile('education', e.target.value)
                        }
                        data-cy="profile-education"
                    />
                </FormField>
                <FormField
                    label="Experiencia"
                    htmlFor="profile-experience"
                    error={errors['profile.experience']}
                >
                    <Input
                        id="profile-experience"
                        value={form.data.profile.experience}
                        disabled={locked('profile')}
                        onChange={(e) =>
                            setProfile('experience', e.target.value)
                        }
                        data-cy="profile-experience"
                    />
                </FormField>
                <FormField
                    label="Funciones"
                    htmlFor="profile-functions"
                    error={errors['profile.functions']}
                >
                    <Textarea
                        id="profile-functions"
                        rows={4}
                        value={form.data.profile.functions}
                        disabled={locked('profile')}
                        onChange={(e) =>
                            setProfile('functions', e.target.value)
                        }
                        data-cy="profile-functions"
                    />
                </FormField>
                <FormField
                    label="Competencias"
                    htmlFor="profile-competencies"
                    error={errors['profile.competencies']}
                >
                    <Textarea
                        id="profile-competencies"
                        rows={4}
                        value={form.data.profile.competencies}
                        disabled={locked('profile')}
                        onChange={(e) =>
                            setProfile('competencies', e.target.value)
                        }
                        data-cy="profile-competencies"
                    />
                </FormField>
            </Section>

            {mining && (
                <VacancyFilterFields
                    value={form.data.filter}
                    onChange={(filter) => form.setData('filter', filter)}
                    educationLevels={educationLevels}
                    documentTypes={documentTypes}
                    errors={errors}
                    locked={criteriaLocked}
                />
            )}

            <Section
                title={
                    mining
                        ? 'Criterios de la evaluación inicial'
                        : 'Criterios de evaluación y ponderaciones'
                }
                description={
                    mining
                        ? 'RR. HH. califica cada criterio en su rango durante la evaluación inicial. Los puntajes apoyan la decisión de preselección; no la toman.'
                        : 'Cada criterio se califica en su rango y aporta según su ponderación al puntaje del ranking (RF-05 y RF-20).'
                }
                actions={
                    <span
                        data-cy="weight-total"
                        className={cn(
                            'rounded-md px-2.5 py-1 text-xs font-medium ring-1 ring-inset',
                            weightOk
                                ? 'bg-tone-success text-tone-success-foreground ring-tone-success-edge'
                                : 'bg-tone-warning text-tone-warning-foreground ring-tone-warning-edge',
                        )}
                    >
                        Suma: {formatNumber(totalWeight)}
                        {requiredWeightTotal !== null &&
                            ` / ${formatNumber(requiredWeightTotal)}`}
                    </span>
                }
                contentClassName="space-y-3 px-5 py-5"
            >
                <InputError message={errors.criteria} />
                <div className="text-muted-foreground hidden grid-cols-[2fr_1fr_0.8fr_0.8fr_0.8fr_auto] gap-2 px-1 text-xs font-medium md:grid">
                    <span>Criterio</span>
                    <span>Etapa</span>
                    <span>Ponderación</span>
                    <span>Mínimo</span>
                    <span>Máximo</span>
                    <span className="w-9" />
                </div>
                {form.data.criteria.map((criterion, index) => (
                    <div
                        key={index}
                        className="rounded-lg border p-3 md:border-0 md:p-0"
                        data-cy="criterion-row"
                    >
                        <div className="grid gap-2 md:grid-cols-[2fr_1fr_0.8fr_0.8fr_0.8fr_auto]">
                            <Input
                                aria-label="Nombre del criterio"
                                placeholder="Nombre del criterio"
                                value={criterion.name}
                                disabled={criteriaLocked}
                                onChange={(e) =>
                                    setCriterion(index, 'name', e.target.value)
                                }
                                data-cy={`criterion-name-${index}`}
                            />
                            <NativeSelect
                                aria-label="Etapa"
                                value={criterion.stage}
                                disabled={criteriaLocked || mining}
                                onChange={(e) =>
                                    setCriterion(index, 'stage', e.target.value)
                                }
                                options={stages}
                                data-cy={`criterion-stage-${index}`}
                            />
                            <Input
                                aria-label="Ponderación"
                                disabled={criteriaLocked}
                                type="number"
                                step="0.01"
                                min="0"
                                value={criterion.weight}
                                onChange={(e) =>
                                    setCriterion(
                                        index,
                                        'weight',
                                        e.target.value,
                                    )
                                }
                                data-cy={`criterion-weight-${index}`}
                            />
                            <Input
                                aria-label="Puntaje mínimo"
                                disabled={criteriaLocked}
                                type="number"
                                step="0.01"
                                min="0"
                                value={criterion.min_score}
                                onChange={(e) =>
                                    setCriterion(
                                        index,
                                        'min_score',
                                        e.target.value,
                                    )
                                }
                                data-cy={`criterion-min-${index}`}
                            />
                            <Input
                                aria-label="Puntaje máximo"
                                disabled={criteriaLocked}
                                type="number"
                                step="0.01"
                                min="0"
                                value={criterion.max_score}
                                onChange={(e) =>
                                    setCriterion(
                                        index,
                                        'max_score',
                                        e.target.value,
                                    )
                                }
                                data-cy={`criterion-max-${index}`}
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Quitar criterio"
                                disabled={criteriaLocked}
                                onClick={() =>
                                    form.setData(
                                        'criteria',
                                        form.data.criteria.filter(
                                            (_, i) => i !== index,
                                        ),
                                    )
                                }
                                data-cy={`remove-criterion-${index}`}
                            >
                                <Trash2 />
                            </Button>
                        </div>
                        {[
                            'name',
                            'stage',
                            'weight',
                            'min_score',
                            'max_score',
                        ].map((field) => (
                            <InputError
                                key={field}
                                message={errors[`criteria.${index}.${field}`]}
                            />
                        ))}
                    </div>
                ))}
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={criteriaLocked}
                    onClick={() =>
                        form.setData('criteria', [
                            ...form.data.criteria,
                            {
                                name: '',
                                stage: 'evaluacion',
                                weight: '',
                                min_score: '0',
                                max_score: '20',
                            },
                        ])
                    }
                    data-cy="add-criterion"
                >
                    <Plus />
                    Agregar criterio
                </Button>
                {requiredWeightTotal !== null && (
                    <p className="text-muted-foreground text-xs">
                        Regla configurada: las ponderaciones deben sumar{' '}
                        {formatNumber(requiredWeightTotal)}. La vacante puede
                        guardarse como borrador, pero no podrá publicarse si la
                        configuración es inválida.
                    </p>
                )}
            </Section>

            <div className="flex flex-wrap justify-end gap-2">
                <Button variant="outline" asChild>
                    <Link
                        href={
                            vacancyId
                                ? VacancyController.show(vacancyId)
                                : VacancyController.index()
                        }
                    >
                        Cancelar
                    </Link>
                </Button>
                <Button
                    type="submit"
                    disabled={form.processing}
                    data-cy="save-vacancy"
                >
                    {form.processing && <Spinner />}
                    {mode === 'create'
                        ? 'Registrar vacante'
                        : editableFields !== null
                          ? 'Guardar cambios'
                          : 'Guardar configuración'}
                </Button>
            </div>
        </form>
    );
}
