<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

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

function expectIntegration(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// 1. Verify Active MySQL Database & 5 Dummy Records
$pdo = new PDO('mysql:host=127.0.0.1;dbname=lifedesk;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$materialsCount = (int) $pdo->query('SELECT COUNT(*) FROM learning_materials')->fetchColumn();
expectIntegration($materialsCount >= 5, "Database must have at least 5 materials, found {$materialsCount}.");

$stmt = $pdo->query('SELECT id, type, status, title FROM learning_materials WHERE id BETWEEN 1 AND 5 ORDER BY id ASC');
$dummyMaterials = $stmt->fetchAll();
expectIntegration(count($dummyMaterials) === 5, 'All 5 dummy materials (IDs 1-5) must exist.');

$expectedTitles = [
    1 => 'Getting Started with Git Branching Workflows',
    2 => 'How Git Works: Explained in 4 Minutes',
    3 => "A Beginner's Guide to REST APIs in Under 10 Minutes!",
    4 => 'Effective Daily Task Prioritization Habits',
    5 => 'MDN Web Docs — HTTP Overview',
];
foreach ($dummyMaterials as $item) {
    $id = (int) $item['id'];
    expectIntegration(
        $item['title'] === $expectedTitles[$id],
        "Material #{$id} title mismatch: got '{$item['title']}'."
    );
    expectIntegration(
        $item['status'] === 'published',
        "Material #{$id} must be published."
    );
}

// Ensure at least one admin user and one regular user exist in DB
$adminRow = $pdo->query("SELECT id, name, email, role FROM users WHERE role = 'administrator' LIMIT 1")->fetch();
expectIntegration(is_array($adminRow), 'An administrator user must exist in the users table.');

$regularRow = $pdo->query("SELECT id, name, email, role FROM users WHERE role = 'regular_user' LIMIT 1")->fetch();
if (!is_array($regularRow)) {
    // Check if any other user exists, or create a mock/test user if needed
    $regularRow = $pdo->query("SELECT id, name, email, role FROM users WHERE id != {$adminRow['id']} LIMIT 1")->fetch();
}
expectIntegration(is_array($regularRow), 'A regular user must exist in the users table.');

// 2. Setup Router with Live Database Connection
$router = new Router();
$registerRoutes = require dirname(__DIR__) . '/routes/web.php';
$registerRoutes($router, ['database' => []], $pdo);

function dispatchTestRoute(
    Router $router,
    string $method,
    string $uri,
    array $query = [],
    array $post = []
): Response {
    $parsedUri = parse_url($uri);
    $path = $parsedUri['path'] ?? $uri;
    if (isset($parsedUri['query'])) {
        parse_str($parsedUri['query'], $parsedQuery);
        $query = array_replace($parsedQuery, $query);
    }
    $_GET = $query;
    $_POST = $post;

    return $router->dispatch(new Request($method, $path));
}

// 3. Test Guest Access (Unauthenticated)
unset($_SESSION['auth_user_id']);
$guestLearning = dispatchTestRoute($router, 'GET', '/learning');
expectIntegration(
    $guestLearning->statusCode() === 302 && $guestLearning->header('Location') === '/login',
    'Guest accessing /learning must redirect to /login.'
);

$guestMaterial = dispatchTestRoute($router, 'GET', '/learning/materials/1');
expectIntegration(
    $guestMaterial->statusCode() === 302 && $guestMaterial->header('Location') === '/login',
    'Guest accessing /learning/materials/1 must redirect to /login.'
);

$guestAdmin = dispatchTestRoute($router, 'GET', '/admin/learning');
expectIntegration(
    $guestAdmin->statusCode() === 302 && $guestAdmin->header('Location') === '/login',
    'Guest accessing /admin/learning must redirect to /login.'
);

// 4. Test Administrator Experience
$_SESSION['auth_user_id'] = (string) $adminRow['id'];
$_SESSION['csrf_token'] = 'integration-csrf-token';

// 4a. Direct /admin/learning redirects to /learning
$adminDirect = dispatchTestRoute($router, 'GET', '/admin/learning');
expectIntegration(
    $adminDirect->statusCode() === 302 && $adminDirect->header('Location') === '/learning',
    'Authenticated administrator accessing /admin/learning must redirect to /learning.'
);

// 4b. Administrator accessing /learning gets management interface
$adminHub = dispatchTestRoute($router, 'GET', '/learning');
expectIntegration(
    $adminHub->statusCode() === 200,
    "Administrator /learning must return 200, got {$adminHub->statusCode()}."
);
expectIntegration(
    str_contains($adminHub->content(), '<h1>Learning Hub</h1>'),
    'Admin /learning must contain <h1>Learning Hub</h1>.'
);
expectIntegration(
    str_contains($adminHub->content(), $adminRow['name']),
    "Admin /learning must display authenticated admin name '{$adminRow['name']}'."
);
expectIntegration(
    str_contains($adminHub->content(), 'Manage categories'),
    'Admin /learning must have link to Manage categories.'
);
expectIntegration(
    str_contains($adminHub->content(), 'Create material'),
    'Admin /learning must have Create material draft panel.'
);
expectIntegration(
    !str_contains($adminHub->content(), 'nav-coming-soon')
        && !str_contains($adminHub->content(), 'Learning Hub, coming soon'),
    'Admin /learning navigation must NOT contain "Coming Soon".'
);

// 5. Test Regular User Experience
$_SESSION['auth_user_id'] = (string) $regularRow['id'];

// 5a. Regular user on /learning gets published catalog
$regularHub = dispatchTestRoute($router, 'GET', '/learning');
expectIntegration(
    $regularHub->statusCode() === 200,
    "Regular user /learning must return 200, got {$regularHub->statusCode()}."
);
expectIntegration(
    str_contains($regularHub->content(), '<h1>Learning Hub</h1>'),
    'Regular user /learning must contain <h1>Learning Hub</h1>.'
);
expectIntegration(
    str_contains($regularHub->content(), $regularRow['name']),
    "Regular user /learning must display user name '{$regularRow['name']}'."
);
expectIntegration(
    !str_contains($regularHub->content(), 'Manage categories'),
    'Regular user /learning must NOT display Manage categories.'
);
expectIntegration(
    !str_contains($regularHub->content(), 'Create material'),
    'Regular user /learning must NOT display Create material form.'
);
expectIntegration(
    !str_contains($regularHub->content(), 'nav-coming-soon')
        && !str_contains($regularHub->content(), 'Learning Hub, coming soon'),
    'Regular user /learning navigation must NOT contain "Coming Soon".'
);
// All published dummy titles must be visible in the catalog
foreach ($expectedTitles as $title) {
    expectIntegration(
        str_contains($regularHub->content(), htmlspecialchars($title, ENT_QUOTES, 'UTF-8')),
        "Published material '{$title}' must be visible to regular user on /learning."
    );
}

// 5b. Regular user detail views for published materials
// Article detail
$articleDetail = dispatchTestRoute($router, 'GET', '/learning/materials/1');
expectIntegration(
    $articleDetail->statusCode() === 200
        && str_contains($articleDetail->content(), 'Getting Started with Git Branching Workflows')
        && str_contains($articleDetail->content(), 'learning-article-content'),
    'Regular user can read published article.'
);

// YouTube detail
$youtubeDetail = dispatchTestRoute($router, 'GET', '/learning/materials/2');
expectIntegration(
    $youtubeDetail->statusCode() === 200
        && str_contains($youtubeDetail->content(), 'How Git Works: Explained in 4 Minutes')
        && str_contains($youtubeDetail->content(), 'youtube-nocookie.com/embed/e9lnsKot_SQ'),
    'Regular user can view YouTube material with embed.'
);

// External resource detail
$resourceDetail = dispatchTestRoute($router, 'GET', '/learning/materials/5');
expectIntegration(
    $resourceDetail->statusCode() === 200
        && str_contains($resourceDetail->content(), 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Guides/Overview'),
    'Regular user can view external resource.'
);

// 5c. Missing or invalid material returns 404
$notFoundMaterial = dispatchTestRoute($router, 'GET', '/learning/materials/9999999');
expectIntegration(
    $notFoundMaterial->statusCode() === 404,
    'Non-existent material ID must return 404.'
);

// 6. Strict RBAC Enforcement: Regular User Rejected on All Admin Endpoints
$adminEndpoints = [
    ['GET', '/admin/learning'],
    ['GET', '/admin/learning/categories'],
    ['GET', '/admin/learning/categories/1'],
    ['POST', '/admin/learning/categories'],
    ['POST', '/admin/learning/categories/1/update'],
    ['POST', '/admin/learning/categories/1/delete'],
    ['GET', '/admin/learning/materials'],
    ['GET', '/admin/learning/materials/1'],
    ['POST', '/admin/learning/materials'],
    ['POST', '/admin/learning/materials/1/update'],
    ['POST', '/admin/learning/materials/1/publish'],
    ['POST', '/admin/learning/materials/1/unpublish'],
    ['POST', '/admin/learning/materials/1/delete'],
];

foreach ($adminEndpoints as [$method, $endpoint]) {
    $resp = dispatchTestRoute($router, $method, $endpoint, [], ['_token' => 'integration-csrf-token']);
    expectIntegration(
        $resp->statusCode() === 403,
        "Regular user must be forbidden (403) from {$method} {$endpoint}, got {$resp->statusCode()}."
    );
}

// 7. Verify Database Records Still Exactly 5 Dummy Materials Intact
$finalCount = (int) $pdo->query('SELECT COUNT(*) FROM learning_materials WHERE id BETWEEN 1 AND 5')->fetchColumn();
expectIntegration($finalCount === 5, 'All 5 dummy materials remain intact in database.');

fwrite(STDOUT, "All Learning Hub Integration & RBAC tests passed successfully!\n");
