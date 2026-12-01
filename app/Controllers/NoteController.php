<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Helpers\Flash;
use App\Services\AuthService;
use App\Services\NoteService;
use App\Services\UserPreferencesService;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use UnexpectedValueException;

final class NoteController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly NoteService $notes,
        private readonly UserPreferencesService $preferences
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->user();
        try {
            $listing = $this->notes->listForUser($user['id'], $this->filters($request));
        } catch (InvalidArgumentException $exception) {
            Flash::put('error', $exception->getMessage());

            return Response::redirect('/notes');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('list notes', $exception);
            $content = $this->render('notes/error', [
                'message' => 'Notes could not be loaded. Try again.',
                'returnUrl' => '/notes',
            ]);

            return $this->layout('Notes unavailable | LifeDesk', $content, $user, 503);
        }

        $content = $this->render('notes/index', [
            'listing' => $listing,
            'filters' => $listing['filters'],
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
            'csrfToken' => Csrf::token(),
        ]);

        return $this->layout('Notes | LifeDesk', $content, $user);
    }

    public function create(Request $request): Response
    {
        $user = $this->user();
        $content = $this->render('notes/create', [
            'note' => $this->oldNote(['title' => '', 'body' => '', 'category' => '']),
            'error' => Flash::pull('error'),
            'csrfToken' => Csrf::token(),
        ]);

        return $this->layout('Create note | LifeDesk', $content, $user);
    }

    public function store(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        $user = $this->user();
        try {
            $noteId = $this->notes->createForUser($user['id'], $this->input($request));
            Flash::put('success', 'Note created.');

            return Response::redirect('/notes/' . $noteId);
        } catch (InvalidArgumentException $exception) {
            $this->rememberInput($request, $exception->getMessage());

            return Response::redirect('/notes/create');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('create note', $exception);
            $this->rememberInput($request, 'Note could not be saved. Check the form and try again.');

            return Response::redirect('/notes/create');
        }
    }

    public function show(Request $request): Response
    {
        $user = $this->user();
        $noteId = $this->routeNoteId($request);
        if ($noteId === null) {
            return Response::notFound();
        }

        try {
            $note = $this->notes->findForUser($noteId, $user['id']);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('load note', $exception);
            $content = $this->render('notes/error', [
                'message' => 'This note could not be loaded. Return to the notes list.',
                'returnUrl' => '/notes',
            ]);

            return $this->layout('Note unavailable | LifeDesk', $content, $user, 503);
        }
        if ($note === null) {
            return Response::notFound();
        }

        $content = $this->render('notes/show', [
            'note' => $note,
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
            'csrfToken' => Csrf::token(),
        ]);

        return $this->layout('View note | LifeDesk', $content, $user);
    }

    public function edit(Request $request): Response
    {
        $user = $this->user();
        $noteId = $this->routeNoteId($request);
        if ($noteId === null) {
            return Response::notFound();
        }

        try {
            $note = $this->notes->findForUser($noteId, $user['id']);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('load note for editing', $exception);
            $content = $this->render('notes/error', [
                'message' => 'This note could not be loaded. Return to the notes list.',
                'returnUrl' => '/notes',
            ]);

            return $this->layout('Note unavailable | LifeDesk', $content, $user, 503);
        }
        if ($note === null) {
            return Response::notFound();
        }

        $content = $this->render('notes/edit', [
            'note' => $this->oldNote($note),
            'error' => Flash::pull('error'),
            'csrfToken' => Csrf::token(),
        ]);

        return $this->layout('Edit note | LifeDesk', $content, $user);
    }

    public function update(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        $noteId = $this->routeNoteId($request);
        if ($noteId === null) {
            return Response::notFound();
        }

        $user = $this->user();
        try {
            if ($this->notes->updateForUser($noteId, $user['id'], $this->input($request)) === null) {
                return Response::notFound();
            }
            Flash::put('success', 'Note updated.');

            return Response::redirect('/notes/' . $noteId);
        } catch (InvalidArgumentException $exception) {
            $this->rememberInput($request, $exception->getMessage());

            return Response::redirect('/notes/' . $noteId . '/edit');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('update note', $exception);
            $this->rememberInput($request, 'Note could not be updated. Check the form and try again.');

            return Response::redirect('/notes/' . $noteId . '/edit');
        }
    }

    public function delete(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        $noteId = $this->routeNoteId($request);
        if ($noteId === null) {
            return Response::notFound();
        }

        $user = $this->user();
        try {
            if (!$this->notes->deleteForUser($noteId, $user['id'])) {
                return Response::notFound();
            }
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('delete note', $exception);
            Flash::put('error', 'Note could not be deleted. Try again.');

            return Response::redirect('/notes');
        }

        Flash::put('success', 'Note deleted.');

        return Response::redirect('/notes');
    }

    public function pin(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        $noteId = $this->routeNoteId($request);
        if ($noteId === null) {
            return Response::notFound();
        }

        $user = $this->user();
        try {
            $isPinned = $this->notes->setPinnedForUser(
                $noteId,
                $user['id'],
                $request->input('is_pinned')
            );
            if ($isPinned === null) {
                return Response::notFound();
            }
            Flash::put('success', $isPinned ? 'Note pinned.' : 'Note unpinned.');

            return Response::redirect('/notes/' . $noteId);
        } catch (InvalidArgumentException $exception) {
            Flash::put('error', $exception->getMessage());

            return Response::redirect('/notes/' . $noteId);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('change note pin state', $exception);
            Flash::put('error', 'Note pin state could not be changed. Try again.');

            return Response::redirect('/notes/' . $noteId);
        }
    }

    private function layout(string $title, string $content, array $user, int $statusCode = 200): Response
    {
        try {
            $preferences = $this->preferences->forUser($user['id']);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('load Notes page preferences', $exception);

            return Response::html('Workspace preferences could not be loaded. Try again later.', 500);
        }

        return Response::html($this->render('layouts/app', [
            'pageTitle' => $title,
            'content' => $content,
            'user' => $user,
            'csrfToken' => Csrf::token(),
            'themePreference' => $preferences['theme'],
            'currentPage' => 'Notes',
        ]), $statusCode);
    }

    private function user(): array
    {
        return $this->auth->user() ?? throw new RuntimeException('Authenticated Notes route has no user.');
    }

    private function csrf(Request $request): ?Response
    {
        $token = $request->input('_token');

        return Csrf::validate(is_string($token) ? $token : null)
            ? null
            : Response::html('Invalid request token.', 419);
    }

    private function routeNoteId(Request $request): ?int
    {
        $value = $request->route('note');

        return is_string($value) && ctype_digit($value) && (int) $value > 0
            ? (int) $value
            : null;
    }

    private function input(Request $request): array
    {
        return [
            'title' => $request->input('title'),
            'body' => $request->input('body'),
            'category' => $request->input('category'),
        ];
    }

    private function filters(Request $request): array
    {
        return [
            'search' => $request->query('q'),
            'category' => $request->query('category'),
            'sort' => $request->query('sort'),
            'direction' => $request->query('direction'),
            'page' => $request->query('page', 1),
            'page_size' => $request->query('page_size', 20),
        ];
    }

    private function rememberInput(Request $request, string $error): void
    {
        $input = [];
        foreach ($this->input($request) as $key => $value) {
            $input[$key] = is_string($value) ? $value : '';
        }
        Flash::put('note_old', $input);
        Flash::put('error', $error);
    }

    private function oldNote(array $fallback): array
    {
        $old = Flash::pull('note_old', []);
        if (!is_array($old)) {
            return $fallback;
        }

        foreach (['title', 'body', 'category'] as $field) {
            if (isset($old[$field]) && is_string($old[$field])) {
                $fallback[$field] = $old[$field];
            }
        }

        return $fallback;
    }

    private function render(string $view, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require BASE_PATH . '/resources/views/' . $view . '.php';

        return (string) ob_get_clean();
    }

    private function logDatabaseFailure(string $operation, PDOException | UnexpectedValueException $exception): void
    {
        error_log(sprintf(
            '[LifeDesk] Unable to %s (%s, code %s).',
            $operation,
            get_class($exception),
            (string) $exception->getCode()
        ));
    }
}
