<?php

declare(strict_types=1);

use App\Core\Database;
use App\Models\RateLimit;
use App\Services\RateLimiter;

$config = require __DIR__ . '/bootstrap.php';

foreach ($argv as $arg) {
    if (str_starts_with($arg, '--worker=')) {
        runRateLimitWorker($argv, $config);
        exit(0);
    }
}

function runRateLimitWorker(array $argv, array $config): void
{
    $options = [
        'worker' => '',
        'action' => '',
        'identifier' => '',
        'max' => '5',
        'decay' => '60',
        'barrier' => '',
    ];

    foreach ($argv as $arg) {
        if (str_starts_with($arg, '--')) {
            [$key, $val] = array_pad(explode('=', substr($arg, 2), 2), 2, '');
            if (array_key_exists($key, $options)) {
                $options[$key] = $val;
            }
        }
    }

    if ($options['barrier'] !== '') {
        $deadline = microtime(true) + 10.0;
        while (!file_exists($options['barrier']) && microtime(true) < $deadline) {
            usleep(2000);
        }
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $config['database']['host'],
        $config['database']['port'],
        $config['database']['database'],
        $config['database']['charset']
    );
    $pdo = new PDO(
        $dsn,
        $config['database']['username'],
        $config['database']['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false,
        ]
    );

    $model = new RateLimit($pdo);
    $limiter = new RateLimiter($model);

    try {
        if ($options['worker'] === 'hit') {
            $result = $limiter->attempt(
                $options['action'],
                $options['identifier'],
                (int) $options['max'],
                (int) $options['decay']
            );
            echo json_encode(['status' => 'ok', 'result' => $result]);
        } elseif ($options['worker'] === 'cleanup') {
            $deleted = $model->cleanup();
            echo json_encode(['status' => 'ok', 'deleted' => $deleted]);
        } else {
            throw new InvalidArgumentException('Unknown worker mode.');
        }
    } catch (Throwable $e) {
        echo json_encode([
            'status' => 'error',
            'class' => get_class($e),
            'message' => $e->getMessage(),
        ]);
    }
}

function expectRateLimit(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException("RateLimiter Concurrency Test Failure: {$message}");
    }
}

function spawnRateLimitWorker(
    string $worker,
    string $action,
    string $identifier,
    int $maxAttempts,
    int $decaySeconds,
    string $barrierFile
): array {
    $cmd = sprintf(
        '%s %s --worker=%s --action=%s --identifier=%s --max=%d --decay=%d --barrier=%s',
        escapeshellarg(PHP_BINARY),
        escapeshellarg(__FILE__),
        escapeshellarg($worker),
        escapeshellarg($action),
        escapeshellarg($identifier),
        $maxAttempts,
        $decaySeconds,
        escapeshellarg($barrierFile)
    );

    $process = proc_open(
        $cmd,
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__)
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Failed to spawn RateLimiter worker process.');
    }
    fclose($pipes[0]);

    return ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
}

function collectRateLimitWorker(array $handle): array
{
    $stdout = stream_get_contents($handle['stdout']);
    $stderr = stream_get_contents($handle['stderr']);
    fclose($handle['stdout']);
    fclose($handle['stderr']);
    $exitCode = proc_close($handle['process']);

    $decoded = json_decode(trim((string) $stdout), true);
    if (!is_array($decoded)) {
        throw new RuntimeException("Worker returned invalid JSON (exit {$exitCode}): STDOUT={$stdout} STDERR={$stderr}");
    }

    return $decoded;
}

final class TestOutageRateLimitPdo extends PDO
{
    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new PDOException('Simulated outage.');
    }
}

$database = connectToTestingDatabase($config);
$rateLimitModel = new RateLimit($database);
$rateLimiter = new RateLimiter($rateLimitModel);

$pid = getmypid();
$barrierFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "lifedesk_rl_barrier_{$pid}.tmp";
$testKeys = [
    ['action' => 'test.rl.new', 'id' => "new-{$pid}"],
    ['action' => 'test.rl.existing', 'id' => "existing-{$pid}"],
    ['action' => 'test.rl.boundary', 'id' => "boundary-{$pid}"],
    ['action' => 'test.rl.expiry', 'id' => "expiry-{$pid}"],
    ['action' => 'test.rl.cleanup_expired', 'id' => "cleanup-exp-{$pid}"],
    ['action' => 'test.rl.cleanup_active', 'id' => "cleanup-act-{$pid}"],
];

