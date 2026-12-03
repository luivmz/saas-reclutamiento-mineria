<?php

namespace App\Http\Controllers\Vacancies;

use App\Enums\ApplicationDocumentType;
use App\Enums\ContractType;
use App\Enums\CriterionStage;
use App\Enums\EducationLevel;
use App\Enums\JobRequestStatus;
use App\Enums\VacancyStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vacancies\VacancyFormRequest;
use App\Http\Resources\VacancyResource;
use App\Http\Support\Toast;
use App\Models\JobRequest;
use App\Models\Vacancy;
use App\Services\Evaluation\WeightingValidator;
use App\Services\Vacancies\VacancyService;
use App\Services\Vacancies\VacancyValidator;
use App\Support\MiningFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RF-05 to RF-07 (inherited) and Fase 2B R-05 to R-07 (mining): vacancies of RR. HH.
 *
 * In the mining version RR. HH. creates and publishes vacancies directly, without a job request, edits them with
 * explicit rules by state (VacancyService::updateDirect) and closes the reception (VacancyReceptionController).
 */
class VacancyController extends Controller
{
    public function __construct(
        private readonly VacancyService $vacancies,
        private readonly WeightingValidator $weights,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Vacancy::class);

        $status = VacancyStatus::tryFrom((string) $request->query('estado'));

        $vacancies = Vacancy::query()
            ->with('jobRequest:id,code,area,headcount')
            ->withCount('applications')
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('vacancies/index', [
            'vacancies' => VacancyResource::collection($vacancies),
            'filters' => ['estado' => $status?->value],
            'statuses' => VacancyStatus::options(),
            'can' => ['create' => $request->user()->can('create', Vacancy::class)],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Vacancy::class);

        if (MiningFlow::enabled()) {
            return Inertia::render('vacancies/create', [
                ...$this->formOptions(),
                'jobRequests' => [],
                'selectedJobRequestId' => null,
            ]);
        }

        return Inertia::render('vacancies/create', [
            ...$this->formOptions(),
            'jobRequests' => JobRequest::query()
                ->where('status', JobRequestStatus::Approved)
                ->whereDoesntHave('vacancy')
                ->orderBy('code')
                ->get(['id', 'code', 'position_title', 'area', 'headcount', 'contract_type'])
                ->map(fn (JobRequest $jobRequest) => [
                    'id' => $jobRequest->id,
                    'code' => $jobRequest->code,
                    'position_title' => $jobRequest->position_title,
                    'area' => $jobRequest->area,
                    'headcount' => $jobRequest->headcount,
                    'contract_type' => $jobRequest->contract_type->value,
                ]),
            'selectedJobRequestId' => $request->integer('requerimiento') ?: null,
        ]);
    }

    public function store(VacancyFormRequest $request): RedirectResponse
    {
        if (MiningFlow::enabled()) {
            $vacancy = $this->vacancies->createDirect(
                $request->user(),
                $request->vacancyAttributes(),
                $request->profileAttributes() ?? [],
                $request->criteriaAttributes() ?? [],
                $request->filterAttributes(),
            );
        } else {
            $jobRequest = JobRequest::query()->findOrFail($request->validated('job_request_id'));

            $vacancy = $this->vacancies->create(
                $request->user(),
                $jobRequest,
                $request->vacancyAttributes(),
                $request->profileAttributes() ?? [],
                $request->criteriaAttributes() ?? [],
            );
        }

        Toast::success("Vacante {$vacancy->code} registrada como borrador.");

        return to_route('vacancies.show', $vacancy);
    }

    public function show(Request $request, Vacancy $vacancy, VacancyValidator $validator): Response
    {
        Gate::authorize('view', $vacancy);

        $vacancy->load(['jobRequest:id,code,area,headcount,status', 'profile', 'criteria'])->loadCount('applications');
        $issues = $vacancy->status === VacancyStatus::Draft ? $validator->issues($vacancy) : [];
        $user = $request->user();
        $mining = MiningFlow::enabled();

        return Inertia::render('vacancies/show', [
            'vacancy' => new VacancyResource($vacancy),
            'validation' => [
                'publishable' => $vacancy->status === VacancyStatus::Draft && $issues === [],
                'issues' => $issues,
            ],
            'can' => [
                'update' => $user->can('update', $vacancy) && $this->isEditable($vacancy),
                'publish' => $user->can('publish', $vacancy) && $vacancy->status === VacancyStatus::Draft,
                // Fase 2B: closing the reception is a mining-flow action; the inherited closure (RF-25) is not.
                'closeReception' => $mining && $user->can('closeReception', $vacancy) && $vacancy->status === VacancyStatus::Published,
                'viewComparison' => ! $mining,
                'viewOperationalRisk' => ! $mining,
            ],
        ]);
    }

    public function edit(Vacancy $vacancy): Response|RedirectResponse
    {
        Gate::authorize('update', $vacancy);

        if (! $this->isEditable($vacancy)) {
            Toast::error(MiningFlow::enabled()
                ? "Una vacante en estado «{$vacancy->status->label()}» ya no se puede modificar."
                : 'Solo se puede configurar una vacante en borrador.');

            return to_route('vacancies.show', $vacancy);
        }

        $vacancy->load(['jobRequest:id,code,position_title,area,headcount', 'profile', 'criteria']);

        return Inertia::render('vacancies/edit', [
            ...$this->formOptions(),
            'vacancy' => new VacancyResource($vacancy),
            // Fase 2B (R-06): once published only these fields change; null means every field.
            'editableFields' => MiningFlow::enabled() && $vacancy->status === VacancyStatus::Published
                ? VacancyFormRequest::editableWhenPublished()
                : null,
        ]);
    }

    public function update(VacancyFormRequest $request, Vacancy $vacancy): RedirectResponse
    {
        if (MiningFlow::enabled()) {
            $this->vacancies->updateDirect(
                $vacancy,
                $request->user(),
                $request->vacancyAttributes(),
                $request->profileAttributes(),
                $request->criteriaAttributes(),
                $request->filterAttributes(),
            );
        } else {
            $this->vacancies->update(
                $vacancy,
                $request->user(),
                $request->vacancyAttributes(),
                $request->profileAttributes() ?? [],
                $request->criteriaAttributes() ?? [],
            );
        }

        Toast::success('Configuración de la vacante guardada.');

        return to_route('vacancies.show', $vacancy);
    }

    /**
     * Inherited flow: only drafts. Mining flow: drafts and published vacancies (description and deadline only).
     */
    private function isEditable(Vacancy $vacancy): bool
    {
        return MiningFlow::enabled()
            ? in_array($vacancy->status, [VacancyStatus::Draft, VacancyStatus::Published], true)
            : $vacancy->status === VacancyStatus::Draft;
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        $mining = MiningFlow::enabled();

        return [
            'contractTypes' => ContractType::options(),
            // Fase 2B: only the initial evaluation stage in the mining version; interviews are outside its scope.
            'stages' => $mining ? [CriterionStage::Evaluation->present()] : CriterionStage::options(),
            'requiredWeightTotal' => $this->weights->requiredTotal(),
            'mining' => $mining,
            // Lote funcional (R-18): options of the minimum filter criteria.
            'educationLevels' => EducationLevel::options(),
            'documentTypes' => array_map(fn (ApplicationDocumentType $type) => $type->present(), ApplicationDocumentType::requirable()),
        ];
    }
}
