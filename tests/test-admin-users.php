<?php

declare(strict_types=1);

use App\Controllers\Admin\UserController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Helpers\Csrf;
use App\Helpers\Flash;
use App\Middleware\AdminMiddleware;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AdminUserManagementService;
use App\Services\AuditLogService;
use App\Services\AuthService;
use App\Services\RateLimiter;
use App\Services\UserRegistrationService;
use App\Models\RateLimit;

$config = require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/fixtures.php';
$database = connectToTestingDatabase($config);
resetTestingDatabaseFixtures($database);

Session::start($config['app']['session']);
ob_start();

function expectAdminUsers(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException("Admin User Management Test Failure: {$message}");
    }
}

final class FailingAuditLogPdo extends PDO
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
            throw new PDOException('Simulated audit_logs write failure.');
        }

        return $this->inner->prepare($query, $options);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return $this->inner->lastInsertId($name);
    }
}

echo "Starting Admin User Management & Approval Workflow Tests...\n";

$router = new Router();
$registerRoutes = require dirname(__DIR__) . '/routes/web.php';
$registerRoutes($router, $config, $database);

$users = new User($database);
$auth = new AuthService($users);
$auditLogs = new AuditLog($database);
$auditService = new AuditLogService($auditLogs);
$registrationService = new UserRegistrationService($database, $users, $auditService);
$userManagement = new AdminUserManagementService($database, $users, $auditService);
$adminMiddleware = new AdminMiddleware($auth);
$adminUserController = new UserController($userManagement, $adminMiddleware, $auth);

$testEmails = [
    'pending-approve@testadminusers.invalid',
    'pending-reject@testadminusers.invalid',
    'wildcard_user%1@testadminusers.invalid',
];
$testPassword = 'Secure-Test-Password-2026!';
$privateMarkers = ['SECRET_PRIVATE_NOTE_CONTENT', 'SECRET_FINANCE_ITEM', 'SECRET_CALENDAR_ENTRY'];

