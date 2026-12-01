<?php

declare(strict_types=1);

use App\Controllers\Admin\LearningController;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AdminMiddleware;
use App\Models\LearningCategory;
use App\Models\LearningMaterial;
use App\Services\AuthService;
use App\Services\LearningCategoryService;
use App\Services\LearningMaterialService;
use App\Validators\LearningCategoryValidator;
use App\Validators\LearningMaterialValidator;
require dirname(__DIR__) . '/vendor/autoload.php';

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}
if (!function_exists('h')) {
    function h(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

function expectLearningController(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class LearningControllerTestAuth extends AuthService
{
    public function __construct(private readonly ?array $principal)
    {
    }

    public function user(): ?array
    {
        return $this->principal;
    }
}

final class LearningControllerTestDatabase extends PDO
{
    /** @var list<array{query: string, parameters: array<string, mixed>}> */
    public array $queries = [];
    /** @var array<int, array<string, mixed>> */
    public array $categories = [];
    /** @var array<int, array<string, mixed>> */
    public array $materials = [];
    public bool $failNextStatement = false;
    public int $affectedRows = 0;
    private int $nextCategoryId = 1;
    private int $nextMaterialId = 100;
    private int|string $insertedId = 0;

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new LearningControllerTestStatement($this, $query);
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
            throw new PDOException('Sensitive database detail and SQL text.');
        }

        if (str_starts_with($sql, 'SELECT id FROM learning_categories WHERE name = :name')) {
            foreach ($this->categories as $category) {
                if ($category['name'] === $parameters['name']) {
                    return $category['id'];
                }
            }

            return false;
        }
        if (str_starts_with($sql, 'SELECT id FROM learning_materials WHERE slug = :slug')) {
            foreach ($this->materials as $material) {
                if ($material['slug'] === $parameters['slug']) {
                    return $material['id'];
                }
            }

            return false;
        }
        if (str_starts_with($sql, 'SELECT COUNT(*) FROM learning_materials')) {
            return count($this->matchingMaterials($parameters));
        }
        if (str_starts_with($sql, 'SELECT') && str_contains($sql, 'FROM learning_categories')) {
            if (preg_match('/WHERE id = :id/', $sql) === 1) {
                $category = $this->categories[(int) $parameters['id']] ?? null;

                return $category === null ? false : $this->project($category, $sql);
            }

            return array_map(
                fn (array $category): array => $this->project($category, $sql),
                array_values($this->categories)
            );
        }
        if (str_starts_with($sql, 'SELECT') && str_contains($sql, 'FROM learning_materials')) {
            if (preg_match('/WHERE id = :id/', $sql) === 1) {
                $material = $this->materials[(int) $parameters['id']] ?? null;

                return $material === null ? false : $this->project($material, $sql);
            }

            $rows = $this->matchingMaterials($parameters);
            $rows = array_slice(
                $rows,
                (int) ($parameters['offset'] ?? 0),
                (int) ($parameters['limit'] ?? count($rows))
            );

            return array_map(fn (array $material): array => $this->project($material, $sql), $rows);
        }
        if (str_starts_with($sql, 'INSERT INTO learning_categories')) {
            foreach ($this->categories as $category) {
                if ($category['name'] === $parameters['name']) {
                    $this->throwConstraintViolation(1062);
                }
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
            foreach ($this->categories as $otherId => $category) {
                if ($otherId !== $id && $category['name'] === $parameters['name']) {
                    $this->throwConstraintViolation(1062);
                }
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
                'published_at' => null,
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

        throw new RuntimeException('Unhandled fake Learning query: ' . $sql);
    }

    /** @param array<string, mixed> $parameters
     *  @return list<array<string, mixed>>
     */
    private function matchingMaterials(array $parameters): array
    {
        return array_values(array_filter(
            $this->materials,
            static fn (array $material): bool => !isset($parameters['status'])
                || $material['status'] === $parameters['status']
        ));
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

    private function throwConstraintViolation(int $driverCode): never
    {
        $exception = new PDOException('Simulated Learning constraint failure.');
        $exception->errorInfo = ['23000', $driverCode, 'Simulated constraint detail.'];
        throw $exception;
    }
}

final class LearningControllerTestStatement extends PDOStatement
{
    private mixed $result = null;
    /** @var array<string, mixed> */
    private array $bindings = [];

    public function __construct(
        private readonly LearningControllerTestDatabase $database,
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

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        if (is_array($this->result) && array_is_list($this->result)) {
            return $this->result[0] ?? false;
        }

        return $this->result;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return is_array($this->result) && array_is_list($this->result)
            ? $this->result
            : [];
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if (is_array($this->result)) {
            if (array_is_list($this->result)) {
                $first = $this->result[0] ?? null;

                return is_array($first) ? (array_values($first)[$column] ?? false) : false;
            }

            return array_values($this->result)[$column] ?? false;
        }

        return $this->result;
    }

    public function rowCount(): int
    {
        return $this->database->affectedRows;
    }
}

function learningAdminController(
    LearningControllerTestDatabase $database,
    ?array $principal
): LearningController {
    $auth = new LearningControllerTestAuth($principal);

    return new LearningController(
        new LearningCategoryService(
            new LearningCategory($database),
            new LearningCategoryValidator(),
            $auth
        ),
        new LearningMaterialService(
            new LearningMaterial($database),
            new LearningMaterialValidator(),
            $auth
        ),
        new AdminMiddleware($auth)
    );
}

function learningAdminRequest(
    string $method,
    array $query = [],
    array $post = [],
    array $routeParameters = [],
    string $path = '/admin/learning'
): Request {
    $_GET = $query;
    $_POST = $post;

    return new Request($method, $path, $routeParameters);
}

$_SESSION = ['csrf_token' => 'valid-token'];
$database = new LearningControllerTestDatabase();
$admin = learningAdminController($database, ['id' => 77, 'role' => 'administrator']);

$adminDashboard = $admin->dashboard(learningAdminRequest('GET'));
expectLearningController(
    $adminDashboard->statusCode() === 302
        && $adminDashboard->header('Location') === '/learning',
    'An administrator did not receive redirect to /learning from dashboard.'
);

$adminIndex = $admin->index(learningAdminRequest('GET', path: '/learning'));
expectLearningController(
    $adminIndex->statusCode() === 200
        && $adminIndex->header('Content-Type') === 'text/html; charset=UTF-8'
        && str_contains($adminIndex->content(), '<h1>Learning Hub</h1>')
        && str_contains($adminIndex->content(), '/assets/css/learning-admin.css')
        && str_contains($adminIndex->content(), '/assets/js/learning-admin.js'),
    'An administrator did not receive the rendered Learning Hub interface at /learning.'
);

$namedAdmin = learningAdminController($database, [
    'id' => 77,
    'name' => 'LifeDesk Administrator',
    'role' => 'administrator',
]);
$namedIndex = $namedAdmin->index(learningAdminRequest('GET', path: '/learning'));
expectLearningController(
    str_contains($namedIndex->content(), 'LifeDesk Administrator')
        && !str_contains($namedIndex->content(), '<span class="profile-name">Administrator</span>'),
    'The rendered page did not display the authenticated administrator name.'
);
$beforeWrongReadMethod = count($database->queries);
$postDashboard = $admin->dashboard(learningAdminRequest('POST'));
expectLearningController(
    $postDashboard->statusCode() === 405
        && $postDashboard->header('Content-Type') === 'text/html; charset=UTF-8'
        && count($database->queries) === $beforeWrongReadMethod,
    'A non-GET request reached a Learning read action.'
);

$categoryList = $admin->categories(learningAdminRequest('GET', [], [], [], '/admin/learning/categories'));
expectLearningController(
    $categoryList->statusCode() === 200
        && str_contains($categoryList->content(), '<h1>Categories</h1>')
        && str_contains($categoryList->content(), 'name="name"'),
    'The category listing did not render HTML and its create form.'
);

$emptyMaterialList = $admin->materials(
    learningAdminRequest('GET', [], [], [], '/admin/learning/materials')
);
expectLearningController(
    $emptyMaterialList->statusCode() === 200
        && str_contains($emptyMaterialList->content(), '<h1>Materials</h1>')
        && str_contains($emptyMaterialList->content(), 'No materials found')
        && str_contains($emptyMaterialList->content(), 'data-material-type'),
    'The material listing did not render its empty state and creation form.'
);

$regular = learningAdminController($database, ['id' => 88, 'role' => 'regular_user']);
$regularResponse = $regular->categories(
    learningAdminRequest('GET', [], [], [], '/admin/learning/categories')
);
expectLearningController(
    $regularResponse->statusCode() === 403,
    'A regular user reached an admin Learning action.'
);

$guest = learningAdminController($database, null);
$guestResponse = $guest->categories(
    learningAdminRequest('GET', [], [], [], '/admin/learning/categories')
);
expectLearningController(
    $guestResponse->statusCode() === 302
        && $guestResponse->header('Location') === '/login',
    'A guest was not redirected to authentication.'
);

$beforeRejectedMutations = count($database->queries);
$invalidCsrf = $admin->storeMaterial(learningAdminRequest('POST', [], [
    '_token' => 'invalid-token',
    'type' => 'article',
], [], '/admin/learning/materials'));
$getMutation = $admin->storeMaterial(learningAdminRequest('GET'));
expectLearningController(
    $invalidCsrf->statusCode() === 419
        && $getMutation->statusCode() === 405
        && count($database->queries) === $beforeRejectedMutations,
    'Invalid CSRF or GET reached a Learning material mutation.'
);

$forgedRole = $regular->storeMaterial(learningAdminRequest('POST', [], [
    '_token' => 'valid-token',
    'role' => 'administrator',
    'type' => 'article',
    'title' => 'Forged request',
], [], '/admin/learning/materials'));
expectLearningController(
    $forgedRole->statusCode() === 403
        && count($database->queries) === $beforeRejectedMutations,
    'A request-supplied role bypassed administrator authorization.'
);

$createdCategory = $admin->storeCategory(learningAdminRequest('POST', [], [
    '_token' => 'valid-token',
    'name' => 'Guides',
], [], '/admin/learning/categories'));
$categoryId = array_key_last($database->categories);
expectLearningController(
    $createdCategory->statusCode() === 302
        && $createdCategory->header('Location') === '/admin/learning/categories'
        && isset($database->categories[$categoryId]),
    'A valid category creation did not use Post/Redirect/Get.'
);

$updatedCategory = $admin->updateCategory(
    learningAdminRequest('POST', [], [
        '_token' => 'valid-token',
        'name' => 'Study Guides',
    ], ['category' => (string) $categoryId], '/admin/learning/categories/' . $categoryId . '/update')
);
expectLearningController(
    $updatedCategory->statusCode() === 302
        && $updatedCategory->header('Location') === '/admin/learning/categories/' . $categoryId
        && $database->categories[$categoryId]['name'] === 'Study Guides',
    'A valid category update did not use Post/Redirect/Get.'
);

$duplicateCategory = $admin->storeCategory(learningAdminRequest('POST', [], [
    '_token' => 'valid-token',
    'name' => 'Study Guides',
], [], '/admin/learning/categories'));
$duplicateCategoryPage = $admin->categories(
    learningAdminRequest('GET', [], [], [], '/admin/learning/categories')
);
expectLearningController(
    $duplicateCategory->statusCode() === 302
        && $duplicateCategory->header('Location') === '/admin/learning/categories'
        && str_contains($duplicateCategoryPage->content(), 'A category with this name already exists.')
        && str_contains($duplicateCategoryPage->content(), 'value="Study Guides"'),
    'A duplicate category did not preserve the input and show its validation error.'
);

$createdMaterial = $admin->storeMaterial(learningAdminRequest('POST', [], [
    '_token' => 'valid-token',
    'type' => 'article',
    'title' => 'Controller guide',
    'description' => 'Created through the admin controller.',
    'article_content' => 'Plain text body.',
    'created_by' => '999',
    'role' => 'regular_user',
    'status' => 'published',
], [], '/admin/learning/materials'));
$materialId = array_key_last($database->materials);
$storedMaterial = $database->materials[$materialId] ?? null;
expectLearningController(
    $createdMaterial->statusCode() === 302
        && $createdMaterial->header('Location') === '/admin/learning/materials/' . $materialId
        && is_array($storedMaterial)
        && (string) $storedMaterial['created_by'] === '77'
        && $storedMaterial['status'] === 'draft',
    'Material creation trusted request creator or publication metadata, or skipped PRG.'
);

$categoryDetail = $admin->category(
    learningAdminRequest('GET', [], [], ['category' => (string) $categoryId], '/admin/learning/categories/' . $categoryId)
);
expectLearningController(
    $categoryDetail->statusCode() === 200
        && str_contains($categoryDetail->content(), '<h1>Study Guides</h1>')
        && str_contains($categoryDetail->content(), '/update'),
    'The category detail page did not render its edit form.'
);

$materialDetail = $admin->material(
    learningAdminRequest('GET', [], [], ['material' => (string) $materialId], '/admin/learning/materials/' . $materialId)
);
expectLearningController(
    $materialDetail->statusCode() === 200
        && str_contains($materialDetail->content(), '<h1>Controller guide</h1>')
        && str_contains($materialDetail->content(), 'Plain text body.')
        && str_contains($materialDetail->content(), '/materials/' . $materialId . '/publish')
        && !str_contains($materialDetail->content(), 'name="created_by"')
        && !str_contains($materialDetail->content(), 'name="status"'),
    'The material detail page did not render escaped content and trusted-field-free forms.'
);
$database->materials[$materialId]['article_content'] = '<script>alert(1)</script>';
$escapedMaterialDetail = $admin->material(
    learningAdminRequest('GET', [], [], ['material' => (string) $materialId], '/admin/learning/materials/' . $materialId)
);
expectLearningController(
    str_contains($escapedMaterialDetail->content(), '&lt;script&gt;alert(1)&lt;/script&gt;')
        && !str_contains($escapedMaterialDetail->content(), '<script>alert(1)</script>'),
    'Article content was rendered as markup instead of escaped plain text.'
);
$database->materials[$materialId]['article_content'] = 'Plain text body.';

$createdYoutube = $admin->storeMaterial(learningAdminRequest('POST', [], [
    '_token' => 'valid-token',
    'type' => 'youtube',
    'title' => 'YouTube controller lesson',
    'description' => 'Official video.',
    'source_url' => 'https://www.youtube.com/watch?v=AbC123_-xyz',
    'youtube_video_id' => 'AbC123_-xyz',
], [], '/admin/learning/materials'));
$youtubeId = array_key_last($database->materials);
expectLearningController(
    $createdYoutube->statusCode() === 302
        && $createdYoutube->header('Location') === '/admin/learning/materials/' . $youtubeId
        && $database->materials[$youtubeId]['type'] === 'youtube'
        && $database->materials[$youtubeId]['status'] === 'draft'
        && str_contains($admin->material(learningAdminRequest('GET', [], [], ['material' => (string) $youtubeId], '/admin/learning/materials/' . $youtubeId))->content(), 'Video content is not loaded on this page.')
        && !str_contains($admin->material(learningAdminRequest('GET', [], [], ['material' => (string) $youtubeId], '/admin/learning/materials/' . $youtubeId))->content(), '<iframe'),
    'The YouTube draft action did not create a draft through its service method.'
);

$createdExternal = $admin->storeMaterial(learningAdminRequest('POST', [], [
    '_token' => 'valid-token',
    'type' => 'external_resource',
    'title' => 'External controller resource',
    'description' => 'Reference link.',
    'source_url' => 'https://example.test/guide',
], [], '/admin/learning/materials'));
$externalId = array_key_last($database->materials);
expectLearningController(
    $createdExternal->statusCode() === 302
        && $createdExternal->header('Location') === '/admin/learning/materials/' . $externalId
        && $database->materials[$externalId]['type'] === 'external_resource'
        && $database->materials[$externalId]['status'] === 'draft',
    'The external-resource action did not create a draft through its service method and redirect.'
);
$externalDetail = $admin->material(
    learningAdminRequest('GET', [], [], ['material' => (string) $externalId], '/admin/learning/materials/' . $externalId)
);
expectLearningController(
    $externalDetail->statusCode() === 200
        && str_contains($externalDetail->content(), 'https://example.test/guide')
        && str_contains($externalDetail->content(), 'data-material-fields="external_resource"'),
    'The external-resource detail or edit form did not render its type-specific content.'
);

$beforeInvalidId = count($database->queries);
$invalidId = $admin->updateMaterial(
    learningAdminRequest('POST', [], ['_token' => 'valid-token'], ['material' => 'bad-id'], '/admin/learning/materials/bad-id/update')
);
expectLearningController(
    $invalidId->statusCode() === 404
        && $invalidId->header('Content-Type') === 'text/html; charset=UTF-8'
        && count($database->queries) === $beforeInvalidId,
    'An invalid material ID reached persistence.'
);

$missingMaterial = $admin->material(learningAdminRequest('GET', [], [], ['material' => '9999'], '/admin/learning/materials/9999'));
expectLearningController(
    $missingMaterial->statusCode() === 404,
    'A missing material did not return 404.'
);

$originalCreator = $storedMaterial['created_by'];
$originalSlug = $storedMaterial['slug'];
$published = $admin->publishMaterial(
    learningAdminRequest('POST', [], ['_token' => 'valid-token'], ['material' => (string) $materialId], '/admin/learning/materials/' . $materialId . '/publish')
);
expectLearningController(
    $published->statusCode() === 302
        && $published->header('Location') === '/admin/learning/materials/' . $materialId
        && $database->materials[$materialId]['status'] === 'published'
        && $database->materials[$materialId]['created_by'] === $originalCreator
        && $database->materials[$materialId]['slug'] === $originalSlug,
    'Publishing did not use the service or changed material attribution.'
);

$updatedMaterial = $admin->updateMaterial(
        learningAdminRequest('POST', [], [
            '_token' => 'valid-token',
            'type' => 'article',
            'title' => 'Controller guide revised',
            'description' => 'Updated through the controller.',
            'article_content' => 'Updated plain text body.',
            'status' => 'draft',
            'created_by' => '999',
        ], ['material' => (string) $materialId])
);
expectLearningController(
        $updatedMaterial->statusCode() === 302
            && $updatedMaterial->header('Location') === '/admin/learning/materials/' . $materialId
            && $database->materials[$materialId]['status'] === 'published'
            && $database->materials[$materialId]['created_by'] === $originalCreator,
        'A content update trusted request status or creator fields.'
);

$slugBeforeUnpublish = $database->materials[$materialId]['slug'];
$unpublished = $admin->unpublishMaterial(
    learningAdminRequest('POST', [], ['_token' => 'valid-token'], ['material' => (string) $materialId], '/admin/learning/materials/' . $materialId . '/unpublish')
);
expectLearningController(
    $unpublished->statusCode() === 302
        && $unpublished->header('Location') === '/admin/learning/materials/' . $materialId
        && $database->materials[$materialId]['status'] === 'draft'
        && $database->materials[$materialId]['created_by'] === $originalCreator
            && $database->materials[$materialId]['slug'] === $slugBeforeUnpublish,
    'Unpublishing did not use the service or changed material attribution.'
);

$deletedMaterial = $admin->deleteMaterial(
    learningAdminRequest('POST', [], ['_token' => 'valid-token'], ['material' => (string) $materialId], '/admin/learning/materials/' . $materialId . '/delete')
);
expectLearningController(
    $deletedMaterial->statusCode() === 302
        && $deletedMaterial->header('Location') === '/admin/learning/materials'
        && !isset($database->materials[$materialId])
        && str_contains(
            $database->queries[array_key_last($database->queries)]['query'],
            'DELETE FROM learning_materials'
        ),
    'Material deletion did not use the service model operation.'
);

$database->materials[900] = [
    'id' => 900,
    'category_id' => $categoryId,
    'created_by' => 77,
    'type' => 'article',
    'status' => 'draft',
    'title' => 'Referenced draft',
    'slug' => 'referenced-draft',
    'description' => 'Test reference.',
    'article_content' => 'Plain text.',
    'source_url' => null,
    'youtube_video_id' => null,
    'created_at' => '2026-11-29 00:00:00',
    'updated_at' => '2026-11-29 00:00:00',
    'published_at' => null,
];
$referencedCategory = $admin->deleteCategory(
    learningAdminRequest('POST', [], ['_token' => 'valid-token'], ['category' => (string) $categoryId], '/admin/learning/categories/' . $categoryId . '/delete')
);
$categoryConflictPage = $admin->category(
    learningAdminRequest('GET', [], [], ['category' => (string) $categoryId], '/admin/learning/categories/' . $categoryId)
);
expectLearningController(
    $referencedCategory->statusCode() === 302
        && $referencedCategory->header('Location') === '/admin/learning/categories/' . $categoryId
        && str_contains($categoryConflictPage->content(), 'still used by one or more materials'),
    'Deleting a referenced category did not show a safe conflict message after redirect.'
);

$previousErrorLog = ini_get('error_log');
ini_set('error_log', 'NUL');
$database->failNextStatement = true;
$databaseFailure = $admin->categories(learningAdminRequest('GET'));
ini_set('error_log', is_string($previousErrorLog) ? $previousErrorLog : '');
expectLearningController(
    $databaseFailure->statusCode() === 503
        && $databaseFailure->header('Content-Type') === 'text/html; charset=UTF-8'
        && !str_contains($databaseFailure->content(), 'Sensitive database detail')
        && !str_contains($databaseFailure->content(), 'SQL text'),
    'A database exception leaked internal details in the response.'
);

fwrite(STDOUT, "Admin Learning controller tests passed with fake PDO and AuthService principals.\n");
