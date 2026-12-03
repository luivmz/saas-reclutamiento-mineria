import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, Info, ShieldCheck } from 'lucide-react';
import VacancyController from '@/actions/App/Http/Controllers/Vacancies/VacancyController';
import { PageContainer, PageHeader } from '@/components/page';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { legacyRoles, navigationFor } from '@/lib/navigation';
import { dashboard } from '@/routes';
import { index as candidateApplications } from '@/routes/candidate/applications';

/** Rediseño de El Castor: indicadores calculados en el servidor para cada rol. */
type Indicators =
    | {
          rol: 'rrhh';
          vacantes_vigentes: number;
          vacantes_borrador: number;
          postulaciones: Record<string, number>;
      }
    | { rol: 'postulante'; postulaciones: number; en_curso: number }
    | null;

/** Etapas del flujo minero, en su orden, con el tono de su estado. */
const stages = [
    {
        key: 'postulado',
        label: 'Postulación registrada',
        tone: 'border-tone-info-edge bg-tone-info text-tone-info-foreground',
    },
    {
        key: 'evaluacion_inicial',
        label: 'En evaluación inicial',
        tone: 'border-tone-warning-edge bg-tone-warning text-tone-warning-foreground',
    },
    {
        key: 'preseleccionado_final',
        label: 'Preseleccionado',
        tone: 'border-tone-success-edge bg-tone-success text-tone-success-foreground',
    },
    {
        key: 'no_preseleccionado_final',
        label: 'No preseleccionado',
        tone: 'border-tone-neutral-edge bg-tone-neutral text-tone-neutral-foreground',
    },
];

function HumanResourcesBoard({
    data,
}: {
    data: Extract<Indicators, { rol: 'rrhh' }>;
}) {
    return (
        <section
            className="bg-card overflow-hidden rounded-lg border"
            aria-labelledby="tablero-rrhh"
            data-cy="hr-indicators"
        >
            <div className="flex flex-wrap items-center justify-between gap-3 border-b px-5 py-4">
                <h2
                    id="tablero-rrhh"
                    className="font-serif text-lg font-bold tracking-tight"
                >
                    Estado del reclutamiento
                </h2>
                <Link
                    href={VacancyController.index()}
                    className="text-primary inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold hover:underline"
                >
                    Ir a vacantes
                    <ArrowRight className="size-4" aria-hidden="true" />
                </Link>
            </div>
            <div className="bg-border grid gap-px sm:grid-cols-[minmax(0,14rem)_minmax(0,1fr)]">
                <dl className="bg-card grid grid-cols-2 gap-4 p-5 sm:grid-cols-1">
                    <div>
                        <dt className="text-muted-foreground text-xs">
                            Vacantes recibiendo postulaciones
                        </dt>
                        <dd
                            className="font-serif text-3xl font-bold"
                            data-cy="kpi-open-vacancies"
                        >
                            {data.vacantes_vigentes}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground text-xs">
                            Vacantes en borrador
                        </dt>
                        <dd
                            className="font-serif text-3xl font-bold"
                            data-cy="kpi-draft-vacancies"
                        >
                            {data.vacantes_borrador}
                        </dd>
                    </div>
                </dl>
                <div className="bg-card space-y-3 p-5">
                    <p className="text-muted-foreground text-xs">
                        Postulaciones del flujo minero, por etapa
                    </p>
                    <ol className="grid grid-cols-2 gap-2 lg:grid-cols-4">
                        {stages.map((stage) => (
                            <li
                                key={stage.key}
                                className={`rounded-md border px-3 py-2.5 ${stage.tone}`}
                                data-cy="kpi-stage"
                                data-stage={stage.key}
                            >
                                <span className="block font-serif text-2xl font-bold">
                                    {data.postulaciones[stage.key] ?? 0}
                                </span>
                                <span className="block text-xs font-medium">
                                    {stage.label}
                                </span>
                            </li>
                        ))}
                    </ol>
                </div>
            </div>
        </section>
    );
}

/**
 * Panel de inicio.
 *
 * No inventa métricas: muestra exactamente lo que esta persona puede hacer
 * según su rol y para qué sirve cada cosa. Se presenta como un índice con
 * renglones, no como una parrilla de tarjetas iguales, porque eso es lo que
 * es: la portada de un expediente.
 */
