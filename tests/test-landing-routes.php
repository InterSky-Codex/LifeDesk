<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Helpers\Csrf;
use App\Models\UserPreferences;
use App\Services\UserProvisioningService;
use App\Services\UserPreferencesService;
use App\Models\User;

function expectLanding(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return array{status: int, headers: array<string, string>, body: string} */
function httpRequestLanding(string $url, string $method = 'GET', ?string $cookie = null, ?array $form = null): array
{
    $headers = [];
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
            $length = strlen($line);
            $sep = strpos($line, ':');
            if ($sep !== false) {
                $name = strtolower(trim(substr($line, 0, $sep)));
                $headers[$name] = trim(substr($line, $sep + 1));
            }

            return $length;
        },
    ]);

    if ($cookie !== null) {
        curl_setopt($handle, CURLOPT_COOKIE, $cookie);
    }
    if ($form !== null) {
        curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($form));
        curl_setopt($handle, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
    }

    $body = curl_exec($handle);
    if ($body === false) {
        throw new RuntimeException('HTTP request failed: ' . curl_error($handle));
    }
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    unset($handle);

    return ['status' => $status, 'headers' => $headers, 'body' => $body];
}

$projectRoot = dirname(__DIR__);
$config = require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/fixtures.php';

$database = connectToTestingDatabase($config);
resetTestingDatabaseFixtures($database);

Session::start($config['app']['session']);
$router = new Router();
$registerRoutes = require $projectRoot . '/routes/web.php';
$registerRoutes($router, $config, $database);

// 1. In-process Router Checks (Guest, Preferences, Authenticated Landing, RBAC)
$_SESSION = [];

$guestLanding = $router->dispatch(new Request('GET', '/'));
expectLanding($guestLanding->statusCode() === 200, 'Guest GET / did not return 200.');
$guestHtml = $guestLanding->content();
expectLanding(str_contains($guestHtml, '<html lang="id"'), 'Landing page did not default to Indonesian lang="id".');
expectLanding(str_contains($guestHtml, 'href="/login"') && str_contains($guestHtml, 'href="/register"'), 'Landing page missing Login or Register CTA.');
expectLanding(str_contains($guestHtml, 'data-lang-switch="id"') && str_contains($guestHtml, 'data-lang-switch="en"'), 'Landing page missing ID|EN language switcher.');
expectLanding(str_contains($guestHtml, 'lifedesk-landing-lang'), 'Landing page missing lifedesk-landing-lang storage key.');
expectLanding(str_contains($guestHtml, 'persetujuan administrator'), 'Landing page missing administrator approval notice.');
expectLanding(str_contains($guestHtml, 'Rabu, 2 Desember 2026'), 'Landing page missing unambiguous sample date.');
expectLanding(
    str_contains($guestHtml, 'data-preview-tab="dashboard"')
    && str_contains($guestHtml, 'data-preview-tab="tasks"')
    && str_contains($guestHtml, 'data-preview-tab="calendar"')
    && str_contains($guestHtml, 'data-preview-tab="finance"'),
    'Landing page interactive preview is missing one or more module tabs.'
);
expectLanding(!str_contains($guestHtml, 'Buka Workspace'), 'Guest landing page should not show Open Workspace CTA.');

expectLanding($router->dispatch(new Request('GET', '/login'))->statusCode() === 200, 'Guest GET /login failed.');
expectLanding($router->dispatch(new Request('GET', '/register'))->statusCode() === 200, 'Guest GET /register failed.');

foreach (['/dashboard', '/tasks', '/calendar', '/notes', '/finance', '/documentation', '/learning', '/settings', '/admin/users', '/auth/me'] as $protectedPath) {
    $resp = $router->dispatch(new Request('GET', $protectedPath));
    expectLanding(
        $resp->statusCode() === 302 && $resp->header('Location') === '/login',
        "Guest accessed protected route {$protectedPath} without redirecting to /login."
    );
}

