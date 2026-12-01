<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\UnsignedBigIntId;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use PDOStatement;
use UnexpectedValueException;

class FinanceTransaction
{
    private const SELECT_COLUMNS = 'id, user_id, `type`, amount, currency_code, transaction_date,
        category_code, description, created_at, updated_at, deleted_at';

    public function __construct(private readonly PDO $database)
    {
    }

    /** @param array{type: string, amount: string, currency_code: string, transaction_date: string, category_code: string, description: ?string} $transaction */
    public function createForUser(int|string $userId, array $transaction): int|string
    {
        $userId = $this->requireUserId($userId);
        $statement = $this->prepareStatement(
            'INSERT INTO finance_transactions
                (user_id, `type`, amount, currency_code, transaction_date, category_code, description)
             VALUES
                (:user_id, :type, :amount, :currency_code, :transaction_date, :category_code, :description)'
        );
        $this->executeStatement($statement, [
            'user_id' => $userId,
            'type' => $transaction['type'],
            'amount' => $transaction['amount'],
            'currency_code' => $transaction['currency_code'],
            'transaction_date' => $transaction['transaction_date'],
            'category_code' => $transaction['category_code'],
            'description' => $transaction['description'],
        ]);

        $id = UnsignedBigIntId::normalize($this->database->lastInsertId());
        if ($id === null) {
            throw new UnexpectedValueException('Database did not return a valid transaction ID.');
        }

        return UnsignedBigIntId::toPhpValue($id);
    }

    public function findActiveForUser(int|string $transactionId, int|string $userId): ?array
    {
        $transactionId = $this->requireTransactionId($transactionId);
        $userId = $this->requireUserId($userId);
        $statement = $this->prepareStatement(
            'SELECT ' . self::SELECT_COLUMNS . '
             FROM finance_transactions
             WHERE id = :id AND user_id = :user_id AND deleted_at IS NULL
             LIMIT 1'
        );
        $this->executeStatement($statement, ['id' => $transactionId, 'user_id' => $userId]);
        $transaction = $statement->fetch();

        return is_array($transaction) ? $transaction : null;
    }

    /** @param array<string, mixed> $options */
    public function listActiveForUser(int|string $userId, array $options): array
    {
        return $this->listForUser($userId, $options, false);
    }

    /** @param array<string, mixed> $filters */
    public function countActiveForUser(int|string $userId, array $filters): int
    {
        return $this->countForUser($userId, $filters, false);
    }

    /** @param array<string, mixed> $options */
    public function listDeletedForUser(int|string $userId, array $options): array
    {
        return $this->listForUser($userId, $options, true);
    }

    /** @param array<string, mixed> $filters */
    public function countDeletedForUser(int|string $userId, array $filters): int
    {
        return $this->countForUser($userId, $filters, true);
    }

    /** @param array{type: string, amount: string, currency_code: string, transaction_date: string, category_code: string, description: ?string} $transaction */
    public function updateActiveForUser(int|string $transactionId, int|string $userId, array $transaction): bool
    {
        $transactionId = $this->requireTransactionId($transactionId);
        $userId = $this->requireUserId($userId);
        $statement = $this->prepareStatement(
            'UPDATE finance_transactions
             SET `type` = :type, amount = :amount, currency_code = :currency_code,
                 transaction_date = :transaction_date, category_code = :category_code,
                 description = :description
             WHERE id = :id AND user_id = :user_id AND deleted_at IS NULL'
        );
        $this->executeStatement($statement, [
            'type' => $transaction['type'],
            'amount' => $transaction['amount'],
            'currency_code' => $transaction['currency_code'],
            'transaction_date' => $transaction['transaction_date'],
            'category_code' => $transaction['category_code'],
            'description' => $transaction['description'],
            'id' => $transactionId,
            'user_id' => $userId,
        ]);

        return $statement->rowCount() > 0 || $this->findActiveForUser($transactionId, $userId) !== null;
    }

