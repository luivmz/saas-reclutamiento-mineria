<?php

namespace Tests\Feature\Administration;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use App\Services\Users\UserAdministrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Fase 2A (R-09): operaciones permitidas al administrador de una organización sobre sus usuarios internos.
 */
class UserAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Temporal-2026';

    private Organization $organization;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->admin = User::factory()->administrator($this->organization)->create(['name' => 'Ana Administradora (ficticia)']);
    }

    /**
     * @return array<string, string>
     */
    private function newAccount(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Rosa Rojas (ficticia)',
            'email' => 'rosa.rojas@castor.test',
            'role' => UserRole::HumanResources->value,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ], $overrides);
    }

    public function test_the_administrator_lists_only_the_internal_users_of_the_organization(): void
    {
        $hr = User::factory()->hr($this->organization)->create();
        $evaluator = User::factory()->evaluator($this->organization)->create();
        User::factory()->candidate()->create();
        User::factory()->hr(Organization::factory()->create())->create();

        $this->actingAs($this->admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/users/index')
                ->has('users.data', 3)
                ->where('users.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all()
                    === collect([$this->admin->id, $hr->id, $evaluator->id])->sort()->values()->all())
                ->where('users.data', fn ($rows) => collect($rows)->firstWhere('id', $evaluator->id)['legacy_role'] === true)
                ->where('users.data', fn ($rows) => collect($rows)->firstWhere('id', $hr->id)['legacy_role'] === false)
                ->where('users.data', fn ($rows) => collect($rows)->firstWhere('id', $this->admin->id)['is_self'] === true));
    }

    public function test_the_listing_filters_by_account_status_and_reports_an_empty_result(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.users.index', ['estado' => 'desactivada']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('users.data', 0)
                ->where('filters.estado', 'desactivada'));

        $deactivated = User::factory()->hr($this->organization)->deactivated()->create();

        $this->actingAs($this->admin)
            ->get(route('admin.users.index', ['estado' => 'desactivada']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.id', $deactivated->id)
                ->where('users.data.0.status.value', 'desactivada'));

        $this->actingAs($this->admin)
            ->get(route('admin.users.index', ['estado' => 'activa']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.id', $this->admin->id));
    }

    public function test_the_creation_form_offers_only_the_internal_roles_of_el_castor(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.users.create'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/users/create')
                ->where('roles', fn ($roles) => collect($roles)->pluck('value')->sort()->values()->all()
                    === [UserRole::Administrator->value, UserRole::HumanResources->value]));
    }

    public function test_the_administrator_creates_a_human_resources_account_in_their_organization(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->newAccount(['email' => 'Rosa.Rojas@Castor.test']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.users.index'));

        $user = User::query()->where('email', 'rosa.rojas@castor.test')->sole();

        $this->assertSame(UserRole::HumanResources, $user->role);
        $this->assertSame($this->organization->id, $user->organization_id);
        $this->assertTrue($user->isActive());
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertNotSame(self::PASSWORD, $user->getRawOriginal('password'));
    }

    public function test_the_new_account_signs_in_with_its_initial_password_and_gets_its_role(): void
    {
        $this->actingAs($this->admin)->post(route('admin.users.store'), $this->newAccount());
        $this->post(route('logout'));

        $this->post(route('login.store'), ['email' => 'rosa.rojas@castor.test', 'password' => self::PASSWORD])
            ->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs(User::query()->where('email', 'rosa.rojas@castor.test')->sole());
        $this->get(route('vacancies.index'))->assertOk();
    }

    public function test_the_administrator_creates_another_administrator(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->newAccount(['email' => 'segundo.admin@castor.test', 'role' => UserRole::Administrator->value]))
            ->assertSessionHasNoErrors();

        $second = User::query()->where('email', 'segundo.admin@castor.test')->sole();
        $this->assertSame(UserRole::Administrator, $second->role);
        $this->assertSame($this->organization->id, $second->organization_id);
    }

    public function test_creation_reports_each_invalid_field(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), [])
            ->assertSessionHasErrors(['name', 'email', 'role', 'password']);

        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->newAccount(['email' => 'no-es-un-correo', 'password_confirmation' => 'otra-clave']))
            ->assertSessionHasErrors(['email', 'password']);

        $this->assertSame(1, User::query()->count());
    }

    public function test_the_administrator_edits_name_and_email(): void
    {
        $hr = User::factory()->hr($this->organization)->create();

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $hr), ['name' => 'Nombre Corregido (ficticio)', 'email' => 'Corregido@Castor.test', 'role' => UserRole::HumanResources->value])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.users.edit', $hr));

        $hr->refresh();
        $this->assertSame('Nombre Corregido (ficticio)', $hr->name);
        $this->assertSame('corregido@castor.test', $hr->email);
        $this->assertNull($hr->email_verified_at);
        $this->assertSame(UserRole::HumanResources, $hr->role);
    }

    public function test_the_administrator_changes_roles_between_administrator_and_human_resources(): void
    {
        $hr = User::factory()->hr($this->organization)->create();

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $hr), ['name' => $hr->name, 'email' => $hr->email, 'role' => UserRole::Administrator->value])
            ->assertSessionHasNoErrors();
        $this->assertSame(UserRole::Administrator, $hr->fresh()->role);

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $hr), ['name' => $hr->name, 'email' => $hr->email, 'role' => UserRole::HumanResources->value])
            ->assertSessionHasNoErrors();
        $this->assertSame(UserRole::HumanResources, $hr->fresh()->role);
    }

    public function test_the_administrator_deactivates_and_reactivates_an_account(): void
    {
        $hr = User::factory()->hr($this->organization)->create();

        $this->actingAs($this->admin)
            ->post(route('admin.users.deactivate', $hr))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.users.edit', $hr));
        $this->assertFalse($hr->fresh()->isActive());
        $this->assertNotNull($hr->fresh()->deactivated_at);

        $this->actingAs($this->admin)
            ->post(route('admin.users.reactivate', $hr))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.users.edit', $hr));
        $this->assertTrue($hr->fresh()->isActive());
    }

    public function test_legacy_accounts_can_be_edited_and_deactivated_without_changing_their_role(): void
    {
        $evaluator = User::factory()->evaluator($this->organization)->create();

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $evaluator), ['name' => 'Evaluador Renombrado (ficticio)', 'email' => $evaluator->email])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.users.deactivate', $evaluator))->assertSessionHasNoErrors();

        $evaluator->refresh();
        $this->assertSame('Evaluador Renombrado (ficticio)', $evaluator->name);
        $this->assertSame(UserRole::Evaluator, $evaluator->role);
        $this->assertFalse($evaluator->isActive());
    }

    public function test_repeating_a_state_change_is_rejected_with_a_clear_message(): void
    {
        $hr = User::factory()->hr($this->organization)->create();

        $this->actingAs($this->admin)
            ->post(route('admin.users.reactivate', $hr))
            ->assertSessionHasErrors(['account' => 'La cuenta ya está activa.']);

        $this->actingAs($this->admin)->post(route('admin.users.deactivate', $hr));
        $this->actingAs($this->admin)
            ->post(route('admin.users.deactivate', $hr))
            ->assertSessionHasErrors(['account' => 'La cuenta ya está desactivada.']);
    }

    public function test_the_edit_page_shows_the_account_its_permissions_and_its_administration_history(): void
    {
        $hr = User::factory()->hr($this->organization)->create();
        $this->actingAs($this->admin)->put(route('admin.users.update', $hr), ['name' => 'Otro Nombre (ficticio)', 'email' => $hr->email, 'role' => UserRole::Administrator->value]);
        $this->actingAs($this->admin)->post(route('admin.users.deactivate', $hr));

        $this->actingAs($this->admin)
            ->get(route('admin.users.edit', $hr))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/users/edit')
                ->where('user.id', $hr->id)
                ->where('user.role.value', UserRole::Administrator->value)
                ->where('user.status.value', 'desactivada')
                ->where('can.changeRole', true)
                ->where('can.deactivate', false)
                ->where('can.reactivate', true)
                ->has('history', 3)
                ->where('history.0.action.value', AuditAction::UserDeactivated->value)
                ->where('history.1.action.value', AuditAction::UserRoleChanged->value)
                ->where('history.2.action.value', AuditAction::UserUpdated->value)
                ->where('history.0.actor', $this->admin->name));
    }

    public function test_the_administrator_cannot_deactivate_or_demote_themselves_from_the_interface(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.users.edit', $this->admin))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('user.is_self', true)
                ->where('can.deactivate', false)
                ->where('can.changeRole', false));
    }

    public function test_a_repeated_submission_creates_a_single_account(): void
    {
        $this->actingAs($this->admin)->post(route('admin.users.store'), $this->newAccount())->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.users.store'), $this->newAccount())->assertSessionHasErrors('email');

        $this->assertSame(1, User::query()->where('email', 'rosa.rojas@castor.test')->count());
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::UserCreated)->count());
    }

    public function test_a_duplicate_that_slips_past_the_form_validation_is_reported_on_the_email(): void
    {
        // Two submissions validated at the same time: the second reaches the service when the email is already taken.
        $existing = User::factory()->hr($this->organization)->create(['email' => 'carrera@castor.test', 'name' => 'Cuenta Previa (ficticia)']);
        $hr = User::factory()->hr($this->organization)->create();
        $users = $this->app->make(UserAdministrationService::class);

        foreach ([
            fn () => $users->create($this->admin, ['name' => 'Segunda (ficticia)', 'email' => 'carrera@castor.test', 'role' => UserRole::Administrator->value, 'password' => self::PASSWORD]),
            fn () => $users->update($this->admin, $hr, ['name' => $hr->name, 'email' => 'carrera@castor.test', 'role' => UserRole::HumanResources->value]),
        ] as $operation) {
            try {
                $operation();
                $this->fail('El correo repetido debía rechazarse.');
            } catch (BusinessRuleException $exception) {
                $this->assertSame('email', $exception->errorKey());
            }
        }

        $this->assertSame('Cuenta Previa (ficticia)', $existing->fresh()->name);
        $this->assertSame(UserRole::HumanResources, $existing->fresh()->role);
        $this->assertNotSame('carrera@castor.test', $hr->fresh()->email);
        $this->assertSame(1, User::query()->where('email', 'carrera@castor.test')->count());
        $this->assertTrue(AuditLog::query()->doesntExist());
    }

    public function test_the_pages_never_expose_password_hashes_or_secrets(): void
    {
        $hr = User::factory()->hr($this->organization)->withTwoFactor()->create();

        foreach ([route('admin.users.index'), route('admin.users.edit', $hr), route('admin.users.create')] as $url) {
            $content = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString('$2y$', $content, $url);
            $this->assertStringNotContainsString('"password":', $content, $url);
            $this->assertStringNotContainsString('two_factor_secret', $content, $url);
            $this->assertStringNotContainsString('remember_token', $content, $url);
        }

        $this->assertTrue(AuditLog::query()->doesntExist());
    }
}
