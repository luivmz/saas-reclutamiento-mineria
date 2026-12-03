import { Link } from '@inertiajs/react';
import {
    BriefcaseBusiness,
    FileCheck2,
    Landmark,
    ListChecks,
    UserCheck,
} from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { MineIllustration } from '@/components/castor/mine-illustration';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

/**
 * Acceso a la plataforma.
 *
 * A la izquierda, lo único que hay que hacer: entrar. A la derecha, de quién
 * es el sistema y bajo qué regla trabaja —la decisión final es de una
 * persona—, más el aviso de que todo lo que se verá dentro es ficticio. En
 * pantallas angostas el panel institucional desaparece: no compite con el
 * formulario.
 */
const claims = [
    {
        icon: FileCheck2,
        title: 'Un expediente por requerimiento',
        text: 'Cada solicitud de personal deja registro de quién la validó, quién la aprobó y cuándo.',
    },
    {
        icon: UserCheck,
        title: 'La decisión la firma una persona',
        text: 'El sistema calcula y ordena puntajes; seleccionar es un acto humano con justificación.',
    },
    {
        icon: Landmark,
        title: 'Cada organización ve lo suyo',
        text: 'Los procesos de una institución no son visibles para ninguna otra.',
    },
];

/** Rediseño de El Castor: lo que encuentra quien entra a la versión minera. */
const miningClaims = [
    {
        icon: BriefcaseBusiness,
        title: 'Convocatorias de la operación minera',
        text: 'Postule a los puestos que publica Recursos Humanos, con su perfil, su área y su fecha límite.',
    },
    {
        icon: ListChecks,
        title: 'Siga cada etapa en línea',
        text: 'Postulado, en evaluación inicial y preselección: el estado de cada postulación, siempre a la vista.',
    },
    {
        icon: UserCheck,
        title: 'La preselección la decide una persona',
        text: 'Recursos Humanos decide y lo justifica; el sistema no descarta a nadie automáticamente.',
    },
];

export default function AuthSimpleLayout({
    children,
    title,
    description,
    mining = false,
    name = 'El Castor',
}: AuthLayoutProps) {
    return (
        <div className="bg-background min-h-svh lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]">
            {/* El formulario es el contenido principal: sin `main`, un lector
                de pantalla no tenía a dónde saltar en estas cinco pantallas. */}
            <main className="flex min-h-svh flex-col justify-center px-6 py-10 sm:px-10 lg:min-h-0 lg:px-14">
                <div className="mx-auto w-full max-w-sm space-y-8">
                    <div className="space-y-6">
                        <Link
                            href={home()}
                            className="inline-flex items-center gap-2.5"
                        >
                            <span className="bg-sidebar text-sidebar-primary flex size-10 items-center justify-center rounded-md">
                                <AppLogoIcon className="size-6 fill-current" />
                            </span>
                            {mining ? (
                                <span className="flex flex-col leading-tight">
                                    <span className="font-serif text-base font-bold tracking-[0.06em] uppercase">
                                        {name}
                                    </span>
                                    <span className="text-muted-foreground text-xs">
                                        Volver al inicio
                                    </span>
                                </span>
                            ) : (
                                <span className="font-serif text-base font-semibold">
                                    Volver al inicio
                                </span>
                            )}
                        </Link>

                        <div className="space-y-2">
                            <h1 className="font-serif text-2xl font-semibold tracking-tight">
                                {title}
                            </h1>
                            {description && (
                                <p className="text-muted-foreground text-sm leading-relaxed">
                                    {description}
                                </p>
                            )}
                        </div>
                    </div>

                    {children}
                </div>
            </main>

            {mining ? (
                <aside className="castor-band hidden flex-col justify-between gap-10 px-14 py-14 lg:flex">
                    <div className="space-y-10">
                        <p className="text-xs font-semibold tracking-[0.14em] text-[oklch(0.82_0.14_74)] uppercase">
                            {name} · bolsa de empleo
                        </p>
                        <h2 className="font-serif text-4xl leading-tight font-bold">
                            Reclutamiento y selección inicial de personal
                        </h2>
                        <ul className="space-y-6">
                            {miningClaims.map((claim) => (
                                <li key={claim.title} className="flex gap-4">
                                    <claim.icon
                                        className="mt-0.5 size-5 shrink-0 text-[oklch(0.82_0.14_74)]"
                                        aria-hidden="true"
                                    />
                                    <div className="space-y-1">
                                        <p className="text-sm font-medium">
                                            {claim.title}
                                        </p>
                                        <p className="text-sm leading-relaxed text-[oklch(0.84_0.006_75)]">
                                            {claim.text}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </div>
                    <div className="space-y-6">
                        <MineIllustration className="w-full max-w-sm opacity-90" />
                        <p className="border-t border-white/15 pt-6 text-xs leading-relaxed text-[oklch(0.8_0.006_75)]">
                            Entorno de demostración. Todos los datos son
                            ficticios.
                        </p>
                    </div>
                </aside>
            ) : (
                <aside className="bg-sidebar text-sidebar-foreground hidden flex-col justify-between px-14 py-14 lg:flex">
                    <div className="space-y-10">
                        <p className="text-sidebar-foreground/70 text-sm">
                            Colegio Andino de Huancayo — entorno de demostración
                        </p>
                        <h2 className="font-serif text-3xl leading-tight font-semibold">
                            Reclutamiento, evaluación y selección con rastro
                            completo
                        </h2>
                        <ul className="space-y-6">
                            {claims.map((claim) => (
                                <li key={claim.title} className="flex gap-4">
                                    <claim.icon
                                        className="text-sidebar-primary mt-0.5 size-5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <div className="space-y-1">
                                        <p className="text-sm font-medium">
                                            {claim.title}
                                        </p>
                                        <p className="text-sidebar-foreground/70 text-sm leading-relaxed">
                                            {claim.text}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </div>
                    <p className="text-sidebar-foreground/60 border-sidebar-border border-t pt-6 text-xs leading-relaxed">
                        Proyecto académico de la Universidad Continental. Todos
                        los datos de este entorno son ficticios.
                    </p>
                </aside>
            )}
        </div>
    );
}
