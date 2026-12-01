<?php

declare(strict_types=1);

use App\Models\Note;
use App\Services\NoteService;
use App\Validators\NoteValidator;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectNote(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectInvalidNote(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException) {
        return;
    }

    throw new RuntimeException($message);
}

final class InMemoryNote extends Note
{
    /** @var array<int, array> */
    public array $records = [];
    private int $nextId = 1;

    public function __construct()
    {
    }

    public function createForUser(int|string $userId, array $note): int
    {
        $id = $this->nextId++;
        $this->records[$id] = [
            'id' => $id,
            'user_id' => $userId,
            ...$note,
            'is_pinned' => 0,
            'created_at' => '2026-11-27 00:00:00',
            'updated_at' => '2026-11-27 00:00:00',
        ];

        return $id;
    }

    public function findForUser(int $noteId, int|string $userId): ?array
    {
        $note = $this->records[$noteId] ?? null;

        return $note !== null && $note['user_id'] === $userId ? $note : null;
    }

    public function listForUser(int|string $userId, array $options): array
    {
        $records = array_values(array_filter(
            $this->records,
            static function (array $note) use ($userId, $options): bool {
                if ($note['user_id'] !== $userId) {
                    return false;
                }
                if (($options['category'] ?? null) !== null && $note['category'] !== $options['category']) {
                    return false;
                }
                if (($options['search'] ?? null) !== null
                    && !str_contains($note['title'] . ' ' . $note['body'], $options['search'])) {
                    return false;
                }

                return true;
            }
        ));
        $sort = $options['sort'];
        $direction = $options['direction'] === 'asc' ? 1 : -1;
        usort($records, static function (array $left, array $right) use ($sort, $direction): int {
            $comparison = strcmp($left[$sort], $right[$sort]);

            return $comparison === 0
                ? ($right['id'] <=> $left['id'])
                : $comparison * $direction;
        });

        return array_slice($records, $options['offset'], $options['page_size']);
    }

    public function countForUser(int|string $userId, array $options = []): int
    {
        return count($this->listForUser($userId, [
            'search' => $options['search'] ?? null,
            'category' => $options['category'] ?? null,
            'sort' => 'updated_at',
            'direction' => 'desc',
            'page_size' => 100000,
            'offset' => 0,
        ]));
    }

    public function updateForUser(int $noteId, int|string $userId, array $note): void
    {
        if ($this->findForUser($noteId, $userId) !== null) {
            $this->records[$noteId] = [...$this->records[$noteId], ...$note];
        }
    }

    public function deleteForUser(int $noteId, int|string $userId): bool
    {
        if ($this->findForUser($noteId, $userId) === null) {
            return false;
        }

        unset($this->records[$noteId]);

        return true;
    }

    public function setPinnedForUser(int $noteId, int|string $userId, bool $isPinned): bool
    {
        if ($this->findForUser($noteId, $userId) === null) {
            return false;
        }

        $this->records[$noteId]['is_pinned'] = $isPinned ? 1 : 0;

        return true;
    }
}

$validator = new NoteValidator();
$validated = $validator->validate([
    'user_id' => 999,
    'title' => '  Plan  ',
    'body' => "  Line one\nLine two  ",
    'category' => '  Personal  ',
]);
expectNote($validated === [
    'title' => 'Plan',
    'body' => "  Line one\nLine two  ",
    'category' => 'Personal',
], 'Note fields were not normalized or unexpected ownership data was retained.');

$validator->validate(['title' => str_repeat('é', 180), 'body' => str_repeat('界', 100000)]);
$validator->validate([
    'title' => 'Title',
    'body' => 'Body',
    'category' => str_repeat('é', 80),
]);
expectInvalidNote(
    static fn () => $validator->validate(['title' => str_repeat('é', 181), 'body' => 'Text']),
    'A title above 180 Unicode characters was accepted.'
);
expectInvalidNote(
    static fn () => $validator->validate(['title' => 'Title', 'body' => str_repeat('界', 100001)]),
    'A body above 100,000 Unicode characters was accepted.'
);
expectInvalidNote(static fn () => $validator->validate(['title' => ' ', 'body' => 'Body']), 'An empty title was accepted.');
expectInvalidNote(static fn () => $validator->validate(['title' => 'Title']), 'A missing body was accepted.');
expectInvalidNote(static fn () => $validator->validate(['title' => 'Title', 'body' => " \n "]), 'A blank body was accepted.');
expectInvalidNote(static fn () => $validator->validate(['title' => ['Title'], 'body' => 'Body']), 'An array title was accepted.');
expectInvalidNote(static fn () => $validator->validate(['title' => 'Title', 'body' => ['Body']]), 'An array body was accepted.');
expectInvalidNote(
    static fn () => $validator->validate(['title' => 'Title', 'body' => 'Body', 'category' => ['Work']]),
    'An array category was accepted.'
);
expectInvalidNote(
    static fn () => $validator->validate(['title' => 'Title', 'body' => 'Body', 'category' => str_repeat('x', 81)]),
    'A category above 80 characters was accepted.'
);
expectInvalidNote(
    static fn () => $validator->validate(['title' => 'Title', 'body' => 'Body', 'category' => str_repeat('é', 81)]),
    'A category above 80 Unicode characters was accepted.'
);
expectInvalidNote(
    static fn () => $validator->validate(['title' => (object) ['value' => 'Title'], 'body' => 'Body']),
    'An object title was accepted.'
);
expectNote(
    $validator->validate(['title' => 'Title', 'body' => '<script>alert(1)</script>'])['body'] === '<script>alert(1)</script>',
    'Plain-text note content was unexpectedly rewritten.'
);