    public function softDeleteForUser(int|string $transactionId, int|string $userId): bool
    {
        $transactionId = $this->requireTransactionId($transactionId);
        $userId = $this->requireUserId($userId);
        $statement = $this->prepareStatement(
            'UPDATE finance_transactions
             SET deleted_at = CURRENT_TIMESTAMP
             WHERE id = :id AND user_id = :user_id AND deleted_at IS NULL'
        );
        $this->executeStatement($statement, ['id' => $transactionId, 'user_id' => $userId]);

        return $statement->rowCount() === 1;
    }

    public function restoreForUser(int|string $transactionId, int|string $userId): bool
    {
        $transactionId = $this->requireTransactionId($transactionId);
        $userId = $this->requireUserId($userId);
        $statement = $this->prepareStatement(
            'UPDATE finance_transactions
             SET deleted_at = NULL
             WHERE id = :id AND user_id = :user_id AND deleted_at IS NOT NULL'
        );
        $this->executeStatement($statement, ['id' => $transactionId, 'user_id' => $userId]);

        return $statement->rowCount() === 1;
    }

    /** @return array{income_total: string, expense_total: string, net_flow: string} */
    public function monthlySummaryForUser(int|string $userId, string $monthStart, string $nextMonthStart): array
    {
        $userId = $this->requireUserId($userId);
        $this->requireMonthBounds($monthStart, $nextMonthStart);
        $statement = $this->prepareStatement(
            "SELECT
                COALESCE(SUM(CASE WHEN `type` = 'income' THEN amount ELSE 0.00 END), 0.00) AS income_total,
                COALESCE(SUM(CASE WHEN `type` = 'expense' THEN amount ELSE 0.00 END), 0.00) AS expense_total,
                COALESCE(SUM(CASE WHEN `type` = 'income' THEN amount ELSE -amount END), 0.00) AS net_flow
             FROM finance_transactions
             WHERE user_id = :user_id
               AND deleted_at IS NULL
               AND transaction_date >= :month_start
               AND transaction_date < :next_month_start"
        );
        $this->executeStatement($statement, [
            'user_id' => $userId,
            'month_start' => $monthStart,
            'next_month_start' => $nextMonthStart,
        ]);
        $summary = $statement->fetch();
        if (!is_array($summary)) {
            throw new UnexpectedValueException('Database did not return a monthly transaction summary.');
        }

        return [
            'income_total' => $this->decimalResult($summary['income_total'] ?? null),
            'expense_total' => $this->decimalResult($summary['expense_total'] ?? null),
            'net_flow' => $this->decimalResult($summary['net_flow'] ?? null, true),
        ];
    }

    /** @return list<array{category_code: string, amount_total: string}> */
    public function monthlyExpenseByCategoryForUser(
        int|string $userId,
        string $monthStart,
        string $nextMonthStart
    ): array {
        $userId = $this->requireUserId($userId);
        $this->requireMonthBounds($monthStart, $nextMonthStart);
        $statement = $this->prepareStatement(
            "SELECT category_code, SUM(amount) AS amount_total
             FROM finance_transactions
             WHERE user_id = :user_id
               AND `type` = 'expense'
               AND deleted_at IS NULL
               AND transaction_date >= :month_start
               AND transaction_date < :next_month_start
             GROUP BY category_code
             ORDER BY category_code ASC"
        );
        $this->executeStatement($statement, [
            'user_id' => $userId,
            'month_start' => $monthStart,
            'next_month_start' => $nextMonthStart,
        ]);

        $totals = [];
        foreach ($statement->fetchAll() as $row) {
            if (!is_array($row) || !is_string($row['category_code'] ?? null)) {
                throw new UnexpectedValueException('Database returned invalid category totals.');
            }
            $totals[] = [
                'category_code' => $row['category_code'],
                'amount_total' => $this->decimalResult($row['amount_total'] ?? null),
            ];
        }

        return $totals;
    }

