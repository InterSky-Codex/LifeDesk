<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\RegistrationController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Exceptions\DuplicateEmailException;
use App\Helpers\Csrf;
use App\Helpers\Flash;
use App\Models\AuditLog;
use App\Models\RateLimit;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\AuthService;
use App\Services\RateLimiter;
use App\Services\UserRegistrationService;

$config = require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/fixtures.php';
$database = connectToTestingDatabase($config);
resetTestingDatabaseFixtures($database);

Session::start($config['app']['session']);
ob_start();

function expectGate2(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException("Gate 2 Test Failure: {$message}");
    }
}

final class UnavailableRateLimitDatabase extends PDO
{
    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new PDOException('Simulated database outage during rate limiting.');
    }
}

final class FailingRegistrationAuditPdo extends PDO
{
    public function __construct(private readonly PDO $inner)
    {
    }

    public function beginTransaction(): bool
    {
        return $this->inner->beginTransaction();
    }

    public function commit(): bool
    {
        return $this->inner->commit();
    }

    public function rollBack(): bool
    {
        return $this->inner->rollBack();
    }

    public function inTransaction(): bool
    {
        return $this->inner->inTransaction();
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'INSERT INTO audit_logs')) {
            throw new PDOException('Simulated audit_logs insertion failure during registration.');
        }

        return $this->inner->prepare($query, $options);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return $this->inner->lastInsertId($name);
    }
}

echo "Starting Gate 2 Public Registration Tests...\n";

$router = new Router();
$registerRoutes = require dirname(__DIR__) . '/routes/web.php';
$registerRoutes($router, $config, $database);

$users = new User($database);
$auth = new AuthService($users);
$auditLogs = new AuditLog($database);
$auditService = new AuditLogService($auditLogs);
$rateLimitModel = new RateLimit($database);
$rateLimiter = new RateLimiter($rateLimitModel);
$registrationService = new UserRegistrationService($database, $users, $auditService);

$testIp = '198.51.100.42';
$testEmails = [
    'gate2-applicant@testgate2.invalid',
    'gate2-csrf@testgate2.invalid',
    'gate2-invalid@testgate2.invalid',
    'gate2-ratelimit@testgate2.invalid',
    'gate2-outage@testgate2.invalid',
    'gate2-direct1062@testgate2.invalid',
    'gate2-audit-rollback@testgate2.invalid',
];
$createdUserIds = [];

$cleanup = static function () use ($database, $rateLimiter, $testIp, $testEmails): void {
    $_GET = [];
    $_POST = [];
    $_SESSION = [];
    unset($_SERVER['REMOTE_ADDR']);

    $rateLimiter->clear('register.ip', $testIp);

    foreach ($testEmails as $email) {
        $stmt = $database->prepare('SELECT id FROM users WHERE email = :email');
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($row) && isset($row['id'])) {
            $delAudit = $database->prepare("DELETE FROM audit_logs WHERE target_type = 'user' AND target_id = :target_id");
            $delAudit->execute(['target_id' => $row['id']]);
        }

        $delUser = $database->prepare('DELETE FROM users WHERE email = :email');
        $delUser->execute(['email' => $email]);
    }
};

$cleanup();

