<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\UnsignedBigIntId;
use App\Models\User;
use DomainException;
use InvalidArgumentException;
use UnexpectedValueException;

final class UserProvisioningService
{
    public function __construct(
        private readonly User $users,
        private readonly string $sapi = PHP_SAPI
    ) {
    }

    public function createActiveRegularUser(
        string $name,
        string $email,
        string $password
    ): int|string {
        [$name, $email] = $this->validateAccountDetails($name, $email, $password);

        return $this->users->createActiveRegularUser(
            $name,
            $email,
            $this->hashPassword($password)
        );
    }

    public function createActiveAdministrator(
        string $name,
        string $email,
        string $password
    ): int|string {
        if ($this->sapi !== 'cli') {
            throw new DomainException('Administrator bootstrap is restricted to the command line.');
        }

        [$name, $email] = $this->validateAccountDetails($name, $email, $password);

        return $this->users->createActiveAdministrator(
            $name,
            $email,
            $this->hashPassword($password)
        );
    }

    public function assertCanRemoveActiveAdministrator(int|string $userId): void
    {
        $normalizedTargetId = UnsignedBigIntId::normalize($userId);
        if ($normalizedTargetId === null) {
            throw new InvalidArgumentException('User ID is invalid.');
        }

        $activeAdministratorIds = $this->users->lockActiveAdministratorIds();
        $activeAdministratorCount = 0;
        $targetIsActiveAdministrator = false;

        foreach ($activeAdministratorIds as $administratorId) {
            $normalizedAdministratorId = UnsignedBigIntId::normalize($administratorId);
            if ($normalizedAdministratorId === null) {
                throw new UnexpectedValueException('Database returned an invalid administrator ID.');
            }

            $activeAdministratorCount++;
            if ($normalizedAdministratorId === $normalizedTargetId) {
                $targetIsActiveAdministrator = true;
            }
        }

        if ($targetIsActiveAdministrator && $activeAdministratorCount <= 1) {
            throw new DomainException('The last active administrator cannot be removed.');
        }
    }

    private function validateAccountDetails(
        string $name,
        string $email,
        string $password
    ): array {
        $name = trim($name);
        $nameLength = preg_match_all('/./us', $name);
        if ($name === '' || $nameLength === false || $nameLength > 120) {
            throw new InvalidArgumentException('Provide a valid name up to 120 characters.');
        }

        $email = strtolower(trim($email));
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Provide a valid email address.');
        }

        if (strlen($password) < 12) {
            throw new InvalidArgumentException('Password must contain at least 12 characters.');
        }

        return [$name, $email];
    }

    private function hashPassword(string $password): string
    {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($passwordHash) || $passwordHash === '') {
            throw new UnexpectedValueException('Password hashing failed.');
        }

        return $passwordHash;
    }
}
