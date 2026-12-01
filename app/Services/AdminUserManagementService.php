<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\UnsignedBigIntId;
use App\Models\User;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;
use UnexpectedValueException;

final class AdminUserManagementService
{
    public const VALID_STATUSES = [
        User::STATUS_PENDING,
        User::STATUS_ACTIVE,
        User::STATUS_REJECTED,
        User::STATUS_INACTIVE,
    ];

    public const VALID_ROLES = [
        User::ROLE_ADMINISTRATOR,
        User::ROLE_REGULAR_USER,
    ];

    public const DEFAULT_PER_PAGE = 10;

    public function __construct(
        private readonly PDO $database,
        private readonly User $users,
        private readonly AuditLogService $auditLogs
    ) {
    }

    /**
     * @return array{
     *     metrics: array{total: int, active: int, inactive: int, pending: int, rejected: int},
     *     directory: array{items: array, total: int, page: int, per_page: int, total_pages: int},
     *     filters: array{search: string, status: string}
     * }
     */
    public function listUsers(array $rawFilters = [], mixed $rawPage = 1, int $perPage = self::DEFAULT_PER_PAGE): array
    {
        $filters = $this->sanitizeFilters($rawFilters);
        $page = $this->sanitizePage($rawPage);
        $perPage = max(1, min(100, $perPage));

        $metrics = $this->users->countMetrics();
        $directory = $this->users->findDirectoryUsers($filters, $page, $perPage);

        return [
            'metrics' => $metrics,
            'directory' => $directory,
            'filters' => $filters,
        ];
    }

    /** @return array<string, mixed> */
    public function approveUser(
        int|string $targetUserId,
        int|string $actorAdminId,
        ?string $ipAddress = null
    ): array {
        return $this->executeAccountMutation(
            $targetUserId,
            $actorAdminId,
            function (int|string $targetId): array {
                $this->users->approvePendingUser($targetId);

                return [
                    'action' => 'user.approved',
                    'details' => static fn (array $updatedUser): array => [
                        'role' => $updatedUser['role'],
                        'previous_status' => User::STATUS_PENDING,
                        'status' => $updatedUser['status'],
                    ],
                ];
            },
            $ipAddress
        );
    }

    /** @return array<string, mixed> */
    public function rejectUser(
        int|string $targetUserId,
        int|string $actorAdminId,
        ?string $ipAddress = null
    ): array {
        return $this->executeAccountMutation(
            $targetUserId,
            $actorAdminId,
            function (int|string $targetId): array {
                $this->users->rejectPendingUser($targetId);

                return [
                    'action' => 'user.rejected',
                    'details' => static fn (array $updatedUser): array => [
                        'role' => $updatedUser['role'],
                        'previous_status' => User::STATUS_PENDING,
                        'status' => $updatedUser['status'],
                    ],
                ];
            },
            $ipAddress,
            disallowSelf: true,
            selfErrorMessage: 'Administrators cannot reject their own account.'
        );
    }

    /** @return array<string, mixed> */
    public function reopenUser(
        int|string $targetUserId,
        int|string $actorAdminId,
        ?string $ipAddress = null
    ): array {
        return $this->executeAccountMutation(
            $targetUserId,
            $actorAdminId,
            function (int|string $targetId): array {
                $this->users->reopenRejectedUser($targetId);

                return [
                    'action' => 'user.reopened',
                    'details' => static fn (array $updatedUser): array => [
                        'role' => $updatedUser['role'],
                        'previous_status' => User::STATUS_REJECTED,
                        'status' => $updatedUser['status'],
                    ],
                ];
            },
            $ipAddress
        );
    }

    /** @return array<string, mixed> */
    public function changeUserRole(
        int|string $targetUserId,
        int|string $actorAdminId,
        string $newRole,
        ?string $ipAddress = null
    ): array {
        if (!in_array($newRole, self::VALID_ROLES, true)) {
            throw new DomainException('Selected role is invalid.');
        }

        $previousRole = $newRole === User::ROLE_ADMINISTRATOR
            ? User::ROLE_REGULAR_USER
            : User::ROLE_ADMINISTRATOR;

        return $this->executeAccountMutation(
            $targetUserId,
            $actorAdminId,
            function (int|string $targetId) use ($newRole, $previousRole): array {
                $this->users->updateActiveUserRole($targetId, $newRole);

                return [
                    'action' => 'user.role_changed',
                    'details' => static fn (array $updatedUser): array => [
                        'previous_role' => $previousRole,
                        'role' => $updatedUser['role'],
                        'status' => $updatedUser['status'],
                    ],
                ];
            },
            $ipAddress,
            disallowSelf: true,
            selfErrorMessage: 'Administrators cannot change their own role.'
        );
    }

    /** @return array<string, mixed> */
    public function promoteUser(
        int|string $targetUserId,
        int|string $actorAdminId,
        ?string $ipAddress = null
    ): array {
        return $this->changeUserRole($targetUserId, $actorAdminId, User::ROLE_ADMINISTRATOR, $ipAddress);
    }

    /** @return array<string, mixed> */
    public function demoteUser(
        int|string $targetUserId,
        int|string $actorAdminId,
        ?string $ipAddress = null
    ): array {
        return $this->changeUserRole($targetUserId, $actorAdminId, User::ROLE_REGULAR_USER, $ipAddress);
    }

