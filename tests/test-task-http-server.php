<?php

declare(strict_types=1);

use App\Core\Session;
use App\Helpers\Csrf;

function expectTaskHttpServer(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return array{status: int, headers: array<string, string>, body: string} */
function requestTaskHttpServer(string $url, string $method = 'GET', ?string $cookie = null, ?array $form = null): array
{
    $headers = [];
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers): int {
            $length = strlen($line);
            $separator = strpos($line, ':');
            if ($separator !== false) {
                $name = strtolower(trim(substr($line, 0, $separator)));
                $headers[$name] = trim(substr($line, $separator + 1));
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
        $error = curl_error($handle);
        throw new RuntimeException('HTTP request failed: ' . $error);
    }
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    unset($handle);

    return ['status' => $status, 'headers' => $headers, 'body' => $body];
}

$projectRoot = dirname(__DIR__);
$config = require __DIR__ . '/bootstrap.php';
$database = connectToTestingDatabase($config);

$activeUserIds = $database->query("SELECT id FROM users WHERE status = 'active' ORDER BY id")
    ->fetchAll(PDO::FETCH_COLUMN);
$foreignTask = $database->query(
    "SELECT tasks.id, tasks.user_id
     FROM tasks
     INNER JOIN users ON users.id = tasks.user_id
     WHERE users.status = 'active'
     ORDER BY tasks.id
     LIMIT 1"
)->fetch();
if (count($activeUserIds) < 2 || !is_array($foreignTask)) {
    throw new RuntimeException('HTTP tests require two active users and one existing task owned by an active user.');
}

$actorId = null;
foreach ($activeUserIds as $candidateId) {
    if ((int) $candidateId !== (int) $foreignTask['user_id']) {
        $actorId = (int) $candidateId;
        break;
    }
}
if ($actorId === null) {
    throw new RuntimeException('HTTP tests require an active user who does not own the existing task.');
}

$beforeTaskCount = (int) $database->query('SELECT COUNT(*) FROM tasks')->fetchColumn();
$temporaryBase = tempnam(sys_get_temp_dir(), 'lifedesk-task-http-');
if ($temporaryBase === false) {
    throw new RuntimeException('Unable to allocate HTTP test temporary files.');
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
$databaseConfig = require $root . '/config/database.testing.php';
$database = App\Core\Database::connection($databaseConfig);
if ($database->query('SELECT DATABASE()')->fetchColumn() !== 'lifedesk_testing') {
    throw new RuntimeException('HTTP test connected to a database other than lifedesk_testing.');
}
$database->beginTransaction();
register_shutdown_function(static function () use ($database): void {
    if ($database->inTransaction()) {
        $database->rollBack();
    }
});
$result = require $root . '/dev-router.php';
if ($result === false) {
    return false;
}
PHP,
    var_export($projectRoot, true)
);

$server = null;
$sessionId = null;
$sessionName = $config['app']['session']['name'];
$sessionSavePath = session_save_path() !== '' ? session_save_path() : sys_get_temp_dir();
$port = null;

try {
    if (file_put_contents($routerPath, $routerSource) === false) {
        throw new RuntimeException('Unable to prepare the isolated HTTP test router.');
    }

    $socket = stream_socket_server('tcp://127.0.0.1:0', $socketError, $socketMessage);
    if ($socket === false) {
        throw new RuntimeException('Unable to reserve an HTTP test port: ' . $socketMessage, $socketError);
    }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    if (!is_string($address) || !str_contains($address, ':')) {
        throw new RuntimeException('Unable to determine the HTTP test port.');
    }
    $port = (int) substr($address, strrpos($address, ':') + 1);

    $server = proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $projectRoot . '/public', $routerPath],
        [
            0 => ['file', 'NUL', 'r'],
            1 => ['file', $stdoutPath, 'a'],
            2 => ['file', $stderrPath, 'a'],
        ],
        $pipes,
        $projectRoot
    );
    if (!is_resource($server)) {
        throw new RuntimeException('Unable to start the PHP built-in test server.');
    }

    $baseUrl = 'http://127.0.0.1:' . $port;
    $health = null;
    for ($attempt = 0; $attempt < 50; ++$attempt) {
        try {
            $health = requestTaskHttpServer($baseUrl . '/health');
            break;
        } catch (RuntimeException) {
            usleep(100000);
        }
    }
    if (!is_array($health) || $health['status'] !== 200) {
        $serverError = trim((string) @file_get_contents($stderrPath));
        throw new RuntimeException(
            'The PHP built-in server did not become ready.'
            . (is_array($health) ? ' Received HTTP ' . $health['status'] . ' (' . substr(strip_tags($health['body']), 0, 200) . ').' : '')
            . ($serverError === '' ? '' : ' Server output: ' . $serverError)
        );
    }

    $guest = requestTaskHttpServer($baseUrl . '/tasks');
    expectTaskHttpServer(
        $guest['status'] === 302 && ($guest['headers']['location'] ?? null) === '/login',
        'HTTP guest request did not redirect to login.'
    );

    $loginPage = requestTaskHttpServer($baseUrl . '/login');
    expectTaskHttpServer($loginPage['status'] === 200, 'HTTP login page did not return 200.');
    $loginCookieValue = null;
    if (preg_match('/' . preg_quote($sessionName, '/') . '=([^;]+)/', $loginPage['headers']['set-cookie'] ?? '', $matches) === 1) {
        $loginCookieValue = $matches[1];
    }
    expectTaskHttpServer(is_string($loginCookieValue), 'HTTP login response did not set a session cookie.');
    $loginToken = null;
    if (preg_match('/name="_token" value="([^"]+)"/', $loginPage['body'], $matches) === 1) {
        $loginToken = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
    }
    expectTaskHttpServer(is_string($loginToken), 'HTTP login page did not render a CSRF token.');
    expectTaskHttpServer(
        str_contains(strtolower($loginPage['headers']['set-cookie'] ?? ''), 'httponly')
        && str_contains(strtolower($loginPage['headers']['set-cookie'] ?? ''), 'samesite=lax'),
        'HTTP session cookie did not include HttpOnly and SameSite=Lax.'
    );

    $invalidLogin = requestTaskHttpServer(
        $baseUrl . '/login',
        'POST',
        $sessionName . '=' . $loginCookieValue,
        ['_token' => $loginToken, 'email' => 'invalid@example.invalid', 'password' => 'invalid-test-password']
    );
    expectTaskHttpServer(
        $invalidLogin['status'] === 302 && ($invalidLogin['headers']['location'] ?? null) === '/login',
        'HTTP invalid login did not use the expected generic redirect.'
    );
    $loginError = requestTaskHttpServer($baseUrl . '/login', 'GET', $sessionName . '=' . $loginCookieValue);
    expectTaskHttpServer(
        str_contains($loginError['body'], 'Invalid email or password.'),
        'HTTP login failure did not show the generic credential message.'
    );

    Session::start($config['app']['session']);
    Session::put('auth_user_id', $actorId);
    $csrfToken = Csrf::token();
    $sessionId = session_id();
    session_write_close();
    $authCookie = $sessionName . '=' . $sessionId;

    $taskPage = requestTaskHttpServer($baseUrl . '/tasks', 'GET', $authCookie);
    expectTaskHttpServer($taskPage['status'] === 200, 'Authenticated HTTP GET /tasks did not return 200.');
    foreach (['Search tasks', 'Status', 'Priority', 'Sort by', 'Direction', 'Per page'] as $label) {
        expectTaskHttpServer(str_contains($taskPage['body'], $label), 'HTTP Tasks page omitted the visible label: ' . $label);
    }

    $searchTerm = 'http-no-result-' . bin2hex(random_bytes(6));
    $searchPage = requestTaskHttpServer($baseUrl . '/tasks?' . http_build_query(['q' => $searchTerm]), 'GET', $authCookie);
    expectTaskHttpServer(
        $searchPage['status'] === 200 && str_contains($searchPage['body'], 'No matching tasks'),
        'HTTP task search did not return the no-results state.'
    );
    $filterPage = requestTaskHttpServer($baseUrl . '/tasks?status=completed', 'GET', $authCookie);
    expectTaskHttpServer(
        $filterPage['status'] === 200
        && str_contains($filterPage['body'], '<option value="completed" selected>Completed</option>'),
        'HTTP status filter did not render its selected value.'
    );

    $mutationMarker = 'http-rollback-' . bin2hex(random_bytes(6));
    $createResponse = requestTaskHttpServer(
        $baseUrl . '/tasks',
        'POST',
        $authCookie,
        ['_token' => $csrfToken, 'title' => $mutationMarker, 'status' => 'todo', 'priority' => 'medium']
    );
    expectTaskHttpServer(
        $createResponse['status'] === 302 && ($createResponse['headers']['location'] ?? null) === '/tasks',
        'HTTP task create mutation did not complete successfully.'
    );
    expectTaskHttpServer(
        (int) $database->query('SELECT COUNT(*) FROM tasks')->fetchColumn() === $beforeTaskCount,
        'HTTP request transaction was not rolled back after task creation.'
    );

    $csrfRejected = requestTaskHttpServer(
        $baseUrl . '/tasks',
        'POST',
        $authCookie,
        ['_token' => 'invalid-token', 'title' => 'must-not-be-saved', 'status' => 'todo', 'priority' => 'low']
    );
    expectTaskHttpServer($csrfRejected['status'] === 419, 'HTTP task create accepted an invalid CSRF token.');

    $foreignTaskId = (int) $foreignTask['id'];
    $foreignEdit = requestTaskHttpServer(
        $baseUrl . '/tasks/' . $foreignTaskId . '/edit',
        'GET',
        $authCookie
    );
    expectTaskHttpServer($foreignEdit['status'] === 404, 'HTTP non-owner task edit did not return 404.');
    $foreignDelete = requestTaskHttpServer(
        $baseUrl . '/tasks/' . $foreignTaskId . '/delete',
        'POST',
        $authCookie,
        ['_token' => $csrfToken]
    );
    expectTaskHttpServer($foreignDelete['status'] === 404, 'HTTP non-owner task delete did not return 404.');
    expectTaskHttpServer(
        (int) $database->query('SELECT COUNT(*) FROM tasks')->fetchColumn() === $beforeTaskCount,
        'HTTP tests changed the persistent task count.'
    );

    fwrite(STDOUT, "Task HTTP server tests passed; all request transactions rolled back.\n");
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }

    if (is_string($sessionId) && $sessionId !== '') {
        session_id($sessionId);
        if (session_start()) {
            $_SESSION = [];
            session_destroy();
        }
    }

    foreach ([$routerPath, $stdoutPath, $stderrPath] as $temporaryFile) {
        if (is_file($temporaryFile)) {
            unlink($temporaryFile);
        }
    }
}
