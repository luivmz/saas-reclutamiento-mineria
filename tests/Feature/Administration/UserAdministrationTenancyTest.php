<?php

namespace Tests\Feature\Administration;

use App\Enums\UserRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Fase 2A (R-10, aislamiento multiempresa): el administrador lo es de una organización, no de la plataforma.
 * Un usuario de otra organización responde 404, como el resto de recursos ajenos (CrossTenantAccessTest).
 */
class UserAdministrationTenancyTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organization::factory()->create(['name' => 'Organización A (ficticia)']);
        $this->orgB = Organization::factory()->create(['name' => 'Organización B (ficticia)']);
        $this->adminB = User::factory()->administrator($this->orgB)->create();
    }

    public function test_an_administrator_cannot_view_or_manage_a_user_of_another_organization(): void
    {
        $hrA = User::factory()->hr($this->orgA)->create(['name' => 'RR. HH. de A (ficticia)']);
        $adminA = User::factory()->administrator($this->orgA)->create();
        $deactivatedA = User::factory()->hr($this->orgA)->deactivated()->create();

        $this->actingAs($this->adminB)->get(route('admin.users.edit', $hrA))->assertNotFound();
        $this->actingAs($this->adminB)
            ->put(route('admin.users.update', $hrA), ['name' => 'Tomado por B', 'email' => $hrA->email, 'role' => UserRole::Administrator->value])
            ->assertNotFound();
        $this->actingAs($this->adminB)->post(route('admin.users.deactivate', $hrA))->assertNotFound();
        $this->actingAs($this->adminB)->post(route('admin.users.deactivate', $adminA))->assertNotFound();
        $this->actingAs($this->adminB)->post(route('admin.users.reactivate', $deactivatedA))->assertNotFound();

        $hrA->refresh();
        $this->assertSame('RR. HH. de A (ficticia)', $hrA->name);
        $this->assertSame(UserRole::HumanResources, $hrA->role);
        $this->assertSame($this->orgA->id, $hrA->organization_id);
        $this->assertTrue($hrA->isActive());
        $this->assertTrue($adminA->fresh()->isActive());
        $this->assertFalse($deactivatedA->fresh()->isActive());
    }

    public function test_candidate_accounts_are_not_internal_users_of_any_organization(): void
    {
        $candidate = User::factory()->candidate()->create();

        $this->actingAs($this->adminB)->get(route('admin.users.edit', $candidate))->assertNotFound();
        $this->actingAs($this->adminB)->post(route('admin.users.deactivate', $candidate))->assertNotFound();

        $this->assertTrue($candidate->fresh()->isActive());
    }

    public function test_the_listing_contains_only_the_users_of_the_administrators_organization(): void
    {
        User::factory()->hr($this->orgA)->count(3)->create();
        User::factory()->administrator($this->orgA)->create();
        User::factory()->candidate()->count(2)->create();
        $hrB = User::factory()->hr($this->orgB)->create();

        $this->actingAs($this->adminB)
            ->get(route('admin.users.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('users.data', 2)
                ->where('users.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all()
                    === collect([$this->adminB->id, $hrB->id])->sort()->values()->all()));
    }

    public function test_the_organization_sent_by_the_client_is_ignored_when_creating(): void
    {
        $this->actingAs($this->adminB)
            ->post(route('admin.users.store'), [
                'name' => 'Cuenta Nueva (ficticia)',
                'email' => 'nueva@castor.test',
                'role' => UserRole::Administrator->value,
                'password' => 'Temporal-2026',
                'password_confirmation' => 'Temporal-2026',
                'organization_id' => $this->orgA->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->orgB->id, User::query()->where('email', 'nueva@castor.test')->sole()->organization_id);
        $this->assertSame(0, User::query()->where('organization_id', $this->orgA->id)->count());
    }

    public function test_an_update_cannot_move_a_user_to_another_organization(): void
    {
        $hrB = User::factory()->hr($this->orgB)->create();

        $this->actingAs($this->adminB)
            ->put(route('admin.users.update', $hrB), [
                'name' => $hrB->name,
                'email' => $hrB->email,
                'role' => UserRole::HumanResources->value,
                'organization_id' => $this->orgA->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->orgB->id, $hrB->fresh()->organization_id);
    }
}
