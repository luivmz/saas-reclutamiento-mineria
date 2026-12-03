<?php

namespace App\Models;

use App\Enums\ApplicationDocumentType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Documento adjunto a una postulación, además del CV (R-15). El archivo vive en almacenamiento privado y cifrado por la
 * aplicación; `sha256` es el del contenido original, para comprobar que la descarga es íntegra (R-16).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $application_id
 * @property int $candidate_id
 * @property ApplicationDocumentType $type
 * @property string $original_name
 * @property string $stored_path
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 */
class ApplicationDocument extends Model
{
    use BelongsToOrganization;

    protected $hidden = ['stored_path'];

    protected function casts(): array
    {
        return [
            'type' => ApplicationDocumentType::class,
            'size_bytes' => 'integer',
        ];
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<User, $this> */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'candidate_id');
    }
}
