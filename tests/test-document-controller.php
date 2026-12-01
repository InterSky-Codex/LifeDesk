<?php

declare(strict_types=1);

use App\Controllers\DocumentController;
use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Models\Document;
use App\Models\UserPreferences;
use App\Services\AuthService;
use App\Services\DocumentService;
use App\Services\UserPreferencesService;
use App\Validators\DocumentValidator;

require dirname(__DIR__) . '/vendor/autoload.php';

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}
if (!function_exists('h')) {
    function h(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

function expectDocumentController(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class InMemoryControllerDocument extends Document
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
        $documents = array_values(array_filter(
            $this->records,
            fn (array $document): bool => $this->matches($document, $userId, $options)
        ));
        usort($documents, static function (array $left, array $right): int {
            $pinned = (int) ($right['is_pinned'] ?? 0) <=> (int) ($left['is_pinned'] ?? 0);

            return $pinned !== 0 ? $pinned : ((int) $right['id'] <=> (int) $left['id']);
        });

        return array_slice($documents, $options['offset'], 20);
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

final class ControllerDocumentAuth extends AuthService
{
    public function __construct(private readonly ?array $currentUser)
    {
    }

    public function user(): ?array
    {
        return $this->currentUser;
    }
}

final class ControllerDocumentPreferences extends UserPreferences
{
    public function __construct()
    {
    }

    public function findForUser(int|string $userId): ?array
    {
        return null;
    }
}

$model = new InMemoryControllerDocument();
$model->records[9] = [
    'id' => 9,
    'user_id' => 2,
    'title' => 'Another user document',
    'content' => 'Private text',
    'category' => 'Other account',
    'is_pinned' => 0,
    'created_at' => '2026-11-27 00:00:00',
    'updated_at' => '2026-11-27 00:00:00',
];
$auth = new ControllerDocumentAuth(['id' => 1, 'name' => 'Owner', 'role' => 'regular_user']);
$preferences = new UserPreferencesService(new ControllerDocumentPreferences());
$controller = new DocumentController($auth, new DocumentService($model, new DocumentValidator()), $preferences);

$_SESSION = ['csrf_token' => 'valid-token'];
$_GET = [];
$_POST = [];
$index = $controller->index(new Request('GET', '/documentation'));
expectDocumentController(
    $index->statusCode() === 200
        && str_contains($index->content(), '<title>Documentation | LifeDesk</title>')
        && str_contains($index->content(), 'No documents yet')
        && !str_contains($index->content(), 'Another user document')
        && str_contains($index->content(), '/assets/css/documentation.css')
        && str_contains($index->content(), 'Documentation</span>'),
    'Documentation library did not render its empty state, private data, or page integration.'
);

$createPage = $controller->create(new Request('GET', '/documentation/create'));
expectDocumentController(
    $createPage->statusCode() === 200
        && str_contains($createPage->content(), 'name="title"')
        && str_contains($createPage->content(), 'name="content"')
        && str_contains($createPage->content(), 'name="_token"')
        && !str_contains($createPage->content(), 'name="user_id"'),
    'Create form was missing expected fields or exposed an owner input.'
);

$_POST = ['_token' => 'invalid-token', 'title' => 'Blocked', 'content' => 'Blocked'];
$invalidCreate = $controller->store(new Request('POST', '/documentation'));
expectDocumentController(
    $invalidCreate->statusCode() === 419 && $model->records === [9 => $model->records[9]],
    'Invalid CSRF token created a document or changed existing data.'
);

$_POST = [
    '_token' => 'valid-token',
    'title' => '<script>alert(1)</script>',
    'content' => "<img src=x onerror=alert(2)>\nPlain text",
    'category' => '<svg onload=alert(3)>',
    'user_id' => '2',
];
$created = $controller->store(new Request('POST', '/documentation'));
expectDocumentController(
    $created->statusCode() === 302
        && $created->header('Location') === '/documentation/1'
        && $model->records[1]['user_id'] === 1,
    'Valid create did not redirect or used a submitted owner ID.'
);

$listing = $controller->index(new Request('GET', '/documentation'));
expectDocumentController(
    str_contains($listing->content(), '&lt;script&gt;alert(1)&lt;/script&gt;')
        && !str_contains($listing->content(), '<script>alert(1)</script>'),
    'Document title was not escaped in the list.'
);

$show = $controller->show(new Request('GET', '/documentation/1', ['document' => '1']));
expectDocumentController(
    $show->statusCode() === 200
        && str_contains($show->content(), '&lt;script&gt;alert(1)&lt;/script&gt;')
        && str_contains($show->content(), '&lt;img src=x onerror=alert(2)&gt;')
        && str_contains($show->content(), '&lt;svg onload=alert(3)&gt;')
        && !str_contains($show->content(), '<img src=x onerror=alert(2)>'),
    'Document title, category, or content was rendered as active HTML.'
);

$editPage = $controller->edit(new Request('GET', '/documentation/1/edit', ['document' => '1']));
expectDocumentController(
    $editPage->statusCode() === 200
        && str_contains($editPage->content(), 'Save changes')
        && str_contains(
            $editPage->content(),
            'required>&lt;img src=x onerror=alert(2)&gt;'
        ),
    'Owner could not open the edit form or content gained template whitespace.'
);

$foreignShow = $controller->show(new Request('GET', '/documentation/9', ['document' => '9']));
$foreignEdit = $controller->edit(new Request('GET', '/documentation/9/edit', ['document' => '9']));
$foreignDeleteConfirmation = $controller->confirmDelete(
    new Request('GET', '/documentation/9/delete', ['document' => '9'])
);
expectDocumentController(
    $foreignShow->statusCode() === 404
        && $foreignEdit->statusCode() === 404
        && $foreignDeleteConfirmation->statusCode() === 404,
    'Cross-user read, edit, or delete confirmation did not return 404.'
);

$_POST = ['_token' => 'valid-token', 'title' => 'Tampered', 'content' => 'Tampered', 'user_id' => '2'];
$foreignUpdate = $controller->update(new Request('POST', '/documentation/9', ['document' => '9']));
$foreignDelete = $controller->delete(new Request('POST', '/documentation/9/delete', ['document' => '9']));
expectDocumentController(
    $foreignUpdate->statusCode() === 404
        && $foreignDelete->statusCode() === 404
        && $model->records[9]['title'] === 'Another user document'
        && $model->records[9]['user_id'] === 2,
    'Cross-user mutation changed or exposed another user document.'
);

$_POST = ['_token' => 'invalid-token', 'title' => 'Blocked', 'content' => 'Blocked'];
$invalidUpdate = $controller->update(new Request('POST', '/documentation/1', ['document' => '1']));
$invalidDelete = $controller->delete(new Request('POST', '/documentation/1/delete', ['document' => '1']));
expectDocumentController(
    $invalidUpdate->statusCode() === 419
        && $invalidDelete->statusCode() === 419
        && $model->records[1]['title'] === '<script>alert(1)</script>',
    'Invalid CSRF token changed a document.'
);

$_POST = ['_token' => 'valid-token', 'title' => 'Updated title', 'content' => 'Updated body', 'category' => 'Work', 'user_id' => '2'];
$updated = $controller->update(new Request('POST', '/documentation/1', ['document' => '1']));
expectDocumentController(
    $updated->statusCode() === 302
        && $model->records[1]['title'] === 'Updated title'
        && $model->records[1]['user_id'] === 1,
    'Owner update failed or changed the stored owner.'
);

$_GET = ['q' => 'Updated', 'category' => 'category:Work', 'page' => '1'];
$filteredListing = $controller->index(new Request('GET', '/documentation'));
expectDocumentController(
    $filteredListing->statusCode() === 200
        && str_contains($filteredListing->content(), 'value="Updated"')
        && str_contains($filteredListing->content(), 'value="category:Work" selected')
        && str_contains($filteredListing->content(), 'Updated title')
        && !str_contains($filteredListing->content(), 'Other account'),
    'Search and category filters were not retained, escaped, or limited to the current user.'
);

$_POST = [
    '_token' => 'invalid-token',
    'is_pinned' => '1',
    'q' => 'Updated',
    'category' => 'category:Work',
    'page' => '1',
];
$invalidPin = $controller->pin(new Request('POST', '/documentation/1/pin', ['document' => '1']));
expectDocumentController(
    $invalidPin->statusCode() === 419 && $model->records[1]['is_pinned'] === 0,
    'Invalid CSRF token changed a document pin state.'
);

$_POST['_token'] = 'valid-token';
$foreignPin = $controller->pin(new Request('POST', '/documentation/9/pin', ['document' => '9']));
expectDocumentController(
    $foreignPin->statusCode() === 404 && $model->records[9]['is_pinned'] === 0,
    'Cross-user pin attempt changed or exposed another user document.'
);

$createdAt = $model->records[1]['created_at'];
$content = $model->records[1]['content'];
$ownerPin = $controller->pin(new Request('POST', '/documentation/1/pin', ['document' => '1']));
expectDocumentController(
    $ownerPin->statusCode() === 302
        && $ownerPin->header('Location') === '/documentation?q=Updated&category=category%3AWork&page=1'
        && $model->records[1]['is_pinned'] === 1
        && $model->records[1]['created_at'] === $createdAt
        && $model->records[1]['content'] === $content,
    'Owner pin failed, lost active filters, or changed document content or creation time.'
);

$pinnedListing = $controller->index(new Request('GET', '/documentation'));
expectDocumentController(
    str_contains($pinnedListing->content(), '>Pinned</span>')
        && str_contains($pinnedListing->content(), 'aria-label="Unpin Updated title"')
        && str_contains($pinnedListing->content(), 'name="is_pinned" value="0"'),
    'Pinned state or the unpin action was not visible in the library.'
);
$pinnedShow = $controller->show(new Request('GET', '/documentation/1', ['document' => '1']));
expectDocumentController(
    str_contains($pinnedShow->content(), '>Pinned</span>'),
    'Pinned status was not shown on the document detail page.'
);

$_POST['is_pinned'] = '0';
$ownerUnpin = $controller->pin(new Request('POST', '/documentation/1/pin', ['document' => '1']));
expectDocumentController(
    $ownerUnpin->statusCode() === 302 && $model->records[1]['is_pinned'] === 0,
    'Owner could not unpin the document.'
);

$confirmation = $controller->confirmDelete(new Request('GET', '/documentation/1/delete', ['document' => '1']));
expectDocumentController(
    $confirmation->statusCode() === 200
        && str_contains($confirmation->content(), 'This action cannot be undone.')
        && str_contains($confirmation->content(), 'name="_token"')
        && isset($model->records[1]),
    'Delete confirmation was missing or deleted the document on GET.'
);

$_POST = ['_token' => 'valid-token'];
$deleted = $controller->delete(new Request('POST', '/documentation/1/delete', ['document' => '1']));
expectDocumentController(
    $deleted->statusCode() === 302
        && $deleted->header('Location') === '/documentation'
        && !isset($model->records[1]),
    'Owner could not permanently delete a confirmed document.'
);

$invalidId = $controller->show(
    new Request('GET', '/documentation/18446744073709551616', ['document' => '18446744073709551616'])
);
expectDocumentController($invalidId->statusCode() === 404, 'Route accepted an ID above unsigned BIGINT range.');

$middleware = new AuthMiddleware(new ControllerDocumentAuth(null));
$unauthenticated = $middleware->handle(
    new Request('GET', '/documentation'),
    static fn (): Response => Response::html('should not run')
);
expectDocumentController(
    $unauthenticated->statusCode() === 302 && $unauthenticated->header('Location') === '/login',
    'Unauthenticated Documentation request was not redirected to login.'
);

fwrite(STDOUT, "Document controller tests passed with in-memory dependencies.\n");
