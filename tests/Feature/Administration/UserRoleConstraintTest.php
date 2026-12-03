<?php

namespace Tests\Feature\Administration;

use App\Enums\UserRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Fase 2A: la base de datos acepta el rol administrador solo dentro de una organización, sigue rechazando roles
 * desconocidos, y la migración no se revierte en silencio si hay administradores o cuentas desactivadas.
 */
class UserRoleConstraintTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_11_29_000001_add_administrator_role_and_account_deactivation.php';

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function insertUser(array $attributes): void
    {
        // Savepoint: the failed statement must not abort the test transaction.
        DB::transaction(fn () => DB::table('users')->insert(array_merge([
            'name' => 'Fila Directa (ficticia)',
            'email' => uniqid('fila.', true).'@castor.test',
            'password' => 'no-se-usa',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes)));
    }

    private function assertRejectedBy(string $constraint, array $attributes): void
    {
        try {
            $this->insertUser($attributes);
            $this->fail("La fila debía violar {$constraint}.");
        } catch (QueryException $exception) {
            $this->assertStringContainsString($constraint, $exception->getMessage());
        }
    }

    public function test_the_administrator_role_is_accepted_only_inside_an_organization(): void
    {
        $organization = Organization::factory()->create();

        $this->insertUser(['role' => UserRole::Administrator->value, 'organization_id' => $organization->id]);
        $this->assertRejectedBy('users_role_organization', ['role' => UserRole::Administrator->value, 'organization_id' => null]);
    }

    public function test_unknown_roles_are_still_rejected(): void
    {
        $organization = Organization::factory()->create();

        $this->assertRejectedBy('users_role_valid', ['role' => 'superadministrador', 'organization_id' => $organization->id]);
    }

    public function test_the_enum_and_the_database_constraint_list_the_same_roles(): void
    {
        $definition = DB::scalar("SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname = 'users_role_valid'");

        preg_match_all("/'([a-z_]+)'::/", $definition, $matches);

        $this->assertEqualsCanonicalizing(UserRole::values(), $matches[1]);
    }

    public function test_the_migration_refuses_to_roll_back_while_administrators_or_deactivated_accounts_exist(): void
    {
        $migration = require database_path('migrations/'.self::MIGRATION);
        $organization = Organization::factory()->create();

        foreach ([
            fn () => User::factory()->administrator($organization)->create(),
            fn () => User::factory()->hr($organization)->deactivated()->create(),
        ] as $makeBlockingRow) {
            $row = $makeBlockingRow();

            try {
                $migration->down();
                $this->fail('La migración no debe revertirse con administradores o cuentas desactivadas.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('No se revierte', $exception->getMessage());
            }

            $row->delete();
        }

        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('users', 'deactivated_at'));
    }
}
