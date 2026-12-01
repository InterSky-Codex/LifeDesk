<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\UnsignedBigIntId;
use App\Helpers\LearningSlug;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use PDOStatement;
use UnexpectedValueException;

final class LearningMaterial
{
    private const PUBLIC_LIST_COLUMNS = 'id, category_id, `type`, title, slug, description,
        source_url, youtube_video_id, published_at';
    private const PUBLIC_DETAIL_COLUMNS = 'id, category_id, `type`, title, slug, description,
        article_content, source_url, youtube_video_id, created_at, updated_at, published_at';
    private const ADMIN_COLUMNS = 'id, category_id, created_by, `type`, status, title, slug, description,
        article_content, source_url, youtube_video_id, created_at, updated_at, published_at';
    private const MAX_PAGE_SIZE = 100;
    private const MAX_PAGE = 1000000;
    private const MAX_SLUG_ATTEMPTS = 100;

    private readonly LearningSlug $slugs;

    public function __construct(private readonly PDO $database)
    {
        $this->slugs = new LearningSlug();
    }

    public function findPublishedById(int|string $materialId): ?array
    {
        $materialId = $this->requireId($materialId, 'Material ID');
        $statement = $this->prepareStatement(
            'SELECT ' . self::PUBLIC_DETAIL_COLUMNS . '
             FROM learning_materials
             WHERE id = :id AND status = \'published\'
             LIMIT 1'
        );
        $this->executeStatement($statement, ['id' => $materialId]);
        $material = $statement->fetch();

        return is_array($material) ? $material : null;
    }

    public function findPublishedBySlug(string $slug): ?array
    {
        $slug = $this->slugs->validate($slug);
        $statement = $this->prepareStatement(
            'SELECT ' . self::PUBLIC_DETAIL_COLUMNS . '
             FROM learning_materials
             WHERE slug = :slug AND status = \'published\'
             LIMIT 1'
        );
        $this->executeStatement($statement, ['slug' => $slug]);
        $material = $statement->fetch();

        return is_array($material) ? $material : null;
    }

    public function findForAdminById(int|string $materialId): ?array
    {
        $materialId = $this->requireId($materialId, 'Material ID');
        $statement = $this->prepareStatement(
            'SELECT ' . self::ADMIN_COLUMNS . '
             FROM learning_materials
             WHERE id = :id
             LIMIT 1'
        );
        $this->executeStatement($statement, ['id' => $materialId]);
        $material = $statement->fetch();

        return is_array($material) ? $material : null;
    }

    public function findForAdminBySlug(string $slug): ?array
    {
        $slug = $this->slugs->validate($slug);
        $statement = $this->prepareStatement(
            'SELECT ' . self::ADMIN_COLUMNS . '
             FROM learning_materials
             WHERE slug = :slug
             LIMIT 1'
        );
        $this->executeStatement($statement, ['slug' => $slug]);
        $material = $statement->fetch();

        return is_array($material) ? $material : null;
    }

