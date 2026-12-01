<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Models\LearningCategory;
use App\Models\LearningMaterial;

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

function expectLearningRoute(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class LearningRouteTestDatabase extends PDO
{
    /** @var list<array{query: string, parameters: array<string, mixed>}> */
    public array $queries = [];
    /** @var array<int, array<string, mixed>> */
    public array $categories = [];
    /** @var array<int, array<string, mixed>> */
    public array $materials = [];
    /** @var array<string, array<string, mixed>> */
    public array $users = [];
    public int $affectedRows = 0;
    private int $nextCategoryId = 1;
    private int $nextMaterialId = 100;
    private int|string $insertedId = 0;

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new LearningRouteTestStatement($this, $query);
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

        if (str_starts_with($sql, 'SELECT') && str_contains($sql, 'FROM users')) {
            $user = $this->users[(string) ($parameters['id'] ?? '')] ?? null;

            return $user !== null && ($parameters['status'] ?? null) === $user['status'] ? $user : false;
        }
        if (str_starts_with($sql, 'SELECT') && str_contains($sql, 'FROM user_preferences')) {
            return false;
        }
        if (str_starts_with($sql, 'SELECT id FROM learning_categories WHERE name = :name')) {
            foreach ($this->categories as $category) {
                if (
                    $category['name'] === $parameters['name']
                    && (string) $category['id'] !== (string) ($parameters['exclude_id'] ?? '')
                ) {
                    return $category['id'];
                }
            }

            return false;
        }
        if (str_starts_with($sql, 'SELECT id FROM learning_materials WHERE slug = :slug')) {
            foreach ($this->materials as $material) {
                if (
                    $material['slug'] === $parameters['slug']
                    && (string) $material['id'] !== (string) ($parameters['exclude_id'] ?? '')
                ) {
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

            $this->categories[$id]['name'] = $parameters['name'];
            $this->affectedRows = 1;

            return true;
        }
        if (str_starts_with($sql, 'DELETE FROM learning_categories')) {
            unset($this->categories[(int) $parameters['id']]);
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

        throw new RuntimeException('Unhandled route-test query: ' . $sql);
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
        $exception = new PDOException('Simulated route-test constraint failure.');
        $exception->errorInfo = ['23000', $driverCode, 'Simulated constraint detail.'];
        throw $exception;
    }
}

final class LearningRouteTestStatement extends PDOStatement
{
    private mixed $result = null;
    /** @var array<string, mixed> */
    private array $bindings = [];

    public function __construct(
        private readonly LearningRouteTestDatabase $database,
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

function dispatchLearningRoute(
    Router $router,
    string $method,
    string $uri,
    array $query = [],
    array $post = []
): Response {
    $_GET = $query;
    $_POST = $post;

    return $router->dispatch(new Request($method, $uri));
}

$database = new LearningRouteTestDatabase();
$database->users['1'] = [
    'id' => '1',
    'name' => 'Route Admin',
    'email' => 'admin@example.test',
    'role' => 'administrator',
    'status' => 'active',
    'created_at' => '2026-11-29 00:00:00',
    'updated_at' => '2026-11-29 00:00:00',
];
$database->users['2'] = [
    ...$database->users['1'],
    'id' => '2',
    'role' => 'regular_user',
];
$router = new Router();
$registerRoutes = require dirname(__DIR__) . '/routes/web.php';
$registerRoutes($router, ['database' => []], $database);

$_SESSION = ['auth_user_id' => '1', 'csrf_token' => 'route-test-token'];
$adminRedirect = dispatchLearningRoute($router, 'GET', '/admin/learning');
expectLearningRoute(
    $adminRedirect->statusCode() === 302
        && $adminRedirect->header('Location') === '/learning',
    'Admin learning root route did not redirect to /learning.'
);

$dashboard = dispatchLearningRoute($router, 'GET', '/learning');
expectLearningRoute(
    $dashboard->statusCode() === 200
        && $dashboard->header('Content-Type') === 'text/html; charset=UTF-8'
        && str_contains($dashboard->content(), '<h1>Learning Hub</h1>')
        && str_contains($dashboard->content(), 'Route Admin')
        && !str_contains($dashboard->content(), '<span class="profile-name">Administrator</span>'),
    'Admin learning route did not render HTML or the authenticated administrator identity.'
);

$categoryList = dispatchLearningRoute($router, 'GET', '/admin/learning/categories');
expectLearningRoute(
    $categoryList->statusCode() === 200
        && str_contains($categoryList->content(), '<h1>Categories</h1>'),
    'Category list route did not render HTML.'
);

$missingCategory = dispatchLearningRoute($router, 'GET', '/admin/learning/categories/41');
expectLearningRoute(
    $missingCategory->statusCode() === 404
        && (string) end($database->queries)['parameters']['id'] === '41',
    'Dynamic category ID did not reach the category detail action.'
);

$createCategory = dispatchLearningRoute($router, 'POST', '/admin/learning/categories', [], [
    '_token' => 'route-test-token',
    'name' => 'Route Guides',
]);
$categoryId = array_key_last($database->categories);
expectLearningRoute(
    $createCategory->statusCode() === 302
        && $createCategory->header('Location') === '/admin/learning/categories'
        && isset($database->categories[$categoryId]),
    'Category creation route did not dispatch and redirect after success.'
);

$updateCategory = dispatchLearningRoute(
    $router,
    'POST',
    '/admin/learning/categories/' . $categoryId . '/update',
    [],
    ['_token' => 'route-test-token', 'name' => 'Updated Route Guides']
);
expectLearningRoute(
    $updateCategory->statusCode() === 302
        && $updateCategory->header('Location') === '/admin/learning/categories/' . $categoryId
        && $database->categories[$categoryId]['name'] === 'Updated Route Guides',
    'Category update route did not pass its dynamic ID and redirect after success.'
);

$categoryDetail = dispatchLearningRoute(
    $router,
    'GET',
    '/admin/learning/categories/' . $categoryId
);
expectLearningRoute(
    $categoryDetail->statusCode() === 200
        && str_contains($categoryDetail->content(), '<h1>Updated Route Guides</h1>')
        && str_contains($categoryDetail->content(), '/categories/' . $categoryId . '/update'),
    'Dynamic category ID did not reach the category HTML detail action.'
);

$categoriesBeforeRejectedPost = count(array_filter(
    $database->queries,
    static fn (array $query): bool => str_starts_with(ltrim($query['query']), 'INSERT INTO learning_categories')
));
$invalidCsrf = dispatchLearningRoute($router, 'POST', '/admin/learning/categories', [], [
    '_token' => 'invalid',
    'name' => 'Rejected',
]);
$getMutation = dispatchLearningRoute($router, 'GET', '/admin/learning/categories');
expectLearningRoute(
    $invalidCsrf->statusCode() === 419
        && $getMutation->statusCode() === 200
        && count(array_filter(
            $database->queries,
            static fn (array $query): bool => str_starts_with(ltrim($query['query']), 'INSERT INTO learning_categories')
        )) === $categoriesBeforeRejectedPost,
    'Invalid CSRF caused a mutation or a non-POST route was registered for category creation.'
);

$deleteCategory = dispatchLearningRoute(
    $router,
    'POST',
    '/admin/learning/categories/' . $categoryId . '/delete',
    [],
    ['_token' => 'route-test-token']
);
expectLearningRoute(
    $deleteCategory->statusCode() === 302
        && $deleteCategory->header('Location') === '/admin/learning/categories'
        && !isset($database->categories[$categoryId]),
    'Category delete route did not dispatch to the expected action.'
);

$materialList = dispatchLearningRoute($router, 'GET', '/admin/learning/materials');
expectLearningRoute(
    $materialList->statusCode() === 200
        && str_contains($materialList->content(), '<h1>Materials</h1>'),
    'Material list route did not render HTML.'
);

$createMaterial = dispatchLearningRoute($router, 'POST', '/admin/learning/materials', [], [
    '_token' => 'route-test-token',
    'type' => 'article',
    'title' => 'Route Material',
    'description' => 'Created through route registration.',
    'article_content' => 'Plain text.',
    'created_by' => '999',
    'role' => 'administrator',
    'status' => 'published',
]);
$materialId = array_key_last($database->materials);
expectLearningRoute(
    $createMaterial->statusCode() === 302
        && $createMaterial->header('Location') === '/admin/learning/materials/' . $materialId
        && (string) $database->materials[$materialId]['created_by'] === '1'
        && $database->materials[$materialId]['status'] === 'draft',
    'Material creation route bypassed its service boundary or failed to redirect.'
);

$materialDetail = dispatchLearningRoute(
    $router,
    'GET',
    '/admin/learning/materials/' . $materialId
);
expectLearningRoute(
    $materialDetail->statusCode() === 200
        && str_contains($materialDetail->content(), '<h1>Route Material</h1>')
        && str_contains($materialDetail->content(), 'Plain text.')
        && str_contains($materialDetail->content(), '/materials/' . $materialId . '/publish'),
    'Dynamic material ID did not reach the HTML detail action.'
);

$updateMaterial = dispatchLearningRoute(
    $router,
    'POST',
    '/admin/learning/materials/' . $materialId . '/update',
    [],
    [
        '_token' => 'route-test-token',
        'type' => 'article',
        'title' => 'Updated Route Material',
        'description' => 'Updated through route registration.',
        'article_content' => 'Updated plain text.',
    ]
);
expectLearningRoute(
    $updateMaterial->statusCode() === 302
        && $updateMaterial->header('Location') === '/admin/learning/materials/' . $materialId
        && $database->materials[$materialId]['title'] === 'Updated Route Material',
    'Material update route did not dispatch and redirect after success.'
);

$publishMaterial = dispatchLearningRoute(
    $router,
    'POST',
    '/admin/learning/materials/' . $materialId . '/publish',
    [],
    ['_token' => 'route-test-token']
);
expectLearningRoute(
    $publishMaterial->statusCode() === 302
        && $publishMaterial->header('Location') === '/admin/learning/materials/' . $materialId
        && $database->materials[$materialId]['status'] === 'published',
    'Material publish route did not dispatch to the expected action.'
);

$unpublishMaterial = dispatchLearningRoute(
    $router,
    'POST',
    '/admin/learning/materials/' . $materialId . '/unpublish',
    [],
    ['_token' => 'route-test-token']
);
expectLearningRoute(
    $unpublishMaterial->statusCode() === 302
        && $unpublishMaterial->header('Location') === '/admin/learning/materials/' . $materialId
        && $database->materials[$materialId]['status'] === 'draft',
    'Material unpublish route did not dispatch to the expected action.'
);

$deleteMaterial = dispatchLearningRoute(
    $router,
    'POST',
    '/admin/learning/materials/' . $materialId . '/delete',
    [],
    ['_token' => 'route-test-token']
);
expectLearningRoute(
    $deleteMaterial->statusCode() === 302
        && $deleteMaterial->header('Location') === '/admin/learning/materials'
        && !isset($database->materials[$materialId]),
    'Material delete route did not dispatch to the expected action.'
);

$learningQueriesBeforeInvalidId = count(array_filter(
    $database->queries,
    static fn (array $query): bool => str_contains($query['query'], 'FROM learning_materials')
        || str_contains($query['query'], 'FROM learning_categories')
));
$invalidId = dispatchLearningRoute($router, 'GET', '/admin/learning/materials/not-an-id');
$learningQueriesAfterInvalidId = count(array_filter(
    $database->queries,
    static fn (array $query): bool => str_contains($query['query'], 'FROM learning_materials')
        || str_contains($query['query'], 'FROM learning_categories')
));
expectLearningRoute(
    $invalidId->statusCode() === 404
        && $learningQueriesBeforeInvalidId === $learningQueriesAfterInvalidId,
    'An invalid dynamic ID reached Learning persistence.'
);
$invalidDeleteId = dispatchLearningRoute(
    $router,
    'POST',
    '/admin/learning/materials/not-an-id/delete',
    [],
    ['_token' => 'route-test-token']
);
$learningQueriesAfterInvalidDelete = count(array_filter(
    $database->queries,
    static fn (array $query): bool => str_contains($query['query'], 'FROM learning_materials')
        || str_contains($query['query'], 'FROM learning_categories')
));
expectLearningRoute(
    $invalidDeleteId->statusCode() === 404
        && $learningQueriesBeforeInvalidId === $learningQueriesAfterInvalidDelete,
    'An invalid mutation route ID reached Learning persistence.'
);

$_SESSION['auth_user_id'] = '2';
$unauthorized = dispatchLearningRoute($router, 'POST', '/admin/learning/categories', [], [
    '_token' => 'route-test-token',
    'role' => 'administrator',
    'name' => 'Forged Role',
]);
expectLearningRoute(
    $unauthorized->statusCode() === 403
        && !in_array('Forged Role', array_column($database->categories, 'name'), true),
    'An unauthorized user performed an admin action using a request-supplied role.'
);

unset($_SESSION['auth_user_id']);
$guest = dispatchLearningRoute($router, 'GET', '/admin/learning');
expectLearningRoute(
    $guest->statusCode() === 302 && $guest->header('Location') === '/login',
    'A guest was not redirected from the Learning admin routes.'
);

$unknown = dispatchLearningRoute($router, 'GET', '/admin/learning/unknown');
expectLearningRoute(
    $unknown->statusCode() === 404,
    'An unknown Learning route did not return the router 404 response.'
);

fwrite(STDOUT, "Admin Learning route tests passed with fake PDO and Router dispatch.\n");
