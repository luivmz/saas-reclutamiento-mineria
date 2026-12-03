<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationFlow;
use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Enums\VacancyStatus;
use App\Models\Application;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\MiningFlow;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Panel de inicio. Rediseño de El Castor: en la versión minera muestra indicadores calculados con datos reales y
 * permitidos para cada rol. RR. HH. ve los de su organización (vacantes y postulaciones del flujo minero por etapa);
 * el postulante, solo sus postulaciones. Los demás roles (administrador y roles heredados) no reciben indicadores.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('dashboard', [
            'indicadores' => MiningFlow::enabled() ? $this->indicators($request->user()) : null,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function indicators(User $user): ?array
    {
        return match ($user->role) {
            UserRole::HumanResources => $this->humanResources($user),
            UserRole::Candidate => $this->candidate($user),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function humanResources(User $user): array
    {
        $organization = $user->organization_id;
        $counts = Application::query()
            ->where('organization_id', $organization)
            ->where('flujo', ApplicationFlow::Mining)
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'rol' => 'rrhh',
            'vacantes_vigentes' => Vacancy::query()->where('organization_id', $organization)->acceptingApplications()->count(),
            'vacantes_borrador' => Vacancy::query()->where('organization_id', $organization)
                ->whereNull('job_request_id')->where('status', VacancyStatus::Draft)->count(),
            'postulaciones' => collect(ApplicationStatus::miningStatuses())
                ->mapWithKeys(fn (ApplicationStatus $status) => [$status->value => (int) ($counts[$status->value] ?? 0)])
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function candidate(User $user): array
    {
        $statuses = Application::query()->where('candidate_id', $user->id)->pluck('status');

        return [
            'rol' => 'postulante',
            'postulaciones' => $statuses->count(),
            'en_curso' => $statuses->reject(fn (ApplicationStatus $status) => $status->isTerminal())->count(),
        ];
    }
}