$cleanupKeys = static function () use ($rateLimiter, $testKeys, $barrierFile): void {
    if (file_exists($barrierFile)) {
        @unlink($barrierFile);
    }
    foreach ($testKeys as $entry) {
        $rateLimiter->clear($entry['action'], $entry['id']);
    }
};

$cleanupKeys();
echo "Starting RateLimiter Multi-Process Concurrency & Boundary Tests...\n";

try {
    // =========================================================================
    // TEST 1: Concurrent Hits Against a NEW Key (8 parallel processes, max=5)
    // =========================================================================
    echo "  [TEST 1] Concurrent hits against a NEW key (8 processes, maxAttempts=5)...\n";
    @unlink($barrierFile);
    $handles = [];
    for ($i = 0; $i < 8; $i++) {
        $handles[] = spawnRateLimitWorker('hit', 'test.rl.new', "new-{$pid}", 5, 60, $barrierFile);
    }
    usleep(300000);
    file_put_contents($barrierFile, 'go');

    $results = array_map('collectRateLimitWorker', $handles);
    $hitsSeen = [];
    $allowedCount = 0;
    $blockedCount = 0;

    foreach ($results as $res) {
        expectRateLimit($res['status'] === 'ok', 'Worker returned error: ' . json_encode($res));
        $r = $res['result'];
        expectRateLimit($r['unavailable'] === false, 'Worker hit failed closed unexpectedly: ' . json_encode($r));
        $hitsSeen[] = $r['hits'];
        if ($r['allowed']) {
            $allowedCount++;
        } else {
            $blockedCount++;
        }
    }
    sort($hitsSeen);
    expectRateLimit($hitsSeen === [1, 2, 3, 4, 5, 6, 7, 8], 'Lost or duplicate hit values on new key: ' . json_encode($hitsSeen));
    expectRateLimit($allowedCount === 5 && $blockedCount === 3, "Expected 5 allowed and 3 blocked, got allowed={$allowedCount}, blocked={$blockedCount}");
    echo "    -> PASS: Hits strictly [1..8], 0 lost updates, exactly 5 allowed and 3 blocked.\n";

    // =========================================================================
    // TEST 2: Concurrent Hits Against an EXISTING Key (2 pre-seeded + 6 parallel)
    // =========================================================================
    echo "  [TEST 2] Concurrent hits against an EXISTING key (2 pre-seeded + 6 processes, maxAttempts=5)...\n";
    $r1 = $rateLimiter->attempt('test.rl.existing', "existing-{$pid}", 5, 60);
    $r2 = $rateLimiter->attempt('test.rl.existing', "existing-{$pid}", 5, 60);
    expectRateLimit($r1['hits'] === 1 && $r2['hits'] === 2, 'Pre-seed hits failed.');

    @unlink($barrierFile);
    $handles = [];
    for ($i = 0; $i < 6; $i++) {
        $handles[] = spawnRateLimitWorker('hit', 'test.rl.existing', "existing-{$pid}", 5, 60, $barrierFile);
    }
    usleep(300000);
    file_put_contents($barrierFile, 'go');

    $results = array_map('collectRateLimitWorker', $handles);
    $hitsSeen = [];
    $allowedCount = 0;
    foreach ($results as $res) {
        expectRateLimit($res['status'] === 'ok' && $res['result']['unavailable'] === false, 'Existing key worker failed.');
        $hitsSeen[] = $res['result']['hits'];
        if ($res['result']['allowed']) {
            $allowedCount++;
        }
    }
    sort($hitsSeen);
    expectRateLimit($hitsSeen === [3, 4, 5, 6, 7, 8], 'Lost updates on existing key: ' . json_encode($hitsSeen));
    expectRateLimit($allowedCount === 3, "Expected exactly 3 allowed on existing key, got {$allowedCount}.");
    echo "    -> PASS: Hits strictly [3..8], 0 lost updates, exactly 3 allowed.\n";

    // =========================================================================
    // TEST 3: Concurrent Attempts at Exact maxAttempts Boundary (4 pre-seeded, 5 parallel)
    // =========================================================================
    echo "  [TEST 3] Concurrent attempts at maxAttempts boundary (4/5 used, 5 parallel)...\n";
    for ($i = 0; $i < 4; $i++) {
        $rateLimiter->attempt('test.rl.boundary', "boundary-{$pid}", 5, 60);
    }

    @unlink($barrierFile);
    $handles = [];
    for ($i = 0; $i < 5; $i++) {
        $handles[] = spawnRateLimitWorker('hit', 'test.rl.boundary', "boundary-{$pid}", 5, 60, $barrierFile);
    }
    usleep(300000);
    file_put_contents($barrierFile, 'go');

    $results = array_map('collectRateLimitWorker', $handles);
    $allowedCount = 0;
    $hitsSeen = [];
    foreach ($results as $res) {
        expectRateLimit($res['status'] === 'ok' && $res['result']['unavailable'] === false, 'Boundary worker failed.');
        $hitsSeen[] = $res['result']['hits'];
        if ($res['result']['allowed']) {
            $allowedCount++;
        }
    }
    sort($hitsSeen);
    expectRateLimit($hitsSeen === [5, 6, 7, 8, 9], 'Boundary hits unexpected: ' . json_encode($hitsSeen));
    expectRateLimit($allowedCount === 1, "Boundary race permitted {$allowedCount} requests instead of strictly 1!");
    echo "    -> PASS: Exactly 1 request allowed at boundary, 4 blocked.\n";

    // =========================================================================
    // TEST 4: Expiration Boundary Correctness (reset_at <= UNIX_TIMESTAMP() & real clock)
    // =========================================================================
    echo "  [TEST 4] Verifying expiration boundary (<= UNIX_TIMESTAMP()) and real-time window reset...\n";
    // 4a. Exact boundary test: reset_at == UNIX_TIMESTAMP() must reset immediately
    $expiryHash = hash('sha256', "test.rl.expiry|expiry-{$pid}");
    $database->prepare('INSERT INTO rate_limits (rate_key, hits, reset_at) VALUES (:k, 5, UNIX_TIMESTAMP())')
        ->execute(['k' => $expiryHash]);

    $atBoundary = $rateLimiter->attempt('test.rl.expiry', "expiry-{$pid}", 5, 60);
    expectRateLimit($atBoundary['unavailable'] === false && $atBoundary['allowed'] === true && $atBoundary['hits'] === 1,
        'Exact boundary reset_at == UNIX_TIMESTAMP() did not reset hits to 1: ' . json_encode($atBoundary));

    // 4b. Real wall-clock 1-second decay window reset
    $rateLimiter->clear('test.rl.expiry', "expiry-{$pid}");
    $w1 = $rateLimiter->attempt('test.rl.expiry', "expiry-{$pid}", 1, 1);
    $w2 = $rateLimiter->attempt('test.rl.expiry', "expiry-{$pid}", 1, 1);
    expectRateLimit($w1['allowed'] === true && $w2['allowed'] === false, '1-hit window failed to throttle 2nd hit.');

    // Wait until wall clock reaches reset_at
    $sleepUs = max(1100000, (($w1['reset_at'] - time()) * 1000000) + 150000);
    usleep($sleepUs);
    $afterDecay = $rateLimiter->attempt('test.rl.expiry', "expiry-{$pid}", 1, 1);
    expectRateLimit($afterDecay['allowed'] === true && $afterDecay['hits'] === 1,
        'Expired 1s window did not reset hits to 1: ' . json_encode($afterDecay));
    echo "    -> PASS: Exact <= boundary and wall-clock decay reset hits to 1.\n";

    // =========================================================================
    // TEST 5: Cleanup Race Does Not Cause Over-Allowance or Errors
    // =========================================================================
    echo "  [TEST 5] Verifying cleanup() race against concurrent hits (expired & active keys)...\n";
    // 5a. Expired row raced by 4 hits (max=2) and 3 cleanup() calls
    $expCleanupHash = hash('sha256', "test.rl.cleanup_expired|cleanup-exp-{$pid}");
    $database->prepare('INSERT INTO rate_limits (rate_key, hits, reset_at) VALUES (:k, 10, UNIX_TIMESTAMP() - 5)')
        ->execute(['k' => $expCleanupHash]);

    @unlink($barrierFile);
    $hitHandles = [];
    $cleanHandles = [];
    for ($i = 0; $i < 4; $i++) {
        $hitHandles[] = spawnRateLimitWorker('hit', 'test.rl.cleanup_expired', "cleanup-exp-{$pid}", 2, 60, $barrierFile);
    }
    for ($i = 0; $i < 3; $i++) {
        $cleanHandles[] = spawnRateLimitWorker('cleanup', '', '', 2, 60, $barrierFile);
    }
    usleep(300000);
    file_put_contents($barrierFile, 'go');

    $hitResults = array_map('collectRateLimitWorker', $hitHandles);
    $cleanResults = array_map('collectRateLimitWorker', $cleanHandles);

    $allowedInCleanupRace = 0;
    foreach ($hitResults as $res) {
        expectRateLimit($res['status'] === 'ok' && $res['result']['unavailable'] === false,
            'Hit worker failed during cleanup race: ' . json_encode($res));
        if ($res['result']['allowed']) {
            $allowedInCleanupRace++;
        }
    }
    foreach ($cleanResults as $res) {
        expectRateLimit($res['status'] === 'ok', 'Cleanup worker errored: ' . json_encode($res));
    }
    expectRateLimit($allowedInCleanupRace === 2, "Expected 2 allowed in expired cleanup race, got {$allowedInCleanupRace}.");

    // 5b. Active non-expired exhausted row (hits=2, max=2) raced by 3 hits and 3 cleanup() calls
    $rateLimiter->attempt('test.rl.cleanup_active', "cleanup-act-{$pid}", 2, 60);
    $rateLimiter->attempt('test.rl.cleanup_active', "cleanup-act-{$pid}", 2, 60);

    @unlink($barrierFile);
    $hitHandles = [];
    $cleanHandles = [];
    for ($i = 0; $i < 3; $i++) {
        $hitHandles[] = spawnRateLimitWorker('hit', 'test.rl.cleanup_active', "cleanup-act-{$pid}", 2, 60, $barrierFile);
        $cleanHandles[] = spawnRateLimitWorker('cleanup', '', '', 2, 60, $barrierFile);
    }
    usleep(300000);
    file_put_contents($barrierFile, 'go');

    $hitResults = array_map('collectRateLimitWorker', $hitHandles);
    $cleanResults = array_map('collectRateLimitWorker', $cleanHandles);
    foreach ($hitResults as $res) {
        expectRateLimit($res['status'] === 'ok' && $res['result']['unavailable'] === false, 'Active cleanup race hit errored.');
        expectRateLimit($res['result']['allowed'] === false, 'Cleanup allowed bypassed active rate limit!');
    }
    foreach ($cleanResults as $res) {
        expectRateLimit($res['status'] === 'ok', 'Active cleanup worker errored.');
    }
    echo "    -> PASS: Cleanup races produced 0 errors and preserved strict allowance limits.\n";

    // =========================================================================
    // TEST 6: Database Unavailable Remains Fail-Closed
    // =========================================================================
    echo "  [TEST 6] Verifying fail-closed behavior on DB outage...\n";
    $outageLimiter = new RateLimiter(new RateLimit(new TestOutageRateLimitPdo()));
    $outageAttempt = $outageLimiter->attempt('test.rl.outage', '127.0.0.1', 5, 60);
    expectRateLimit($outageAttempt['allowed'] === false && $outageAttempt['unavailable'] === true, 'Outage did not fail closed.');
    expectRateLimit($outageLimiter->tooManyAttempts('test.rl.outage', '127.0.0.1', 5, 60) === true, 'tooManyAttempts did not fail closed.');
    echo "    -> PASS: Database outage strictly fails closed.\n";
} finally {
    $cleanupKeys();
}

echo "\nALL RATELIMITER MULTI-PROCESS CONCURRENCY & BOUNDARY TESTS PASSED!\n";
