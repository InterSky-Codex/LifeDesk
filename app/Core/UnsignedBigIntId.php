<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;

final class UnsignedBigIntId
{
    private const MAX_UNSIGNED_BIGINT = '18446744073709551615';

    public static function normalize(mixed $value): ?string
    {
        if (is_int($value)) {
            $value = (string) $value;
        }
        if (!is_string($value) || preg_match('/\A[0-9]+\z/D', $value) !== 1) {
            return null;
        }

        $normalized = ltrim($value, '0');
        if (
            $normalized === ''
            || strlen($normalized) > strlen(self::MAX_UNSIGNED_BIGINT)
            || (
                strlen($normalized) === strlen(self::MAX_UNSIGNED_BIGINT)
                && strcmp($normalized, self::MAX_UNSIGNED_BIGINT) > 0
            )
        ) {
            return null;
        }

        return $normalized;
    }

    public static function toPhpValue(string $id): int|string
    {
        $normalized = self::normalize($id);
        if ($normalized === null) {
            throw new InvalidArgumentException('Unsigned BIGINT ID is invalid.');
        }

        $maximum = (string) PHP_INT_MAX;
        if (
            strlen($normalized) < strlen($maximum)
            || (strlen($normalized) === strlen($maximum) && strcmp($normalized, $maximum) <= 0)
        ) {
            return (int) $normalized;
        }

        return $normalized;
    }
}
