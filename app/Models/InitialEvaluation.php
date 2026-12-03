<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Fase 2B (R-20): initial evaluation of an application of the mining flow, recorded once by RR. HH. with one score per
 * criterion of the «evaluación» stage of the vacancy. It informs the human preselection decision; it never decides.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $application_id
 * @property int $evaluated_by
 * @property string|null $observations
 * @property Carbon $completed_at
 * @property-read Application $application
 * @property-read User $evaluator
 * @property-read Collection<int, InitialEvaluationScore> $scores
 */
class InitialEvaluation extends Model
{
    use BelongsToOrganization;

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluated_by');
    }

    /**
     * @return HasMany<InitialEvaluationScore, $this>
     */
    public function scores(): HasMany
    {
        return $this->hasMany(InitialEvaluationScore::class);
    }
}
