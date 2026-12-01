<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Helpers\Csrf;
use App\Services\AuthService;
use App\Services\UserPreferencesService;
use PDOException;
use UnexpectedValueException;

class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly ?UserPreferencesService $preferences = null
    ) {
    }

    public function showLogin(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user !== null) {
            return Response::redirect(self::resolveWorkspacePath($user, $this->preferences));
        }

        $error = Session::get('auth_error');
        $email = Session::get('auth_email', '');
        Session::forget('auth_error');
        Session::forget('auth_email');

        return Response::html($this->view('auth/login', [
            'csrfToken' => Csrf::token(),
            'error' => is_string($error) ? $error : null,
            'email' => is_string($email) ? $email : '',
        ]));
    }

    public function login(Request $request): Response
    {
        $token = $request->input('_token');

        if (!Csrf::validate(is_string($token) ? $token : null)) {
            return Response::html('Invalid request token.', 419);
        }

        $email = $request->input('email', '');
        $password = $request->input('password', '');
        $email = is_string($email) ? $email : '';
        $password = is_string($password) ? $password : '';

        if (!$this->auth->attempt($email, $password)) {
            Session::put('auth_error', 'Invalid email or password.');
            Session::put('auth_email', $email);

            return Response::redirect('/login');
        }

        return Response::redirect(self::resolveWorkspacePath($this->auth->user(), $this->preferences));
    }

    public static function resolveWorkspacePath(?array $user, ?UserPreferencesService $preferences): string
    {
        if ($user === null || $preferences === null || !isset($user['id'])) {
            return '/dashboard';
        }

        try {
            $userPreferences = $preferences->forUser($user['id']);

            return ($userPreferences['landing_page'] ?? 'dashboard') === 'tasks'
                ? '/tasks'
                : '/dashboard';
        } catch (PDOException | UnexpectedValueException $exception) {
            error_log(sprintf(
                '[LifeDesk] Unable to resolve workspace redirect (%s, code %s).',
                get_class($exception),
                (string) $exception->getCode()
            ));

            return '/dashboard';
        }
    }

    public function logout(Request $request): Response
    {
        $token = $request->input('_token');

        if (!Csrf::validate(is_string($token) ? $token : null)) {
            return Response::html('Invalid request token.', 419);
        }

        $this->auth->logout();

        return Response::redirect('/login');
    }

    private function view(string $view, array $data): string
    {
        $path = BASE_PATH . '/resources/views/' . $view . '.php';
        extract($data, EXTR_SKIP);
        ob_start();
        require $path;

        return (string) ob_get_clean();
    }
}
