import { Head } from '@inertiajs/react';
import VacancyController from '@/actions/App/Http/Controllers/Vacancies/VacancyController';
import { PageContainer, PageHeader } from '@/components/page';
import {
    VacancyForm,
    initialVacancyData,
} from '@/components/vacancies/vacancy-form';
import { WorkflowAlert } from '@/components/workflow-alert';
import type { Presented, Vacancy } from '@/types';

type Props = {
    vacancy: Vacancy;
    contractTypes: Presented[];
    stages: Presented[];
    educationLevels: { value: string; label: string }[];
    documentTypes: Presented[];
    requiredWeightTotal: number | null;
    /** Fase 2B: versión minera. */
    mining: boolean;
    /** Fase 2B: con la vacante publicada, solo estos campos; null = todos. */
    editableFields: string[] | null;
};

export default function EditVacancy({
    vacancy,
    contractTypes,
    stages,
    educationLevels,
    documentTypes,
    requiredWeightTotal,
    mining,
    editableFields,
}: Props) {
    return (
        <>
            <Head title={`Configurar ${vacancy.code}`} />
            <PageContainer className="max-w-4xl">
                <PageHeader
                    eyebrow={
                        <span className="font-mono text-xs">
                            {vacancy.code}
                        </span>
                    }
                    title={
                        editableFields !== null
                            ? 'Editar vacante publicada'
                            : 'Configurar vacante'
                    }
                    description={
                        mining
                            ? `Área ${vacancy.area ?? '—'}. ${vacancy.status.label}.`
                            : `Requerimiento ${vacancy.job_request?.code ?? '—'}, área ${vacancy.job_request?.area ?? '—'}.`
                    }
                />
                <WorkflowAlert />
                <VacancyForm
                    mode="edit"
                    vacancyId={vacancy.id}
                    initial={initialVacancyData(vacancy)}
                    contractTypes={contractTypes}
                    stages={stages}
                    requiredWeightTotal={requiredWeightTotal}
                    mining={mining}
                    educationLevels={educationLevels}
                    documentTypes={documentTypes}
                    editableFields={editableFields}
                />
            </PageContainer>
        </>
    );
}

EditVacancy.layout = {
    breadcrumbs: [
        { title: 'Vacantes', href: VacancyController.index() },
        { title: 'Configurar', href: VacancyController.index() },
    ],
};
