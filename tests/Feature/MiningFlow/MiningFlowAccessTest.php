<?php

namespace Tests\Feature\MiningFlow;

use App\Enums\ApplicationStatus;
use App\Enums\VacancyStatus;
use App\Http\Middleware\EnsureRoleOperatesInMiningFlow;
use App\Models\Application;
use App\Models\Evaluation;
use App\Models\Interview;
use App\Models\JobRequest;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsMiningScenario;
use Tests\Concerns\UsesMiningFlow;
use Tests\TestCase;

/**
 * Fase 2B (R-09, R-10): in the mining version only administrador, RR. HH. and postulante operate.
 *  - RR. HH. runs vacancies and the mining flow of its own organization only (404 elsewhere).
 *  - The administrator manages accounts and gets no access to files for being administrator.
 *  - The candidate only reaches their own applications.
 *  - The inherited roles keep their accounts but cannot operate (403), and the inherited operations outside the
 *    mining version answer 404 to everybody, also on direct URLs and manual requests.
 */
class MiningFlowAccessTest extends TestCase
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

    /**
     * Mining-flow operations with a payload that would succeed for RR. HH. of the organization.
     *
     * @return list<array{string, string, array<string, mixed>}>
     */
    private function miningOperations(): array
    {
        return [
            ['GET', route('vacancies.index'), []],
            ['GET', route('vacancies.create'), []],
            ['POST', route('vacancies.store'), $this->directVacancyPayload()],
            ['GET', route('vacancies.show', $this->vacancy), []],
            ['GET', route('vacancies.edit', $this->vacancy), []],
            ['PUT', route('vacancies.update', $this->vacancy), ['summary' => 'Cambio indebido.', 'closes_at' => now()->addDays(30)->toDateString()]],
            ['POST', route('vacancies.reception.close', $this->vacancy), []],
            ['GET', route('vacancies.applications.index', $this->vacancy), []],
            ['GET', route('applications.show', $this->application), []],
            ['POST', route('applications.initial-evaluation.start', $this->application), []],
            ['POST', route('applications.initial-evaluation.store', $this->application), ['scores' => $this->validScores($this->vacancy)]],
            ['POST', route('applications.initial-evaluation.decide', $this->application), ['decision' => 'preseleccionado_final', 'justification' => 'Intento indebido (ficticio).']],
        ];
    }

    private function assertNothingChanged(): void
    {
        $this->assertSame(VacancyStatus::Published, $this->vacancy->fresh()->status);
        $this->assertNotSame('Cambio indebido.', $this->vacancy->fresh()->summary);
        $this->assertSame(ApplicationStatus::Submitted, $this->application->fresh()->status);
        $this->assertSame(1, Vacancy::query()->withoutGlobalScopes()->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function inheritedRoles(): array
    {
        return ['solicitante' => ['requester'], 'aprobador' => ['approver'], 'evaluador' => ['evaluator']];
    }

    #[DataProvider('inheritedRoles')]
    public function test_inherited_roles_do_not_operate_in_the_mining_version(string $state): void
    {
        $user = User::factory()->{$state}($this->organization)->create();

        foreach ($this->miningOperations() as [$method, $url, $payload]) {
            $this->actingAs($user)->call($method, $url, $payload)->assertForbidden();
        }

        foreach (['reports.index', 'audit.index', 'documents.download'] as $route) {
            $url = $route === 'documents.download' ? route($route, $this->application->candidate_document_id) : route($route);
            $this->actingAs($user)->get($url)->assertForbidden();
        }

        // They keep their account: panel, notifications and profile still open, with the reason on any other route.
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->actingAs($user)->get(route('notifications.index'))->assertOk();
        $this->actingAs($user)->get(route('profile.edit'))->assertOk();
        $this->actingAs($user)->getJson(route('vacancies.index'))->assertForbidden()->assertJson(['message' => EnsureRoleOperatesInMiningFlow::MESSAGE]);

        $this->assertNothingChanged();
    }

    public function test_the_administrator_gets_no_access_to_vacancies_or_files(): void
    {
        $admin = User::factory()->administrator($this->organization)->create();

        foreach ($this->miningOperations() as [$method, $url, $payload]) {
            $status = $this->actingAs($admin)->call($method, $url, $payload)->getStatusCode();
            $this->assertContains($status, [403, 404], "{$method} {$url} respondió {$status}");
        }

        $this->assertNothingChanged();
    }

    public function test_candidates_reach_only_their_own_applications(): void
    {
        $owner = $this->application->candidate;
        $other = $this->candidateReadyToApply();

        $this->actingAs($owner)->get(route('candidate.applications.show', $this->application))->assertOk();
        $this->actingAs($other)->get(route('candidate.applications.show', $this->application))->assertForbidden();

        foreach ($this->miningOperations() as [$method, $url, $payload]) {
            $status = $this->actingAs($owner)->call($method, $url, $payload)->getStatusCode();
            $this->assertContains($status, [403, 404], "{$method} {$url} respondió {$status}");
        }

        $this->assertNothingChanged();
    }

    public function test_rrhh_of_another_organization_gets_404_on_direct_urls(): void
    {
        $foreign = User::factory()->hr(Organization::factory()->create())->create();

        foreach ($this->miningOperations() as [$method, $url, $payload]) {
            if (in_array($url, [route('vacancies.index'), route('vacancies.create'), route('vacancies.store')], true)) {
                continue; // Their own listing, form and creation: covered below.
            }

            $this->actingAs($foreign)->call($method, $url, $payload)->assertNotFound();
        }

        $this->actingAs($foreign)->get(route('vacancies.index'))->assertInertia(fn ($page) => $page->has('vacancies.data', 0));
        $this->actingAs($foreign)->post(route('vacancies.store'), $this->directVacancyPayload())->assertSessionHasNoErrors();
        $this->assertSame($foreign->organization_id, Vacancy::query()->withoutGlobalScopes()->latest('id')->first()->organization_id);
        $this->assertSame(ApplicationStatus::Submitted, $this->application->fresh()->status);
    }

    public function test_guests_are_sent_to_the_login(): void
    {
        foreach ($this->miningOperations() as [$method, $url, $payload]) {
            $this->call($method, $url, $payload)->assertRedirect(route('login'));
        }
    }

    public function test_the_operations_outside_the_mining_version_answer_404_also_to_rrhh(): void
    {
        $jobRequest = JobRequest::factory()->for($this->organization)->submitted()->create();
        $inherited = Application::factory()->for($this->vacancy)->shortlisted()->create();
        $evaluation = Evaluation::factory()->forApplication($inherited)->assignedTo(User::factory()->evaluator($this->organization)->create())->create();
        $interview = Interview::factory()->forApplication($inherited)->assignedTo(User::factory()->evaluator($this->organization)->create())->create();

        $outside = [
            ['GET', route('job-requests.index')],
            ['GET', route('job-requests.create')],
            ['POST', route('job-requests.store')],
            ['GET', route('job-requests.show', $jobRequest)],
            ['POST', route('job-requests.validate', $jobRequest)],
            ['POST', route('job-requests.decide', $jobRequest)],
            ['POST', route('applications.shortlist', $inherited)],
            ['POST', route('applications.discard', $inherited)],
            ['POST', route('applications.stage', $inherited)],
            ['POST', route('applications.evaluations.store', $inherited)],
            ['POST', route('applications.interviews.store', $inherited)],
            ['GET', route('assessments.index')],
            ['GET', route('evaluations.show', $evaluation)],
            ['POST', route('evaluations.results.store', $evaluation)],
            ['GET', route('interviews.show', $interview)],
            ['POST', route('interviews.results.store', $interview)],
            ['GET', route('vacancies.comparison', $this->vacancy)],
            ['POST', route('vacancies.decision.store', $this->vacancy)],
            ['POST', route('vacancies.selection.store', $this->vacancy)],
            ['POST', route('vacancies.close', $this->vacancy)],
            ['GET', route('vacancies.operational-risk', $this->vacancy)],
        ];

        foreach ($outside as [$method, $url]) {
            $this->actingAs($this->hr)->call($method, $url)->assertNotFound();
        }

        $this->assertSame(VacancyStatus::Published, $this->vacancy->fresh()->status);
        $this->assertSame(ApplicationStatus::Shortlisted, $inherited->fresh()->status);

        // Positive control: the 404 comes from the mining version, not from missing routes. The same code still runs in
        // the inherited mode used for its regression.
        config(['castor.flujo_minero' => false]);
        $this->actingAs($this->hr)->get(route('job-requests.index'))->assertOk();
        $this->actingAs($this->hr)->get(route('vacancies.comparison', $this->vacancy))->assertOk();
    }

    public function test_rrhh_runs_the_mining_operations_of_its_organization(): void
    {
        foreach ($this->miningOperations() as [$method, $url, $payload]) {
            $status = $this->actingAs($this->hr)->call($method, $url, $payload)->getStatusCode();
            $this->assertContains($status, [200, 302], "{$method} {$url} respondió {$status}");
        }

        $this->assertSame(VacancyStatus::ReceptionClosed, $this->vacancy->fresh()->status);
        $this->assertSame(ApplicationStatus::Preselected, $this->application->fresh()->status);
    }
}
