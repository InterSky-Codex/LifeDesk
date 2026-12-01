<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\UnsignedBigIntId;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use PDOStatement;
use UnexpectedValueException;

final class LearningCategory
{
    public function __construct(private readonly PDO $database)
    {
    }

    /** @return list<array{id: int|string, name: string, created_at: string, updated_at: string}> */
    public function all(): array
    {
        return $this->fetchCategories(
            'SELECT id, name, created_at, updated_at
             FROM learning_categories
             ORDER BY name ASC, id ASC'
        );
    }

    /** @return list<array{id: int|string, name: string, created_at: string, updated_at: string}> */
    public function allForPublic(): array
    {
        return $this->fetchCategories(
            "SELECT id, name, created_at, updated_at
             FROM learning_categories
             WHERE EXISTS (
                 SELECT 1
                 FROM learning_materials
                 WHERE learning_materials.category_id = learning_categories.id
                   AND learning_materials.status = 'published'
             )
             ORDER BY name ASC, id ASC"
        );
    }

    public function findById(int|string $categoryId): ?array
    {
        $categoryId = $this->requireId($categoryId);
        $statement = $this->prepareStatement(
            'SELECT id, name, created_at, updated_at
             FROM learning_categories
             WHERE id = :id
             LIMIT 1'
        );
        $this->executeStatement($statement, ['id' => $categoryId]);
        $category = $statement->fetch();

        return is_array($category) ? $category : null;
    }

    public function findByName(string $name): ?array
    {
        $name = $this->requireName($name);
        $statement = $this->prepareStatement(
            'SELECT id, name, created_at, updated_at
             FROM learning_categories
             WHERE name = :name
             LIMIT 1'
        );
        $this->executeStatement($statement, ['name' => $name]);
        $category = $statement->fetch();

        return is_array($category) ? $category : null;
    }

    public function nameExists(string $name, int|string|null $excludeCategoryId = null): bool
    {
        $name = $this->requireName($name);
        if ($excludeCategoryId === null) {
            $statement = $this->prepareStatement(
                'SELECT id
                 FROM learning_categories
                 WHERE name = :name
                 LIMIT 1'
            );
            $this->executeStatement($statement, ['name' => $name]);
        } else {
            $excludeCategoryId = $this->requireId($excludeCategoryId);
            $statement = $this->prepareStatement(
                'SELECT id
                 FROM learning_categories
                 WHERE name = :name AND id <> :exclude_id
                 LIMIT 1'
            );
            $this->executeStatement($statement, [
                'name' => $name,
                'exclude_id' => $excludeCategoryId,
            ]);
        }

        return $statement->fetchColumn() !== false;
    }

    public function create(string $name): int|string
    {
        $name = $this->requireName($name);
        $statement = $this->prepareStatement(
            'INSERT INTO learning_categories (name) VALUES (:name)'
        );

        try {
            $this->executeStatement($statement, ['name' => $name]);
        } catch (PDOException $exception) {
            if ($this->isDuplicateKeyViolation($exception)) {
                throw new DomainException('A category with this name already exists.', 0, $exception);
            }

            throw $exception;
        }

        $id = UnsignedBigIntId::normalize($this->database->lastInsertId());
        if ($id === null) {
            throw new UnexpectedValueException('Database did not return a valid category ID.');
        }

        return UnsignedBigIntId::toPhpValue($id);
    }

    public function update(int|string $categoryId, string $name): bool
    {
        $categoryId = $this->requireId($categoryId);
        $name = $this->requireName($name);
        $statement = $this->prepareStatement(
            'UPDATE learning_categories
             SET name = :name
             WHERE id = :id'
        );

        try {
            $this->executeStatement($statement, ['name' => $name, 'id' => $categoryId]);
        } catch (PDOException $exception) {
            if ($this->isDuplicateKeyViolation($exception)) {
                throw new DomainException('A category with this name already exists.', 0, $exception);
            }

            throw $exception;
        }

        if ($statement->rowCount() > 0) {
            return true;
        }

        return $this->findById($categoryId) !== null;
    }

    public function delete(int|string $categoryId): bool
    {
        $categoryId = $this->requireId($categoryId);
        $statement = $this->prepareStatement(
            'DELETE FROM learning_categories WHERE id = :id'
        );

        try {
            $this->executeStatement($statement, ['id' => $categoryId]);
        } catch (PDOException $exception) {
            if ($this->isRestrictedDelete($exception)) {
                throw new DomainException(
                    'A category cannot be deleted while materials reference it.',
                    0,
                    $exception
                );
            }

            throw $exception;
        }

        return $statement->rowCount() === 1;
    }

    private function fetchCategories(string $query): array
    {
        $statement = $this->prepareStatement($query);
        $this->executeStatement($statement);

        return $statement->fetchAll();
    }

    private function requireName(string $name): string
    {
        if (!mb_check_encoding($name, 'UTF-8')) {
            throw new InvalidArgumentException('Category name must be valid UTF-8.');
        }

        $normalized = preg_replace('/[\p{Z}\s]+/u', ' ', trim($name));
        if (!is_string($normalized) || $normalized === '' || mb_strlen($normalized, 'UTF-8') > 100) {
            throw new InvalidArgumentException('Category name must contain 1 to 100 characters.');
        }

        return $normalized;
    }

    private function requireId(int|string $id): int|string
    {
        $normalized = UnsignedBigIntId::normalize($id);
        if ($normalized === null) {
            throw new InvalidArgumentException('Category ID is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }

    private function isDuplicateKeyViolation(PDOException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23000'
            && (int) ($exception->errorInfo[1] ?? 0) === 1062;
    }

    private function isRestrictedDelete(PDOException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23000'
            && (int) ($exception->errorInfo[1] ?? 0) === 1451;
    }

    private function prepareStatement(string $query): PDOStatement
    {
        $statement = $this->database->prepare($query);
        if (!$statement instanceof PDOStatement) {
            throw new UnexpectedValueException('Database did not prepare a Learning category query.');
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
                throw new UnexpectedValueException('Database did not bind a Learning category query value.');
            }
        }

        if (!$statement->execute()) {
            throw new UnexpectedValueException('Database did not execute a Learning category query.');
        }
    }
}
