<?php

namespace Tests\Feature\Administration;

use App\Enums\UserRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Fase 2A (R-09, R-10): ningún dato enviado por el cliente concede un rol, una organización o un estado que la
 * regla no permita, y una coincidencia de correo nunca convierte una cuenta existente en administrativa.
 */
class PrivilegeEscalationTest extends TestCase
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

    /**
     * @return array<string, array{string}>
     */
    public static function rolesTheAdministratorCannotAssign(): array
    {
        return [
            'postulante' => [UserRole::Candidate->value],
            'solicitante (heredado)' => [UserRole::Requester->value],
            'aprobador (heredado)' => [UserRole::Approver->value],
            'evaluador (heredado)' => [UserRole::Evaluator->value],
            'inexistente' => ['superadministrador'],
            'vacío' => [''],
        ];
    }

    #[DataProvider('rolesTheAdministratorCannotAssign')]
    public function test_accounts_can_only_be_created_with_the_internal_roles_of_el_castor(string $role): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), [
                'name' => 'Cuenta Indebida (ficticia)',
                'email' => 'indebida@castor.test',
                'role' => $role,
                'password' => 'Temporal-2026',
                'password_confirmation' => 'Temporal-2026',
            ])
            ->assertSessionHasErrors('role');

        $this->assertTrue(User::query()->where('email', 'indebida@castor.test')->doesntExist());
    }

    public function test_status_and_privileged_columns_sent_by_the_client_are_ignored(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), [
                'name' => 'Cuenta Nueva (ficticia)',
                'email' => 'nueva@castor.test',
                'role' => UserRole::HumanResources->value,
                'password' => 'Temporal-2026',
                'password_confirmation' => 'Temporal-2026',
                'deactivated_at' => now()->toIso8601String(),
                'email_verified_at' => now()->toIso8601String(),
                'two_factor_confirmed_at' => now()->toIso8601String(),
                'id' => 999999,
            ])
            ->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'nueva@castor.test')->sole();
        $this->assertTrue($user->isActive());
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertNotSame(999999, $user->id);
    }

    public function test_the_role_of_a_legacy_account_is_not_changed_in_this_increment(): void
    {
        $evaluator = User::factory()->evaluator($this->organization)->create();

        foreach ([UserRole::HumanResources, UserRole::Administrator] as $role) {
            $this->actingAs($this->admin)
                ->put(route('admin.users.update', $evaluator), ['name' => $evaluator->name, 'email' => $evaluator->email, 'role' => $role->value])
                ->assertSessionHasErrors('role');
        }

        $this->assertSame(UserRole::Evaluator, $evaluator->fresh()->role);
    }

    public function test_an_internal_account_cannot_be_turned_into_a_candidate_or_a_legacy_role(): void
    {
        $hr = User::factory()->hr($this->organization)->create();

        foreach ([UserRole::Candidate, UserRole::Approver, UserRole::Requester, UserRole::Evaluator] as $role) {
            $this->actingAs($this->admin)
                ->put(route('admin.users.update', $hr), ['name' => $hr->name, 'email' => $hr->email, 'role' => $role->value])
                ->assertSessionHasErrors('role');
        }

        $this->assertSame(UserRole::HumanResources, $hr->fresh()->role);
        $this->assertSame($this->organization->id, $hr->fresh()->organization_id);
    }

    public function test_an_existing_email_is_rejected_and_its_account_is_never_promoted(): void
    {
        $candidate = User::factory()->candidate()->create(['email' => 'coincide@correo.test']);
        $foreignHr = User::factory()->hr(Organization::factory()->create())->create(['email' => 'otra.org@castor.test']);

        foreach (['coincide@correo.test', 'COINCIDE@correo.test', 'otra.org@castor.test'] as $email) {
            $this->actingAs($this->admin)
                ->post(route('admin.users.store'), [
                    'name' => 'Intento de Promoción',
                    'email' => $email,
                    'role' => UserRole::Administrator->value,
                    'password' => 'Temporal-2026',
                    'password_confirmation' => 'Temporal-2026',
                ])
                ->assertSessionHasErrors('email');
        }

        $this->assertSame(UserRole::Candidate, $candidate->fresh()->role);
        $this->assertNull($candidate->fresh()->organization_id);
        $this->assertSame(UserRole::HumanResources, $foreignHr->fresh()->role);
        $this->assertSame(2, User::query()->where('role', '!=', UserRole::Administrator->value)->count());
    }

    public function test_an_email_change_cannot_take_over_another_account(): void
    {
        $hr = User::factory()->hr($this->organization)->create();
        $other = User::factory()->hr($this->organization)->create(['email' => 'ocupado@castor.test']);

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $hr), ['name' => $hr->name, 'email' => 'OCUPADO@castor.test', 'role' => UserRole::HumanResources->value])
            ->assertSessionHasErrors('email');

        $this->assertNotSame('ocupado@castor.test', $hr->fresh()->email);
        $this->assertSame('ocupado@castor.test', $other->fresh()->email);
    }

    public function test_staff_cannot_raise_their_role_or_change_organization_through_their_profile(): void
    {
        $hr = User::factory()->hr($this->organization)->create();
        $other = Organization::factory()->create();

        $this->actingAs($hr)
            ->patch(route('profile.update'), [
                'name' => $hr->name,
                'email' => $hr->email,
                'role' => UserRole::Administrator->value,
                'organization_id' => $other->id,
                'deactivated_at' => null,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(UserRole::HumanResources, $hr->fresh()->role);
        $this->assertSame($this->organization->id, $hr->fresh()->organization_id);
    }

    public function test_human_resources_cannot_promote_themselves_through_the_administration_routes(): void
    {
        $hr = User::factory()->hr($this->organization)->create();

        $this->actingAs($hr)
            ->put(route('admin.users.update', $hr), ['name' => $hr->name, 'email' => $hr->email, 'role' => UserRole::Administrator->value])
            ->assertForbidden();

        $this->assertSame(UserRole::HumanResources, $hr->fresh()->role);
    }

    public function test_public_registration_only_creates_candidates_even_if_an_administrator_role_is_sent(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Registro Público (ficticio)',
            'email' => 'publico@correo.test',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => UserRole::Administrator->value,
            'organization_id' => $this->organization->id,
        ])->assertRedirect();

        $user = User::query()->where('email', 'publico@correo.test')->sole();
        $this->assertSame(UserRole::Candidate, $user->role);
        $this->assertNull($user->organization_id);
    }
}
