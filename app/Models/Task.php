<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\UnsignedBigIntId;
use InvalidArgumentException;
use PDO;

class Task
{
    private const SORT_COLUMNS = [
        'due_date' => 'due_date',
        'priority' => 'priority',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function __construct(private readonly PDO $database)
    {
    }

    /** @param array{title: string, description: ?string, status: string, priority: string, due_date: ?string, category: ?string, completed_at: ?string} $task */
    public function createForUser(int|string $userId, array $task): int
    {
        $userId = $this->requireUserId($userId);
        $statement = $this->database->prepare(
            'INSERT INTO tasks (user_id, title, description, status, priority, due_date, category, completed_at)
             VALUES (:user_id, :title, :description, :status, :priority, :due_date, :category, :completed_at)'
        );
        $statement->execute(['user_id' => $userId, ...$task]);

        return (int) $this->database->lastInsertId();
    }

    public function findForUser(int $taskId, int|string $userId): ?array
    {
        $userId = $this->requireUserId($userId);
        $statement = $this->database->prepare(
            'SELECT id, user_id, title, description, status, priority, due_date, category, completed_at, created_at, updated_at
             FROM tasks
             WHERE id = :id AND user_id = :user_id
             LIMIT 1'
        );
        $statement->execute(['id' => $taskId, 'user_id' => $userId]);
        $task = $statement->fetch();

        return is_array($task) ? $task : null;
    }

    /** @param array{status?: string, priority?: string, category?: string, search?: string, sort: string, direction: string, limit: int, offset: int} $options */
    public function listForUser(int|string $userId, array $options): array
    {
        $userId = $this->requireUserId($userId);
        $conditions = ['user_id = :user_id'];
        $parameters = ['user_id' => $userId];

        foreach (['status', 'priority', 'category'] as $filter) {
            if (!isset($options[$filter])) {
                continue;
            }

            $conditions[] = $filter . ' = :' . $filter;
            $parameters[$filter] = $options[$filter];
        }

        if (isset($options['search'])) {
            $conditions[] = "(title LIKE :title_search ESCAPE '\\\\' OR description LIKE :description_search ESCAPE '\\\\')";
            $search = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $options['search']) . '%';
            $parameters['title_search'] = $search;
            $parameters['description_search'] = $search;
        }

        $sort = self::SORT_COLUMNS[$options['sort']] ?? self::SORT_COLUMNS['due_date'];
        $direction = $options['direction'] === 'asc' ? 'ASC' : 'DESC';
        $limit = min(max($options['limit'], 1), 100);
        $offset = max($options['offset'], 0);
        $statement = $this->database->prepare(
            'SELECT id, user_id, title, description, status, priority, due_date, category, completed_at, created_at, updated_at
             FROM tasks
             WHERE ' . implode(' AND ', $conditions) . "
             ORDER BY {$sort} {$direction}, id DESC
             LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    /** @param array{status?: string, priority?: string, category?: string, search?: string} $options */
    public function countForUser(int|string $userId, array $options): int
    {
        $userId = $this->requireUserId($userId);
        $conditions = ['user_id = :user_id'];
        $parameters = ['user_id' => $userId];

        foreach (['status', 'priority', 'category'] as $filter) {
            if (isset($options[$filter])) {
                $conditions[] = $filter . ' = :' . $filter;
                $parameters[$filter] = $options[$filter];
            }
        }
        if (isset($options['search'])) {
            $conditions[] = "(title LIKE :title_search ESCAPE '\\\\' OR description LIKE :description_search ESCAPE '\\\\')";
            $search = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $options['search']) . '%';
            $parameters['title_search'] = $search;
            $parameters['description_search'] = $search;
        }

        $statement = $this->database->prepare('SELECT COUNT(*) FROM tasks WHERE ' . implode(' AND ', $conditions));
        $statement->execute($parameters);

        return (int) $statement->fetchColumn();
    }

    /** @param array{title: string, description: ?string, status: string, priority: string, due_date: ?string, category: ?string, completed_at: ?string} $task */
    public function updateForUser(int $taskId, int|string $userId, array $task): void
    {
        $userId = $this->requireUserId($userId);
        $statement = $this->database->prepare(
            'UPDATE tasks
             SET title = :title, description = :description, status = :status, priority = :priority,
                 due_date = :due_date, category = :category, completed_at = :completed_at
             WHERE id = :id AND user_id = :user_id'
        );
        $statement->execute(['id' => $taskId, 'user_id' => $userId, ...$task]);
    }

    public function deleteForUser(int $taskId, int|string $userId): bool
    {
        $userId = $this->requireUserId($userId);
        $statement = $this->database->prepare(
            'DELETE FROM tasks WHERE id = :id AND user_id = :user_id'
        );
        $statement->execute(['id' => $taskId, 'user_id' => $userId]);

        return $statement->rowCount() === 1;
    }

    /** @return array{total: int, todo: int, in_progress: int, completed: int, overdue: int} */
    public function summaryForUser(int|string $userId): array
    {
        $userId = $this->requireUserId($userId);
        $statement = $this->database->prepare(
            "SELECT COUNT(*) AS total,
                    SUM(status = 'todo') AS todo,
                    SUM(status = 'in_progress') AS in_progress,
                    SUM(status = 'completed') AS completed,
                    SUM(status <> 'completed' AND due_date IS NOT NULL AND due_date < CURDATE()) AS overdue
             FROM tasks
             WHERE user_id = :user_id"
        );
        $statement->execute(['user_id' => $userId]);
        $summary = $statement->fetch();

        return [
            'total' => (int) ($summary['total'] ?? 0),
            'todo' => (int) ($summary['todo'] ?? 0),
            'in_progress' => (int) ($summary['in_progress'] ?? 0),
            'completed' => (int) ($summary['completed'] ?? 0),
            'overdue' => (int) ($summary['overdue'] ?? 0),
        ];
    }

    /** @return array{total: int, todo: int, in_progress: int, completed: int, overdue: int} */
    public function dashboardSummaryForUser(int|string $userId, string $today): array
    {
        $userId = $this->requireUserId($userId);
        $statement = $this->database->prepare(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(status = 'todo'), 0) AS todo,
                    COALESCE(SUM(status = 'in_progress'), 0) AS in_progress,
                    COALESCE(SUM(status = 'completed'), 0) AS completed,
                    COALESCE(SUM(
                        status <> 'completed'
                        AND due_date IS NOT NULL
                        AND due_date < :today
                    ), 0) AS overdue
             FROM tasks
             WHERE user_id = :user_id"
        );
        $statement->execute(['today' => $today, 'user_id' => $userId]);
        $summary = $statement->fetch();

        return [
            'total' => (int) ($summary['total'] ?? 0),
            'todo' => (int) ($summary['todo'] ?? 0),
            'in_progress' => (int) ($summary['in_progress'] ?? 0),
            'completed' => (int) ($summary['completed'] ?? 0),
            'overdue' => (int) ($summary['overdue'] ?? 0),
        ];
    }

