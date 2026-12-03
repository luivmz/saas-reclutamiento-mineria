<?php

namespace Tests\Feature\MiningFlow;

use App\Enums\ApplicationStatus;
use App\Enums\AuditAction;
use App\Models\Application;
use App\Models\ApplicationStageHistory;
use App\Models\AuditLog;
use App\Models\InitialEvaluation;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vacancy;
use App\Notifications\ApplicationStageChangedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuildsMiningScenario;
use Tests\Concerns\UsesMiningFlow;
use Tests\TestCase;

/**
 * Fase 2B (R-20, R-21): Postulado → En evaluación inicial → Preseleccionado / No preseleccionado, run by RR. HH.
 * The initial evaluation is recorded before, and independently of, the human decision, which keeps its author, date and
 * justification. Resubmissions do not duplicate events.
 */
class MiningApplicationFlowTest extends TestCase
{
    use BuildsMiningScenario, RefreshDatabase, UsesMiningFlow;

    private Organization $organization;

    private User $hr;

    private Vacancy $vacancy;

    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->hr = User::factory()->hr($this->organization)->create();
        $this->vacancy = $this->miningVacancy($this->organization);
        $this->application = $this->miningApplication($this->vacancy);
    }

    private function start(): void
    {
        $this->actingAs($this->hr)->post(route('applications.initial-evaluation.start', $this->application))->assertSessionHasNoErrors();
    }

    private function record(int $score = 15): void
    {
        $this->actingAs($this->hr)
            ->post(route('applications.initial-evaluation.store', $this->application), [
                'scores' => $this->validScores($this->vacancy, $score),
                'observations' => 'Observación ficticia de la evaluación inicial.',
            ])
            ->assertSessionHasNoErrors();
    }

    /**
     * @return list<string>
     */
    private function historyStates(): array
    {
        return ApplicationStageHistory::query()->where('application_id', $this->application->id)->orderBy('id')
            ->get()->map(fn (ApplicationStageHistory $history) => $history->to_status->value)->all();
    }

    public function test_the_full_flow_with_a_human_preselection_decision(): void
    {
        Notification::fake();

        $this->start();
        $this->assertSame(ApplicationStatus::InitialEvaluation, $this->application->fresh()->status);

        // The initial evaluation is recorded without preselecting.
        $this->record();
        $this->assertSame(ApplicationStatus::InitialEvaluation, $this->application->fresh()->status);
        $evaluation = InitialEvaluation::query()->sole();
        $this->assertSame($this->hr->id, $evaluation->evaluated_by);
        $this->assertSame(2, $evaluation->scores()->count());

        $this->actingAs($this->hr)
            ->post(route('applications.initial-evaluation.decide', $this->application), [
                'decision' => ApplicationStatus::Preselected->value,
                'justification' => 'Experiencia acreditada en equipo pesado (ficticio).',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(ApplicationStatus::Preselected, $this->application->fresh()->status);
        $this->assertSame(['postulado', 'evaluacion_inicial', 'preseleccionado_final'], $this->historyStates());

        $decision = ApplicationStageHistory::query()->where('application_id', $this->application->id)->latest('id')->first();
        $this->assertSame($this->hr->id, $decision->changed_by);
        $this->assertSame('Experiencia acreditada en equipo pesado (ficticio).', $decision->comment);
        $this->assertNotNull($decision->created_at);

        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::InitialEvaluationRecorded)->count());
        $this->assertSame(2, AuditLog::query()->where('action', AuditAction::ApplicationStageChanged)->count());

        Notification::assertSentTo($this->application->candidate, ApplicationStageChangedNotification::class, 2);
    }

    public function test_no_preselection_decision_is_also_human_and_justified(): void
    {
        $this->start();
        $this->record(8);

        $this->actingAs($this->hr)
            ->post(route('applications.initial-evaluation.decide', $this->application), ['decision' => 'no_preseleccionado_final', 'justification' => 'corta'])
            ->assertSessionHasErrors('justification');
        $this->actingAs($this->hr)
            ->post(route('applications.initial-evaluation.decide', $this->application), ['decision' => 'no_preseleccionado_final'])
            ->assertSessionHasErrors('justification');

        $this->actingAs($this->hr)
            ->post(route('applications.initial-evaluation.decide', $this->application), [
                'decision' => 'no_preseleccionado_final',
                'justification' => 'La experiencia no corresponde al equipo requerido (ficticio).',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(ApplicationStatus::NotPreselected, $this->application->fresh()->status);
    }

    public function test_no_automatic_decision_follows_the_scores(): void
    {
        $this->start();
        $this->record(20);
        $this->assertSame(ApplicationStatus::InitialEvaluation, $this->application->fresh()->status);

        $other = $this->miningApplication($this->vacancy);
        $this->actingAs($this->hr)->post(route('applications.initial-evaluation.start', $other));
        $this->actingAs($this->hr)->post(route('applications.initial-evaluation.store', $other), ['scores' => $this->validScores($this->vacancy, 0)]);
        $this->assertSame(ApplicationStatus::InitialEvaluation, $other->fresh()->status);
    }

    public function test_the_decision_requires_a_completed_initial_evaluation(): void
    {
        $decide = fn () => $this->actingAs($this->hr)->post(route('applications.initial-evaluation.decide', $this->application), [
            'decision' => 'preseleccionado_final',
            'justification' => 'Intento sin evaluación previa (ficticio).',
        ]);

        $decide()->assertSessionHasErrors(['workflow' => 'Registre la evaluación inicial antes de decidir la preselección.']);

        $this->start();
        $decide()->assertSessionHasErrors(['workflow' => 'Registre la evaluación inicial antes de decidir la preselección.']);

        $this->assertSame(ApplicationStatus::InitialEvaluation, $this->application->fresh()->status);
        $this->assertSame(['postulado', 'evaluacion_inicial'], $this->historyStates());
    }

    public function test_scores_follow_the_criteria_of_the_vacancy(): void
    {
        $this->actingAs($this->hr)
            ->post(route('applications.initial-evaluation.store', $this->application), ['scores' => $this->validScores($this->vacancy)])
            ->assertSessionHasErrors(['workflow' => 'Inicie la evaluación inicial antes de registrar los puntajes.']);

        $this->start();
        $scores = $this->validScores($this->vacancy);
        $first = array_key_first($scores);

        $this->actingAs($this->hr)
            ->post(route('applications.initial-evaluation.store', $this->application), ['scores' => [$first => ['score' => 25]] + $scores])
            ->assertSessionHasErrors("scores.{$first}.score");

        unset($scores[$first]);
        $this->actingAs($this->hr)
            ->post(route('applications.initial-evaluation.store', $this->application), ['scores' => $scores])
            ->assertSessionHasErrors("scores.{$first}.score");

        $this->assertSame(0, InitialEvaluation::query()->count());
    }

    public function test_resubmissions_do_not_duplicate_events(): void
    {
        $this->start();
        $this->actingAs($this->hr)
            ->post(route('applications.initial-evaluation.start', $this->application))
            ->assertSessionHasErrors(['workflow' => 'La evaluación inicial ya se inició para esta postulación.']);

        $this->record();
        $this->actingAs($this->hr)
            ->post(route('applications.initial-evaluation.store', $this->application), ['scores' => $this->validScores($this->vacancy)])
            ->assertSessionHasErrors(['workflow' => 'La evaluación inicial de esta postulación ya fue registrada.']);

        $payload = ['decision' => 'preseleccionado_final', 'justification' => 'Cumple el perfil de la vacante (ficticio).'];
        $this->actingAs($this->hr)->post(route('applications.initial-evaluation.decide', $this->application), $payload)->assertSessionHasNoErrors();
        $this->actingAs($this->hr)
            ->post(route('applications.initial-evaluation.decide', $this->application), ['decision' => 'no_preseleccionado_final'] + $payload)
            ->assertSessionHasErrors(['workflow' => 'La preselección de esta postulación ya fue decidida.']);

        $this->assertSame(['postulado', 'evaluacion_inicial', 'preseleccionado_final'], $this->historyStates());
        $this->assertSame(1, InitialEvaluation::query()->count());
        $this->assertSame(ApplicationStatus::Preselected, $this->application->fresh()->status);
    }

    public function test_invalid_decisions_are_refused(): void
    {
        $this->start();
        $this->record();

        foreach (['preseleccionado', 'seleccionado', 'descartado', 'evaluacion_inicial', ''] as $decision) {
            $this->actingAs($this->hr)
                ->post(route('applications.initial-evaluation.decide', $this->application), ['decision' => $decision, 'justification' => 'Intento de estado no permitido.'])
                ->assertSessionHasErrors('decision');
        }

        $this->assertSame(ApplicationStatus::InitialEvaluation, $this->application->fresh()->status);
    }

    public function test_an_inherited_application_is_not_moved_into_the_new_flow(): void
    {
        $inherited = Application::factory()->for($this->vacancy)->create();

        $this->actingAs($this->hr)->post(route('applications.initial-evaluation.start', $inherited))->assertForbidden();
        $this->actingAs($this->hr)->get(route('applications.show', $inherited))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('application.flow.value', 'heredado')
                ->where('miningFlow', null)
                ->where('stageOptions', [])
                ->where('can.changeStage', false));

        $this->assertSame(ApplicationStatus::Submitted, $inherited->fresh()->status);
    }

    public function test_the_application_file_shows_the_evaluation_and_the_decision(): void
    {
        $this->start();
        $this->record(16);
        $this->actingAs($this->hr)->post(route('applications.initial-evaluation.decide', $this->application), [
            'decision' => 'preseleccionado_final',
            'justification' => 'Cumple el perfil de la vacante (ficticio).',
        ]);

        $this->actingAs($this->hr)
            ->get(route('applications.show', $this->application))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('application.status.value', 'preseleccionado_final')
                ->where('application.status.label', 'Preseleccionado')
                ->has('miningFlow.criteria', 2)
                ->where('miningFlow.evaluation.evaluator', $this->hr->name)
                ->has('miningFlow.evaluation.scores', 2)
                ->where('miningFlow.decision.author', $this->hr->name)
                ->where('miningFlow.decision.justification', 'Cumple el perfil de la vacante (ficticio).')
                ->where('miningFlow.can.start', false)
                ->where('miningFlow.can.record', false)
                ->where('miningFlow.can.decide', false)
                ->where('scheduling', null));
    }

    public function test_the_candidate_is_notified_without_any_hiring_announcement(): void
    {
        $messages = [];
        foreach ([ApplicationStatus::InitialEvaluation, ApplicationStatus::Preselected, ApplicationStatus::NotPreselected] as $status) {
            $messages[] = (new ApplicationStageChangedNotification($this->application, 'Operador (ficticio)', $status))->message();
        }

        $this->assertStringContainsString('evaluación inicial', $messages[0]);
        $this->assertStringContainsString('preseleccionada', $messages[1]);
        $this->assertStringContainsString('no es una oferta de empleo ni una contratación', $messages[1]);
        $this->assertStringContainsString('no fue preseleccionada', $messages[2]);

        foreach ($messages as $message) {
            $this->assertDoesNotMatchRegularExpression('/\b(contratad[oa]|seleccionad[oa] para el puesto|felicitaciones|bienvenid[oa])\b/iu', $message);
        }
    }

    public function test_the_candidate_follows_the_new_states_without_seeing_scores_or_justification(): void
    {
        $this->start();
        $this->record();
        $this->actingAs($this->hr)->post(route('applications.initial-evaluation.decide', $this->application), [
            'decision' => 'no_preseleccionado_final',
            'justification' => 'Justificación interna de RR. HH. (ficticia).',
        ]);

        $content = $this->actingAs($this->application->candidate)
            ->get(route('candidate.applications.show', $this->application))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('application.status.label', 'No preseleccionado')
                ->has('timeline', 3))
            ->getContent();

        $this->assertStringNotContainsString('Justificación interna', $content);
        $this->assertStringNotContainsString('Observación ficticia', $content);
    }
}
