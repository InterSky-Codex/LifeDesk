<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Services\AuthService;
use App\Services\UserPreferencesService;
use PDOException;
use RuntimeException;
use UnexpectedValueException;

final class WorkspaceController
{
    private const MODULES = [
        'calendar' => ['name' => 'Calendar', 'icon' => 'bi-calendar3'],
        'notes' => ['name' => 'Notes', 'icon' => 'bi-journal-text'],
        'finance' => ['name' => 'Finance', 'icon' => 'bi-wallet2'],
        'learning' => ['name' => 'Learning Hub', 'icon' => 'bi-youtube'],
    ];

    public function __construct(
        private readonly AuthService $auth,
        private readonly UserPreferencesService $preferences
    ) {
    }

    public function comingSoon(Request $request, string $module): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            throw new RuntimeException('Authenticated workspace route has no user.');
        }

        $moduleData = self::MODULES[$module] ?? null;
        if ($moduleData === null) {
            return Response::notFound();
        }

        try {
            $preferences = $this->preferences->forUser($user['id']);
        } catch (PDOException | UnexpectedValueException $exception) {
            error_log(sprintf(
                '[LifeDesk] Unable to load workspace preferences (%s, code %s).',
                get_class($exception),
                (string) $exception->getCode()
            ));

            return Response::html('Workspace preferences could not be loaded. Try again later.', 500);
        }

        $content = $this->render('workspace/coming-soon', ['module' => $moduleData]);

        return Response::html($this->render('layouts/app', [
            'pageTitle' => $moduleData['name'] . ' | LifeDesk',
            'content' => $content,
            'user' => ['name' => $user['name'], 'role' => $user['role']],
            'csrfToken' => Csrf::token(),
            'themePreference' => $preferences['theme'],
            'currentPage' => $moduleData['name'],
        ]));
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
