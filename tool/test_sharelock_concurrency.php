<?php

/**
 * Synthetic concurrent HTTP-kernel integration probe. Never run this on
 * production: destructive migrations are permitted only inside a throwaway
 * CI database on loopback or uniquely named scratch SQLite file.
 */

use App\Models\ApiToken;
use App\Models\SosAlert;
use App\Models\TourLeaderLocation;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

$driver = DB::connection()->getDriverName();
$database = DB::connection()->getDatabaseName();
$host = config('database.connections.mysql.host');
if (! app()->environment('testing') || ! (
    ($driver === 'mysql' && $database === 'manifest_ci' && in_array($host, ['127.0.0.1', 'localhost'], true))
    || ($driver === 'sqlite' && preg_match('#\\A/tmp/manifest-sharelock-ci-[a-zA-Z0-9_-]+\\.sqlite\\z#', $database))
)) {
    throw new RuntimeException('Probe ditolak: gunakan database CI terisolasi.');
}

config(['services.fcm.project_id' => '', 'services.fcm.credentials_path' => '',
    'cache.default' => 'array', 'session.driver' => 'array', 'queue.default' => 'sync']);

if (($argv[1] ?? '') === '--worker') {
    $job = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    touch($job['ready']);
    $deadline = microtime(true) + 15;
    while (! is_file($job['barrier'])) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Barrier worker timeout.');
        }
        usleep(10000);
    }
    $request = Request::create($job['path'], 'POST', [], [], [], [
        'HTTP_AUTHORIZATION' => 'Bearer '.$job['token'],
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
        'HTTP_IDEMPOTENCY_KEY' => $job['idempotency'],
    ], json_encode($job['payload'], JSON_THROW_ON_ERROR));
    $kernel = $app->make(HttpKernel::class);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    echo json_encode(['status' => $response->getStatusCode()], JSON_THROW_ON_ERROR);

    exit(0);
}

function requireCondition(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function concurrent(array $jobs, string $plainToken): array
{
    $dir = sys_get_temp_dir().'/manifest-concurrency-'.Str::random(12);
    mkdir($dir, 0700);
    $barrier = $dir.'/go';
    $workers = [];
    try {
        foreach (array_values($jobs) as $i => $job) {
            $ready = $dir.'/ready-'.$i;
            $process = proc_open([PHP_BINARY, __FILE__, '--worker'], [
                0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
            ], $pipes, dirname(__DIR__));
            if (! is_resource($process)) {
                throw new RuntimeException('Tidak bisa memulai worker.');
            }
            $workers[] = ['process' => $process, 'pipes' => $pipes, 'ready' => $ready];
            fwrite($pipes[0], json_encode($job + ['token' => $plainToken, 'ready' => $ready,
                'barrier' => $barrier, 'idempotency' => (string) Str::uuid()], JSON_THROW_ON_ERROR));
            fclose($pipes[0]);
        }
        $deadline = microtime(true) + 15;
        while (count(array_filter($workers, fn ($w) => is_file($w['ready']))) !== count($workers)) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Workers gagal siap.');
            }
            usleep(10000);
        }
        touch($barrier);
        $results = [];
        foreach ($workers as &$worker) {
            stream_set_timeout($worker['pipes'][1], 20);
            $out = stream_get_contents($worker['pipes'][1]);
            $metadata = stream_get_meta_data($worker['pipes'][1]);
            fclose($worker['pipes'][1]);
            fclose($worker['pipes'][2]);
            if ($metadata['timed_out']) {
                proc_terminate($worker['process']);
            }
            $exit = proc_close($worker['process']);
            $worker['closed'] = true;
            $decoded = json_decode($out, true);
            if ($exit !== 0 || ! is_array($decoded) || ! isset($decoded['status'])) {
                throw new RuntimeException('Worker HTTP gagal (lihat log testing).');
            }
            $results[] = $decoded['status'];
        }
        unset($worker);

        return $results;
    } finally {
        foreach ($workers as $worker) {
            if (empty($worker['closed'])) {
                foreach ($worker['pipes'] as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                proc_terminate($worker['process']);
                proc_close($worker['process']);
            }
            @unlink($worker['ready']);
        }
        @unlink($barrier);
        @rmdir($dir);
    }
}

requireCondition(Artisan::call('migrate:fresh', ['--force' => true]) === 0, 'Migrasi fixture gagal.');
$user = User::factory()->tourLeader()->create();
[, $plain] = ApiToken::issue($user);
$ids = [(string) Str::uuid(), (string) Str::uuid()];
$ms = now()->getTimestampMs();
$location = fn (int $i) => ['latitude' => -6.9 - ($i * .01),
    'longitude' => 106.9, 'accuracy' => 6, 'client_timestamp' => $ms + $i,
    'session_id' => $ids[$i], 'start' => true, 'duration_minutes' => 60];

$startResults = concurrent([
    ['path' => '/api/sharelock/location', 'payload' => $location(0)],
    ['path' => '/api/sharelock/location', 'payload' => $location(1)],
], $plain);
sort($startResults);
requireCondition($startResults === [200, 422], 'Dua START menghasilkan status tidak diharapkan: '.json_encode($startResults));
$active = TourLeaderLocation::query()->where('user_id', $user->id)->where('sharing', true)->get();
requireCondition($active->count() === 1, 'Lebih dari satu sesi Sharelock aktif.');
$session = $active->first()->session_id;
requireCondition(in_array($session, $ids, true), 'UUID sesi tidak cocok.');
echo "PASS concurrent START: satu sesi aktif.\n";

$stopResults = concurrent([
    ['path' => '/api/sharelock/stop', 'payload' => ['session_id' => $session]],
    ['path' => '/api/sharelock/location', 'payload' => ['session_id' => $session,
        'latitude' => -6.92, 'longitude' => 106.92, 'accuracy' => 8,
        'client_timestamp' => now()->getTimestampMs()]],
], $plain);
requireCondition($stopResults[0] === 200 && in_array($stopResults[1], [200, 422], true), 'STOP/ping gagal: '.json_encode($stopResults));
requireCondition(! TourLeaderLocation::where('user_id', $user->id)->where('sharing', true)->exists(), 'Ping menghidupkan sesi yang dihentikan.');
echo "PASS concurrent STOP/ping: tidak muncul ulang.\n";

$sosResults = concurrent([
    ['path' => '/api/sos', 'payload' => ['message' => 'AUDIT-TEST synthetic emergency A']],
    ['path' => '/api/sos', 'payload' => ['message' => 'AUDIT-TEST synthetic emergency B']],
], $plain);
sort($sosResults);
requireCondition($sosResults === [200, 201], 'Dua SOS menghasilkan status tidak diharapkan: '.json_encode($sosResults));
requireCondition(SosAlert::where('user_id', $user->id)->where('status', '!=', 'selesai')->count() === 1, 'SOS aktif duplikat.');
echo "PASS concurrent SOS: satu insiden aktif.\n";
