<?php

declare(strict_types=1);

use App\Controllers\DashboardController;
use App\Controllers\SettingsController;
use App\Core\Request;
use App\Models\User;
use App\Models\UserPreferences;
use App\Services\AuthService;
use App\Services\DashboardService;
use App\Services\TaskService;
use App\Services\UserPreferencesService;

require dirname(__DIR__) . '/vendor/autoload.php';

define('BASE_PATH', dirname(__DIR__));

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function expectPreferencesController(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class PreferencesControllerAuth extends AuthService
{
    public function __construct()
    {
    }

    public function user(): ?array
    {
        return [
            'id' => 41,
            'name' => 'Workspace User',
            'email' => 'workspace@example.test',
            'role' => 'regular_user',
            'status' => 'active',
        ];
    }
}

final class PreferencesControllerUser extends User
{
    public function __construct()
    {
    }
}

final class PreferencesControllerModel extends UserPreferences
{
    public array $records = [];
    public array $saved = [];
    public array $themeUpdates = [];
    public ?PDOException $saveFailure = null;

    public function __construct()
    {
    }

    public function findForUser(int|string $userId): ?array
    {
        return $this->records[$userId] ?? null;
    }

    public function saveForUser(int|string $userId, array $preferences): void
    {
        if ($this->saveFailure !== null) {
            throw $this->saveFailure;
        }
        $this->saved[] = ['userId' => $userId, 'preferences' => $preferences];
        $this->records[$userId] = $preferences;
    }

    public function setThemeForUser(int|string $userId, string $theme, array $defaults): void
    {
        $this->themeUpdates[] = ['userId' => $userId, 'theme' => $theme];
        $this->records[$userId] = isset($this->records[$userId])
            ? [...$this->records[$userId], 'theme' => $theme]
            : [...$defaults, 'theme' => $theme];
    }
}

final class PreferencesDashboard extends DashboardService
{
    public int $calls = 0;

    public function __construct()
    {
    }

    public function forUser(array $user): array
    {
        $this->calls++;

        return [
            'user' => ['name' => $user['name'], 'role' => $user['role']],
            'taskSummary' => [
                'total' => 0,
                'todo' => 0,
                'in_progress' => 0,
                'completed' => 0,
                'overdue' => 0,
                'completion_rate' => 0.0,
            ],
            'upcomingTasks' => [],
            'recentTasks' => [],
            'urgentTasks' => [],
        ];
    }
}

$auth = new PreferencesControllerAuth();
$model = new PreferencesControllerModel();
$service = new UserPreferencesService($model);
$settings = new SettingsController($auth, new PreferencesControllerUser(), $service);
$defaults = UserPreferencesService::defaults();

$_SESSION = [];
$page = $settings->show(new Request('GET', '/settings'));
expectPreferencesController($page->statusCode() === 200, 'Settings did not render.');
expectPreferencesController(str_contains($page->content(), 'name="theme"'), 'Theme setting was not rendered.');
expectPreferencesController(str_contains($page->content(), 'value="dmy" selected'), 'The approved date-format default was not selected.');
expectPreferencesController(str_contains($page->content(), 'value="24h" selected'), 'The approved time-format default was not selected.');
expectPreferencesController(!str_contains($page->content(), 'name="user_id"'), 'The preference form exposed an ownership field.');
expectPreferencesController($model->records === [], 'Loading defaults created a preference row.');

$_SESSION = ['csrf_token' => 'expected-token'];
$_POST = ['_token' => 'wrong-token', 'theme' => 'dark'];
$invalidCsrf = $settings->updatePreferences(new Request('POST', '/settings/preferences'));
expectPreferencesController($invalidCsrf->statusCode() === 419, 'Invalid CSRF was accepted for preference save.');
expectPreferencesController($model->saved === [], 'Invalid CSRF reached preference persistence.');

$_SESSION = ['csrf_token' => 'valid-token'];
$_POST = [
    '_token' => 'valid-token',
    'theme' => 'dark',
    'timezone' => 'Europe/Paris',
    'date_format' => 'iso',
    'time_format' => '12h',
    'landing_page' => 'tasks',
    'user_id' => '999',
];
$saved = $settings->updatePreferences(new Request('POST', '/settings/preferences'));
expectPreferencesController($saved->statusCode() === 302 && $saved->header('Location') === '/settings', 'Valid preferences did not redirect to Settings.');
expectPreferencesController($model->saved === [[
    'userId' => 41,
    'preferences' => [
        'theme' => 'dark',
        'timezone' => 'Europe/Paris',
        'date_format' => 'iso',
        'time_format' => '12h',
        'landing_page' => 'tasks',
    ],
]], 'Preference save trusted the submitted user_id or accepted extra fields.');
$savedPage = $settings->show(new Request('GET', '/settings'));
expectPreferencesController(str_contains($savedPage->content(), 'Preferences saved.'), 'Successful preference feedback was missing.');
expectPreferencesController(str_contains($savedPage->content(), 'value="Europe/Paris" selected'), 'The saved timezone was not selected.');

$_SESSION = ['csrf_token' => 'valid-token'];
$_POST = [
    '_token' => 'valid-token',
    'theme' => 'sepia',
    'timezone' => 'Asia/Jakarta',
    'date_format' => 'dmy',
    'time_format' => '24h',
    'landing_page' => 'dashboard',
];
$invalidPreferences = $settings->updatePreferences(new Request('POST', '/settings/preferences'));
expectPreferencesController($invalidPreferences->statusCode() === 302, 'Invalid preference values were not rejected safely.');
expectPreferencesController(count($model->saved) === 1, 'Invalid preference values reached persistence.');
$invalidPage = $settings->show(new Request('GET', '/settings'));
expectPreferencesController(str_contains($invalidPage->content(), 'Choose valid values for all preferences.'), 'Invalid preference feedback was missing.');

$_SESSION = ['csrf_token' => 'valid-token'];
$_POST = ['_token' => 'valid-token', 'theme' => 'light'];
$themeResponse = $settings->updateTheme(new Request('POST', '/settings/preferences/theme'));
expectPreferencesController($themeResponse->statusCode() === 200, 'Theme toggle did not return success.');
expectPreferencesController(json_decode($themeResponse->content(), true) === ['theme' => 'light'], 'Theme endpoint returned an unexpected response.');
expectPreferencesController($model->themeUpdates === [['userId' => 41, 'theme' => 'light']], 'Theme toggle did not use the authenticated user ID.');

$model->saveFailure = new PDOException('sensitive database detail');
$_SESSION = ['csrf_token' => 'valid-token'];
$_POST = [
    '_token' => 'valid-token',
    'theme' => 'dark',
    'timezone' => 'Asia/Jakarta',
    'date_format' => 'dmy',
    'time_format' => '24h',
    'landing_page' => 'dashboard',
];
$failedSave = $settings->updatePreferences(new Request('POST', '/settings/preferences'));
expectPreferencesController($failedSave->statusCode() === 302, 'Database failure did not redirect safely.');
$failedPage = $settings->show(new Request('GET', '/settings'));
expectPreferencesController(str_contains($failedPage->content(), 'Preferences could not be saved.'), 'Database failure feedback was missing.');
expectPreferencesController(!str_contains($failedPage->content(), 'sensitive database detail'), 'Database details were exposed in the response.');

$dashboard = new PreferencesDashboard();
$dashboardController = new DashboardController($auth, $dashboard, $service);
$model->saveFailure = null;
unset($model->records[41]);
$defaultLanding = $dashboardController->index(new Request('GET', '/'));
expectPreferencesController($defaultLanding->statusCode() === 200, 'A user without saved preferences did not get the dashboard default.');
expectPreferencesController($dashboard->calls === 1, 'The dashboard default did not render the dashboard service.');

$model->records[41] = [...$defaults, 'landing_page' => 'tasks'];
$landing = $dashboardController->index(new Request('GET', '/'));
expectPreferencesController($landing->statusCode() === 302 && $landing->header('Location') === '/tasks', 'The tasks landing preference was not applied at /.');
expectPreferencesController($dashboard->calls === 1, 'The dashboard was rendered before the landing redirect.');
$directDashboard = $dashboardController->show(new Request('GET', '/dashboard'));
expectPreferencesController($directDashboard->statusCode() === 200, 'Direct dashboard access did not render the dashboard.');
expectPreferencesController($dashboard->calls === 2, 'Direct dashboard access did not use the existing dashboard service.');

fwrite(STDOUT, "Settings preferences controller tests passed with in-memory models.\n");
