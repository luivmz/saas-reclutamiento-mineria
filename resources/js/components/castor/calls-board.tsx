import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    BriefcaseBusiness,
    CalendarClock,
    MapPin,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { register } from '@/routes';
import { index as jobsIndex, show as jobsShow } from '@/routes/jobs';
import type { Vacancy } from '@/types';

/**
 * Tablero de convocatorias de la portada de El Castor.
 *
 * Son convocatorias reales de la base, las que hoy aceptan postulaciones (la
 * misma regla que permite postular), ordenadas por su fecha límite. Se
 * presentan como renglones de un tablero, no como una parrilla de tarjetas: lo
 * que se compara de un vistazo es el cargo, el área, el lugar y el plazo.
 */
export function CallsBoard({
    calls,
    total,
    signedIn = false,
}: {
    calls: Vacancy[];
    total: number;
    signedIn?: boolean;
}) {
    if (calls.length === 0) {
        return (
            <div
                className="bg-card rounded-lg border border-dashed px-6 py-10 text-center"
                data-cy="landing-calls-empty"
            >
                <BriefcaseBusiness
                    className="text-muted-foreground mx-auto size-8"
                    aria-hidden="true"
                />
                <p className="mt-4 font-serif text-lg font-semibold">
                    Hoy no hay convocatorias recibiendo postulaciones
                </p>
                <p className="text-muted-foreground mx-auto mt-2 max-w-md text-sm leading-relaxed">
                    Cuando Recursos Humanos publique una, aparecerá aquí y en el
                    listado de convocatorias.{' '}
                    {signedIn
                        ? 'Mientras tanto, puede mantener su perfil al día.'
                        : 'Mientras tanto, puede crear su cuenta y dejar listo su perfil y su CV.'}
                </p>
                {!signedIn && (
                    <Button variant="outline" className="mt-6" asChild>
                        <Link href={register()}>Crear cuenta</Link>
                    </Button>
                )}
            </div>
        );
    }

    return (
        <div className="space-y-4">
            <ol
                className="bg-card divide-y overflow-hidden rounded-lg border"
                data-cy="landing-calls"
            >
                {calls.map((call) => (
                    <li
                        key={call.id}
                        className="group hover:bg-surface focus-within:bg-surface relative grid gap-x-6 gap-y-3 px-5 py-4 transition-colors sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
                        data-cy="landing-call"
                    >
                        <span
                            aria-hidden="true"
                            className="bg-primary absolute inset-y-0 left-0 w-1 opacity-0 transition-opacity group-focus-within:opacity-100 group-hover:opacity-100"
                        />
                        <div className="min-w-0 space-y-1.5 [overflow-wrap:anywhere]">
                            {call.area && (
                                <p className="text-primary text-xs font-semibold tracking-[0.08em] uppercase">
                                    {call.area}
                                </p>
                            )}
                            <h3 className="font-serif text-lg leading-snug font-semibold">
                                <Link
                                    href={jobsShow(call.id)}
                                    className="after:absolute after:inset-0 hover:underline"
                                    data-cy="landing-call-link"
                                >
                                    {call.title}
                                </Link>
                            </h3>
                            <p className="text-muted-foreground flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                                <span className="inline-flex items-center gap-1.5">
                                    <MapPin
                                        className="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    {call.location}
                                </span>
                                <span>{call.contract_type.label}</span>
                                {call.organization && (
                                    <span>{call.organization.name}</span>
                                )}
                            </p>
                        </div>
                        <p className="flex items-center gap-3 text-sm sm:text-right">
                            <CalendarClock
                                className="text-muted-foreground size-4 shrink-0 sm:hidden"
                                aria-hidden="true"
                            />
                            <span>
                                <span className="text-muted-foreground block text-xs">
                                    Postulaciones hasta
                                </span>
                                <span className="font-mono font-medium">
                                    {formatDate(call.closes_at)}
                                </span>
                            </span>
                            <ArrowRight
                                className="text-primary hidden size-4 shrink-0 transition-transform group-hover:translate-x-0.5 sm:block"
                                aria-hidden="true"
                            />
                        </p>
                    </li>
                ))}
            </ol>
            <Link
                href={jobsIndex()}
                className="text-primary inline-flex min-h-11 items-center gap-2 text-sm font-semibold hover:underline"
                data-cy="landing-all-calls"
            >
                {total > calls.length
                    ? `Ver las ${total} convocatorias, con filtros`
                    : 'Ver convocatorias y filtrar por área o ubicación'}
                <ArrowRight className="size-4" aria-hidden="true" />
            </Link>
        </div>
    );
}
