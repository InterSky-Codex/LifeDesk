<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\UnsignedBigIntId;
use InvalidArgumentException;
use PDO;
use PDOStatement;
use UnexpectedValueException;

class Note
{
    private const SORT_COLUMNS = [
        'updated_at' => 'updated_at',
        'created_at' => 'created_at',
    ];

    public function __construct(private readonly PDO $database)
    {
    }

    /** @param array{title: string, body: string, category: ?string} $note */
    public function createForUser(int|string $userId, array $note): int
    {
        $userId = $this->requireUserId($userId);
        $statement = $this->prepareStatement(
            'INSERT INTO notes (user_id, title, body, category)
             VALUES (:user_id, :title, :body, :category)'
        );
        $this->executeStatement($statement, [
            'user_id' => $userId,
            'title' => $note['title'],
            'body' => $note['body'],
            'category' => $note['category'],
        ]);

        $id = $this->database->lastInsertId();
        if (!is_string($id) || !ctype_digit($id) || (int) $id < 1) {
            throw new UnexpectedValueException('Database did not return a valid note ID.');
        }

        return (int) $id;
    }

    public function findForUser(int $noteId, int|string $userId): ?array
    {
        $this->requirePositiveId($noteId, 'Note ID');
        $userId = $this->requireUserId($userId);
        $statement = $this->prepareStatement(
            'SELECT id, user_id, title, body, category, is_pinned, created_at, updated_at
             FROM notes
             WHERE id = :id AND user_id = :user_id
             LIMIT 1'
        );
        $this->executeStatement($statement, ['id' => $noteId, 'user_id' => $userId]);
        $note = $statement->fetch();

        return is_array($note) ? $note : null;
    }

    /** @param array{search?: ?string, category?: ?string, sort: string, direction: string, page_size: int, offset: int} $options */
    public function listForUser(int|string $userId, array $options): array
    {
        $userId = $this->requireUserId($userId);
        $options = $this->listOptions($options);
        [$conditions, $parameters] = $this->conditionsForUser($userId, $options);
        $parameters['limit'] = $options['page_size'];
        $parameters['offset'] = $options['offset'];
        $sort = self::SORT_COLUMNS[$options['sort']];
        $direction = strtoupper($options['direction']);
        $statement = $this->prepareStatement(
            'SELECT id, user_id, title, body, category, is_pinned, created_at, updated_at
             FROM notes
             WHERE ' . implode(' AND ', $conditions) . "
             ORDER BY {$sort} {$direction}, id DESC
             LIMIT :limit OFFSET :offset"
        );
        $this->executeStatement($statement, $parameters);

        return $statement->fetchAll();
    }

    /** @param array{search?: ?string, category?: ?string} $filters */
    public function countForUser(int|string $userId, array $filters = []): int
    {
        $userId = $this->requireUserId($userId);
        [$conditions, $parameters] = $this->conditionsForUser($userId, $filters);
        $statement = $this->prepareStatement(
            'SELECT COUNT(*) FROM notes WHERE ' . implode(' AND ', $conditions)
        );
        $this->executeStatement($statement, $parameters);
        $count = $statement->fetchColumn();
        if (!is_numeric($count) || (int) $count < 0) {
            throw new UnexpectedValueException('Database returned an invalid note count.');
        }

        return (int) $count;
    }

    /** @param array{title: string, body: string, category: ?string} $note */
    public function updateForUser(int $noteId, int|string $userId, array $note): void
    {
        $this->requirePositiveId($noteId, 'Note ID');
        $userId = $this->requireUserId($userId);
        $statement = $this->prepareStatement(
            'UPDATE notes
             SET title = :title, body = :body, category = :category
             WHERE id = :id AND user_id = :user_id'
        );
        $this->executeStatement($statement, [
            'title' => $note['title'],
            'body' => $note['body'],
            'category' => $note['category'],
            'id' => $noteId,
            'user_id' => $userId,
        ]);
    }

    public function deleteForUser(int $noteId, int|string $userId): bool
    {
        $this->requirePositiveId($noteId, 'Note ID');
        $userId = $this->requireUserId($userId);
        $statement = $this->prepareStatement(
            'DELETE FROM notes WHERE id = :id AND user_id = :user_id'
        );
        $this->executeStatement($statement, ['id' => $noteId, 'user_id' => $userId]);

        return $statement->rowCount() === 1;
    }

