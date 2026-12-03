<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Controller;
use App\Models\ApplicationDocument;
use App\Services\Documents\ApplicationDocumentService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lote funcional (R-16): descarga de un documento adjunto, íntegro, para su propietario y RR. HH. de la organización.
 * El enlace de otra organización responde 404 (alcance de organización) y el de otro postulante, 403.
 */
class ApplicationDocumentDownloadController extends Controller
{
    public function __invoke(ApplicationDocument $document, ApplicationDocumentService $documents): Response
    {
        Gate::authorize('download', $document);

        $contents = $documents->contents($document);

        return response()->streamDownload(
            function () use ($contents): void {
                echo $contents;
            },
            $document->original_name,
            [
                'Content-Type' => $document->mime_type,
                'Content-Length' => (string) strlen($contents),
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }
}
