<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\UnsignedBigIntId;
use App\Models\Note;
use App\Validators\NoteValidator;
use InvalidArgumentException;

final class NoteService
{
    public function __construct(
        private readonly Note $notes,
        private readonly NoteValidator $validator
    ) {
    }

    public function createForUser(int|string $userId, array $input): int
    {
        $userId = $this->ownerId($userId);

        return $this->notes->createForUser($userId, $this->validator->validate($input));
    }

    public function findForUser(int $noteId, int|string $userId): ?array
    {
        return $this->notes->findForUser($this->noteId($noteId), $this->ownerId($userId));
    }

    /**
     * @return array{notes: array, total: int, page: int, page_size: int, pages: int, filters: array}
     */
    public function listForUser(int|string $userId, array $filters = []): array
    {
        $userId = $this->ownerId($userId);
        $options = $this->validator->validateListOptions($filters);
        $total = $this->notes->countForUser($userId, $options);

        return [
            'notes' => $this->notes->listForUser($userId, $options),
            'total' => $total,
            'page' => $options['page'],
            'page_size' => $options['page_size'],
            'pages' => max(1, (int) ceil($total / $options['page_size'])),
            'filters' => [
                'search' => $options['search'],
                'category' => $options['category'],
                'sort' => $options['sort'],
                'direction' => $options['direction'],
            ],
        ];
    }

    public function updateForUser(int $noteId, int|string $userId, array $input): ?array
    {
        $noteId = $this->noteId($noteId);
        $userId = $this->ownerId($userId);
        if ($this->notes->findForUser($noteId, $userId) === null) {
            return null;
        }

        $this->notes->updateForUser($noteId, $userId, $this->validator->validate($input));

        return $this->notes->findForUser($noteId, $userId);
    }

    public function deleteForUser(int $noteId, int|string $userId): bool
    {
        return $this->notes->deleteForUser($this->noteId($noteId), $this->ownerId($userId));
    }

    public function setPinnedForUser(int $noteId, int|string $userId, mixed $pinned): ?bool
    {
        $noteId = $this->noteId($noteId);
        $userId = $this->ownerId($userId);
        if ($this->notes->findForUser($noteId, $userId) === null) {
            return null;
        }

        $isPinned = $this->validator->validatePinned($pinned);

        return $this->notes->setPinnedForUser($noteId, $userId, $isPinned) ? $isPinned : null;
    }

    private function ownerId(int|string $userId): int|string
    {
        $normalized = UnsignedBigIntId::normalize($userId);
        if ($normalized === null) {
            throw new InvalidArgumentException('Authenticated user ID is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }

    private function noteId(int $noteId): int
    {
        if ($noteId < 1) {
            throw new InvalidArgumentException('Note ID is invalid.');
        }

        return $noteId;
    }
}
