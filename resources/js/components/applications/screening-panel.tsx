import { Form } from '@inertiajs/react';
import {
    CircleCheck,
    CircleHelp,
    CircleX,
    Download,
    FileText,
    RefreshCw,
    UserCheck,
} from 'lucide-react';
import ScreeningController from '@/actions/App/Http/Controllers/Applications/ScreeningController';
import { FormField } from '@/components/form-controls';
import InputError from '@/components/input-error';
import { Section } from '@/components/page';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type {
    ApplicationDocumentItem,
    ScreeningDetail,
    ScreeningState,
} from '@/types';

const outcomes: Record<
    ScreeningDetail['outcome'],
    { label: string; icon: typeof CircleCheck; tone: string }
> = {
    cumple: {
        label: 'Cumple',
        icon: CircleCheck,
        tone: 'text-tone-success-foreground',
    },
    no_cumple: {
        label: 'No cumple',
        icon: CircleX,
        tone: 'text-tone-warning-foreground',
    },
    sin_informacion: {
        label: 'Sin información',
        icon: CircleHelp,
        tone: 'text-muted-foreground',
    },
};

/**
 * Lote funcional (R-18, R-19): filtro de requisitos mínimos de una postulación,
 * solo para RR. HH. Muestra el resultado vigente y por qué, permite recalcularlo
 * de forma explícita y registrar una revisión manual justificada. Nada de esto
 * cambia la etapa ni lo ve el postulante.
 */
