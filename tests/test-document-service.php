<?php

declare(strict_types=1);

use App\Models\Document;
use App\Services\DocumentService;
use App\Validators\DocumentValidator;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectDocumentService(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class InMemoryServiceDocument extends Document
{
    /** @var array<int, array> */
    public array $records = [];
    private int $nextId = 1;

    public function __construct()
    {
    }

    public function createForUser(int|string $userId, array $document): int|string
    {
        $id = $this->nextId++;
        $this->records[$id] = [
            'id' => $id,
            'user_id' => $userId,
            ...$document,
            'is_pinned' => 0,
            'created_at' => '2026-11-27 00:00:00',
            'updated_at' => '2026-11-27 00:00:00',
        ];

        return $id;
    }

    public function findForUser(int|string $documentId, int|string $userId): ?array
    {
        $document = $this->records[(int) $documentId] ?? null;

        return $document !== null && (string) $document['user_id'] === (string) $userId
            ? $document
            : null;
    }

    public function listForUser(int|string $userId, array $options): array
    {
        $records = array_values(array_filter(
            $this->records,
            fn (array $document): bool => $this->matches($document, $userId, $options)
        ));
        usort($records, static function (array $left, array $right): int {
            $pinned = (int) $right['is_pinned'] <=> (int) $left['is_pinned'];

            return $pinned !== 0 ? $pinned : ((int) $right['id'] <=> (int) $left['id']);
        });

        return array_slice($records, $options['offset'], 20);
    }

    public function countForUser(int|string $userId, array $filters = []): int
    {
        return count(array_filter(
            $this->records,
            fn (array $document): bool => $this->matches($document, $userId, $filters)
        ));
    }

    public function categoriesForUser(int|string $userId): array
    {
        $categories = [];
        $hasUncategorized = false;
        foreach ($this->records as $document) {
            if ((string) $document['user_id'] !== (string) $userId) {
                continue;
            }
            if (!is_string($document['category']) || trim($document['category']) === '') {
                $hasUncategorized = true;
                continue;
            }
            $categories[$document['category']] = true;
        }
        $values = array_keys($categories);
        sort($values);

        return ['categories' => $values, 'has_uncategorized' => $hasUncategorized];
    }

    public function updateForUser(int|string $documentId, int|string $userId, array $document): void
    {
        if ($this->findForUser($documentId, $userId) !== null) {
            $this->records[(int) $documentId] = [...$this->records[(int) $documentId], ...$document];
        }
    }

    public function deleteForUser(int|string $documentId, int|string $userId): bool
    {
        if ($this->findForUser($documentId, $userId) === null) {
            return false;
        }

        unset($this->records[(int) $documentId]);

        return true;
    }

    public function setPinnedForUser(int|string $documentId, int|string $userId, bool $isPinned): bool
    {
        if ($this->findForUser($documentId, $userId) === null) {
            return false;
        }
        $this->records[(int) $documentId]['is_pinned'] = $isPinned ? 1 : 0;

        return true;
    }

    private function matches(array $document, int|string $userId, array $filters): bool
    {
        if ((string) $document['user_id'] !== (string) $userId) {
            return false;
        }
        if (($filters['uncategorized'] ?? false) === true) {
            if (is_string($document['category']) && trim($document['category']) !== '') {
                return false;
            }
        } elseif (($filters['category'] ?? null) !== null && $document['category'] !== $filters['category']) {
            return false;
        }
        if (($filters['search'] ?? null) !== null
            && !str_contains($document['title'] . ' ' . $document['content'], $filters['search'])) {
            return false;
        }

        return true;
    }
}

$model = new InMemoryServiceDocument();
$service = new DocumentService($model, new DocumentValidator());
$ownerId = '18446744073709551615';
$id = $service->createForUser($ownerId, [
    'title' => 'Private guide',
    'content' => 'Setup',
    'category' => null,
    'user_id' => '4',
]);
expectDocumentService($id === 1, 'Service did not return the model ID.');
expectDocumentService(
    $model->records[1]['user_id'] === $ownerId,
    'Service accepted a submitted user_id instead of the trusted owner.'
);
expectDocumentService(
    $service->findForUser($id, $ownerId) !== null
        && $service->findForUser($id, 4) === null
        && count($service->listForUser($ownerId)) === 1,
    'Service did not keep document reads scoped to the owner.'
);
expectDocumentService(
    $service->updateForUser($id, 4, ['title' => 'Changed', 'content' => 'Changed', 'category' => null]) === null
        && $model->records[1]['title'] === 'Private guide',
    'Service allowed a different user to update the document.'
);
expectDocumentService(
    !$service->deleteForUser($id, 4) && isset($model->records[1]),
    'Service allowed a different user to delete the document.'
);

$updated = $service->updateForUser($id, $ownerId, [
    'title' => 'Updated guide',
    'content' => 'Updated setup',
    'category' => 'Work',
]);
expectDocumentService(
    $updated !== null && $updated['title'] === 'Updated guide',
    'Owner could not update a document.'
);

$model->records[2] = [
    'id' => 2,
    'user_id' => 4,
    'title' => 'Private category',
    'content' => 'Secret',
    'category' => 'Other account',
    'is_pinned' => 0,
    'created_at' => '2026-11-27 00:00:00',
    'updated_at' => '2026-11-27 00:00:00',
];
$model->records[3] = [
    'id' => 3,
    'user_id' => $ownerId,
    'title' => 'Uncategorized guide',
    'content' => 'Loose reference',
    'category' => '',
    'is_pinned' => 0,
    'created_at' => '2026-11-27 00:00:00',
    'updated_at' => '2026-11-27 00:00:00',
];
$listing = $service->listForUserWithFilters($ownerId, [
    'search' => 'Updated',
    'category' => 'category:Work',
]);
expectDocumentService(
    $listing['total'] === 1
        && count($listing['documents']) === 1
        && $listing['documents'][0]['title'] === 'Updated guide'
        && $listing['categories'] === ['Work']
        && $listing['has_uncategorized'],
    'Combined search and category results or category options were not restricted to the owner.'
);
expectDocumentService(
    $service->listForUserWithFilters($ownerId, [
        'search' => 'setup',
        'category' => 'category:Work',
    ])['total'] === 1,
    'Search did not match document content.'
);
expectDocumentService(
    $service->listForUserWithFilters($ownerId, ['category' => 'uncategorized'])['documents'][0]['title'] === 'Uncategorized guide',
    'The uncategorized filter did not include documents with an empty category.'
);

$createdAt = $model->records[1]['created_at'];
$content = $model->records[1]['content'];
expectDocumentService(
    $service->setPinnedForUser($id, 4, '1') === null && $model->records[1]['is_pinned'] === 0,
    'A different user pinned a private document.'
);
expectDocumentService(
    $service->setPinnedForUser($id, $ownerId, '1') === true
        && $model->records[1]['is_pinned'] === 1
        && $model->records[1]['created_at'] === $createdAt
        && $model->records[1]['content'] === $content,
    'Owner pinning failed or changed document content or its creation timestamp.'
);
expectDocumentService(
    $service->listForUserWithFilters($ownerId, [])['documents'][0]['title'] === 'Updated guide',
    'Pinned documents were not returned before unpinned documents.'
);
expectDocumentService(
    $service->setPinnedForUser($id, $ownerId, '0') === false
        && $model->records[1]['is_pinned'] === 0,
    'Owner could not unpin the document.'
);

expectDocumentService(
    $service->deleteForUser($id, $ownerId) && !isset($model->records[1]),
    'Owner could not permanently delete a document.'
);

fwrite(STDOUT, "Document service ownership tests passed.\n");
