<?php

namespace Tests\Feature\Administration;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Application;
use App\Models\Evaluation;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vacancy;
use App\Services\Users\UserAdministrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia;
use Laravel\Fortify\Features;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Tests\TestCase;

/**
 * Fase 2A: una cuenta desactivada pierde el acceso por todas las vías (contraseña, segundo factor, clave de acceso,
 * sesión abierta y «recordarme») y deja de recibir trabajo nuevo.
 */
class AccountDeactivationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $admin;

    private UserAdministrationService $users;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->admin = User::factory()->administrator($this->organization)->create();
        $this->users = $this->app->make(UserAdministrationService::class);
    }

    public function test_a_deactivated_account_cannot_sign_in_with_its_correct_password(): void
    {
        $hr = User::factory()->hr($this->organization)->deactivated()->create();

        $this->post(route('login.store'), ['email' => $hr->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => EnsureAccountIsActive::MESSAGE]);

        $this->assertGuest();
    }

    public function test_a_wrong_password_on_a_deactivated_account_gets_the_generic_message(): void
    {
        $hr = User::factory()->hr($this->organization)->deactivated()->create();

        $this->post(route('login.store'), ['email' => $hr->email, 'password' => 'incorrecta'])
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);

        $this->assertGuest();
    }

    public function test_an_open_session_ends_on_the_next_request_after_deactivation(): void
    {
        $hr = User::factory()->hr($this->organization)->create();
        $this->actingAs($hr)->get(route('dashboard'))->assertOk();

        $this->users->deactivate($this->admin, $hr);
        // Each real request reloads the user from the session identifier; the test reloads it the same way.
        $hr->refresh();

        $this->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', EnsureAccountIsActive::MESSAGE);
        $this->assertGuest();
    }

    public function test_a_deactivated_session_gets_401_on_json_requests(): void
    {
        $hr = User::factory()->hr($this->organization)->deactivated()->create();

        $this->actingAs($hr)->getJson(route('dashboard'))->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_deactivation_invalidates_remember_me_tokens(): void
    {
        $hr = User::factory()->hr($this->organization)->create(['remember_token' => 'token-anterior']);

        $this->users->deactivate($this->admin, $hr);

        $this->assertNotSame('token-anterior', $hr->fresh()->getRememberToken());
    }

    public function test_a_two_factor_account_is_rejected_before_the_challenge(): void
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        $hr = User::factory()->hr($this->organization)->withTwoFactor()->deactivated()->create();

        $this->post(route('login.store'), ['email' => $hr->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => EnsureAccountIsActive::MESSAGE])
            ->assertSessionMissing('login.id');

        $this->assertGuest();
    }

    public function test_passkey_sign_in_is_refused_for_a_deactivated_account(): void
    {
        $active = User::factory()->hr($this->organization)->create();
        $deactivated = User::factory()->hr($this->organization)->deactivated()->create();

        $this->assertTrue(Passkeys::allowsLogin(Request::create('/'), (new Passkey)->setRelation('user', $active)));
        $this->assertFalse(Passkeys::allowsLogin(Request::create('/'), (new Passkey)->setRelation('user', $deactivated)));
    }

    public function test_a_reactivated_account_signs_in_again(): void
    {
        $hr = User::factory()->hr($this->organization)->deactivated()->create();

        $this->users->reactivate($this->admin, $hr);

        $this->post(route('login.store'), ['email' => $hr->email, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($hr);
    }

    public function test_a_deactivated_evaluator_is_neither_offered_nor_accepted_for_new_assessments(): void
    {
        $hr = User::factory()->hr($this->organization)->create();
        $active = User::factory()->evaluator($this->organization)->create(['name' => 'Evaluador Activo (ficticio)']);
        $deactivated = User::factory()->evaluator($this->organization)->deactivated()->create(['name' => 'Evaluador Desactivado (ficticio)']);
        $vacancy = Vacancy::factory()->for($this->organization)->configured()->published()->create();
        $application = Application::factory()->for($vacancy)->shortlisted()->create();

        $this->actingAs($hr)
            ->get(route('applications.show', $application))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('scheduling.evaluators', 1)
                ->where('scheduling.evaluators.0.value', (string) $active->id));

        $this->actingAs($hr)
            ->post(route('applications.evaluations.store', $application), [
                'evaluator_id' => $deactivated->id,
                'type' => 'conocimientos',
                'modality' => 'presencial',
                'location' => 'Aula 204 - Sede central (demo)',
                'scheduled_at' => now()->addDays(3)->setTime(9, 0)->format('Y-m-d H:i'),
                'duration_minutes' => 60,
            ])
            ->assertSessionHasErrors('evaluator_id');

        $this->assertSame(0, Evaluation::query()->count());
    }
}
