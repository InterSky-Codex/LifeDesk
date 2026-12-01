<?php

declare(strict_types=1);

use App\Core\Database;
use App\Database\MigrationSchemaInspector;
use App\Models\User;
use App\Services\UserProvisioningService;

$config = require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/fixtures.php';

// Worker mode for true multi-process overlapping transaction concurrency tests
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--worker=')) {
        runConcurrencyWorker($argv, $config);
        exit(0);
    }
}

function runConcurrencyWorker(array $argv, array $config): void
{
    $options = [
        'worker' => '',
        'target' => '0',
        'timeout' => '10',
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
        $deadline = microtime(true) + 5.0;
        while (!file_exists($options['barrier']) && microtime(true) < $deadline) {
            usleep(5000);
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

    $timeout = max(1, (int) $options['timeout']);
    $pdo->exec("SET SESSION innodb_lock_wait_timeout = {$timeout}");
    $userModel = new User($pdo);
    $targetId = (int) $options['target'];

    $pdo->beginTransaction();
    try {
        if ($options['worker'] === 'demote') {
            $userModel->updateRole($targetId, User::ROLE_REGULAR_USER);
        } elseif ($options['worker'] === 'deactivate') {
            $userModel->updateStatus($targetId, User::STATUS_INACTIVE);
        } else {
            throw new InvalidArgumentException('Unknown worker mode.');
        }

        $pdo->commit();
        echo json_encode(['status' => 'committed', 'target' => $targetId]);
    } catch (DomainException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['status' => 'domain_exception', 'target' => $targetId, 'message' => $e->getMessage()]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode([
            'status' => 'pdo_exception',
            'target' => $targetId,
            'code' => (string) $e->getCode(),
            'message' => $e->getMessage(),
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['status' => 'error', 'target' => $targetId, 'message' => $e->getMessage()]);
    }
}

$database = connectToTestingDatabase($config);
resetTestingDatabaseFixtures($database);
$inspector = new MigrationSchemaInspector();

function expectGate1(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException("Gate 1 Test Failure: {$message}");
    }
}

function spawnWorkerProcess(string $worker, int $targetId, int $timeout, string $barrierFile = ''): array
{
    $cmd = sprintf(
        '%s %s --worker=%s --target=%d --timeout=%d%s',
        escapeshellarg(PHP_BINARY),
        escapeshellarg(__FILE__),
        escapeshellarg($worker),
        $targetId,
        $timeout,
        $barrierFile !== '' ? ' --barrier=' . escapeshellarg($barrierFile) : ''
    );

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $process = proc_open($cmd, $descriptors, $pipes, dirname(__DIR__));
    if (!is_resource($process)) {
        throw new RuntimeException('Failed to spawn concurrency worker process.');
    }
    fclose($pipes[0]);

    return ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
}

function collectWorkerResult(array $handle): array
{
    $stdout = stream_get_contents($handle['stdout']);
    $stderr = stream_get_contents($handle['stderr']);
    fclose($handle['stdout']);
    fclose($handle['stderr']);
    $exitCode = proc_close($handle['process']);

    $decoded = json_decode(trim((string) $stdout), true);
    if (!is_array($decoded)) {
        throw new RuntimeException("Worker returned invalid output (exit {$exitCode}): STDOUT={$stdout} STDERR={$stderr}");
    }

    return $decoded;
}

echo "Starting Gate 1 Verification Tests...\n";

// =========================================================================
// TEST 1: Migration 008 Ledger & Schema Contract Verification
// =========================================================================
echo "  [TEST 1] Verifying Migration 008 ledger and schema contract...\n";
$stmt = $database->query("SELECT migration, batch FROM migrations WHERE migration = '20261129_008_update_users_status_enum'");
$migrationRecord = $stmt->fetch(PDO::FETCH_ASSOC);
expectGate1($migrationRecord !== false, 'Migration 008 is not recorded in migrations ledger.');
expectGate1((int) $migrationRecord['batch'] >= 1, 'Migration 008 batch number is invalid.');

$m008 = require dirname(__DIR__) . '/database/migrations/20261129_008_update_users_status_enum.php';
$inspector->assertSchema($database, $m008['schema']);

$actualUsers = $inspector->tableSchema($database, 'users');
$statusCol = $actualUsers['columns']['status'];
expectGate1($statusCol['type'] === "enum('pending','active','rejected','inactive')", 'Status column type is not expanded enum.');
expectGate1($statusCol['default'] === 'active', 'Status column default is not active.');
expectGate1($statusCol['nullable'] === 'NO', 'Status column is nullable.');

$pwdCol = $actualUsers['columns']['password_hash'];
expectGate1($pwdCol['type'] === 'varchar(255)', 'Password hash column type is not varchar(255).');
expectGate1($pwdCol['nullable'] === 'NO', 'Password hash column is nullable.');
echo "    -> PASS: Schema and ledger match contract.\n";

// =========================================================================
// TEST 2: Existing 5 Users Preserved Intact
// =========================================================================
echo "  [TEST 2] Verifying 5 baseline users are intact...\n";
$usersStmt = $database->query('SELECT id, role, status FROM users ORDER BY id ASC');
$existingUsers = $usersStmt->fetchAll(PDO::FETCH_ASSOC);
expectGate1(count($existingUsers) === 5, 'Baseline user count is not 5.');
expectGate1((int) $existingUsers[0]['id'] === 10 && $existingUsers[0]['role'] === 'administrator' && $existingUsers[0]['status'] === 'active', 'Admin user (ID 10) not intact.');
for ($i = 1; $i <= 4; $i++) {
    expectGate1((int) $existingUsers[$i]['id'] === (10 + $i) && $existingUsers[$i]['role'] === 'regular_user' && $existingUsers[$i]['status'] === 'active', "Regular user {$i} not intact.");
}
echo "    -> PASS: All 5 baseline users intact.\n";

$userModel = new User($database);
$testUserIds = [];
$barrierFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lifedesk_gate1_barrier_' . getmypid() . '.tmp';

try {
    // =====================================================================
    // TEST 3: Transaction Enforcement on Mutations
    // =====================================================================
    echo "  [TEST 3] Verifying transaction requirement on mutations (LogicException)...\n";
    foreach ([
        fn() => $userModel->updateRole(10, User::ROLE_REGULAR_USER),
        fn() => $userModel->updateStatus(10, User::STATUS_INACTIVE),
        fn() => $userModel->mutateRoleOrStatus(10, newRole: User::ROLE_REGULAR_USER),
        fn() => $userModel->approvePendingUser(11),
        fn() => $userModel->rejectPendingUser(11),
        fn() => $userModel->reopenRejectedUser(11),
    ] as $call) {
        try {
            $call();
            expectGate1(false, 'Mutation succeeded outside transaction.');
        } catch (LogicException $e) {
            expectGate1(str_contains($e->getMessage(), 'active transaction'), 'Unexpected LogicException message: ' . $e->getMessage());
        }
    }
    echo "    -> PASS: LogicException enforced on all mutations outside transaction.\n";

    // =====================================================================
    // TEST 4: Last Active Administrator Invariant Enforcement
    // =====================================================================
    echo "  [TEST 4] Verifying last active administrator invariant protection...\n";
    foreach ([
        fn() => $userModel->updateRole(10, User::ROLE_REGULAR_USER),
        fn() => $userModel->updateStatus(10, User::STATUS_INACTIVE),
        fn() => $userModel->updateStatus(10, User::STATUS_REJECTED),
        fn() => $userModel->updateStatus(10, User::STATUS_PENDING),
    ] as $call) {
        $database->beginTransaction();
        try {
            $call();
            expectGate1(false, 'Last active administrator mutation succeeded.');
        } catch (DomainException $e) {
            expectGate1(str_contains($e->getMessage(), 'last active administrator'), 'Unexpected message: ' . $e->getMessage());
        } finally {
            $database->rollBack();
        }
    }
    echo "    -> PASS: Last active administrator cannot be demoted or deactivated.\n";

    // =====================================================================
    // TEST 5: User Lifecycle (Create Pending -> Approve -> Reject -> Reopen)
    // =====================================================================
    echo "  [TEST 5] Verifying user lifecycle transitions...\n";
    $rawPassword = 'Password123!Secure';
    $passwordHash = password_hash($rawPassword, PASSWORD_DEFAULT);
    $pendingId = $userModel->createPendingUser(
        'Pending Applicant',
        'applicant@example.com',
        $passwordHash
    );
    $testUserIds[] = $pendingId;

    $pendingUser = $userModel->findById($pendingId);
    expectGate1($pendingUser['status'] === User::STATUS_PENDING, 'New user status is not pending.');
    expectGate1($pendingUser['role'] === User::ROLE_REGULAR_USER, 'New user role is not regular_user.');
    expectGate1($userModel->findActiveById($pendingId) === null, 'findActiveById returned pending user.');

    $database->beginTransaction();
    try {
        $userModel->reopenRejectedUser($pendingId);
        expectGate1(false, 'reopenRejectedUser succeeded on pending user.');
    } catch (DomainException $e) {
        expectGate1(str_contains($e->getMessage(), 'Only rejected users'), 'Unexpected message when reopening pending user.');
    } finally {
        $database->rollBack();
    }

    $database->beginTransaction();
    $userModel->approvePendingUser($pendingId);
    $database->commit();

    $approvedUser = $userModel->findById($pendingId);
    expectGate1($approvedUser['status'] === User::STATUS_ACTIVE, 'Approved user status is not active.');
    expectGate1($userModel->findActiveById($pendingId) !== null, 'findActiveById returned null for approved user.');

    $database->beginTransaction();
    try {
        $userModel->approvePendingUser($pendingId);
        expectGate1(false, 'approvePendingUser succeeded on already active user.');
    } catch (DomainException $e) {
        expectGate1(str_contains($e->getMessage(), 'Only pending users'), 'Unexpected message when approving active user.');
    } finally {
        $database->rollBack();
    }

    $database->beginTransaction();
    $userModel->updateStatus($pendingId, User::STATUS_PENDING);
    $database->commit();

    $database->beginTransaction();
    $userModel->rejectPendingUser($pendingId);
    $database->commit();

    $rejectedUser = $userModel->findByEmail('applicant@example.com');
    expectGate1($rejectedUser['status'] === User::STATUS_REJECTED, 'Rejected user status is not rejected.');
    expectGate1($rejectedUser['password_hash'] === $passwordHash, 'Password hash was altered or nulled during rejection.');
    expectGate1(password_verify($rawPassword, $rejectedUser['password_hash']), 'Password hash is no longer verifiable after rejection.');
    expectGate1($userModel->findActiveById($pendingId) === null, 'findActiveById returned rejected user.');

    $database->beginTransaction();
    $userModel->reopenRejectedUser($pendingId);
    $database->commit();

    $reopenedUser = $userModel->findById($pendingId);
    expectGate1($reopenedUser['status'] === User::STATUS_PENDING, 'Reopened user status is not pending.');
    echo "    -> PASS: Lifecycle transitions (pending -> active, pending -> rejected -> pending) verified.\n";

    // =====================================================================
    // TEST 6: Promotion and Demotion with Multiple Administrators
    // =====================================================================
    echo "  [TEST 6] Verifying promotion and demotion when multiple admins exist...\n";
    $database->beginTransaction();
    $userModel->updateRole(11, User::ROLE_ADMINISTRATOR);
    $database->commit();

    expectGate1($userModel->findById(11)['role'] === User::ROLE_ADMINISTRATOR, 'User 11 promotion failed.');

    $database->beginTransaction();
    $userModel->updateRole(10, User::ROLE_REGULAR_USER);
    $database->commit();

    expectGate1($userModel->findById(10)['role'] === User::ROLE_REGULAR_USER, 'User 10 demotion failed when 2 admins existed.');

    $database->beginTransaction();
    try {
        $userModel->updateRole(11, User::ROLE_REGULAR_USER);
        expectGate1(false, 'Demoting last remaining administrator user 11 succeeded.');
    } catch (DomainException $e) {
        expectGate1(str_contains($e->getMessage(), 'last active administrator'), 'Unexpected exception when demoting user 11.');
    } finally {
        $database->rollBack();
    }

    $database->beginTransaction();
    $userModel->updateRole(10, User::ROLE_ADMINISTRATOR);
    $userModel->updateRole(11, User::ROLE_REGULAR_USER);
    $database->commit();
    echo "    -> PASS: Multi-admin promotion, demotion, and last-admin invariant verified.\n";

    // =====================================================================
    // TEST 7: Metrics Count with All Statuses
    // =====================================================================
    echo "  [TEST 7] Verifying countMetrics with all statuses...\n";
    $metrics = $userModel->countMetrics();
    expectGate1(isset($metrics['total'], $metrics['active'], $metrics['inactive'], $metrics['pending'], $metrics['rejected']), 'Metrics missing required keys.');
    expectGate1($metrics['active'] === 5 && $metrics['pending'] === 1 && $metrics['total'] === 6, 'Metrics counts mismatch.');
    echo "    -> PASS: Metrics correctly aggregate all statuses.\n";

    // =====================================================================
    // TEST 8: Administrator Provisioning Non-CLI Enforcement (GAP-03)
    // =====================================================================
    echo "  [TEST 8] Verifying non-CLI administrator provisioning restrictions (GAP-03)...\n";
    $webUserModel = new User($database, 'fpm-fcgi');
    $webProvisioning = new UserProvisioningService($webUserModel, 'fpm-fcgi');

    $adminBlockedViaCreateActiveAdmin = false;
    try {
        $webUserModel->createActiveAdministrator('Web Admin', 'web-admin@example.invalid', $passwordHash);
    } catch (DomainException $e) {
        $adminBlockedViaCreateActiveAdmin = str_contains($e->getMessage(), 'command line');
    }
    expectGate1($adminBlockedViaCreateActiveAdmin, 'createActiveAdministrator did not block non-CLI SAPI.');

    $adminBlockedViaCreateActiveUser = false;
    try {
        $webUserModel->createActiveUser('Web Admin 2', 'web-admin2@example.invalid', $passwordHash, User::ROLE_ADMINISTRATOR);
    } catch (DomainException $e) {
        $adminBlockedViaCreateActiveUser = str_contains($e->getMessage(), 'command line');
    }
    expectGate1($adminBlockedViaCreateActiveUser, 'createActiveUser did not block administrator creation in non-CLI SAPI.');

    $adminBlockedViaProvisioningService = false;
    try {
        $webProvisioning->createActiveAdministrator('Web Admin 3', 'web-admin3@example.invalid', 'VerySecurePassword123!');
    } catch (DomainException $e) {
        $adminBlockedViaProvisioningService = str_contains($e->getMessage(), 'command line');
    }
    expectGate1($adminBlockedViaProvisioningService, 'UserProvisioningService::createActiveAdministrator did not block non-CLI SAPI.');
    echo "    -> PASS: Non-CLI administrator provisioning strictly blocked.\n";

    // =====================================================================
    // TEST 9: True Overlapping Concurrency Tests (Dual OS Processes / Independent PDOs)
    // =====================================================================
    echo "  [TEST 9] Verifying true overlapping concurrency across independent PDO connections...\n";

    // Prepare 2 active administrators (ID 10 and ID 12)
    $database->beginTransaction();
    $userModel->updateRole(12, User::ROLE_ADMINISTRATOR);
    $database->commit();

    $adminCount = (int) $database->query("SELECT COUNT(*) FROM users WHERE role = 'administrator' AND status = 'active'")->fetchColumn();
    expectGate1($adminCount === 2, 'Setup of 2 active admins failed.');

    // 9A: Lock Wait Timeout Proof with overlapping transactions (fixing GAP-02 typo & assertion)
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $config['database']['host'],
        $config['database']['port'],
        $config['database']['database'],
        $config['database']['charset']
    );
    $pdoOptions = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => false,
    ];
    $pdo1 = new PDO($dsn, $config['database']['username'], $config['database']['password'], $pdoOptions);
    $pdo2 = new PDO($dsn, $config['database']['username'], $config['database']['password'], $pdoOptions);
    expectGate1($pdo1 !== $pdo2, 'PDO connections are not distinct instances.');

    $userModel1 = new User($pdo1);
    $userModel2 = new User($pdo2);

    $pdo1->beginTransaction();
    $userModel1->updateRole(10, User::ROLE_REGULAR_USER); // holds lock on 10 and 12

    $pdo2->exec('SET SESSION innodb_lock_wait_timeout = 2');
    $pdo2->beginTransaction();
    $pdo2Blocked = false;
    try {
        $userModel2->updateRole(12, User::ROLE_REGULAR_USER);
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), '1205') || str_contains($e->getMessage(), 'Lock wait timeout')) {
            $pdo2Blocked = true;
        } else {
            throw $e;
        }
    } finally {
        if ($pdo2->inTransaction()) {
            $pdo2->rollBack();
        }
        $pdo1->rollBack();
    }
    expectGate1($pdo2Blocked === true, 'Overlapping lock wait timeout was not triggered on second PDO connection.');

    // 9B: True Overlapping Transactions (Parent holds uncommitted lock while Child blocks, then Parent commits)
    $pdo1->beginTransaction();
    $userModel1->updateRole(10, User::ROLE_REGULAR_USER); // uncommitted!

    $childHandle = spawnWorkerProcess('demote', 12, 10);
    // Give child process 400ms to connect, start transaction, and block on InnoDB FOR UPDATE lock
    usleep(400000);
    $statusWhileParentOpen = proc_get_status($childHandle['process']);
    expectGate1($statusWhileParentOpen['running'] === true, 'Child process did not block on overlapping transaction lock.');

    // Now commit parent while child is actively waiting on the lock
    $pdo1->commit();

    $childResult = collectWorkerResult($childHandle);
    expectGate1(
        $childResult['status'] === 'domain_exception' && str_contains($childResult['message'], 'last active administrator'),
        'Overlapping child transaction did not enforce last active administrator invariant after parent commit: ' . json_encode($childResult)
    );

    // Restore 2 active admins (10 and 12) for 9C
    $pdo1->beginTransaction();
    $userModel1->updateRole(10, User::ROLE_ADMINISTRATOR);
    $pdo1->commit();

    // 9C: Simultaneous Dual-Process Race (one demoting 10, one deactivating 12)
    @unlink($barrierFile);
    $workerA = spawnWorkerProcess('demote', 10, 10, $barrierFile);
    $workerB = spawnWorkerProcess('deactivate', 12, 10, $barrierFile);
    // Give both processes time to boot PHP and wait at the barrier
    usleep(250000);
    // Release both processes simultaneously
    file_put_contents($barrierFile, 'go');

    $resultA = collectWorkerResult($workerA);
    $resultB = collectWorkerResult($workerB);

    $committedCount = ($resultA['status'] === 'committed' ? 1 : 0) + ($resultB['status'] === 'committed' ? 1 : 0);
    $domainRejectedCount = ($resultA['status'] === 'domain_exception' ? 1 : 0) + ($resultB['status'] === 'domain_exception' ? 1 : 0);

    expectGate1(
        $committedCount === 1 && $domainRejectedCount === 1,
        'Simultaneous race must allow exactly 1 commit and reject 1 with DomainException. Results: '
        . json_encode([$resultA, $resultB])
    );

    $remainingActiveAdmins = (int) $database->query("SELECT COUNT(*) FROM users WHERE role = 'administrator' AND status = 'active'")->fetchColumn();
    expectGate1($remainingActiveAdmins === 1, "Expected exactly 1 remaining active administrator, found {$remainingActiveAdmins}.");

    echo "    -> PASS: Overlapping multi-process transactions serialized properly; exactly 1 succeeded and 1 active administrator preserved.\n";
} finally {
    if (file_exists($barrierFile)) {
        @unlink($barrierFile);
    }

    // Always restore baseline users 10-14 to exact initial state and delete any temp users
    if (isset($pdo1) && $pdo1 instanceof PDO && $pdo1->inTransaction()) {
        $pdo1->rollBack();
    }
    if (isset($pdo2) && $pdo2 instanceof PDO && $pdo2->inTransaction()) {
        $pdo2->rollBack();
    }
    if ($database->inTransaction()) {
        $database->rollBack();
    }

    if ($testUserIds !== []) {
        $placeholders = implode(',', array_fill(0, count($testUserIds), '?'));
        $delStmt = $database->prepare("DELETE FROM users WHERE id IN ({$placeholders})");
        $delStmt->execute($testUserIds);
    }

    $database->exec("UPDATE users SET role = 'administrator', status = 'active' WHERE id = 10");
    $database->exec("UPDATE users SET role = 'regular_user', status = 'active' WHERE id IN (11, 12, 13, 14)");
    echo "Cleanup completed: temporary users removed and baseline users 10-14 restored.\n";
}

// Final verification: exactly original 5 users exist and in original state
$finalUsers = $database->query('SELECT id, name, email, role, status FROM users ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
expectGate1(count($finalUsers) === 5, 'Final user count is not 5.');
expectGate1((int) $finalUsers[0]['id'] === 10 && $finalUsers[0]['role'] === 'administrator' && $finalUsers[0]['status'] === 'active', 'User 10 not in original state.');
for ($i = 1; $i <= 4; $i++) {
    expectGate1((int) $finalUsers[$i]['id'] === (10 + $i) && $finalUsers[$i]['role'] === 'regular_user' && $finalUsers[$i]['status'] === 'active', "User " . (10 + $i) . " not in original state.");
}

echo "\nALL GATE 1 VERIFICATION TESTS PASSED SUCCESSFULLY!\n";
