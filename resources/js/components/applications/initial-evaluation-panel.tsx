import { Form } from '@inertiajs/react';
import { ClipboardCheck, Scale } from 'lucide-react';
import InitialEvaluationController from '@/actions/App/Http/Controllers/Applications/InitialEvaluationController';
import { FormField } from '@/components/form-controls';
import InputError from '@/components/input-error';
import { DetailList, Section } from '@/components/page';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime, formatNumber } from '@/lib/format';
import type { MiningFlowState } from '@/types';

/**
 * Fase 2B: evaluación inicial y decisión de preselección de una
 * postulación del flujo minero, a cargo de RR. HH.
 *
 * Los puntajes se muestran tal como se registraron: no se calcula un total ni
 * un umbral, porque la decisión es humana y lleva su justificación. Los
 * formularios no usan `disableWhileProcessing` (L-09): mientras se envían, se
 * desactiva el botón.
 */
export function InitialEvaluationPanel({
    applicationId,
    flow,
}: {
    applicationId: number;
    flow: MiningFlowState;
}) {
    const { criteria, evaluation, decision, decisionOptions, can } = flow;

    return (
        <>
            <Section
                title="Evaluación inicial"
                description="RR. HH. califica cada criterio de la vacante. Registrarla no preselecciona: la decisión es un paso aparte."
                data-cy="initial-evaluation-panel"
            >
                {can.start && (
                    <Form
                        {...InitialEvaluationController.start.form(
                            applicationId,
                        )}
                        options={{ preserveScroll: true }}
                        className="space-y-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <FormField
                                    label="Observación (opcional)"
                                    htmlFor="start-comment"
                                    error={errors.comment}
                                >
                                    <Textarea
                                        id="start-comment"
                                        name="comment"
                                        rows={2}
                                        maxLength={1000}
                                        data-cy="start-comment"
                                    />
                                </FormField>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-cy="start-initial-evaluation"
                                >
                                    {processing ? (
                                        <Spinner />
                                    ) : (
                                        <ClipboardCheck aria-hidden="true" />
                                    )}
                                    Iniciar evaluación inicial
                                </Button>
                            </>
                        )}
                    </Form>
                )}

                {can.record && (
                    <Form
                        {...InitialEvaluationController.store.form(
                            applicationId,
                        )}
                        options={{ preserveScroll: true }}
                        // Server-side messages under each field (aria-describedby), not the browser's own tooltip.
                        noValidate
                        className="space-y-5"
                        data-cy="initial-evaluation-form"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-4 md:grid-cols-2">
                                    {criteria.map((criterion) => (
                                        <div
                                            key={criterion.id}
                                            className="space-y-2 rounded-lg border p-3"
                                            data-cy="initial-score-row"
                                        >
                                            <FormField
                                                label={`${criterion.name} (de ${formatNumber(criterion.min_score)} a ${formatNumber(criterion.max_score)})`}
                                                htmlFor={`score-${criterion.id}`}
                                                error={
                                                    errors[
                                                        `scores.${criterion.id}.score`
                                                    ]
                                                }
                                                required
                                            >
                                                <Input
                                                    id={`score-${criterion.id}`}
                                                    name={`scores[${criterion.id}][score]`}
                                                    type="number"
                                                    step="0.01"
                                                    min={criterion.min_score}
                                                    max={criterion.max_score}
                                                    inputMode="decimal"
                                                    data-cy={`initial-score-${criterion.id}`}
                                                />
                                            </FormField>
                                            <FormField
                                                label="Comentario (opcional)"
                                                htmlFor={`comment-${criterion.id}`}
                                                error={
                                                    errors[
                                                        `scores.${criterion.id}.comment`
                                                    ]
                                                }
                                            >
                                                <Input
                                                    id={`comment-${criterion.id}`}
                                                    name={`scores[${criterion.id}][comment]`}
                                                    maxLength={500}
                                                />
                                            </FormField>
                                        </div>
                                    ))}
                                </div>
                                <InputError message={errors.scores} />
                                <FormField
                                    label="Observaciones de la evaluación (opcional)"
                                    htmlFor="observations"
                                    error={errors.observations}
                                >
                                    <Textarea
                                        id="observations"
                                        name="observations"
                                        rows={3}
                                        maxLength={2000}
                                        data-cy="initial-observations"
                                    />
                                </FormField>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-cy="record-initial-evaluation"
                                >
                                    {processing && <Spinner />}
                                    Registrar evaluación inicial
                                </Button>
                            </>
                        )}
                    </Form>
                )}

                {evaluation && (
                    <div
                        className="space-y-4"
                        data-cy="initial-evaluation-result"
                    >
                        <DetailList
                            items={[
                                {
                                    label: 'Registrada por',
                                    value: evaluation.evaluator,
                                },
                                {
                                    label: 'Fecha',
                                    value: formatDateTime(
                                        evaluation.completed_at,
                                    ),
                                },
                            ]}
                        />
                        <ul className="divide-y rounded-lg border">
                            {evaluation.scores.map((score) => (
                                <li
                                    key={score.criterion}
                                    className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-4 py-3 text-sm"
                                    data-cy="initial-score"
                                >
                                    <span className="font-medium">
                                        {score.criterion}
                                    </span>
                                    <span className="font-mono">
                                        {formatNumber(score.score)} /{' '}
                                        {formatNumber(score.max_score)}
                                    </span>
                                    {score.comment && (
                                        <span className="text-muted-foreground w-full">
                                            {score.comment}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {evaluation.observations && (
                            <p className="text-sm leading-relaxed whitespace-pre-line">
                                {evaluation.observations}
                            </p>
                        )}
                    </div>
                )}

                {!can.start && !can.record && !evaluation && (
                    <p className="text-muted-foreground text-sm">
                        La evaluación inicial no está disponible para esta
                        postulación.
                    </p>
                )}
            </Section>

            <Section
                title="Decisión de preselección"
                description="Decisión humana de RR. HH. con su justificación. Los puntajes la apoyan; no la toman. Preseleccionar no es una oferta de empleo."
                data-cy="preselection-panel"
            >
                {decision ? (
                    <div className="space-y-3" data-cy="preselection-decision">
                        <StatusBadge status={decision.status} />
                        <DetailList
                            items={[
                                { label: 'Decidió', value: decision.author },
                                {
                                    label: 'Fecha',
                                    value: formatDateTime(decision.created_at),
                                },
                                {
                                    label: 'Justificación',
                                    value: (
                                        <span className="whitespace-pre-line">
                                            {decision.justification ?? '—'}
                                        </span>
                                    ),
                                },
                            ]}
                        />
                    </div>
                ) : can.decide ? (
                    <Form
                        {...InitialEvaluationController.decide.form(
                            applicationId,
                        )}
                        options={{ preserveScroll: true }}
                        className="space-y-4"
                        data-cy="preselection-form"
                    >
                        {({ errors, processing }) => (
                            <>
                                <fieldset className="space-y-2">
                                    <legend className="text-sm font-medium">
                                        Decisión
                                    </legend>
                                    <div className="flex flex-wrap gap-3">
                                        {decisionOptions.map((option) => (
                                            <label
                                                key={option.value}
                                                className="has-[:checked]:border-primary flex items-center gap-2 rounded-lg border px-3 py-2 text-sm"
                                            >
                                                <input
                                                    type="radio"
                                                    name="decision"
                                                    value={option.value}
                                                    data-cy={`decision-${option.value}`}
                                                />
                                                {option.label}
                                            </label>
                                        ))}
                                    </div>
                                    <InputError message={errors.decision} />
                                </fieldset>
                                <FormField
                                    label="Justificación"
                                    htmlFor="justification"
                                    error={errors.justification}
                                    hint="Obligatoria. Queda en el historial con su nombre y la fecha."
                                    required
                                >
                                    <Textarea
                                        id="justification"
                                        name="justification"
                                        rows={3}
                                        maxLength={2000}
                                        data-cy="decision-justification"
                                    />
                                </FormField>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-cy="decide-preselection"
                                >
                                    {processing ? (
                                        <Spinner />
                                    ) : (
                                        <Scale aria-hidden="true" />
                                    )}
                                    Registrar decisión
                                </Button>
                            </>
                        )}
                    </Form>
                ) : (
                    <p className="text-muted-foreground text-sm">
                        Registre la evaluación inicial antes de decidir la
                        preselección.
                    </p>
                )}
            </Section>
        </>
    );
}
