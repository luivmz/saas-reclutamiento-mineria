<?php

namespace Tests\Feature\Administration;

use App\Enums\UserRole;
use App\Exceptions\BusinessRuleException;
use App\Models\Organization;
use App\Models\User;
use App\Services\Users\UserAdministrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fase 2A: una organización con administración nunca se queda sin un administrador activo, ni por un error propio,
 * ni por dos administradores que actúan a la vez, ni al eliminar la propia cuenta desde el perfil.
 */
class LastAdministratorTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->admin = User::factory()->administrator($this->organization)->create();
    }

    private function activeAdministrators(): int
    {
        return User::query()
            ->where('organization_id', $this->organization->id)
            ->where('role', UserRole::Administrator->value)
            ->whereNull('deactivated_at')
            ->count();
    }

    public function test_an_administrator_cannot_deactivate_their_own_account(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.deactivate', $this->admin))
            ->assertSessionHasErrors(['account' => 'No puede desactivar su propia cuenta. Pida a otro administrador que lo haga.']);

        $this->assertTrue($this->admin->fresh()->isActive());
    }

    public function test_an_administrator_cannot_remove_their_own_administrator_role(): void
    {
        User::factory()->administrator($this->organization)->create();

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $this->admin), ['name' => $this->admin->name, 'email' => $this->admin->email, 'role' => UserRole::HumanResources->value])
            ->assertSessionHasErrors(['role' => 'No puede quitarse su propio rol de administrador. Pida a otro administrador que lo haga.']);

        $this->assertSame(UserRole::Administrator, $this->admin->fresh()->role);
    }

    public function test_another_administrator_can_be_demoted_or_deactivated_while_one_remains_active(): void
    {
        $second = User::factory()->administrator($this->organization)->create();
        $third = User::factory()->administrator($this->organization)->create();

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $second), ['name' => $second->name, 'email' => $second->email, 'role' => UserRole::HumanResources->value])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.users.deactivate', $third))->assertSessionHasNoErrors();

        $this->assertSame(UserRole::HumanResources, $second->fresh()->role);
        $this->assertFalse($third->fresh()->isActive());
        $this->assertSame(1, $this->activeAdministrators());
    }

    public function test_a_request_already_in_flight_from_an_administrator_who_was_just_deactivated_is_refused(): void
    {
        $users = $this->app->make(UserAdministrationService::class);
        $second = User::factory()->administrator($this->organization)->create();

        // Both administrators act at the same time: the second one's change commits first. The first one's request
        // had already passed the session check, so it reaches the service with a stale (still active) actor.
        $users->deactivate($second, $this->admin);

        try {
            $users->deactivate($this->admin, $second);
            $this->fail('Un administrador recién desactivado no debe poder desactivar al último activo.');
        } catch (BusinessRuleException $exception) {
            $this->assertSame('Su cuenta ya no puede administrar usuarios.', $exception->getMessage());
        }

        $this->assertTrue($second->fresh()->isActive());
        $this->assertSame(1, $this->activeAdministrators());
    }

    public function test_the_last_active_administrator_cannot_delete_their_own_account_from_the_profile(): void
    {
        User::factory()->administrator($this->organization)->deactivated()->create();

        $this->actingAs($this->admin)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasErrors(['account' => 'La organización debe conservar al menos un administrador activo.']);

        $this->assertNotNull($this->admin->fresh());
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_an_administrator_can_delete_their_account_when_another_one_remains_active(): void
    {
        User::factory()->administrator($this->organization)->create();

        $this->actingAs($this->admin)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertNull($this->admin->fresh());
        $this->assertSame(1, $this->activeAdministrators());
    }

    public function test_organizations_without_administrators_keep_working_as_before(): void
    {
        $legacy = Organization::factory()->create();
        $hr = User::factory()->hr($legacy)->create();

        $this->actingAs($hr)->get(route('dashboard'))->assertOk();
        $this->actingAs($hr)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();

        $this->assertNull($hr->fresh());
    }
}
