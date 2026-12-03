<?php

namespace Tests\Feature\Administration;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Fase 2A (R-11 y auditoría de solo inserción): cada operación de administración queda registrada con su autor, su
 * organización y la cuenta afectada, sin contraseñas, hashes ni los valores personales que cambiaron.
 */
class UserAdministrationAuditTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Clave-Temporal-Unica-4821';

    private Organization $organization;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->admin = User::factory()->administrator($this->organization)->create();
    }

    private function createAccount(): User
    {
        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Persona Auditada (ficticia)',
            'email' => 'persona.auditada@castor.test',
            'role' => UserRole::HumanResources->value,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertSessionHasNoErrors();

        return User::query()->where('email', 'persona.auditada@castor.test')->sole();
    }

    public function test_every_administration_operation_is_audited_with_actor_organization_and_account(): void
    {
        $user = $this->createAccount();
        $this->actingAs($this->admin)->put(route('admin.users.update', $user), ['name' => 'Persona Renombrada (ficticia)', 'email' => $user->email, 'role' => UserRole::Administrator->value]);
        $this->actingAs($this->admin)->post(route('admin.users.deactivate', $user));
        $this->actingAs($this->admin)->post(route('admin.users.reactivate', $user));

        $logs = AuditLog::query()->withoutGlobalScopes()->orderBy('id')->get();

        $this->assertSame([
            AuditAction::UserCreated,
            AuditAction::UserUpdated,
            AuditAction::UserRoleChanged,
            AuditAction::UserDeactivated,
            AuditAction::UserReactivated,
        ], $logs->pluck('action')->all());

        foreach ($logs as $log) {
            $this->assertSame($this->organization->id, $log->organization_id);
            $this->assertSame($this->admin->id, $log->user_id);
            $this->assertSame('user', $log->auditable_type);
            $this->assertSame($user->id, $log->auditable_id);
        }

        // jsonb does not keep key order: compare content, not order.
        $this->assertEquals(['role' => 'rrhh', 'channel' => 'administracion'], $logs[0]->metadata);
        $this->assertSame(['fields' => ['name']], $logs[1]->metadata);
        $this->assertEquals(['from' => 'rrhh', 'to' => 'administrador'], $logs[2]->metadata);
    }

    public function test_audit_entries_never_contain_passwords_hashes_or_the_personal_values_that_changed(): void
    {
        $user = $this->createAccount();
        $this->actingAs($this->admin)->put(route('admin.users.update', $user), [
            'name' => 'Nombre Nuevo Privado',
            'email' => 'correo.nuevo.privado@castor.test',
            'role' => UserRole::HumanResources->value,
        ]);

        $stored = AuditLog::query()->withoutGlobalScopes()->get()->map->getAttributes()->toJson();

        foreach ([self::PASSWORD, '$2y$', 'password', 'Persona Auditada', 'persona.auditada@castor.test', 'Nombre Nuevo Privado', 'correo.nuevo.privado@castor.test'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $stored);
        }

        $this->assertSame(['fields' => ['name', 'email']], AuditLog::query()->where('action', AuditAction::UserUpdated)->sole()->metadata);
    }

    public function test_passwords_are_never_written_to_the_application_log(): void
    {
        $messages = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$messages): void {
            $messages[] = $event->message.' '.json_encode($event->context);
        });

        $this->createAccount();
        // Also the failing path: mismatched confirmation and an already used email.
        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Otra Persona',
            'email' => 'persona.auditada@castor.test',
            'role' => UserRole::HumanResources->value,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD.'-distinta',
        ])->assertSessionHasErrors(['email', 'password']);

        foreach ($messages as $message) {
            $this->assertStringNotContainsString(self::PASSWORD, $message);
            $this->assertStringNotContainsString('$2y$', $message);
        }
    }

    public function test_a_failed_validation_does_not_flash_the_password_back_to_the_form(): void
    {
        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => '',
            'email' => 'valido@castor.test',
            'role' => UserRole::HumanResources->value,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertSessionHasErrors('name');

        $this->assertSame('valido@castor.test', session()->getOldInput('email'));
        $this->assertNull(session()->getOldInput('password'));
        $this->assertNull(session()->getOldInput('password_confirmation'));
    }

    public function test_the_audit_trail_stays_append_only_for_the_new_actions(): void
    {
        $this->createAccount();
        $log = AuditLog::query()->where('action', AuditAction::UserCreated)->sole();

        $this->expectException(\LogicException::class);
        $log->update(['metadata' => ['role' => 'administrador']]);
    }
}
