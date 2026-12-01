<?php

declare(strict_types=1);

use App\Controllers\NoteController;
use App\Core\Request;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Middleware\AuthMiddleware;
use App\Models\Note;
use App\Models\UserPreferences;
use App\Services\AuthService;
use App\Services\NoteService;
use App\Services\UserPreferencesService;
use App\Validators\NoteValidator;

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

function expectNoteController(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class InMemoryControllerNote extends Note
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
        return array_values(array_filter(
            $this->records,
            static fn (array $note): bool => $note['user_id'] === $userId
        ));
    }

    public function countForUser(int|string $userId, array $options = []): int
    {
        return count($this->listForUser($userId, $options));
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

final class ControllerNoteAuth extends AuthService
{
    public function __construct(private readonly ?array $currentUser)
    {
    }

    public function user(): ?array
    {
        return $this->currentUser;
    }
}

final class ControllerNotePreferences extends UserPreferences
{
    public function __construct()
    {
    }

    public function findForUser(int|string $userId): ?array
    {
        return null;
    }
}

$model = new InMemoryControllerNote();
$model->createForUser(2, ['title' => 'Private', 'body' => '<script>alert(1)</script>', 'category' => null]);
$auth = new ControllerNoteAuth(['id' => 1, 'name' => 'Owner', 'role' => 'regular_user']);
$preferences = new UserPreferencesService(new ControllerNotePreferences());
$controller = new NoteController($auth, new NoteService($model, new NoteValidator()), $preferences);

$_SESSION = ['csrf_token' => 'valid-token'];
$_GET = [];
$_POST = [];
$index = $controller->index(new Request('GET', '/notes'));
expectNoteController($index->statusCode() === 200, 'Authenticated Notes list did not render.');
expectNoteController(!str_contains($index->content(), 'Private'), 'Notes list exposed another user note.');

$notFoundShow = $controller->show(new Request('GET', '/notes/1', ['note' => '1']));
$notFoundEdit = $controller->edit(new Request('GET', '/notes/1/edit', ['note' => '1']));
expectNoteController($notFoundShow->statusCode() === 404, 'Cross-user detail did not return 404.');
expectNoteController($notFoundEdit->statusCode() === 404, 'Cross-user edit did not return 404.');

$_POST = ['_token' => 'valid-token', 'title' => 'Attempt', 'body' => 'Changed'];
$notFoundUpdate = $controller->update(new Request('POST', '/notes/1', ['note' => '1']));
$notFoundDelete = $controller->delete(new Request('POST', '/notes/1/delete', ['note' => '1']));
$_POST = ['_token' => 'valid-token', 'is_pinned' => '1'];
$notFoundPin = $controller->pin(new Request('POST', '/notes/1/pin', ['note' => '1']));
expectNoteController($notFoundUpdate->statusCode() === 404, 'Cross-user update did not return 404.');
expectNoteController($notFoundDelete->statusCode() === 404, 'Cross-user delete did not return 404.');
expectNoteController($notFoundPin->statusCode() === 404, 'Cross-user pin did not return 404.');
expectNoteController($model->records[1]['title'] === 'Private', 'Cross-user mutation changed another user note.');

$_POST = ['_token' => 'invalid-token', 'title' => 'Blocked', 'body' => 'Blocked'];
$recordCount = count($model->records);
$invalidCsrf = $controller->store(new Request('POST', '/notes'));
expectNoteController($invalidCsrf->statusCode() === 419, 'Invalid CSRF token was accepted.');
expectNoteController(count($model->records) === $recordCount, 'Invalid CSRF request created a note.');
$_POST = ['_token' => 'invalid-token', 'title' => 'Blocked', 'body' => 'Blocked'];
$invalidUpdateCsrf = $controller->update(new Request('POST', '/notes/1', ['note' => '1']));
$_POST = ['_token' => 'invalid-token'];
$invalidDeleteCsrf = $controller->delete(new Request('POST', '/notes/1/delete', ['note' => '1']));
$_POST = ['_token' => 'invalid-token', 'is_pinned' => '1'];
$invalidPinCsrf = $controller->pin(new Request('POST', '/notes/1/pin', ['note' => '1']));
expectNoteController(
    $invalidUpdateCsrf->statusCode() === 419
        && $invalidDeleteCsrf->statusCode() === 419
        && $invalidPinCsrf->statusCode() === 419,
    'An invalid CSRF token was accepted by an update, delete, or pin endpoint.'
);
expectNoteController(count($model->records) === $recordCount, 'Invalid CSRF requests mutated Notes data.');

$_POST = [
    '_token' => 'valid-token',
    'title' => '  Owned note  ',
    'body' => "Safe body\n<script>alert(2)</script>",
    'category' => 'Personal',
    'user_id' => '2',
];
$created = $controller->store(new Request('POST', '/notes'));
expectNoteController($created->statusCode() === 302, 'Valid note creation did not redirect.');
expectNoteController($created->header('Location') === '/notes/2', 'Create redirect did not select the new note.');
expectNoteController($model->records[2]['user_id'] === 1, 'Controller trusted submitted user_id.');

$show = $controller->show(new Request('GET', '/notes/2', ['note' => '2']));
expectNoteController($show->statusCode() === 200, 'Owner could not view the created note.');
expectNoteController(str_contains($show->content(), '&lt;script&gt;alert(2)&lt;/script&gt;'), 'Plain-text body was not HTML-escaped.');
expectNoteController(!str_contains($show->content(), '<script>alert(2)</script>'), 'Raw note HTML was rendered.');

$_POST = ['_token' => 'valid-token', 'is_pinned' => '1'];
$pinned = $controller->pin(new Request('POST', '/notes/2/pin', ['note' => '2']));
expectNoteController($pinned->statusCode() === 302 && $model->records[2]['is_pinned'] === 1, 'Owner could not pin a note.');

$_POST = ['_token' => 'valid-token'];
$deleted = $controller->delete(new Request('POST', '/notes/2/delete', ['note' => '2']));
expectNoteController($deleted->statusCode() === 302 && !isset($model->records[2]), 'Owner could not delete a note.');

$unauthenticated = new ControllerNoteAuth(null);
$middleware = new AuthMiddleware($unauthenticated);
$redirected = $middleware->handle(new Request('GET', '/notes'), static fn (): Response => Response::html('should not run'));
expectNoteController($redirected->statusCode() === 302 && $redirected->header('Location') === '/login', 'Unauthenticated request was not redirected.');

fwrite(STDOUT, "Notes controller tests passed with in-memory dependencies.\n");
