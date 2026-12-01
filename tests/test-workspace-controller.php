<?php

declare(strict_types=1);

use App\Controllers\WorkspaceController;
use App\Core\Request;
use App\Services\AuthService;
use App\Models\UserPreferences;
use App\Services\UserPreferencesService;

require dirname(__DIR__) . '/vendor/autoload.php';

define('BASE_PATH', dirname(__DIR__));

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function expectWorkspace(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$auth = new class extends AuthService {
    public function __construct()
    {
    }

    public function user(): ?array
    {
        return ['id' => 3, 'name' => 'Workspace User', 'role' => 'user'];
    }
};

$_SESSION = [];
$preferences = new UserPreferencesService(new class extends UserPreferences {
    public function __construct()
    {
    }

    public function findForUser(int|string $userId): ?array
    {
        return null;
    }
});
$controller = new WorkspaceController($auth, $preferences);
$modules = [
    'calendar' => 'Calendar',
    'notes' => 'Notes',
    'finance' => 'Finance',
    'learning' => 'Learning Hub',
];

foreach ($modules as $slug => $name) {
    $response = $controller->comingSoon(new Request('GET', '/' . $slug), $slug);
    $content = $response->content();

    expectWorkspace($response->statusCode() === 200, $name . ' placeholder did not return HTTP 200.');
    expectWorkspace(str_contains($content, '<title>' . $name . ' | LifeDesk</title>'), $name . ' page title was incorrect.');
    expectWorkspace(str_contains($content, '<h1>' . $name . '</h1>'), $name . ' heading was missing.');
    expectWorkspace(str_contains($content, 'Coming Soon'), $name . ' did not disclose its placeholder status.');
    expectWorkspace(str_contains($content, 'aria-current="page"'), $name . ' navigation item was not marked as current.');
}

$invalid = $controller->comingSoon(new Request('GET', '/unknown'), 'unknown');
expectWorkspace($invalid->statusCode() === 404, 'Unknown workspace module did not return HTTP 404.');
$settings = $controller->comingSoon(new Request('GET', '/settings'), 'settings');
expectWorkspace($settings->statusCode() === 404, 'Settings remained available through the Coming Soon controller.');

fwrite(STDOUT, "Workspace controller tests passed.\n");
