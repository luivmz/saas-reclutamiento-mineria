<?php

namespace Tests\Feature\Concurrency;

use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\IsolatedTestDatabase;
use Tests\Support\IsolatedTestWorker;
use Tests\TestCase;

/**
 * L-01: the concurrency workers refuse a wrong or incomplete configuration BEFORE opening any connection.
 *
 * Every case points the worker to an unresolvable host (RFC 6761 «.invalid»): if a worker tried to connect, it would
 * die with a connection error instead of emitting the expected «abort» at the «configuración» stage. No database is
 * touched. The last case connects only to the authorized test database, with a server fingerprint that does not
 * match, and checks that the worker stops right after connecting, before any operation.
 */
class IsolatedWorkerGuardTest extends TestCase
{
    private const UNREACHABLE_HOST = 'guarda-de-pruebas.invalid';

    private const FAKE_SERVER = '192.0.2.1:5432|0';

    /**
     * @return array<string, array{string}>
     */
    public static function workers(): array
    {
        return [
            'seg02' => [__DIR__.'/Support/seg02-worker.php'],
            'evidencias' => [__DIR__.'/Support/evidence-worker.php'],
        ];
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidConfigurations(): array
    {
        $authorized = IsolatedTestDatabase::NAME;

        return [
            'entorno distinto de testing' => [['APP_ENV' => 'local', 'DB_DATABASE' => $authorized], 'el entorno es «local»'],
            'base de la aplicación' => [['DB_DATABASE' => 'castor_reclutamiento'], 'la base «castor_reclutamiento» está prohibida'],
            'base E2E' => [['DB_DATABASE' => 'castor_reclutamiento_e2e'], 'la base «castor_reclutamiento_e2e» está prohibida'],
            'base de Andino' => [['DB_DATABASE' => 'reclutamiento_testing'], 'la base «reclutamiento_testing» está prohibida'],
            'otra base que termina en _testing' => [['DB_DATABASE' => 'otro_testing'], 'la base configurada «otro_testing» no es la autorizada'],
            'DB_URL incoherente con DB_DATABASE' => [
                ['DB_DATABASE' => $authorized, 'DB_URL' => 'pgsql://castor@'.self::UNREACHABLE_HOST.':5432/castor_reclutamiento'],
                'no coincide con la conexión resuelta «castor_reclutamiento»',
            ],
            'sin el servidor validado por el proceso principal' => [
                ['DB_DATABASE' => $authorized, IsolatedTestDatabase::SERVER_ENV => ''],
                'falta '.IsolatedTestDatabase::SERVER_ENV,
            ],
        ];
    }

    /**
     * @return iterable<string, array{string, array<string, string>, string}>
     */
    public static function workerCases(): iterable
    {
        foreach (self::workers() as $worker => [$script]) {
            foreach (self::invalidConfigurations() as $case => [$env, $problem]) {
                yield "{$worker}: {$case}" => [$script, $env, $problem];
            }
        }
    }

    /**
     * @param  array<string, string>  $env
     */
    #[DataProvider('workerCases')]
    public function test_the_worker_aborts_before_connecting(string $script, array $env, string $problem): void
    {
        $result = $this->runWorker($script, [
            'APP_ENV' => IsolatedTestDatabase::ENVIRONMENT,
            'DB_CONNECTION' => 'pgsql',
            'DB_URL' => '',
            'DB_HOST' => self::UNREACHABLE_HOST,
            IsolatedTestDatabase::SERVER_ENV => self::FAKE_SERVER,
            ...$env,
        ]);

        $this->assertSame(IsolatedTestWorker::ABORT_EXIT_CODE, $result['exit'], $result['output']);
        $this->assertSame('configuración', $result['abort']['stage'] ?? null, $result['output']);
        $this->assertNotEmpty(array_filter($result['abort']['problems'], fn (string $line) => str_contains($line, $problem)), $result['output']);
        $this->assertFalse($result['proceeded'], 'El worker no debe continuar tras abortar.');
    }

    #[DataProvider('workers')]
    public function test_the_worker_aborts_after_connecting_if_the_server_is_not_the_validated_one(string $script): void
    {
        $connection = config('database.connections.'.config('database.default'));
        $this->assertSame([], IsolatedTestDatabase::configurationProblems(
            app()->environment(),
            $connection['database'],
            $connection['database'],
            (string) config('e2e.database'),
        ), 'ENTORNO: esta prueba solo se conecta a la base de pruebas aislada.');

        $result = $this->runWorker($script, [
            'APP_ENV' => IsolatedTestDatabase::ENVIRONMENT,
            'DB_CONNECTION' => (string) config('database.default'),
            'DB_URL' => '',
            'DB_HOST' => (string) $connection['host'],
            'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => (string) $connection['database'],
            'DB_USERNAME' => (string) $connection['username'],
            'DB_PASSWORD' => (string) $connection['password'],
            IsolatedTestDatabase::SERVER_ENV => self::FAKE_SERVER,
        ]);

        $this->assertSame(IsolatedTestWorker::ABORT_EXIT_CODE, $result['exit'], $result['output']);
        $this->assertSame('conexión', $result['abort']['stage'] ?? null, $result['output']);
        $this->assertSame(IsolatedTestDatabase::NAME, $result['abort']['database'] ?? null);
        $this->assertNotEmpty(array_filter($result['abort']['problems'], fn (string $line) => str_contains($line, 'no es el validado por el proceso principal')), $result['output']);
        $this->assertFalse($result['proceeded'], 'El worker no debe continuar tras abortar.');
    }

    /**
     * @param  array<string, string>  $env
     * @return array{exit: int|null, abort: array<string, mixed>, proceeded: bool, output: string}
     */
    private function runWorker(string $script, array $env): array
    {
        $process = Process::path(base_path())
            ->env($env + ['CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'E2E_ENABLED' => 'false'])
            ->timeout(60)
            ->run([PHP_BINARY, $script, 'guard', 'noop', json_encode(['application_name' => 'guarda-de-pruebas'])]);

        $events = array_values(array_filter(array_map(
            fn (string $line) => json_decode($line, true),
            preg_split('/\R/', trim($process->output())) ?: [],
        )));
        $abort = collect($events)->firstWhere('event', 'abort') ?? [];

        return [
            'exit' => $process->exitCode(),
            'abort' => $abort + ['problems' => []],
            'proceeded' => collect($events)->contains(fn (array $event) => in_array($event['event'], ['config', 'call', 'result'], true)),
            'output' => $process->output().$process->errorOutput(),
        ];
    }
}
