<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Middleware\AdminMiddleware;
use App\Middleware\AuthMiddleware;
use App\Models\User;
use App\Services\AuthService;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectAdminMiddleware(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class AdminMiddlewareTestUser extends User
{
    private array $records = [
        '10' => ['id' => '10', 'role' => 'administrator', 'status' => 'active'],
        '20' => ['id' => '20', 'role' => 'regular_user', 'status' => 'active'],
        '30' => ['id' => '30', 'role' => 'administrator', 'status' => 'inactive'],
    ];

    public function __construct()
    {
    }

    public function findActiveById(int|string $id): ?array
    {
        $user = $this->records[(string) $id] ?? null;

        return is_array($user) && $user['status'] === 'active' ? $user : null;
    }
}

Session::start([
    'name' => 'lifedesk_admin_middleware_test',
    'lifetime' => 0,
    'path' => '/',
    'secure' => false,
    'httponly' => true,
    'samesite' => 'Lax',
]);

$auth = new AuthService(new AdminMiddlewareTestUser());
$adminMiddleware = new AdminMiddleware($auth);
$authMiddleware = new AuthMiddleware($auth);
$router = new Router();
$adminHandlerCalls = 0;

$adminHandler = static function (Request $request) use (&$adminHandlerCalls): Response {
    $adminHandlerCalls++;

    return Response::json(['ok' => true]);
};

$router->get('/admin/test', $adminHandler, [$adminMiddleware]);
$router->post('/admin/test', $adminHandler, [$adminMiddleware]);
$router->get(
    '/notes/test',
    static fn (Request $request): Response => Response::html('notes'),
    [$authMiddleware]
);

try {
    unset($_SESSION['auth_user_id']);
    $guestGet = $router->dispatch(new Request('GET', '/admin/test'));
    $guestPost = $router->dispatch(new Request('POST', '/admin/test'));
    expectAdminMiddleware(
        $guestGet->statusCode() === 302 && $guestGet->header('Location') === '/login',
        'Guest GET access was not redirected to login.'
    );
    expectAdminMiddleware(
        $guestPost->statusCode() === 302 && $guestPost->header('Location') === '/login',
        'Guest POST access was not redirected to login.'
    );

    Session::put('auth_user_id', '20');
    $_GET['role'] = 'administrator';
    $_POST['role'] = 'administrator';
    $regularGet = $router->dispatch(new Request('GET', '/admin/test?role=administrator'));
    $regularPost = $router->dispatch(new Request('POST', '/admin/test'));
    expectAdminMiddleware(
        $regularGet->statusCode() === 403 && $regularPost->statusCode() === 403,
        'A regular user or request-supplied role reached an admin route.'
    );

    Session::put('auth_user_id', '10');
    $adminGet = $router->dispatch(new Request('GET', '/admin/test'));
    $adminPost = $router->dispatch(new Request('POST', '/admin/test'));
    expectAdminMiddleware(
        $adminGet->statusCode() === 200 && $adminPost->statusCode() === 200,
        'An active administrator was rejected from an admin route.'
    );

    Session::put('auth_user_id', '30');
    $inactiveAdmin = $router->dispatch(new Request('POST', '/admin/test'));
    expectAdminMiddleware(
        $inactiveAdmin->statusCode() === 302 && $inactiveAdmin->header('Location') === '/login',
        'An inactive administrator retained access.'
    );

    Session::put('auth_user_id', 'invalid-id');
    $invalidSession = $router->dispatch(new Request('GET', '/admin/test'));
    expectAdminMiddleware(
        $invalidSession->statusCode() === 302
            && $invalidSession->header('Location') === '/login'
            && !isset($_SESSION['auth_user_id']),
        'An invalid session identity retained access.'
    );

    Session::put('auth_user_id', '20');
    $regularNotes = $router->dispatch(new Request('GET', '/notes/test'));
    expectAdminMiddleware(
        $regularNotes->statusCode() === 200 && $regularNotes->content() === 'notes',
        'The existing authenticated-user middleware behavior changed.'
    );

    expectAdminMiddleware($adminHandlerCalls === 2, 'A denied request reached an admin handler.');
    fwrite(STDOUT, "Admin middleware tests passed.\n");
} finally {
    Session::destroy();
    $_GET = [];
    $_POST = [];
}