$database->beginTransaction();
try {
    $users = new User($database);
    $provisioning = new UserProvisioningService($users);
    $prefService = new UserPreferencesService(new UserPreferences($database));

    $testEmail = 'landing-route-' . bin2hex(random_bytes(6)) . '@example.invalid';
    $testPassword = 'Landing-Test-Password-2026!';
    $userId = $provisioning->createActiveRegularUser('Landing Test Student', $testEmail, $testPassword);

    // Sign in with default landing_page (dashboard)
    $_SESSION = [];
    $token = Csrf::token();
    $_POST = ['_token' => $token, 'email' => $testEmail, 'password' => $testPassword];
    $loginResp = $router->dispatch(new Request('POST', '/login'));
    expectLanding($loginResp->statusCode() === 302 && $loginResp->header('Location') === '/dashboard', 'Default post-login did not redirect to /dashboard.');

    // Authenticated user visiting / still sees landing page with Open Workspace -> /dashboard
    $authedLanding = $router->dispatch(new Request('GET', '/'));
    expectLanding($authedLanding->statusCode() === 200, 'Authenticated GET / did not return 200.');
    expectLanding(str_contains($authedLanding->content(), 'href="/dashboard"') && str_contains($authedLanding->content(), 'Buka Workspace'), 'Authenticated landing page missing Open Workspace -> /dashboard CTA.');
    expectLanding(!str_contains($authedLanding->content(), $testEmail), 'Authenticated landing page leaked user email.');

    // Visiting /login, /register, /register/pending while authenticated -> /dashboard
    foreach (['/login', '/register', '/register/pending'] as $authEntry) {
        $redir = $router->dispatch(new Request('GET', $authEntry));
        expectLanding($redir->statusCode() === 302 && $redir->header('Location') === '/dashboard', "Authenticated {$authEntry} did not redirect to /dashboard.");
    }

    // Regular user RBAC still blocked on /admin/users
    expectLanding($router->dispatch(new Request('GET', '/admin/users'))->statusCode() === 403, 'Regular user was not blocked with 403 on /admin/users.');

    // Update landing_page preference -> tasks
    $prefService->saveForUser($userId, [...UserPreferencesService::defaults(), 'landing_page' => 'tasks']);
    $authedLandingTasks = $router->dispatch(new Request('GET', '/'));
    expectLanding(str_contains($authedLandingTasks->content(), 'href="/tasks"'), 'Authenticated GET / did not update Open Workspace CTA to /tasks.');

    foreach (['/login', '/register', '/register/pending'] as $authEntry) {
        $redir = $router->dispatch(new Request('GET', $authEntry));
        expectLanding($redir->statusCode() === 302 && $redir->header('Location') === '/tasks', "Authenticated {$authEntry} did not honor landing_page=tasks.");
    }

    // Re-login with landing_page=tasks
    $_SESSION = [];
    $token2 = Csrf::token();
    $_POST = ['_token' => $token2, 'email' => $testEmail, 'password' => $testPassword];
    $loginTasksResp = $router->dispatch(new Request('POST', '/login'));
    expectLanding($loginTasksResp->statusCode() === 302 && $loginTasksResp->header('Location') === '/tasks', 'Post-login did not honor landing_page=tasks.');
} finally {
    if ($database->inTransaction()) {
        $database->rollBack();
    }
    $_POST = [];
    $_GET = [];
    Session::destroy();
}

// 2. Real HTTP Flow via Isolated PHP Built-in Server (lifedesk_testing)
$httpEmail = 'landing-http-' . bin2hex(random_bytes(6)) . '@example.invalid';
$httpPassword = 'Landing-Http-Password-2026!';
$users = new User($database);
$provisioning = new UserProvisioningService($users);
$httpUserId = $provisioning->createActiveRegularUser('Landing HTTP Student', $httpEmail, $httpPassword);

