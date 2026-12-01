<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Helpers\Csrf;
use App\Middleware\AuthMiddleware;
use App\Models\User;
use App\Services\AuthService;
use App\Services\UserProvisioningService;

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = require __DIR__ . '/bootstrap.php';
$database = connectToTestingDatabase($config);
$users = new User($database);
$provisioning = new UserProvisioningService($users);
$auth = new AuthService($users);
$controller = new AuthController($auth);

Session::start($config['app']['session']);
$cookie = session_get_cookie_params();
expect($cookie['httponly'] === true, 'Session cookies are not HttpOnly.');
expect($cookie['samesite'] === 'Lax', 'Session SameSite policy is not Lax.');
$router = new Router();
$registerRoutes = require dirname(__DIR__) . '/routes/web.php';
$registerRoutes($router, $config);
$guestLanding = $router->dispatch(new Request('GET', '/'));
expect($guestLanding->statusCode() === 200, 'Public landing page did not return 200 for guest.');
expect(str_contains($guestLanding->content(), 'href="/login"') && str_contains($guestLanding->content(), 'href="/register"'), 'Public landing page missing login or register CTA.');
$guestDashboard = $router->dispatch(new Request('GET', '/dashboard'));
expect($guestDashboard->statusCode() === 302, 'Unauthenticated dashboard access did not redirect.');
expect($guestDashboard->header('Location') === '/login', 'Unauthenticated dashboard redirected unexpectedly.');
$guestResponse = $router->dispatch(new Request('GET', '/auth/me'));
expect($guestResponse->statusCode() === 302, 'Unauthenticated route access did not redirect.');
expect($guestResponse->header('Location') === '/login', 'Unauthenticated route redirected unexpectedly.');
$database->beginTransaction();

try {
    $email = 'auth-test-' . bin2hex(random_bytes(8)) . '@example.invalid';
    $password = 'correct horse battery staple';
    $id = $provisioning->createActiveRegularUser('Authentication Test', $email, $password);
    $stored = $users->findByEmail($email);

    expect($stored !== null, 'The user model did not return the created user.');
    expect(password_verify($password, $stored['password_hash']), 'The password hash cannot be verified.');
    expect(password_get_info($stored['password_hash'])['algo'] !== null, 'The password was not hashed.');
    expect(!$auth->attempt($email, 'wrong password'), 'Invalid credentials were accepted.');

    $inactiveEmail = 'inactive-auth-test-' . bin2hex(random_bytes(8)) . '@example.invalid';
    $inactiveId = $provisioning->createActiveRegularUser(
        'Inactive Authentication Test',
        $inactiveEmail,
        $password
    );
    $deactivate = $database->prepare('UPDATE users SET status = :status WHERE id = :id');
    $deactivate->execute(['status' => 'inactive', 'id' => $inactiveId]);
    expect(!$auth->attempt($inactiveEmail, $password), 'Inactive account credentials were accepted.');

    $token = Csrf::token();
    expect(Csrf::validate($token), 'A generated CSRF token was rejected.');
    expect(!Csrf::validate('invalid'), 'An invalid CSRF token was accepted.');

    $_POST = [
        '_token' => $token,
        'email' => $email,
        'password' => $password,
    ];
    $sessionIdBeforeLogin = session_id();
    $loginResponse = $controller->login(new Request('POST', '/login'));
    expect($loginResponse->statusCode() === 302, 'Successful login did not redirect.');
    expect($loginResponse->header('Location') === '/dashboard', 'Successful login redirected unexpectedly.');
    expect(session_id() !== $sessionIdBeforeLogin, 'Successful login did not regenerate the session ID.');
    expect(!Csrf::validate($token), 'Successful login did not rotate the CSRF token.');
    expect($auth->user()['id'] === $id, 'The authenticated user was not loaded from the session.');

    $dashboardResponse = $router->dispatch(new Request('GET', '/dashboard'));
    expect($dashboardResponse->statusCode() === 200, 'Authenticated dashboard route did not respond.');
    expect(str_contains($dashboardResponse->content(), 'Authentication Test'), 'Dashboard did not render the authenticated user name.');
    expect(!str_contains($dashboardResponse->content(), 'data-balance'), 'Dashboard embedded financial data in an HTML attribute.');
    expect(!str_contains($dashboardResponse->content(), 'Rp '), 'Dashboard embedded a financial balance.');

    $routeResponse = $router->dispatch(new Request('GET', '/auth/me'));
    expect($routeResponse->statusCode() === 200, 'Protected route rejected an authenticated user.');
    expect(
        !str_contains($routeResponse->content(), 'password_hash'),
        'Protected identity response exposed credential data.'
    );

    $middleware = new AuthMiddleware($auth);
    $protectedResponse = $middleware->handle(
        new Request('GET', '/auth/me'),
        static fn (): Response => Response::json(['ok' => true])
    );
    expect($protectedResponse->statusCode() === 200, 'Authenticated middleware rejected an active user.');

    $_POST = ['_token' => 'invalid'];
    $invalidLogoutResponse = $controller->logout(new Request('POST', '/logout'));
    expect($invalidLogoutResponse->statusCode() === 419, 'Logout accepted an invalid CSRF token.');
    expect($auth->user()['id'] === $id, 'Invalid logout token ended the authenticated session.');

    $logoutToken = Csrf::token();
    $_POST = ['_token' => $logoutToken];
    $logoutResponse = $controller->logout(new Request('POST', '/logout'));
    expect($logoutResponse->statusCode() === 302, 'Logout did not redirect.');
    expect($logoutResponse->header('Location') === '/login', 'Logout redirected unexpectedly.');
    expect(session_status() === PHP_SESSION_NONE, 'Logout did not destroy the active session.');

    $database->rollBack();
    Session::destroy();
    $_POST = [];
    fwrite(STDOUT, "Authentication tests passed.\n");
} catch (Throwable $exception) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }

    fwrite(STDERR, 'Authentication tests failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
