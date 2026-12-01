<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\UnsignedBigIntId;
use App\Helpers\Csrf;
use App\Helpers\Flash;
use App\Middleware\AdminMiddleware;
use App\Models\User;
use App\Services\AdminUserManagementService;
use App\Services\AuthService;
use App\Services\UserPreferencesService;
use DomainException;
use InvalidArgumentException;
use PDOException;
use Throwable;
use UnexpectedValueException;

final class UserController
{
    public function __construct(
        private readonly AdminUserManagementService $userManagement,
        private readonly AdminMiddleware $adminMiddleware,
        private readonly ?AuthService $auth = null,
        private readonly ?UserPreferencesService $preferences = null
    ) {
    }

    public function index(Request $request): Response
    {
        if (strtoupper($request->method()) !== 'GET') {
            return new Response('Method Not Allowed', 405, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Allow' => 'GET',
            ]);
        }

        $actorOrResponse = $this->requireAdministrator();
        if ($actorOrResponse instanceof Response) {
            return $actorOrResponse;
        }
        $actor = $actorOrResponse;

        $filters = $this->userManagement->sanitizeFilters([
            'search' => $request->query('q'),
            'status' => $request->query('status'),
        ]);
        $page = $this->userManagement->sanitizePage($request->query('page', 1));

        $loadError = null;
        $data = [
            'metrics' => ['total' => 0, 'active' => 0, 'inactive' => 0, 'pending' => 0, 'rejected' => 0],
            'directory' => ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => AdminUserManagementService::DEFAULT_PER_PAGE, 'total_pages' => 1],
            'filters' => $filters,
        ];

        try {
            $data = $this->userManagement->listUsers($filters, $page, AdminUserManagementService::DEFAULT_PER_PAGE);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logFailure('list users', $exception);
            $loadError = 'User directory could not be loaded. Try again later.';
        }

        return $this->adminPage('admin/users/index', [
            'metrics' => $data['metrics'],
            'directory' => $data['directory'],
            'filters' => $data['filters'],
            'loadError' => $loadError,
            'currentAdminId' => (string) $actor['id'],
        ], 'User Management', $actor);
    }

    public function approve(Request $request): Response
    {
        return $this->handleTransition($request, 'approve');
    }

    public function reject(Request $request): Response
    {
        return $this->handleTransition($request, 'reject');
    }

    public function reopen(Request $request): Response
    {
        return $this->handleTransition($request, 'reopen');
    }

    public function updateRole(Request $request): Response
    {
        return $this->handleTransition($request, 'role');
    }

    public function deactivate(Request $request): Response
    {
        return $this->handleTransition($request, 'deactivate');
    }

    public function reactivate(Request $request): Response
    {
        return $this->handleTransition($request, 'reactivate');
    }

    private function handleTransition(Request $request, string $operation): Response
    {
        if (strtoupper($request->method()) !== 'POST') {
            return new Response('Method Not Allowed', 405, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Allow' => 'POST',
            ]);
        }

        $actorOrResponse = $this->requireAdministrator();
        if ($actorOrResponse instanceof Response) {
            return $actorOrResponse;
        }
        $actor = $actorOrResponse;

        $token = $request->input('_token');
        if (!Csrf::validate(is_string($token) ? $token : null)) {
            return $this->adminPage(
                'admin/users/error',
                ['message' => 'The request could not be verified. Reload the page and try again.'],
                'Request not verified',
                $actor,
                419
            );
        }

        $redirectUrl = $this->redirectDestination($request);
        $targetId = $this->routeUserId($request);
        if ($targetId === null) {
            Flash::put('error', 'The requested user account could not be found.');

            return Response::redirect($redirectUrl);
        }

        $clientIp = $this->resolveClientIp();

        try {
            $requestedRole = $operation === 'role' ? $request->input('role') : null;
            if ($operation === 'role' && (!is_string($requestedRole) || !in_array($requestedRole, AdminUserManagementService::VALID_ROLES, true))) {
                throw new DomainException('Selected role is invalid.');
            }

            $updatedUser = match ($operation) {
                'approve' => $this->userManagement->approveUser($targetId, $actor['id'], $clientIp),
                'reject' => $this->userManagement->rejectUser($targetId, $actor['id'], $clientIp),
                'reopen' => $this->userManagement->reopenUser($targetId, $actor['id'], $clientIp),
                'role' => $this->userManagement->changeUserRole($targetId, $actor['id'], $requestedRole, $clientIp),
                'deactivate' => $this->userManagement->deactivateUser($targetId, $actor['id'], $clientIp),
                'reactivate' => $this->userManagement->reactivateUser($targetId, $actor['id'], $clientIp),
                default => throw new InvalidArgumentException('Unsupported operation.'),
            };

            $label = is_string($updatedUser['name'] ?? null) && trim($updatedUser['name']) !== ''
                ? trim($updatedUser['name'])
                : 'User account';

            $successMessage = match ($operation) {
                'approve' => sprintf('%s was approved and can now sign in.', $label),
                'reject' => sprintf('%s was rejected.', $label),
                'reopen' => sprintf('%s was reopened and returned to pending review.', $label),
                'role' => ($updatedUser['role'] ?? '') === User::ROLE_ADMINISTRATOR
                    ? sprintf('%s was promoted to Administrator.', $label)
                    : sprintf('%s was demoted to Regular User.', $label),
                'deactivate' => sprintf('%s was deactivated and can no longer sign in.', $label),
                'reactivate' => sprintf('%s was reactivated and can now sign in.', $label),
                default => 'Account status updated.',
            };

            Flash::put('success', $successMessage);
        } catch (DomainException $exception) {
            Flash::put('error', $exception->getMessage());
        } catch (InvalidArgumentException) {
            Flash::put('error', 'The requested user account could not be found.');
        } catch (Throwable $exception) {
            $this->logFailure($operation . ' user', $exception);
            Flash::put('error', 'Unable to update the user account status. Try again.');
        }

        return Response::redirect($redirectUrl);
    }

    /** @return array<string, mixed>|Response */
    private function requireAdministrator(): array|Response
    {
        $user = $this->adminMiddleware->currentUser()
            ?? ($this->auth ?? $this->adminMiddleware->auth())->user();

        if (!is_array($user)) {
            return Response::redirect('/login');
        }

        if (($user['role'] ?? null) !== User::ROLE_ADMINISTRATOR) {
            return Response::html('Forbidden.', 403);
        }

        return $user;
    }

    private function routeUserId(Request $request): int|string|null
    {
        $raw = $request->route('user');
        if (!is_string($raw)) {
            return null;
        }

        $normalized = UnsignedBigIntId::normalize($raw);

        return $normalized === null ? null : UnsignedBigIntId::toPhpValue($normalized);
    }

    private function redirectDestination(Request $request): string
    {
        $cleanFilters = $this->userManagement->sanitizeFilters([
            'search' => $request->input('filter_q'),
            'status' => $request->input('filter_status'),
        ]);
        $cleanPage = $this->userManagement->sanitizePage($request->input('filter_page', 1));

        $query = [];
        if ($cleanFilters['search'] !== '') {
            $query['q'] = $cleanFilters['search'];
        }
        if ($cleanFilters['status'] !== '') {
            $query['status'] = $cleanFilters['status'];
        }
        if ($cleanPage > 1) {
            $query['page'] = $cleanPage;
        }

        return $query === []
            ? '/admin/users'
            : '/admin/users?' . http_build_query($query);
    }

    private function resolveClientIp(): ?string
    {
        $rawIp = $_SERVER['REMOTE_ADDR'] ?? null;
        if (!is_string($rawIp)) {
            return null;
        }

        $filtered = filter_var($rawIp, FILTER_VALIDATE_IP);

        return is_string($filtered) ? $filtered : null;
    }

    private function adminPage(
        string $view,
        array $data,
        string $title,
        array $actor,
        int $statusCode = 200
    ): Response {
        $preferences = UserPreferencesService::defaults();
        if ($this->preferences !== null) {
            try {
                $preferences = $this->preferences->forUser($actor['id']);
            } catch (PDOException | UnexpectedValueException $exception) {
                $this->logFailure('load preferences', $exception);
            }
        }

        $csrfToken = Csrf::token();
        $data += [
            'csrfToken' => $csrfToken,
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
            'preferences' => $preferences,
        ];

        $content = $this->render($view, $data);
        $html = $this->render('layouts/app', [
            'pageTitle' => $title . ' | LifeDesk',
            'content' => $content,
            'user' => $actor,
            'csrfToken' => $csrfToken,
            'themePreference' => $preferences['theme'] ?? 'system',
            'currentPage' => 'User Management',
        ]);

        return Response::html($html, $statusCode);
    }

    private function render(string $view, array $data): string
    {
        $path = BASE_PATH . '/resources/views/' . $view . '.php';
        extract($data, EXTR_SKIP);
        ob_start();

        try {
            require $path;

            return (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }
    }

    private function logFailure(string $operation, Throwable $exception): void
    {
        error_log(sprintf(
            '[LifeDesk] Admin User Management %s failed (%s, code %s).',
            $operation,
            get_class($exception),
            (string) $exception->getCode()
        ));
    }
}
