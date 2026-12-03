<?php

namespace Tests\Concerns;

use Illuminate\Database\Connection;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Tests\Support\IsolatedTestDatabase;

/**
 * Para las pruebas de concurrencia que trabajan con procesos reales sobre la base de pruebas aislada.
 *
 * verifyIsolatedTestDatabase() debe ejecutarse antes de cualquier operación destructiva (migrate:fresh, datos
 * confirmados, terminación de backends). tearDown() solo debe limpiar si isolatedDatabaseVerified() es true: PHPUnit
 * ejecuta tearDown() aunque setUp() haya fallado.
 */
trait UsesIsolatedTestDatabase
{
    private bool $isolatedDatabaseVerified = false;

    /**
     * @return array{database: string, server: string, server_started: string, isolation: string}
     */
    abstract private function serverOf(Connection $connection): array;

    /**
     * Comprueba la configuración antes de conectar y el servidor efectivo después.
     *
     * @return array{database: string, server: string, server_started: string, isolation: string}
     */
    protected function verifyIsolatedTestDatabase(): array
    {
        $this->isolatedDatabaseVerified = false;
        $connection = DB::connection();
        $declared = Env::get('DB_DATABASE');
        $e2e = config('e2e.database');

        $this->assertSame([], IsolatedTestDatabase::configurationProblems(
            app()->environment(),
            $connection->getDatabaseName(),
            is_string($declared) ? $declared : null,
            is_string($e2e) ? $e2e : null,
        ), 'ENTORNO: la configuración no apunta a la base de pruebas aislada.');

        $server = $this->serverOf($connection);

        $this->assertSame([], IsolatedTestDatabase::connectionProblems(
            $server['database'],
            IsolatedTestDatabase::fingerprint($server['server'], $server['server_started']),
            null,
            isWorker: false,
        ), 'ENTORNO: la base efectiva no es la de pruebas aislada.');

        $this->isolatedDatabaseVerified = true;

        return $server;
    }

    protected function isolatedDatabaseVerified(): bool
    {
        return $this->isolatedDatabaseVerified;
    }

    /**
     * Entorno de los workers: la misma conexión ya validada y la huella del servidor que deben encontrar.
     *
     * @param  array{database: string, server: string, server_started: string, isolation: string}  $server
     * @return array<string, string>
     */
    protected function isolatedWorkerEnvironment(array $server): array
    {
        $this->assertTrue($this->isolatedDatabaseVerified, 'ENTORNO: no se lanzan workers sin verificar antes la base de pruebas aislada.');

        $connection = config('database.connections.'.config('database.default'));

        return [
            'APP_ENV' => IsolatedTestDatabase::ENVIRONMENT,
            'DB_CONNECTION' => (string) config('database.default'),
            'DB_URL' => '',
            'DB_HOST' => (string) $connection['host'],
            'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => (string) $connection['database'],
            'DB_USERNAME' => (string) $connection['username'],
            'DB_PASSWORD' => (string) $connection['password'],
            IsolatedTestDatabase::SERVER_ENV => IsolatedTestDatabase::fingerprint($server['server'], $server['server_started']),
        ];
    }
}
