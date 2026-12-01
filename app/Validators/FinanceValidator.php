<?php

declare(strict_types=1);

namespace App\Validators;

use App\Finance\FinanceCategories;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class FinanceValidator
{
    private const MAX_AMOUNT_DIGITS = 17;
    private const MAX_DESCRIPTION_LENGTH = 500;
    private const MAX_SEARCH_LENGTH = 100;
    private const MAX_PAGE = 1000000;
    private const MIN_PAGE_SIZE = 10;
    private const MAX_PAGE_SIZE = 100;

    /**
     * @return array{type: string, amount: string, currency_code: string, transaction_date: string, category_code: string, description: ?string}
     */
    public function validateTransaction(array $input): array
    {
        $type = $input['type'] ?? null;
        if (!is_string($type) || !in_array($type, ['income', 'expense'], true)) {
            throw new InvalidArgumentException('Choose income or expense.');
        }

        $amount = $this->amount($input['amount'] ?? null);
        $currency = $input['currency_code'] ?? 'IDR';
        if (!is_string($currency) || $currency !== 'IDR') {
            throw new InvalidArgumentException('Only IDR transactions are supported.');
        }

        $transactionDate = $this->date($input['transaction_date'] ?? null);
        $categoryCode = $input['category_code'] ?? null;
        if (!is_string($categoryCode) || FinanceCategories::label($type, $categoryCode) === null) {
            throw new InvalidArgumentException('Choose a category for this transaction type.');
        }

        $description = $this->optionalString($input['description'] ?? null, 'Description must be text.');
        if ($description !== null && mb_strlen($description, 'UTF-8') > self::MAX_DESCRIPTION_LENGTH) {
            throw new InvalidArgumentException('A transaction description may not exceed 500 characters.');
        }

        return [
            'type' => $type,
            'amount' => $amount,
            'currency_code' => 'IDR',
            'transaction_date' => $transactionDate,
            'category_code' => $categoryCode,
            'description' => $description,
        ];
    }

    /**
     * @return array{
     *     search: ?string,
     *     type: ?string,
     *     category_code: ?string,
     *     month: string,
     *     month_start: string,
     *     next_month_start: string,
     *     date_from: ?string,
     *     date_to: ?string,
     *     page: int,
     *     page_size: int,
     *     offset: int
     * }
     */
    public function validateListOptions(array $input): array
    {
        $search = $this->optionalString($input['search'] ?? null, 'Search must be text.');
        if ($search !== null && mb_strlen($search, 'UTF-8') > self::MAX_SEARCH_LENGTH) {
            throw new InvalidArgumentException('Search may not exceed 100 characters.');
        }

        $type = $this->optionalEnum($input['type'] ?? null, ['income', 'expense'], 'Invalid transaction type filter.');
        $categoryCode = $this->optionalCategory($input['category_code'] ?? null);
        if ($categoryCode !== null && $type !== null && FinanceCategories::label($type, $categoryCode) === null) {
            throw new InvalidArgumentException('The category does not belong to the selected transaction type.');
        }

        $dateFromInput = $input['date_from'] ?? null;
        $dateToInput = $input['date_to'] ?? null;
        $hasDateFrom = $dateFromInput !== null && $dateFromInput !== '';
        $hasDateTo = $dateToInput !== null && $dateToInput !== '';
        if ($hasDateFrom !== $hasDateTo) {
            throw new InvalidArgumentException('Provide both transaction date range boundaries.');
        }

        $dateFrom = null;
        $dateTo = null;
        if ($hasDateFrom) {
            $dateFrom = $this->date($dateFromInput);
            $dateTo = $this->date($dateToInput);
            if ($dateTo < $dateFrom) {
                throw new InvalidArgumentException('The transaction date range is invalid.');
            }
        }

        $monthInput = $input['month'] ?? null;
        if ($monthInput === null || $monthInput === '') {
            $monthInput = $dateFrom === null
                ? (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m')
                : substr($dateFrom, 0, 7);
        }
        $month = $this->month($monthInput);
        $monthStart = $month . '-01';
        $nextMonthStart = $this->nextMonthStart($monthStart);

        $page = $this->boundedInteger($input['page'] ?? 1, 1, self::MAX_PAGE, 'Invalid transaction page.');
        $pageSize = $this->boundedInteger(
            $input['page_size'] ?? 20,
            self::MIN_PAGE_SIZE,
            self::MAX_PAGE_SIZE,
            'Page size must be between 10 and 100.'
        );

        return [
            'search' => $search,
            'type' => $type,
            'category_code' => $categoryCode,
            'month' => $month,
            'month_start' => $monthStart,
            'next_month_start' => $nextMonthStart,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'page' => $page,
            'page_size' => $pageSize,
            'offset' => ($page - 1) * $pageSize,
        ];
    }

    /** @return array{month: string, month_start: string, next_month_start: string} */
    public function validateMonth(mixed $value): array
    {
        $month = $this->month($value);
        $monthStart = $month . '-01';

        return [
            'month' => $month,
            'month_start' => $monthStart,
            'next_month_start' => $this->nextMonthStart($monthStart),
        ];
    }

    private function amount(mixed $value): string
    {
        if (!is_string($value) || preg_match('/\A[0-9]+\z/D', $value) !== 1) {
            throw new InvalidArgumentException('Enter a whole Rupiah amount using digits only.');
        }

        $wholeRupiah = ltrim($value, '0');
        if ($wholeRupiah === '') {
            throw new InvalidArgumentException('A transaction amount must be greater than zero.');
        }
        if (strlen($wholeRupiah) > self::MAX_AMOUNT_DIGITS) {
            throw new InvalidArgumentException('The transaction amount exceeds the supported range.');
        }

        return $wholeRupiah . '.00';
    }

    private function date(mixed $value): string
    {
        if (!is_string($value) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $value) !== 1) {
            throw new InvalidArgumentException('Use a transaction date in YYYY-MM-DD format.');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
            || (int) $date->format('Y') < 1000
        ) {
            throw new InvalidArgumentException('The transaction date is not a valid calendar date.');
        }

        return $value;
    }

    private function month(mixed $value): string
    {
        if (!is_string($value) || preg_match('/\A[0-9]{4}-(0[1-9]|1[0-2])\z/D', $value) !== 1) {
            throw new InvalidArgumentException('Choose a valid month in YYYY-MM format.');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value . '-01', new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m') !== $value
            || (int) $date->format('Y') < 1000
            || $value === '9999-12'
        ) {
            throw new InvalidArgumentException('The selected month is outside the supported date range.');
        }

        return $value;
    }

    private function nextMonthStart(string $monthStart): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $monthStart, new DateTimeZone('UTC'));
        if ($date === false) {
            throw new InvalidArgumentException('The selected month is invalid.');
        }

        return $date->modify('+1 month')->format('Y-m-d');
    }

    private function optionalString(mixed $value, string $message): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException($message);
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /** @param list<string> $allowed */
    private function optionalEnum(mixed $value, array $allowed, string $message): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            throw new InvalidArgumentException($message);
        }

        return $value;
    }

    private function optionalCategory(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || FinanceCategories::typeFor($value) === null) {
            throw new InvalidArgumentException('Choose a valid transaction category.');
        }

        return $value;
    }

    private function boundedInteger(mixed $value, int $minimum, int $maximum, string $message): int
    {
        if (is_int($value)) {
            $integer = $value;
        } elseif (is_string($value) && preg_match('/\A[0-9]{1,9}\z/D', $value) === 1) {
            $integer = (int) $value;
        } else {
            throw new InvalidArgumentException($message);
        }

        if ($integer < $minimum || $integer > $maximum) {
            throw new InvalidArgumentException($message);
        }

        return $integer;
    }
}