$filters = $validator->validateListOptions([
    'search' => str_repeat('q', 100),
    'category' => ' Work ',
    'sort' => 'created_at',
    'direction' => 'asc',
    'page' => '3',
    'page_size' => '20',
]);
expectNote($filters['offset'] === 40 && $filters['page'] === 3, 'Pagination offset was calculated incorrectly.');
expectNote($filters['category'] === 'Work' && $filters['sort'] === 'created_at', 'List filters were not normalized.');
expectNote($validator->validateListOptions(['page' => 1000000, 'page_size' => 100])['offset'] === 99999900, 'Maximum valid pagination was rejected.');
expectInvalidNote(static fn () => $validator->validateListOptions(['search' => ['term']]), 'An array search query was accepted.');
expectInvalidNote(static fn () => $validator->validateListOptions(['search' => str_repeat('q', 101)]), 'An overlong search query was accepted.');
expectInvalidNote(static fn () => $validator->validateListOptions(['sort' => 'updated_at DESC; DROP TABLE notes']), 'An unallowlisted sort was accepted.');
expectInvalidNote(static fn () => $validator->validateListOptions(['direction' => 'sideways']), 'An unallowlisted direction was accepted.');
expectInvalidNote(static fn () => $validator->validateListOptions(['page' => '0']), 'A zero page was accepted.');
expectInvalidNote(static fn () => $validator->validateListOptions(['page' => '1000001']), 'An unbounded page was accepted.');
expectInvalidNote(static fn () => $validator->validateListOptions(['page_size' => '101']), 'An oversized page size was accepted.');
expectInvalidNote(static fn () => $validator->validateListOptions(['category' => ['Work']]), 'An array category filter was accepted.');
expectNote($validator->validatePinned('1') && !$validator->validatePinned('0'), 'Pin state values were not parsed correctly.');
expectInvalidNote(static fn () => $validator->validatePinned(['1']), 'An array pin state was accepted.');

$model = new InMemoryNote();
$service = new NoteService($model, $validator);
$firstId = $service->createForUser(7, [
    'user_id' => 999,
    'title' => '  First note  ',
    'body' => 'Searchable body',
    'category' => 'Work',
]);
$first = $service->findForUser($firstId, 7);
expectNote($first !== null && $first['user_id'] === 7, 'Create trusted submitted ownership data.');
expectNote($service->findForUser($firstId, 8) === null, 'A different user read a private note.');
expectNote(
    $service->updateForUser($firstId, 8, ['title' => 'Changed', 'body' => 'Body']) === null,
    'A different user updated a private note.'
);
expectNote(!$service->deleteForUser($firstId, 8), 'A different user deleted a private note.');
expectNote($service->setPinnedForUser($firstId, 8, '1') === null, 'A different user pinned a private note.');

$service->createForUser(8, ['title' => 'Other user', 'body' => 'Searchable body']);
$listing = $service->listForUser(7, [
    'search' => 'Searchable',
    'category' => 'Work',
    'sort' => 'updated_at',
    'direction' => 'desc',
    'page' => 1,
    'page_size' => 10,
]);
expectNote($listing['total'] === 1 && count($listing['notes']) === 1, 'List results were not filtered by owner and category.');
expectNote($service->setPinnedForUser($firstId, 7, '1') === true, 'Owner could not pin a note.');
expectNote($service->findForUser($firstId, 7)['is_pinned'] === 1, 'Pin state was not saved.');
expectNote($service->setPinnedForUser($firstId, 7, '0') === false, 'Owner could not unpin a note.');
expectNote($service->findForUser($firstId, 7)['is_pinned'] === 0, 'Unpin state was not saved.');

$updated = $service->updateForUser($firstId, 7, [
    'title' => 'Updated note',
    'body' => 'Updated body',
    'category' => null,
    'user_id' => 8,
]);
expectNote($updated !== null && $updated['user_id'] === 7 && $updated['title'] === 'Updated note', 'Owner update failed or changed ownership.');
expectNote($service->deleteForUser($firstId, 7), 'Owner could not delete a note.');
expectNote($service->findForUser($firstId, 7) === null, 'Deleted note remained available.');

$migration = require dirname(__DIR__) . '/database/migrations/20261127_003_create_notes.php';
expectNote($migration['name'] === '20261127_003_create_notes', 'Notes migration name is incorrect.');
expectNote(is_callable($migration['up']), 'Notes migration does not expose the expected up callback.');
$schema = $migration['schema']['notes'];
expectNote($schema['table']['engine'] === 'InnoDB', 'Notes table engine metadata is incorrect.');
expectNote($schema['table']['collation'] === 'utf8mb4_0900_ai_ci', 'Notes collation does not match the existing migration convention.');
expectNote(
    $schema['columns']['title']['type'] === 'varchar(180)'
        && $schema['columns']['body']['type'] === 'mediumtext'
        && $schema['columns']['category']['type'] === 'varchar(80)'
        && $schema['columns']['is_pinned']['type'] === 'tinyint(1)'
        && $schema['columns']['is_pinned']['default'] === '0',
    'Notes columns do not match the approved schema.'
);
expectNote(
    isset(
        $schema['indexes']['notes_user_updated_index'],
        $schema['indexes']['notes_user_created_index'],
        $schema['indexes']['notes_user_category_updated_index']
    ),
    'A required owner/date/category index is missing.'
);
expectNote(
    $schema['foreign_keys']['notes_user_fk']['on_delete'] === 'CASCADE'
        && $schema['foreign_keys']['notes_user_fk']['on_update'] === 'RESTRICT',
    'Notes ownership foreign-key behavior is incorrect.'
);

fwrite(STDOUT, "Notes foundation tests passed.\n");
