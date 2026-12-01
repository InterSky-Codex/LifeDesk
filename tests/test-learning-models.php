<?php

declare(strict_types=1);

use App\Models\LearningCategory;
use App\Models\LearningMaterial;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectLearningModel(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectLearningModelException(callable $callback, string $message, string $exceptionClass): Throwable
{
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

final class RecordingLearningDatabase extends PDO
{
    /** @var list<array{query: string, parameters: array, types: array}> */
    public array $executions = [];
    /** @var array<string, int|string> */
    public array $categoryNames = [];
    /** @var array<string, int|string> */
    public array $materialSlugs = [];
    /** @var list<array> */
    public array $multipleResults = [];
    public mixed $singleResult = false;
    public mixed $scalarResult = 0;
    public int $affectedRows = 1;
    public string $insertId = '101';
    public ?int $duplicateCategoryInsert = null;
    public ?int $duplicateMaterialInsert = null;
    public ?int $duplicateMaterialUpdate = null;
    public bool $restrictCategoryDelete = false;

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new RecordingLearningStatement($this, $query);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return $this->insertId;
    }

    /** @param array<string, mixed> $parameters
     *  @param array<string, int> $types
     */
    public function executeFake(string $query, array $parameters, array $types): mixed
    {
        $this->executions[] = ['query' => $query, 'parameters' => $parameters, 'types' => $types];
        $trimmedQuery = ltrim($query);
        $normalizedQuery = preg_replace('/\s+/', ' ', $trimmedQuery) ?? $trimmedQuery;

        if (str_starts_with($trimmedQuery, 'SELECT COUNT(*)')) {
            return $this->scalarResult;
        }
        if (str_starts_with($trimmedQuery, 'SELECT id FROM learning_materials WHERE slug')) {
            $existingId = $this->materialSlugs[$parameters['slug']] ?? false;
            if (
                $existingId !== false
                && isset($parameters['exclude_id'])
                && (string) $existingId === (string) $parameters['exclude_id']
            ) {
                return false;
            }

            return $existingId;
        }
        if (str_starts_with($normalizedQuery, 'SELECT id FROM learning_categories WHERE name')) {
            $existingId = $this->categoryNames[$parameters['name']] ?? false;
            if (
                $existingId !== false
                && isset($parameters['exclude_id'])
                && (string) $existingId === (string) $parameters['exclude_id']
            ) {
                return false;
            }

            return $existingId;
        }
        if (
            str_starts_with($trimmedQuery, 'SELECT id, name')
            && str_contains($query, 'FROM learning_categories')
            && str_contains($query, 'WHERE name = :name')
        ) {
            $id = $this->categoryNames[$parameters['name']] ?? null;

            return $id === null
                ? false
                : ['id' => $id, 'name' => $parameters['name'], 'created_at' => 'now', 'updated_at' => 'now'];
        }
        if (str_starts_with($trimmedQuery, 'SELECT')) {
            if (str_contains($query, 'FROM learning_materials') || str_contains($query, 'FROM learning_categories')) {
                if (str_contains($query, 'WHERE id = :id') || str_contains($query, 'WHERE slug = :slug')) {
                    return $this->singleResult;
                }

                return array_shift($this->multipleResults) ?? [];
            }
        }
        if (str_starts_with($trimmedQuery, 'INSERT INTO learning_categories')) {
            if ($this->duplicateCategoryInsert !== null) {
                $code = $this->duplicateCategoryInsert;
                $this->duplicateCategoryInsert = null;
                $this->throwConstraintViolation($code);
            }
            $this->categoryNames[$parameters['name']] = $this->insertId;
        }
        if (str_starts_with($trimmedQuery, 'INSERT INTO learning_materials')) {
            if ($this->duplicateMaterialInsert !== null) {
                $code = $this->duplicateMaterialInsert;
                $this->duplicateMaterialInsert = null;
                $this->throwConstraintViolation($code);
            }
            $this->materialSlugs[$parameters['slug']] = $this->insertId;
        }
        if (str_starts_with($trimmedQuery, 'UPDATE learning_materials')) {
            if ($this->duplicateMaterialUpdate !== null) {
                $code = $this->duplicateMaterialUpdate;
                $this->duplicateMaterialUpdate = null;
                $this->throwConstraintViolation($code);
            }
            if (isset($parameters['slug'])) {
                $this->materialSlugs[$parameters['slug']] = $parameters['id'];
            }
        }
        if (str_starts_with($trimmedQuery, 'DELETE FROM learning_categories') && $this->restrictCategoryDelete) {
            $this->throwConstraintViolation(1451);
        }

        return true;
    }

    private function throwConstraintViolation(int $driverCode): never
    {
        $exception = new PDOException('Simulated database constraint failure.');
        $exception->errorInfo = ['23000', $driverCode, 'Simulated constraint detail.'];
        throw $exception;
    }
}

final class RecordingLearningStatement extends PDOStatement
{
    private mixed $result = null;
    /** @var array<string, mixed> */
    private array $bindings = [];
    /** @var array<string, int> */
    private array $types = [];

    public function __construct(
        private readonly RecordingLearningDatabase $database,
        private readonly string $query
    ) {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $name = ':' . ltrim((string) $param, ':');
        $this->bindings[$name] = $value;
        $this->types[$name] = $type;

        return true;
    }

    public function execute(?array $params = null): bool
    {
        if ($params !== null) {
            $this->bindings = [];
            $this->types = [];
            foreach ($params as $param => $value) {
                $name = ':' . ltrim((string) $param, ':');
                $this->bindings[$name] = $value;
                $this->types[$name] = is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR;
            }
        }

        $parameters = [];
        $types = [];
        foreach ($this->bindings as $param => $value) {
            $name = ltrim($param, ':');
            $parameters[$name] = $value;
            $types[$name] = $this->types[$param];
        }
        $this->result = $this->database->executeFake($this->query, $parameters, $types);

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

$database = new RecordingLearningDatabase();
$categories = new LearningCategory($database);
$database->categoryNames['Study Guides'] = 8;
expectLearningModel($categories->nameExists('Study Guides'), 'Category existence lookup missed a duplicate.');
expectLearningModel(
    !$categories->nameExists('Study Guides', 8),
    'Category update duplicate check did not exclude its own ID.'
);
$nameLookup = $database->executions[array_key_last($database->executions)];
expectLearningModel(
    str_contains($nameLookup['query'], 'id <> :exclude_id')
        && $nameLookup['parameters'] === ['name' => 'Study Guides', 'exclude_id' => 8],
    'Category duplicate lookup did not bind the exclusion ID.'
);
$database->categoryNames['Reference'] = 9;
expectLearningModel(
    $categories->nameExists('Study Guides', 9),
    'Another category was allowed to reuse an existing name.'
);

$database->insertId = '42';
expectLearningModel($categories->create('  New   Category ') === 42, 'Category create did not normalize its name or return its ID.');
$categoryInsert = $database->executions[array_key_last($database->executions)];
expectLearningModel(
    str_contains($categoryInsert['query'], 'INSERT INTO learning_categories')
        && $categoryInsert['parameters'] === ['name' => 'New Category']
        && $categoryInsert['types']['name'] === PDO::PARAM_STR,
    'Category insert did not use a normalized prepared value.'
);

$database->duplicateCategoryInsert = 1062;
$duplicateCategory = expectLearningModelException(
    static fn () => $categories->create('New Category'),
    'Duplicate category insert did not report a conflict.',
    DomainException::class
);
expectLearningModel(
    $duplicateCategory->getMessage() === 'A category with this name already exists.'
        && !str_contains($duplicateCategory->getMessage(), 'Simulated'),
    'Category unique violation exposed internal database details.'
);

$database->restrictCategoryDelete = true;
$restrictedDelete = expectLearningModelException(
    static fn () => $categories->delete(8),
    'Referenced category deletion was not rejected.',
    DomainException::class
);
expectLearningModel(
    str_contains($restrictedDelete->getMessage(), 'materials reference it'),
    'Restricted category deletion did not return a safe application error.'
);
$database->restrictCategoryDelete = false;

$database->multipleResults = [[['id' => 8, 'name' => 'Study Guides']]];
expectLearningModel(count($categories->all()) === 1, 'Category listing failed to return its fake row.');
$allCategoriesQuery = $database->executions[array_key_last($database->executions)];
expectLearningModel(
    str_contains($allCategoriesQuery['query'], 'ORDER BY name ASC, id ASC'),
    'Category list did not use stable ordering.'
);

$database->multipleResults = [[['id' => 8, 'name' => 'Study Guides']]];
$categories->allForPublic();
$publicCategoriesQuery = $database->executions[array_key_last($database->executions)];
expectLearningModel(
    str_contains($publicCategoriesQuery['query'], 'learning_materials.status = \'published\''),
    'Public category listing could reveal categories that only contain drafts.'
);

$materials = new LearningMaterial($database);
$article = [
    'type' => 'article',
    'status' => 'draft',
    'title' => 'Learning notes',
    'slug' => 'learning-notes',
    'description' => 'A plain-text guide.',
    'article_content' => 'Text only.',
    'source_url' => null,
    'youtube_video_id' => null,
    'category_id' => null,
    'created_by' => 999,
    'published_at' => '1999-01-01 00:00:00',
];
$database->materialSlugs['learning-notes'] = 7;
$database->insertId = '100';
expectLearningModel($materials->create(77, $article) === 100, 'Material create did not return the inserted ID.');
$materialInsert = $database->executions[array_key_last($database->executions)];
expectLearningModel(
    $materialInsert['parameters']['created_by'] === 77
        && !isset($materialInsert['parameters']['published_at'])
        && $materialInsert['parameters']['slug'] === 'learning-notes-2'
        && str_contains($materialInsert['query'], 'CASE WHEN :publish_status')
        && $materialInsert['parameters']['publish_status'] === 'draft',
    'Material insert trusted caller metadata, reused a slug, or omitted the server publication state.'
);

$database->materialSlugs = [];
$database->duplicateMaterialInsert = 1062;
$database->insertId = '101';
expectLearningModel($materials->create(77, $article) === 101, 'A slug race did not retry with a unique suffix.');
$raceRetryQueries = array_slice($database->executions, -4);
$raceInsertQueries = array_values(array_filter(
    $raceRetryQueries,
    static fn (array $execution): bool => str_starts_with(ltrim($execution['query']), 'INSERT INTO learning_materials')
));
expectLearningModel(
    count($raceInsertQueries) === 2
        && $raceInsertQueries[0]['parameters']['slug'] === 'learning-notes'
        && $raceInsertQueries[1]['parameters']['slug'] === 'learning-notes-2',
    'Concurrent slug conflict did not retry without overwriting an existing material.'
);

$database->singleResult = false;
expectLearningModel($materials->findPublishedById(7) === null, 'Public lookup unexpectedly returned a missing material.');
$publicIdQuery = $database->executions[array_key_last($database->executions)];
expectLearningModel(
    str_contains($publicIdQuery['query'], "status = 'published'")
        && !str_contains($publicIdQuery['query'], 'created_by'),
    'Public ID lookup did not enforce published status or exposed creator attribution.'
);
$materials->findPublishedBySlug('learning-notes');
$publicSlugQuery = $database->executions[array_key_last($database->executions)];
expectLearningModel(
    str_contains($publicSlugQuery['query'], "status = 'published'"),
    'Public slug lookup did not enforce published status.'
);
$materials->findForAdminById(7);
$adminIdQuery = $database->executions[array_key_last($database->executions)];
expectLearningModel(
    !str_contains($adminIdQuery['query'], "status = 'published'")
        && str_contains($adminIdQuery['query'], 'created_by'),
    'Administrative detail lookup did not remain separate from public lookup.'
);

$database->multipleResults = [[]];
$materials->listPublished([
    'search' => '100%_\\',
    'type' => 'article',
    'category_id' => 12,
    'page' => 2,
    'page_size' => 20,
    'offset' => 20,
]);
$publicListQuery = $database->executions[array_key_last($database->executions)];
expectLearningModel(
    str_contains($publicListQuery['query'], "WHERE status = 'published'")
        && str_contains($publicListQuery['query'], 'AND category_id = :category_id')
        && str_contains($publicListQuery['query'], 'AND `type` = :type')
        && str_contains($publicListQuery['query'], 'ORDER BY published_at DESC, id DESC')
        && $publicListQuery['parameters']['title_search'] === '%100\\%\\_\\\\%'
        && $publicListQuery['parameters']['limit'] === 20
        && $publicListQuery['parameters']['offset'] === 20
        && $publicListQuery['types']['category_id'] === PDO::PARAM_INT,
    'Published listing filters were not bound, escaped, paginated, or status-scoped.'
);

$database->scalarResult = '3';
expectLearningModel(
    $materials->countPublished(['type' => 'youtube']) === 3,
    'Published material count returned an invalid result.'
);
$publicCountQuery = $database->executions[array_key_last($database->executions)];
expectLearningModel(
    str_contains($publicCountQuery['query'], "status = 'published'"),
    'Published count omitted its published-only condition.'
);

$database->multipleResults = [[]];
$materials->listForAdmin(['status' => 'draft']);
$adminListQuery = $database->executions[array_key_last($database->executions)];
expectLearningModel(
    !str_contains($adminListQuery['query'], "status = 'published'")
        && str_contains($adminListQuery['query'], 'status = :status')
        && $adminListQuery['parameters']['status'] === 'draft',
    'Administrative listing did not include drafts through its separate query.'
);

$updatedMaterial = [...$article, 'created_by' => 999, 'status' => 'published', 'published_at' => '1999-01-01 00:00:00'];
$database->materialSlugs = [];
$database->affectedRows = 1;
expectLearningModel(
    $materials->updateForAdmin(100, $updatedMaterial) === 'learning-notes',
    'Admin material update did not return its persisted slug.'
);
$updateQuery = $database->executions[array_key_last($database->executions)];
expectLearningModel(
    str_starts_with(ltrim($updateQuery['query']), 'UPDATE learning_materials')
        && !str_contains($updateQuery['query'], 'created_by =')
        && !str_contains($updateQuery['query'], 'status =')
        && !str_contains($updateQuery['query'], 'published_at =')
        && !isset($updateQuery['parameters']['created_by'], $updateQuery['parameters']['status']),
    'Content update allowed caller input to change creator attribution or publication state.'
);

$database->affectedRows = 1;
expectLearningModel(
    $materials->setPublicationStatus(100, 'published'),
    'Publishing a material did not report success.'
);
$publishQuery = $database->executions[array_key_last($database->executions)];
expectLearningModel(
    str_contains($publishQuery['query'], "status = 'published'")
        && str_contains($publishQuery['query'], 'published_at = CURRENT_TIMESTAMP'),
    'Publish operation did not generate publication time in the database.'
);
expectLearningModel(
    $materials->setPublicationStatus(100, 'draft'),
    'Unpublishing a material did not report success.'
);
$unpublishQuery = $database->executions[array_key_last($database->executions)];
expectLearningModel(
    str_contains($unpublishQuery['query'], "status = 'draft'")
        && str_contains($unpublishQuery['query'], 'published_at = NULL'),
    'Unpublish operation did not clear publication time.'
);

$beforeInvalid = count($database->executions);
expectLearningModelException(
    static fn () => $materials->findPublishedById('18446744073709551616'),
    'An out-of-range unsigned BIGINT material ID was accepted.',
    InvalidArgumentException::class
);
expectLearningModelException(
    static fn () => $materials->listPublished(['status' => 'draft']),
    'A public query accepted a caller-supplied draft filter.',
    InvalidArgumentException::class
);
expectLearningModelException(
    static fn () => $materials->setPublicationStatus(100, 'archived'),
    'An unsupported publication status was accepted.',
    InvalidArgumentException::class
);
expectLearningModelException(
    static fn () => $materials->create(77, [...$article, 'slug' => 'unsafe slug']),
    'An unsafe slug reached the material insert.',
    InvalidArgumentException::class
);
expectLearningModelException(
    static fn () => $materials->create(77, [...$article, 'article_content' => '<script>alert(1)</script>']),
    'The model accepted raw HTML article content.',
    InvalidArgumentException::class
);
expectLearningModel(count($database->executions) === $beforeInvalid, 'Invalid model input reached PDO.');

fwrite(STDOUT, "Learning model tests passed with a PDO double.\n");
