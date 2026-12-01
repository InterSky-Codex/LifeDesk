<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\UnsignedBigIntId;
use InvalidArgumentException;
use LogicException;
use PDO;
use PDOStatement;
use UnexpectedValueException;

final class UserRegistrationRequest
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_EXPIRED = 'expired';

    public function __construct(private readonly PDO $database)
    {
    }

    public function create(string $name, string $email, string $passwordHash): int|string
    {
        $name = trim($name);
        $email = strtolower(trim($email));

        if ($name === '' || strlen($name) > 120) {
            throw new InvalidArgumentException('Invalid name for registration request.');
        }

        if ($email === '' || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid email address for registration request.');
        }

        if ($passwordHash === '' || strlen($passwordHash) > 255) {
            throw new InvalidArgumentException('Invalid password hash.');
        }

        $statement = $this->database->prepare(
            'INSERT INTO user_registration_requests (name, email, password_hash, status)
             VALUES (:name, :email, :password_hash, :status)'
        );
        $statement->execute([
            'name' => $name,
            'email' => $email,
            'password_hash' => $passwordHash,
            'status' => self::STATUS_PENDING,
        ]);

        $id = UnsignedBigIntId::normalize($this->database->lastInsertId());
        if ($id === null) {
            throw new UnexpectedValueException('Database did not return a valid registration request ID.');
        }

        return UnsignedBigIntId::toPhpValue($id);
    }

    public function findById(int|string $id): ?array
    {
        $normalizedId = UnsignedBigIntId::normalize($id);
        if ($normalizedId === null) {
            return null;
        }

        $statement = $this->database->prepare(
            'SELECT r.*, u.name as reviewer_name, u.email as reviewer_email
             FROM user_registration_requests r
             LEFT JOIN users u ON u.id = r.reviewed_by
             WHERE r.id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $normalizedId]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    public function lockPendingById(int|string $id): ?array
    {
        if (!$this->database->inTransaction()) {
            throw new LogicException('Pessimistic lock requires an active transaction.');
        }

        $normalizedId = UnsignedBigIntId::normalize($id);
        if ($normalizedId === null) {
            return null;
        }

        $statement = $this->database->prepare(
            'SELECT * FROM user_registration_requests
             WHERE id = :id AND status = :status
             FOR UPDATE'
        );
        $statement->execute([
            'id' => $normalizedId,
            'status' => self::STATUS_PENDING,
        ]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    public function markApproved(int|string $id, int|string $reviewedBy): bool
    {
        $normalizedId = UnsignedBigIntId::normalize($id);
        $normalizedReviewerId = UnsignedBigIntId::normalize($reviewedBy);
        if ($normalizedId === null || $normalizedReviewerId === null) {
            return false;
        }

        $statement = $this->database->prepare(
            'UPDATE user_registration_requests
             SET status = :status,
                 reviewed_by = :reviewed_by,
                 reviewed_at = CURRENT_TIMESTAMP,
                 password_hash = NULL
             WHERE id = :id AND status = :pending_status'
        );
        $statement->execute([
            'status' => self::STATUS_APPROVED,
            'reviewed_by' => $normalizedReviewerId,
            'id' => $normalizedId,
            'pending_status' => self::STATUS_PENDING,
        ]);

        return $statement->rowCount() > 0;
    }

    public function markRejected(int|string $id, int|string $reviewedBy): bool
    {
        $normalizedId = UnsignedBigIntId::normalize($id);
        $normalizedReviewerId = UnsignedBigIntId::normalize($reviewedBy);
        if ($normalizedId === null || $normalizedReviewerId === null) {
            return false;
        }

        $statement = $this->database->prepare(
            'UPDATE user_registration_requests
             SET status = :status,
                 reviewed_by = :reviewed_by,
                 reviewed_at = CURRENT_TIMESTAMP,
                 password_hash = NULL
             WHERE id = :id AND status = :pending_status'
        );
        $statement->execute([
            'status' => self::STATUS_REJECTED,
            'reviewed_by' => $normalizedReviewerId,
            'id' => $normalizedId,
            'pending_status' => self::STATUS_PENDING,
        ]);

        return $statement->rowCount() > 0;
    }

    public function countPending(): int
    {
        $statement = $this->database->prepare(
            'SELECT COUNT(*) FROM user_registration_requests WHERE status = :status'
        );
        $statement->execute(['status' => self::STATUS_PENDING]);

        return (int) $statement->fetchColumn();
    }

    public function findPendingPaginated(int $page = 1, int $perPage = 10): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $countStatement = $this->database->prepare(
            'SELECT COUNT(*) FROM user_registration_requests WHERE status = :status'
        );
        $countStatement->execute(['status' => self::STATUS_PENDING]);
        $total = (int) $countStatement->fetchColumn();

        $statement = $this->database->prepare(
            'SELECT id, name, email, status, created_at, updated_at
             FROM user_registration_requests
             WHERE status = :status
             ORDER BY created_at DESC
             LIMIT :limit OFFSET :offset'
        );
        $statement->bindValue(':status', self::STATUS_PENDING, PDO::PARAM_STR);
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        $items = $statement->fetchAll();

        return [
            'items' => is_array($items) ? $items : [],
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }
}
