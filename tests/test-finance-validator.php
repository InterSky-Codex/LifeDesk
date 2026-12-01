<?php

declare(strict_types=1);

use App\Finance\FinanceCategories;
use App\Validators\FinanceValidator;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectFinanceValidator(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectInvalidFinanceValidator(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException) {
        return;
    }

    throw new RuntimeException($message);
}

$validator = new FinanceValidator();
$income = $validator->validateTransaction([
    'type' => 'income',
    'amount' => '000125000',
    'transaction_date' => '2024-02-29',
    'category_code' => 'salary',
    'description' => 'Monthly pay',
    'user_id' => 999,
]);
expectFinanceValidator(
    $income === [
        'type' => 'income',
        'amount' => '125000.00',
        'currency_code' => 'IDR',
        'transaction_date' => '2024-02-29',
        'category_code' => 'salary',
        'description' => 'Monthly pay',
    ],
    'Income validation did not normalize whole Rupiah or discard submitted ownership.'
);

$expense = $validator->validateTransaction([
    'type' => 'expense',
    'amount' => '25000',
    'transaction_date' => '2026-11-27',
    'category_code' => 'food',
    'description' => null,
]);
expectFinanceValidator($expense['amount'] === '25000.00', 'Expense amount did not normalize to an exact decimal string.');
expectFinanceValidator(FinanceCategories::label('income', 'salary') === 'Salary', 'Income category label is missing.');
expectFinanceValidator(FinanceCategories::label('expense', 'salary') === null, 'Category lookup ignored transaction type.');

foreach ([
    ['type' => 'transfer', 'amount' => '1', 'transaction_date' => '2026-01-01', 'category_code' => 'other'],
    ['type' => 'income', 'amount' => '1', 'transaction_date' => '2026-01-01', 'category_code' => 'food'],
    ['type' => 'expense', 'amount' => '1', 'transaction_date' => '2026-01-01', 'category_code' => 'salary'],
    ['type' => 'income', 'amount' => '1', 'currency_code' => 'USD', 'transaction_date' => '2026-01-01', 'category_code' => 'salary'],
    ['type' => 'income', 'amount' => '0', 'transaction_date' => '2026-01-01', 'category_code' => 'salary'],
    ['type' => 'income', 'amount' => '-1', 'transaction_date' => '2026-01-01', 'category_code' => 'salary'],
    ['type' => 'income', 'amount' => '1.00', 'transaction_date' => '2026-01-01', 'category_code' => 'salary'],
    ['type' => 'income', 'amount' => '1.5', 'transaction_date' => '2026-01-01', 'category_code' => 'salary'],
    ['type' => 'income', 'amount' => '1e3', 'transaction_date' => '2026-01-01', 'category_code' => 'salary'],
    ['type' => 'income', 'amount' => '100000000000000000', 'transaction_date' => '2026-01-01', 'category_code' => 'salary'],
    ['type' => 'income', 'amount' => ['100'], 'transaction_date' => '2026-01-01', 'category_code' => 'salary'],
    ['type' => 'income', 'amount' => '1', 'transaction_date' => '2025-02-29', 'category_code' => 'salary'],
    ['type' => 'income', 'amount' => '1', 'transaction_date' => '01-01-2026', 'category_code' => 'salary'],
    ['type' => 'income', 'amount' => '1', 'transaction_date' => '2026-01-01', 'category_code' => 'salary', 'description' => str_repeat('é', 501)],
    ['type' => 'income', 'amount' => '1', 'transaction_date' => '2026-01-01', 'category_code' => 'salary', 'description' => ['not text']],
] as $invalidInput) {
    expectInvalidFinanceValidator(
        static fn () => $validator->validateTransaction($invalidInput),
        'Validator accepted an invalid type, amount, date, category, currency, or description.'
    );
}

expectFinanceValidator(
    $validator->validateTransaction([
        'type' => 'income',
        'amount' => '99999999999999999',
        'transaction_date' => '2000-02-29',
        'category_code' => 'other',
    ])['amount'] === '99999999999999999.00',
    'Maximum DECIMAL(19,2) whole-Rupiah amount was rejected.'
);

$filters = $validator->validateListOptions([
    'search' => str_repeat('q', 100),
    'type' => 'expense',
    'category_code' => 'food',
    'month' => '2024-02',
    'date_from' => '2024-02-01',
    'date_to' => '2024-02-29',
    'page' => '3',
    'page_size' => '20',
]);
expectFinanceValidator(
    $filters['offset'] === 40
        && $filters['month_start'] === '2024-02-01'
        && $filters['next_month_start'] === '2024-03-01',
    'Date/month filtering or pagination bounds were calculated incorrectly.'
);
expectFinanceValidator(
    $validator->validateListOptions(['page' => 1000000, 'page_size' => 100])['offset'] === 99999900,
    'Maximum supported pagination offset was rejected.'
);
expectFinanceValidator($validator->validateMonth('2024-02')['next_month_start'] === '2024-03-01', 'Leap-year month bounds are incorrect.');

foreach ([
    ['search' => ['term']],
    ['search' => str_repeat('q', 101)],
    ['type' => ['income']],
    ['category_code' => ['food']],
    ['type' => 'income', 'category_code' => 'food'],
    ['month' => '2024-13'],
    ['month' => '9999-12'],
    ['month' => ['2024-01']],
    ['date_from' => '2024-01-01'],
    ['date_from' => '2024-02-02', 'date_to' => '2024-02-01'],
    ['page' => '0'],
    ['page' => '1000001'],
    ['page' => ['1']],
    ['page_size' => '9'],
    ['page_size' => '101'],
] as $invalidFilters) {
    expectInvalidFinanceValidator(
        static fn () => $validator->validateListOptions($invalidFilters),
        'Validator accepted an invalid search, filter, date, month, or pagination value.'
    );
}

fwrite(STDOUT, "Finance validator tests passed.\n");
