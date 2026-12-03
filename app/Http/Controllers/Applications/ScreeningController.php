<?php

namespace App\Http\Controllers\Applications;

use App\Enums\ScreeningResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Applications\ScreeningReviewRequest;
use App\Http\Support\Toast;
use App\Models\Application;
use App\Services\Screening\ScreeningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Lote funcional (R-18, R-19): recálculo explícito del filtro y revisión manual de RR. HH. Ninguna de las dos cambia la
 * etapa de la postulación.
 */
class ScreeningController extends Controller
{
    public function __construct(private readonly ScreeningService $screening) {}

    public function recalculate(Request $request, Application $application): RedirectResponse
    {
        Gate::authorize('screen', $application);

        $this->screening->recalculate($application, $request->user());
        Toast::success('Filtro recalculado con los datos actuales. El resultado anterior se conserva.');

        return back();
    }

    public function review(ScreeningReviewRequest $request, Application $application): RedirectResponse
    {
        Gate::authorize('screen', $application);

        $this->screening->review(
            $application,
            $request->user(),
            ScreeningResult::from($request->validated('result')),
            $request->validated('justification'),
        );
        Toast::success('Revisión registrada. El resultado anterior se conserva.');

        return back();
    }
}
