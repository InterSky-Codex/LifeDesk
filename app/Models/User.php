<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\UnsignedBigIntId;
use App\Exceptions\DuplicateEmailException;
use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use PDOException;
use PDOStatement;
use UnexpectedValueException;

class User
{
    public const NAME_UPDATE_UPDATED = 'updated';
    public const NAME_UPDATE_UNCHANGED = 'unchanged';
    public const NAME_UPDATE_NOT_FOUND = 'not_found';

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_INACTIVE = 'inactive';

    public const ROLE_ADMINISTRATOR = 'administrator';
    public const ROLE_REGULAR_USER = 'regular_user';

    public function __construct(
        private readonly PDO $database,
        private readonly string $sapi = PHP_SAPI
    ) {
    }

    public function findByEmail(string $email): ?array
    {
        $statement = $this->database->prepare(
            'SELECT id, name, email, password_hash, role, status, created_at, updated_at
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $statement->execute(['email' => $email]);

        $user = $statement->fetch();

        return is_array($user) ? $user : null;
    }

    public function findById(int|string $id): ?array
    {
        $id = $this->requireUserId($id);
        $statement = $this->database->prepare(
            'SELECT id, name, email, role, status, created_at, updated_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);

        $user = $statement->fetch();

        return is_array($user) ? $user : null;
    }

    public function findActiveById(int|string $id): ?array
    {
        $id = $this->requireUserId($id);
        $statement = $this->database->prepare(
            'SELECT id, name, email, role, status, created_at, updated_at
             FROM users
             WHERE id = :id AND status = :status
             LIMIT 1'
        );
        $statement->execute([
            'id' => $id,
            'status' => self::STATUS_ACTIVE,
        ]);

        $user = $statement->fetch();

        return is_array($user) ? $user : null;
    }

    /** @return 'updated'|'unchanged'|'not_found' */
    public function updateName(int|string $id, string $name): string
    {
        $id = $this->requireUserId($id);
        $currentName = $this->findNameById($id);
        if ($currentName === null) {
            return self::NAME_UPDATE_NOT_FOUND;
        }
        if ($currentName === $name) {
            return self::NAME_UPDATE_UNCHANGED;
        }

        $statement = $this->database->prepare(
            'UPDATE users
             SET name = :name
             WHERE id = :id
               AND CAST(name AS BINARY) = CAST(:current_name AS BINARY)'
        );
        if (!$statement instanceof PDOStatement) {
            throw new UnexpectedValueException('Database did not prepare the profile name update.');
        }
        if (!$statement->execute([
            'name' => $name,
            'id' => $id,
            'current_name' => $currentName,
        ])) {
            throw new UnexpectedValueException('Database did not execute the profile name update.');
        }

        $affectedRows = $statement->rowCount();
        if ($affectedRows < 0) {
            throw new UnexpectedValueException('Database returned an invalid profile name update count.');
        }
        if ($affectedRows > 0) {
            return self::NAME_UPDATE_UPDATED;
        }

        $persistedName = $this->findNameById($id);
        if ($persistedName === null) {
            return self::NAME_UPDATE_NOT_FOUND;
        }
        if ($persistedName === $name) {
            return self::NAME_UPDATE_UPDATED;
        }

        throw new UnexpectedValueException('The requested profile name was not persisted.');
    }

    private function findNameById(int|string $id): ?string
    {
        $id = $this->requireUserId($id);
        $statement = $this->database->prepare(
            'SELECT name
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        if (!$statement instanceof PDOStatement) {
            throw new UnexpectedValueException('Database did not prepare the profile lookup.');
        }
        if (!$statement->execute(['id' => $id])) {
            throw new UnexpectedValueException('Database did not execute the profile lookup.');
        }

        $storedName = $statement->fetchColumn();
        if ($storedName === false) {
            return null;
        }
        if (!is_string($storedName)) {
            throw new UnexpectedValueException('Database returned an invalid profile name.');
        }

        return $storedName;
    }

    public function createPendingUser(
        string $name,
        string $email,
        string $passwordHash
    ): int|string {
        $statement = $this->database->prepare(
            'INSERT INTO users (name, email, password_hash, role, status)
             VALUES (:name, :email, :password_hash, :role, :status)'
        );

        try {
            $statement->execute([
                'name' => $name,
                'email' => $email,
                'password_hash' => $passwordHash,
                'role' => self::ROLE_REGULAR_USER,
                'status' => self::STATUS_PENDING,
            ]);
        } catch (PDOException $exception) {
            if (self::isDuplicateEmailKeyException($exception)) {
                throw new DuplicateEmailException('Duplicate email address.', 1062, $exception);
            }

            throw $exception;
        }

        $id = UnsignedBigIntId::normalize($this->database->lastInsertId());
        if ($id === null) {
            throw new UnexpectedValueException('Database did not return a valid user ID.');
        }

        return UnsignedBigIntId::toPhpValue($id);
    }

    public static function isDuplicateEmailKeyException(PDOException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = $exception->getMessage();

        return $sqlState === '23000'
            && $driverCode === 1062
            && str_contains($message, 'users_email_unique');
    }

    public function createActiveRegularUser(
        string $name,
        string $email,
        string $passwordHash
    ): int|string {
        return $this->insertActiveUser($name, $email, $passwordHash, self::ROLE_REGULAR_USER);
    }

    public function createActiveUser(
        string $name,
        string $email,
        string $passwordHash,
        string $role
    ): int|string {
        if (!in_array($role, [self::ROLE_ADMINISTRATOR, self::ROLE_REGULAR_USER], true)) {
            throw new InvalidArgumentException('Role must be either administrator or regular_user.');
        }

        if ($role === self::ROLE_ADMINISTRATOR) {
            return $this->createActiveAdministrator($name, $email, $passwordHash);
        }

        return $this->insertActiveUser($name, $email, $passwordHash, self::ROLE_REGULAR_USER);
    }

    public function createActiveAdministrator(
        string $name,
        string $email,
        string $passwordHash
    ): int|string {
        if ($this->sapi !== 'cli') {
            throw new DomainException('Administrator creation is restricted to the command line.');
        }

        return $this->insertActiveUser($name, $email, $passwordHash, self::ROLE_ADMINISTRATOR);
    }

    /**
     * Universal Administrator Mutation Protocol (UAMP)
     * Authoritative pathway for modifying user role and status using transaction-scoped
     * ascending ID row locking and strict invariant enforcement for the last active administrator.
     */
    public function mutateRoleOrStatus(
        int|string $id,
        ?string $newRole = null,
        ?string $newStatus = null
    ): void {
        $this->applyRoleOrStatusMutation($id, $newRole, $newStatus);
    }

    public function updateStatus(int|string $id, string $status): void
    {
        $this->applyRoleOrStatusMutation($id, newStatus: $status);
    }

    public function updateRole(int|string $id, string $role): void
    {
        $this->applyRoleOrStatusMutation($id, newRole: $role);
    }

    public function approvePendingUser(int|string $id): void
    {
        $this->applyRoleOrStatusMutation(
            $id,
            newStatus: self::STATUS_ACTIVE,
            requiredCurrentStatus: self::STATUS_PENDING,
            invalidStatusMessage: 'Only pending users can be approved.',
            missingTransactionMessage: 'User approval requires an active transaction.'
        );
    }

    public function rejectPendingUser(int|string $id): void
    {
        $this->applyRoleOrStatusMutation(
            $id,
            newStatus: self::STATUS_REJECTED,
            requiredCurrentStatus: self::STATUS_PENDING,
            invalidStatusMessage: 'Only pending users can be rejected.',
            missingTransactionMessage: 'User rejection requires an active transaction.'
        );
    }

    public function reopenRejectedUser(int|string $id): void
    {
        $this->applyRoleOrStatusMutation(
            $id,
            newStatus: self::STATUS_PENDING,
            requiredCurrentStatus: self::STATUS_REJECTED,
            invalidStatusMessage: 'Only rejected users can be reopened.',
            missingTransactionMessage: 'User reopening requires an active transaction.'
        );
    }

    public function updateActiveUserRole(int|string $id, string $role): void
    {
        if (!in_array($role, [self::ROLE_ADMINISTRATOR, self::ROLE_REGULAR_USER], true)) {
            throw new InvalidArgumentException('Role must be either administrator or regular_user.');
        }

        $this->applyRoleOrStatusMutation(
            $id,
            newRole: $role,
            requiredCurrentStatus: self::STATUS_ACTIVE,
            invalidStatusMessage: 'Only active users can have their role changed.',
            missingTransactionMessage: 'User role changes require an active transaction.',
            rejectNoOpRole: true
        );
    }

    public function deactivateActiveUser(int|string $id): void
    {
        $this->applyRoleOrStatusMutation(
            $id,
            newStatus: self::STATUS_INACTIVE,
            requiredCurrentStatus: self::STATUS_ACTIVE,
            invalidStatusMessage: 'Only active users can be deactivated.',
            missingTransactionMessage: 'User deactivation requires an active transaction.'
        );
    }

    public function reactivateInactiveUser(int|string $id): void
    {
        $this->applyRoleOrStatusMutation(
            $id,
            newStatus: self::STATUS_ACTIVE,
            requiredCurrentStatus: self::STATUS_INACTIVE,
            invalidStatusMessage: 'Only inactive users can be reactivated.',
            missingTransactionMessage: 'User reactivation requires an active transaction.'
        );
    }

    private function applyRoleOrStatusMutation(
        int|string $id,
        ?string $newRole = null,
        ?string $newStatus = null,
        ?string $requiredCurrentStatus = null,
        ?string $invalidStatusMessage = null,
        string $missingTransactionMessage = 'Administrator and user role/status mutations require an active transaction.',
        bool $rejectNoOpRole = false
    ): void {
        $id = $this->requireUserId($id);

        if ($newRole === null && $newStatus === null) {
            throw new InvalidArgumentException('At least one of role or status must be specified.');
        }

        if ($newRole !== null && !in_array($newRole, [self::ROLE_ADMINISTRATOR, self::ROLE_REGULAR_USER], true)) {
            throw new InvalidArgumentException('Role must be either administrator or regular_user.');
        }

        if ($newStatus !== null && !in_array($newStatus, [self::STATUS_PENDING, self::STATUS_ACTIVE, self::STATUS_REJECTED, self::STATUS_INACTIVE], true)) {
            throw new InvalidArgumentException('Invalid user status.');
        }

        if (!$this->database->inTransaction()) {
            throw new LogicException($missingTransactionMessage);
        }

        // Lock all active administrators and the target user in ascending ID order in a single query.
        $statement = $this->database->prepare(
            'SELECT id, role, status
             FROM users
             WHERE (role = :admin_role AND status = :active_status) OR id = :target_id
             ORDER BY id ASC
             FOR UPDATE'
        );
        $statement->execute([
            'admin_role' => self::ROLE_ADMINISTRATOR,
            'active_status' => self::STATUS_ACTIVE,
            'target_id' => $id,
        ]);

        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || $rows === []) {
            throw new InvalidArgumentException('User not found.');
        }

        $normalizedTargetId = UnsignedBigIntId::normalize($id);
        $targetRow = null;
        $activeAdminCount = 0;

        foreach ($rows as $row) {
            $rowId = UnsignedBigIntId::normalize($row['id']);
            if ($row['role'] === self::ROLE_ADMINISTRATOR && $row['status'] === self::STATUS_ACTIVE) {
                $activeAdminCount++;
            }
            if ($rowId === $normalizedTargetId) {
                $targetRow = $row;
            }
        }

        if ($targetRow === null) {
            throw new InvalidArgumentException('User not found.');
        }

        if ($requiredCurrentStatus !== null && $targetRow['status'] !== $requiredCurrentStatus) {
            throw new DomainException($invalidStatusMessage ?? 'User status transition is not permitted.');
        }

        if ($rejectNoOpRole && $newRole !== null && $targetRow['role'] === $newRole) {
            throw new DomainException('User already holds the requested role.');
        }

        $targetIsActiveAdmin = ($targetRow['role'] === self::ROLE_ADMINISTRATOR && $targetRow['status'] === self::STATUS_ACTIVE);
        $targetEffectiveRole = $newRole ?? $targetRow['role'];
        $targetEffectiveStatus = $newStatus ?? $targetRow['status'];
        $targetWillBeActiveAdmin = ($targetEffectiveRole === self::ROLE_ADMINISTRATOR && $targetEffectiveStatus === self::STATUS_ACTIVE);

        if ($targetIsActiveAdmin && !$targetWillBeActiveAdmin && $activeAdminCount <= 1) {
            throw new DomainException('The last active administrator cannot be removed or demoted.');
        }

        $updateStmt = $this->database->prepare(
            'UPDATE users
             SET role = :role, status = :status
             WHERE id = :id'
        );
        $updateStmt->execute([
            'role' => $targetEffectiveRole,
            'status' => $targetEffectiveStatus,
            'id' => $id,
        ]);
    }

    public function countMetrics(): array
    {
        $statement = $this->database->query(
            'SELECT
                COUNT(*) as total,
                SUM(IF(status = \'active\', 1, 0)) as active,
                SUM(IF(status = \'inactive\', 1, 0)) as inactive,
                SUM(IF(status = \'pending\', 1, 0)) as pending,
                SUM(IF(status = \'rejected\', 1, 0)) as rejected
             FROM users'
        );
        $row = $statement->fetch();

        return [
            'total' => (int) ($row['total'] ?? 0),
            'active' => (int) ($row['active'] ?? 0),
            'inactive' => (int) ($row['inactive'] ?? 0),
            'pending' => (int) ($row['pending'] ?? 0),
            'rejected' => (int) ($row['rejected'] ?? 0),
        ];
    }

    public function findDirectoryUsers(array $filters = [], int $page = 1, int $perPage = 10): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $conditions = [];
        $params = [];

        if (!empty($filters['search']) && is_string($filters['search'])) {
            $conditions[] = "(name LIKE :search_name ESCAPE '!' OR email LIKE :search_email ESCAPE '!')";
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['search']);
            $searchWildcard = '%' . $escaped . '%';
            $params['search_name'] = $searchWildcard;
            $params['search_email'] = $searchWildcard;
        }

        if (!empty($filters['role']) && in_array($filters['role'], [self::ROLE_ADMINISTRATOR, self::ROLE_REGULAR_USER], true)) {
            $conditions[] = 'role = :role';
            $params['role'] = $filters['role'];
        }

        $validStatuses = [self::STATUS_PENDING, self::STATUS_ACTIVE, self::STATUS_REJECTED, self::STATUS_INACTIVE];
        if (!empty($filters['status']) && in_array($filters['status'], $validStatuses, true)) {
            $conditions[] = 'status = :status';
            $params['status'] = $filters['status'];
        }

        $whereClause = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $countStmt = $this->database->prepare("SELECT COUNT(*) FROM users {$whereClause}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT id, name, email, role, status, created_at, updated_at
                FROM users
                {$whereClause}
                ORDER BY CASE WHEN status = 'pending' THEN 0 ELSE 1 END, created_at DESC, id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->database->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue(':' . $key, $val);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll();

        return [
            'items' => is_array($items) ? $items : [],
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    public function lockActiveAdministratorIds(): array
    {
        if (!$this->database->inTransaction()) {
            throw new LogicException('Administrator state checks require an active transaction.');
        }

        $statement = $this->database->prepare(
            'SELECT id
             FROM users
             WHERE role = :role AND status = :status
             ORDER BY id
             FOR UPDATE'
        );
        if (!$statement instanceof PDOStatement) {
            throw new UnexpectedValueException('Database did not prepare the administrator lock query.');
        }
        if (!$statement->execute([
            'role' => self::ROLE_ADMINISTRATOR,
            'status' => self::STATUS_ACTIVE,
        ])) {
            throw new UnexpectedValueException('Database did not execute the administrator lock query.');
        }

        $administratorIds = $statement->fetchAll(PDO::FETCH_COLUMN);
        if (!is_array($administratorIds)) {
            throw new UnexpectedValueException('Database returned invalid administrator IDs.');
        }

        return array_map(
            function (mixed $id): int|string {
                $normalized = UnsignedBigIntId::normalize($id);
                if ($normalized === null) {
                    throw new UnexpectedValueException('Database returned an invalid administrator ID.');
                }

                return UnsignedBigIntId::toPhpValue($normalized);
            },
            $administratorIds
        );
    }

    private function insertActiveUser(
        string $name,
        string $email,
        string $passwordHash,
        string $role
    ): int|string {
        $statement = $this->database->prepare(
            'INSERT INTO users (name, email, password_hash, role, status)
             VALUES (:name, :email, :password_hash, :role, :status)'
        );
        $statement->execute([
            'name' => $name,
            'email' => $email,
            'password_hash' => $passwordHash,
            'role' => $role,
            'status' => self::STATUS_ACTIVE,
        ]);

        $id = UnsignedBigIntId::normalize($this->database->lastInsertId());
        if ($id === null) {
            throw new UnexpectedValueException('Database did not return a valid user ID.');
        }

        return UnsignedBigIntId::toPhpValue($id);
    }

    private function requireUserId(int|string $id): int|string
    {
        $normalized = UnsignedBigIntId::normalize($id);
        if ($normalized === null) {
            throw new InvalidArgumentException('User ID is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }
}