try {
    $_SERVER['REMOTE_ADDR'] = $testIp;

    // =========================================================================
    // TEST 1: Public Registration Page Accessible (GET /register)
    // =========================================================================
    echo "  [TEST 1] Verifying GET /register renders public registration form...\n";
    $getRegister = $router->dispatch(new Request('GET', '/register'));
    expectGate2($getRegister->statusCode() === 200, 'GET /register did not return 200.');
    $html = $getRegister->content();
    expectGate2(str_contains($html, 'Create account'), 'Register page missing heading.');
    expectGate2(str_contains($html, 'name="_token"'), 'Register page missing CSRF field.');
    expectGate2(str_contains($html, 'name="name"'), 'Register page missing name field.');
    expectGate2(str_contains($html, 'name="email"'), 'Register page missing email field.');
    expectGate2(str_contains($html, 'name="password"'), 'Register page missing password field.');
    expectGate2(str_contains($html, 'name="password_confirmation"'), 'Register page missing confirmation field.');
    echo "    -> PASS: GET /register renders correctly.\n";

    // =========================================================================
    // TEST 2: Protected Workspace Modules Blocked Before Sign-in / Activation
    // =========================================================================
    echo "  [TEST 2] Verifying private modules remain blocked for unauthenticated visitors...\n";
    foreach (['/notes', '/calendar', '/finance', '/documentation', '/tasks', '/dashboard'] as $protectedPath) {
        $resp = $router->dispatch(new Request('GET', $protectedPath));
        expectGate2($resp->statusCode() === 302 && $resp->header('Location') === '/login', "Protected path {$protectedPath} was accessible without active login.");
    }
    echo "    -> PASS: All private modules redirect to /login.\n";

    // =========================================================================
    // TEST 3: Successful Registration, Server-Assigned Role/Status, Audit Log
    // =========================================================================
    echo "  [TEST 3] Verifying successful registration, role/status enforcement, and audit log...\n";
    $rawPassword = 'Correct-Horse-Battery-Staple-2026!';
    $_POST = [
        '_token' => Csrf::token(),
        'name' => '  Gate Two Applicant  ',
        'email' => '  Gate2-Applicant@TestGate2.INVALID  ',
        'password' => $rawPassword,
        'password_confirmation' => $rawPassword,
        // Attempt privilege & status escalation tampering:
        'role' => 'administrator',
        'status' => 'active',
    ];
    $postSuccess = $router->dispatch(new Request('POST', '/register'));
    expectGate2($postSuccess->statusCode() === 302, 'Successful POST /register did not redirect (got ' . $postSuccess->statusCode() . ').');
    expectGate2($postSuccess->header('Location') === '/register/pending', 'Successful POST /register did not redirect to /register/pending.');

    $createdUser = $users->findByEmail('gate2-applicant@testgate2.invalid');
    expectGate2($createdUser !== null, 'Registered user not found in database.');
    $createdUserIds[] = $createdUser['id'];
    expectGate2($createdUser['name'] === 'Gate Two Applicant', 'User name was not trimmed.');
    expectGate2($createdUser['email'] === 'gate2-applicant@testgate2.invalid', 'User email was not normalized.');
    expectGate2($createdUser['role'] === User::ROLE_REGULAR_USER, 'Role tampering succeeded or role is not regular_user.');
    expectGate2($createdUser['status'] === User::STATUS_PENDING, 'Status tampering succeeded or status is not pending.');
    expectGate2($createdUser['password_hash'] !== $rawPassword, 'Plaintext password was stored.');
    expectGate2(password_verify($rawPassword, $createdUser['password_hash']), 'Stored password hash is not verifiable.');

    // Verify GET /register/pending displays awaiting approval message
    $pendingPage = $router->dispatch(new Request('GET', '/register/pending'));
    expectGate2($pendingPage->statusCode() === 200, 'GET /register/pending did not return 200.');
    expectGate2(str_contains($pendingPage->content(), 'awaiting administrator approval'), 'Pending notice page missing expected message.');

    // Verify audit log recorded user.registered without password or hash
    $auditStmt = $database->prepare("SELECT actor_id, action, target_type, target_id, details, ip_address FROM audit_logs WHERE target_type = 'user' AND target_id = :target_id");
    $auditStmt->execute(['target_id' => $createdUser['id']]);
    $auditRow = $auditStmt->fetch(PDO::FETCH_ASSOC);
    expectGate2($auditRow !== false, 'Audit log entry for user.registered was not created.');
    expectGate2($auditRow['actor_id'] === null, 'Public registration audit log must have NULL actor_id.');
    expectGate2($auditRow['action'] === 'user.registered', 'Audit log action is not user.registered.');
    expectGate2($auditRow['ip_address'] === $testIp, 'Audit log IP address mismatch.');
    $detailsJson = (string) ($auditRow['details'] ?? '');
    expectGate2(!str_contains($detailsJson, $rawPassword), 'Plaintext password leaked into audit log details!');
    expectGate2(!str_contains($detailsJson, $createdUser['password_hash']), 'Password hash leaked into audit log details!');
    $details = json_decode($detailsJson, true);
    expectGate2(($details['role'] ?? null) === 'regular_user' && ($details['status'] ?? null) === 'pending', 'Audit log details missing role/status.');
    expectGate2(($details['email_domain'] ?? null) === 'testgate2.invalid', 'Audit log details missing email_domain.');
    echo "    -> PASS: Registration stored regular_user + pending, pending page rendered, audit log clean.\n";

    // =========================================================================
    // TEST 4: Duplicate Email Handling (MySQL 1062 on users_email_unique)
    // =========================================================================
    echo "  [TEST 4] Verifying duplicate email handling and non-leakage...\n";
    $_POST = [
        '_token' => Csrf::token(),
        'name' => 'Duplicate Applicant',
        'email' => 'GATE2-APPLICANT@TESTGATE2.INVALID',
        'password' => 'Different-Password-2026!',
        'password_confirmation' => 'Different-Password-2026!',
    ];
    $dupResponse = $router->dispatch(new Request('POST', '/register'));
    expectGate2($dupResponse->statusCode() === 302 && $dupResponse->header('Location') === '/register', 'Duplicate registration did not redirect back to /register.');

    $dupPage = $router->dispatch(new Request('GET', '/register'));
    $dupContent = $dupPage->content();
    expectGate2(str_contains($dupContent, 'Unable to complete registration with that email address.'), 'Duplicate email error message missing.');
    expectGate2(!str_contains($dupContent, 'pending') || str_contains($dupContent, 'require administrator approval before sign-in'), 'Account status leaked in duplicate error.');
    expectGate2(!str_contains($dupContent, 'Different-Password-2026!'), 'Password leaked back into form!');

    // Verify User::createPendingUser throws DuplicateEmailException specifically on 1062 users_email_unique
    $dupThrown = false;
    try {
        $users->createPendingUser('Direct Dup', 'gate2-applicant@testgate2.invalid', password_hash('ValidPassword123!', PASSWORD_DEFAULT));
    } catch (DuplicateEmailException) {
        $dupThrown = true;
    }
    expectGate2($dupThrown, 'User::createPendingUser did not throw DuplicateEmailException on duplicate email.');
    echo "    -> PASS: Duplicate email handled specifically without leaking account status or passwords.\n";

    // =========================================================================
    // TEST 5: Server-Side Validation (Invalid Name, Email, Short Password, Mismatch)
    // =========================================================================
    echo "  [TEST 5] Verifying strict server-side input validation...\n";
    $_POST = [
        '_token' => Csrf::token(),
        'name' => '   ',
        'email' => 'not-an-email',
        'password' => 'short123',
        'password_confirmation' => 'different123',
    ];
    $invalidResponse = $router->dispatch(new Request('POST', '/register'));
    expectGate2($invalidResponse->statusCode() === 302 && $invalidResponse->header('Location') === '/register', 'Invalid registration did not redirect back to /register.');

    // Verify passwords are never stored in session flash
    $sessionSerialized = json_encode($_SESSION);
    expectGate2(!str_contains((string) $sessionSerialized, 'short123'), 'Password was saved into session!');
    expectGate2(!str_contains((string) $sessionSerialized, 'different123'), 'Password confirmation was saved into session!');

    $invalidPage = $router->dispatch(new Request('GET', '/register'));
    $invalidHtml = $invalidPage->content();
    expectGate2(str_contains($invalidHtml, 'Enter a valid name up to 120 characters.'), 'Name validation error missing.');
    expectGate2(str_contains($invalidHtml, 'Enter a valid email address.'), 'Email validation error missing.');
    expectGate2(str_contains($invalidHtml, 'Password must contain at least 12 characters.'), 'Password length validation error missing.');
    expectGate2(str_contains($invalidHtml, 'Password confirmation does not match.'), 'Simultaneous confirmation mismatch error missing alongside short password!');

    // Verify password mismatch error specifically
    $_POST = [
        '_token' => Csrf::token(),
        'name' => 'Valid Name',
        'email' => 'gate2-invalid@testgate2.invalid',
        'password' => 'Valid-Password-1234',
        'password_confirmation' => 'Mismatch-Password-1234',
    ];
    $mismatchResp = $router->dispatch(new Request('POST', '/register'));
    expectGate2($mismatchResp->statusCode() === 302 && $mismatchResp->header('Location') === '/register', 'Mismatch did not redirect back.');
    $mismatchPage = $router->dispatch(new Request('GET', '/register'));
    expectGate2(str_contains($mismatchPage->content(), 'Password confirmation does not match.'), 'Password confirmation mismatch error missing.');
    expectGate2($users->findByEmail('gate2-invalid@testgate2.invalid') === null, 'Invalid registration created a user record.');
    echo "    -> PASS: Server-side validation rejects all invalid inputs safely.\n";

    // =========================================================================
    // TEST 6: CSRF Protection on POST /register
    // =========================================================================
    echo "  [TEST 6] Verifying CSRF failure protection...\n";
    $_POST = [
        '_token' => 'forged-or-invalid-token',
        'name' => 'Csrf Test',
        'email' => 'gate2-csrf@testgate2.invalid',
        'password' => 'Valid-Password-1234',
        'password_confirmation' => 'Valid-Password-1234',
    ];
    $csrfResp = $router->dispatch(new Request('POST', '/register'));
    expectGate2($csrfResp->statusCode() === 419, 'Invalid CSRF token did not return 419 (got ' . $csrfResp->statusCode() . ').');
    expectGate2($users->findByEmail('gate2-csrf@testgate2.invalid') === null, 'User was created despite CSRF failure.');
    echo "    -> PASS: CSRF failure rejected with 419.\n";

    // =========================================================================
    // TEST 7: Rate Limiter Enforcement (429) & Fail-Closed Outage Handling (503)
    // =========================================================================
    echo "  [TEST 7] Verifying atomic rate limiter throttling and fail-closed behavior...\n";
    // Already consumed 4 attempts on $testIp (Tests 3, 4, 5a, 5b; Test 6 failed CSRF before rate limiter)
    // 5th attempt allowed (let's use invalid input so no extra user row needed, or valid)
    $_POST = [
        '_token' => Csrf::token(),
        'name' => 'Valid Name',
        'email' => 'not-valid',
        'password' => 'Valid-Password-1234',
        'password_confirmation' => 'Valid-Password-1234',
    ];
    $fifthResp = $router->dispatch(new Request('POST', '/register'));
    expectGate2($fifthResp->statusCode() === 302, 'Fifth attempt should still pass rate limit.');

    // 6th attempt MUST hit 429 Too Many Requests
    $_POST = [
        '_token' => Csrf::token(),
        'name' => 'Rate Limited User',
        'email' => 'gate2-ratelimit@testgate2.invalid',
        'password' => 'Valid-Password-1234',
        'password_confirmation' => 'Valid-Password-1234',
    ];
    $sixthResp = $router->dispatch(new Request('POST', '/register'));
    expectGate2($sixthResp->statusCode() === 429, 'Sixth attempt did not return 429 Too Many Requests (got ' . $sixthResp->statusCode() . ').');
    expectGate2(str_contains($sixthResp->content(), 'Too many registration attempts.'), '429 response missing throttle message.');
    expectGate2($users->findByEmail('gate2-ratelimit@testgate2.invalid') === null, 'Rate-limited request created a user.');

    // Fail-closed test: simulate database outage in RateLimit
    $unavailableRateLimiter = new RateLimiter(new RateLimit(new UnavailableRateLimitDatabase()));
    $failClosedAttempt = $unavailableRateLimiter->attempt('register.ip', $testIp, 5, 900);
    expectGate2($failClosedAttempt['allowed'] === false && $failClosedAttempt['unavailable'] === true, 'RateLimiter::attempt did not fail closed on storage failure.');
    expectGate2($unavailableRateLimiter->tooManyAttempts('register.ip', $testIp, 5, 900) === true, 'RateLimiter::tooManyAttempts did not fail closed on storage failure.');

    $outageController = new RegistrationController($auth, $registrationService, $unavailableRateLimiter);
    $_POST = [
        '_token' => Csrf::token(),
        'name' => 'Outage User',
        'email' => 'gate2-outage@testgate2.invalid',
        'password' => 'Valid-Password-1234',
        'password_confirmation' => 'Valid-Password-1234',
    ];
    $outageResp = $outageController->register(new Request('POST', '/register'));
    expectGate2($outageResp->statusCode() === 503, 'Fail-closed registration controller did not return 503 during rate-limit storage outage.');
    expectGate2($users->findByEmail('gate2-outage@testgate2.invalid') === null, 'Outage request bypassed fail-closed rate limiter and created user.');
    echo "    -> PASS: Rate limiting (429) and fail-closed outage blocking (503) verified.\n";

    // =========================================================================
    // TEST 8: Pending & Rejected Accounts Cannot Log In or Access Protected Routes
    // =========================================================================
    echo "  [TEST 8] Verifying pending and rejected accounts cannot log in...\n";
    $authController = new AuthController($auth);

    // 8a. Pending login via AuthService & AuthController
    expectGate2(
        $auth->attempt('gate2-applicant@testgate2.invalid', $rawPassword) === false,
        'AuthService::attempt permitted a pending user to log in!'
    );
    $_POST = [
        '_token' => Csrf::token(),
        'email' => 'gate2-applicant@testgate2.invalid',
        'password' => $rawPassword,
    ];
    $pendingLoginResp = $authController->login(new Request('POST', '/login'));
    expectGate2($pendingLoginResp->statusCode() === 302 && $pendingLoginResp->header('Location') === '/login', 'Pending login did not redirect back to /login.');
    expectGate2($auth->user() === null, 'Pending user received an authenticated session.');
    expectGate2(Session::get('auth_error') === 'Invalid email or password.', 'Login error message leaked pending status.');

    // 8b. Reject pending user -> password_hash untouched, rejected login still blocked
    $database->beginTransaction();
    $users->rejectPendingUser($createdUser['id']);
    $database->commit();

    $rejectedUser = $users->findByEmail('gate2-applicant@testgate2.invalid');
    expectGate2($rejectedUser['status'] === User::STATUS_REJECTED, 'User status did not become rejected.');
    expectGate2($rejectedUser['password_hash'] === $createdUser['password_hash'], 'Password hash was modified on rejection!');
    expectGate2(password_verify($rawPassword, $rejectedUser['password_hash']), 'Password hash no longer verifiable after rejection.');
    expectGate2(
        $auth->attempt('gate2-applicant@testgate2.invalid', $rawPassword) === false,
        'AuthService::attempt permitted a rejected user to log in!'
    );

    // Confirm protected workspace routes still deny access
    foreach (['/notes', '/calendar', '/finance', '/documentation'] as $protectedPath) {
        $resp = $router->dispatch(new Request('GET', $protectedPath));
        expectGate2($resp->statusCode() === 302 && $resp->header('Location') === '/login', "Pending/rejected session reached {$protectedPath}.");
    }
    echo "    -> PASS: Pending and rejected accounts blocked from login and workspace routes; password hash intact.\n";

    // =========================================================================
    // TEST 9: Registration Audit-Log Failure Atomic Rollback
    // =========================================================================
    echo "  [TEST 9] Verifying registration rolls back user creation if audit log write fails...\n";
    $rollbackPassword = 'Rollback-Password-Secure-2026!';
    $failingAuditPdo = new FailingRegistrationAuditPdo($database);
    $failingRegUsers = new User($failingAuditPdo);
    $failingRegAudit = new AuditLogService(new AuditLog($failingAuditPdo));
    $failingRegService = new UserRegistrationService($failingAuditPdo, $failingRegUsers, $failingRegAudit);

    $serviceThrew = false;
    try {
        $failingRegService->register([
            'name' => 'Rollback Applicant',
            'email' => 'gate2-audit-rollback@testgate2.invalid',
            'password' => $rollbackPassword,
            'password_confirmation' => $rollbackPassword,
        ], $testIp);
    } catch (PDOException $e) {
        $serviceThrew = str_contains($e->getMessage(), 'audit_logs');
    }
    expectGate2($serviceThrew, 'Simulated audit_logs failure did not fail registration.');
    expectGate2($users->findByEmail('gate2-audit-rollback@testgate2.invalid') === null, 'User row persisted despite audit_logs failure (rollback failed)!');

    // Also test through RegistrationController with a clean rate limiter
    $rateLimiter->clear('register.ip', $testIp);
    $failingController = new RegistrationController($auth, $failingRegService, $rateLimiter);
    $_POST = [
        '_token' => Csrf::token(),
        'name' => 'Rollback Applicant Ctrl',
        'email' => 'gate2-audit-rollback@testgate2.invalid',
        'password' => $rollbackPassword,
        'password_confirmation' => $rollbackPassword,
    ];
    $rollbackCtrlResp = $failingController->register(new Request('POST', '/register'));
    expectGate2($rollbackCtrlResp->statusCode() === 302 && $rollbackCtrlResp->header('Location') === '/register', 'Failed controller registration did not redirect safely.');
    expectGate2($users->findByEmail('gate2-audit-rollback@testgate2.invalid') === null, 'Controller registration left user row behind after audit failure!');

    $sessionJson = json_encode($_SESSION);
    expectGate2(!str_contains((string) $sessionJson, $rollbackPassword), 'Password leaked into session during rollback!');
    $rollbackPage = $failingController->showRegister(new Request('GET', '/register'));
    expectGate2(str_contains($rollbackPage->content(), 'Registration could not be completed.'), 'Generic failure notice missing.');
    expectGate2(!str_contains($rollbackPage->content(), $rollbackPassword), 'Password leaked into response after rollback!');
    echo "    -> PASS: Registration atomically rolled back user row on audit failure with zero password leakage.\n";
} finally {
    $cleanup();
}

// Verify 5 baseline users remain completely untouched
$finalUsers = $database->query('SELECT id, name, email, role, status FROM users ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
expectGate2(count($finalUsers) === 5, 'User count after Gate 2 tests is not 5.');
expectGate2((int) $finalUsers[0]['id'] === 10 && $finalUsers[0]['role'] === 'administrator' && $finalUsers[0]['status'] === 'active', 'Admin user 10 altered.');
for ($i = 1; $i <= 4; $i++) {
    expectGate2((int) $finalUsers[$i]['id'] === (10 + $i) && $finalUsers[$i]['role'] === 'regular_user' && $finalUsers[$i]['status'] === 'active', 'Regular user altered.');
}

echo "\nALL GATE 2 PUBLIC REGISTRATION TESTS PASSED SUCCESSFULLY!\n";
ob_end_flush();
