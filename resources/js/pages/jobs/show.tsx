import { Form, Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, CalendarClock, HardHat, MapPin, Users } from 'lucide-react';
import ApplyController from '@/actions/App/Http/Controllers/Candidates/ApplyController';
import CandidateApplicationController from '@/actions/App/Http/Controllers/Candidates/CandidateApplicationController';
import CandidateProfileController from '@/actions/App/Http/Controllers/Candidates/CandidateProfileController';
import {
    FOLDER_MEDIA,
    ScrollVideo,
} from '@/components/experience-3d/hero-folder-video';
import InputError from '@/components/input-error';
import { ApplicationRequirements } from '@/components/jobs/application-requirements';
import { Section } from '@/components/page';
import { StatusBadge } from '@/components/status-badge';
import { CriteriaTable } from '@/components/vacancies/criteria-table';
import { DeadlinePassedBadge } from '@/components/vacancies/deadline-passed-badge';
import { WorkflowAlert } from '@/components/workflow-alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatDate } from '@/lib/format';
import { login, register } from '@/routes';
import { index as jobsIndex } from '@/routes/jobs';
import type {
    ApplicationRequirements as Requirements,
    Presented,
    Vacancy,
} from '@/types';

type CandidateContext = {
    profileComplete: boolean;
    hasCv: boolean;
    application: { id: number; status: Presented } | null;
} | null;

/**
 * Lote funcional (R-15): documentos que se adjuntan al postular. Los que pide
 * la convocatoria van primero; también puede añadirse uno más. Ninguno es
 * condición para postular: quien no adjunte uno pedido queda «sin datos
 * suficientes» para el filtro y RR. HH. lo revisa.
 */
function ApplyDocuments({
    required,
    limits,
    errors,
}: {
    required: Presented[];
    limits: { formatos: string; tamano: string };
    errors: Record<string, string | undefined>;
}) {
    const fields = [
        ...required.map((type) => ({
            value: type.value,
            label: type.label,
            hint: 'Lo pide la convocatoria.',
        })),
        { value: 'otro', label: 'Otro documento', hint: 'Opcional.' },
    ];

    return (
        <fieldset className="space-y-3" data-cy="apply-documents">
            <legend className="text-sm font-medium">
                Documentos de la postulación
            </legend>
            <p className="text-muted-foreground text-xs leading-relaxed">
                {limits.formatos}, hasta {limits.tamano} cada uno. Su CV ya va
                incluido.
            </p>
            {fields.map((field) => (
                <div key={field.value} className="grid gap-1.5">
                    <label
                        htmlFor={`documento-${field.value}`}
                        className="text-sm"
                    >
                        {field.label}{' '}
                        <span className="text-muted-foreground text-xs">
                            ({field.hint})
                        </span>
                    </label>
                    <input
                        id={`documento-${field.value}`}
                        type="file"
                        name={`documentos[${field.value}]`}
                        accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                        className="file:bg-secondary file:text-secondary-foreground text-sm file:mr-3 file:rounded-md file:border-0 file:px-3 file:py-1.5 file:text-sm file:font-medium"
                        aria-invalid={Boolean(
                            errors[`documentos.${field.value}`],
                        )}
                        aria-describedby={`documento-${field.value}-error`}
                        data-cy={`apply-document-${field.value}`}
                    />
                    <InputError
                        id={`documento-${field.value}-error`}
                        message={errors[`documentos.${field.value}`]}
                    />
                </div>
            ))}
            <InputError message={errors.documentos} />
        </fieldset>
    );
}

