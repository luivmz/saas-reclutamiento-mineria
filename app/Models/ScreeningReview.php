<?php

namespace App\Models;

use App\Enums\ScreeningResult;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Revisión manual de RR. HH. sobre un resultado del filtro (R-19): conserva el resultado previo, el nuevo, la
 * justificación, el responsable y la fecha. Es de solo inserción, también en la base.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $application_id
 * @property int $application_screening_id
 * @property ScreeningResult $previous_result
 * @property ScreeningResult $result
 * @property string $justification
 * @property int $reviewed_by
 */
class ScreeningReview extends Model
{
    use BelongsToOrganization;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Una revisión del filtro no se modifica.'));
        static::deleting(fn () => throw new LogicException('Una revisión del filtro no se elimina.'));
    }

    protected function casts(): array
    {
        return [
            'previous_result' => ScreeningResult::class,
            'result' => ScreeningResult::class,
        ];
    }

    /** @return BelongsTo<ApplicationScreening, $this> */
    public function screening(): BelongsTo
    {
        return $this->belongsTo(ApplicationScreening::class, 'application_screening_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
