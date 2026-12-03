<?php

namespace App\Http\Controllers\Applications;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Applications\InitialEvaluationScoresRequest;
use App\Http\Requests\Applications\PreselectionDecisionRequest;
use App\Http\Requests\Applications\StageCommentRequest;
use App\Http\Support\Toast;
use App\Models\Application;
use App\Services\Applications\InitialEvaluationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Fase 2B (R-20, R-21): mining flow of an application, run by RR. HH. The rules live in InitialEvaluationService.
 */
class InitialEvaluationController extends Controller
{
    public function __construct(private readonly InitialEvaluationService $flow) {}

    public function start(StageCommentRequest $request, Application $application): RedirectResponse
    {
        Gate::authorize('evaluateInitially', $application);

        $this->flow->start($application, $request->user(), $request->validated('comment'));
        Toast::success('Evaluación inicial iniciada. Se notificó al postulante.');

        return back();
    }

    public function store(InitialEvaluationScoresRequest $request, Application $application): RedirectResponse
    {
        $this->flow->record($application, $request->user(), $request->validated('scores'), $request->validated('observations'));
        Toast::success('Evaluación inicial registrada. Ya puede decidir la preselección.');

        return back();
    }

    public function decide(PreselectionDecisionRequest $request, Application $application): RedirectResponse
    {
        $decision = $request->decision();
        $this->flow->decide($application, $request->user(), $decision, $request->validated('justification'));

        Toast::success($decision === ApplicationStatus::Preselected
            ? 'Postulación preseleccionada. Se notificó al postulante.'
            : 'Postulación no preseleccionada. Se notificó al postulante.');

        return back();
    }
}
