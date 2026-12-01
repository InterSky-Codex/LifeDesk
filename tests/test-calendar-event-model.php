<?php

declare(strict_types=1);

use App\Models\CalendarEvent;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectCalendarModel(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class RecordingCalendarDatabase extends PDO
{
    /** @var list<array{query: string, parameters: array}> */
    public array $executions = [];
    public mixed $singleResult = false;
    /** @var list<array> */
    public array $multipleResults = [];
    public int $affectedRows = 1;

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new RecordingCalendarStatement($this, $query);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return '45';
    }

    public function executeFake(string $query, ?array $parameters): mixed
    {
        $parameters ??= [];
        $this->executions[] = ['query' => $query, 'parameters' => $parameters];

        if (str_starts_with(ltrim($query), 'SELECT')) {
            if (str_contains($query, 'window_start_utc') || str_contains($query, 'window_start_date')) {
                return array_shift($this->multipleResults) ?? [];
            }

            return $this->singleResult;
        }

        return true;
    }
}

final class RecordingCalendarStatement extends PDOStatement
{
    private mixed $result = null;

    public function __construct(
        private readonly RecordingCalendarDatabase $database,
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
        return $this->result;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return is_array($this->result) ? $this->result : [];
    }

    public function rowCount(): int
    {
        return $this->database->affectedRows;
    }
}

$database = new RecordingCalendarDatabase();
$model = new CalendarEvent($database);
$event = [
    'title' => 'Planning',
    'description' => null,
    'location' => null,
    'category' => 'Work',
    'is_all_day' => 0,
    'start_at_utc' => '2026-11-27 06:00:00',
    'end_at_utc' => '2026-11-27 07:00:00',
    'start_date' => null,
    'end_date_exclusive' => null,
    'created_at_utc' => '2026-11-27 00:00:00',
    'updated_at_utc' => '2026-11-27 00:00:00',
    'user_id' => 999,
];

expectCalendarModel($model->createForUser(7, $event) === 45, 'Create did not return the model ID.');
expectCalendarModel(
    $database->executions[0]['parameters']['user_id'] === 7
        && count($database->executions[0]['parameters']) === 12,
    'Create did not take ownership from its authenticated argument.'
);
expectCalendarModel(!str_contains($database->executions[0]['query'], ':submitted_user_id'), 'Create used an unapproved SQL parameter.');

$database->singleResult = ['id' => 45, 'user_id' => 7, 'title' => 'Planning'];
expectCalendarModel($model->findForUser(45, 7) === $database->singleResult, 'Owner-scoped lookup did not return the row.');
$lookup = $database->executions[1];
expectCalendarModel(
    str_contains($lookup['query'], 'WHERE id = :id AND user_id = :user_id')
        && $lookup['parameters'] === ['id' => 45, 'user_id' => 7],
    'Lookup did not bind both event ID and owner ID.'
);

$update = [
    'title' => 'Updated',
    'description' => null,
    'location' => null,
    'category' => 'Work',
    'is_all_day' => 0,
    'start_at_utc' => '2026-11-27 06:00:00',
    'end_at_utc' => '2026-11-27 07:00:00',
    'start_date' => null,
    'end_date_exclusive' => null,
    'updated_at_utc' => '2026-11-27 01:00:00',
    'created_at_utc' => '1999-01-01 00:00:00',
];
$model->updateForUser(45, 7, $update);
$updateExecution = $database->executions[2];
expectCalendarModel(
    str_contains($updateExecution['query'], 'WHERE id = :id AND user_id = :user_id')
        && $updateExecution['parameters']['id'] === 45
        && $updateExecution['parameters']['user_id'] === 7
        && !str_contains($updateExecution['query'], 'created_at_utc ='),
    'Update did not remain owner-scoped or changed the creation timestamp.'
);

expectCalendarModel($model->deleteForUser(45, 7), 'Owner-scoped delete did not report an affected row.');
$deleteExecution = $database->executions[3];
expectCalendarModel(
    str_contains($deleteExecution['query'], 'WHERE id = :id AND user_id = :user_id')
        && $deleteExecution['parameters'] === ['id' => 45, 'user_id' => 7],
    'Delete did not bind both event ID and owner ID.'
);

$database->multipleResults = [[], []];
$model->overlappingRangeForUser(
    7,
    '2026-11-26 17:00:00',
    '2026-11-28 17:00:00',
    '2026-11-27',
    '2026-11-29',
    'Work'
);
$timedRange = $database->executions[4];
$allDayRange = $database->executions[5];
expectCalendarModel(
    str_contains($timedRange['query'], 'start_at_utc < :window_end_utc')
        && str_contains($timedRange['query'], 'end_at_utc > :window_start_utc')
        && $timedRange['parameters']['user_id'] === 7
        && $timedRange['parameters']['category'] === 'Work',
    'Timed overlap query did not use its range, category, and owner bindings.'
);
expectCalendarModel(
    str_contains($allDayRange['query'], 'start_date < :window_end_date')
        && str_contains($allDayRange['query'], 'end_date_exclusive > :window_start_date')
        && $allDayRange['parameters']['user_id'] === 7
        && $allDayRange['parameters']['category'] === 'Work',
    'All-day overlap query did not use its date range, category, and owner bindings.'
);

fwrite(STDOUT, "Calendar event model tests passed with a PDO double.\n");
