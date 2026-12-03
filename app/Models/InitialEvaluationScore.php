<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fase 2B (R-20): score of one criterion in an initial evaluation.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $initial_evaluation_id
 * @property int $evaluation_criterion_id
 * @property float $score
 * @property string|null $comment
 * @property-read EvaluationCriterion $criterion
 */
class InitialEvaluationScore extends Model
{
    use BelongsToOrganization;

    protected function casts(): array
    {
        return ['score' => 'float'];
    }

    /**
     * @return BelongsTo<InitialEvaluation, $this>
     */
    public function initialEvaluation(): BelongsTo
    {
        return $this->belongsTo(InitialEvaluation::class);
    }

    /**
     * @return BelongsTo<EvaluationCriterion, $this>
     */
    public function criterion(): BelongsTo
    {
        return $this->belongsTo(EvaluationCriterion::class, 'evaluation_criterion_id');
    }
}
