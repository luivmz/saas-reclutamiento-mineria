<?php

namespace App\Http\Controllers\Candidates;

use App\Enums\ApplicationDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Applications\ApplicationDocumentRequest;
use App\Http\Support\Toast;
use App\Models\Application;
use App\Services\Documents\ApplicationDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Lote funcional (R-15): el postulante añade un documento a su postulación ya registrada, mientras siga en
 * «Postulación registrada». No recalcula el filtro: el recálculo es una acción explícita de RR. HH.
 */
class CandidateApplicationDocumentController extends Controller
{
    public function __invoke(ApplicationDocumentRequest $request, Application $application, ApplicationDocumentService $documents): RedirectResponse
    {
        Gate::authorize('attachDocument', $application);

        $documents->attach(
            $application,
            $request->user(),
            ApplicationDocumentType::from($request->validated('tipo')),
            $request->file('archivo'),
        );
        Toast::success('Documento adjuntado a su postulación.');

        return back();
    }
}
