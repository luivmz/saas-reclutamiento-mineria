import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BadgeCheck,
    BriefcaseBusiness,
    ClipboardCheck,
    LogIn,
    UserRoundPlus,
    type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';
import { CallsBoard } from '@/components/castor/calls-board';
import { MineIllustration } from '@/components/castor/mine-illustration';
import { ApplicationRequirements } from '@/components/jobs/application-requirements';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';
import { index as jobsIndex } from '@/routes/jobs';
import type { ApplicationRequirements as Requirements, Vacancy } from '@/types';

/** «Hoy hay 3 convocatorias…»: cuenta solo las que aceptan postulaciones. */
export function openCallsText(count: number): string {
    if (count === 0) {
        return 'Hoy no hay convocatorias recibiendo postulaciones.';
    }

    return count === 1
        ? 'Hoy hay 1 convocatoria recibiendo postulaciones.'
        : `Hoy hay ${count} convocatorias recibiendo postulaciones.`;
}

/** Etapas públicas del flujo minero, desde el registro hasta la preselección. */
const steps: { icon: LucideIcon; title: string; text: string }[] = [
    {
        icon: UserRoundPlus,
        title: 'Registro',
        text: 'Cree su cuenta, complete su perfil y cargue su CV en PDF.',
    },
    {
        icon: BriefcaseBusiness,
        title: 'Postulación',
        text: 'Elija una convocatoria vigente y postule antes de su fecha límite. La confirmación llega a sus notificaciones.',
    },
    {
        icon: ClipboardCheck,
        title: 'Evaluación inicial',
        text: 'Recursos Humanos revisa su postulación con los criterios publicados en la convocatoria.',
    },
    {
        icon: BadgeCheck,
        title: 'Preselección',
        text: 'Una persona de Recursos Humanos decide y lo justifica. Usted ve el resultado en «Mis postulaciones».',
    },
];

/**
 * Portada de la versión minera de El Castor.
 *
 * Una banda grafito con el mensaje, las tres acciones y la ilustración; debajo,
 * las convocatorias reales, el proceso y lo que se necesita para postular.
 * Las ilustraciones son estáticas y decorativas.
 */
