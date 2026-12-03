<?php

namespace App\Http\Controllers\Applications;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\VacancyResource;
use App\Models\Application;
use App\Models\ApplicationScreening;
use App\Models\ScreeningReview;
use App\Models\Vacancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RF-12: list and filter the applications of a vacancy.
 */
class VacancyApplicationController extends Controller
{
    public function __invoke(Request $request, Vacancy $vacancy): Response
    {
        Gate::authorize('viewAnyForVacancy', [Application::class, $vacancy]);

        $status = ApplicationStatus::tryFrom((string) $request->query('estado'));

        $applications = $vacancy->applications()
            ->with(['candidate:id,name,email', 'candidate.candidateProfile'])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->orderBy('applied_at')
            ->paginate(20)
            ->withQueryString();

        $counts = $vacancy->applications()
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return Inertia::render('applications/index', [
            'vacancy' => new VacancyResource($vacancy),
            'applications' => ApplicationResource::collection($applications),
            // Fase 2B: the states of the flow in use, plus any other state that still has applications.
            'statuses' => array_map(fn (ApplicationStatus $case) => [
                ...$case->present(),
                'count' => (int) ($counts[$case->value] ?? 0),
            ], ApplicationStatus::listed($counts->all())),
            'filters' => ['estado' => $status?->value],
            // Lote funcional (R-18, R-19): current filter result per application (with the manual review, if any),
            // for RR. HH. only. It is internal and never reaches the candidate.
            'screenings' => $this->screenings($applications->getCollection()->pluck('id')->all()),
        ]);
    }

    /**
     * @param  list<int>  $applicationIds
     * @return array<int, array<string, string>>
     */
    private function screenings(array $applicationIds): array
    {
        $latest = ApplicationScreening::query()->withoutGlobalScopes()
            ->whereIn('application_id', $applicationIds)
            ->orderBy('id')
            ->get()
            ->keyBy('application_id');
        $reviews = ScreeningReview::query()->withoutGlobalScopes()
            ->whereIn('application_screening_id', $latest->pluck('id'))
            ->orderBy('id')
            ->get()
            ->keyBy('application_screening_id');

        return $latest->map(fn (ApplicationScreening $screening) => [
            ...($reviews->get($screening->id)?->result ?? $screening->result)->present(),
            'reviewed' => $reviews->has($screening->id) ? 'si' : 'no',
        ])->all();
    }
}
