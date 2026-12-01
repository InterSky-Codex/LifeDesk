<?php

declare(strict_types=1);

namespace App\Helpers;

use InvalidArgumentException;

final class FinanceFormatter
{
    public static function rupiah(string $amount): string
    {
        if (preg_match('/\A-?[0-9]+\.00\z/D', $amount) !== 1) {
            throw new InvalidArgumentException('Finance amounts must be whole-Rupiah decimal strings.');
        }

        $negative = str_starts_with($amount, '-');
        $whole = substr($amount, $negative ? 1 : 0, -3);
        $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole);
        if (!is_string($grouped)) {
            throw new InvalidArgumentException('Finance amount formatting failed.');
        }

        return ($negative ? '-Rp ' : 'Rp ') . $grouped;
    }

    public static function wholeRupiahInput(string $amount): string
    {
        if (preg_match('/\A[0-9]+\.00\z/D', $amount) !== 1) {
            throw new InvalidArgumentException('Finance transaction amounts must be whole Rupiah values.');
        }

        return substr($amount, 0, -3);
    }
}
