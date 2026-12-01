<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\UnsignedBigIntId;
use InvalidArgumentException;
use PDO;
use PDOStatement;
use UnexpectedValueException;

final class UserEmailClaim
{
    public const TYPE_INVITATION = 'invitation';
    public const TYPE_REGISTRATION = 'registration';

    public function __construct(private readonly PDO $database)
    {
    }

    public function acquire(string $email, string $claimType, int|string $claimId): int|string
    {
        $email = strtolower(trim($email));
        if ($email === '' || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('A valid email address is required for an email claim.');
        }

        if (!in_array($claimType, [self::TYPE_INVITATION, self::TYPE_REGISTRATION], true)) {
            throw new InvalidArgumentException('Invalid claim type: ' . $claimType);
        }

        $normalizedClaimId = UnsignedBigIntId::normalize($claimId);
        if ($normalizedClaimId === null) {
            throw new InvalidArgumentException('Invalid claim ID.');
        }

        $statement = $this->database->prepare(
            'INSERT INTO user_email_claims (email, claim_type, claim_id)
             VALUES (:email, :claim_type, :claim_id)'
        );
        if (!$statement instanceof PDOStatement) {
            throw new UnexpectedValueException('Database failed to prepare email claim insert.');
        }

        $statement->execute([
            'email' => $email,
            'claim_type' => $claimType,
            'claim_id' => $normalizedClaimId,
        ]);

        $id = UnsignedBigIntId::normalize($this->database->lastInsertId());
        if ($id === null) {
            throw new UnexpectedValueException('Database did not return a valid email claim ID.');
        }

        return UnsignedBigIntId::toPhpValue($id);
    }

    public function findByEmail(string $email): ?array
    {
        $email = strtolower(trim($email));
        $statement = $this->database->prepare(
            'SELECT id, email, claim_type, claim_id, created_at
             FROM user_email_claims
             WHERE email = :email
             LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    public function release(string $email): bool
    {
        $email = strtolower(trim($email));
        $statement = $this->database->prepare(
            'DELETE FROM user_email_claims WHERE email = :email'
        );
        $statement->execute(['email' => $email]);

        return $statement->rowCount() > 0;
    }

    public function releaseByClaim(string $email, string $claimType, int|string $claimId): bool
    {
        $email = strtolower(trim($email));
        $normalizedClaimId = UnsignedBigIntId::normalize($claimId);
        if ($normalizedClaimId === null) {
            return false;
        }

        $statement = $this->database->prepare(
            'DELETE FROM user_email_claims
             WHERE email = :email AND claim_type = :claim_type AND claim_id = :claim_id'
        );
        $statement->execute([
            'email' => $email,
            'claim_type' => $claimType,
            'claim_id' => $normalizedClaimId,
        ]);

        return $statement->rowCount() > 0;
    }
}
