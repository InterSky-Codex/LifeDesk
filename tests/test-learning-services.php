<?php

declare(strict_types=1);

use App\Models\LearningCategory;
use App\Models\LearningMaterial;
use App\Models\User;
use App\Services\AuthService;
use App\Services\LearningCategoryService;
use App\Services\LearningMaterialService;
use App\Validators\LearningCategoryValidator;
use App\Validators\LearningMaterialValidator;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectLearningService(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectLearningServiceException(
    callable $callback,
    string $message,
    string $exceptionClass
): Throwable {
    try {
        $callback();
    } catch (Throwable $exception) {
        if ($exception instanceof $exceptionClass) {
            return $exception;
        }

        throw $exception;
    }

    throw new RuntimeException($message);
}

final class LearningServiceTestAuth extends AuthService
{
    public function __construct(private readonly ?array $principal)
    {
    }

    public function user(): ?array
    {
        return $this->principal;
    }
}

final class LearningServiceTestDatabase extends PDO
{
    /** @var list<array{query: string, parameters: array<string, mixed>}> */
    public array $queries = [];
    /** @var array<int, array<string, mixed>> */
    public array $categories = [];
    /** @var array<int, array<string, mixed>> */
    public array $materials = [];
    public bool $failNextStatement = false;
    public ?int $duplicateCategoryInsert = null;
    public int $affectedRows = 0;
    private int $nextCategoryId = 1;
    private int $nextMaterialId = 100;
    private int|string $insertedId = 0;

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new LearningServiceTestStatement($this, $query);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return (string) $this->insertedId;
    }

    /** @param array<string, mixed> $parameters */
    public function executeFake(string $query, array $parameters): mixed
    {
        $sql = preg_replace('/\s+/', ' ', trim($query)) ?? trim($query);
        $this->queries[] = ['query' => $query, 'parameters' => $parameters];
        $this->affectedRows = 0;

        if ($this->failNextStatement) {
            $this->failNextStatement = false;
            throw new PDOException('Unexpected fake database failure.');
        }

        if (str_starts_with($sql, 'SELECT COUNT(*) FROM learning_materials')) {
            return count($this->matchingMaterials($sql, $parameters));
        }
        if (str_starts_with($sql, 'SELECT id FROM learning_categories WHERE name = :name')) {
            $categoryId = $this->categoryIdByName((string) $parameters['name']);
            if (
                $categoryId !== null
                && isset($parameters['exclude_id'])
                && (string) $categoryId === (string) $parameters['exclude_id']
            ) {
                return false;
            }

            return $categoryId ?? false;
        }
        if (str_starts_with($sql, 'SELECT id FROM learning_materials WHERE slug = :slug')) {
            foreach ($this->materials as $material) {
                if ($material['slug'] !== $parameters['slug']) {
                    continue;
                }
                if (
                    isset($parameters['exclude_id'])
                    && (string) $material['id'] === (string) $parameters['exclude_id']
                ) {
                    continue;
                }

                return $material['id'];
            }

            return false;
        }
        if (str_starts_with($sql, 'SELECT') && str_contains($sql, 'FROM learning_categories')) {
            if (preg_match('/WHERE id = :id/', $sql) === 1) {
                $row = $this->categories[(int) $parameters['id']] ?? null;

                return $row === null ? false : $this->project($row, $sql);
            }
            if (preg_match('/WHERE name = :name/', $sql) === 1) {
                $categoryId = $this->categoryIdByName((string) $parameters['name']);
                $row = $categoryId === null ? null : $this->categories[$categoryId];

                return $row === null ? false : $this->project($row, $sql);
            }

            $rows = array_values($this->categories);
            if (str_contains($sql, 'WHERE EXISTS')) {
                $publishedCategoryIds = [];
                foreach ($this->materials as $material) {
                    if ($material['status'] === 'published' && $material['category_id'] !== null) {
                        $publishedCategoryIds[(string) $material['category_id']] = true;
                    }
                }
                $rows = array_values(array_filter(
                    $rows,
                    static fn (array $category): bool => isset($publishedCategoryIds[(string) $category['id']])
                ));
            }

            return array_map(fn (array $row): array => $this->project($row, $sql), $rows);
        }
        if (str_starts_with($sql, 'SELECT') && str_contains($sql, 'FROM learning_materials')) {
            if (preg_match('/WHERE id = :id/', $sql) === 1) {
                $row = $this->materials[(int) $parameters['id']] ?? null;
                if ($row !== null && str_contains($sql, "status = 'published'") && $row['status'] !== 'published') {
                    return false;
                }

                return $row === null ? false : $this->project($row, $sql);
            }
            if (preg_match('/WHERE slug = :slug/', $sql) === 1) {
                foreach ($this->materials as $row) {
                    if ($row['slug'] === $parameters['slug']) {
                        if (str_contains($sql, "status = 'published'") && $row['status'] !== 'published') {
                            return false;
                        }

                        return $this->project($row, $sql);
                    }
                }

                return false;
            }

            $rows = $this->matchingMaterials($sql, $parameters);
            $rows = array_slice(
                $rows,
                (int) ($parameters['offset'] ?? 0),
                (int) ($parameters['limit'] ?? count($rows))
            );

            return array_map(fn (array $row): array => $this->project($row, $sql), $rows);
        }
        if (str_starts_with($sql, 'INSERT INTO learning_categories')) {
            if ($this->duplicateCategoryInsert !== null) {
                $code = $this->duplicateCategoryInsert;
                $this->duplicateCategoryInsert = null;
                $this->throwConstraintViolation($code);
            }
            if ($this->categoryIdByName((string) $parameters['name']) !== null) {
                $this->throwConstraintViolation(1062);
            }

            $id = $this->nextCategoryId++;
            $this->categories[$id] = [
                'id' => $id,
                'name' => $parameters['name'],
                'created_at' => '2026-11-29 00:00:00',
                'updated_at' => '2026-11-29 00:00:00',
            ];
            $this->insertedId = $id;
            $this->affectedRows = 1;

            return true;
        }
        if (str_starts_with($sql, 'UPDATE learning_categories')) {
            $id = (int) $parameters['id'];
            if (!isset($this->categories[$id])) {
                return true;
            }
            $existingId = $this->categoryIdByName((string) $parameters['name']);
            if ($existingId !== null && $existingId !== $id) {
                $this->throwConstraintViolation(1062);
            }

            $this->categories[$id]['name'] = $parameters['name'];
            $this->affectedRows = 1;

            return true;
        }
        if (str_starts_with($sql, 'DELETE FROM learning_categories')) {
            $id = (int) $parameters['id'];
            foreach ($this->materials as $material) {
                if ((string) $material['category_id'] === (string) $id) {
                    $this->throwConstraintViolation(1451);
                }
            }
            unset($this->categories[$id]);
            $this->affectedRows = 1;

            return true;
        }
        if (str_starts_with($sql, 'INSERT INTO learning_materials')) {
            foreach ($this->materials as $material) {
                if ($material['slug'] === $parameters['slug']) {
                    $this->throwConstraintViolation(1062);
                }
            }

            $id = $this->nextMaterialId++;
            $this->materials[$id] = [
                'id' => $id,
                'category_id' => $parameters['category_id'],
                'created_by' => $parameters['created_by'],
                'type' => $parameters['type'],
                'status' => $parameters['status'],
                'title' => $parameters['title'],
                'slug' => $parameters['slug'],
                'description' => $parameters['description'],
                'article_content' => $parameters['article_content'],
                'source_url' => $parameters['source_url'],
                'youtube_video_id' => $parameters['youtube_video_id'],
                'created_at' => '2026-11-29 00:00:00',
                'updated_at' => '2026-11-29 00:00:00',
                'published_at' => $parameters['status'] === 'published' ? '2026-11-29 00:00:00' : null,
            ];
            $this->insertedId = $id;
            $this->affectedRows = 1;

            return true;
        }
        if (str_starts_with($sql, 'UPDATE learning_materials')) {
            $id = (int) $parameters['id'];
            if (!isset($this->materials[$id])) {
                return true;
            }
            if (str_contains($sql, 'SET status =')) {
                $published = str_contains($sql, "status = 'published'");
                $this->materials[$id]['status'] = $published ? 'published' : 'draft';
                $this->materials[$id]['published_at'] = $published ? '2026-11-29 00:00:00' : null;
            } else {
                foreach ($this->materials as $otherId => $material) {
                    if ($otherId !== $id && $material['slug'] === $parameters['slug']) {
                        $this->throwConstraintViolation(1062);
                    }
                }
                foreach ([
                    'category_id', 'type', 'title', 'slug', 'description',
                    'article_content', 'source_url', 'youtube_video_id',
                ] as $field) {
                    $this->materials[$id][$field] = $parameters[$field];
                }
            }
            $this->affectedRows = 1;

            return true;
        }
        if (str_starts_with($sql, 'DELETE FROM learning_materials')) {
            unset($this->materials[(int) $parameters['id']]);
            $this->affectedRows = 1;

            return true;
        }

        throw new LogicException('Unhandled fake Learning query: ' . $sql);
    }

    /** @param array<string, mixed> $parameters
     *  @return list<array<string, mixed>>
     */
    private function matchingMaterials(string $sql, array $parameters): array
    {
        $public = str_contains($sql, "status = 'published'");
        $rows = array_values(array_filter(
            $this->materials,
            static function (array $material) use ($public, $parameters): bool {
                if ($public && $material['status'] !== 'published') {
                    return false;
                }
                if (isset($parameters['status']) && $material['status'] !== $parameters['status']) {
                    return false;
                }
                if (isset($parameters['category_id'])
                    && (string) $material['category_id'] !== (string) $parameters['category_id']) {
                    return false;
                }
                if (isset($parameters['type']) && $material['type'] !== $parameters['type']) {
                    return false;
                }
                if (
                    isset($parameters['title_search'])
                    && !str_contains(
                        strtolower($material['title'] . ' ' . $material['description']),
                        strtolower(trim($parameters['title_search'], '%'))
                    )
                ) {
                    return false;
                }

                return true;
            }
        ));

        return $rows;
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed>
     */
    private function project(array $row, string $sql): array
    {
        $fromPosition = strpos($sql, ' FROM ');
        if ($fromPosition === false) {
            return $row;
        }
        $columns = substr($sql, strlen('SELECT '), $fromPosition - strlen('SELECT '));
        $projected = [];
        foreach (explode(',', $columns) as $column) {
            $name = trim(str_replace('`', '', $column));
            if (array_key_exists($name, $row)) {
                $projected[$name] = $row[$name];
            }
        }

        return $projected;
    }

    private function categoryIdByName(string $name): ?int
    {
        foreach ($this->categories as $id => $category) {
            if ($category['name'] === $name) {
                return $id;
            }
        }

        return null;
    }

    private function throwConstraintViolation(int $driverCode): never
    {
        $exception = new PDOException('Simulated Learning constraint failure.');
        $exception->errorInfo = ['23000', $driverCode, 'Simulated constraint detail.'];
        throw $exception;
    }
}

final class LearningServiceTestStatement extends PDOStatement
{
    private mixed $result = null;
    /** @var array<string, mixed> */
    private array $bindings = [];

    public function __construct(
        private readonly LearningServiceTestDatabase $database,
        private readonly string $query
    ) {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->bindings[ltrim((string) $param, ':')] = $value;

        return true;
    }

    public function execute(?array $params = null): bool
    {
        if ($params !== null) {
            $this->bindings = [];
            foreach ($params as $param => $value) {
                $this->bindings[ltrim((string) $param, ':')] = $value;
            }
        }
        $this->result = $this->database->executeFake($this->query, $this->bindings);

        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->result;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return is_array($this->result) ? $this->result : [];
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if (is_array($this->result)) {
            return array_values($this->result)[$column] ?? false;
        }

        return $this->result;
    }

    public function rowCount(): int
    {
        return $this->database->affectedRows;
    }
}

$database = new LearningServiceTestDatabase();
$adminAuth = new LearningServiceTestAuth([
    'id' => 77,
    'role' => 'administrator',
    'status' => 'active',
]);
$categoryService = new LearningCategoryService(
    new LearningCategory($database),
    new LearningCategoryValidator(),
    $adminAuth
);
$materialService = new LearningMaterialService(
    new LearningMaterial($database),
    new LearningMaterialValidator(),
    $adminAuth
);

$categoryId = $categoryService->createForAdmin(['name' => " Study \t Guides "]);
expectLearningService(
    $database->categories[$categoryId]['name'] === 'Study Guides',
    'Category creation did not validate and normalize the name.'
);
expectLearningServiceException(
    static fn () => $categoryService->createForAdmin(['name' => 'Study Guides']),
    'Duplicate category creation was accepted.',
    InvalidArgumentException::class
);
$database->duplicateCategoryInsert = 1062;
expectLearningServiceException(
    static fn () => $categoryService->createForAdmin(['name' => 'Concurrency conflict']),
    'A duplicate category race was not converted to a predictable validation error.',
    InvalidArgumentException::class
);
$updatedCategory = $categoryService->updateForAdmin($categoryId, ['name' => 'Study Guides']);
expectLearningService(
    $updatedCategory !== null
        && (string) $updatedCategory['id'] === (string) $categoryId
        && $updatedCategory['name'] === 'Study Guides',
    'Category update did not preserve the category ID or allow its unchanged name.'
);
expectLearningService(
    $categoryService->updateForAdmin(999, ['name' => 'Missing']) === null,
    'Updating a missing category did not return a predictable not-found result.'
);

$articleInput = [
    'title' => 'Plain text guide',
    'description' => 'A practical guide.',
    'article_content' => 'Text only.',
    'category_id' => $categoryId,
    'status' => 'published',
    'created_by' => 999,
];
$articleId = $materialService->createArticleDraft($articleInput);
$articleRecord = $database->materials[$articleId];
expectLearningService(
    $articleRecord['status'] === 'draft'
        && (string) $articleRecord['created_by'] === '77'
        && $articleRecord['published_at'] === null
        && $articleRecord['type'] === 'article',
    'Article draft creation trusted submitted publication or creator metadata.'
);

$youtubeId = 'AbC123_-xyz';
$youtubeMaterialId = $materialService->createYouTubeDraft([
    'title' => 'YouTube lesson',
    'description' => 'Official video.',
    'source_url' => 'https://www.youtube.com/watch?v=' . $youtubeId,
    'youtube_video_id' => $youtubeId,
]);
expectLearningService(
    $database->materials[$youtubeMaterialId]['status'] === 'draft',
    'Valid YouTube material was not created as a draft.'
);
$externalMaterialId = $materialService->createExternalResourceDraft([
    'title' => 'External reading',
    'description' => 'Reference resource.',
    'source_url' => 'https://example.test/guide',
]);
expectLearningService(
    $database->materials[$externalMaterialId]['type'] === 'external_resource',
    'Valid external resource was not created.'
);

foreach ([
    [
        'method' => 'createExternalResourceDraft',
        'input' => ['title' => 'Bad URL', 'description' => 'Invalid', 'source_url' => 'javascript:alert(1)'],
    ],
    [
        'method' => 'createYouTubeDraft',
        'input' => [
            'title' => 'Bad host',
            'description' => 'Invalid',
            'source_url' => 'https://youtube.com.evil.test/watch?v=' . $youtubeId,
            'youtube_video_id' => $youtubeId,
        ],
    ],
    [
        'method' => 'createYouTubeDraft',
        'input' => [
            'title' => 'Mismatched ID',
            'description' => 'Invalid',
            'source_url' => 'https://www.youtube.com/watch?v=' . $youtubeId,
            'youtube_video_id' => 'zYx987_-ABC',
        ],
    ],
] as $invalidCreation) {
    $before = count($database->queries);
    expectLearningServiceException(
        fn () => $materialService->{$invalidCreation['method']}($invalidCreation['input']),
        'Invalid material URL data reached model persistence.',
        InvalidArgumentException::class
    );
    expectLearningService(
        count($database->queries) === $before,
        'Invalid material URL data caused a persistence query.'
    );
}

$beforeInvalidUpdate = count($database->queries);
expectLearningServiceException(
    static fn () => $materialService->updateForAdmin($youtubeMaterialId, [
        'type' => 'youtube',
        'title' => 'Invalid update',
        'description' => 'Invalid URL.',
        'source_url' => 'javascript:alert(1)',
        'youtube_video_id' => $youtubeId,
    ]),
    'Invalid URL update was accepted.',
    InvalidArgumentException::class
);
$invalidUpdateQueries = array_slice($database->queries, $beforeInvalidUpdate);
expectLearningService(
    count(array_filter(
        $invalidUpdateQueries,
        static fn (array $query): bool => preg_match('/^\s*(INSERT|UPDATE|DELETE)\b/i', $query['query']) === 1
    )) === 0,
    'Invalid URL update reached a persistence operation.'
);

$draftUpdate = $materialService->updateForAdmin($externalMaterialId, [
    'type' => 'external_resource',
    'title' => 'External reading revised',
    'description' => 'Revised reference resource.',
    'source_url' => 'https://example.test/updated-guide',
    'status' => 'published',
]);
expectLearningService(
    $draftUpdate !== null
        && $database->materials[$externalMaterialId]['status'] === 'draft'
        && $database->materials[$externalMaterialId]['published_at'] === null,
    'Ordinary update published a draft through caller-supplied status.'
);

$database->materials[50] = [
    'id' => 50,
    'category_id' => null,
    'created_by' => 12,
    'type' => 'article',
    'status' => 'published',
    'title' => 'Published guide',
    'slug' => 'published-guide',
    'description' => 'Published description.',
    'article_content' => 'Published body.',
    'source_url' => null,
    'youtube_video_id' => null,
    'created_at' => '2026-11-29 00:00:00',
    'updated_at' => '2026-11-29 00:00:00',
    'published_at' => '2026-11-29 00:00:00',
];
$database->materials[51] = [
    ...$database->materials[50],
    'id' => 51,
    'status' => 'draft',
    'title' => 'Draft guide',
    'slug' => 'draft-guide',
    'published_at' => null,
];
expectLearningService(
    $materialService->findPublishedBySlug('draft-guide') === null
        && $materialService->findPublishedById(51) === null,
    'A public material lookup returned a draft.'
);
$publicList = $materialService->listPublished(['page' => '1', 'page_size' => '10']);
expectLearningService(
    $publicList['total'] === 1
        && count($publicList['materials']) === 1
        && !array_key_exists('status', $publicList['materials'][0]),
    'Public listing included a draft or exposed its status field.'
);
$adminList = $materialService->listForAdmin(['status' => 'draft', 'page' => '1']);
expectLearningService(
    $adminList['total'] >= 1
        && in_array('draft', array_column($adminList['materials'], 'status'), true),
    'Administrator listing did not include requested drafts.'
);

$beforePublish = count($database->queries);
expectLearningService(
    $materialService->publishForAdmin($articleId)
        && $database->materials[$articleId]['status'] === 'published'
        && $database->materials[$articleId]['published_at'] !== null
        && (string) $database->materials[$articleId]['created_by'] === '77',
    'Dedicated publish operation did not publish the article.'
);
$publishQueries = array_slice($database->queries, $beforePublish);
expectLearningService(
    count($publishQueries) === 2
        && str_contains($publishQueries[0]['query'], 'FROM learning_materials')
        && str_contains($publishQueries[1]['query'], "SET status = 'published'"),
    'Publishing did not validate the stored material before changing its status.'
);

$database->materials[52] = [
    ...$database->materials[$articleId],
    'id' => 52,
    'status' => 'draft',
    'title' => 'Invalid article',
    'slug' => 'invalid-article',
    'article_content' => '<script>bad()</script>',
    'published_at' => null,
];
$beforeInvalidPublish = count($database->queries);
expectLearningServiceException(
    static fn () => $materialService->publishForAdmin(52),
    'Invalid stored material was published.',
    InvalidArgumentException::class
);
$invalidPublishQueries = array_slice($database->queries, $beforeInvalidPublish);
expectLearningService(
    count($invalidPublishQueries) === 1
        && str_contains($invalidPublishQueries[0]['query'], 'FROM learning_materials')
        && $database->materials[52]['status'] === 'draft',
    'Validation failure reached the publication status update.'
);
expectLearningService(
    !$materialService->publishForAdmin(999),
    'A missing material was reported as published.'
);
$missingPublishQuery = $database->queries[array_key_last($database->queries)];
expectLearningService(
    str_starts_with(ltrim($missingPublishQuery['query']), 'SELECT')
        && !str_contains($missingPublishQuery['query'], 'SET status'),
    'Missing material reached the publication status update.'
);

$publishedUpdate = $materialService->updateForAdmin($articleId, [
    'type' => 'article',
    'title' => 'Plain text guide revised',
    'description' => 'Revised description.',
    'article_content' => 'Revised plain text.',
    'category_id' => $categoryId,
    'created_by' => 999,
    'status' => 'draft',
]);
expectLearningService(
    $publishedUpdate !== null
        && $database->materials[$articleId]['status'] === 'published'
        && (string) $database->materials[$articleId]['created_by'] === '77',
    'Ordinary content update changed publication state or creator attribution.'
);
expectLearningService(
    $materialService->unpublishForAdmin($articleId)
        && $database->materials[$articleId]['status'] === 'draft'
        && $database->materials[$articleId]['published_at'] === null,
    'Dedicated unpublish operation did not clear publication state.'
);
$database->materials[53] = [
    ...$database->materials[52],
    'id' => 53,
    'status' => 'published',
    'title' => 'Invalid published article',
    'slug' => 'invalid-published-article',
    'published_at' => '2026-11-29 00:00:00',
];
expectLearningService(
    $materialService->unpublishForAdmin(53)
        && $database->materials[53]['status'] === 'draft'
        && $database->materials[53]['published_at'] === null,
    'Unpublishing incorrectly validated existing content.'
);

$database->materials[60] = [
    ...$database->materials[50],
    'id' => 60,
    'status' => 'draft',
    'title' => 'Same title',
    'slug' => 'same-title',
    'published_at' => null,
];
$collisionId = $materialService->createArticleDraft([
    'title' => 'Same title',
    'description' => 'Another guide.',
    'article_content' => 'Another plain text body.',
]);
expectLearningService(
    $database->materials[$collisionId]['slug'] === 'same-title-2',
    'Material service did not preserve model slug-collision handling.'
);

$database->materials[$collisionId]['category_id'] = $categoryId;
expectLearningServiceException(
    static fn () => $categoryService->deleteForAdmin($categoryId),
    'A category referenced by materials was deleted.',
    DomainException::class
);
expectLearningServiceException(
    static fn () => $materialService->listPublished(['page_size' => '101']),
    'Invalid pagination reached material persistence.',
    InvalidArgumentException::class
);
expectLearningServiceException(
    static fn () => $materialService->listForAdmin(['status' => 'archived']),
    'Invalid administrator filter reached material persistence.',
    InvalidArgumentException::class
);

$regularAuth = new LearningServiceTestAuth([
    'id' => 88,
    'role' => 'regular_user',
    'status' => 'active',
]);
$regularCategories = new LearningCategoryService(
    new LearningCategory($database),
    new LearningCategoryValidator(),
    $regularAuth
);
$regularMaterials = new LearningMaterialService(
    new LearningMaterial($database),
    new LearningMaterialValidator(),
    $regularAuth
);
$beforeDeniedOperations = count($database->queries);
expectLearningServiceException(
    static fn () => $regularCategories->createForAdmin([
        'name' => 'Denied',
        'role' => 'administrator',
    ]),
    'A regular user created an admin category.',
    DomainException::class
);
expectLearningServiceException(
    static fn () => $regularMaterials->publishForAdmin($articleId),
    'A regular user published a material.',
    DomainException::class
);
expectLearningServiceException(
    static fn () => $regularMaterials->listForAdmin(),
    'A regular user listed admin materials.',
    DomainException::class
);
expectLearningService(
    count($database->queries) === $beforeDeniedOperations,
    'A denied admin operation reached persistence.'
);
$guestMaterials = new LearningMaterialService(
    new LearningMaterial($database),
    new LearningMaterialValidator(),
    new LearningServiceTestAuth(null)
);
expectLearningServiceException(
    static fn () => $guestMaterials->deleteForAdmin($articleId),
    'An unauthenticated caller reached an admin material operation.',
    DomainException::class
);

$database->failNextStatement = true;
expectLearningServiceException(
    static fn () => $categoryService->listForAdmin(),
    'An unexpected persistence failure was swallowed.',
    PDOException::class
);

fwrite(STDOUT, "Learning service tests passed with a fake PDO and trusted AuthService principal.\n");
