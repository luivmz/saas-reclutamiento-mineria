<?php

namespace App\Http\Controllers\Vacancies;

use App\Http\Controllers\Controller;
use App\Http\Support\Toast;
use App\Models\Vacancy;
use App\Services\Vacancies\VacancyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Fase 2B (R-06): RR. HH. closes the reception of applications. The evaluation of those who applied goes on.
 */
class VacancyReceptionController extends Controller
{
    public function __invoke(Request $request, Vacancy $vacancy, VacancyService $vacancies): RedirectResponse
    {
        Gate::authorize('closeReception', $vacancy);

        $closed = $vacancies->closeReception($vacancy, $request->user());
        Toast::success("Recepción de {$closed->code} cerrada. Ya no admite postulaciones; la evaluación de quienes postularon continúa.");

        return back();
    }
}
