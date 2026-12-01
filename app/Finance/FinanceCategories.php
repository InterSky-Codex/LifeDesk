<?php

declare(strict_types=1);

namespace App\Finance;

final class FinanceCategories
{
    private const CATEGORIES = [
        'income' => [
            'salary' => 'Salary',
            'freelance' => 'Freelance',
            'business' => 'Business',
            'investment' => 'Investment',
            'gift' => 'Gift',
            'other' => 'Other',
        ],
        'expense' => [
            'food' => 'Food',
            'transportation' => 'Transportation',
            'housing' => 'Housing',
            'bills' => 'Bills',
            'shopping' => 'Shopping',
            'health' => 'Health',
            'education' => 'Education',
            'entertainment' => 'Entertainment',
            'personal' => 'Personal',
            'other' => 'Other',
        ],
    ];

    public static function all(): array
    {
        return self::CATEGORIES;
    }

    public static function label(string $type, string $code): ?string
    {
        return self::CATEGORIES[$type][$code] ?? null;
    }

    public static function typeFor(string $code): ?string
    {
        foreach (self::CATEGORIES as $type => $categories) {
            if (array_key_exists($code, $categories)) {
                return $type;
            }
        }

        return null;
    }

    public static function codes(): array
    {
        return array_values(array_unique(array_merge(
            array_keys(self::CATEGORIES['income']),
            array_keys(self::CATEGORIES['expense'])
        )));
    }
}
