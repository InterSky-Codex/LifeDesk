<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\UserProvisioningService;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectProvisioning(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class UserProvisioningTestModel extends User
{
    public array $createdUsers = [];
    public array $activeAdministratorIds = ['9223372036854775808'];
    public bool $transactionActive = true;

    public function __construct()
    {
    }

    public function createActiveRegularUser(
        string $name,
        string $email,
        string $passwordHash
    ): int|string {
        $this->createdUsers[] = [
            'name' => $name,
            'email' => $email,
            'password_hash' => $passwordHash,
            'role' => 'regular_user',
            'status' => 'active',
        ];

        return '101';
    }

    public function createActiveAdministrator(
        string $name,
        string $email,
        string $passwordHash
    ): int|string {
        $this->createdUsers[] = [
            'name' => $name,
            'email' => $email,
            'password_hash' => $passwordHash,
            'role' => 'administrator',
            'status' => 'active',
        ];

        return '102';
    }

    public function lockActiveAdministratorIds(): array
    {
        if (!$this->transactionActive) {
            throw new LogicException('Administrator state checks require an active transaction.');
        }

        return $this->activeAdministratorIds;
    }
}

$users = new UserProvisioningTestModel();
$provisioning = new UserProvisioningService($users);
$regularPassword = 'correct horse battery staple';
$regularId = $provisioning->createActiveRegularUser(
    ' Regular Person ',
    'REGULAR@example.invalid ',
    $regularPassword
);

expectProvisioning($regularId === '101', 'Regular user provisioning returned an unexpected result.');
expectProvisioning(count($users->createdUsers) === 1, 'Regular user provisioning did not create one account.');
expectProvisioning(
    $users->createdUsers[0]['role'] === 'regular_user',
    'Regular user provisioning accepted an administrator role.'
);
expectProvisioning(
    $users->createdUsers[0]['name'] === 'Regular Person'
        && $users->createdUsers[0]['email'] === 'regular@example.invalid',
    'Regular user provisioning did not normalize the account details.'
);
expectProvisioning(
    $users->createdUsers[0]['password_hash'] !== $regularPassword
        && password_verify($regularPassword, $users->createdUsers[0]['password_hash']),
    'Regular user provisioning did not store a verifiable password hash.'
);
expectProvisioning(
    $regularId !== $regularPassword && $regularId !== $users->createdUsers[0]['password_hash'],
    'Regular user provisioning returned password data.'
);

$adminPassword = 'a different secure password';
$adminId = $provisioning->createActiveAdministrator(
    'Bootstrap Admin',
    'admin@example.invalid',
    $adminPassword
);
expectProvisioning($adminId === '102', 'Administrator provisioning returned an unexpected result.');
expectProvisioning(
    $users->createdUsers[1]['role'] === 'administrator'
        && password_verify($adminPassword, $users->createdUsers[1]['password_hash']),
    'Administrator provisioning did not use its fixed role and password hash.'
);
expectProvisioning(
    $adminId !== $adminPassword && $adminId !== $users->createdUsers[1]['password_hash'],
    'Administrator provisioning returned password data.'
);

$regularUserMethod = new ReflectionMethod(UserProvisioningService::class, 'createActiveRegularUser');
expectProvisioning(
    $regularUserMethod->getNumberOfParameters() === 3,
    'Regular user provisioning exposes a caller-controlled role parameter.'
);

$createdCount = count($users->createdUsers);
try {
    $provisioning->createActiveRegularUser('Weak Password', 'weak@example.invalid', 'short');
    throw new RuntimeException('Weak password was accepted.');
} catch (\InvalidArgumentException) {
}
expectProvisioning(
    count($users->createdUsers) === $createdCount,
    'Invalid account details reached the user model.'
);

try {
    $provisioning->assertCanRemoveActiveAdministrator('9223372036854775808');
    throw new RuntimeException('The last active administrator was allowed to be removed.');
} catch (\DomainException $exception) {
    expectProvisioning(
        $exception->getMessage() === 'The last active administrator cannot be removed.',
        'Last-administrator protection failed for an unexpected reason.'
    );
}

$users->activeAdministratorIds = ['9223372036854775808', '2'];
$provisioning->assertCanRemoveActiveAdministrator('9223372036854775808');
$users->activeAdministratorIds = ['2'];
$provisioning->assertCanRemoveActiveAdministrator('9223372036854775808');

$users->transactionActive = false;
try {
    $provisioning->assertCanRemoveActiveAdministrator('2');
    throw new RuntimeException('Administrator state protection ran without a transaction.');
} catch (\LogicException) {
}

echo "User provisioning tests passed.\n";
