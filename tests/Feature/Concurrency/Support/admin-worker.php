<?php

/**
 * Fase 2A test worker (last active administrator). Test-only instrumentation: the application never loads it.
 *
 * Runs ONE real UserAdministrationService call in its own PHP process and its own PostgreSQL connection, so two
 * workers race like two HTTP requests from two administrators would. It prints one JSON line per event to STDOUT for
 * the orchestrating test (LastAdministratorConcurrencyTest).
 *
 * Usage: php admin-worker.php <label> <operation> <json payload>
 *   operations: deactivate (actor deactivates target), demote (actor changes target's role to RR. HH.)
 *
 * It refuses to run unless the effective database is the isolated test database: Tests\Support\IsolatedTestWorker
 * checks the configuration before connecting and, once connected, that the server is the one the test validated.
 */

use App\Enums\UserRole;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Services\Users\UserAdministrationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\IsolatedTestWorker;

require __DIR__.'/../../../../vendor/autoload.php';

$app = require __DIR__.'/../../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$label, $operation, $json] = [$argv[1] ?? '?', $argv[2] ?? '', $argv[3] ?? '{}'];
$payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

$emit = function (string $event, array $data = []) use ($label): void {
    fwrite(STDOUT, json_encode(['t' => hrtime(true), 'worker' => $label, 'event' => $event] + $data, JSON_UNESCAPED_UNICODE).PHP_EOL);
    fflush(STDOUT);
};

$current = IsolatedTestWorker::verifyOrAbort($emit);

DB::statement('set application_name = '.DB::getPdo()->quote((string) $payload['application_name']));

$server = DB::selectOne(
    "select pg_backend_pid() as pid, extract(epoch from pg_postmaster_start_time())::text as started,
            coalesce(host(inet_server_addr()), 'socket') || ':' || coalesce(inet_server_port()::text, '-') as address"
);

$emit('config', [
    'env' => app()->environment(),
    'database' => $current,
    'isolation' => DB::selectOne('show transaction_isolation')->transaction_isolation,
    'pid' => $server->pid,
    'server' => $server->address,
    'server_started' => $server->started,
]);

// The actor is loaded before the race starts, exactly like an HTTP request that already passed the session check.
$actor = User::query()->findOrFail($payload['actor']);
$target = User::query()->findOrFail($payload['target']);
Auth::setUser($actor);

$users = app(UserAdministrationService::class);

try {
    $emit('call', ['operation' => $operation]);

    $result = match ($operation) {
        'deactivate' => $users->deactivate($actor, $target)->deactivated_at !== null ? 'desactivada' : 'activa',
        'demote' => $users->update($actor, $target, [
            'name' => $target->name,
            'email' => $target->email,
            'role' => UserRole::HumanResources->value,
        ])->role->value,
        default => throw new InvalidArgumentException("Unknown operation {$operation}"),
    };

    $emit('result', ['outcome' => 'ok', 'value' => $result]);
    exit(0);
} catch (Throwable $e) {
    // The controlled answer the HTTP layer would give to the rejected request (JSON client: 422 with the message).
    $status = $e instanceof BusinessRuleException
        ? $e->render(Request::create('/administracion/usuarios', 'POST', server: ['HTTP_ACCEPT' => 'application/json']))->getStatusCode()
        : null;

    $emit('result', [
        'outcome' => 'rejected',
        'class' => $e::class,
        'message' => $e->getMessage(),
        'error_key' => $e instanceof BusinessRuleException ? $e->errorKey() : null,
        'http_status' => $status,
    ]);
    exit(0);
}