    /** @param array<string, mixed> $options */
    private function listForUser(int|string $userId, array $options, bool $deleted): array
    {
        $userId = $this->requireUserId($userId);
        $options = $this->listOptions($options);
        [$conditions, $parameters] = $this->conditionsForUser($userId, $options, $deleted);
        $parameters['limit'] = $options['page_size'];
        $parameters['offset'] = $options['offset'];
        $statement = $this->prepareStatement(
            'SELECT ' . self::SELECT_COLUMNS . '
             FROM finance_transactions
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY transaction_date DESC, id DESC
             LIMIT :limit OFFSET :offset'
        );
        $this->executeStatement($statement, $parameters);

        return $statement->fetchAll();
    }

    /** @param array<string, mixed> $filters */
    private function countForUser(int|string $userId, array $filters, bool $deleted): int
    {
        $userId = $this->requireUserId($userId);
        $filters = $this->listOptions($filters);
        [$conditions, $parameters] = $this->conditionsForUser($userId, $filters, $deleted);
        $statement = $this->prepareStatement(
            'SELECT COUNT(*) FROM finance_transactions WHERE ' . implode(' AND ', $conditions)
        );
        $this->executeStatement($statement, $parameters);
        $count = $statement->fetchColumn();
        if (!is_string($count) && !is_int($count)) {
            throw new UnexpectedValueException('Database returned an invalid transaction count.');
        }
        if (!ctype_digit((string) $count)) {
            throw new UnexpectedValueException('Database returned an invalid transaction count.');
        }

        return (int) $count;
    }

    /** @return array{0: list<string>, 1: array<string, mixed>} */
    private function conditionsForUser(int|string $userId, array $filters, bool $deleted): array
    {
        $conditions = ['user_id = :user_id'];
        $parameters = ['user_id' => $userId];
        $conditions[] = $deleted ? 'deleted_at IS NOT NULL' : 'deleted_at IS NULL';

        if ($filters['date_from'] !== null) {
            $conditions[] = 'transaction_date >= :date_from AND transaction_date <= :date_to';
            $parameters['date_from'] = $filters['date_from'];
            $parameters['date_to'] = $filters['date_to'];
        } else {
            $conditions[] = 'transaction_date >= :month_start AND transaction_date < :next_month_start';
            $parameters['month_start'] = $filters['month_start'];
            $parameters['next_month_start'] = $filters['next_month_start'];
        }

        if ($filters['type'] !== null) {
            $conditions[] = '`type` = :type';
            $parameters['type'] = $filters['type'];
        }
        if ($filters['category_code'] !== null) {
            $conditions[] = 'category_code = :category_code';
            $parameters['category_code'] = $filters['category_code'];
        }
        if ($filters['search'] !== null) {
            $conditions[] = 'LOCATE(:description_search, description) > 0';
            $parameters['description_search'] = $filters['search'];
        }

        return [$conditions, $parameters];
    }

