<?php

declare(strict_types=1);

use App\Models\FinanceTransaction;
use App\Services\FinanceService;
use App\Validators\FinanceValidator;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectFinanceService(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class InMemoryFinanceTransaction extends FinanceTransaction
{
    /** @var array<int|string, array> */
    public array $records = [];
    /** @var list<int> */
    public array $ownerIds = [];
    private int $nextId = 1;

    public function __construct()
    {
    }

    public function createForUser(int|string $userId, array $transaction): int|string
    {
        $this->ownerIds[] = $userId;
        $id = $this->nextId++;
        $this->records[$id] = [
            'id' => $id,
            'user_id' => $userId,
            ...$transaction,
            'created_at' => '2026-11-27 00:00:00',
            'updated_at' => '2026-11-27 00:00:00',
            'deleted_at' => null,
        ];

        return $id;
    }

    public function findActiveForUser(int|string $transactionId, int|string $userId): ?array
    {
        $this->ownerIds[] = $userId;
        $record = $this->records[$transactionId] ?? null;

        return $record !== null && $record['user_id'] === $userId && $record['deleted_at'] === null
            ? $record
            : null;
    }

    public function updateActiveForUser(int|string $transactionId, int|string $userId, array $transaction): bool
    {
        $this->ownerIds[] = $userId;
        if ($this->findActiveForUser($transactionId, $userId) === null) {
            return false;
        }
        $this->records[$transactionId] = [...$this->records[$transactionId], ...$transaction];

        return true;
    }

    public function softDeleteForUser(int|string $transactionId, int|string $userId): bool
    {
        $this->ownerIds[] = $userId;
        if ($this->findActiveForUser($transactionId, $userId) === null) {
            return false;
        }
        $this->records[$transactionId]['deleted_at'] = '2026-11-27 01:00:00';

        return true;
    }

    public function restoreForUser(int|string $transactionId, int|string $userId): bool
    {
        $this->ownerIds[] = $userId;
        $record = $this->records[$transactionId] ?? null;
        if ($record === null || $record['user_id'] !== $userId || $record['deleted_at'] === null) {
            return false;
        }
        $this->records[$transactionId]['deleted_at'] = null;

        return true;
    }

    public function countActiveForUser(int|string $userId, array $filters): int
    {
        return count($this->matching($userId, $filters, false));
    }

    public function countDeletedForUser(int|string $userId, array $filters): int
    {
        return count($this->matching($userId, $filters, true));
    }

    public function listActiveForUser(int|string $userId, array $options): array
    {
        $this->ownerIds[] = $userId;

        return array_slice($this->matching($userId, $options, false), $options['offset'], $options['page_size']);
    }

    public function listDeletedForUser(int|string $userId, array $options): array
    {
        $this->ownerIds[] = $userId;

        return array_slice($this->matching($userId, $options, true), $options['offset'], $options['page_size']);
    }

    public function monthlySummaryForUser(int|string $userId, string $monthStart, string $nextMonthStart): array
    {
        $this->ownerIds[] = $userId;
        $active = array_filter(
            $this->records,
            static fn (array $record): bool => $record['user_id'] === $userId
                && $record['deleted_at'] === null
                && $record['transaction_date'] >= $monthStart
                && $record['transaction_date'] < $nextMonthStart
        );
        if ($active === []) {
            return ['income_total' => '0.00', 'expense_total' => '0.00', 'net_flow' => '0.00'];
        }

        return ['income_total' => '100.00', 'expense_total' => '25.00', 'net_flow' => '75.00'];
    }

    public function monthlyExpenseByCategoryForUser(int|string $userId, string $monthStart, string $nextMonthStart): array
    {
        $this->ownerIds[] = $userId;
        $hasExpense = false;
        foreach ($this->records as $record) {
            if (
                $record['user_id'] === $userId
                && $record['deleted_at'] === null
                && $record['type'] === 'expense'
                && $record['transaction_date'] >= $monthStart
                && $record['transaction_date'] < $nextMonthStart
            ) {
                $hasExpense = true;
            }
        }

        return $hasExpense ? [['category_code' => 'food', 'amount_total' => '25.00']] : [];
    }

    private function matching(int|string $userId, array $filters, bool $deleted): array
    {
        $this->ownerIds[] = $userId;
        $matches = array_filter(
            $this->records,
            static function (array $record) use ($userId, $filters, $deleted): bool {
                if ($record['user_id'] !== $userId || ($record['deleted_at'] !== null) !== $deleted) {
                    return false;
                }
                if ($filters['date_from'] !== null) {
                    return $record['transaction_date'] >= $filters['date_from']
                        && $record['transaction_date'] <= $filters['date_to'];
                }

                return $record['transaction_date'] >= $filters['month_start']
                    && $record['transaction_date'] < $filters['next_month_start'];
            }
        );
        usort($matches, static fn (array $left, array $right): int =>
            strcmp($right['transaction_date'], $left['transaction_date']) ?: ($right['id'] <=> $left['id'])
        );

        return array_values($matches);
    }
}

$model = new InMemoryFinanceTransaction();
$service = new FinanceService($model, new FinanceValidator());
$largeId = '9223372036854775808';
$model->records[$largeId] = [
    'id' => $largeId,
    'user_id' => 7,
    'type' => 'income',
    'amount' => '100.00',
    'currency_code' => 'IDR',
    'transaction_date' => '2025-11-27',
    'category_code' => 'salary',
    'description' => null,
    'created_at' => '2026-11-27 00:00:00',
    'updated_at' => '2026-11-27 00:00:00',
    'deleted_at' => null,
];
expectFinanceService(
    $service->findActiveForUser($largeId, 7)['id'] === $largeId,
    'Service did not preserve a large decimal-string transaction ID.'
);
$largeUserId = '9223372036854775808';
$model->records[$largeId]['user_id'] = $largeUserId;
expectFinanceService(
    $service->findActiveForUser($largeId, $largeUserId)['user_id'] === $largeUserId,
    'Service did not preserve a large decimal-string owner ID.'
);
$id = $service->createForUser(7, [
    'type' => 'income',
    'amount' => '9007199254740993',
    'transaction_date' => '2026-11-27',
    'category_code' => 'salary',
    'description' => 'Exact amount',
    'user_id' => 999,
]);
expectFinanceService(
    $model->records[$id]['user_id'] === 7
        && $model->records[$id]['amount'] === '9007199254740993.00',
    'Service did not forward authenticated owner or preserve exact decimal amount.'
);
expectFinanceService($service->findActiveForUser($id, 8) === null, 'Service allowed a different user to find a transaction.');

$update = $service->updateForUser($id, 7, [
    'type' => 'expense',
    'amount' => '2500',
    'transaction_date' => '2026-11-27',
    'category_code' => 'food',
    'description' => 'Lunch',
    'user_id' => 8,
]);
expectFinanceService(
    $update !== null
        && $update['user_id'] === 7
        && $update['amount'] === '2500.00'
        && $service->updateForUser($id, 8, [
            'type' => 'expense',
            'amount' => '1',
            'transaction_date' => '2026-11-27',
            'category_code' => 'food',
        ]) === null,
    'Update validation or owner isolation failed.'
);

$service->createForUser(7, [
    'type' => 'expense',
    'amount' => '25',
    'transaction_date' => '2026-11-28',
    'category_code' => 'food',
]);
$service->createForUser(8, [
    'type' => 'income',
    'amount' => '999999999',
    'transaction_date' => '2026-11-28',
    'category_code' => 'salary',
]);
$listing = $service->listActiveForUser(7, ['month' => '2026-11', 'page' => 1, 'page_size' => 10]);
expectFinanceService(
    $listing['total'] === 2
        && count($listing['transactions']) === 2
        && $listing['pages'] === 1,
    'Active listing included a different owner or returned unstable pagination metadata.'
);

$summary = $service->monthlySummaryForUser(7, '2026-11');
expectFinanceService(
    $summary === ['income_total' => '100.00', 'expense_total' => '25.00', 'net_flow' => '75.00'],
    'Service did not forward validated monthly bounds for exact summary values.'
);
expectFinanceService(
    $service->monthlyExpenseByCategoryForUser(7, '2026-11') === [
        ['category_code' => 'food', 'amount_total' => '25.00'],
    ],
    'Monthly category totals did not use the authenticated owner.'
);

expectFinanceService($service->softDeleteForUser($id, 7), 'Owner could not soft-delete a transaction.');
expectFinanceService(!$service->softDeleteForUser($id, 7), 'Repeated soft delete did not have deterministic failure behavior.');
expectFinanceService($service->findActiveForUser($id, 7) === null, 'Soft-deleted transaction remained active.');
$trash = $service->listDeletedForUser(7, ['month' => '2026-11']);
expectFinanceService($trash['total'] === 1, 'Trash listing did not include the owner’s deleted transaction.');
expectFinanceService($service->restoreForUser($id, 7), 'Owner could not restore a transaction.');
expectFinanceService(!$service->restoreForUser($id, 7), 'Repeated restore did not have deterministic failure behavior.');
expectFinanceService($model->records[$id]['created_at'] === '2026-11-27 00:00:00', 'Soft delete/restore changed the creation timestamp.');

$summaryModel = new InMemoryFinanceTransaction();
$summaryService = new FinanceService($summaryModel, new FinanceValidator());
$summaryId = $summaryService->createForUser(3, [
    'type' => 'income',
    'amount' => '100',
    'transaction_date' => '2026-11-27',
    'category_code' => 'salary',
]);
expectFinanceService(
    $summaryService->monthlySummaryForUser(3, '2026-11')['income_total'] === '100.00',
    'Active income was absent from its monthly summary.'
);
$summaryService->softDeleteForUser($summaryId, 3);
expectFinanceService(
    $summaryService->monthlySummaryForUser(3, '2026-11') === [
        'income_total' => '0.00',
        'expense_total' => '0.00',
        'net_flow' => '0.00',
    ],
    'Deleted transaction remained in the monthly summary.'
);

fwrite(STDOUT, "Finance service tests passed with an in-memory model.\n");
