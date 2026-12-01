<?php

declare(strict_types=1);

use App\Helpers\FinanceFormatter;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectFinanceFormatter(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

expectFinanceFormatter(
    FinanceFormatter::rupiah('9007199254740993.00') === 'Rp 9.007.199.254.740.993',
    'Rupiah formatting lost precision for an amount beyond JavaScript integer precision.'
);
expectFinanceFormatter(FinanceFormatter::rupiah('-1234567.00') === '-Rp 1.234.567', 'Negative net flow was formatted incorrectly.');
expectFinanceFormatter(FinanceFormatter::wholeRupiahInput('100000.00') === '100000', 'Whole-Rupiah edit value was not preserved.');

$invalidAmounts = ['1.5', '1e3', '1.25', 'Rp 100'];
foreach ($invalidAmounts as $amount) {
    try {
        FinanceFormatter::rupiah($amount);
        throw new RuntimeException('Invalid decimal string was accepted: ' . $amount);
    } catch (\InvalidArgumentException) {
    }
}

fwrite(STDOUT, "Finance formatter tests passed.\n");
