<?php

namespace Tests\Feature\Concurrency;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\Support\IsolatedTestDatabase;
use Tests\TestCase;

/**
 * Fase 2A (pendiente de cierre): the last active administrator under real concurrency. Two PHP processes with their
 * own PostgreSQL connections call the real UserAdministrationService, as two administrators acting at the same time.
 * This is not a sequential simulation.
 *
 * Deterministic interleaving without runtime hooks (same technique as DecisionStageConcurrencyTest): a third "barrier"
 * connection holds an ACCESS EXCLUSIVE lock on audit_logs. The first worker only meets it at its audit INSERT, i.e.
 * after its checks and its UPDATE, still inside its transaction. The test confirms through pg_stat_activity and
 * pg_blocking_pids that the first worker waits there, then starts the second worker and observes what it waits on:
 *
 *  - the first worker's backend: the runtime serializes both operations (lock of the organization row);
 *  - the barrier: the second worker also passed its checks while the first had not committed, so the race is open;
 *  - nothing (it ends): its commit precedes the first one's.
 *
 * Same organization: the operation that would leave no active administrator must be rejected with a controlled
 * answer (BusinessRuleException, 422 for a JSON client). Different organizations: they must NOT be serialized.
 *
 * Fixtures are committed so the workers see them: no RefreshDatabase. It works only on the isolated test database
 * (Tests\Support\IsolatedTestDatabase), verified before any destructive operation, and leaves it freshly migrated.
 */
#[Group('admin-concurrency')]
class LastAdministratorConcurrencyTest extends TestCase
{
    use UsesIsolatedTestDatabase;

    private const WORKER = __DIR__.'/Support/admin-worker.php';

    private const PREFIX = 'adm';

    private const BARRIER = 'lock table audit_logs in access exclusive mode';

    /** Fragment of the statement on which the first worker must be found waiting: after its checks and UPDATE. */
    private const WAITS_IN = 'insert into "audit_logs"';

    private string $run = '';

    /** @var array{database: string, server: string, server_started: string, isolation: string} */
    private array $server = [];

    private ?Connection $barrier = null;

    /** @var list<InvokedProcess> */
    private array $processes = [];

    /** @var list<array<string, mixed>> */
    private array $timeline = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->server = $this->verifyIsolatedTestDatabase();

        Artisan::call('migrate:fresh', ['--force' => true]);

