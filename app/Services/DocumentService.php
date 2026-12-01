<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\UnsignedBigIntId;
use App\Models\Document;
use App\Validators\DocumentValidator;
use InvalidArgumentException;

final class DocumentService
{
    public function __construct(
        private readonly Document $documents,
        private readonly DocumentValidator $validator
    ) {
    }

    public function createForUser(int|string $userId, array $input): int|string
    {
        $userId = $this->ownerId($userId);

        return $this->documents->createForUser($userId, $this->validator->validate($input));
    }

    public function findForUser(int|string $documentId, int|string $userId): ?array
    {
        return $this->documents->findForUser($this->id($documentId), $this->ownerId($userId));
    }

    public function listForUser(int|string $userId): array
    {
        $userId = $this->ownerId($userId);
        $options = $this->validator->validateListOptions([]);

        return $this->documents->listForUser($userId, $options);
    }

    /** @return array{documents: array, total: int, page: int, page_size: int, pages: int, filters: array, categories: list<string>, has_uncategorized: bool} */
    public function listForUserWithFilters(int|string $userId, array $filters): array
    {
        $userId = $this->ownerId($userId);
        $options = $this->validator->validateListOptions($filters);
        $total = $this->documents->countForUser($userId, $options);
        $categoryOptions = $this->documents->categoriesForUser($userId);

        return [
            'documents' => $this->documents->listForUser($userId, $options),
            'total' => $total,
            'page' => $options['page'],
            'page_size' => 20,
            'pages' => max(1, (int) ceil($total / 20)),
            'filters' => [
                'search' => $options['search'],
                'category' => $options['category'],
                'uncategorized' => $options['uncategorized'],
                'category_selection' => $options['category_selection'],
            ],
            'categories' => $categoryOptions['categories'],
            'has_uncategorized' => $categoryOptions['has_uncategorized'],
        ];
    }

    public function updateForUser(int|string $documentId, int|string $userId, array $input): ?array
    {
        $documentId = $this->id($documentId);
        $userId = $this->ownerId($userId);
        if ($this->documents->findForUser($documentId, $userId) === null) {
            return null;
        }

        $this->documents->updateForUser(
            $documentId,
            $userId,
            $this->validator->validate($input)
        );

        return $this->documents->findForUser($documentId, $userId);
    }

    public function deleteForUser(int|string $documentId, int|string $userId): bool
    {
        return $this->documents->deleteForUser($this->id($documentId), $this->ownerId($userId));
    }

    public function setPinnedForUser(int|string $documentId, int|string $userId, mixed $pinned): ?bool
    {
        $documentId = $this->id($documentId);
        $userId = $this->ownerId($userId);
        if ($this->documents->findForUser($documentId, $userId) === null) {
            return null;
        }

        $isPinned = $this->validator->validatePinned($pinned);

        return $this->documents->setPinnedForUser($documentId, $userId, $isPinned) ? $isPinned : null;
    }

    private function ownerId(int|string $userId): int|string
    {
        $normalized = UnsignedBigIntId::normalize($userId);
        if ($normalized === null) {
            throw new InvalidArgumentException('Authenticated user ID is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }

    private function id(int|string $documentId): int|string
    {
        $normalized = UnsignedBigIntId::normalize($documentId);
        if ($normalized === null) {
            throw new InvalidArgumentException('Document ID is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }
}
