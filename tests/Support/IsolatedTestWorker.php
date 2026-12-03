<?php

namespace Tests\Support;

use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;

/**
 * Salvaguarda de los scripts worker de las pruebas de concurrencia (tests/Feature/Concurrency/Support/*-worker.php).
 * Solo la cargan esos scripts; la aplicación nunca la usa.
 *
 * 1. Antes de conectar: entorno «testing», base autorizada, DB_DATABASE coherente con la conexión resuelta, base
 *    no prohibida y huella del servidor validado recibida del proceso principal. Si algo falta o no cuadra, aborta
 *    sin abrir ninguna conexión.
 * 2. Tras conectar: la base efectiva es la autorizada y el servidor es el mismo que validó el proceso principal.
 *
 * Al abortar emite un evento «abort» con la etapa y los problemas, y termina con el código 3.
 */
final class IsolatedTestWorker
{
    public const ABORT_EXIT_CODE = 3;

    /**
     * @param  callable(string, array<string, mixed>): void  $emit
     * @return string base efectiva verificada
     */
    public static function verifyOrAbort(callable $emit): string
    {
        $connection = DB::connection();
        $expectedServer = self::envString(IsolatedTestDatabase::SERVER_ENV);

        $problems = IsolatedTestDatabase::configurationProblems(
            app()->environment(),
            $connection->getDatabaseName(),
            self::envString('DB_DATABASE'),
            self::configString('e2e.database'),
        );

        if ($expectedServer === null) {
            $problems[] = sprintf('falta %s: el worker no recibió el servidor validado por el proceso principal', IsolatedTestDatabase::SERVER_ENV);
        }

        if ($problems !== []) {
            self::abort($emit, 'configuración', $problems, app()->environment(), $connection->getDatabaseName());
        }

        $server = $connection->selectOne(
            "select current_database() as name, extract(epoch from pg_postmaster_start_time())::text as started,
                    coalesce(host(inet_server_addr()), 'socket') || ':' || coalesce(inet_server_port()::text, '-') as address"
        );

        $problems = IsolatedTestDatabase::connectionProblems(
            $server->name,
            IsolatedTestDatabase::fingerprint($server->address, $server->started),
            $expectedServer,
            isWorker: true,
        );

        if ($problems !== []) {
            self::abort($emit, 'conexión', $problems, app()->environment(), $server->name);
        }

        return $server->name;
    }

    /**
     * @param  callable(string, array<string, mixed>): void  $emit
     * @param  list<string>  $problems
     */
    private static function abort(callable $emit, string $stage, array $problems, string $environment, ?string $database): never
    {
        $emit('abort', [
            'reason' => 'not the isolated test database',
            'stage' => $stage,
            'problems' => $problems,
            'env' => $environment,
            'database' => $database,
        ]);

        exit(self::ABORT_EXIT_CODE);
    }

    private static function envString(string $key): ?string
    {
        $value = Env::get($key);

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private static function configString(string $key): ?string
    {
        $value = config($key);

        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
