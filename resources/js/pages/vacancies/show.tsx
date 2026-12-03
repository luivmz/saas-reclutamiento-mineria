import { Form, Head, Link } from '@inertiajs/react';
import {
    CheckCircle2,
    ExternalLink,
    ListChecks,
    Pencil,
    Rocket,
    Scale,
    Users,
    XCircle,
    DoorClosed,
} from 'lucide-react';
import VacancyApplicationController from '@/actions/App/Http/Controllers/Applications/VacancyApplicationController';
import VacancyComparisonController from '@/actions/App/Http/Controllers/Selection/VacancyComparisonController';
import JobRequestController from '@/actions/App/Http/Controllers/JobRequests/JobRequestController';
import VacancyController from '@/actions/App/Http/Controllers/Vacancies/VacancyController';
import VacancyPublicationController from '@/actions/App/Http/Controllers/Vacancies/VacancyPublicationController';
import VacancyReceptionController from '@/actions/App/Http/Controllers/Vacancies/VacancyReceptionController';
import {
    DetailList,
    PageContainer,
    PageHeader,
    Section,
} from '@/components/page';
import { StatusBadge } from '@/components/status-badge';
import { DeadlinePassedBadge } from '@/components/vacancies/deadline-passed-badge';
import { CriteriaTable } from '@/components/vacancies/criteria-table';
import { OperationalRiskCard } from '@/components/vacancies/operational-risk-card';
import { ProcessSchedule } from '@/components/vacancies/process-schedule';
import { WorkflowAlert } from '@/components/workflow-alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { formatDate, formatDateTime } from '@/lib/format';
import { show as jobsShow } from '@/routes/jobs';
import type { Vacancy } from '@/types';

type Props = {
    vacancy: Vacancy;
    validation: { publishable: boolean; issues: string[] };
    can: {
        update: boolean;
        publish: boolean;
        /** Fase 2B: cerrar la recepción de postulaciones. */
        closeReception: boolean;
        /** Fase 2B: ranking y riesgo operacional quedan fuera de la versión minera. */
        viewComparison: boolean;
        viewOperationalRisk: boolean;
    };
};

