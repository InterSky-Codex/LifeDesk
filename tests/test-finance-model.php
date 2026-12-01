<?php

declare(strict_types=1);

use App\Models\FinanceTransaction;
require dirname(__DIR__) . '/vendor/autoload.php';

function expectFinanceModel(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class RecordingFinanceDatabase extends PDO
{
    /** @var list<array{query: string, parameters: array}> */
    public array $executions = [];
    public mixed $singleResult = false;
    public array $multipleResults = [];
    public mixed $countResult = '0';
    public mixed $summaryResult = null;
    public int $affectedRows = 1;
    public string $insertId = '45';

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new RecordingFinanceStatement($this, $query);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return $this->insertId;
    }

    public function executeFake(string $query, array $parameters): mixed
    {
        $this->executions[] = ['query' => $query, 'parameters' => $parameters];
        if (str_starts_with(ltrim($query), 'SELECT COUNT(*)')) {
            return $this->countResult;
        }
        if (str_contains($query, 'AS income_total')) {
            return $this->summaryResult;
        }
        if (str_contains($query, 'GROUP BY category_code')) {
            return $this->multipleResults;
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

final class RecordingFinanceStatement extends PDOStatement
{
    private mixed $result = null;
    private array $bindings = [];

    public function __construct(
        private readonly RecordingFinanceDatabase $database,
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

$database = new RecordingFinanceDatabase();
$model = new FinanceTransaction($database);
$transaction = [
    'type' => 'income',
    'amount' => '99999999999999999.00',
    'currency_code' => 'IDR',
    'transaction_date' => '2026-11-27',
    'category_code' => 'salary',
    'description' => 'Salary',
    'user_id' => 999,
];
expectFinanceModel($model->createForUser(7, $transaction) === 45, 'Create did not return the database transaction ID.');
$insert = $database->executions[0];
expectFinanceModel(
    str_contains($insert['query'], 'INSERT INTO finance_transactions')
        && $insert['parameters']['user_id'] === 7
        && $insert['parameters']['amount'] === '99999999999999999.00'
        && count($insert['parameters']) === 7,
    'Create did not bind exact values and use only the authenticated owner.'
);

$record = ['id' => 45, ...$transaction, 'user_id' => 7];
$database->singleResult = $record;
expectFinanceModel($model->findActiveForUser(45, 7) === $record, 'Active owner lookup did not return its row.');
$lookup = $database->executions[1];
expectFinanceModel(
    str_contains($lookup['query'], 'WHERE id = :id AND user_id = :user_id AND deleted_at IS NULL')
        && $lookup['parameters'] === ['id' => '45', 'user_id' => 7],
    'Active detail lookup did not scope ID, owner, and deletion state.'
);

$options = [
    'search' => '100%_',
    'type' => 'expense',
    'category_code' => 'food',
    'month_start' => '2026-11-01',
    'next_month_start' => '2026-12-01',
    'date_from' => null,
    'date_to' => null,
    'page_size' => 20,
    'offset' => 20,
];
$database->multipleResults = [[$record]];
expectFinanceModel(count($model->listActiveForUser(7, $options)) === 1, 'Active list did not return its fake row.');
$activeList = $database->executions[2];
expectFinanceModel(
    str_contains($activeList['query'], 'user_id = :user_id')
        && str_contains($activeList['query'], 'deleted_at IS NULL')
        && str_contains($activeList['query'], 'LOCATE(:description_search, description) > 0')
        && str_contains($activeList['query'], 'ORDER BY transaction_date DESC, id DESC')
        && $activeList['parameters']['description_search'] === '100%_'
        && $activeList['parameters']['limit'] === 20
        && $activeList['parameters']['offset'] === 20,
    'Active list lost owner scoping, exact search binding, stable ordering, or bound pagination.'
);

$database->multipleResults = [[$record]];
$model->listDeletedForUser(7, $options);
$trashList = $database->executions[3];
expectFinanceModel(
    str_contains($trashList['query'], 'user_id = :user_id')
        && str_contains($trashList['query'], 'deleted_at IS NOT NULL'),
    'Trash list did not exclusively select this owner’s deleted rows.'
);

$database->countResult = '4';
expectFinanceModel($model->countActiveForUser(7, $options) === 4, 'Active count returned the wrong value.');
$activeCount = $database->executions[4];
expectFinanceModel(
    str_contains($activeCount['query'], 'user_id = :user_id')
        && str_contains($activeCount['query'], 'deleted_at IS NULL')
        && $activeCount['parameters']['user_id'] === 7,
    'Active count was not owner-scoped or included deleted records.'
);

$model->softDeleteForUser(45, 7);
$delete = $database->executions[5];
expectFinanceModel(
    str_contains($delete['query'], 'SET deleted_at = CURRENT_TIMESTAMP')
        && str_contains($delete['query'], 'WHERE id = :id AND user_id = :user_id AND deleted_at IS NULL')
        && $delete['parameters'] === ['id' => '45', 'user_id' => 7],
    'Soft delete did not preserve data and scope the active row by owner.'
);

$model->restoreForUser(45, 7);
$restore = $database->executions[6];
expectFinanceModel(
    str_contains($restore['query'], 'SET deleted_at = NULL')
        && str_contains($restore['query'], 'WHERE id = :id AND user_id = :user_id AND deleted_at IS NOT NULL')
        && $restore['parameters'] === ['id' => '45', 'user_id' => 7],
    'Restore did not scope a deleted row by owner.'
);

$database->summaryResult = [
    'income_total' => '9007199254740993.00',
    'expense_total' => '125.00',
    'net_flow' => '9007199254740868.00',
];
$summary = $model->monthlySummaryForUser(7, '2026-11-01', '2026-12-01');
$summaryQuery = $database->executions[7];
expectFinanceModel(
    $summary === [
        'income_total' => '9007199254740993.00',
        'expense_total' => '125.00',
        'net_flow' => '9007199254740868.00',
    ]
        && str_contains($summaryQuery['query'], 'user_id = :user_id')
        && str_contains($summaryQuery['query'], 'deleted_at IS NULL')
        && str_contains($summaryQuery['query'], 'transaction_date < :next_month_start')
        && $summaryQuery['parameters'] === [
            'user_id' => 7,
            'month_start' => '2026-11-01',
            'next_month_start' => '2026-12-01',
        ],
    'Monthly summary lost exact decimal values, owner scope, active filter, or half-open bounds.'
);

$database->multipleResults = [['category_code' => 'food', 'amount_total' => '12345678901234567.00']];
$categoryTotals = $model->monthlyExpenseByCategoryForUser(7, '2026-11-01', '2026-12-01');
$categoryQuery = $database->executions[8];
expectFinanceModel(
    $categoryTotals === [['category_code' => 'food', 'amount_total' => '12345678901234567.00']]
        && str_contains($categoryQuery['query'], 'user_id = :user_id')
        && str_contains($categoryQuery['query'], "`type` = 'expense'")
        && str_contains($categoryQuery['query'], 'deleted_at IS NULL'),
    'Monthly category aggregation did not retain exact amounts and owner/deleted filters.'
);

$model->updateActiveForUser(45, 7, [
    'type' => 'expense',
    'amount' => '125.00',
    'currency_code' => 'IDR',
    'transaction_date' => '2026-11-28',
    'category_code' => 'food',
    'description' => 'Lunch',
]);
$update = $database->executions[9];
expectFinanceModel(
    str_contains($update['query'], 'UPDATE finance_transactions')
        && str_contains($update['query'], 'WHERE id = :id AND user_id = :user_id AND deleted_at IS NULL')
        && $update['parameters']['id'] === '45'
        && $update['parameters']['user_id'] === 7,
    'Update query did not bind both identifiers or restrict updates to active rows.'
);

$database->insertId = '9223372036854775808';
$largeId = $model->createForUser(7, $transaction);
expectFinanceModel(
    $largeId === '9223372036854775808',
    'Create did not preserve an unsigned BIGINT above PHP_INT_MAX.'
);
$database->singleResult = ['id' => $largeId, ...$transaction, 'user_id' => 7];
$model->findActiveForUser($largeId, 7);
$lastExecution = $database->executions[count($database->executions) - 1];
expectFinanceModel(
    $lastExecution['parameters'] === ['id' => $largeId, 'user_id' => 7],
    'Large transaction IDs were not preserved as exact prepared-statement parameters.'
);
$largeUserId = '9223372036854775808';
$model->findActiveForUser($largeId, $largeUserId);
$lastExecution = $database->executions[count($database->executions) - 1];
expectFinanceModel(
    $lastExecution['parameters'] === ['id' => $largeId, 'user_id' => $largeUserId],
    'Finance model narrowed an unsigned BIGINT owner ID when binding the lookup.'
);
expectFinanceModel(
    \App\Core\UnsignedBigIntId::normalize('18446744073709551615') === '18446744073709551615'
        && \App\Core\UnsignedBigIntId::normalize('18446744073709551616') === null,
    'Unsigned BIGINT transaction ID bounds were not enforced.'
);
$database->insertId = '18446744073709551615';
expectFinanceModel(
    $model->createForUser(7, $transaction) === '18446744073709551615',
    'The maximum unsigned BIGINT transaction ID was not preserved.'
);
$database->insertId = '18446744073709551616';
try {
    $model->createForUser(7, $transaction);
    throw new RuntimeException('An out-of-range database transaction ID was accepted.');
} catch (UnexpectedValueException) {
}

fwrite(STDOUT, "Finance model tests passed with a PDO double.\n");