export default function CastorWelcome({
    convocatoriasAbiertas,
    convocatorias,
    requisitos,
}: {
    convocatoriasAbiertas: number;
    convocatorias: Vacancy[];
    requisitos: Requirements;
}) {
    const { auth } = usePage().props;
    const signedIn = Boolean(auth?.user);
    const [heroImageFailed, setHeroImageFailed] = useState(false);
    const [processImageFailed, setProcessImageFailed] = useState(false);

    return (
        <>
            <Head title="Convocatorias de El Castor" />

            <section className="castor-band" data-cy="landing-hero">
                <div className="mx-auto grid max-w-6xl items-center gap-8 px-4 py-10 sm:px-6 sm:py-14 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)] lg:gap-12 lg:py-20">
                    <div className="min-w-0 space-y-6 [overflow-wrap:anywhere]">
                        <p className="text-xs font-semibold tracking-[0.14em] text-[oklch(0.82_0.14_74)] uppercase">
                            Bolsa de empleo de El Castor
                        </p>
                        <h1 className="font-serif text-[2.1rem] leading-[1.05] font-bold tracking-tight min-[360px]:text-[2.4rem] md:text-5xl lg:text-[3.4rem]">
                            Postule a los puestos de la operación minera
                        </h1>
                        <p className="max-w-xl text-base leading-relaxed text-[oklch(0.86_0.006_75)] sm:text-lg">
                            Revise las convocatorias vigentes, cree su cuenta y
                            siga su postulación en línea. Recursos Humanos
                            evalúa cada postulación y decide la preselección.
                        </p>
                        <p
                            className="flex items-center gap-2 text-sm font-medium"
                            data-cy="open-vacancies-count"
                        >
                            <span
                                aria-hidden="true"
                                className="size-2 shrink-0 rounded-full bg-[oklch(0.79_0.15_72)]"
                            />
                            {openCallsText(convocatoriasAbiertas)}
                        </p>
                        <div className="flex flex-wrap gap-3 max-sm:[&>a]:h-auto max-sm:[&>a]:min-h-11 max-sm:[&>a]:max-w-full max-sm:[&>a]:text-center max-sm:[&>a]:whitespace-normal">
                            <Button size="lg" asChild>
                                <Link href={jobsIndex()} data-cy="cta-jobs">
                                    Ver convocatorias
                                    <ArrowRight aria-hidden="true" />
                                </Link>
                            </Button>
                            {signedIn ? (
                                <Button
                                    size="lg"
                                    variant="outline"
                                    className="border-white/30 bg-white/5 text-white hover:bg-white/12 hover:text-white dark:border-white/30 dark:bg-white/5"
                                    asChild
                                >
                                    <Link
                                        href={dashboard()}
                                        data-cy="cta-dashboard"
                                    >
                                        Ir a mi panel
                                    </Link>
                                </Button>
                            ) : (
                                <>
                                    <Button
                                        size="lg"
                                        variant="outline"
                                        className="border-white/30 bg-white/5 text-white hover:bg-white/12 hover:text-white dark:border-white/30 dark:bg-white/5"
                                        asChild
                                    >
                                        <Link
                                            href={register()}
                                            data-cy="cta-register"
                                        >
                                            <UserRoundPlus aria-hidden="true" />
                                            Crear cuenta
                                        </Link>
                                    </Button>
                                    <Button
                                        size="lg"
                                        variant="ghost"
                                        className="text-white hover:bg-white/10 hover:text-white"
                                        asChild
                                    >
                                        <Link
                                            href={login()}
                                            data-cy="cta-login"
                                        >
                                            <LogIn aria-hidden="true" />
                                            Iniciar sesión
                                        </Link>
                                    </Button>
                                </>
                            )}
                        </div>
                    </div>
                    <div className="mx-auto aspect-[168/95] w-full max-w-md lg:max-w-none">
                        {heroImageFailed ? (
                            <MineIllustration className="h-full w-full" />
                        ) : (
                            <picture
                                aria-hidden="true"
                                className="pointer-events-none block select-none"
                                data-cy="mine-illustration"
                            >
                                <source
                                    media="(width < 64rem)"
                                    srcSet="/media/castor/portada-movil.webp"
                                />
                                <img
                                    src="/media/castor/portada-escritorio.webp"
                                    alt=""
                                    width={1008}
                                    height={570}
                                    decoding="async"
                                    className="block h-auto w-full rounded-lg"
                                    onError={() => setHeroImageFailed(true)}
                                />
                            </picture>
                        )}
                    </div>
                </div>
                <div className="castor-hazard" aria-hidden="true" />
            </section>

            <section
                className="mx-auto max-w-6xl px-4 py-12 sm:px-6 sm:py-16"
                aria-labelledby="convocatorias-vigentes"
            >
                <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
                    <div className="min-w-0 space-y-2 [overflow-wrap:anywhere]">
                        <h2
                            id="convocatorias-vigentes"
                            className="font-serif text-2xl font-bold tracking-tight sm:text-3xl"
                        >
                            Convocatorias vigentes
                        </h2>
                        <p className="text-muted-foreground max-w-2xl text-sm leading-relaxed">
                            Las que hoy reciben postulaciones, de la que cierra
                            antes a la que cierra después. En cada una verá el
                            perfil del puesto y sus criterios de evaluación.
                        </p>
                    </div>
                </div>
                <CallsBoard
                    calls={convocatorias}
                    total={convocatoriasAbiertas}
                    signedIn={signedIn}
                />
            </section>

            <section
                className="bg-surface border-y"
                aria-labelledby="como-postular"
                data-cy="landing-process"
            >
                <div className="mx-auto grid max-w-6xl gap-y-8 px-4 py-12 sm:px-6 sm:py-16 lg:grid-cols-[minmax(0,1fr)_minmax(0,24rem)] lg:items-center lg:gap-x-12">
                    <div>
                        <h2
                            id="como-postular"
                            className="font-serif text-2xl font-bold tracking-tight sm:text-3xl"
                        >
                            Cómo es el proceso
                        </h2>
                        <p className="text-muted-foreground mt-2 max-w-2xl text-sm leading-relaxed">
                            Cuatro etapas, desde su registro hasta la
                            preselección. La preselección no es una oferta de
                            empleo ni una contratación.
                        </p>
                    </div>
                    <ol className="grid gap-6 md:grid-cols-4 md:gap-4 lg:col-span-2 lg:row-start-2">
                        {steps.map((step, index) => (
                            <li
                                key={step.title}
                                className="relative flex gap-4 md:flex-col md:gap-3"
                                data-cy="landing-step"
                            >
                                {index < steps.length - 1 && (
                                    <span
                                        aria-hidden="true"
                                        className="bg-border absolute top-11 bottom-[-1.5rem] left-[1.375rem] w-px md:top-[1.375rem] md:right-[-1rem] md:bottom-auto md:left-14 md:h-px md:w-auto"
                                    />
                                )}
                                <span className="bg-sidebar text-sidebar-primary relative flex size-11 shrink-0 items-center justify-center rounded-md">
                                    <step.icon
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span className="min-w-0 space-y-1 [overflow-wrap:anywhere]">
                                    <span className="text-muted-foreground block font-mono text-xs">
                                        Paso {index + 1}
                                    </span>
                                    <span className="block font-serif text-lg font-bold">
                                        {step.title}
                                    </span>
                                    <span className="text-muted-foreground block text-sm leading-relaxed">
                                        {step.text}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ol>
                    <div className="mx-auto aspect-[168/95] w-full max-w-md lg:col-start-2 lg:row-start-1">
                        {!processImageFailed && (
                            <picture
                                aria-hidden="true"
                                className="pointer-events-none block select-none"
                                data-cy="process-illustration"
                            >
                                <source
                                    media="(width < 64rem)"
                                    srcSet="/media/castor/proceso-movil.webp"
                                />
                                <img
                                    src="/media/castor/proceso-escritorio.webp"
                                    alt=""
                                    width={840}
                                    height={475}
                                    loading="lazy"
                                    decoding="async"
                                    className="block h-auto w-full rounded-lg"
                                    onError={() => setProcessImageFailed(true)}
                                />
                            </picture>
                        )}
                    </div>
                </div>
            </section>

            <section
                className="mx-auto grid max-w-6xl gap-6 px-4 py-12 sm:px-6 sm:py-16 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]"
                aria-labelledby="antes-de-postular"
                data-cy="landing-apply"
            >
                <div
                    className="bg-card min-w-0 space-y-5 rounded-lg border p-6 [overflow-wrap:anywhere]"
                    data-cy="landing-requirements"
                >
                    <h2
                        id="antes-de-postular"
                        className="font-serif text-2xl font-bold tracking-tight"
                    >
                        Antes de postular
                    </h2>
                    <ApplicationRequirements requirements={requisitos} />
                    <p className="text-muted-foreground text-sm leading-relaxed">
                        Los requisitos de cada puesto (formación, experiencia y
                        funciones) están en su convocatoria. Sus puntajes y las
                        observaciones internas de Recursos Humanos no se
                        publican.
                    </p>
                </div>
                <div className="castor-band flex min-w-0 flex-col justify-between gap-6 rounded-lg p-6 [overflow-wrap:anywhere]">
                    <div className="space-y-2">
                        <h2 className="font-serif text-2xl font-bold tracking-tight">
                            {signedIn ? 'Su cuenta' : 'Su cuenta de postulante'}
                        </h2>
                        <p className="text-sm leading-relaxed text-[oklch(0.86_0.006_75)]">
                            {signedIn
                                ? 'Desde su panel puede completar su perfil, cargar su CV y seguir sus postulaciones.'
                                : 'Con una sola cuenta postula a cualquier convocatoria vigente y sigue el estado de cada postulación. El personal de El Castor ingresa con su cuenta institucional.'}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-3 max-sm:[&>a]:h-auto max-sm:[&>a]:min-h-11 max-sm:[&>a]:max-w-full max-sm:[&>a]:text-center max-sm:[&>a]:whitespace-normal">
                        {signedIn ? (
                            <Button asChild>
                                <Link href={dashboard()}>Ir a mi panel</Link>
                            </Button>
                        ) : (
                            <>
                                <Button asChild>
                                    <Link
                                        href={register()}
                                        data-cy="landing-register"
                                    >
                                        Crear cuenta
                                    </Link>
                                </Button>
                                <Button
                                    variant="ghost"
                                    className="text-white hover:bg-white/10 hover:text-white"
                                    asChild
                                >
                                    <Link href={login()}>Iniciar sesión</Link>
                                </Button>
                            </>
                        )}
                    </div>
                </div>
            </section>
        </>
    );
}