    /** @return array<string, mixed> */
    public function deactivateUser(
        int|string $targetUserId,
        int|string $actorAdminId,
        ?string $ipAddress = null
    ): array {
        return $this->executeAccountMutation(
            $targetUserId,
            $actorAdminId,
            function (int|string $targetId): array {
                $this->users->deactivateActiveUser($targetId);

                return [
                    'action' => 'user.deactivated',
                    'details' => static fn (array $updatedUser): array => [
                        'role' => $updatedUser['role'],
                        'previous_status' => User::STATUS_ACTIVE,
                        'status' => $updatedUser['status'],
                    ],
                ];
            },
            $ipAddress,
            disallowSelf: true,
            selfErrorMessage: 'Administrators cannot deactivate their own account.'
        );
    }

    /** @return array<string, mixed> */
    public function reactivateUser(
        int|string $targetUserId,
        int|string $actorAdminId,
        ?string $ipAddress = null
    ): array {
        return $this->executeAccountMutation(
            $targetUserId,
            $actorAdminId,
            function (int|string $targetId): array {
                $this->users->reactivateInactiveUser($targetId);

                return [
                    'action' => 'user.reactivated',
                    'details' => static fn (array $updatedUser): array => [
                        'role' => $updatedUser['role'],
                        'previous_status' => User::STATUS_INACTIVE,
                        'status' => $updatedUser['status'],
                    ],
                ];
            },
            $ipAddress
        );
    }

    /** @return array{search: string, status: string} */
    public function sanitizeFilters(array $rawFilters): array
    {
        $search = '';
        $rawSearch = $rawFilters['search'] ?? '';
        if (is_string($rawSearch) && preg_match('//u', $rawSearch) === 1) {
            $trimmed = trim($rawSearch);
            if ($trimmed !== '') {
                $search = mb_substr($trimmed, 0, 100, 'UTF-8');
            }
        }

        $status = '';
        $rawStatus = $rawFilters['status'] ?? '';
        if (is_string($rawStatus) && in_array($rawStatus, self::VALID_STATUSES, true)) {
            $status = $rawStatus;
        }

        return [
            'search' => $search,
            'status' => $status,
        ];
    }

    public function sanitizePage(mixed $rawPage): int
    {
        if (is_int($rawPage)) {
            return max(1, min(10000, $rawPage));
        }

        if (is_string($rawPage) && preg_match('/\A[0-9]{1,5}\z/D', $rawPage) === 1) {
            return max(1, (int) $rawPage);
        }

        return 1;
    }

    /**
     * @param callable(int|string): array{action: string, details: callable(array<string, mixed>): array<string, mixed>} $mutation
     * @return array<string, mixed>
     */
    private function executeAccountMutation(
        int|string $targetUserId,
        int|string $actorAdminId,
        callable $mutation,
        ?string $ipAddress,
        bool $disallowSelf = false,
        string $selfErrorMessage = ''
    ): array {
        $normalizedTarget = UnsignedBigIntId::normalize($targetUserId);
        if ($normalizedTarget === null) {
            throw new InvalidArgumentException('User ID is invalid.');
        }

        $normalizedActor = UnsignedBigIntId::normalize($actorAdminId);
        if ($normalizedActor === null) {
            throw new InvalidArgumentException('Administrator ID is invalid.');
        }

        if ($disallowSelf && $normalizedTarget === $normalizedActor) {
            throw new DomainException($selfErrorMessage !== '' ? $selfErrorMessage : 'Self-modification is not permitted.');
        }

        $targetId = UnsignedBigIntId::toPhpValue($normalizedTarget);
        $actorId = UnsignedBigIntId::toPhpValue($normalizedActor);

        $actor = $this->users->findActiveById($actorId);
        if ($actor === null || ($actor['role'] ?? null) !== User::ROLE_ADMINISTRATOR) {
            throw new DomainException('Only active administrators may manage user accounts.');
        }

        $startedTransaction = !$this->database->inTransaction();
        if ($startedTransaction) {
            $this->database->beginTransaction();
        }

        try {
            $mutationMeta = $mutation($targetId);

            $updatedUser = $this->users->findById($targetId);
            if ($updatedUser === null) {
                throw new UnexpectedValueException('Updated user record could not be loaded.');
            }

            $emailDomain = '';
            $email = is_string($updatedUser['email'] ?? null) ? $updatedUser['email'] : '';
            $atPos = strrpos($email, '@');
            if ($atPos !== false) {
                $emailDomain = substr($email, $atPos + 1);
            }

            $details = $mutationMeta['details']($updatedUser);
            $details['email_domain'] = $emailDomain;

            $this->auditLogs->log(
                $actorId,
                $mutationMeta['action'],
                'user',
                $targetId,
                $details,
                $ipAddress
            );

            if ($startedTransaction) {
                $this->database->commit();
            }

            return $updatedUser;
        } catch (Throwable $exception) {
            if ($startedTransaction && $this->database->inTransaction()) {
                $this->database->rollBack();
            }

            throw $exception;
        }
    }
}