    /** @return list<array<string, mixed>> */
    public function listPublished(array $options = []): array
    {
        $options = $this->listOptions($options, false);
        [$conditions, $parameters] = $this->conditions($options, false);
        $parameters['limit'] = $options['page_size'];
        $parameters['offset'] = $options['offset'];
        $statement = $this->prepareStatement(
            'SELECT ' . self::PUBLIC_LIST_COLUMNS . '
             FROM learning_materials
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY published_at DESC, id DESC
             LIMIT :limit OFFSET :offset'
        );
        $this->executeStatement($statement, $parameters);

        return $statement->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function listForAdmin(array $options = []): array
    {
        $options = $this->listOptions($options, true);
        [$conditions, $parameters] = $this->conditions($options, true);
        $parameters['limit'] = $options['page_size'];
        $parameters['offset'] = $options['offset'];
        $statement = $this->prepareStatement(
            'SELECT ' . self::ADMIN_COLUMNS . '
             FROM learning_materials
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY updated_at DESC, id DESC
             LIMIT :limit OFFSET :offset'
        );
        $this->executeStatement($statement, $parameters);

        return $statement->fetchAll();
    }

    public function countPublished(array $filters = []): int
    {
        $options = $this->listOptions($filters, false);
        [$conditions, $parameters] = $this->conditions($options, false);

        return $this->count($conditions, $parameters);
    }

    public function countForAdmin(array $filters = []): int
    {
        $options = $this->listOptions($filters, true);
        [$conditions, $parameters] = $this->conditions($options, true);

        return $this->count($conditions, $parameters);
    }

    /**
     * The creator ID is a separate trusted argument, never read from material data.
     *
     * @param array<string, mixed> $material
     */
    public function create(int|string $createdBy, array $material): int|string
    {
        $createdBy = $this->requireId($createdBy, 'Creator ID');
        $material = $this->materialData($material);
        $baseSlug = $material['slug'];

        for ($attempt = 1; $attempt <= self::MAX_SLUG_ATTEMPTS; ++$attempt) {
            $slug = $attempt === 1 ? $baseSlug : $this->slugs->withSuffix($baseSlug, $attempt);
            if ($this->slugExists($slug)) {
                continue;
            }

            $statement = $this->prepareStatement(
                'INSERT INTO learning_materials (
                    category_id, created_by, `type`, status, title, slug, description,
                    article_content, source_url, youtube_video_id, published_at
                 ) VALUES (
                    :category_id, :created_by, :type, :status, :title, :slug, :description,
                    :article_content, :source_url, :youtube_video_id,
                    CASE WHEN :publish_status = \'published\' THEN CURRENT_TIMESTAMP ELSE NULL END
                 )'
            );

            try {
                $this->executeStatement($statement, [
                    'category_id' => $material['category_id'],
                    'created_by' => $createdBy,
                    'type' => $material['type'],
                    'status' => $material['status'],
                    'publish_status' => $material['status'],
                    'title' => $material['title'],
                    'slug' => $slug,
                    'description' => $material['description'],
                    'article_content' => $material['article_content'],
                    'source_url' => $material['source_url'],
                    'youtube_video_id' => $material['youtube_video_id'],
                ]);
            } catch (PDOException $exception) {
                if ($this->isDuplicateKeyViolation($exception)) {
                    continue;
                }

                throw $exception;
            }

            $id = UnsignedBigIntId::normalize($this->database->lastInsertId());
            if ($id === null) {
                throw new UnexpectedValueException('Database did not return a valid material ID.');
            }

            return UnsignedBigIntId::toPhpValue($id);
        }

        throw new DomainException('A unique material slug could not be generated.');
    }

    /**
     * Content updates deliberately exclude status, published_at, and created_by.
     *
     * @param array<string, mixed> $material
     */
    public function updateForAdmin(int|string $materialId, array $material): ?string
    {
        $materialId = $this->requireId($materialId, 'Material ID');
        $material = $this->materialData($material);
        $baseSlug = $material['slug'];

        for ($attempt = 1; $attempt <= self::MAX_SLUG_ATTEMPTS; ++$attempt) {
            $slug = $attempt === 1 ? $baseSlug : $this->slugs->withSuffix($baseSlug, $attempt);
            if ($this->slugExists($slug, $materialId)) {
                continue;
            }

            $statement = $this->prepareStatement(
                'UPDATE learning_materials
                 SET category_id = :category_id, `type` = :type, title = :title, slug = :slug,
                     description = :description, article_content = :article_content,
                     source_url = :source_url, youtube_video_id = :youtube_video_id
                 WHERE id = :id'
            );

            try {
                $this->executeStatement($statement, [
                    'category_id' => $material['category_id'],
                    'type' => $material['type'],
                    'title' => $material['title'],
                    'slug' => $slug,
                    'description' => $material['description'],
                    'article_content' => $material['article_content'],
                    'source_url' => $material['source_url'],
                    'youtube_video_id' => $material['youtube_video_id'],
                    'id' => $materialId,
                ]);
            } catch (PDOException $exception) {
                if ($this->isDuplicateKeyViolation($exception)) {
                    continue;
                }

                throw $exception;
            }

            if ($statement->rowCount() > 0 || $this->findForAdminById($materialId) !== null) {
                return $slug;
            }

            return null;
        }

        throw new DomainException('A unique material slug could not be generated.');
    }

    public function setPublicationStatus(int|string $materialId, string $status): bool
    {
        $materialId = $this->requireId($materialId, 'Material ID');
        if (!in_array($status, ['draft', 'published'], true)) {
            throw new InvalidArgumentException('Invalid material publication status.');
        }

        $query = $status === 'published'
            ? "UPDATE learning_materials
               SET status = 'published', published_at = CURRENT_TIMESTAMP
               WHERE id = :id"
            : "UPDATE learning_materials
               SET status = 'draft', published_at = NULL
               WHERE id = :id";
        $statement = $this->prepareStatement($query);
        $this->executeStatement($statement, ['id' => $materialId]);

        return $statement->rowCount() === 1 || $this->findForAdminById($materialId) !== null;
    }

