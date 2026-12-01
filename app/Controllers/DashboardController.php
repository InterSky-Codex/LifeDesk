<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Services\AuthService;
use App\Services\DashboardService;
use App\Services\UserPreferencesService;
use PDOException;
use RuntimeException;
use UnexpectedValueException;

class DashboardController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly DashboardService $dashboard,
        private readonly UserPreferencesService $preferences
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->user();
        $preferences = $this->preferencesForUser($user);
        if ($preferences instanceof Response) {
            return $preferences;
        }

        if ($preferences['landing_page'] === 'tasks') {
            return Response::redirect('/tasks');
        }

        return $this->dashboardResponse($user, $preferences);
    }

    public function show(Request $request): Response
    {
        $user = $this->user();
        $preferences = $this->preferencesForUser($user);
        if ($preferences instanceof Response) {
            return $preferences;
        }

        return $this->dashboardResponse($user, $preferences);
    }

    private function dashboardResponse(array $user, array $preferences): Response
    {
        $layoutUser = [
            'name' => $user['name'],
            'role' => $user['role'],
        ];
        $statusCode = 200;

        try {
            $dashboard = $this->dashboard->forUser($user);
            $dashboard['preferences'] = $preferences;
            $content = $this->render('dashboard/index', $dashboard);
        } catch (PDOException $exception) {
            error_log(sprintf('[LifeDesk] Dashboard query failed (%s).', get_class($exception)));
            $content = $this->render('dashboard/error', []);
            $statusCode = 500;
        }

        return Response::html($this->render('layouts/app', [
            'pageTitle' => 'Dashboard | LifeDesk',
            'content' => $content,
            'user' => $layoutUser,
            'csrfToken' => Csrf::token(),
            'themePreference' => $preferences['theme'],
            'currentPage' => 'Dashboard',
        ]), $statusCode);
    }

    private function user(): array
    {
        return $this->auth->user() ?? throw new RuntimeException('Authenticated dashboard route has no user.');
    }

    private function preferencesForUser(array $user): array | Response
    {
        try {
            return $this->preferences->forUser($user['id']);
        } catch (PDOException | UnexpectedValueException $exception) {
            error_log(sprintf(
                '[LifeDesk] Unable to load dashboard preferences (%s, code %s).',
                get_class($exception),
                (string) $exception->getCode()
            ));

            return Response::html('Workspace preferences could not be loaded. Try again later.', 500);
        }
    }

    private function render(string $view, array $data): string
    {
        $path = BASE_PATH . '/resources/views/' . $view . '.php';
        extract($data, EXTR_SKIP);
        ob_start();
        require $path;

        return (string) ob_get_clean();
    }
}
