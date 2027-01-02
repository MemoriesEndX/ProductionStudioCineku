<?php

declare(strict_types=1);
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Independent OS-process HTTP/PostgreSQL worker for deterministic concurrency acceptance tests.
 *
 * Each worker boots a fresh Laravel application, opens its own PostgreSQL connection
 * with bounded lock_timeout and statement_timeout, waits on a shared barrier file,
 * and dispatches one real HTTP request through the Laravel kernel.
 */
$payload = json_decode($argv[1] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
$barrierDir = (string) $payload['barrier_dir'];
$workerId = (string) $payload['worker_id'];

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Force a fresh PostgreSQL connection with bounded timeouts
DB::purge();
DB::statement("SET lock_timeout = '5s'");
DB::statement("SET statement_timeout = '10s'");

$user = User::query()->findOrFail((int) $payload['user_id']);
Auth::guard('web')->setUser($user);

$server = [
    'CONTENT_TYPE' => 'application/json',
    'HTTP_ACCEPT' => 'application/json',
];
foreach (($payload['headers'] ?? []) as $hk => $hv) {
    $server['HTTP_'.strtoupper(str_replace('-', '_', (string) $hk))] = (string) $hv;
}
$request = Request::create(
    (string) $payload['uri'],
    (string) $payload['method'],
    [],
    [],
    [],
    $server,
    json_encode($payload['body'] ?? new stdClass, JSON_THROW_ON_ERROR),
);

$session = $app['session.store'];
$session->start();
$session->put('version', $user->session_version);
$session->put('auth.password_confirmed_at', 0);
$request->setLaravelSession($session);

// Signal ready and spin briefly on the barrier (bounded timeout = 10s)
file_put_contents("{$barrierDir}/ready-{$workerId}", '1');
$deadline = microtime(true) + 10.0;
while (! file_exists("{$barrierDir}/go")) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "Barrier timeout for worker {$workerId}\n");
        exit(2);
    }
    usleep(5000);
}

$response = $kernel->handle($request);
$status = $response->getStatusCode();
$content = (string) $response->getContent();
$kernel->terminate($request, $response);

echo json_encode([
    'worker' => $workerId,
    'status' => $status,
    'body' => json_decode($content, true) ?? $content,
], JSON_THROW_ON_ERROR)."\n";