    public function setPinnedForUser(int $noteId, int|string $userId, bool $isPinned): bool
    {
        $this->requirePositiveId($noteId, 'Note ID');
        $userId = $this->requireUserId($userId);
        $statement = $this->prepareStatement(
            'UPDATE notes
             SET is_pinned = :is_pinned
             WHERE id = :id AND user_id = :user_id'
        );
        $this->executeStatement($statement, [
            'is_pinned' => $isPinned ? 1 : 0,
            'id' => $noteId,
            'user_id' => $userId,
        ]);

        return $statement->rowCount() > 0 || $this->findForUser($noteId, $userId) !== null;
    }

    private function conditionsForUser(int|string $userId, array $filters): array
    {
        $conditions = ['user_id = :user_id'];
        $parameters = ['user_id' => $userId];

        if (array_key_exists('category', $filters) && $filters['category'] !== null) {
            if (!is_string($filters['category'])) {
                throw new InvalidArgumentException('Invalid note category filter.');
            }
            $conditions[] = 'category = :category';
            $parameters['category'] = $filters['category'];
        }

        if (array_key_exists('search', $filters) && $filters['search'] !== null) {
            if (!is_string($filters['search'])) {
                throw new InvalidArgumentException('Invalid note search query.');
            }
            $escapedSearch = '%' . str_replace(
                ['\\', '%', '_'],
                ['\\\\', '\\%', '\\_'],
                $filters['search']
            ) . '%';
            $conditions[] = "(title LIKE :title_search ESCAPE '\\\\' OR body LIKE :body_search ESCAPE '\\\\')";
            $parameters['title_search'] = $escapedSearch;
            $parameters['body_search'] = $escapedSearch;
        }

        return [$conditions, $parameters];
    }

    private function listOptions(array $options): array
    {
        $sort = $options['sort'] ?? 'updated_at';
        $direction = $options['direction'] ?? 'desc';
        $pageSize = $options['page_size'] ?? 20;
        $offset = $options['offset'] ?? 0;

        if (!is_string($sort) || !array_key_exists($sort, self::SORT_COLUMNS)) {
            throw new InvalidArgumentException('Invalid note sort field.');
        }
        if (!is_string($direction) || !in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException('Invalid note sort direction.');
        }
        if (!is_int($pageSize) || $pageSize < 10 || $pageSize > 100) {
            throw new InvalidArgumentException('Note page size must be between 10 and 100.');
        }
        if (!is_int($offset) || $offset < 0 || $offset > 99999900) {
            throw new InvalidArgumentException('Note pagination offset is invalid.');
        }

        return [
            'sort' => $sort,
            'direction' => $direction,
            'page_size' => $pageSize,
            'offset' => $offset,
            'search' => $options['search'] ?? null,
            'category' => $options['category'] ?? null,
        ];
    }

    private function requirePositiveId(int $id, string $label): void
    {
        if ($id < 1) {
            throw new InvalidArgumentException($label . ' is invalid.');
        }
    }

    private function requireUserId(int|string $id): int|string
    {
        $normalized = UnsignedBigIntId::normalize($id);
        if ($normalized === null) {
            throw new InvalidArgumentException('Authenticated user ID is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }

    private function prepareStatement(string $query): PDOStatement
    {
        $statement = $this->database->prepare($query);
        if (!$statement instanceof PDOStatement) {
            throw new UnexpectedValueException('Database did not prepare a note query.');
        }

        return $statement;
    }

    private function executeStatement(PDOStatement $statement, array $parameters = []): void
    {
        foreach ($parameters as $name => $value) {
            $type = is_int($value)
                ? PDO::PARAM_INT
                : ($value === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            if (!$statement->bindValue(':' . ltrim((string) $name, ':'), $value, $type)) {
                throw new UnexpectedValueException('Database did not bind a note query value.');
            }
        }

        if (!$statement->execute()) {
            throw new UnexpectedValueException('Database did not execute a note query.');
        }
    }
}
