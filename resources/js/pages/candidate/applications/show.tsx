import { Form, Head, Link, usePage } from '@inertiajs/react';
import { ExternalLink, Upload } from 'lucide-react';
import CandidateApplicationDocumentController from '@/actions/App/Http/Controllers/Candidates/CandidateApplicationDocumentController';
import CandidateApplicationController from '@/actions/App/Http/Controllers/Candidates/CandidateApplicationController';
import {
    DetailList,
    PageContainer,
    PageHeader,
    Section,
} from '@/components/page';
import { ApplicationDocuments } from '@/components/applications/screening-panel';
import { FormField } from '@/components/form-controls';
import InputError from '@/components/input-error';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime } from '@/lib/format';
import { show as jobsShow } from '@/routes/jobs';
import { index as notificationsIndex } from '@/routes/notifications';
import type {
    ApplicationDocumentItem,
    JobApplication,
    Presented,
} from '@/types';

type TimelineEntry = { id: number; to: Presented; created_at: string };

type Convocation = {
    key: string;
    title: string;
    scheduled_at: string;
    duration_minutes: number | null;
    modality: string;
    location: string;
    instructions: string | null;
    status: Presented;
};

export default function MyApplicationShow({
    application,
    timeline,
    convocations,
    documents = [],
    documentUpload = null,
}: {
    application: JobApplication;
    timeline: TimelineEntry[];
    convocations: Convocation[];
    /** Lote funcional (R-15, R-16): documentos propios de la postulación. */
    documents?: ApplicationDocumentItem[];
    documentUpload?: {
        types: Presented[];
        formats: string;
        maxSize: string;
    } | null;
}) {
    const { flujoMinero } = usePage().props;

    return (
        <>
            <Head title={`Postulación ${application.code}`} />
            <PageContainer className="max-w-4xl">
                <PageHeader
                    eyebrow={
                        <>
                            <span className="font-mono text-xs">
                                {application.code}
                            </span>
                            <StatusBadge status={application.status} />
                        </>
                    }
                    title={application.vacancy?.title ?? 'Postulación'}
                    description={application.vacancy?.organization ?? undefined}
                    actions={
                        application.vacancy?.status.value === 'publicada' && (
                            <Button variant="outline" asChild>
                                <Link href={jobsShow(application.vacancy.id)}>
                                    <ExternalLink aria-hidden="true" />
                                    Ver convocatoria
                                </Link>
                            </Button>
                        )
                    }
                />

                <div className="grid min-w-0 gap-6 md:grid-cols-2">
                    <Section
                        title="Estado actual"
                        description={
                            <>
                                Los cambios de etapa, las convocatorias a
                                evaluaciones o entrevistas y el resultado del
                                proceso también le llegan a{' '}
                                <Link
                                    href={notificationsIndex()}
                                    className="text-primary font-medium underline underline-offset-4"
                                    data-cy="tracking-notifications"
                                >
                                    Notificaciones
                                </Link>
                                .
                            </>
                        }
                    >
                        <DetailList
                            className="sm:grid-cols-1"
                            items={[
                                {
                                    label: 'Etapa',
                                    value: (
                                        <StatusBadge
                                            status={application.status}
                                        />
                                    ),
                                },
                                {
                                    label: 'Fecha de postulación',
                                    value: formatDateTime(
                                        application.applied_at,
                                    ),
                                },
                                {
                                    label: 'Última actualización',
                                    value: formatDateTime(
                                        application.stage_changed_at,
                                    ),
                                },
                            ]}
                        />
                    </Section>

                    <Section title="Seguimiento">
                        <ol
                            className="space-y-5 border-l pl-5"
                            data-cy="candidate-timeline"
                        >
                            {timeline.map((entry) => (
                                <li key={entry.id} className="relative">
                                    <span
                                        aria-hidden="true"
                                        className="bg-primary ring-card absolute top-1.5 -left-[25px] size-2.5 rounded-full ring-4"
                                    />
                                    <StatusBadge status={entry.to} />
                                    <p className="text-muted-foreground mt-1.5 text-xs">
                                        {formatDateTime(entry.created_at)}
                                    </p>
                                </li>
                            ))}
                        </ol>
                    </Section>
                </div>

                {flujoMinero && (
                    <Section
                        title="Documentos de su postulación"
                        description="Los documentos que adjuntó, además de su CV. Solo los ven usted y Recursos Humanos de la organización."
                        data-cy="candidate-documents"
                    >
                        <div className="space-y-5">
                            <ApplicationDocuments
                                documents={documents}
                                emptyText="Todavía no adjuntó documentos además de su CV."
                            />
                            {documentUpload ? (
                                <Form
                                    {...CandidateApplicationDocumentController.form(
                                        application.id,
                                    )}
                                    options={{ preserveScroll: true }}
                                    resetOnSuccess
                                    className="grid gap-4 border-t pt-5 sm:grid-cols-[minmax(0,14rem)_minmax(0,1fr)_auto] sm:items-end"
                                    data-cy="candidate-document-form"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <FormField
                                                label="Tipo de documento"
                                                htmlFor="documento-tipo"
                                                error={errors.tipo}
                                            >
                                                <select
                                                    id="documento-tipo"
                                                    name="tipo"
                                                    className="border-input bg-background h-9 w-full rounded-md border px-3 text-sm"
                                                    defaultValue=""
                                                    data-cy="candidate-document-type"
                                                >
                                                    <option value="" disabled>
                                                        Elija el tipo
                                                    </option>
                                                    {documentUpload.types.map(
                                                        (type) => (
                                                            <option
                                                                key={type.value}
                                                                value={
                                                                    type.value
                                                                }
                                                            >
                                                                {type.label}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </FormField>
                                            <FormField
                                                label="Archivo"
                                                htmlFor="documento-archivo"
                                                error={errors.archivo}
                                                hint={`${documentUpload.formats}, hasta ${documentUpload.maxSize}.`}
                                            >
                                                <input
                                                    id="documento-archivo"
                                                    name="archivo"
                                                    type="file"
                                                    accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                                                    className="file:bg-secondary file:text-secondary-foreground w-full text-sm file:mr-3 file:rounded-md file:border-0 file:px-3 file:py-1.5 file:text-sm file:font-medium"
                                                    data-cy="candidate-document-file"
                                                />
                                            </FormField>
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                                data-cy="candidate-document-submit"
                                            >
                                                {processing ? (
                                                    <Spinner />
                                                ) : (
                                                    <Upload aria-hidden="true" />
                                                )}
                                                Adjuntar
                                            </Button>
                                            <InputError
                                                className="sm:col-span-3"
                                                message={
                                                    (
                                                        errors as Record<
                                                            string,
                                                            string | undefined
                                                        >
                                                    ).documento ??
                                                    (
                                                        errors as Record<
                                                            string,
                                                            string | undefined
                                                        >
                                                    ).workflow
                                                }
                                            />
                                        </>
                                    )}
                                </Form>
                            ) : (
                                <p className="text-muted-foreground text-xs">
                                    Puede adjuntar documentos mientras su
                                    postulación está registrada, antes de que
                                    Recursos Humanos inicie la evaluación
                                    inicial.
                                </p>
                            )}
                        </div>
                    </Section>
                )}

                {!flujoMinero && (
                    <Section
                        title="Evaluaciones y entrevistas"
                        description="Las que Recursos Humanos programe para esta postulación, con su fecha, modalidad e indicaciones."
                        data-cy="candidate-convocations"
                    >
                        <div className="space-y-3">
                            {convocations.length === 0 ? (
                                <p
                                    className="text-muted-foreground text-sm"
                                    data-cy="convocations-empty"
                                >
                                    Aún no tiene evaluaciones ni entrevistas
                                    programadas. No es un error: aparecerán aquí
                                    cuando se programen, y también recibirá el
                                    aviso en Notificaciones.
                                </p>
                            ) : (
                                convocations.map((convocation) => (
                                    <article
                                        key={convocation.key}
                                        className="space-y-2 rounded-lg border p-4 text-sm"
                                        data-cy="convocation-item"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <h3 className="font-medium">
                                                {convocation.title}
                                            </h3>
                                            <StatusBadge
                                                status={convocation.status}
                                            />
                                        </div>
                                        <p>
                                            {formatDateTime(
                                                convocation.scheduled_at,
                                            )}
                                            {convocation.duration_minutes
                                                ? `, ${convocation.duration_minutes} minutos`
                                                : ''}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {convocation.modality},{' '}
                                            {convocation.location}
                                        </p>
                                        {convocation.instructions && (
                                            <p className="bg-surface rounded-md px-3 py-2 leading-relaxed">
                                                {convocation.instructions}
                                            </p>
                                        )}
                                    </article>
                                ))
                            )}
                        </div>
                    </Section>
                )}
            </PageContainer>
        </>
    );
}

MyApplicationShow.layout = {
    breadcrumbs: [
        {
            title: 'Mis postulaciones',
            href: CandidateApplicationController.index(),
        },
        { title: 'Detalle', href: CandidateApplicationController.index() },
    ],
};
