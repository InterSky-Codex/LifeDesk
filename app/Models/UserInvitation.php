<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\UnsignedBigIntId;
use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use PDOStatement;
use UnexpectedValueException;

final class UserInvitation
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REVOKED = 'revoked';
    public const STATUS_EXPIRED = 'expired';

    public const DELIVERY_PENDING = 'pending';
    public const DELIVERY_SENT = 'sent';
    public const DELIVERY_FAILED = 'failed';
    public const DELIVERY_UNCONFIGURED = 'unconfigured';

    public function __construct(private readonly PDO $database)
    {
    }

    public function create(
        string $email,
        string $name,
        string $role,
        string $tokenHash,
        int|string $invitedBy,
        int $ttlSeconds = 86400
    ): int|string {
        $email = strtolower(trim($email));
        $name = trim($name);

        if (!in_array($role, ['administrator', 'regular_user'], true)) {
            throw new InvalidArgumentException('Invalid role specified for invitation.');
        }

        if (strlen($tokenHash) !== 64 || !ctype_xdigit($tokenHash)) {
            throw new InvalidArgumentException('Token hash must be a 64-character SHA-256 hex string.');
        }

        $normalizedInvitedBy = UnsignedBigIntId::normalize($invitedBy);
        if ($normalizedInvitedBy === null) {
            throw new InvalidArgumentException('Invalid invited_by user ID.');
        }

        $expiresAt = date('Y-m-d H:i:s', time() + $ttlSeconds);

        $statement = $this->database->prepare(
            'INSERT INTO user_invitations (
                email, name, role, token_hash, invited_by, status,
                delivery_status, expires_at
             ) VALUES (
                :email, :name, :role, :token_hash, :invited_by, :status,
                :delivery_status, :expires_at
             )'
        );

        $statement->execute([
            'email' => $email,
            'name' => $name,
            'role' => $role,
            'token_hash' => $tokenHash,
            'invited_by' => $normalizedInvitedBy,
            'status' => self::STATUS_PENDING,
            'delivery_status' => self::DELIVERY_PENDING,
            'expires_at' => $expiresAt,
        ]);

        $id = UnsignedBigIntId::normalize($this->database->lastInsertId());
        if ($id === null) {
            throw new UnexpectedValueException('Database did not return a valid invitation ID.');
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
            'SELECT i.*, u.name as inviter_name, u.email as inviter_email
             FROM user_invitations i
             LEFT JOIN users u ON u.id = i.invited_by
             WHERE i.id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $normalizedId]);
        $row = $statement->fetch();

        return is_array($row) ? $this->evaluateExpiration($row) : null;
    }

    public function findByTokenHash(string $tokenHash): ?array
    {
        if (strlen($tokenHash) !== 64 || !ctype_xdigit($tokenHash)) {
            return null;
        }

        $statement = $this->database->prepare(
            'SELECT * FROM user_invitations WHERE token_hash = :token_hash LIMIT 1'
        );
        $statement->execute(['token_hash' => $tokenHash]);
        $row = $statement->fetch();

        return is_array($row) ? $this->evaluateExpiration($row) : null;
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
            'SELECT * FROM user_invitations
             WHERE id = :id AND status = :status
             FOR UPDATE'
        );
        $statement->execute([
            'id' => $normalizedId,
            'status' => self::STATUS_PENDING,
        ]);
        $row = $statement->fetch();

        if (!is_array($row)) {
            return null;
        }

        // Check expiration
        if (strtotime((string) $row['expires_at']) <= time()) {
            $this->markExpired($normalizedId);
            $row['status'] = self::STATUS_EXPIRED;
            return null;
        }

        return $row;
    }

    public function findPendingByEmail(string $email): ?array
    {
        $email = strtolower(trim($email));
        $statement = $this->database->prepare(
            'SELECT * FROM user_invitations WHERE email = :email AND status = :status LIMIT 1'
        );
        $statement->execute([
            'email' => $email,
            'status' => self::STATUS_PENDING,
        ]);
        $row = $statement->fetch();

        return is_array($row) ? $this->evaluateExpiration($row) : null;
    }

    public function markAccepted(int|string $id): bool
    {
        $normalizedId = UnsignedBigIntId::normalize($id);
        if ($normalizedId === null) {
            return false;
        }

        $statement = $this->database->prepare(
            'UPDATE user_invitations
             SET status = :status, accepted_at = CURRENT_TIMESTAMP
             WHERE id = :id AND status = :pending_status'
        );
        $statement->execute([
            'status' => self::STATUS_ACCEPTED,
            'id' => $normalizedId,
            'pending_status' => self::STATUS_PENDING,
        ]);

        return $statement->rowCount() > 0;
    }

    public function markRevoked(int|string $id): bool
    {
        $normalizedId = UnsignedBigIntId::normalize($id);
        if ($normalizedId === null) {
            return false;
        }

        $statement = $this->database->prepare(
            'UPDATE user_invitations
             SET status = :status
             WHERE id = :id AND status = :pending_status'
        );
        $statement->execute([
            'status' => self::STATUS_REVOKED,
            'id' => $normalizedId,
            'pending_status' => self::STATUS_PENDING,
        ]);

        return $statement->rowCount() > 0;
    }

    public function markExpired(int|string $id): bool
    {
        $normalizedId = UnsignedBigIntId::normalize($id);
        if ($normalizedId === null) {
            return false;
        }

        $statement = $this->database->prepare(
            'UPDATE user_invitations
             SET status = :status
             WHERE id = :id AND status = :pending_status'
        );
        $statement->execute([
            'status' => self::STATUS_EXPIRED,
            'id' => $normalizedId,
            'pending_status' => self::STATUS_PENDING,
        ]);

        return $statement->rowCount() > 0;
    }

    public function updateDeliveryStatus(
        int|string $id,
        string $deliveryStatus,
        ?string $error = null
    ): void {
        $normalizedId = UnsignedBigIntId::normalize($id);
        if ($normalizedId === null) {
            return;
        }

        $sentAt = $deliveryStatus === self::DELIVERY_SENT ? date('Y-m-d H:i:s') : null;
        $attemptedAt = date('Y-m-d H:i:s');

        $statement = $this->database->prepare(
            'UPDATE user_invitations
             SET delivery_status = :delivery_status,
                 sent_at = COALESCE(:sent_at, sent_at),
                 last_attempted_at = :last_attempted_at,
                 delivery_error = :delivery_error
             WHERE id = :id'
        );
        $statement->execute([
            'delivery_status' => $deliveryStatus,
            'sent_at' => $sentAt,
            'last_attempted_at' => $attemptedAt,
            'delivery_error' => $error !== null ? substr($error, 0, 255) : null,
            'id' => $normalizedId,
        ]);
    }

    public function updateTokenAndExtend(
        int|string $id,
        string $newTokenHash,
        int $ttlSeconds = 86400
    ): void {
        $normalizedId = UnsignedBigIntId::normalize($id);
        if ($normalizedId === null) {
            throw new InvalidArgumentException('Invalid invitation ID.');
        }

        if (strlen($newTokenHash) !== 64 || !ctype_xdigit($newTokenHash)) {
            throw new InvalidArgumentException('Token hash must be a 64-character SHA-256 hex string.');
        }

        $expiresAt = date('Y-m-d H:i:s', time() + $ttlSeconds);

        $statement = $this->database->prepare(
            'UPDATE user_invitations
             SET token_hash = :token_hash,
                 status = :pending_status,
                 delivery_status = :delivery_pending,
                 delivery_error = NULL,
                 expires_at = :expires_at
             WHERE id = :id'
        );
        $statement->execute([
            'token_hash' => $newTokenHash,
            'pending_status' => self::STATUS_PENDING,
            'delivery_pending' => self::DELIVERY_PENDING,
            'expires_at' => $expiresAt,
            'id' => $normalizedId,
        ]);
    }

    public function countPending(): int
    {
        $statement = $this->database->prepare(
            'SELECT COUNT(*) FROM user_invitations
             WHERE status = :status AND expires_at > NOW()'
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
            'SELECT COUNT(*) FROM user_invitations WHERE status = :status'
        );
        $countStatement->execute(['status' => self::STATUS_PENDING]);
        $total = (int) $countStatement->fetchColumn();

        $statement = $this->database->prepare(
            'SELECT i.*, u.name as inviter_name, u.email as inviter_email
             FROM user_invitations i
             LEFT JOIN users u ON u.id = i.invited_by
             WHERE i.status = :status
             ORDER BY i.created_at DESC
             LIMIT :limit OFFSET :offset'
        );
        $statement->bindValue(':status', self::STATUS_PENDING, PDO::PARAM_STR);
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        $items = $statement->fetchAll();

        return [
            'items' => is_array($items) ? array_map([$this, 'evaluateExpiration'], $items) : [],
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }

    private function evaluateExpiration(array $invitation): array
    {
        if ($invitation['status'] === self::STATUS_PENDING) {
            if (strtotime((string) $invitation['expires_at']) <= time()) {
                $this->markExpired($invitation['id']);
                $invitation['status'] = self::STATUS_EXPIRED;
            }
        }

        return $invitation;
    }
}
