<?php

namespace App\Http\Presenters;

use App\Enums\ApplicationStatus;
use App\Enums\CriterionStage;
use App\Models\Application;
use App\Models\EvaluationCriterion;
use App\Models\InitialEvaluation;
use App\Models\InitialEvaluationScore;
use App\Models\User;

/**
 * Fase 2B (R-20, R-21): what the application file shows of the mining flow and what RR. HH. may do next.
 * The scores are shown as recorded; no total or threshold is derived from them, because the decision is human.
 */
class InitialEvaluationPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function for(Application $application, User $user): array
    {
        $evaluation = InitialEvaluation::query()
            ->with(['evaluator:id,name', 'scores.criterion:id,name,min_score,max_score'])
            ->where('application_id', $application->id)
            ->first();
        $status = $application->status;
        $canAct = $user->can('evaluateInitially', $application) && ! $application->vacancy->isClosed();
        $decided = in_array($status, [ApplicationStatus::Preselected, ApplicationStatus::NotPreselected], true);
        $decision = $decided
            ? $application->stageHistories->sortByDesc('id')->first(fn ($history) => $history->to_status === $status)
            : null;

        return [
            'criteria' => EvaluationCriterion::query()
                ->where('vacancy_id', $application->vacancy_id)
                ->where('stage', CriterionStage::Evaluation)
                ->orderBy('position')
                ->orderBy('id')
                ->get(['id', 'name', 'min_score', 'max_score'])
                ->map(fn (EvaluationCriterion $criterion) => [
                    'id' => $criterion->id,
                    'name' => $criterion->name,
                    'min_score' => (float) $criterion->min_score,
                    'max_score' => (float) $criterion->max_score,
                ])
                ->all(),
            'evaluation' => $evaluation === null ? null : [
                'evaluator' => $evaluation->evaluator->name,
                'completed_at' => $evaluation->completed_at->toIso8601String(),
                'observations' => $evaluation->observations,
                'scores' => $evaluation->scores->map(fn (InitialEvaluationScore $score) => [
                    'criterion' => $score->criterion->name,
                    'score' => $score->score,
                    'max_score' => (float) $score->criterion->max_score,
                    'comment' => $score->comment,
                ])->values()->all(),
            ],
            'decision' => $decision === null ? null : [
                'status' => $status->present(),
                'author' => $decision->author->name,
                'justification' => $decision->comment,
                'created_at' => $decision->created_at->toIso8601String(),
            ],
            'decisionOptions' => [ApplicationStatus::Preselected->present(), ApplicationStatus::NotPreselected->present()],
            'can' => [
                'start' => $canAct && $status === ApplicationStatus::Submitted,
                'record' => $canAct && $status === ApplicationStatus::InitialEvaluation && $evaluation === null,
                'decide' => $canAct && $status === ApplicationStatus::InitialEvaluation && $evaluation !== null,
            ],
        ];
    }
}
