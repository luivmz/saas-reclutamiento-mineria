<?php

namespace Tests\Feature\Administration;

use App\Enums\UserRole;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\JobRequest;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Fase 2A (R-09, R-10): nadie más que el administrador llega a la administración, ni por el menú ni por URL directa
 * o petición manual; y el administrador no recibe por ello acceso a las funciones de reclutamiento.
 */
class UserAdministrationAccessTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $target;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->target = User::factory()->hr($this->organization)->create(['name' => 'Cuenta Objetivo (ficticia)']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonAdministratorRoles(): array
    {
        return [
            'RR. HH.' => ['hr'],
            'solicitante (heredado)' => ['requester'],
            'aprobador (heredado)' => ['approver'],
            'evaluador (heredado)' => ['evaluator'],
            'postulante' => ['candidate'],
        ];
    }

    /**
     * Every administration route, with a payload that would succeed for an administrator.
     *
     * @return list<array{string, string, array<string, mixed>}>
     */
    private function administrationRoutes(): array
    {
        $deactivated = User::factory()->hr($this->organization)->deactivated()->create();

        return [
            ['GET', route('admin.users.index'), []],
            ['GET', route('admin.users.create'), []],
            ['POST', route('admin.users.store'), [
                'name' => 'Intruso (ficticio)',
                'email' => 'intruso@castor.test',
                'role' => UserRole::Administrator->value,
                'password' => 'Temporal-2026',
                'password_confirmation' => 'Temporal-2026',
            ]],
            ['GET', route('admin.users.edit', $this->target), []],
            ['PUT', route('admin.users.update', $this->target), ['name' => 'Cambiado', 'email' => $this->target->email, 'role' => UserRole::Administrator->value]],
            ['POST', route('admin.users.deactivate', $this->target), []],
            ['POST', route('admin.users.reactivate', $deactivated), []],
        ];
    }

    private function actor(string $state): User
    {
        return $state === 'candidate'
            ? User::factory()->candidate()->create()
            : User::factory()->{$state}($this->organization)->create();
    }

    #[DataProvider('nonAdministratorRoles')]
    public function test_other_roles_are_forbidden_on_every_administration_route(string $state): void
    {
        $actor = $this->actor($state);
        $usersBefore = User::query()->count() + 1; // + the deactivated account created by administrationRoutes()

        foreach ($this->administrationRoutes() as [$method, $url, $payload]) {
            $this->actingAs($actor)->call($method, $url, $payload)->assertForbidden();
        }

        $this->target->refresh();
        $this->assertSame('Cuenta Objetivo (ficticia)', $this->target->name);
        $this->assertSame(UserRole::HumanResources, $this->target->role);
        $this->assertTrue($this->target->isActive());
        $this->assertSame($usersBefore, User::query()->count());
        $this->assertSame(UserRole::from($actor->role->value), $actor->fresh()->role);
        $this->assertTrue(AuditLog::query()->doesntExist());
    }

    #[DataProvider('nonAdministratorRoles')]
    public function test_manual_json_requests_of_other_roles_are_forbidden_too(string $state): void
    {
        $actor = $this->actor($state);

        $this->actingAs($actor)->getJson(route('admin.users.index'))->assertForbidden();
        $this->actingAs($actor)->postJson(route('admin.users.deactivate', $this->target))->assertForbidden();

        $this->assertTrue($this->target->fresh()->isActive());
    }

    public function test_guests_are_sent_to_the_login(): void
    {
        foreach ($this->administrationRoutes() as [$method, $url, $payload]) {
            $this->call($method, $url, $payload)->assertRedirect(route('login'));
        }
    }

    public function test_the_administrator_is_denied_the_recruitment_functions(): void
    {
        $admin = User::factory()->administrator($this->organization)->create();
        $jobRequest = JobRequest::factory()->for($this->organization)->submitted()->create();
        $vacancy = Vacancy::factory()->for($this->organization)->configured()->published()->create();
        $application = Application::factory()->for($vacancy)->shortlisted()->create();

        $denied = [
            ['GET', route('job-requests.index')],
            ['GET', route('job-requests.create')],
            ['GET', route('job-requests.show', $jobRequest)],
            ['POST', route('job-requests.validate', $jobRequest)],
            ['GET', route('vacancies.index')],
            ['GET', route('vacancies.create')],
            ['GET', route('vacancies.show', $vacancy)],
            ['GET', route('vacancies.applications.index', $vacancy)],
            ['GET', route('vacancies.comparison', $vacancy)],
            ['GET', route('vacancies.operational-risk', $vacancy)],
            ['GET', route('applications.show', $application)],
            ['POST', route('applications.discard', $application)],
            ['GET', route('assessments.index')],
            ['GET', route('audit.index')],
            ['GET', route('reports.index')],
            ['GET', route('candidate.profile.edit')],
            ['GET', route('candidate.applications.index')],
            ['POST', route('jobs.apply', $vacancy)],
        ];

        foreach ($denied as [$method, $url]) {
            $status = $this->actingAs($admin)->call($method, $url)->getStatusCode();

            $this->assertContains($status, [403, 404], "{$method} {$url} respondió {$status}");
        }

        $this->assertSame($application->status, $application->fresh()->status);
        $this->assertSame($jobRequest->status, $jobRequest->fresh()->status);
        $this->assertSame(0, $vacancy->applications()->where('candidate_id', $admin->id)->count());
    }
}
