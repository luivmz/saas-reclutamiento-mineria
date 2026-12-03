<?php

namespace App\Enums;

use App\Enums\Concerns\HasPresentation;
use App\Support\MiningFlow;

enum ApplicationStatus: string
{
    use HasPresentation;

    case Submitted = 'postulado';
    case Shortlisted = 'preseleccionado';
    case Evaluation = 'en_evaluacion';
    case Interview = 'en_entrevista';
    case Finalist = 'finalista';
    case Selected = 'seleccionado';
    case NotSelected = 'no_seleccionado';
    case Discarded = 'descartado';

    // Fase 2B (R-20, R-21): mining flow. Values differ from the inherited ones on purpose: the inherited
    // «preseleccionado» (RF-13, a step before evaluation) is never read as the final preselection decision.
    case InitialEvaluation = 'evaluacion_inicial';
    case Preselected = 'preseleccionado_final';
    case NotPreselected = 'no_preseleccionado_final';

    /**
     * Inherited flow (RF-13 to RF-25).
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Submitted => [self::Shortlisted, self::Discarded, self::NotSelected],
            self::Shortlisted => [self::Evaluation, self::Interview, self::Discarded, self::NotSelected],
            self::Evaluation => [self::Interview, self::Finalist, self::Discarded, self::NotSelected],
            self::Interview => [self::Finalist, self::Discarded, self::NotSelected],
            self::Finalist => [self::Selected, self::NotSelected, self::Discarded],
            self::Selected, self::NotSelected, self::Discarded,
            self::InitialEvaluation, self::Preselected, self::NotPreselected => [],
        };
    }

    /**
     * Fase 2B mining flow: Postulado → En evaluación inicial → Preseleccionado / No preseleccionado. Every transition
     * is a human action of RR. HH.; the decision also requires a completed initial evaluation (InitialEvaluationService).
     *
     * @return list<self>
     */
    public function miningTransitions(): array
    {
        return match ($this) {
            self::Submitted => [self::InitialEvaluation],
            self::InitialEvaluation => [self::Preselected, self::NotPreselected],
            default => [],
        };
    }

    public function canTransitionTo(self $target, ApplicationFlow $flow = ApplicationFlow::Legacy): bool
    {
        $allowed = $flow === ApplicationFlow::Mining ? $this->miningTransitions() : $this->allowedTransitions();

        return in_array($target, $allowed, true);
    }

    /**
     * States an application of the mining flow can be in.
     *
     * @return list<self>
     */
    public static function miningStatuses(): array
    {
        return [self::Submitted, self::InitialEvaluation, self::Preselected, self::NotPreselected];
    }

    /**
     * Stages HR may assign directly (RF-13/RF-14). Selection outcomes only come from RF-24 and RF-25.
     *
     * @return list<self>
     */
    public static function manualTargets(): array
    {
        return [self::Shortlisted, self::Evaluation, self::Interview, self::Finalist, self::Discarded];
    }

    public function isManualTarget(): bool
    {
        return in_array($this, self::manualTargets(), true);
    }

    /**
     * No further transition in either flow: the inherited outcomes and the mining preselection decisions.
     */
    public function isTerminal(): bool
    {
        return $this->allowedTransitions() === [] && $this->miningTransitions() === [];
    }

    public function isLegacyOnly(): bool
    {
        return ! in_array($this, self::miningStatuses(), true);
    }

    public function isMiningOnly(): bool
    {
        return in_array($this, [self::InitialEvaluation, self::Preselected, self::NotPreselected], true);
    }

    /**
     * Fase 2B: states to list in filters and reports. Those of the flow in use, plus any other state that still has
     * applications (inherited records in the mining version), so no record is hidden.
     *
     * @param  array<string, int>|\ArrayAccess<string, int>  $counts  applications per state value
     * @return list<self>
     */
    public static function listed(array|\ArrayAccess $counts): array
    {
        $mining = MiningFlow::enabled();

        return array_values(array_filter(
            self::cases(),
            fn (self $case) => ($mining ? ! $case->isLegacyOnly() : ! $case->isMiningOnly()) || (int) ($counts[$case->value] ?? 0) > 0,
        ));
    }

    public function label(): string
    {
        $label = match ($this) {
            self::Submitted => 'Postulación registrada',
            self::Shortlisted => 'Preseleccionado',
            self::Evaluation => 'En evaluación',
            self::Interview => 'En entrevista',
            self::Finalist => 'Finalista',
            self::Selected => 'Seleccionado',
            self::NotSelected => 'No seleccionado',
            self::Discarded => 'Descartado',
            self::InitialEvaluation => 'En evaluación inicial',
            self::Preselected => 'Preseleccionado',
            self::NotPreselected => 'No preseleccionado',
        };

        // In the mining version an inherited state is shown as such, never as a state of the new flow.
        return MiningFlow::enabled() && $this->isLegacyOnly() ? "{$label} (flujo heredado)" : $label;
    }

    public function tone(): string
    {
        return match ($this) {
            self::Submitted => 'info',
            self::Shortlisted, self::Finalist => 'primary',
            self::Evaluation, self::Interview, self::InitialEvaluation => 'warning',
            self::Selected, self::Preselected => 'success',
            self::NotSelected, self::NotPreselected => 'neutral',
            self::Discarded => 'danger',
        };
    }
}