        $this->run = Str::lower(Str::random(6));
    }

    protected function tearDown(): void
    {
        foreach ($this->processes as $process) {
            if ($process->running()) {
                $process->signal(9);
            }
        }

        if ($this->barrier !== null) {
            if ($this->barrier->transactionLevel() > 0) {
                $this->barrier->rollBack();
            }
            DB::purge('admin_barrier');
        }

        // PHPUnit runs tearDown() even when setUp() failed: never clean up destructively an unverified database.
        if ($this->isolatedDatabaseVerified()) {
            $this->terminateLeftoverBackends();
            Artisan::call('migrate:fresh', ['--force' => true]);
        }

        parent::tearDown();
    }

    public function test_two_administrators_deactivating_each_other_at_the_same_time_leave_one_active(): void
    {
        $organization = Organization::factory()->create();
        $a = User::factory()->administrator($organization)->create(['name' => 'Admin A (ficticio)']);
        $b = User::factory()->administrator($organization)->create(['name' => 'Admin B (ficticio)']);

        $race = $this->race(
            first: ['A', 'deactivate', ['actor' => $a->id, 'target' => $b->id]],
            second: ['B', 'deactivate', ['actor' => $b->id, 'target' => $a->id]],
        );
        $this->report('desactivación mutua en la misma organización', $race);

        $this->assertSame('first', $race['waited_on'], 'El segundo administrador debe esperar al primero (bloqueo de la organización).');
        $this->assertSame('ok', $race['first']['outcome']);
        $this->assertControlledRejection($race['second']);

        $this->assertTrue($a->fresh()->isActive());
        $this->assertFalse($b->fresh()->isActive());
        $this->assertSame(1, $this->activeAdministrators($organization));
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('action', AuditAction::UserDeactivated)->count());
    }

    public function test_two_administrators_demoting_each_other_at_the_same_time_leave_one_administrator(): void
    {
        $organization = Organization::factory()->create();
        $a = User::factory()->administrator($organization)->create(['name' => 'Admin A (ficticio)']);
        $b = User::factory()->administrator($organization)->create(['name' => 'Admin B (ficticio)']);

        $race = $this->race(
            first: ['A', 'demote', ['actor' => $a->id, 'target' => $b->id]],
            second: ['B', 'demote', ['actor' => $b->id, 'target' => $a->id]],
        );
        $this->report('cambio de rol mutuo en la misma organización', $race);

        $this->assertSame('first', $race['waited_on']);
        $this->assertSame('ok', $race['first']['outcome']);
        $this->assertControlledRejection($race['second']);

        $this->assertSame(UserRole::Administrator, $a->fresh()->role);
        $this->assertSame(UserRole::HumanResources, $b->fresh()->role);
        $this->assertSame(1, $this->activeAdministrators($organization));
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('action', AuditAction::UserRoleChanged)->count());
    }

    public function test_a_deactivation_racing_a_demotion_leaves_one_active_administrator(): void
    {
        $organization = Organization::factory()->create();
        $a = User::factory()->administrator($organization)->create(['name' => 'Admin A (ficticio)']);
        $b = User::factory()->administrator($organization)->create(['name' => 'Admin B (ficticio)']);

        $race = $this->race(
            first: ['A', 'demote', ['actor' => $a->id, 'target' => $b->id]],
            second: ['B', 'deactivate', ['actor' => $b->id, 'target' => $a->id]],
        );
        $this->report('cambio de rol contra desactivación en la misma organización', $race);

        $this->assertSame('first', $race['waited_on']);
        $this->assertSame('ok', $race['first']['outcome']);
        $this->assertControlledRejection($race['second']);

        $this->assertTrue($a->fresh()->isActive());
        $this->assertSame(UserRole::Administrator, $a->fresh()->role);
        $this->assertSame(1, $this->activeAdministrators($organization));
    }

    public function test_administrators_of_different_organizations_are_not_serialized(): void
    {
        $orgOne = Organization::factory()->create();
        $orgTwo = Organization::factory()->create();
        [$a1, $b1] = User::factory()->administrator($orgOne)->count(2)->create()->all();
        [$a2, $b2] = User::factory()->administrator($orgTwo)->count(2)->create()->all();

        $race = $this->race(
            first: ['A1', 'deactivate', ['actor' => $a1->id, 'target' => $b1->id]],
            second: ['A2', 'deactivate', ['actor' => $a2->id, 'target' => $b2->id]],
        );
        $this->report('desactivaciones simultáneas en organizaciones distintas', $race);

        // The second one passes its checks while the first one is still held: it only meets the barrier, never a lock
        // of the other organization's administration.
        $this->assertSame('barrier', $race['waited_on'], 'Organizaciones distintas no deben esperarse entre sí.');
        $this->assertSame('ok', $race['first']['outcome']);
        $this->assertSame('ok', $race['second']['outcome']);
        $this->assertSame(1, $this->activeAdministrators($orgOne));
        $this->assertSame(1, $this->activeAdministrators($orgTwo));
    }

    /**
     * @param  array{outcome: string, class: string|null, message: string|null, http_status: int|null}  $result
     */
    private function assertControlledRejection(array $result): void
    {
        $this->assertSame('rejected', $result['outcome'], 'La operación que dejaría la organización sin administradores debe rechazarse.');
        $this->assertSame(BusinessRuleException::class, $result['class'], (string) $result['message']);
        $this->assertSame(422, $result['http_status'], 'La respuesta debe ser controlada (422), no un error del servidor.');
        $this->assertContains($result['message'], [
            'Su cuenta ya no puede administrar usuarios.',
            'La organización debe conservar al menos un administrador activo.',
        ]);
    }

    private function activeAdministrators(Organization $organization): int
    {
        return User::query()
            ->where('organization_id', $organization->id)
            ->where('role', UserRole::Administrator->value)
            ->whereNull('deactivated_at')
            ->count();
    }

    /**
     * @param  array{string, string, array<string, int>}  $first
     * @param  array{string, string, array<string, int>}  $second
     * @return array{first: array<string, mixed>, second: array<string, mixed>, waited_on: string}
     */
    private function race(array $first, array $second): array
    {
        config(['database.connections.admin_barrier' => config('database.connections.pgsql')]);
        $this->barrier = DB::connection('admin_barrier');
        $this->assertSame($this->server, $this->serverOf($this->barrier), 'ENTORNO: la barrera no apunta a la base de pruebas aislada.');
        $this->barrier->statement('set application_name = '.$this->barrier->getPdo()->quote(self::PREFIX."-{$this->run}-barrier"));
        $barrierPid = (int) $this->barrier->selectOne('select pg_backend_pid() as pid')->pid;

        $this->barrier->beginTransaction();
        $this->barrier->statement(self::BARRIER);
        $this->event('orchestrator', 'barrier-locked', ['pid' => $barrierPid, 'sql' => self::BARRIER]);

        $firstProcess = $this->startWorker(...$first);
        $firstPid = $this->waitUntilBlockedByBarrier($firstProcess, $first[0], $barrierPid);

        $secondProcess = $this->startWorker(...$second);
        $waitedOn = $this->observeSecond($secondProcess, $second[0], $barrierPid, $firstPid);

        $this->barrier->commit();
        $this->event('orchestrator', 'barrier-released');

        $firstProcess->wait();
        $secondProcess->wait();

        $race = [
            'first' => $this->collect($first[0], $firstProcess),
            'second' => $this->collect($second[0], $secondProcess),
            'waited_on' => $waitedOn,
        ];

        DB::purge('admin_barrier');
        $this->barrier = null;
        $this->assertBackendsReleased();

        return $race;
    }

    private function waitUntilBlockedByBarrier(InvokedProcess $process, string $label, int $barrierPid): int
    {
        $deadline = hrtime(true) + 30 * 1_000_000_000;

        while (hrtime(true) < $deadline) {
            if (! $process->running()) {
                $this->fail("ORQUESTACIÓN: {$label} terminó sin quedar bloqueado por la barrera.\n".$process->output().$process->errorOutput());
            }

            $row = $this->activityOf($label);

            if ($row?->wait_event_type === 'Lock' && in_array($barrierPid, $this->pids($row->blockers), true)) {
                $this->assertSame(IsolatedTestDatabase::NAME, $row->datname, "ENTORNO: el backend de {$label} no está conectado a la base de pruebas.");
                $this->assertStringContainsString(self::WAITS_IN, (string) $row->query, "ORQUESTACIÓN: {$label} espera la barrera en una sentencia inesperada.");
                $this->event('orchestrator', 'observed-blocked', ['process' => $label, 'pid' => (int) $row->pid, 'query' => $row->query]);

                return (int) $row->pid;
            }

            usleep(20_000);
        }

        $this->fail("ORQUESTACIÓN: {$label} no quedó bloqueado por la barrera en 30 s.");
    }

    /**
     * What the second worker waits on while the first one is held: 'first', 'barrier' or 'none' (it ended).
     */
    private function observeSecond(InvokedProcess $process, string $label, int $barrierPid, int $firstPid): string
    {
        $deadline = hrtime(true) + 60 * 1_000_000_000;

        while ($process->running()) {
            $row = $this->activityOf($label);
            $blockers = $row?->wait_event_type === 'Lock' ? $this->pids($row->blockers) : [];

            foreach (['first' => $firstPid, 'barrier' => $barrierPid] as $name => $pid) {
                if (in_array($pid, $blockers, true)) {
                    $this->event('orchestrator', "observed-waits-on-{$name}", ['process' => $label, 'pid' => (int) $row->pid, 'query' => $row->query]);

                    return $name;
                }
            }

            if (hrtime(true) > $deadline) {
                $this->fail("ENTORNO: {$label} no terminó en 60 s.");
            }

            usleep(20_000);
        }

        return 'none';
    }

    private function startWorker(string $label, string $operation, array $payload): InvokedProcess
    {
        $process = Process::path(base_path())
            ->env([
                ...$this->isolatedWorkerEnvironment($this->server),
                'CACHE_STORE' => 'array',
                'QUEUE_CONNECTION' => 'sync',
                'SESSION_DRIVER' => 'array',
                'MAIL_MAILER' => 'array',
                'BROADCAST_CONNECTION' => 'null',
                'E2E_ENABLED' => 'false',
            ])
            ->timeout(120)
            ->start([PHP_BINARY, self::WORKER, $label, $operation, json_encode($payload + ['application_name' => self::PREFIX."-{$this->run}-{$label}"])]);

        $this->processes[] = $process;
        $this->event('orchestrator', 'started', ['process' => $label, 'operation' => $operation]);

        return $process;
    }

    /**
     * @return array{outcome: string, value: mixed, class: string|null, message: string|null, http_status: int|null}
     */
    private function collect(string $label, InvokedProcess $process): array
    {
        $output = $process->output();
        $events = array_values(array_filter(array_map(
            fn (string $line) => json_decode($line, true),
            preg_split('/\R/', trim($output)) ?: [],
        )));

        array_push($this->timeline, ...$events);

        $config = collect($events)->firstWhere('event', 'config');
        $result = collect($events)->firstWhere('event', 'result');

        if ($config === null || $result === null) {
            $this->fail("ENTORNO: el worker {$label} no confirmó su configuración o su resultado.\n{$output}\n{$process->errorOutput()}");
        }

        $this->assertSame(
            ['testing', $this->server['database'], $this->server['server'], $this->server['server_started'], $this->server['isolation']],
            [$config['env'], $config['database'], $config['server'], $config['server_started'], $config['isolation']],
            "ENTORNO: la configuración efectiva del worker {$label} no coincide con la de la base de pruebas aislada.",
        );

        if ($result['outcome'] === 'rejected' && $result['class'] !== BusinessRuleException::class) {
            $this->fail("ENTORNO O PRUEBA: el worker {$label} falló con un error inesperado {$result['class']}: {$result['message']}");
        }

        return [
            'outcome' => $result['outcome'],
            'value' => $result['value'] ?? null,
            'class' => $result['class'] ?? null,
            'message' => $result['message'] ?? null,
            'http_status' => $result['http_status'] ?? null,
        ];
    }

    /**
     * @return array{database: string, server: string, server_started: string, isolation: string}
     */
    private function serverOf(Connection $connection): array
    {
        $row = $connection->selectOne(
            "select current_database() as name, extract(epoch from pg_postmaster_start_time())::text as started,
                    coalesce(host(inet_server_addr()), 'socket') || ':' || coalesce(inet_server_port()::text, '-') as address,
                    current_setting('transaction_isolation') as isolation"
        );

        return ['database' => $row->name, 'server' => $row->address, 'server_started' => $row->started, 'isolation' => $row->isolation];
    }

    /**
     * @return list<int>
     */
    private function backendsOfThisRun(): array
    {
        return array_map('intval', DB::table('pg_stat_activity')->where('application_name', 'like', self::PREFIX."-{$this->run}-%")->pluck('pid')->all());
    }

    private function assertBackendsReleased(): void
    {
        $deadline = hrtime(true) + 5 * 1_000_000_000;

        while (($left = $this->backendsOfThisRun()) !== [] && hrtime(true) < $deadline) {
            usleep(20_000);
        }

        $this->assertSame([], $left, 'RECURSOS: siguen abiertas conexiones de la prueba (pid '.implode(', ', $left).').');
    }

    private function terminateLeftoverBackends(): void
    {
        $deadline = hrtime(true) + 5 * 1_000_000_000;

        while (($left = $this->backendsOfThisRun()) !== [] && hrtime(true) < $deadline) {
            usleep(50_000);
        }

        foreach ($left as $pid) {
            DB::select('select pg_terminate_backend(?)', [$pid]);
            fwrite(STDERR, "\nFase 2A: se terminó el backend {$pid}, que seguía abierto al limpiar la prueba.\n");
        }
    }

    private function activityOf(string $label): ?object
    {
        return DB::selectOne(
            'select pid, datname, wait_event_type, query, pg_blocking_pids(pid)::text as blockers
               from pg_stat_activity where application_name = ?',
            [self::PREFIX."-{$this->run}-{$label}"],
        );
    }

    /**
     * @return list<int>
     */
    private function pids(?string $array): array
    {
        return array_map('intval', array_filter(explode(',', trim((string) $array, '{}'))));
    }

    private function event(string $worker, string $event, array $data = []): void
    {
        $this->timeline[] = ['t' => hrtime(true), 'worker' => $worker, 'event' => $event] + $data;
    }

    /**
     * One line per event, on STDERR, so the evidence log shows the real interleaving of the run.
     *
     * @param  array<string, mixed>  $race
     */
    private function report(string $title, array $race): void
    {
        $events = collect($this->timeline)->sortBy('t')->values();
        $start = $events->first()['t'] ?? 0;

        $lines = $events->map(fn (array $event) => sprintf(
            '  %8.1f ms  %-12s %-28s %s',
            ($event['t'] - $start) / 1_000_000,
            $event['worker'],
            $event['event'],
            json_encode(array_diff_key($event, array_flip(['t', 'worker', 'event'])), JSON_UNESCAPED_UNICODE),
        ));

        fwrite(STDERR, "\nFase 2A · {$title} (espera del segundo: {$race['waited_on']})\n".$lines->implode("\n")."\n");
    }
}