$temporaryBase = tempnam(sys_get_temp_dir(), 'lifedesk-landing-http-');
if ($temporaryBase === false) {
    throw new RuntimeException('Unable to allocate temporary HTTP router files.');
}
unlink($temporaryBase);
$routerPath = $temporaryBase . '-router.php';
$stdoutPath = $temporaryBase . '-stdout.log';
$stderrPath = $temporaryBase . '-stderr.log';
$routerSource = sprintf(
    <<<'PHP'
<?php
declare(strict_types=1);
$root = %s;
require $root . '/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root, '.env.testing')->load();
$dbConfig = require $root . '/config/database.testing.php';
$db = App\Core\Database::connection($dbConfig);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'lifedesk_testing') {
    throw new RuntimeException('HTTP test connected outside lifedesk_testing.');
}
$result = require $root . '/dev-router.php';
if ($result === false) {
    return false;
}
PHP,
    var_export($projectRoot, true)
);

$server = null;
try {
    file_put_contents($routerPath, $routerSource);
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errNo, $errStr);
    if ($socket === false) {
        throw new RuntimeException('Unable to bind ephemeral port: ' . $errStr);
    }
    $addr = stream_socket_get_name($socket, false);
    fclose($socket);
    $port = (int) substr((string) $addr, strrpos((string) $addr, ':') + 1);

    $server = proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $projectRoot . '/public', $routerPath],
        [0 => ['file', 'NUL', 'r'], 1 => ['file', $stdoutPath, 'a'], 2 => ['file', $stderrPath, 'a']],
        $pipes,
        $projectRoot
    );
    if (!is_resource($server)) {
        throw new RuntimeException('Unable to launch PHP built-in server.');
    }

    $baseUrl = 'http://127.0.0.1:' . $port;
    $ready = false;
    for ($i = 0; $i < 50; ++$i) {
        try {
            $h = httpRequestLanding($baseUrl . '/health');
            if ($h['status'] === 200) {
                $ready = true;
                break;
            }
        } catch (RuntimeException) {
            usleep(100000);
        }
    }
    expectLanding($ready, 'HTTP test server did not become ready.');

    // HTTP Guest / -> 200 + verify all anchors, internal routes, and local assets
    $httpRoot = httpRequestLanding($baseUrl . '/');
    expectLanding($httpRoot['status'] === 200 && str_contains($httpRoot['body'], 'LifeDesk'), 'HTTP GET / did not render landing page.');
    expectLanding(!str_contains($httpRoot['body'], 'Buka Workspace'), 'Guest HTTP GET / exposed Open Workspace CTA.');

    // Verify all #anchor targets exist in rendered HTML
    preg_match_all('/href="#([a-zA-Z0-9_-]+)"/', $httpRoot['body'], $anchorMatches);
    foreach (array_unique($anchorMatches[1] ?? []) as $anchorId) {
        expectLanding(
            str_contains($httpRoot['body'], 'id="' . $anchorId . '"'),
            "Landing HTML contains broken anchor link #{$anchorId}."
        );
    }

    // Verify all local CSS/JS/internal links referenced by / resolve without 404/500
    preg_match_all('/(?:href|src)="(\/(?!\/)[^"#?]+)"/', $httpRoot['body'], $localRefs);
    foreach (array_unique($localRefs[1] ?? []) as $localPath) {
        $refResp = httpRequestLanding($baseUrl . $localPath);
        expectLanding($refResp['status'] === 200, "Landing referenced path {$localPath} returned HTTP {$refResp['status']}.");
    }

    // HTTP Static assets
    expectLanding(httpRequestLanding($baseUrl . '/assets/css/landing.css')['status'] === 200, 'HTTP GET /assets/css/landing.css failed.');
    expectLanding(httpRequestLanding($baseUrl . '/assets/js/landing.js')['status'] === 200, 'HTTP GET /assets/js/landing.js failed.');
    expectLanding(httpRequestLanding($baseUrl . '/assets/js/auth-theme.js')['status'] === 200, 'HTTP GET /assets/js/auth-theme.js failed.');

    // Verify protected routes reject guests over live HTTP
    foreach (['/dashboard', '/tasks', '/calendar', '/notes', '/finance', '/documentation', '/learning', '/settings', '/admin/users', '/admin/learning', '/auth/me'] as $protectedHttpPath) {
        $guestProt = httpRequestLanding($baseUrl . $protectedHttpPath);
        expectLanding(
            $guestProt['status'] === 302 && ($guestProt['headers']['location'] ?? null) === '/login',
            "Live HTTP guest access to {$protectedHttpPath} did not redirect to /login."
        );
    }

    // HTTP Guest /login and /register -> 200 (Login includes theme switcher + link back to /)
    $loginPage = httpRequestLanding($baseUrl . '/login');
    expectLanding($loginPage['status'] === 200, 'HTTP GET /login failed.');
    expectLanding(
        str_contains($loginPage['body'], 'data-theme-toggle')
        && str_contains($loginPage['body'], '/assets/js/auth-theme.js')
        && str_contains($loginPage['body'], 'lifedesk-theme')
        && str_contains($loginPage['body'], 'href="/"'),
        'HTTP GET /login missing theme switcher or home link.'
    );
    $registerPage = httpRequestLanding($baseUrl . '/register');
    expectLanding($registerPage['status'] === 200, 'HTTP GET /register failed.');
    $sessionName = $config['app']['session']['name'];
    preg_match('/' . preg_quote($sessionName, '/') . '=([^;]+)/', $loginPage['headers']['set-cookie'] ?? '', $cm);
    preg_match('/name="_token" value="([^"]+)"/', $loginPage['body'], $tm);
    $cookieVal = $cm[1] ?? null;
    $csrf = isset($tm[1]) ? html_entity_decode($tm[1], ENT_QUOTES, 'UTF-8') : null;
    expectLanding(is_string($cookieVal) && is_string($csrf), 'HTTP login page missing session cookie or CSRF token.');

    $loginPost = httpRequestLanding($baseUrl . '/login', 'POST', $sessionName . '=' . $cookieVal, [
        '_token' => $csrf,
        'email' => $httpEmail,
        'password' => $httpPassword,
    ]);
    expectLanding($loginPost['status'] === 302 && ($loginPost['headers']['location'] ?? null) === '/dashboard', 'HTTP POST /login did not redirect to /dashboard.');
    preg_match('/' . preg_quote($sessionName, '/') . '=([^;]+)/', $loginPost['headers']['set-cookie'] ?? '', $cm2);
    $authCookie = $sessionName . '=' . ($cm2[1] ?? $cookieVal);

    $authedHttpRoot = httpRequestLanding($baseUrl . '/', 'GET', $authCookie);
    expectLanding($authedHttpRoot['status'] === 200 && str_contains($authedHttpRoot['body'], 'Buka Workspace') && str_contains($authedHttpRoot['body'], 'href="/dashboard"'), 'Authenticated HTTP GET / missing Open Workspace -> /dashboard CTA.');
    expectLanding(!str_contains($authedHttpRoot['body'], $httpEmail), 'Authenticated HTTP GET / leaked user email.');

    // Cross-module authenticated GET smoke across regular user modules
    foreach (['/dashboard', '/tasks', '/calendar', '/notes', '/finance', '/documentation', '/learning', '/settings'] as $modulePath) {
        $modResp = httpRequestLanding($baseUrl . $modulePath, 'GET', $authCookie);
        expectLanding($modResp['status'] === 200, "Authenticated cross-module GET {$modulePath} returned HTTP {$modResp['status']}.");
        if ($modulePath === '/dashboard') {
            $dashPage = $modResp;
        }
    }

    // Functional RBAC check over HTTP: regular user cannot execute admin mutations and DB remains unchanged
    preg_match('/name="csrf-token" content="([^"]+)"/', $dashPage['body'], $dm);
    $dashCsrf = isset($dm[1]) ? html_entity_decode($dm[1], ENT_QUOTES, 'UTF-8') : null;
    expectLanding(is_string($dashCsrf), 'Dashboard missing CSRF meta token.');

    $catCountBefore = (int) $database->query('SELECT COUNT(*) FROM learning_categories')->fetchColumn();
    expectLanding(httpRequestLanding($baseUrl . '/admin/users', 'GET', $authCookie)['status'] === 403, 'Regular user accessed /admin/users over HTTP.');
    expectLanding(httpRequestLanding($baseUrl . '/admin/users/10/deactivate', 'POST', $authCookie, ['_token' => $dashCsrf])['status'] === 403, 'Regular user deactivated admin over HTTP.');
    expectLanding(httpRequestLanding($baseUrl . '/admin/users/11/role', 'POST', $authCookie, ['_token' => $dashCsrf, 'role' => 'administrator'])['status'] === 403, 'Regular user promoted user over HTTP.');
    expectLanding(httpRequestLanding($baseUrl . '/admin/learning', 'GET', $authCookie)['status'] === 403, 'Regular user accessed /admin/learning over HTTP.');
    expectLanding(httpRequestLanding($baseUrl . '/admin/learning/categories', 'POST', $authCookie, ['_token' => $dashCsrf, 'name' => 'Forbidden Category'])['status'] === 403, 'Regular user created learning category over HTTP.');
    expectLanding($users->findById(10)['status'] === 'active' && $users->findById(11)['role'] === 'regular_user', 'RBAC failed to preserve user role/status.');
    expectLanding((int) $database->query('SELECT COUNT(*) FROM learning_categories')->fetchColumn() === $catCountBefore, 'RBAC failed to block learning category creation.');

    // Set preference landing_page=tasks and verify HTTP /login, /register, /register/pending redirects & / CTA update
    $prefService = new UserPreferencesService(new UserPreferences($database));
    $prefService->saveForUser($httpUserId, [...UserPreferencesService::defaults(), 'landing_page' => 'tasks']);
    foreach (['/login', '/register', '/register/pending'] as $authEntryPath) {
        $redirResp = httpRequestLanding($baseUrl . $authEntryPath, 'GET', $authCookie);
        expectLanding($redirResp['status'] === 302 && ($redirResp['headers']['location'] ?? null) === '/tasks', "HTTP authenticated GET {$authEntryPath} did not redirect to /tasks.");
    }
    $authedRootTasks = httpRequestLanding($baseUrl . '/', 'GET', $authCookie);
    expectLanding(str_contains($authedRootTasks['body'], 'href="/tasks"'), 'Authenticated HTTP GET / did not update Open Workspace CTA to /tasks.');

    // HTTP Logout -> /login and session invalidated (preferences untouched by login/logout)
    $prefsAfterAuthCycle = $prefService->forUser($httpUserId);
    expectLanding($prefsAfterAuthCycle['theme'] === 'system', 'Login unexpectedly mutated stored user theme preference.');
    $logoutResp = httpRequestLanding($baseUrl . '/logout', 'POST', $authCookie, ['_token' => $dashCsrf]);
    expectLanding($logoutResp['status'] === 302 && ($logoutResp['headers']['location'] ?? null) === '/login', 'HTTP POST /logout did not redirect to /login.');
    expectLanding($prefService->forUser($httpUserId)['theme'] === 'system', 'Logout unexpectedly mutated stored user theme preference.');
    $postLogoutDash = httpRequestLanding($baseUrl . '/dashboard', 'GET', $authCookie);
    expectLanding($postLogoutDash['status'] === 302 && ($postLogoutDash['headers']['location'] ?? null) === '/login', 'Logged-out session retained access to /dashboard.');
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    foreach ([$routerPath, $stdoutPath, $stderrPath] as $tmp) {
        if (is_file($tmp)) {
            unlink($tmp);
        }
    }
    resetTestingDatabaseFixtures($database);
}

fwrite(STDOUT, "Landing page route and HTTP redirect tests passed.\n");
