<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Exceptions\DuplicateEmailException;
use App\Exceptions\RegistrationValidationException;
use App\Helpers\Csrf;
use App\Helpers\Flash;
use App\Services\AuthService;
use App\Services\RateLimiter;
use App\Services\UserPreferencesService;
use App\Services\UserRegistrationService;
use Throwable;

final class RegistrationController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly UserRegistrationService $registration,
        private readonly RateLimiter $rateLimiter,
        private readonly int $maxAttempts = 5,
        private readonly int $decaySeconds = 900,
        private readonly ?UserPreferencesService $preferences = null
    ) {
    }

    public function showRegister(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user !== null) {
            return Response::redirect(AuthController::resolveWorkspacePath($user, $this->preferences));
        }

        $errors = Flash::pull('register_errors');
        $name = Flash::pull('register_old_name', '');
        $email = Flash::pull('register_old_email', '');

        return Response::html($this->view('auth/register', [
            'csrfToken' => Csrf::token(),
            'errors' => is_array($errors) ? $errors : [],
            'name' => is_string($name) ? $name : '',
            'email' => is_string($email) ? $email : '',
        ]));
    }

    public function register(Request $request): Response
    {
        $token = $request->input('_token');
        if (!Csrf::validate(is_string($token) ? $token : null)) {
            return Response::html('Invalid request token.', 419);
        }

        $user = $this->auth->user();
        if ($user !== null) {
            return Response::redirect(AuthController::resolveWorkspacePath($user, $this->preferences));
        }

        $rawName = $request->input('name', '');
        $rawEmail = $request->input('email', '');
        $rawPassword = $request->input('password', '');
        $rawConfirmation = $request->input('password_confirmation', '');

        $safeName = is_string($rawName) ? trim($rawName) : '';
        $safeEmail = is_string($rawEmail) ? strtolower(trim($rawEmail)) : '';

        $clientIp = $this->resolveClientIp();
        $rateStatus = $this->rateLimiter->attempt(
            'register.ip',
            $clientIp,
            $this->maxAttempts,
            $this->decaySeconds
        );

        if (!$rateStatus['allowed']) {
            $statusCode = $rateStatus['unavailable'] ? 503 : 429;
            $message = $rateStatus['unavailable']
                ? 'Registration is temporarily unavailable. Please try again later.'
                : 'Too many registration attempts. Please try again later.';

            return Response::html($this->view('auth/register', [
                'csrfToken' => Csrf::token(),
                'errors' => ['form' => $message],
                'name' => $safeName,
                'email' => $safeEmail,
            ]), $statusCode);
        }

        try {
            $this->registration->register([
                'name' => $rawName,
                'email' => $rawEmail,
                'password' => $rawPassword,
                'password_confirmation' => $rawConfirmation,
            ], $clientIp === 'unknown' ? null : $clientIp);
        } catch (RegistrationValidationException $exception) {
            $this->flashInputAndErrors($safeName, $safeEmail, $exception->errors());

            return Response::redirect('/register');
        } catch (DuplicateEmailException) {
            $this->flashInputAndErrors($safeName, $safeEmail, [
                'email' => 'Unable to complete registration with that email address.',
            ]);

            return Response::redirect('/register');
        } catch (Throwable $exception) {
            error_log(sprintf(
                '[LifeDesk] Public registration failed (%s, code %s).',
                get_class($exception),
                (string) $exception->getCode()
            ));
            $this->flashInputAndErrors($safeName, $safeEmail, [
                'form' => 'Registration could not be completed. Please try again later.',
            ]);

            return Response::redirect('/register');
        }

        Flash::put('registration_pending', true);
        Csrf::regenerate();

        return Response::redirect('/register/pending');
    }

    public function showPending(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user !== null) {
            return Response::redirect(AuthController::resolveWorkspacePath($user, $this->preferences));
        }

        $submitted = Flash::pull('registration_pending', false) === true;

        return Response::html($this->view('auth/register-pending', [
            'submitted' => $submitted,
        ]));
    }

    /** @param array<string, string> $errors */
    private function flashInputAndErrors(string $name, string $email, array $errors): void
    {
        Flash::put('register_old_name', substr($name, 0, 120));
        Flash::put('register_old_email', substr($email, 0, 254));
        Flash::put('register_errors', $errors);
    }

    private function resolveClientIp(): string
    {
        $rawIp = $_SERVER['REMOTE_ADDR'] ?? null;
        if (!is_string($rawIp)) {
            return 'unknown';
        }

        $filtered = filter_var($rawIp, FILTER_VALIDATE_IP);

        return is_string($filtered) ? $filtered : 'unknown';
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