    /** @param array<string, mixed> $options */
    private function listOptions(array $options): array
    {
        $monthStart = $options['month_start'] ?? null;
        $nextMonthStart = $options['next_month_start'] ?? null;
        if (!is_string($monthStart) || !is_string($nextMonthStart)) {
            throw new InvalidArgumentException('Transaction month bounds are invalid.');
        }
        $this->requireMonthBounds($monthStart, $nextMonthStart);

        $dateFrom = $options['date_from'] ?? null;
        $dateTo = $options['date_to'] ?? null;
        if (($dateFrom === null) !== ($dateTo === null)) {
            throw new InvalidArgumentException('Transaction date range is invalid.');
        }
        if ($dateFrom !== null) {
            if (
                !is_string($dateFrom)
                || !is_string($dateTo)
                || !$this->isValidDate($dateFrom)
                || !$this->isValidDate($dateTo)
                || $dateTo < $dateFrom
            ) {
                throw new InvalidArgumentException('Transaction date range is invalid.');
            }
        }

        $search = $options['search'] ?? null;
        if ($search !== null && (!is_string($search) || mb_strlen($search, 'UTF-8') > 100)) {
            throw new InvalidArgumentException('Transaction search query is invalid.');
        }
        $type = $options['type'] ?? null;
        if ($type !== null && (!is_string($type) || !in_array($type, ['income', 'expense'], true))) {
            throw new InvalidArgumentException('Transaction type filter is invalid.');
        }
        $categoryCode = $options['category_code'] ?? null;
        if ($categoryCode !== null && !is_string($categoryCode)) {
            throw new InvalidArgumentException('Transaction category filter is invalid.');
        }

        $pageSize = $options['page_size'] ?? 20;
        $offset = $options['offset'] ?? 0;
        if (!is_int($pageSize) || $pageSize < 10 || $pageSize > 100) {
            throw new InvalidArgumentException('Transaction page size is invalid.');
        }
        if (!is_int($offset) || $offset < 0 || $offset > 99999900) {
            throw new InvalidArgumentException('Transaction pagination offset is invalid.');
        }

        return [
            'month_start' => $monthStart,
            'next_month_start' => $nextMonthStart,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'search' => $search,
            'type' => $type,
            'category_code' => $categoryCode,
            'page_size' => $pageSize,
            'offset' => $offset,
        ];
    }

    private function requireMonthBounds(string $monthStart, string $nextMonthStart): void
    {
        if (
            preg_match('/\A[0-9]{4}-[0-9]{2}-01\z/D', $monthStart) !== 1
            || preg_match('/\A[0-9]{4}-[0-9]{2}-01\z/D', $nextMonthStart) !== 1
        ) {
            throw new InvalidArgumentException('Transaction month bounds are invalid.');
        }

        $month = DateTimeImmutable::createFromFormat('!Y-m-d', $monthStart, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $month === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || (int) $month->format('Y') < 1000
            || $month->format('Y-m-d') !== $monthStart
            || $month->modify('+1 month')->format('Y-m-d') !== $nextMonthStart
        ) {
            throw new InvalidArgumentException('Transaction month bounds are invalid.');
        }
    }

    private function isValidDate(string $value): bool
    {
        if (preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $value) !== 1) {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();

        return $date !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $date->format('Y-m-d') === $value
            && (int) $date->format('Y') >= 1000;
    }

    private function requireUserId(int|string $id): int|string
    {
        $normalized = UnsignedBigIntId::normalize($id);
        if ($normalized === null) {
            throw new InvalidArgumentException('Authenticated user ID is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }

    private function requireTransactionId(int|string $id): string
    {
        $normalized = UnsignedBigIntId::normalize($id);
        if ($normalized === null) {
            throw new InvalidArgumentException('Transaction ID is invalid.');
        }

        return $normalized;
    }

    private function decimalResult(mixed $value, bool $allowNegative = false): string
    {
        $pattern = $allowNegative
            ? '/\A-?[0-9]+\.[0-9]{2}\z/D'
            : '/\A[0-9]+\.[0-9]{2}\z/D';
        if ((!is_string($value) && !is_int($value)) || preg_match($pattern, (string) $value) !== 1) {
            throw new UnexpectedValueException('Database returned an invalid exact decimal value.');
        }

        return (string) $value;
    }

    private function prepareStatement(string $query): PDOStatement
    {
        $statement = $this->database->prepare($query);
        if (!$statement instanceof PDOStatement) {
            throw new UnexpectedValueException('Database did not prepare a Finance query.');
        }

        return $statement;
    }

    private function executeStatement(PDOStatement $statement, array $parameters = []): void
    {
        foreach ($parameters as $name => $value) {
            $type = is_int($value)
                ? PDO::PARAM_INT
                : ($value === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            if (!$statement->bindValue(':' . ltrim((string) $name, ':'), $value, $type)) {
                throw new UnexpectedValueException('Database did not bind a Finance query value.');
            }
        }

        if (!$statement->execute()) {
            throw new UnexpectedValueException('Database did not execute a Finance query.');
        }
    }
}
