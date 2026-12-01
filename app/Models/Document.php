<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\UnsignedBigIntId;
use InvalidArgumentException;
use PDO;
use PDOStatement;
use UnexpectedValueException;

class Document
{
    private const PAGE_SIZE = 20;

    public function __construct(private readonly PDO $database)
    {
    }

    /** @param array{title: string, content: string, category: ?string} $document */
    public function createForUser(int|string $userId, array $document): int|string
    {
        $userId = $this->requireId($userId, 'Authenticated user ID');
        $statement = $this->prepareStatement(
            'INSERT INTO documents (user_id, title, content, category)
             VALUES (:user_id, :title, :content, :category)'
        );
        $this->executeStatement($statement, [
            'user_id' => $userId,
            'title' => $document['title'],
            'content' => $document['content'],
            'category' => $document['category'],
        ]);

        $id = $this->database->lastInsertId();
        $normalizedId = is_string($id) ? UnsignedBigIntId::normalize($id) : null;
        if ($normalizedId === null) {
            throw new UnexpectedValueException('Database did not return a valid document ID.');
        }

        return UnsignedBigIntId::toPhpValue($normalizedId);
    }

    public function findForUser(int|string $documentId, int|string $userId): ?array
    {
        $documentId = $this->requireId($documentId, 'Document ID');
        $userId = $this->requireId($userId, 'Authenticated user ID');
        $statement = $this->prepareStatement(
            'SELECT id, user_id, title, content, category, is_pinned, created_at, updated_at
             FROM documents
             WHERE id = :id AND user_id = :user_id
             LIMIT 1'
        );
        $this->executeStatement($statement, ['id' => $documentId, 'user_id' => $userId]);
        $document = $statement->fetch();

        return is_array($document) ? $document : null;
    }

    /** @param array{search: ?string, category: ?string, uncategorized: bool, page: int, offset: int} $options */
    public function listForUser(int|string $userId, array $options): array
    {
        $userId = $this->requireId($userId, 'Authenticated user ID');
        $options = $this->listOptions($options);
        [$conditions, $parameters] = $this->conditionsForUser($userId, $options);
        $parameters['limit'] = self::PAGE_SIZE;
        $parameters['offset'] = $options['offset'];
        $statement = $this->prepareStatement(
            'SELECT id, user_id, title, category, is_pinned, created_at, updated_at
             FROM documents
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY is_pinned DESC, updated_at DESC, id DESC
             LIMIT :limit OFFSET :offset'
        );
        $this->executeStatement($statement, $parameters);

        return $statement->fetchAll();
    }

    /** @param array{search?: ?string, category?: ?string, uncategorized?: bool} $filters */
    public function countForUser(int|string $userId, array $filters = []): int
    {
        $userId = $this->requireId($userId, 'Authenticated user ID');
        [$conditions, $parameters] = $this->conditionsForUser($userId, $filters);
        $statement = $this->prepareStatement(
            'SELECT COUNT(*) FROM documents WHERE ' . implode(' AND ', $conditions)
        );
        $this->executeStatement($statement, $parameters);
        $count = $statement->fetchColumn();
        if (!is_numeric($count) || (int) $count < 0) {
            throw new UnexpectedValueException('Database returned an invalid document count.');
        }

        return (int) $count;
    }

    /** @return array{categories: list<string>, has_uncategorized: bool} */
    public function categoriesForUser(int|string $userId): array
    {
        $userId = $this->requireId($userId, 'Authenticated user ID');
        $statement = $this->prepareStatement(
            'SELECT category
             FROM documents
             WHERE user_id = :user_id
             GROUP BY category
             ORDER BY category ASC'
        );
        $this->executeStatement($statement, ['user_id' => $userId]);

        $categories = [];
        $hasUncategorized = false;
        foreach ($statement->fetchAll() as $row) {
            $category = $row['category'] ?? null;
            if (!is_string($category) || trim($category) === '') {
                $hasUncategorized = true;
                continue;
            }
            $categories[] = $category;
        }

        return ['categories' => $categories, 'has_uncategorized' => $hasUncategorized];
    }

    /** @param array{title: string, content: string, category: ?string} $document */
    public function updateForUser(int|string $documentId, int|string $userId, array $document): void
    {
        $documentId = $this->requireId($documentId, 'Document ID');
        $userId = $this->requireId($userId, 'Authenticated user ID');
        $statement = $this->prepareStatement(
            'UPDATE documents
             SET title = :title, content = :content, category = :category
             WHERE id = :id AND user_id = :user_id'
        );
        $this->executeStatement($statement, [
            'title' => $document['title'],
            'content' => $document['content'],
            'category' => $document['category'],
            'id' => $documentId,
            'user_id' => $userId,
        ]);
    }