export default function Dashboard() {
    const { auth, flujoMinero, indicadores } = usePage<{
        indicadores?: Indicators;
    }>().props;
    // El postulante ve el mismo mensaje sin códigos de requisito; la
    // trazabilidad queda en `data-rf` y en la documentación (DEF-29).
    const isCandidate = auth.user.role === 'postulante';
    // Fase 2B: en la versión minera los roles heredados no tienen funciones.
    const isLegacyRole = flujoMinero && legacyRoles.includes(auth.user.role);
    const links = navigationFor(auth.user.role, 0, flujoMinero)
        .flatMap((group) => group.items)
        .filter((item) => item.cy !== 'dashboard');

    return (
        <>
            <Head title="Panel" />
            <PageContainer>
                <PageHeader
                    eyebrow={auth.role && <StatusBadge status={auth.role} />}
                    title={`Hola, ${auth.user.name}`}
                    description={
                        auth.organization
                            ? `Está trabajando en ${auth.organization.name}. Estas son las secciones que su rol tiene habilitadas.`
                            : 'Portal de postulantes. Estas son las secciones disponibles para su cuenta.'
                    }
                />

                {isLegacyRole && (
                    <Alert data-cy="legacy-role-notice">
                        <Info />
                        <AlertTitle>Rol del flujo heredado</AlertTitle>
                        <AlertDescription>
                            Su rol pertenece al software anterior y no opera en
                            la versión minera de El Castor. Conserva su cuenta,
                            sus avisos y su historial. Para cualquier cambio,
                            consulte al administrador de su organización.
                        </AlertDescription>
                    </Alert>
                )}

                {indicadores?.rol === 'rrhh' && (
                    <HumanResourcesBoard data={indicadores} />
                )}

                {indicadores?.rol === 'postulante' && (
                    <section
                        className="bg-card flex flex-wrap items-center justify-between gap-4 rounded-lg border px-5 py-4"
                        data-cy="candidate-indicators"
                    >
                        <p className="text-sm leading-relaxed">
                            {indicadores.postulaciones === 0 ? (
                                'Todavía no tiene postulaciones. Complete su perfil y su CV, y elija una convocatoria vigente.'
                            ) : (
                                <>
                                    <span className="font-serif text-2xl font-bold">
                                        {indicadores.postulaciones}
                                    </span>{' '}
                                    {indicadores.postulaciones === 1
                                        ? 'postulación'
                                        : 'postulaciones'}
                                    , {indicadores.en_curso} en curso.
                                </>
                            )}
                        </p>
                        <Link
                            href={candidateApplications()}
                            className="text-primary inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold hover:underline"
                        >
                            Ver mis postulaciones
                            <ArrowRight className="size-4" aria-hidden="true" />
                        </Link>
                    </section>
                )}

                <ul
                    className="bg-card divide-y overflow-hidden rounded-lg border"
                    data-cy="quick-links"
                >
                    {links.map((link) => (
                        <li key={link.title}>
                            <Link
                                href={link.href}
                                className="hover:bg-surface flex items-start gap-4 px-5 py-4 transition-colors"
                                data-rf={link.rf?.join(' ')}
                            >
                                {link.icon && (
                                    <span className="bg-surface text-primary mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-md">
                                        <link.icon
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </span>
                                )}
                                <span className="min-w-0 space-y-1">
                                    <span className="block font-medium">
                                        {link.title}
                                    </span>
                                    <span className="text-muted-foreground block text-sm leading-relaxed">
                                        {link.description}
                                    </span>
                                </span>
                                {link.badge ? (
                                    <span className="bg-primary text-primary-foreground ml-auto rounded-full px-2 py-0.5 text-xs font-semibold">
                                        {link.badge}
                                        <span className="sr-only">
                                            {' '}
                                            sin leer
                                        </span>
                                    </span>
                                ) : null}
                            </Link>
                        </li>
                    ))}
                </ul>

                <aside
                    className="bg-surface text-surface-foreground flex gap-3 rounded-xl border border-dashed px-5 py-4 text-sm leading-relaxed"
                    data-rf="RF-23"
                >
                    <ShieldCheck
                        className="text-primary mt-0.5 size-5 shrink-0"
                        aria-hidden="true"
                    />
                    {flujoMinero ? (
                        <p>
                            Los puntajes de la evaluación inicial sirven de
                            apoyo.{' '}
                            <strong className="font-medium">
                                La preselección siempre la decide una persona de
                                Recursos Humanos, con su justificación
                            </strong>
                            .
                        </p>
                    ) : (
                        <p>
                            El sistema calcula puntajes y rankings como apoyo.{' '}
                            <strong className="font-medium">
                                La decisión final de selección siempre la
                                registra una persona autorizada
                            </strong>
                            {isCandidate ? '.' : ' (RF-23).'}
                        </p>
                    )}
                </aside>
            </PageContainer>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Panel', href: dashboard() }],
};
