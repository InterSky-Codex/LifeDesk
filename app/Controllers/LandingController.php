<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;
use App\Services\UserPreferencesService;

final class LandingController
{
    public function __construct(
        private readonly ?AuthService $auth = null,
        private readonly ?UserPreferencesService $preferences = null
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->auth?->user();
        $isAuthenticated = $user !== null;
        $workspaceUrl = $isAuthenticated
            ? AuthController::resolveWorkspacePath($user, $this->preferences)
            : '/login';

        return Response::html($this->view('landing/index', [
            'isAuthenticated' => $isAuthenticated,
            'workspaceUrl' => $workspaceUrl,
        ]));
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