    public function deleteForUser(int|string $documentId, int|string $userId): bool
    {
        $documentId = $this->requireId($documentId, 'Document ID');
        $userId = $this->requireId($userId, 'Authenticated user ID');
        $statement = $this->prepareStatement(
            'DELETE FROM documents WHERE id = :id AND user_id = :user_id'
        );
        $this->executeStatement($statement, ['id' => $documentId, 'user_id' => $userId]);

        return $statement->rowCount() === 1;
    }

    public function setPinnedForUser(int|string $documentId, int|string $userId, bool $isPinned): bool
    {
        $documentId = $this->requireId($documentId, 'Document ID');
        $userId = $this->requireId($userId, 'Authenticated user ID');
        $statement = $this->prepareStatement(
            'UPDATE documents
             SET is_pinned = :is_pinned
             WHERE id = :id AND user_id = :user_id'
        );
        $this->executeStatement($statement, [
            'is_pinned' => $isPinned ? 1 : 0,
            'id' => $documentId,
            'user_id' => $userId,
        ]);

        return $statement->rowCount() > 0 || $this->findForUser($documentId, $userId) !== null;
    }

    private function conditionsForUser(int|string $userId, array $filters): array
    {
        $conditions = ['user_id = :user_id'];
        $parameters = ['user_id' => $userId];

        if (($filters['uncategorized'] ?? false) === true) {
            $conditions[] = "(category IS NULL OR category = '')";
        } elseif (array_key_exists('category', $filters) && $filters['category'] !== null) {
            if (!is_string($filters['category'])) {
                throw new InvalidArgumentException('Invalid document category filter.');
            }
            $conditions[] = 'category = :category';
            $parameters['category'] = $filters['category'];
        }

        if (array_key_exists('search', $filters) && $filters['search'] !== null) {
            if (!is_string($filters['search'])) {
                throw new InvalidArgumentException('Invalid document search query.');
            }
            $escapedSearch = '%' . str_replace(
                ['\\', '%', '_'],
                ['\\\\', '\\%', '\\_'],
                $filters['search']
            ) . '%';
            $conditions[] = "(title LIKE :title_search ESCAPE '\\\\' OR content LIKE :content_search ESCAPE '\\\\')";
            $parameters['title_search'] = $escapedSearch;
            $parameters['content_search'] = $escapedSearch;
        }

        return [$conditions, $parameters];
    }

    private function listOptions(array $options): array
    {
        $search = $options['search'] ?? null;
        $category = $options['category'] ?? null;
        $uncategorized = $options['uncategorized'] ?? false;
        $page = $options['page'] ?? 1;
        $offset = $options['offset'] ?? 0;

        if ($search !== null && !is_string($search)) {
            throw new InvalidArgumentException('Invalid document search query.');
        }
        if ($category !== null && !is_string($category)) {
            throw new InvalidArgumentException('Invalid document category filter.');
        }
        if (!is_bool($uncategorized)) {
            throw new InvalidArgumentException('Invalid uncategorized filter.');
        }
        if (!is_int($page) || $page < 1 || $page > 1000000) {
            throw new InvalidArgumentException('Invalid document page.');
        }
        if (!is_int($offset) || $offset < 0 || $offset > 19999980) {
            throw new InvalidArgumentException('Invalid document pagination offset.');
        }

        return [
            'search' => $search,
            'category' => $category,
            'uncategorized' => $uncategorized,
            'page' => $page,
            'offset' => $offset,
        ];
    }

    private function requireId(int|string $id, string $label): int|string
    {
        $normalized = UnsignedBigIntId::normalize($id);
        if ($normalized === null) {
            throw new InvalidArgumentException($label . ' is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }

    private function prepareStatement(string $query): PDOStatement
    {
        $statement = $this->database->prepare($query);
        if (!$statement instanceof PDOStatement) {
            throw new UnexpectedValueException('Database did not prepare a document query.');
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
                throw new UnexpectedValueException('Database did not bind a document query value.');
            }
        }

        if (!$statement->execute()) {
            throw new UnexpectedValueException('Database did not execute a document query.');
        }
    }
}
