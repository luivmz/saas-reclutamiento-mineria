<?php

namespace App\Http\Controllers;

use App\Http\Resources\VacancyResource;
use App\Http\Support\RequisitosPostulacion;
use App\Models\Scopes\OrganizationScope;
use App\Models\Vacancy;
use App\Support\MiningFlow;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Portada pública. El contador cuenta las convocatorias que hoy aceptan postulaciones, con la misma regla que
 * permite postular (Vacancy::acceptsApplications): publicadas y dentro de su plazo. No incluye borradores,
 * vacantes cerradas ni convocatorias vencidas o que aún no abren.
 *
 * Rediseño de El Castor: con la misma regla, la portada muestra las primeras convocatorias reales (las que cierran
 * antes, como mucho seis), con los datos que ya publica el listado de empleos.
 */
class HomeController extends Controller
{
    private const LISTED_CALLS = 6;

    public function __invoke(): Response
    {
        // In the mining version, only the calls of the mining flow (the same rule as the public portal).
        $open = fn (): Builder => Vacancy::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->acceptingApplications()
            ->when(MiningFlow::enabled(), fn (Builder $query) => $query->miningFlow());

        return Inertia::render('welcome', [
            'convocatoriasAbiertas' => $open()->count(),
            'convocatorias' => VacancyResource::collection(
                $open()->with('organization:id,name')->orderBy('closes_at')->orderBy('id')->limit(self::LISTED_CALLS)->get(),
            )->resolve(),
            'requisitos' => RequisitosPostulacion::toArray(),
        ]);
    }
}
