<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Helpers\Csrf;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectTaskHttp(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = require __DIR__ . '/bootstrap.php';
$database = connectToTestingDatabase($config);
Session::start($config['app']['session']);
$router = new Router();
$registerRoutes = require dirname(__DIR__) . '/routes/web.php';
$registerRoutes($router, $config);

try {
    $_SESSION = [];
    expectTaskHttp($router->dispatch(new Request('GET', '/tasks'))->header('Location') === '/login', 'Guest accessed Tasks.');
    $users = $database->query("SELECT id FROM users WHERE status = 'active' ORDER BY id LIMIT 2")->fetchAll();
    expectTaskHttp(count($users) === 2, 'Task HTTP tests require two active users.');
    $userA = (int) $users[0]['id'];
    $userB = (int) $users[1]['id'];
    $_SESSION['auth_user_id'] = $userA;
    $token = Csrf::token();
    $database->beginTransaction();

    $_POST = ['_token' => $token, 'title' => 'HTTP task A', 'status' => 'todo', 'priority' => 'medium'];
    $created = $router->dispatch(new Request('POST', '/tasks'));
    expectTaskHttp($created->header('Location') === '/tasks', 'Create route did not redirect.');
    $statement = $database->prepare('SELECT id FROM tasks WHERE user_id = :user_id AND title = :title ORDER BY id DESC LIMIT 1');
    $statement->execute(['user_id' => $userA, 'title' => 'HTTP task A']);
    $taskA = (int) $statement->fetchColumn();
    expectTaskHttp($taskA > 0, 'Create route did not create an owner-scoped task.');
    $_GET = [];
    $listing = $router->dispatch(new Request('GET', '/tasks'));
    expectTaskHttp($listing->statusCode() === 200 && str_contains($listing->content(), 'HTTP task A'), 'Task list did not render owner task.');
    $_POST = ['_token' => 'invalid', 'status' => 'completed'];
    expectTaskHttp($router->dispatch(new Request('POST', '/tasks/' . $taskA . '/status'))->statusCode() === 419, 'Task status accepted invalid CSRF.');
    $statement = $database->prepare("INSERT INTO tasks (user_id, title, status, priority) VALUES (:user_id, 'HTTP task B', 'todo', 'low')");
    $statement->execute(['user_id' => $userB]);
    $taskB = (int) $database->lastInsertId();
    $_POST = ['_token' => $token];
    expectTaskHttp($router->dispatch(new Request('POST', '/tasks/' . $taskB . '/delete'))->statusCode() === 404, 'Non-owner delete was not hidden as 404.');
    expectTaskHttp($router->dispatch(new Request('GET', '/tasks/create'))->statusCode() === 200, 'Static create route was captured by dynamic task route.');
    $database->rollBack();
    $_POST = [];
    $_GET = [];
    Session::destroy();
    fwrite(STDOUT, "Task HTTP tests passed.\n");
} catch (Throwable $exception) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }
    fwrite(STDERR, 'Task HTTP tests failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