    public function dashboardUpcomingForUser(int|string $userId, string $today, string $through): array
    {
        $userId = $this->requireUserId($userId);
        $statement = $this->database->prepare(
            'SELECT id, user_id, title, description, status, priority, due_date, category, completed_at, created_at, updated_at
             FROM tasks
             WHERE user_id = :user_id
               AND status <> :completed_status
               AND due_date IS NOT NULL
               AND due_date >= :today
               AND due_date <= :through
             ORDER BY due_date ASC, id ASC
             LIMIT 5'
        );
        $statement->execute([
            'user_id' => $userId,
            'completed_status' => 'completed',
            'today' => $today,
            'through' => $through,
        ]);

        return $statement->fetchAll();
    }

    public function dashboardRecentForUser(int|string $userId): array
    {
        $userId = $this->requireUserId($userId);
        $statement = $this->database->prepare(
            'SELECT id, user_id, title, description, status, priority, due_date, category, completed_at, created_at, updated_at
             FROM tasks
             WHERE user_id = :user_id
             ORDER BY updated_at DESC, id DESC
             LIMIT 5'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    public function dashboardUrgentForUser(int|string $userId): array
    {
        $userId = $this->requireUserId($userId);
        $statement = $this->database->prepare(
            'SELECT id, user_id, title, description, status, priority, due_date, category, completed_at, created_at, updated_at
             FROM tasks
             WHERE user_id = :user_id
               AND priority = :priority
               AND status <> :completed_status
             ORDER BY due_date IS NULL ASC, due_date ASC, id DESC
             LIMIT 5'
        );
        $statement->execute([
            'user_id' => $userId,
            'priority' => 'urgent',
            'completed_status' => 'completed',
        ]);

        return $statement->fetchAll();
    }

    private function requireUserId(int|string $id): int|string
    {
        $normalized = UnsignedBigIntId::normalize($id);
        if ($normalized === null) {
            throw new InvalidArgumentException('Authenticated user ID is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }
}