    public function deleteForAdmin(int|string $materialId): bool
    {
        $materialId = $this->requireId($materialId, 'Material ID');
        $statement = $this->prepareStatement(
            'DELETE FROM learning_materials WHERE id = :id'
        );
        $this->executeStatement($statement, ['id' => $materialId]);

        return $statement->rowCount() === 1;
    }

    private function materialData(array $material): array
    {
        $type = $material['type'] ?? null;
        $status = $material['status'] ?? null;
        if (!is_string($type) || !in_array($type, ['article', 'youtube', 'external_resource'], true)) {
            throw new InvalidArgumentException('Invalid material type.');
        }
        if (!is_string($status) || !in_array($status, ['draft', 'published'], true)) {
            throw new InvalidArgumentException('Invalid material publication status.');
        }

        $title = $this->requiredText($material['title'] ?? null, 'Material title', 180);
        $description = $this->requiredText($material['description'] ?? null, 'Material description', 500);
        $slug = $this->slugs->validate($material['slug'] ?? null);
        $categoryId = $this->optionalId($material['category_id'] ?? null, 'Category ID');
        $articleContent = $this->optionalText($material['article_content'] ?? null, 'Article content', 100000);
        $sourceUrl = $this->optionalText($material['source_url'] ?? null, 'Source URL', 2048);
        $youtubeVideoId = $this->optionalText($material['youtube_video_id'] ?? null, 'YouTube video ID', 11);

        if ($type === 'article' && ($articleContent === null || $sourceUrl !== null || $youtubeVideoId !== null)) {
            throw new InvalidArgumentException('Article fields do not match the material type.');
        }
        if (
            $type === 'youtube'
            && ($articleContent !== null || $sourceUrl === null || $youtubeVideoId === null
                || preg_match('/\A[A-Za-z0-9_-]{11}\z/D', $youtubeVideoId) !== 1)
        ) {
            throw new InvalidArgumentException('YouTube fields do not match the material type.');
        }
        if ($type === 'external_resource' && ($articleContent !== null || $sourceUrl === null || $youtubeVideoId !== null)) {
            throw new InvalidArgumentException('External resource fields do not match the material type.');
        }

        return [
            'category_id' => $categoryId,
            'type' => $type,
            'status' => $status,
            'title' => $title,
            'slug' => $slug,
            'description' => $description,
            'article_content' => $articleContent,
            'source_url' => $sourceUrl,
            'youtube_video_id' => $youtubeVideoId,
        ];
    }