export function ScreeningPanel({
    applicationId,
    screening,
}: {
    applicationId: number;
    screening: ScreeningState;
}) {
    const { current, can } = screening;

    return (
        <Section
            title="Filtro de requisitos mínimos"
            description="Informativo y solo para RR. HH.: no cambia la etapa, no descarta a nadie y no impide la evaluación inicial."
            data-cy="screening-panel"
        >
            {screening.criteria.length === 0 ? (
                <p
                    className="text-muted-foreground text-sm"
                    data-cy="screening-none"
                >
                    La vacante no tiene requisitos mínimos: no se calcula el
                    filtro.
                </p>
            ) : current === null ? (
                <p
                    className="text-muted-foreground text-sm"
                    data-cy="screening-none"
                >
                    Todavía no hay un resultado. Puede calcularlo con los datos
                    actuales.
                </p>
            ) : (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="text-sm font-medium">
                            Resultado vigente:
                        </span>
                        <span
                            data-cy="screening-result"
                            data-result={current.result.value}
                        >
                            <StatusBadge status={current.result} />
                        </span>
                        {current.reviewed && (
                            <span className="text-muted-foreground inline-flex items-center gap-1 text-xs">
                                <UserCheck
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                                Revisado por RR. HH. (el cálculo dio «
                                {current.computed.label}»)
                            </span>
                        )}
                    </div>
                    <div className="overflow-x-auto rounded-md border">
                        <table
                            className="w-full text-sm"
                            data-cy="screening-details"
                        >
                            <caption className="sr-only">
                                Explicación del filtro por criterio
                            </caption>
                            <thead className="bg-surface text-muted-foreground text-left text-xs">
                                <tr>
                                    <th scope="col" className="px-3 py-2">
                                        Criterio
                                    </th>
                                    <th scope="col" className="px-3 py-2">
                                        Exigido
                                    </th>
                                    <th scope="col" className="px-3 py-2">
                                        Declarado
                                    </th>
                                    <th scope="col" className="px-3 py-2">
                                        Resultado
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {current.details.map((detail) => {
                                    const outcome = outcomes[detail.outcome];

                                    return (
                                        <tr
                                            key={detail.key}
                                            data-cy="screening-detail"
                                            data-outcome={detail.outcome}
                                        >
                                            <td className="px-3 py-2">
                                                {detail.label}
                                            </td>
                                            <td className="px-3 py-2">
                                                {detail.expected}
                                            </td>
                                            <td className="px-3 py-2">
                                                {detail.actual}
                                            </td>
                                            <td className="px-3 py-2">
                                                <span
                                                    className={cn(
                                                        'inline-flex items-center gap-1.5 font-medium',
                                                        outcome.tone,
                                                    )}
                                                >
                                                    <outcome.icon
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                    {outcome.label}
                                                </span>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                    <p className="text-muted-foreground text-xs">
                        {current.origin} · criterios versión{' '}
                        {current.criteria_version} ·{' '}
                        {formatDateTime(current.created_at)}
                        {current.computed_by ? ` · ${current.computed_by}` : ''}
                    </p>
                </div>
            )}

            {can.recalculate && (
                <Form
                    {...ScreeningController.recalculate.form(applicationId)}
                    options={{ preserveScroll: true }}
                    className="mt-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <Button
                                type="submit"
                                variant="outline"
                                size="sm"
                                disabled={processing}
                                data-cy="recalculate-screening"
                            >
                                {processing ? (
                                    <Spinner />
                                ) : (
                                    <RefreshCw aria-hidden="true" />
                                )}
                                Recalcular con los datos actuales
                            </Button>
                            <InputError
                                className="mt-2"
                                message={errors.workflow}
                            />
                        </>
                    )}
                </Form>
            )}

            {can.review && (
                <Form
                    {...ScreeningController.review.form(applicationId)}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="mt-6 space-y-4 border-t pt-5"
                    data-cy="screening-review-form"
                >
                    {({ errors, processing }) => (
                        <>
                            <fieldset className="space-y-2">
                                <legend className="text-sm font-medium">
                                    Revisión manual
                                </legend>
                                <p className="text-muted-foreground text-xs">
                                    Corrige el resultado vigente. El resultado
                                    anterior se conserva con su autor y su
                                    fecha.
                                </p>
                                <div className="flex flex-wrap gap-3">
                                    {screening.reviewOptions.map((option) => (
                                        <label
                                            key={option.value}
                                            className="has-[:checked]:border-primary flex items-center gap-2 rounded-lg border px-3 py-2 text-sm"
                                        >
                                            <input
                                                type="radio"
                                                name="result"
                                                value={option.value}
                                                data-cy={`review-result-${option.value}`}
                                            />
                                            {option.label}
                                        </label>
                                    ))}
                                </div>
                                <InputError message={errors.result} />
                            </fieldset>
                            <FormField
                                label="Justificación de la revisión"
                                htmlFor="screening-justification"
                                error={errors.justification}
                                hint="Obligatoria, al menos 10 caracteres."
                                required
                            >
                                <Textarea
                                    id="screening-justification"
                                    name="justification"
                                    rows={2}
                                    maxLength={2000}
                                    data-cy="review-justification"
                                />
                            </FormField>
                            <InputError message={errors.workflow} />
                            <Button
                                type="submit"
                                size="sm"
                                disabled={processing}
                                data-cy="submit-screening-review"
                            >
                                {processing ? (
                                    <Spinner />
                                ) : (
                                    <UserCheck aria-hidden="true" />
                                )}
                                Registrar revisión
                            </Button>
                        </>
                    )}
                </Form>
            )}

            {screening.history.length > 0 && (
                <div className="mt-6 border-t pt-5">
                    <h3 className="text-sm font-medium">
                        Historial del filtro
                    </h3>
                    <ol
                        className="mt-3 space-y-3 text-sm"
                        data-cy="screening-history"
                    >
                        {screening.history.map((entry) => (
                            <li key={entry.id} className="space-y-1">
                                <span className="flex flex-wrap items-center gap-2">
                                    <span className="text-muted-foreground text-xs">
                                        {formatDateTime(entry.created_at)}
                                    </span>
                                    {entry.kind === 'revision' &&
                                    entry.previous ? (
                                        <>
                                            <span className="text-xs font-medium">
                                                Revisión:
                                            </span>
                                            <StatusBadge
                                                status={entry.previous}
                                            />
                                            <span aria-hidden="true">→</span>
                                            <span className="sr-only">
                                                cambia a
                                            </span>
                                        </>
                                    ) : (
                                        <span className="text-xs font-medium">
                                            Cálculo:
                                        </span>
                                    )}
                                    <StatusBadge status={entry.result} />
                                </span>
                                <span className="text-muted-foreground block text-xs">
                                    {entry.detail}
                                    {entry.by ? ` · ${entry.by}` : ''}
                                </span>
                            </li>
                        ))}
                    </ol>
                </div>
            )}
        </Section>
    );
}

/**
 * Lote funcional (R-15, R-16): documentos adjuntos a la postulación, con su
 * descarga autorizada.
 */
export function ApplicationDocuments({
    documents,
    emptyText = 'La postulación no tiene documentos adjuntos además del CV.',
}: {
    documents: ApplicationDocumentItem[];
    emptyText?: string;
}) {
    if (documents.length === 0) {
        return (
            <p
                className="text-muted-foreground text-sm"
                data-cy="application-documents-empty"
            >
                {emptyText}
            </p>
        );
    }

    return (
        <ul
            className="divide-y rounded-md border"
            data-cy="application-documents"
        >
            {documents.map((document) => (
                <li
                    key={document.id}
                    className="flex flex-wrap items-center justify-between gap-3 px-3 py-2.5"
                    data-cy="application-document"
                    data-type={document.type.value}
                >
                    <span className="flex min-w-0 items-start gap-2 [overflow-wrap:anywhere]">
                        <FileText
                            className="text-muted-foreground mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span className="min-w-0">
                            <span className="block text-sm font-medium">
                                {document.type.label}
                            </span>
                            <span className="text-muted-foreground block text-xs">
                                {document.name} ({document.size_kb} KB)
                            </span>
                        </span>
                    </span>
                    <Button variant="outline" size="sm" asChild>
                        <a
                            href={document.download_url}
                            data-cy="document-download"
                        >
                            <Download aria-hidden="true" />
                            Descargar
                            <span className="sr-only">
                                {' '}
                                {document.type.label}
                            </span>
                        </a>
                    </Button>
                </li>
            ))}
        </ul>
    );
}
