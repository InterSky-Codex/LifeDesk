<?php

declare(strict_types=1);

use App\Models\Note;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectNoteModel(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectInvalidNoteModel(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException) {
        return;
    }

    throw new RuntimeException($message);
}

final class RecordingNoteDatabase extends PDO
{
    /** @var list<array{query: string, parameters: array}> */
    public array $executions = [];
    public mixed $singleResult = false;
    /** @var list<array> */
    public array $multipleResults = [];
    public int $countResult = 0;
    public int $affectedRows = 1;

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new RecordingNoteStatement($this, $query);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return '45';
    }

    public function executeFake(string $query, array $parameters): mixed
    {
        $this->executions[] = ['query' => $query, 'parameters' => $parameters];
        if (str_starts_with(ltrim($query), 'SELECT COUNT(*)')) {
            return $this->countResult;
        }
        if (str_starts_with(ltrim($query), 'SELECT') && str_contains($query, 'WHERE id = :id')) {
            return $this->singleResult;
        }
        if (str_starts_with(ltrim($query), 'SELECT')) {
            return array_shift($this->multipleResults) ?? [];
        }

        return true;
    }
}

final class RecordingNoteStatement extends PDOStatement
{
    private mixed $result = null;
    /** @var array<string, mixed> */
    private array $bindings = [];

    public function __construct(
        private readonly RecordingNoteDatabase $database,
        private readonly string $query
    ) {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->bindings[':' . ltrim((string) $param, ':')] = $value;

        return true;
    }

    public function execute(?array $params = null): bool
    {
        if ($params !== null) {
            $this->bindings = [];
            foreach ($params as $param => $value) {
                $this->bindings[':' . ltrim((string) $param, ':')] = $value;
            }
        }

        $normalizedBindings = [];
        foreach ($this->bindings as $param => $value) {
            $normalizedBindings[ltrim($param, ':')] = $value;
        }
        $this->result = $this->database->executeFake($this->query, $normalizedBindings);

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

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->result;
    }

    public function rowCount(): int
    {
        return $this->database->affectedRows;
    }
}

$database = new RecordingNoteDatabase();
$model = new Note($database);
$noteData = ['title' => 'First', 'body' => 'Body', 'category' => 'Work', 'user_id' => 999];
expectNoteModel($model->createForUser(7, $noteData) === 45, 'Create did not return the inserted ID.');
$insert = $database->executions[0];
expectNoteModel(
    str_contains($insert['query'], 'INSERT INTO notes (user_id, title, body, category)')
        && $insert['parameters']['user_id'] === 7
        && $insert['parameters']['title'] === 'First'
        && $insert['parameters']['body'] === 'Body'
        && count($insert['parameters']) === 4,
    'Create did not use only the authenticated owner and approved fields.'
);

$note = ['id' => 45, 'user_id' => 7, 'title' => 'First', 'body' => 'Body', 'category' => 'Work', 'is_pinned' => 0];
$database->singleResult = $note;
expectNoteModel($model->findForUser(45, 7) === $note, 'Owner-scoped lookup did not return the note.');
$lookup = $database->executions[1];
expectNoteModel(
    str_contains($lookup['query'], 'WHERE id = :id AND user_id = :user_id')
        && $lookup['parameters'] === ['id' => 45, 'user_id' => 7],
    'Detail lookup did not bind both note and owner IDs.'
);

$database->multipleResults = [[$note]];
$listed = $model->listForUser(7, [
    'search' => '100%_\\term',
    'category' => 'Work',
    'sort' => 'created_at',
    'direction' => 'asc',
    'page_size' => 10,
    'offset' => 20,
]);
expectNoteModel(count($listed) === 1, 'List query did not return the configured fake result.');
$list = $database->executions[2];
expectNoteModel(
    str_contains($list['query'], 'WHERE user_id = :user_id')
        && str_contains($list['query'], 'category = :category')
        && str_contains($list['query'], 'title LIKE :title_search')
        && str_contains($list['query'], 'body LIKE :body_search')
        && str_contains($list['query'], 'ORDER BY created_at ASC, id DESC')
        && $list['parameters']['user_id'] === 7
        && $list['parameters']['category'] === 'Work'
        && $list['parameters']['title_search'] === '%100\\%\\_\\\\term%'
        && $list['parameters']['body_search'] === $list['parameters']['title_search']
        && $list['parameters']['limit'] === 10
        && $list['parameters']['offset'] === 20,
    'List query lost owner scoping, escaped search binding, allowlisted ordering, or integer pagination.'
);

$database->countResult = 4;
expectNoteModel($model->countForUser(7, ['search' => 'needle', 'category' => 'Work']) === 4, 'Count query returned the wrong count.');
$count = $database->executions[3];
expectNoteModel(
    str_contains($count['query'], 'WHERE user_id = :user_id')
        && str_contains($count['query'], 'category = :category')
        && str_contains($count['query'], 'body LIKE :body_search')
        && $count['parameters']['user_id'] === 7,
    'Count query was not owner-scoped or did not use bound filters.'
);

$beforeInvalidSort = count($database->executions);
expectInvalidNoteModel(
    static fn () => $model->listForUser(7, [
        'sort' => 'created_at; DROP TABLE notes',
        'direction' => 'desc',
        'page_size' => 10,
        'offset' => 0,
    ]),
    'Model accepted a raw SQL sort expression.'
);
expectNoteModel(count($database->executions) === $beforeInvalidSort, 'Invalid sort reached PDO.');

$model->updateForUser(45, 7, ['title' => 'Changed', 'body' => 'New body', 'category' => null]);
$update = $database->executions[4];
expectNoteModel(
    str_contains($update['query'], 'WHERE id = :id AND user_id = :user_id')
        && $update['parameters']['id'] === 45
        && $update['parameters']['user_id'] === 7
        && !str_contains($update['query'], 'user_id = :submitted_user_id'),
    'Update query did not enforce owner scoping.'
);

expectNoteModel($model->deleteForUser(45, 7), 'Owner-scoped delete did not report an affected row.');
$delete = $database->executions[5];
expectNoteModel(
    str_contains($delete['query'], 'WHERE id = :id AND user_id = :user_id')
        && $delete['parameters'] === ['id' => 45, 'user_id' => 7],
    'Delete query did not bind both note and owner IDs.'
);

expectNoteModel($model->setPinnedForUser(45, 7, true), 'Owner-scoped pin update failed.');
$pin = $database->executions[6];
expectNoteModel(
    str_contains($pin['query'], 'UPDATE notes')
        && str_contains($pin['query'], 'SET is_pinned = :is_pinned')
        && str_contains($pin['query'], 'WHERE id = :id AND user_id = :user_id')
        && $pin['parameters'] === ['is_pinned' => 1, 'id' => 45, 'user_id' => 7],
    'Pin query did not bind the target state and both ownership identifiers.'
);

$database->singleResult = false;
$database->affectedRows = 0;
expectNoteModel(!$model->setPinnedForUser(45, 7, false), 'Pin operation reported success for a missing note.');
$notFoundPin = $database->executions[7];
$fallbackLookup = $database->executions[8];
expectNoteModel(
    str_contains($notFoundPin['query'], 'WHERE id = :id AND user_id = :user_id')
        && str_contains($fallbackLookup['query'], 'WHERE id = :id AND user_id = :user_id'),
    'No-op pin fallback did not verify ownership.'
);

expectInvalidNoteModel(static fn () => $model->findForUser(1, 0), 'Model accepted a nonpositive owner ID.');

fwrite(STDOUT, "Notes model tests passed with a PDO double.\n");