$cleanup = static function () use ($database, $testEmails): void {
    if ($database->inTransaction()) {
        $database->rollBack();
    }
    $_GET = [];
    $_POST = [];
    $_SESSION = [];
    unset($_SERVER['REMOTE_ADDR']);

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
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

    // Create test pending users via public registration service
    $userA = $registrationService->register([
        'name' => 'Applicant Approve',
        'email' => 'pending-approve@testadminusers.invalid',
        'password' => $testPassword,
        'password_confirmation' => $testPassword,
    ], '127.0.0.1');

    $userB = $registrationService->register([
        'name' => 'Applicant Reject',
        'email' => 'pending-reject@testadminusers.invalid',
        'password' => $testPassword,
        'password_confirmation' => $testPassword,
    ], '127.0.0.1');

    $userWildcard = $registrationService->register([
        'name' => 'Wildcard_Tester % One',
        'email' => 'wildcard_user%1@testadminusers.invalid',
        'password' => $testPassword,
        'password_confirmation' => $testPassword,
    ], '127.0.0.1');

    $idA = (string) $userA['id'];
    $idB = (string) $userB['id'];
    $idW = (string) $userWildcard['id'];

    // =========================================================================
    // TEST 1: Guest & Regular User Authorization (403 / 302)
    // =========================================================================
    echo "  [TEST 1] Verifying guest redirect and regular user 403 blocking...\n";
    $_SESSION = [];
    $guestIndex = $router->dispatch(new Request('GET', '/admin/users'));
    expectAdminUsers($guestIndex->statusCode() === 302 && $guestIndex->header('Location') === '/login', 'Guest was not redirected to /login.');

    $guestApprove = $router->dispatch(new Request('POST', "/admin/users/{$idA}/approve"));
    expectAdminUsers($guestApprove->statusCode() === 302 && $guestApprove->header('Location') === '/login', 'Guest POST approve was not redirected to /login.');

    // Sign in as Regular User (ID 11)
    Session::put('auth_user_id', '11');
    Csrf::regenerate();

    $regIndex = $router->dispatch(new Request('GET', '/admin/users'));
    expectAdminUsers($regIndex->statusCode() === 403, 'Regular user accessed /admin/users (got ' . $regIndex->statusCode() . ').');

    foreach (['approve', 'reject', 'reopen'] as $op) {
        $_POST = ['_token' => Csrf::token()];
        $regMutate = $router->dispatch(new Request('POST', "/admin/users/{$idA}/{$op}"));
        expectAdminUsers($regMutate->statusCode() === 403, "Regular user executed {$op} endpoint!");
    }

    // Verify regular user dashboard sidebar does not show Administration / User Management link
    $regDashboard = $router->dispatch(new Request('GET', '/dashboard'));
    expectAdminUsers($regDashboard->statusCode() === 200, 'Regular user dashboard failed.');
    expectAdminUsers(!str_contains($regDashboard->content(), '/admin/users'), 'Regular user sidebar leaked /admin/users link.');
    echo "    -> PASS: Guest redirected and regular user strictly blocked with 403.\n";

    // =========================================================================
    // TEST 2: Admin Access, Listing, Search, Filter, & No Sensitive Leaks
    // =========================================================================
    echo "  [TEST 2] Verifying admin access, filtering, wildcard search, and HTML privacy...\n";
    $_SESSION = [];
    Session::put('auth_user_id', '10');
    Csrf::regenerate();

    $adminIndex = $router->dispatch(new Request('GET', '/admin/users'));
    expectAdminUsers($adminIndex->statusCode() === 200, 'Admin could not open /admin/users.');
    $indexHtml = $adminIndex->content();
    expectAdminUsers(str_contains($indexHtml, 'User Management'), 'Page heading missing.');
    expectAdminUsers(str_contains($indexHtml, 'Applicant Approve'), 'Pending user A not visible on /admin/users.');
    expectAdminUsers(str_contains($indexHtml, 'pending-approve@testadminusers.invalid'), 'Pending user A email not visible.');
    expectAdminUsers(str_contains($indexHtml, '/admin/users'), 'Admin sidebar link missing.');

    // Password / hash must NEVER appear in HTML
    $fullUserARecord = $users->findByEmail('pending-approve@testadminusers.invalid');
    expectAdminUsers(!str_contains($indexHtml, $testPassword), 'Plaintext password leaked to admin HTML!');
    expectAdminUsers(!str_contains($indexHtml, (string) $fullUserARecord['password_hash']), 'Password hash leaked to admin HTML!');
    expectAdminUsers(!str_contains($indexHtml, 'password_hash'), 'password_hash identifier appeared in HTML!');

    // Filter by status=pending
    $_GET = ['status' => 'pending'];
    $pendingFiltered = $router->dispatch(new Request('GET', '/admin/users'));
    expectAdminUsers($pendingFiltered->statusCode() === 200, 'Pending filter failed.');
    expectAdminUsers(str_contains($pendingFiltered->content(), 'Applicant Approve'), 'Pending filter omitted pending user.');
    expectAdminUsers(!str_contains($pendingFiltered->content(), 'admin@lifedesk.local'), 'Pending filter included active admin.');

    // Search with literal '%' wildcard character (must NOT match all users)
    $_GET = ['q' => 'wildcard_user%1'];
    $wildcardSearch = $router->dispatch(new Request('GET', '/admin/users'));
    expectAdminUsers(str_contains($wildcardSearch->content(), 'Wildcard_Tester % One'), 'Escaped wildcard search did not match target user.');
    expectAdminUsers(!str_contains($wildcardSearch->content(), 'Applicant Approve'), 'Escaped wildcard % matched unrelated users!');
    $_GET = [];
    echo "    -> PASS: Admin listing, filtering, escaped search, and non-leakage verified.\n";

    // =========================================================================
    // TEST 3: CSRF & GET Mutation Blocking
    // =========================================================================
    echo "  [TEST 3] Verifying CSRF enforcement and GET mutation blocking...\n";
    $_POST = ['_token' => 'invalid-csrf-token'];
    $badCsrf = $router->dispatch(new Request('POST', "/admin/users/{$idA}/approve"));
    expectAdminUsers($badCsrf->statusCode() === 419, 'Invalid CSRF token was not rejected with 419.');
    expectAdminUsers($users->findById($idA)['status'] === User::STATUS_PENDING, 'User status mutated despite CSRF failure.');

    // Router rejects GET to POST mutation routes (404), and controller directly returns 405
    $getMutateRoute = $router->dispatch(new Request('GET', "/admin/users/{$idA}/approve"));
    expectAdminUsers($getMutateRoute->statusCode() === 404, 'GET mutation route was matched by router.');
    $getMutateCtrl = $adminUserController->approve(new Request('GET', "/admin/users/{$idA}/approve", ['user' => $idA]));
    expectAdminUsers($getMutateCtrl->statusCode() === 405, 'Direct GET call to controller approve did not return 405.');
    expectAdminUsers($users->findById($idA)['status'] === User::STATUS_PENDING, 'User status mutated via GET.');
    echo "    -> PASS: CSRF (419) and GET blocking (404/405) verified.\n";

    // =========================================================================
    // TEST 4: Approval Workflow (pending -> active) + Role Tampering Prevention + Login
    // =========================================================================
    echo "  [TEST 4] Verifying Approve (pending -> active), role preservation, audit log, and login...\n";
    // Pending user cannot login before approval
    expectAdminUsers($auth->attempt('pending-approve@testadminusers.invalid', $testPassword) === false, 'Pending user logged in before approval.');

    // Re-establish admin session after failed attempt check
    Session::put('auth_user_id', '10');
    Csrf::regenerate();

    $_POST = [
        '_token' => Csrf::token(),
        'role' => 'administrator', // tampering attempt
        'status' => 'inactive',    // tampering attempt
        'filter_status' => 'pending',
    ];
    $approveResp = $router->dispatch(new Request('POST', "/admin/users/{$idA}/approve"));
    expectAdminUsers($approveResp->statusCode() === 302, 'Approve did not redirect.');
    expectAdminUsers($approveResp->header('Location') === '/admin/users?status=pending', 'Approve did not preserve safe filter redirect.');

    $approvedA = $users->findById($idA);
    expectAdminUsers($approvedA['status'] === User::STATUS_ACTIVE, 'Approved user status is not active.');
    expectAdminUsers($approvedA['role'] === User::ROLE_REGULAR_USER, 'Approval changed role or accepted tampered role!');

    // Audit log check for user.approved
    $auditStmt = $database->prepare("SELECT actor_id, action, target_type, target_id, details FROM audit_logs WHERE action = 'user.approved' AND target_id = :id");
    $auditStmt->execute(['id' => $idA]);
    $approvedAudit = $auditStmt->fetch(PDO::FETCH_ASSOC);
    expectAdminUsers($approvedAudit !== false, 'user.approved audit log was not recorded.');
    expectAdminUsers((string) $approvedAudit['actor_id'] === '10', 'Audit log actor_id mismatch.');
    $approvedDetails = json_decode((string) $approvedAudit['details'], true);
    expectAdminUsers(($approvedDetails['previous_status'] ?? null) === 'pending' && ($approvedDetails['status'] ?? null) === 'active', 'Audit log transition details invalid.');

    // Approved user can now log in!
    expectAdminUsers($auth->attempt('pending-approve@testadminusers.invalid', $testPassword) === true, 'Approved user could not log in!');
    expectAdminUsers(($auth->user()['id'] ?? null) == $idA, 'Authenticated session mismatch after approved login.');

    // Re-establish admin session
    $_SESSION = [];
    Session::put('auth_user_id', '10');
    Csrf::regenerate();

    // Invalid transition: cannot approve already active user
    $_POST = ['_token' => Csrf::token()];
    $reApprove = $router->dispatch(new Request('POST', "/admin/users/{$idA}/approve"));
    expectAdminUsers($reApprove->statusCode() === 302, 'Invalid re-approve did not redirect.');
    expectAdminUsers(str_contains((string) Flash::pull('error'), 'Only pending users'), 'Invalid re-approve did not flash error.');
    echo "    -> PASS: Approval workflow, audit log, and login verified.\n";

    // =========================================================================
    // TEST 5: Rejection (pending -> rejected) & Reopen (rejected -> pending)
    // =========================================================================
    echo "  [TEST 5] Verifying Reject (pending -> rejected) and Reopen (rejected -> pending)...\n";
    $hashBeforeReject = $users->findByEmail('pending-reject@testadminusers.invalid')['password_hash'];

    $_POST = ['_token' => Csrf::token(), 'role' => 'administrator'];
    $rejectResp = $router->dispatch(new Request('POST', "/admin/users/{$idB}/reject"));
    expectAdminUsers($rejectResp->statusCode() === 302, 'Reject did not redirect.');

    $rejectedB = $users->findByEmail('pending-reject@testadminusers.invalid');
    expectAdminUsers($rejectedB['status'] === User::STATUS_REJECTED, 'Rejected user status is not rejected.');
    expectAdminUsers($rejectedB['role'] === User::ROLE_REGULAR_USER, 'Rejection altered user role.');
    expectAdminUsers($rejectedB['password_hash'] === $hashBeforeReject, 'Rejection modified password hash!');
    expectAdminUsers($auth->attempt('pending-reject@testadminusers.invalid', $testPassword) === false, 'Rejected user was permitted to log in!');

    // Re-establish admin session
    Session::put('auth_user_id', '10');
    Csrf::regenerate();

    // Verify user.rejected audit log
    $rejAuditStmt = $database->prepare("SELECT actor_id, details FROM audit_logs WHERE action = 'user.rejected' AND target_id = :id");
    $rejAuditStmt->execute(['id' => $idB]);
    $rejAudit = $rejAuditStmt->fetch(PDO::FETCH_ASSOC);
    expectAdminUsers($rejAudit !== false && (string) $rejAudit['actor_id'] === '10', 'user.rejected audit log missing.');

    // Reopen rejected user
    $_POST = ['_token' => Csrf::token()];
    $reopenResp = $router->dispatch(new Request('POST', "/admin/users/{$idB}/reopen"));
    expectAdminUsers($reopenResp->statusCode() === 302, 'Reopen did not redirect.');

    $reopenedB = $users->findById($idB);
    expectAdminUsers($reopenedB['status'] === User::STATUS_PENDING, 'Reopened user status is not pending.');
    expectAdminUsers($auth->attempt('pending-reject@testadminusers.invalid', $testPassword) === false, 'Reopened pending user was permitted to log in!');

    // Re-establish admin session
    Session::put('auth_user_id', '10');
    Csrf::regenerate();

    // Verify user.reopened audit log
    $reopenAuditStmt = $database->prepare("SELECT actor_id, details FROM audit_logs WHERE action = 'user.reopened' AND target_id = :id");
    $reopenAuditStmt->execute(['id' => $idB]);
    $reopenAudit = $reopenAuditStmt->fetch(PDO::FETCH_ASSOC);
    expectAdminUsers($reopenAudit !== false && (string) $reopenAudit['actor_id'] === '10', 'user.reopened audit log missing.');

    // Non-existent target ID handled safely (IDOR / missing ID check)
    $_POST = ['_token' => Csrf::token()];
    $missingTargetResp = $router->dispatch(new Request('POST', '/admin/users/999999999/approve'));
    expectAdminUsers($missingTargetResp->statusCode() === 302, 'Missing user target did not handle safely.');
    expectAdminUsers(str_contains((string) Flash::pull('error'), 'could not be found'), 'Missing user error flash missing.');
    echo "    -> PASS: Rejection, Reopen, audit logs, and missing ID handling verified.\n";

    // =========================================================================
    // TEST 6: Last Active Administrator Protection Remains Intact
    // =========================================================================
    echo "  [TEST 6] Verifying last active administrator protection from Admin endpoints & UAMP...\n";
    $_POST = ['_token' => Csrf::token()];
    $rejectAdminResp = $router->dispatch(new Request('POST', '/admin/users/10/reject'));
    expectAdminUsers($rejectAdminResp->statusCode() === 302, 'Reject admin 10 did not redirect safely.');
    expectAdminUsers($users->findById(10)['status'] === User::STATUS_ACTIVE && $users->findById(10)['role'] === User::ROLE_ADMINISTRATOR, 'Last active admin 10 was altered!');
    Flash::pull('error');

    $database->beginTransaction();
    $lastAdminBlocked = false;
    try {
        $users->updateStatus(10, User::STATUS_INACTIVE);
    } catch (DomainException) {
        $lastAdminBlocked = true;
    } finally {
        $database->rollBack();
    }
    expectAdminUsers($lastAdminBlocked, 'UAMP allowed deactivating last active administrator.');
    echo "    -> PASS: Last active administrator protection intact.\n";

    // =========================================================================
    // TEST 7: Atomic Audit Log Rollback Guarantee
    // =========================================================================
    echo "  [TEST 7] Verifying audit log failure atomically rolls back status change...\n";
    // $idW is currently pending
    expectAdminUsers($users->findById($idW)['status'] === User::STATUS_PENDING, 'Wildcard user must start pending.');

    $failingPdo = new FailingAuditLogPdo($database);
    $failingAuditService = new AuditLogService(new AuditLog($failingPdo));
    $failingUserModel = new User($failingPdo);
    $atomicTestService = new AdminUserManagementService($failingPdo, $failingUserModel, $failingAuditService);

    $auditFailureThrew = false;
    try {
        $atomicTestService->approveUser($idW, '10', '127.0.0.1');
    } catch (PDOException $e) {
        $auditFailureThrew = str_contains($e->getMessage(), 'audit_logs');
    }
    expectAdminUsers($auditFailureThrew, 'Simulated audit_logs failure did not throw.');
    expectAdminUsers($users->findById($idW)['status'] === User::STATUS_PENDING, 'Status changed in users table despite audit log failure (transaction did not roll back)!');
    echo "    -> PASS: Audit log failure atomically rolled back user status mutation.\n";

    // =========================================================================
    // TEST 8: Role Management (Promote, Demote, Status Preconditions, Invalid Role)
    // =========================================================================
    echo "  [TEST 8] Verifying Role Management (promote, demote, pending/rejected/inactive guards, invalid role)...\n";
    // $idA is active regular_user, $idB is pending regular_user
    // Reject promotion of pending user ($idB)
    $_POST = ['_token' => Csrf::token(), 'role' => User::ROLE_ADMINISTRATOR];
    $promotePending = $router->dispatch(new Request('POST', "/admin/users/{$idB}/role"));
    expectAdminUsers($promotePending->statusCode() === 302, 'Promote pending did not redirect.');
    expectAdminUsers(str_contains((string) Flash::pull('error'), 'Only active users'), 'Pending user role change did not return active-only error.');
    expectAdminUsers($users->findById($idB)['role'] === User::ROLE_REGULAR_USER, 'Pending user was promoted!');

    // Reject promotion of rejected user ($idB -> reject first, then attempt role change, then reopen)
    $_POST = ['_token' => Csrf::token()];
    $router->dispatch(new Request('POST', "/admin/users/{$idB}/reject"));
    Flash::pull('success');
    $_POST = ['_token' => Csrf::token(), 'role' => User::ROLE_ADMINISTRATOR];
    $promoteRejected = $router->dispatch(new Request('POST', "/admin/users/{$idB}/role"));
    expectAdminUsers(str_contains((string) Flash::pull('error'), 'Only active users'), 'Rejected user role change did not return active-only error.');
    expectAdminUsers($users->findById($idB)['role'] === User::ROLE_REGULAR_USER, 'Rejected user was promoted!');
    $_POST = ['_token' => Csrf::token()];
    $router->dispatch(new Request('POST', "/admin/users/{$idB}/reopen"));
    Flash::pull('success');

    // Reject invalid role value
    $_POST = ['_token' => Csrf::token(), 'role' => 'superadmin'];
    $invalidRoleResp = $router->dispatch(new Request('POST', "/admin/users/{$idA}/role"));
    expectAdminUsers($invalidRoleResp->statusCode() === 302, 'Invalid role did not redirect.');
    expectAdminUsers(str_contains((string) Flash::pull('error'), 'Selected role is invalid'), 'Invalid role error missing.');
    expectAdminUsers($users->findById($idA)['role'] === User::ROLE_REGULAR_USER, 'Invalid role mutated user.');

    // Promote active regular user ($idA: regular_user -> administrator, status stays active)
    $_POST = ['_token' => Csrf::token(), 'role' => User::ROLE_ADMINISTRATOR, 'status' => User::STATUS_INACTIVE];
    $promoteResp = $router->dispatch(new Request('POST', "/admin/users/{$idA}/role"));
    expectAdminUsers($promoteResp->statusCode() === 302, 'Promote active regular user did not redirect.');
    expectAdminUsers(str_contains((string) Flash::pull('success'), 'promoted to Administrator'), 'Promote success flash missing.');
    $promotedA = $users->findById($idA);
    expectAdminUsers($promotedA['role'] === User::ROLE_ADMINISTRATOR && $promotedA['status'] === User::STATUS_ACTIVE, 'Promote did not set administrator while preserving active status.');

    // Verify user.role_changed audit log
    $roleAuditStmt = $database->prepare("SELECT actor_id, details FROM audit_logs WHERE action = 'user.role_changed' AND target_id = :id ORDER BY id DESC LIMIT 1");
    $roleAuditStmt->execute(['id' => $idA]);
    $roleAudit = $roleAuditStmt->fetch(PDO::FETCH_ASSOC);
    expectAdminUsers($roleAudit !== false && (string) $roleAudit['actor_id'] === '10', 'user.role_changed audit log missing.');
    $roleDetails = json_decode((string) $roleAudit['details'], true);
    expectAdminUsers(($roleDetails['previous_role'] ?? null) === 'regular_user' && ($roleDetails['role'] ?? null) === 'administrator', 'Audit details mismatch on promote.');

    // Verify promoted user can access /admin/users
    $_SESSION = [];
    Session::put('auth_user_id', $idA);
    Csrf::regenerate();
    expectAdminUsers($router->dispatch(new Request('GET', '/admin/users'))->statusCode() === 200, 'Promoted administrator could not access /admin/users.');

    // Back to admin 10: verify self-management protections even with 2 active admins!
    $_SESSION = [];
    Session::put('auth_user_id', '10');
    Csrf::regenerate();

    $_POST = ['_token' => Csrf::token(), 'role' => User::ROLE_REGULAR_USER];
    $selfDemoteResp = $router->dispatch(new Request('POST', '/admin/users/10/role'));
    expectAdminUsers(str_contains((string) Flash::pull('error'), 'cannot change their own role'), 'Self-demotion was not blocked with clear error.');
    expectAdminUsers($users->findById(10)['role'] === User::ROLE_ADMINISTRATOR, 'Self-demotion altered admin 10 role!');

    $_POST = ['_token' => Csrf::token()];
    $selfDeactivateResp = $router->dispatch(new Request('POST', '/admin/users/10/deactivate'));
    expectAdminUsers(str_contains((string) Flash::pull('error'), 'cannot deactivate their own account'), 'Self-deactivation was not blocked with clear error.');
    expectAdminUsers($users->findById(10)['status'] === User::STATUS_ACTIVE, 'Self-deactivation altered admin 10 status!');

    // Demote $idA (administrator -> regular_user) while admin 10 is active
    $_POST = ['_token' => Csrf::token(), 'role' => User::ROLE_REGULAR_USER];
    $demoteResp = $router->dispatch(new Request('POST', "/admin/users/{$idA}/role"));
    expectAdminUsers($demoteResp->statusCode() === 302, 'Demote did not redirect.');
    expectAdminUsers(str_contains((string) Flash::pull('success'), 'demoted to Regular User'), 'Demote success flash missing.');
    $demotedA = $users->findById($idA);
    expectAdminUsers($demotedA['role'] === User::ROLE_REGULAR_USER && $demotedA['status'] === User::STATUS_ACTIVE, 'Demote did not set regular_user while preserving active status.');

    // Verify demoted user immediately loses /admin/users access (403)
    $_SESSION = [];
    Session::put('auth_user_id', $idA);
    Csrf::regenerate();
    expectAdminUsers($router->dispatch(new Request('GET', '/admin/users'))->statusCode() === 403, 'Demoted user retained /admin/users access.');
    echo "    -> PASS: Role management, preconditions, self-protection, and authorization revocation verified.\n";

    // =========================================================================
    // TEST 9: Account Deactivation & Reactivation + Private Data + Session Termination
    // =========================================================================
    echo "  [TEST 9] Verifying Deactivation, Reactivation, private data preservation, and session termination...\n";
    // Insert a private note owned by $idA to prove private data is never touched on deactivate/reactivate
    $noteStmt = $database->prepare('INSERT INTO notes (user_id, title, body, category, is_pinned) VALUES (:user_id, :title, :body, :category, 0)');
    $noteStmt->execute([
        'user_id' => $idA,
        'title' => 'Private Note Gate3',
        'body' => 'Private body preserved across deactivate/reactivate.',
        'category' => 'Audit',
    ]);
    $privateNoteId = $database->lastInsertId();

    // Verify admin UI never exposes private note content
    $_SESSION = [];
    Session::put('auth_user_id', '10');
    Csrf::regenerate();
    $adminHtml = $router->dispatch(new Request('GET', '/admin/users'))->content();
    expectAdminUsers(!str_contains($adminHtml, 'Private body preserved'), 'Private note leaked into /admin/users!');

    // Deactivate $idA
    $hashBeforeDeactivate = $users->findByEmail('pending-approve@testadminusers.invalid')['password_hash'];
    $_POST = ['_token' => Csrf::token(), 'role' => User::ROLE_ADMINISTRATOR, 'status' => User::STATUS_ACTIVE];
    $deactivateResp = $router->dispatch(new Request('POST', "/admin/users/{$idA}/deactivate"));
    expectAdminUsers($deactivateResp->statusCode() === 302, 'Deactivate did not redirect.');
    expectAdminUsers(str_contains((string) Flash::pull('success'), 'was deactivated'), 'Deactivate success flash missing.');

    $inactiveA = $users->findById($idA);
    expectAdminUsers($inactiveA['status'] === User::STATUS_INACTIVE && $inactiveA['role'] === User::ROLE_REGULAR_USER, 'Deactivation did not set inactive status cleanly.');

    // Verify user.deactivated audit log
    $deactAuditStmt = $database->prepare("SELECT actor_id, details FROM audit_logs WHERE action = 'user.deactivated' AND target_id = :id");
    $deactAuditStmt->execute(['id' => $idA]);
    $deactAudit = $deactAuditStmt->fetch(PDO::FETCH_ASSOC);
    expectAdminUsers($deactAudit !== false && (string) $deactAudit['actor_id'] === '10', 'user.deactivated audit log missing.');
    $deactDetails = json_decode((string) $deactAudit['details'], true);
    expectAdminUsers(($deactDetails['previous_status'] ?? null) === 'active' && ($deactDetails['status'] ?? null) === 'inactive', 'Deactivate audit details mismatch.');

    // Inactive account cannot have role changed
    $_POST = ['_token' => Csrf::token(), 'role' => User::ROLE_ADMINISTRATOR];
    $router->dispatch(new Request('POST', "/admin/users/{$idA}/role"));
    expectAdminUsers(str_contains((string) Flash::pull('error'), 'Only active users'), 'Inactive user role change was not blocked.');

    // Inactive account cannot log in AND active session loses access to private routes
    expectAdminUsers($auth->attempt('pending-approve@testadminusers.invalid', $testPassword) === false, 'Inactive account was permitted to log in!');
    $_SESSION = ['auth_user_id' => $idA];
    $blockedNoteResp = $router->dispatch(new Request('GET', '/notes'));
    expectAdminUsers($blockedNoteResp->statusCode() === 302 && $blockedNoteResp->header('Location') === '/login', 'Deactivated session retained access to /notes!');

    // Also test deactivating a second admin when 2 active admins exist, vs blocking last active admin
    $_SESSION = [];
    Session::put('auth_user_id', '10');
    Csrf::regenerate();
    // Reactivate $idA first
    $_POST = ['_token' => Csrf::token(), 'role' => User::ROLE_ADMINISTRATOR];
    $reactivateResp = $router->dispatch(new Request('POST', "/admin/users/{$idA}/reactivate"));
    expectAdminUsers($reactivateResp->statusCode() === 302, 'Reactivate did not redirect.');
    expectAdminUsers(str_contains((string) Flash::pull('success'), 'was reactivated'), 'Reactivate success flash missing.');

    $reactivatedA = $users->findByEmail('pending-approve@testadminusers.invalid');
    expectAdminUsers($reactivatedA['status'] === User::STATUS_ACTIVE, 'Reactivate did not restore active status.');
    expectAdminUsers($reactivatedA['role'] === User::ROLE_REGULAR_USER, 'Reactivate accepted tampered role!');
    expectAdminUsers($reactivatedA['password_hash'] === $hashBeforeDeactivate, 'Reactivate altered password hash!');

    // Verify user.reactivated audit log
    $reactAuditStmt = $database->prepare("SELECT actor_id, details FROM audit_logs WHERE action = 'user.reactivated' AND target_id = :id");
    $reactAuditStmt->execute(['id' => $idA]);
    $reactAudit = $reactAuditStmt->fetch(PDO::FETCH_ASSOC);
    expectAdminUsers($reactAudit !== false && (string) $reactAudit['actor_id'] === '10', 'user.reactivated audit log missing.');

    // Promote $idA to admin, then deactivate $idA (now 2 active admins exist -> succeeds!)
    $_POST = ['_token' => Csrf::token(), 'role' => User::ROLE_ADMINISTRATOR];
    $router->dispatch(new Request('POST', "/admin/users/{$idA}/role"));
    Flash::pull('success');
    $_POST = ['_token' => Csrf::token()];
    $deactivateSecondAdmin = $router->dispatch(new Request('POST', "/admin/users/{$idA}/deactivate"));
    expectAdminUsers(str_contains((string) Flash::pull('success'), 'was deactivated'), 'Deactivating 2nd administrator failed.');
    expectAdminUsers($users->findById($idA)['status'] === User::STATUS_INACTIVE, '2nd admin status is not inactive.');

    // Reactivate $idA, demote back to regular_user, verify login with original password & private data intact
    $_POST = ['_token' => Csrf::token()];
    $router->dispatch(new Request('POST', "/admin/users/{$idA}/reactivate"));
    Flash::pull('success');
    $_POST = ['_token' => Csrf::token(), 'role' => User::ROLE_REGULAR_USER];
    $router->dispatch(new Request('POST', "/admin/users/{$idA}/role"));
    Flash::pull('success');

    expectAdminUsers($auth->attempt('pending-approve@testadminusers.invalid', $testPassword) === true, 'Reactivated user could not log in with original password!');
    $preservedNote = $database->prepare('SELECT title, body FROM notes WHERE id = :note_id AND user_id = :user_id');
    $preservedNote->execute(['note_id' => $privateNoteId, 'user_id' => $idA]);
    $noteRow = $preservedNote->fetch(PDO::FETCH_ASSOC);
    expectAdminUsers($noteRow !== false && $noteRow['body'] === 'Private body preserved across deactivate/reactivate.', 'Private data was altered or deleted!');

    // Security checks on new endpoints: regular user 403, CSRF 419, GET 404/405, atomic audit rollback
    $_SESSION = [];
    Session::put('auth_user_id', $idA);
    Csrf::regenerate();
    foreach (["/admin/users/{$idB}/role", "/admin/users/{$idB}/deactivate", "/admin/users/{$idB}/reactivate"] as $newPath) {
        $_POST = ['_token' => Csrf::token(), 'role' => User::ROLE_ADMINISTRATOR];
        $forbiddenResp = $router->dispatch(new Request('POST', $newPath));
        expectAdminUsers($forbiddenResp->statusCode() === 403, "Regular user was not blocked with 403 on {$newPath}.");
    }

    $_SESSION = [];
    Session::put('auth_user_id', '10');
    Csrf::regenerate();
    foreach (["/admin/users/{$idA}/role", "/admin/users/{$idA}/deactivate", "/admin/users/{$idA}/reactivate"] as $newPath) {
        $_POST = ['_token' => 'bad-csrf'];
        expectAdminUsers($router->dispatch(new Request('POST', $newPath))->statusCode() === 419, "Missing/invalid CSRF was not rejected with 419 on {$newPath}.");
        expectAdminUsers($router->dispatch(new Request('GET', $newPath))->statusCode() === 404, "GET mutation route matched on {$newPath}.");
    }
    expectAdminUsers($adminUserController->updateRole(new Request('GET', "/admin/users/{$idA}/role", ['user' => $idA]))->statusCode() === 405, 'Direct GET updateRole did not return 405.');
    expectAdminUsers($adminUserController->deactivate(new Request('GET', "/admin/users/{$idA}/deactivate", ['user' => $idA]))->statusCode() === 405, 'Direct GET deactivate did not return 405.');
    expectAdminUsers($adminUserController->reactivate(new Request('GET', "/admin/users/{$idA}/reactivate", ['user' => $idA]))->statusCode() === 405, 'Direct GET reactivate did not return 405.');

    // Atomic rollback when audit_logs fails on role change, deactivate, and reactivate
    $roleFail = false;
    try {
        $atomicTestService->changeUserRole($idA, '10', User::ROLE_ADMINISTRATOR, '127.0.0.1');
    } catch (PDOException) {
        $roleFail = true;
    }
    expectAdminUsers($roleFail && $users->findById($idA)['role'] === User::ROLE_REGULAR_USER, 'Role change was not rolled back on audit failure!');

    $deactFail = false;
    try {
        $atomicTestService->deactivateUser($idA, '10', '127.0.0.1');
    } catch (PDOException) {
        $deactFail = true;
    }
    expectAdminUsers($deactFail && $users->findById($idA)['status'] === User::STATUS_ACTIVE, 'Deactivate was not rolled back on audit failure!');
    echo "    -> PASS: Deactivation, reactivation, private data, new endpoint security, and atomic rollbacks verified.\n";
} finally {
    $cleanup();
}

// Verify 5 baseline users remain completely untouched
$finalUsers = $database->query('SELECT id, name, email, role, status FROM users ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
expectAdminUsers(count($finalUsers) === 5, 'Baseline user count is not 5 after cleanup.');
expectAdminUsers((int) $finalUsers[0]['id'] === 10 && $finalUsers[0]['role'] === 'administrator' && $finalUsers[0]['status'] === 'active', 'Baseline admin 10 altered.');
for ($i = 1; $i <= 4; $i++) {
    expectAdminUsers((int) $finalUsers[$i]['id'] === (10 + $i) && $finalUsers[$i]['role'] === 'regular_user' && $finalUsers[$i]['status'] === 'active', 'Baseline regular user altered.');
}

echo "\nALL ADMIN USER MANAGEMENT & APPROVAL WORKFLOW TESTS PASSED SUCCESSFULLY!\n";
ob_end_flush();
