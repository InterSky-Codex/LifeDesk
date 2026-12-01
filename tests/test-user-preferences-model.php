<?php

declare(strict_types=1);

use App\Models\UserPreferences;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectPreferencesModel(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class FakeUserPreferencesDatabase extends PDO
{
    public array $records = [];
    public array $executions = [];

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new FakeUserPreferencesStatement($this, $query);
    }

    public function executeFake(string $query, ?array $parameters): mixed
    {
        $parameters ??= [];
        $this->executions[] = ['query' => $query, 'parameters' => $parameters];

        if (str_starts_with(ltrim($query), 'SELECT theme')) {
            return $this->records[$parameters['user_id']] ?? false;
        }

        if (!str_starts_with(ltrim($query), 'INSERT INTO user_preferences')) {
            throw new UnexpectedValueException('Unexpected SQL passed to fake PDO.');
        }

        $userId = $parameters['user_id'];
        if (str_contains($query, 'ON DUPLICATE KEY UPDATE theme = :update_theme')
            && !str_contains($query, 'update_timezone')) {
            if (isset($this->records[$userId])) {
                $this->records[$userId]['theme'] = $parameters['update_theme'];
            } else {
                $this->records[$userId] = [
                    'theme' => $parameters['theme'],
                    'timezone' => $parameters['timezone'],
                    'date_format' => $parameters['date_format'],
                    'time_format' => $parameters['time_format'],
                    'landing_page' => $parameters['landing_page'],
                ];
            }

            return true;
        }

        $this->records[$userId] = [
            'theme' => $parameters['update_theme'],
            'timezone' => $parameters['update_timezone'],
            'date_format' => $parameters['update_date_format'],
            'time_format' => $parameters['update_time_format'],
            'landing_page' => $parameters['update_landing_page'],
        ];

        return true;
    }
}

final class FakeUserPreferencesStatement extends PDOStatement
{
    private mixed $result = null;
    private bool $fetched = false;

    public function __construct(
        private readonly FakeUserPreferencesDatabase $database,
        private readonly string $query
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $this->result = $this->database->executeFake($this->query, $params);

        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if ($this->fetched) {
            return false;
        }

        $this->fetched = true;

        return $this->result;
    }
}

$database = new FakeUserPreferencesDatabase();
$model = new UserPreferences($database);
$defaults = [
    'theme' => 'system',
    'timezone' => 'Asia/Jakarta',
    'date_format' => 'dmy',
    'time_format' => '24h',
    'landing_page' => 'dashboard',
];

expectPreferencesModel($model->findForUser(7) === null, 'A missing row was not returned as null.');
$model->saveForUser(7, $defaults);
expectPreferencesModel($model->findForUser(7) === $defaults, 'The first preference save did not insert the record.');
expectPreferencesModel($model->findForUser(8) === null, 'A user could read another user’s preferences.');

$updated = [...$defaults, 'theme' => 'dark', 'landing_page' => 'tasks'];
$model->saveForUser(7, $updated);
expectPreferencesModel($model->findForUser(7) === $updated, 'A second preference save did not update the existing row.');

$model->setThemeForUser(7, 'light', $defaults);
expectPreferencesModel($model->findForUser(7) === [...$updated, 'theme' => 'light'], 'A theme-only update changed unrelated settings.');
$model->setThemeForUser(9, 'dark', $defaults);
expectPreferencesModel($model->findForUser(9) === [...$defaults, 'theme' => 'dark'], 'A theme-only first save did not insert defaults.');

expectPreferencesModel(
    str_contains($database->executions[0]['query'], 'WHERE user_id = :user_id')
        && $database->executions[0]['parameters'] === ['user_id' => 7],
    'Preference lookup was not scoped through a prepared user ID.'
);
expectPreferencesModel(
    str_contains($database->executions[1]['query'], 'ON DUPLICATE KEY UPDATE')
        && $database->executions[1]['parameters']['user_id'] === 7,
    'Preference persistence did not use the scoped upsert.'
);

$invalidIdThrown = false;
try {
    $model->findForUser(0);
} catch (InvalidArgumentException) {
    $invalidIdThrown = true;
}
expectPreferencesModel($invalidIdThrown, 'An invalid user ID was accepted.');

fwrite(STDOUT, "User preferences model tests passed with a PDO fake.\n");
