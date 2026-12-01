<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\UnsignedBigIntId;
use App\Models\Task;
use App\Validators\TaskValidator;
use InvalidArgumentException;

final class TaskService
{
    private const SORTS = ['due_date', 'priority', 'created_at', 'updated_at'];
    private const DIRECTIONS = ['asc', 'desc'];

    public function __construct(
        private readonly Task $tasks,
        private readonly TaskValidator $validator,
    ) {
    }

    public function createForUser(int|string $userId, array $input): int
    {
        $task = $this->validator->validate($input);
        $task['completed_at'] = $task['status'] === 'completed' ? $this->currentTimestamp() : null;

        return $this->tasks->createForUser($this->ownerId($userId), $task);
    }

    public function findForUser(int $taskId, int|string $userId): ?array
    {
        return $this->tasks->findForUser($this->taskId($taskId), $this->ownerId($userId));
    }

    public function updateForUser(int $taskId, int|string $userId, array $input): ?array
    {
        $taskId = $this->taskId($taskId);
        $userId = $this->ownerId($userId);
        $existing = $this->tasks->findForUser($taskId, $userId);

        if ($existing === null) {
            return null;
        }

        $task = $this->validator->validate($input);
        $task['completed_at'] = $this->completedAt($existing, $task['status']);
        $this->tasks->updateForUser($taskId, $userId, $task);

        return $this->tasks->findForUser($taskId, $userId);
    }

    public function deleteForUser(int $taskId, int|string $userId): bool
    {
        return $this->tasks->deleteForUser($this->taskId($taskId), $this->ownerId($userId));
    }

    public function changeStatusForUser(int $taskId, int|string $userId, string $status): ?array
    {
        $existing = $this->findForUser($taskId, $userId);
        if ($existing === null) {
            return null;
        }

        return $this->updateForUser($taskId, $userId, [
            'title' => $existing['title'],
            'description' => $existing['description'],
            'status' => $status,
            'priority' => $existing['priority'],
            'due_date' => $existing['due_date'],
            'category' => $existing['category'],
        ]);
    }

    public function listForUser(int|string $userId, array $filters = []): array
    {
        return $this->tasks->listForUser($this->ownerId($userId), $this->listOptions($filters));
    }

    /** @return array{total: int, todo: int, in_progress: int, completed: int, overdue: int} */
    public function summaryForUser(int|string $userId): array
    {
        return $this->tasks->summaryForUser($this->ownerId($userId));
    }

    /** @return array{total: int, todo: int, in_progress: int, completed: int, overdue: int} */
    public function dashboardSummaryForUser(int|string $userId, \DateTimeImmutable $today): array
    {
        return $this->tasks->dashboardSummaryForUser(
            $this->ownerId($userId),
            $today->format('Y-m-d')
        );
    }

    public function dashboardUpcomingForUser(
        int|string $userId,
        \DateTimeImmutable $today,
        \DateTimeImmutable $through
    ): array {
        if ($through < $today) {
            throw new InvalidArgumentException('Dashboard date range is invalid.');
        }

        return $this->tasks->dashboardUpcomingForUser(
            $this->ownerId($userId),
            $today->format('Y-m-d'),
            $through->format('Y-m-d')
        );
    }

    public function dashboardRecentForUser(int|string $userId): array
    {
        return $this->tasks->dashboardRecentForUser($this->ownerId($userId));
    }

    public function dashboardUrgentForUser(int|string $userId): array
    {
        return $this->tasks->dashboardUrgentForUser($this->ownerId($userId));
    }

    private function completedAt(array $existing, string $status): ?string
    {
        if ($status !== 'completed') {
            return null;
        }

        return $existing['status'] === 'completed' ? $existing['completed_at'] : $this->currentTimestamp();
    }

    /** @return array{status?: string, priority?: string, category?: string, search?: string, sort: string, direction: string, limit: int, offset: int} */
    private function listOptions(array $filters): array
    {
        $status = $this->validator->validateStatus($filters['status'] ?? null);
        $priority = $this->validator->validatePriority($filters['priority'] ?? null);
        $sort = $filters['sort'] ?? 'due_date';
        $direction = $filters['direction'] ?? 'asc';
        $limit = $filters['limit'] ?? 50;
        $offset = $filters['offset'] ?? 0;

        if (!is_string($sort) || !in_array($sort, self::SORTS, true)) {
            throw new InvalidArgumentException('Invalid task sort field.');
        }
        if (!is_string($direction) || !in_array($direction, self::DIRECTIONS, true)) {
            throw new InvalidArgumentException('Invalid task sort direction.');
        }
        if (is_string($limit) && ctype_digit($limit)) {
            $limit = (int) $limit;
        }
        if (is_string($offset) && ctype_digit($offset)) {
            $offset = (int) $offset;
        }
        if (!is_int($limit) || $limit < 10 || $limit > 100) {
            throw new InvalidArgumentException('Task list limit must be between 10 and 100.');
        }
        if (!is_int($offset) || $offset < 0) {
            throw new InvalidArgumentException('Task list offset is invalid.');
        }

        $options = ['sort' => $sort, 'direction' => $direction, 'limit' => $limit, 'offset' => $offset];
        if ($status !== null) {
            $options['status'] = $status;
        }
        if ($priority !== null) {
            $options['priority'] = $priority;
        }
        if (array_key_exists('category', $filters)) {
            $category = $filters['category'];
            if (!is_string($category) || ($category = trim($category)) === '' || mb_strlen($category, 'UTF-8') > 80) {
                throw new InvalidArgumentException('Invalid task category filter.');
            }
            $options['category'] = $category;
        }
        if (array_key_exists('search', $filters)) {
            $search = $filters['search'];
            if (!is_string($search) || ($search = trim($search)) === '' || mb_strlen($search, 'UTF-8') > 100) {
                throw new InvalidArgumentException('Search must be between 1 and 100 characters.');
            }
            $options['search'] = $search;
        }

        return $options;
    }

    public function countForUser(int|string $userId, array $filters = []): int
    {
        $options = $this->listOptions($filters + ['limit' => 10, 'offset' => 0]);
        unset($options['sort'], $options['direction'], $options['limit'], $options['offset']);

        return $this->tasks->countForUser($this->ownerId($userId), $options);
    }

    private function ownerId(int|string $userId): int|string
    {
        $normalized = UnsignedBigIntId::normalize($userId);
        if ($normalized === null) {
            throw new InvalidArgumentException('Authenticated user ID is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }

    private function taskId(int $taskId): int
    {
        if ($taskId < 1) {
            throw new InvalidArgumentException('Task ID is invalid.');
        }

        return $taskId;
    }

    private function currentTimestamp(): string
    {
        return (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s');
    }
}
