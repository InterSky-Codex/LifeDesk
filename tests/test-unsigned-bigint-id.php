<?php

declare(strict_types=1);

use App\Core\UnsignedBigIntId;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectUnsignedBigIntId(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$validCases = [
    ['42', 42],
    ['00042', 42],
    [(string) PHP_INT_MAX, PHP_INT_MAX],
    ['9223372036854775808', '9223372036854775808'],
    ['18446744073709551615', '18446744073709551615'],
];

foreach ($validCases as [$input, $expected]) {
    expectUnsignedBigIntId(
        UnsignedBigIntId::toPhpValue($input) === $expected,
        'Valid unsigned BIGINT input was not converted without changing its value: ' . $input
    );
}

$invalidCases = [
    '0',
    '-1',
    'abc',
    '12.5',
    '1e3',
    '18446744073709551616',
];

foreach ($invalidCases as $input) {
    expectUnsignedBigIntId(
        UnsignedBigIntId::normalize($input) === null,
        'Normalizer accepted invalid unsigned BIGINT input: ' . $input
    );

    try {
        UnsignedBigIntId::toPhpValue($input);
    } catch (\InvalidArgumentException) {
        continue;
    }

    throw new RuntimeException('Converter accepted invalid unsigned BIGINT input: ' . $input);
}

echo "Unsigned BIGINT ID tests passed.\n";
