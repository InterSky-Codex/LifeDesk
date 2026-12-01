<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\UnsignedBigIntId;
use App\Models\FinanceTransaction;
use App\Validators\FinanceValidator;
use InvalidArgumentException;

final class FinanceService
{
    public function __construct(
        private readonly FinanceTransaction $transactions,
        private readonly FinanceValidator $validator
    ) {
    }

    public function createForUser(int|string $userId, array $input): int|string
    {
        return $this->transactions->createForUser(
            $this->ownerId($userId),
            $this->validator->validateTransaction($input)
        );
    }

    public function findActiveForUser(int|string $transactionId, int|string $userId): ?array
    {
        return $this->transactions->findActiveForUser(
            $this->transactionId($transactionId),
            $this->ownerId($userId)
        );
    }

    public function updateForUser(int|string $transactionId, int|string $userId, array $input): ?array
    {
        $transactionId = $this->transactionId($transactionId);
        $userId = $this->ownerId($userId);
        if ($this->transactions->findActiveForUser($transactionId, $userId) === null) {
            return null;
        }

        $transaction = $this->validator->validateTransaction($input);
        if (!$this->transactions->updateActiveForUser($transactionId, $userId, $transaction)) {
            return null;
        }

        return $this->transactions->findActiveForUser($transactionId, $userId);
    }

    public function softDeleteForUser(int|string $transactionId, int|string $userId): bool
    {
        return $this->transactions->softDeleteForUser(
            $this->transactionId($transactionId),
            $this->ownerId($userId)
        );
    }

    public function restoreForUser(int|string $transactionId, int|string $userId): bool
    {
        return $this->transactions->restoreForUser(
            $this->transactionId($transactionId),
            $this->ownerId($userId)
        );
    }

    /** @return array{transactions: array, total: int, page: int, page_size: int, pages: int, filters: array} */
    public function listActiveForUser(int|string $userId, array $filters = []): array
    {
        return $this->listForUser($userId, $filters, false);
    }

    /** @return array{transactions: array, total: int, page: int, page_size: int, pages: int, filters: array} */
    public function listDeletedForUser(int|string $userId, array $filters = []): array
    {
        return $this->listForUser($userId, $filters, true);
    }

    /** @return array{income_total: string, expense_total: string, net_flow: string} */
    public function monthlySummaryForUser(int|string $userId, mixed $month): array
    {
        $bounds = $this->validator->validateMonth($month);

        return $this->transactions->monthlySummaryForUser(
            $this->ownerId($userId),
            $bounds['month_start'],
            $bounds['next_month_start']
        );
    }

    /** @return list<array{category_code: string, amount_total: string}> */
    public function monthlyExpenseByCategoryForUser(int|string $userId, mixed $month): array
    {
        $bounds = $this->validator->validateMonth($month);

        return $this->transactions->monthlyExpenseByCategoryForUser(
            $this->ownerId($userId),
            $bounds['month_start'],
            $bounds['next_month_start']
        );
    }

    private function listForUser(int|string $userId, array $filters, bool $deleted): array
    {
        $userId = $this->ownerId($userId);
        $options = $this->validator->validateListOptions($filters);
        $total = $deleted
            ? $this->transactions->countDeletedForUser($userId, $options)
            : $this->transactions->countActiveForUser($userId, $options);
        $items = $deleted
            ? $this->transactions->listDeletedForUser($userId, $options)
            : $this->transactions->listActiveForUser($userId, $options);

        return [
            'transactions' => $items,
            'total' => $total,
            'page' => $options['page'],
            'page_size' => $options['page_size'],
            'pages' => max(1, intdiv($total + $options['page_size'] - 1, $options['page_size'])),
            'filters' => [
                'search' => $options['search'],
                'type' => $options['type'],
                'category_code' => $options['category_code'],
                'month' => $options['month'],
                'date_from' => $options['date_from'],
                'date_to' => $options['date_to'],
            ],
        ];
    }

    private function ownerId(int|string $userId): int|string
    {
        $normalized = UnsignedBigIntId::normalize($userId);
        if ($normalized === null) {
            throw new InvalidArgumentException('Authenticated user ID is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }

    private function transactionId(int|string $transactionId): string
    {
        $normalized = UnsignedBigIntId::normalize($transactionId);
        if ($normalized === null) {
            throw new InvalidArgumentException('Transaction ID is invalid.');
        }

        return $normalized;
    }
}
