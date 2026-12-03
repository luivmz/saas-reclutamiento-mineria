<?php

namespace App\Models;

use App\Enums\ApplicationFlow;
use App\Enums\ApplicationStatus;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\ApplicationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $vacancy_id
 * @property int $candidate_id
 * @property int|null $candidate_document_id
 * @property ApplicationStatus $status
 * @property ApplicationFlow $flujo
 * @property Carbon $applied_at
 * @property Carbon|null $stage_changed_at
 * @property-read Vacancy $vacancy
 * @property-read User $candidate
 * @property-read CandidateDocument|null $cvDocument
 */
class Application extends Model
{
    /** @use HasFactory<ApplicationFactory> */
    use BelongsToOrganization, HasFactory;

    /**
     * Same default as the column: an application belongs to the inherited flow unless the mining flow sets it
     * (ApplicationService). Without it, a model created in this process would not carry the column under strict mode.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'flujo' => 'heredado',
    ];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'flujo' => ApplicationFlow::class,
            'applied_at' => 'datetime',
            'stage_changed_at' => 'datetime',
        ];
    }

    public function trackingCode(): string
    {
        return 'POS-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /**
     * @return BelongsTo<Vacancy, $this>
     */
    /**
     * Fase 2B: applications of the mining flow follow Postulado → En evaluación inicial → Preseleccionado /
     * No preseleccionado; inherited ones keep their states and are read-only in the mining version.
     */
    public function isMining(): bool
    {
        return $this->flujo === ApplicationFlow::Mining;
    }

    /**
     * @return HasOne<InitialEvaluation, $this>
     */
    public function initialEvaluation(): HasOne
    {
        return $this->hasOne(InitialEvaluation::class);
    }

    /**
     * Lote funcional (R-15): documentos adjuntos, además del CV.
     *
     * @return HasMany<ApplicationDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class);
    }

    /**
     * Lote funcional (R-18): resultados del filtro de requisitos mínimos, del más antiguo al más reciente.
     *
     * @return HasMany<ApplicationScreening, $this>
     */
    public function screenings(): HasMany
    {
        return $this->hasMany(ApplicationScreening::class);
    }

    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'candidate_id');
    }

    /**
     * @return BelongsTo<CandidateDocument, $this>
     */
    public function cvDocument(): BelongsTo
    {
        return $this->belongsTo(CandidateDocument::class, 'candidate_document_id');
    }

    /**
     * @return HasMany<Evaluation, $this>
     */
    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    /**
     * @return HasMany<Interview, $this>
     */
    public function interviews(): HasMany
    {
        return $this->hasMany(Interview::class);
    }

    /**
     * @return HasMany<ApplicationStageHistory, $this>
     */
    public function stageHistories(): HasMany
    {
        return $this->hasMany(ApplicationStageHistory::class);
    }
}
