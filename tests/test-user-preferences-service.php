<?php

declare(strict_types=1);

use App\Models\UserPreferences;
use App\Services\UserPreferencesService;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectPreferences(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectInvalidPreference(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException) {
        return;
    }

    throw new RuntimeException($message);
}

final class InMemoryUserPreferences extends UserPreferences
{
    public array $records = [];
    public array $saved = [];

    public function __construct()
    {
    }

    public function findForUser(int|string $userId): ?array
    {
        return $this->records[$userId] ?? null;
    }

    public function saveForUser(int|string $userId, array $preferences): void
    {
        $this->saved[] = ['userId' => $userId, 'preferences' => $preferences];
        $this->records[$userId] = $preferences;
    }

    public function setThemeForUser(int|string $userId, string $theme, array $defaults): void
    {
        $this->records[$userId] = isset($this->records[$userId])
            ? [...$this->records[$userId], 'theme' => $theme]
            : [...$defaults, 'theme' => $theme];
    }
}

$model = new InMemoryUserPreferences();
$service = new UserPreferencesService($model);
$defaults = [
    'theme' => 'system',
    'timezone' => 'Asia/Jakarta',
    'date_format' => 'dmy',
    'time_format' => '24h',
    'landing_page' => 'dashboard',
];

expectPreferences($service->forUser(41) === $defaults, 'Missing preferences did not return the application defaults.');
expectPreferences($model->saved === [], 'Reading default preferences inserted a database record.');
expectPreferences(in_array('Asia/Jakarta', UserPreferencesService::timezones(), true), 'The configured default timezone is not in PHP timezone identifiers.');

$input = [
    ...$defaults,
    'theme' => 'dark',
    'timezone' => 'Europe/Paris',
    'date_format' => 'iso',
    'time_format' => '12h',
    'landing_page' => 'tasks',
    'user_id' => 999,
];
$saved = $service->saveForUser(41, $input);
expectPreferences($saved === [
    'theme' => 'dark',
    'timezone' => 'Europe/Paris',
    'date_format' => 'iso',
    'time_format' => '12h',
    'landing_page' => 'tasks',
], 'Valid settings were not normalized to the explicit preference shape.');
expectPreferences($model->saved[0]['userId'] === 41, 'The authenticated ID was not used for first-save persistence.');
expectPreferences(!array_key_exists('user_id', $model->saved[0]['preferences']), 'A submitted user_id was mass-assigned.');

$service->saveForUser(42, [...$defaults, 'landing_page' => 'tasks']);
expectPreferences($service->forUser(41)['landing_page'] === 'tasks', 'A later update was not returned for its owner.');
expectPreferences($service->forUser(42)['landing_page'] === 'tasks', 'A second user preference record was not isolated.');
expectPreferences($service->forUser(42)['timezone'] === 'Asia/Jakarta', 'Saving one preference did not retain the other default values.');

$service->setThemeForUser(41, 'light');
expectPreferences($service->forUser(41)['theme'] === 'light', 'The explicit theme update was not applied.');
expectPreferences($service->forUser(41)['landing_page'] === 'tasks', 'The theme update overwrote another saved preference.');
$service->setThemeForUser(43, 'dark');
expectPreferences($service->forUser(43) === [...$defaults, 'theme' => 'dark'], 'A theme-only first save did not use the other defaults.');

$invalidCases = [
    ['theme' => 'sepia'],
    ['date_format' => 'Y-m-d H:i:s'],
    ['time_format' => '24-hour'],
    ['timezone' => 'Mars/Olympus'],
    ['landing_page' => 'https://example.test'],
];
foreach ($invalidCases as $invalid) {
    expectInvalidPreference(
        static fn () => $service->saveForUser(41, [...$defaults, ...$invalid]),
        'An invalid preference value was accepted.'
    );
}
expectInvalidPreference(
    static fn () => $service->setThemeForUser(41, 'system'),
    'The quick theme endpoint accepted a non-explicit theme.'
);

$model->records[44] = [...$defaults, 'timezone' => 'Mars/Olympus'];
$invalidStoredValueThrown = false;
try {
    $service->forUser(44);
} catch (UnexpectedValueException) {
    $invalidStoredValueThrown = true;
}
expectPreferences($invalidStoredValueThrown, 'Invalid stored timezone data was silently replaced with defaults.');

fwrite(STDOUT, "User preferences service tests passed.\n");