    private function requiredText(mixed $value, string $label, int $maximumLength): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException($label . ' must be valid text.');
        }

        $value = trim($value);
        if ($value === '' || mb_strlen($value, 'UTF-8') > $maximumLength) {
            throw new InvalidArgumentException($label . ' is empty or exceeds its allowed length.');
        }
        if ($this->containsHtmlMarkup($value)) {
            throw new InvalidArgumentException($label . ' must not contain HTML markup.');
        }

        return $value;
    }

    private function optionalText(mixed $value, string $label, int $maximumLength): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException($label . ' must be valid text.');
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value, 'UTF-8') > $maximumLength) {
            throw new InvalidArgumentException($label . ' exceeds its allowed length.');
        }
        if ($this->containsHtmlMarkup($value)) {
            throw new InvalidArgumentException($label . ' must not contain HTML markup.');
        }

        return $value;
    }

    private function listOptions(array $options, bool $admin): array
    {
        if (!$admin && array_key_exists('status', $options)) {
            throw new InvalidArgumentException('Public material listings cannot filter by status.');
        }

        $search = $options['search'] ?? null;
        if ($search !== null) {
            if (!is_string($search) || !mb_check_encoding($search, 'UTF-8') || mb_strlen($search, 'UTF-8') > 100) {
                throw new InvalidArgumentException('Material search query is invalid.');
            }
            $search = trim($search);
            $search = $search === '' ? null : $search;
        }

        $type = $options['type'] ?? null;
        if ($type !== null && (!is_string($type) || !in_array($type, ['article', 'youtube', 'external_resource'], true))) {
            throw new InvalidArgumentException('Material type filter is invalid.');
        }
        $status = $options['status'] ?? null;
        if ($admin && $status !== null && (!is_string($status) || !in_array($status, ['draft', 'published'], true))) {
            throw new InvalidArgumentException('Material status filter is invalid.');
        }

        $categoryId = $this->optionalId($options['category_id'] ?? null, 'Category filter');
        $pageSize = $options['page_size'] ?? 20;
        if (!is_int($pageSize) || $pageSize < 10 || $pageSize > self::MAX_PAGE_SIZE) {
            throw new InvalidArgumentException('Material page size must be between 10 and 100.');
        }
        $page = $options['page'] ?? null;
        if ($page !== null) {
            if (!is_int($page) || $page < 1 || $page > self::MAX_PAGE) {
                throw new InvalidArgumentException('Material page is invalid.');
            }
            $derivedOffset = ($page - 1) * $pageSize;
        } else {
            $derivedOffset = 0;
        }

        $offset = $options['offset'] ?? $derivedOffset;
        if (
            !is_int($offset)
            || $offset < 0
            || $offset > (self::MAX_PAGE - 1) * self::MAX_PAGE_SIZE
            || ($page !== null && $offset !== $derivedOffset)
        ) {
            throw new InvalidArgumentException('Material pagination offset is invalid.');
        }

        return [
            'search' => $search,
            'type' => $type,
            'category_id' => $categoryId,
            'status' => $admin ? $status : null,
            'page_size' => $pageSize,
            'offset' => $offset,
        ];
    }

    private function conditions(array $options, bool $admin): array
    {
        $conditions = $admin ? [] : ["status = 'published'"];
        $parameters = [];

        if ($options['category_id'] !== null) {
            $conditions[] = 'category_id = :category_id';
            $parameters['category_id'] = $options['category_id'];
        }
        if ($options['type'] !== null) {
            $conditions[] = '`type` = :type';
            $parameters['type'] = $options['type'];
        }
        if ($admin && $options['status'] !== null) {
            $conditions[] = 'status = :status';
            $parameters['status'] = $options['status'];
        }
        if ($options['search'] !== null) {
            $search = '%' . str_replace(
                ['\\', '%', '_'],
                ['\\\\', '\\%', '\\_'],
                $options['search']
            ) . '%';
            $conditions[] = "(title LIKE :title_search ESCAPE '\\\\' OR description LIKE :description_search ESCAPE '\\\\')";
            $parameters['title_search'] = $search;
            $parameters['description_search'] = $search;
        }

        return [$conditions === [] ? ['1 = 1'] : $conditions, $parameters];
    }

    private function count(array $conditions, array $parameters): int
    {
        $statement = $this->prepareStatement(
            'SELECT COUNT(*) FROM learning_materials WHERE ' . implode(' AND ', $conditions)
        );
        $this->executeStatement($statement, $parameters);
        $count = $statement->fetchColumn();
        if ((!is_string($count) && !is_int($count)) || !ctype_digit((string) $count)) {
            throw new UnexpectedValueException('Database returned an invalid material count.');
        }

        return (int) $count;
    }

    private function slugExists(string $slug, int|string|null $excludeMaterialId = null): bool
    {
        if ($excludeMaterialId === null) {
            $statement = $this->prepareStatement(
                'SELECT id FROM learning_materials WHERE slug = :slug LIMIT 1'
            );
            $this->executeStatement($statement, ['slug' => $slug]);
        } else {
            $statement = $this->prepareStatement(
                'SELECT id FROM learning_materials WHERE slug = :slug AND id <> :exclude_id LIMIT 1'
            );
            $this->executeStatement($statement, ['slug' => $slug, 'exclude_id' => $excludeMaterialId]);
        }

        return $statement->fetchColumn() !== false;
    }

    private function optionalId(mixed $id, string $label): int|string|null
    {
        if ($id === null || $id === '') {
            return null;
        }

        $normalized = UnsignedBigIntId::normalize($id);
        if ($normalized === null) {
            throw new InvalidArgumentException($label . ' is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }

    private function requireId(int|string $id, string $label): int|string
    {
        $normalized = UnsignedBigIntId::normalize($id);
        if ($normalized === null) {
            throw new InvalidArgumentException($label . ' is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }

    private function isDuplicateKeyViolation(PDOException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23000'
            && (int) ($exception->errorInfo[1] ?? 0) === 1062;
    }

    private function containsHtmlMarkup(string $value): bool
    {
        return preg_match('/(?:<!--|<!DOCTYPE\b|<\/?[a-z][^>]*+>)/i', $value) === 1;
    }

    private function prepareStatement(string $query): PDOStatement
    {
        $statement = $this->database->prepare($query);
        if (!$statement instanceof PDOStatement) {
            throw new UnexpectedValueException('Database did not prepare a Learning material query.');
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
                throw new UnexpectedValueException('Database did not bind a Learning material query value.');
            }
        }

        if (!$statement->execute()) {
            throw new UnexpectedValueException('Database did not execute a Learning material query.');
        }
    }
}
