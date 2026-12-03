<?php

namespace App\Models;

use App\Enums\ScreeningOrigin;
use App\Enums\ScreeningResult;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Resultado del filtro de requisitos mínimos de una postulación (R-18): apto, no apto o sin datos suficientes, con la
 * instantánea de los criterios usados (`criteria`, `criteria_version`) y la explicación por criterio (`details`). Es de
 * solo inserción, también en la base: un recálculo añade otra fila. No cambia la etapa de la postulación.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $application_id
 * @property ScreeningResult $result
 * @property int $criteria_version
 * @property array<string, mixed> $criteria
 * @property list<array<string, mixed>> $details
 * @property ScreeningOrigin $origin
 * @property int|null $computed_by
 */
class ApplicationScreening extends Model
{
    use BelongsToOrganization;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Un resultado del filtro no se modifica: se recalcula.'));
        static::deleting(fn () => throw new LogicException('Un resultado del filtro no se elimina.'));
    }

    protected function casts(): array
    {
        return [
            'result' => ScreeningResult::class,
            'origin' => ScreeningOrigin::class,
            'criteria' => 'array',
            'details' => 'array',
            'criteria_version' => 'integer',
        ];
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<User, $this> */
    public function computedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'computed_by');
    }

    /** @return HasMany<ScreeningReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(ScreeningReview::class);
    }
}
