<?php

declare(strict_types=1);

use App\Core\Database;
use App\Models\AuditLog;
use App\Models\RateLimit;
use App\Models\User;
use App\Models\UserEmailClaim;
use App\Models\UserInvitation;
use App\Models\UserRegistrationRequest;
use App\Services\AuditLogService;
use App\Services\MailService;
use App\Services\RateLimiter;

function expectTest(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/fixtures.php';
$database = connectToTestingDatabase($config);
resetTestingDatabaseFixtures($database);

// Clean up any test records
$database->exec("DELETE FROM user_email_claims WHERE email LIKE '%@testfoundation.invalid'");
$database->exec("DELETE FROM user_invitations WHERE email LIKE '%@testfoundation.invalid'");
$database->exec("DELETE FROM user_registration_requests WHERE email LIKE '%@testfoundation.invalid'");
$database->exec("DELETE FROM rate_limits WHERE rate_key LIKE 'test_%'");
$database->exec("DELETE FROM audit_logs WHERE action LIKE 'test.%'");

echo "1. Testing UserEmailClaim...\n";
$claims = new UserEmailClaim($database);
$testEmail = 'claim-test@testfoundation.invalid';
$claimId = $claims->acquire($testEmail, UserEmailClaim::TYPE_INVITATION, 99901);
expectTest($claimId !== null, 'Failed to acquire email claim.');

$foundClaim = $claims->findByEmail($testEmail);
expectTest($foundClaim !== null && $foundClaim['claim_type'] === 'invitation', 'Found claim does not match.');

// Test duplicate claim prevention
$duplicateCaught = false;
try {
    $claims->acquire($testEmail, UserEmailClaim::TYPE_REGISTRATION, 99902);
} catch (\PDOException $e) {
    $duplicateCaught = true;
}
expectTest($duplicateCaught, 'Cross-lifecycle email uniqueness failed: duplicate claim was permitted.');

// Release claim
$released = $claims->release($testEmail);
expectTest($released, 'Failed to release email claim.');
expectTest($claims->findByEmail($testEmail) === null, 'Claim still exists after release.');

// Reacquire after release should succeed
$reacquired = $claims->acquire($testEmail, UserEmailClaim::TYPE_REGISTRATION, 99902);
expectTest($reacquired !== null, 'Reacquiring claim after release failed.');
$claims->release($testEmail);


echo "2. Testing UserInvitation and Pending Email Constraint...\n";
$invitations = new UserInvitation($database);
$adminUser = $database->query("SELECT id FROM users WHERE role = 'administrator' LIMIT 1")->fetch();
expectTest($adminUser !== false, 'No administrator found in users table.');
$adminId = $adminUser['id'];

$inviteEmail = 'invite-test@testfoundation.invalid';
$tokenHash = hash('sha256', 'secure_random_token_123');
$inviteId = $invitations->create($inviteEmail, 'Invite Tester', 'regular_user', $tokenHash, $adminId);
expectTest($inviteId !== null, 'Failed to create user invitation.');

$foundInvite = $invitations->findByTokenHash($tokenHash);
expectTest($foundInvite !== null && $foundInvite['email'] === $inviteEmail, 'Invitation lookup by token hash failed.');
expectTest($foundInvite['pending_email'] === $inviteEmail, 'Generated pending_email column not populated.');

// Test duplicate pending invitation prevention
$dupInviteCaught = false;
try {
    $secondTokenHash = hash('sha256', 'different_token_456');
    $invitations->create($inviteEmail, 'Another Person', 'regular_user', $secondTokenHash, $adminId);
} catch (\PDOException) {
    $dupInviteCaught = true;
}
expectTest($dupInviteCaught, 'Duplicate pending invitation was permitted for same email.');

// Accept invitation
$accepted = $invitations->markAccepted($inviteId);
expectTest($accepted, 'Failed to mark invitation as accepted.');

$refetched = $invitations->findById($inviteId);
expectTest($refetched['status'] === 'accepted', 'Invitation status is not accepted.');
expectTest($refetched['pending_email'] === null, 'Accepted invitation pending_email was not cleared to NULL.');


echo "3. Testing UserRegistrationRequest and Pending Email Constraint...\n";
$registrations = new UserRegistrationRequest($database);
$regEmail = 'reg-test@testfoundation.invalid';
$regId = $registrations->create('Reg Tester', $regEmail, password_hash('password123456', PASSWORD_DEFAULT));
expectTest($regId !== null, 'Failed to create registration request.');

$foundReg = $registrations->findById($regId);
expectTest($foundReg !== null && $foundReg['pending_email'] === $regEmail, 'Registration lookup failed.');

// Test duplicate pending registration prevention
$dupRegCaught = false;
try {
    $registrations->create('Duplicate Person', $regEmail, password_hash('password123456', PASSWORD_DEFAULT));
} catch (\PDOException) {
    $dupRegCaught = true;
}
expectTest($dupRegCaught, 'Duplicate pending registration was permitted for same email.');

// Approve registration
$approved = $registrations->markApproved($regId, $adminId);
expectTest($approved, 'Failed to mark registration as approved.');

$refetchedReg = $registrations->findById($regId);
expectTest($refetchedReg['status'] === 'approved', 'Registration status is not approved.');
expectTest($refetchedReg['password_hash'] === null, 'Approved registration password hash was not zeroed.');
expectTest($refetchedReg['pending_email'] === null, 'Approved registration pending_email was not cleared to NULL.');


echo "4. Testing RateLimiter Atomic UPSERT...\n";
$rateLimitModel = new RateLimit($database);
$rateLimiter = new RateLimiter($rateLimitModel);
$testAction = 'test.login';
$testIp = '127.0.0.99';

$rateLimiter->clear($testAction, $testIp);
expectTest(!$rateLimiter->tooManyAttempts($testAction, $testIp, 3, 60), 'First attempt flagged as too many.');
expectTest(!$rateLimiter->tooManyAttempts($testAction, $testIp, 3, 60), 'Second attempt flagged as too many.');
expectTest(!$rateLimiter->tooManyAttempts($testAction, $testIp, 3, 60), 'Third attempt flagged as too many.');
expectTest($rateLimiter->tooManyAttempts($testAction, $testIp, 3, 60), 'Fourth attempt was not throttled.');

$rateLimiter->clear($testAction, $testIp);
expectTest(!$rateLimiter->tooManyAttempts($testAction, $testIp, 3, 60), 'Attempts not cleared.');
$rateLimiter->clear($testAction, $testIp);


echo "5. Testing AuditLog and AuditLogService with Allowlist...\n";
$auditModel = new AuditLog($database);
$auditService = new AuditLogService($auditModel);

$logId = $auditService->log(
    $adminId,
    'test.action',
    'user',
    $adminId,
    [
        'role' => 'administrator',
        'previous_role' => 'regular_user',
        'password' => 'SECRET_SHOULD_BE_FILTERED',
        'token' => 'TOKEN_SHOULD_BE_FILTERED',
        'reason' => 'Testing allowlist filter',
    ]
);
expectTest($logId !== null, 'Failed to record audit log.');

$logs = $auditModel->findPaginated('test.action', $adminId, 1, 5);
expectTest($logs['total'] >= 1, 'Audit log not found in query.');
$loggedDetails = json_decode((string) $logs['items'][0]['details'], true);
expectTest(isset($loggedDetails['role']) && $loggedDetails['role'] === 'administrator', 'Allowed key was lost.');
expectTest(!isset($loggedDetails['password']), 'Strict allowlist violated: password was logged!');
expectTest(!isset($loggedDetails['token']), 'Strict allowlist violated: token was logged!');


echo "6. Testing MailService Status Reporting...\n";
$mailService = new MailService();
$mailResult = $mailService->send(
    'test@example.invalid',
    'Test Person',
    'Test Subject',
    '<p>Hello</p>',
    'Hello'
);
expectTest(
    $mailResult['status'] === 'unconfigured' || $mailResult['status'] === 'failed',
    'MailService reported success without configured or running SMTP!'
);
expectTest($mailResult['success'] === false, 'MailService marked delivery successful when offline.');

// Cleanup
$database->exec("DELETE FROM user_email_claims WHERE email LIKE '%@testfoundation.invalid'");
$database->exec("DELETE FROM user_invitations WHERE email LIKE '%@testfoundation.invalid'");
$database->exec("DELETE FROM user_registration_requests WHERE email LIKE '%@testfoundation.invalid'");
$database->exec("DELETE FROM rate_limits WHERE rate_key LIKE 'test_%'");
$database->exec("DELETE FROM audit_logs WHERE action LIKE 'test.%'");

echo "\n--- ALL PHASE 1 FOUNDATION TESTS PASSED SUCCESSFULLY! ---\n";
