<?php

declare(strict_types=1);

use App\Models\Document;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectDocumentModel(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectInvalidDocumentModel(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException) {
        return;
    }

    throw new RuntimeException($message);
}

final class RecordingDocumentDatabase extends PDO
{
    /** @var list<array{query: string, parameters: array, types: array}> */
    public array $executions = [];
    public mixed $singleResult = false;
    public mixed $scalarResult = 0;
    /** @var list<array> */
    public array $multipleResults = [];
    public int $affectedRows = 1;
    public string $insertId = '18446744073709551615';

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new RecordingDocumentStatement($this, $query);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return $this->insertId;
    }

    public function executeFake(string $query, array $parameters, array $types): mixed
    {
        $this->executions[] = ['query' => $query, 'parameters' => $parameters, 'types' => $types];
        if (str_starts_with(ltrim($query), 'SELECT') && str_contains($query, 'COUNT(*)')) {
            return $this->scalarResult;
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

final class RecordingDocumentStatement extends PDOStatement
{
    private mixed $result = null;
    /** @var array<string, mixed> */
    private array $bindings = [];
    /** @var array<string, int> */
    private array $types = [];

    public function __construct(
        private readonly RecordingDocumentDatabase $database,
        private readonly string $query
    ) {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $name = ':' . ltrim((string) $param, ':');
        $this->bindings[$name] = $value;
        $this->types[$name] = $type;

        return true;
    }

    public function execute(?array $params = null): bool
    {
        if ($params !== null) {
            $this->bindings = [];
            $this->types = [];
            foreach ($params as $param => $value) {
                $name = ':' . ltrim((string) $param, ':');
                $this->bindings[$name] = $value;
                $this->types[$name] = is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR;
            }
        }

        $normalizedBindings = [];
        $normalizedTypes = [];
        foreach ($this->bindings as $param => $value) {
            $name = ltrim($param, ':');
            $normalizedBindings[$name] = $value;
            $normalizedTypes[$name] = $this->types[$param];
        }
        $this->result = $this->database->executeFake($this->query, $normalizedBindings, $normalizedTypes);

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

$database = new RecordingDocumentDatabase();
$model = new Document($database);
$ownerId = '18446744073709551615';
$documentId = $model->createForUser($ownerId, [
    'title' => 'Private reference',
    'content' => 'Body',
    'category' => null,
    'user_id' => '1',
]);
expectDocumentModel($documentId === $ownerId, 'Model truncated an unsigned BIGINT document ID.');
$insert = $database->executions[0];
expectDocumentModel(
    str_contains($insert['query'], 'INSERT INTO documents (user_id, title, content, category)')
        && $insert['parameters']['user_id'] === $ownerId
        && $insert['types']['user_id'] === PDO::PARAM_STR
        && $insert['parameters']['title'] === 'Private reference'
        && $insert['parameters']['content'] === 'Body'
        && count($insert['parameters']) === 4,
    'Insert did not use prepared values or the trusted owner ID.'
);

$document = [
    'id' => $ownerId,
    'user_id' => $ownerId,
    'title' => 'Private reference',
    'content' => 'Body',
    'category' => null,
    'is_pinned' => 0,
];
$database->singleResult = $document;
expectDocumentModel(
    $model->findForUser($ownerId, $ownerId) === $document,
    'Owner-scoped lookup did not preserve full unsigned BIGINT IDs.'
);
$lookup = $database->executions[1];
expectDocumentModel(
    str_contains($lookup['query'], 'WHERE id = :id AND user_id = :user_id')
        && $lookup['parameters'] === ['id' => $ownerId, 'user_id' => $ownerId]
        && $lookup['types']['id'] === PDO::PARAM_STR
        && $lookup['types']['user_id'] === PDO::PARAM_STR,
    'Detail lookup did not bind the document and owner IDs as strings.'
);

$database->multipleResults = [[$document]];
expectDocumentModel(
    count($model->listForUser($ownerId, [
        'search' => null,
        'category' => null,
        'uncategorized' => false,
        'page' => 1,
        'offset' => 0,
    ])) === 1,
    'Owner list did not return its fake row.'
);
$list = $database->executions[2];
expectDocumentModel(
    str_contains($list['query'], 'WHERE user_id = :user_id')
        && str_contains($list['query'], 'ORDER BY is_pinned DESC, updated_at DESC, id DESC')
        && str_contains($list['query'], 'LIMIT :limit OFFSET :offset')
        && !str_contains($list['query'], 'content'),
    'List query was not owner-scoped, bounded, or ordered pinned-first.'
);

$model->updateForUser($ownerId, $ownerId, ['title' => 'Updated', 'content' => 'Changed', 'category' => 'Work']);
$update = $database->executions[3];
expectDocumentModel(
    str_contains($update['query'], 'WHERE id = :id AND user_id = :user_id')
        && $update['parameters']['id'] === $ownerId
        && $update['parameters']['user_id'] === $ownerId,
    'Update query did not constrain both document ID and owner ID.'
);

expectDocumentModel($model->deleteForUser($ownerId, $ownerId), 'Owner-scoped delete did not report its affected row.');
$delete = $database->executions[4];
expectDocumentModel(
    str_contains($delete['query'], 'DELETE FROM documents WHERE id = :id AND user_id = :user_id')
        && $delete['parameters'] === ['id' => $ownerId, 'user_id' => $ownerId],
    'Delete query did not bind both document and owner IDs.'
);

$database->scalarResult = 2;
expectDocumentModel(
    $model->countForUser($ownerId, ['category' => 'Work', 'search' => '100%_\\']) === 2,
    'Filtered count did not return its scalar result.'
);
$count = $database->executions[array_key_last($database->executions)];
expectDocumentModel(
    str_contains($count['query'], 'WHERE user_id = :user_id AND category = :category')
        && str_contains($count['query'], 'title LIKE :title_search')
        && str_contains($count['query'], 'content LIKE :content_search')
        && $count['parameters']['user_id'] === $ownerId
        && $count['types']['user_id'] === PDO::PARAM_STR
        && $count['parameters']['category'] === 'Work'
        && $count['parameters']['title_search'] === '%100\\%\\_\\\\%',
    'Search or category filters were not owner-scoped and bound as literal LIKE values.'
);

$database->multipleResults = [[
    ['category' => 'Work'],
    ['category' => null],
    ['category' => ''],
]];
$categoryOptions = $model->categoriesForUser($ownerId);
$categories = $database->executions[array_key_last($database->executions)];
expectDocumentModel(
    $categoryOptions === ['categories' => ['Work'], 'has_uncategorized' => true]
        && str_contains($categories['query'], 'WHERE user_id = :user_id')
        && str_contains($categories['query'], 'GROUP BY category')
        && $categories['parameters']['user_id'] === $ownerId,
    'Category options were not limited to the authenticated owner or normalized for empty categories.'
);

$database->affectedRows = 1;
expectDocumentModel(
    $model->setPinnedForUser($ownerId, $ownerId, true),
    'Owner-scoped pin update did not report success.'
);
$pin = $database->executions[array_key_last($database->executions)];
expectDocumentModel(
    str_contains($pin['query'], 'SET is_pinned = :is_pinned')
        && str_contains($pin['query'], 'WHERE id = :id AND user_id = :user_id')
        && !str_contains($pin['query'], 'updated_at')
        && !str_contains($pin['query'], 'created_at')
        && !str_contains($pin['query'], 'content')
        && $pin['parameters'] === ['is_pinned' => 1, 'id' => $ownerId, 'user_id' => $ownerId]
        && $pin['types']['id'] === PDO::PARAM_STR
        && $pin['types']['user_id'] === PDO::PARAM_STR,
    'Pin update changed unrelated document fields or did not bind both owner-scoped IDs.'
);

$beforeInvalid = count($database->executions);
expectInvalidDocumentModel(
    static fn () => $model->findForUser('18446744073709551616', 1),
    'Model accepted a document ID above the unsigned BIGINT range.'
);
expectDocumentModel(count($database->executions) === $beforeInvalid, 'Invalid ID reached PDO.');

fwrite(STDOUT, "Document model tests passed with a PDO double.\n");