export default function ShowVacancy({ vacancy, validation, can }: Props) {
    const isDraft = vacancy.status.value === 'borrador';

    return (
        <>
            <Head title={`Vacante ${vacancy.code}`} />
            <PageContainer>
                <PageHeader
                    eyebrow={
                        <>
                            <span className="font-mono text-xs">
                                {vacancy.code}
                            </span>
                            <StatusBadge status={vacancy.status} />
                            {vacancy.application_deadline_passed && (
                                <DeadlinePassedBadge />
                            )}
                        </>
                    }
                    title={vacancy.title}
                    description={`${vacancy.location}. ${vacancy.contract_type.label}, ${vacancy.positions} plaza${vacancy.positions === 1 ? '' : 's'}.`}
                    actions={
                        <>
                            {can.update && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={VacancyController.edit(
                                            vacancy.id,
                                        )}
                                        data-cy="edit-vacancy"
                                    >
                                        <Pencil aria-hidden="true" />
                                        {isDraft ? 'Configurar' : 'Editar'}
                                    </Link>
                                </Button>
                            )}
                            {!isDraft && (
                                <>
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={VacancyApplicationController(
                                                vacancy.id,
                                            )}
                                            data-cy="vacancy-applications"
                                        >
                                            <Users aria-hidden="true" />
                                            Postulaciones (
                                            {vacancy.applications_count ?? 0})
                                        </Link>
                                    </Button>
                                    {can.viewComparison && (
                                        <Button variant="outline" asChild>
                                            <Link
                                                href={VacancyComparisonController(
                                                    vacancy.id,
                                                )}
                                                data-cy="vacancy-comparison"
                                            >
                                                <Scale aria-hidden="true" />
                                                Comparación y ranking
                                            </Link>
                                        </Button>
                                    )}
                                </>
                            )}
                            {vacancy.status.value === 'publicada' && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={jobsShow(vacancy.id)}
                                        data-cy="public-vacancy-link"
                                    >
                                        <ExternalLink aria-hidden="true" />
                                        Ver en portal
                                    </Link>
                                </Button>
                            )}
                            {can.publish && (
                                <Form
                                    {...VacancyPublicationController.form(
                                        vacancy.id,
                                    )}
                                >
                                    {({ processing }) => (
                                        <Button
                                            type="submit"
                                            disabled={
                                                processing ||
                                                !validation.publishable
                                            }
                                            data-cy="publish-vacancy"
                                        >
                                            <Rocket aria-hidden="true" />
                                            Publicar vacante
                                        </Button>
                                    )}
                                </Form>
                            )}
                        </>
                    }
                />

                <WorkflowAlert />

                {vacancy.status.value === 'recepcion_cerrada' && (
                    <p
                        className="bg-tone-info text-tone-info-foreground ring-tone-info-edge rounded-lg px-4 py-3 text-sm ring-1 ring-inset"
                        data-cy="reception-closed-notice"
                    >
                        La recepción de postulaciones se cerró el{' '}
                        {formatDateTime(vacancy.reception_closed_at)}. La
                        evaluación inicial y la preselección de quienes ya
                        postularon continúan.
                    </p>
                )}

                {can.closeReception && (
                    <Section
                        title="Recepción de postulaciones"
                        description="Afecta a toda la convocatoria: deja de admitir postulaciones nuevas. No decide sobre ninguna postulación; la evaluación y la preselección de quienes ya postularon continúan en cada expediente."
                        data-cy="reception-panel"
                    >
                        <Dialog>
                            <DialogTrigger asChild>
                                <Button
                                    variant="outline"
                                    data-cy="close-reception"
                                >
                                    <DoorClosed aria-hidden="true" />
                                    Cerrar recepción
                                </Button>
                            </DialogTrigger>
                            <DialogContent>
                                <DialogTitle>
                                    ¿Cerrar la recepción de {vacancy.code}?
                                </DialogTitle>
                                <DialogDescription>
                                    La convocatoria dejará de mostrarse en el
                                    portal y no admitirá nuevas postulaciones.
                                    Podrá seguir evaluando y decidiendo la
                                    preselección de quienes ya postularon. No
                                    cambia el estado de ninguna postulación y no
                                    se puede deshacer.
                                </DialogDescription>
                                <Form
                                    {...VacancyReceptionController.form(
                                        vacancy.id,
                                    )}
                                    options={{ preserveScroll: true }}
                                >
                                    {({ processing }) => (
                                        <DialogFooter className="gap-2">
                                            <DialogClose asChild>
                                                <Button variant="secondary">
                                                    Cancelar
                                                </Button>
                                            </DialogClose>
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                                data-cy="confirm-close-reception"
                                            >
                                                {processing && <Spinner />}
                                                Cerrar recepción
                                            </Button>
                                        </DialogFooter>
                                    )}
                                </Form>
                            </DialogContent>
                        </Dialog>
                    </Section>
                )}

                <div className="grid min-w-0 gap-6 lg:grid-cols-3">
                    <div className="min-w-0 space-y-6 lg:col-span-2">
                        <ProcessSchedule vacancy={vacancy} />

                        <Section title="Convocatoria">
                            <div className="space-y-6">
                                <p className="text-sm leading-relaxed whitespace-pre-line">
                                    {vacancy.summary}
                                </p>
                                <DetailList
                                    items={[
                                        // Fase 2B: una vacante directa no tiene requerimiento; uno heredado
                                        // se muestra como historial (su enlace no existe en la versión minera).
                                        ...(vacancy.job_request
                                            ? [
                                                  {
                                                      label: 'Requerimiento de origen',
                                                      value: can.viewComparison ? (
                                                          <Link
                                                              href={JobRequestController.show(
                                                                  vacancy
                                                                      .job_request
                                                                      .id,
                                                              )}
                                                              className="font-mono hover:underline"
                                                          >
                                                              {
                                                                  vacancy
                                                                      .job_request
                                                                      .code
                                                              }
                                                          </Link>
                                                      ) : (
                                                          <span className="font-mono">
                                                              {
                                                                  vacancy
                                                                      .job_request
                                                                      .code
                                                              }
                                                          </span>
                                                      ),
                                                  },
                                              ]
                                            : []),
                                        {
                                            label: 'Área',
                                            value:
                                                vacancy.area ??
                                                vacancy.job_request?.area ??
                                                '—',
                                        },
                                        {
                                            label: 'Inicio de postulaciones',
                                            value: formatDate(vacancy.opens_at),
                                        },
                                        {
                                            label: 'Cierre de postulaciones',
                                            value: formatDate(
                                                vacancy.closes_at,
                                            ),
                                        },
                                        ...(can.viewOperationalRisk
                                            ? [
                                                  {
                                                      label: 'Plazo objetivo del proceso',
                                                      value: formatDateTime(
                                                          vacancy.target_completion_at,
                                                      ),
                                                  },
                                              ]
                                            : []),
                                        {
                                            label: 'Publicada',
                                            value: formatDateTime(
                                                vacancy.published_at,
                                            ),
                                        },
                                        {
                                            label: 'Recepción cerrada',
                                            value: formatDateTime(
                                                vacancy.reception_closed_at,
                                            ),
                                        },
                                        {
                                            label: 'Cerrada',
                                            value: formatDateTime(
                                                vacancy.closed_at,
                                            ),
                                        },
                                    ]}
                                />
                            </div>
                        </Section>

                        <Section
                            title="Perfil del puesto"
                            description="Requisitos con los que se evaluará a quienes postulen (RF-05)."
                        >
                            {vacancy.profile ? (
                                <DetailList
                                    items={[
                                        {
                                            label: 'Formación académica',
                                            value: vacancy.profile.education,
                                        },
                                        {
                                            label: 'Experiencia',
                                            value: vacancy.profile.experience,
                                        },
                                        {
                                            label: 'Funciones',
                                            value: (
                                                <span className="whitespace-pre-line">
                                                    {vacancy.profile.functions}
                                                </span>
                                            ),
                                        },
                                        {
                                            label: 'Competencias',
                                            value: (
                                                <span className="whitespace-pre-line">
                                                    {
                                                        vacancy.profile
                                                            .competencies
                                                    }
                                                </span>
                                            ),
                                        },
                                    ]}
                                />
                            ) : (
                                <p className="text-muted-foreground text-sm">
                                    El perfil todavía no está registrado.
                                </p>
                            )}
                        </Section>

                        {/* Lote funcional (R-18): requisitos mínimos del filtro. */}
                        {vacancy.is_direct && vacancy.filter && (
                            <Section
                                title="Filtro de requisitos mínimos"
                                description="Al postular, cada persona se clasifica como apto, no apto o sin datos suficientes. Es informativo: no cambia la etapa ni descarta a nadie."
                                data-cy="vacancy-filter-summary"
                            >
                                {vacancy.filter.description.length > 0 ? (
                                    <ul className="list-inside list-disc space-y-1 text-sm">
                                        {vacancy.filter.description.map(
                                            (line) => (
                                                <li key={line}>{line}</li>
                                            ),
                                        )}
                                    </ul>
                                ) : (
                                    <p className="text-muted-foreground text-sm">
                                        Esta vacante no tiene requisitos
                                        mínimos: no se calcula el filtro.
                                    </p>
                                )}
                            </Section>
                        )}

                        <Section
                            title="Criterios y ponderaciones"
                            description={
                                can.viewComparison
                                    ? 'Base del cálculo del ranking (RF-20 y RF-21).'
                                    : 'Criterios de la evaluación inicial. Apoyan la decisión de preselección; no la toman.'
                            }
                        >
                            <CriteriaTable criteria={vacancy.criteria ?? []} />
                        </Section>
                    </div>

                    <div className="min-w-0 space-y-6">
                        {!isDraft && can.viewOperationalRisk && (
                            <OperationalRiskCard vacancyId={vacancy.id} />
                        )}

                        {isDraft && (
                            <Section
                                title="Validación de la vacante"
                                description="Revisión automática previa a la publicación (RF-06)."
                                data-cy="validation-panel"
                            >
                                {validation.issues.length === 0 ? (
                                    <p
                                        className="text-tone-success-foreground flex items-start gap-2 text-sm"
                                        data-cy="validation-ok"
                                    >
                                        <CheckCircle2
                                            className="mt-0.5 size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        La vacante cumple las validaciones y
                                        puede publicarse.
                                    </p>
                                ) : (
                                    <ul
                                        className="space-y-2.5"
                                        data-cy="validation-issues"
                                    >
                                        {validation.issues.map((issue) => (
                                            <li
                                                key={issue}
                                                className="text-tone-danger-foreground flex items-start gap-2 text-sm"
                                            >
                                                <XCircle
                                                    className="mt-0.5 size-4 shrink-0"
                                                    aria-hidden="true"
                                                />
                                                {issue}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </Section>
                        )}

                        {isDraft && validation.issues.length === 0 && (
                            <p className="text-muted-foreground flex items-start gap-2 px-1 text-xs leading-relaxed">
                                <ListChecks
                                    className="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                Publicar la convocatoria la hace visible en el
                                portal público y habilita las postulaciones.
                            </p>
                        )}

                        {vacancy.closure_type && (
                            <Section title="Cierre">
                                <div className="space-y-3 text-sm">
                                    <StatusBadge
                                        status={vacancy.closure_type}
                                    />
                                    {vacancy.closure_notes && (
                                        <p className="leading-relaxed">
                                            {vacancy.closure_notes}
                                        </p>
                                    )}
                                </div>
                            </Section>
                        )}
                    </div>
                </div>
            </PageContainer>
        </>
    );
}

ShowVacancy.layout = {
    breadcrumbs: [
        { title: 'Vacantes', href: VacancyController.index() },
        { title: 'Detalle', href: VacancyController.index() },
    ],
};