export default function JobShow({
    vacancy,
    candidate,
    requisitos,
    documentos = { formatos: 'PDF, JPG o PNG', tamano: '5 MB' },
}: {
    vacancy: Vacancy;
    candidate: CandidateContext;
    requisitos: Requirements;
    documentos?: { formatos: string; tamano: string };
}) {
    const { auth, flujoMinero } = usePage().props;
    // Crear la cuenta, entrar o completar el perfil devuelven a esta convocatoria.
    const back = { query: { convocatoria: vacancy.id } };
    // Por qué no se reciben postulaciones: si es por el plazo, se dice la fecha.
    const notAccepting = vacancy.application_deadline_passed
        ? `El plazo de postulación venció el ${formatDate(vacancy.closes_at)}.`
        : 'La convocatoria no está recibiendo postulaciones.';

    const facts = [
        // Rediseño de El Castor: el área es un dato de la vacante minera.
        ...(flujoMinero && vacancy.area
            ? [{ icon: HardHat, label: 'Área', value: vacancy.area }]
            : []),
        { icon: MapPin, label: 'Ubicación', value: vacancy.location },
        {
            icon: Users,
            label: 'Plazas',
            value: `${vacancy.positions} plaza${vacancy.positions === 1 ? '' : 's'}, ${vacancy.contract_type.label}`,
        },
        {
            icon: CalendarClock,
            label: 'Cierre de postulaciones',
            value: formatDate(vacancy.closes_at),
        },
    ];

    return (
        <>
            <Head title={vacancy.title} />
            {/* Rediseño de El Castor: la carpeta en vídeo es de la portada
                heredada; la versión minera no la monta ni la descarga. */}
            <div
                className={flujoMinero ? 'relative' : 'job-video-track'}
                data-video-track={flujoMinero ? undefined : true}
            >
                {!flujoMinero && <ScrollVideo media={FOLDER_MEDIA} />}
                {flujoMinero && (
                    <div
                        className="castor-band absolute inset-x-0 top-0 -z-0 h-56"
                        aria-hidden="true"
                    />
                )}
                <div className="relative mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6">
                    <Link
                        href={jobsIndex()}
                        className="bg-card text-foreground inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm pointer-coarse:min-h-11"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Volver a convocatorias
                    </Link>

                    <WorkflowAlert />

                    <header className="bg-card space-y-3 rounded-xl border p-5">
                        <p className="text-muted-foreground text-sm">
                            {vacancy.organization?.name}
                        </p>
                        <h1
                            className="font-serif text-3xl font-semibold tracking-tight [overflow-wrap:anywhere]"
                            data-cy="page-title"
                        >
                            {vacancy.title}
                        </h1>
                        <p className="text-muted-foreground font-mono text-xs">
                            {vacancy.code}
                        </p>
                    </header>

                    <div className="grid min-w-0 gap-6 [overflow-wrap:anywhere] lg:grid-cols-3">
                        <div className="min-w-0 space-y-6 lg:col-span-2">
                            <Section title="La convocatoria">
                                <p className="text-sm leading-relaxed whitespace-pre-line">
                                    {vacancy.summary}
                                </p>
                            </Section>

                            {vacancy.profile && (
                                <Section title="Perfil del puesto">
                                    <dl className="grid gap-6 sm:grid-cols-2">
                                        {[
                                            {
                                                label: 'Formación académica',
                                                value: vacancy.profile
                                                    .education,
                                            },
                                            {
                                                label: 'Experiencia',
                                                value: vacancy.profile
                                                    .experience,
                                            },
                                            {
                                                label: 'Funciones',
                                                value: vacancy.profile
                                                    .functions,
                                            },
                                            {
                                                label: 'Competencias',
                                                value: vacancy.profile
                                                    .competencies,
                                            },
                                        ].map((item) => (
                                            <div
                                                key={item.label}
                                                className="space-y-1"
                                            >
                                                <dt className="text-sm font-medium">
                                                    {item.label}
                                                </dt>
                                                <dd className="text-muted-foreground text-sm leading-relaxed whitespace-pre-line">
                                                    {item.value}
                                                </dd>
                                            </div>
                                        ))}
                                    </dl>
                                </Section>
                            )}

                            <Section
                                title="Criterios de evaluación"
                                description="Con estos criterios y estas ponderaciones se evaluará a quienes postulen."
                            >
                                <CriteriaTable
                                    criteria={vacancy.criteria ?? []}
                                />
                            </Section>
                        </div>

                        <div
                            className="bg-card h-fit min-w-0 rounded-xl border lg:sticky lg:top-20"
                            data-cy="apply-panel"
                        >
                            <div className="space-y-4 border-b px-5 py-5">
                                <div className="flex flex-wrap items-center gap-2">
                                    <StatusBadge status={vacancy.status} />
                                    {vacancy.application_deadline_passed && (
                                        <DeadlinePassedBadge />
                                    )}
                                </div>
                                <dl className="space-y-3 text-sm">
                                    {facts.map((fact) => (
                                        <div
                                            key={fact.label}
                                            className="flex items-start gap-2.5"
                                        >
                                            <fact.icon
                                                className="text-muted-foreground mt-0.5 size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                            <div>
                                                <dt className="text-muted-foreground text-xs">
                                                    {fact.label}
                                                </dt>
                                                <dd>{fact.value}</dd>
                                            </div>
                                        </div>
                                    ))}
                                </dl>
                            </div>

                            <div className="space-y-3 px-5 py-5">
                                {!auth?.user && (
                                    <>
                                        <p className="text-muted-foreground text-sm">
                                            {vacancy.accepts_applications
                                                ? 'Necesita una cuenta de postulante. Al crearla o iniciar sesión, volverá a esta convocatoria.'
                                                : notAccepting}
                                        </p>
                                        {vacancy.accepts_applications && (
                                            <ApplicationRequirements
                                                requirements={requisitos}
                                                compact
                                            />
                                        )}
                                        <Button asChild className="w-full">
                                            <Link
                                                href={register(back)}
                                                data-cy="apply-register"
                                            >
                                                Crear cuenta
                                            </Link>
                                        </Button>
                                        <Button
                                            asChild
                                            variant="outline"
                                            className="w-full"
                                        >
                                            <Link
                                                href={login(back)}
                                                data-cy="apply-login"
                                            >
                                                Ya tengo cuenta
                                            </Link>
                                        </Button>
                                    </>
                                )}

                                {candidate && (
                                    <div
                                        className="space-y-3"
                                        data-cy="candidate-apply"
                                    >
                                        {candidate.application ? (
                                            <>
                                                <p className="text-sm">
                                                    Ya postuló a esta
                                                    convocatoria.
                                                </p>
                                                <StatusBadge
                                                    status={
                                                        candidate.application
                                                            .status
                                                    }
                                                />
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    className="w-full"
                                                >
                                                    <Link
                                                        href={CandidateApplicationController.show(
                                                            candidate
                                                                .application.id,
                                                        )}
                                                        data-cy="view-my-application"
                                                    >
                                                        Ver mi postulación
                                                    </Link>
                                                </Button>
                                            </>
                                        ) : !vacancy.accepts_applications ? (
                                            <p
                                                className="text-muted-foreground text-sm"
                                                data-cy="vacancy-not-accepting"
                                            >
                                                {notAccepting}
                                            </p>
                                        ) : !(
                                              candidate.profileComplete &&
                                              candidate.hasCv
                                          ) ? (
                                            <>
                                                <ApplicationRequirements
                                                    requirements={requisitos}
                                                    compact
                                                />
                                                <p className="text-muted-foreground text-sm">
                                                    Cuando termine, podrá volver
                                                    a esta convocatoria desde su
                                                    perfil.
                                                </p>
                                                <Button
                                                    asChild
                                                    className="w-full"
                                                >
                                                    <Link
                                                        href={CandidateProfileController.edit(
                                                            back,
                                                        )}
                                                        data-cy="complete-profile"
                                                    >
                                                        Completar perfil
                                                    </Link>
                                                </Button>
                                            </>
                                        ) : (
                                            <Form
                                                {...ApplyController.form(
                                                    vacancy.id,
                                                )}
                                                className="space-y-4"
                                            >
                                                {({ processing, errors }) => (
                                                    <>
                                                        {flujoMinero && (
                                                            <ApplyDocuments
                                                                required={
                                                                    vacancy
                                                                        .filter
                                                                        ?.required_documents ??
                                                                    []
                                                                }
                                                                limits={
                                                                    documentos
                                                                }
                                                                errors={
                                                                    errors as Record<
                                                                        string,
                                                                        | string
                                                                        | undefined
                                                                    >
                                                                }
                                                            />
                                                        )}
                                                        <Button
                                                            type="submit"
                                                            className="w-full"
                                                            disabled={
                                                                processing
                                                            }
                                                            data-cy="apply-button"
                                                        >
                                                            {processing && (
                                                                <Spinner />
                                                            )}
                                                            Postular a esta
                                                            vacante
                                                        </Button>
                                                    </>
                                                )}
                                            </Form>
                                        )}
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
