<?php

namespace App\Services\Documents;

use App\Enums\ApplicationDocumentType;
use App\Enums\AuditAction;
use App\Exceptions\BusinessRuleException;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Documentos adjuntos a una postulación (R-15, R-16).
 *
 * El archivo se guarda en el disco privado (`local`, fuera de `public`), cifrado por la aplicación con la clave de
 * Laravel (APP_KEY): protege el contenido en reposo dentro del almacenamiento de la aplicación, pero no sustituye el
 * cifrado del disco del servidor, que es de infraestructura. El tipo y el tamaño los valida el servidor
 * (`config('castor.documents')`); la pertenencia, la política de la postulación. La auditoría registra el tipo y el
 * tamaño, nunca el nombre del archivo ni su contenido.
 */
class ApplicationDocumentService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function attach(Application $application, User $candidate, ApplicationDocumentType $type, UploadedFile $file): ApplicationDocument
    {
        if ($application->candidate_id !== $candidate->id) {
            throw new BusinessRuleException('Solo puede adjuntar documentos a sus propias postulaciones.');
        }

        $max = (int) config('castor.documents.max_per_application');

        if (ApplicationDocument::query()->withoutGlobalScopes()->where('application_id', $application->id)->count() >= $max) {
            throw new BusinessRuleException("La postulación ya tiene el máximo de {$max} documentos.", 'documento');
        }

        $contents = (string) file_get_contents($file->getRealPath());
        $path = sprintf('application-documents/%d/%d/%s.enc', $application->organization_id, $application->id, Str::uuid());
        Storage::disk('local')->put($path, Crypt::encryptString(base64_encode($contents)));

        $document = new ApplicationDocument;
        $document->forceFill([
            'organization_id' => $application->organization_id,
            'application_id' => $application->id,
            'candidate_id' => $candidate->id,
            'type' => $type,
            'original_name' => Str::limit(basename($file->getClientOriginalName()), 250, ''),
            'stored_path' => $path,
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => strlen($contents),
            'sha256' => hash('sha256', $contents),
        ])->save();

        $this->audit->record(AuditAction::ApplicationDocumentAttached, $application, [
            'type' => $type->value,
            'size_bytes' => strlen($contents),
        ], $candidate);

        return $document;
    }

    /**
     * Original contents of the document, decrypted.
     */
    public function contents(ApplicationDocument $document): string
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($document->stored_path), 404);

        return base64_decode(Crypt::decryptString((string) $disk->get($document->stored_path)), true)
            ?: abort(404);
    }
}
