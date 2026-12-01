<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\UnsignedBigIntId;
use App\Helpers\Csrf;
use App\Helpers\Flash;
use App\Services\AuthService;
use App\Services\DocumentService;
use App\Services\UserPreferencesService;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use UnexpectedValueException;

final class DocumentController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly DocumentService $documents,
        private readonly UserPreferencesService $preferences
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->user();
        try {
            $listing = $this->documents->listForUserWithFilters($user['id'], $this->listingFilters($request));
        } catch (InvalidArgumentException $exception) {
            Flash::put('error', $exception->getMessage());

            return Response::redirect('/documentation');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('list documents', $exception);

            return $this->errorPage(
                'Documents unavailable | LifeDesk',
                'Documents could not be loaded. Try again.',
                $user
            );
        }

        $content = $this->render('documentation/index', [
            'listing' => $listing,
            'filters' => $listing['filters'],
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
            'csrfToken' => Csrf::token(),
        ]);

        return $this->layout('Documentation | LifeDesk', $content, $user);
    }

    public function create(Request $request): Response
    {
        $user = $this->user();
        $content = $this->render('documentation/create', [
            'document' => $this->oldDocument(['title' => '', 'content' => '', 'category' => '']),
            'error' => Flash::pull('error'),
            'csrfToken' => Csrf::token(),
        ]);

        return $this->layout('Create document | LifeDesk', $content, $user);
    }

    public function store(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        $user = $this->user();
        try {
            $documentId = $this->documents->createForUser($user['id'], $this->input($request));
            Flash::put('success', 'Document created.');

            return Response::redirect('/documentation/' . $documentId);
        } catch (InvalidArgumentException $exception) {
            $this->rememberInput($request, $exception->getMessage());

            return Response::redirect('/documentation/create');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('create document', $exception);
            $this->rememberInput($request, 'Document could not be saved. Check the form and try again.');

            return Response::redirect('/documentation/create');
        }
    }

    public function show(Request $request): Response
    {
        $user = $this->user();
        $documentId = $this->routeDocumentId($request);
        if ($documentId === null) {
            return Response::notFound();
        }

        try {
            $document = $this->documents->findForUser($documentId, $user['id']);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('load document', $exception);

            return $this->errorPage(
                'Document unavailable | LifeDesk',
                'This document could not be loaded. Return to the library.',
                $user
            );
        }
        if ($document === null) {
            return Response::notFound();
        }

        $content = $this->render('documentation/show', [
            'document' => $document,
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);

        return $this->layout('View document | LifeDesk', $content, $user);
    }

    public function edit(Request $request): Response
    {
        $user = $this->user();
        $documentId = $this->routeDocumentId($request);
        if ($documentId === null) {
            return Response::notFound();
        }

        try {
            $document = $this->documents->findForUser($documentId, $user['id']);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('load document for editing', $exception);

            return $this->errorPage(
                'Document unavailable | LifeDesk',
                'This document could not be loaded. Return to the library.',
                $user
            );
        }
        if ($document === null) {
            return Response::notFound();
        }

        $content = $this->render('documentation/edit', [
            'document' => $this->oldDocument($document),
            'error' => Flash::pull('error'),
            'csrfToken' => Csrf::token(),
            'documentId' => $documentId,
        ]);

        return $this->layout('Edit document | LifeDesk', $content, $user);
    }

    public function update(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        $documentId = $this->routeDocumentId($request);
        if ($documentId === null) {
            return Response::notFound();
        }

        $user = $this->user();
        try {
            if ($this->documents->updateForUser($documentId, $user['id'], $this->input($request)) === null) {
                return Response::notFound();
            }
            Flash::put('success', 'Document updated.');

            return Response::redirect('/documentation/' . $documentId);
        } catch (InvalidArgumentException $exception) {
            $this->rememberInput($request, $exception->getMessage());

            return Response::redirect('/documentation/' . $documentId . '/edit');
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('update document', $exception);
            $this->rememberInput($request, 'Document could not be updated. Check the form and try again.');

            return Response::redirect('/documentation/' . $documentId . '/edit');
        }
    }

    public function confirmDelete(Request $request): Response
    {
        $user = $this->user();
        $documentId = $this->routeDocumentId($request);
        if ($documentId === null) {
            return Response::notFound();
        }

        try {
            $document = $this->documents->findForUser($documentId, $user['id']);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('load document for deletion', $exception);

            return $this->errorPage(
                'Document unavailable | LifeDesk',
                'This document could not be loaded. Return to the library.',
                $user
            );
        }
        if ($document === null) {
            return Response::notFound();
        }

        $content = $this->render('documentation/confirm-delete', [
            'document' => $document,
            'documentId' => $documentId,
            'csrfToken' => Csrf::token(),
        ]);

        return $this->layout('Delete document | LifeDesk', $content, $user);
    }

    public function delete(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        $documentId = $this->routeDocumentId($request);
        if ($documentId === null) {
            return Response::notFound();
        }

        $user = $this->user();
        try {
            if (!$this->documents->deleteForUser($documentId, $user['id'])) {
                return Response::notFound();
            }
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('delete document', $exception);
            Flash::put('error', 'Document could not be deleted. Try again.');

            return Response::redirect('/documentation');
        }

        Flash::put('success', 'Document deleted.');

        return Response::redirect('/documentation');
    }

    public function pin(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }

        $documentId = $this->routeDocumentId($request);
        if ($documentId === null) {
            return Response::notFound();
        }

        $user = $this->user();
        $returnUrl = $this->libraryReturnUrl($request);
        try {
            $isPinned = $this->documents->setPinnedForUser(
                $documentId,
                $user['id'],
                $request->input('is_pinned')
            );
            if ($isPinned === null) {
                return Response::notFound();
            }
            Flash::put('success', $isPinned ? 'Document pinned.' : 'Document unpinned.');

            return Response::redirect($returnUrl);
        } catch (InvalidArgumentException $exception) {
            Flash::put('error', $exception->getMessage());

            return Response::redirect($returnUrl);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('change document pin state', $exception);
            Flash::put('error', 'Document pin state could not be changed. Try again.');

            return Response::redirect($returnUrl);
        }
    }

    private function layout(string $title, string $content, array $user, int $statusCode = 200): Response
    {
        try {
            $preferences = $this->preferences->forUser($user['id']);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logDatabaseFailure('load Documentation page preferences', $exception);

            return Response::html('Workspace preferences could not be loaded. Try again later.', 500);
        }

        return Response::html($this->render('layouts/app', [
            'pageTitle' => $title,
            'content' => $content,
            'user' => $user,
            'csrfToken' => Csrf::token(),
            'themePreference' => $preferences['theme'],
            'currentPage' => 'Documentation',
        ]), $statusCode);
    }

    private function errorPage(string $title, string $message, array $user): Response
    {
        $content = $this->render('documentation/error', [
            'message' => $message,
            'returnUrl' => '/documentation',
        ]);

        return $this->layout($title, $content, $user, 503);
    }

    private function user(): array
    {
        return $this->auth->user() ?? throw new RuntimeException('Authenticated Documentation route has no user.');
    }

    private function csrf(Request $request): ?Response
    {
        $token = $request->input('_token');

        return Csrf::validate(is_string($token) ? $token : null)
            ? null
            : Response::html('Invalid request token.', 419);
    }

    private function routeDocumentId(Request $request): int|string|null
    {
        $value = $request->route('document');
        $normalized = is_string($value) ? UnsignedBigIntId::normalize($value) : null;

        return $normalized === null ? null : UnsignedBigIntId::toPhpValue($normalized);
    }

    private function input(Request $request): array
    {
        return [
            'title' => $request->input('title'),
            'content' => $request->input('content'),
            'category' => $request->input('category'),
        ];
    }

    private function listingFilters(Request $request): array
    {
        return [
            'search' => $request->query('q'),
            'category' => $request->query('category'),
            'page' => $request->query('page', 1),
        ];
    }

    private function libraryReturnUrl(Request $request): string
    {
        $query = [];
        $search = $request->input('q');
        if (is_string($search) && mb_check_encoding($search, 'UTF-8') && mb_strlen($search, 'UTF-8') <= 100) {
            $query['q'] = $search;
        }

        $category = $request->input('category');
        if (is_string($category) && mb_check_encoding($category, 'UTF-8')) {
            if (in_array($category, ['all', 'uncategorized'], true)) {
                $query['category'] = $category;
            } elseif (str_starts_with($category, 'category:')) {
                $value = trim(substr($category, strlen('category:')));
                if ($value !== '' && mb_strlen($value, 'UTF-8') <= 80) {
                    $query['category'] = 'category:' . $value;
                }
            }
        }

        $page = $request->input('page');
        if (is_string($page) && preg_match('/^[0-9]{1,7}$/D', $page) === 1) {
            $pageNumber = (int) $page;
            if ($pageNumber >= 1 && $pageNumber <= 1000000) {
                $query['page'] = $pageNumber;
            }
        }

        return $query === [] ? '/documentation' : '/documentation?' . http_build_query($query);
    }

    private function rememberInput(Request $request, string $error): void
    {
        $input = [];
        foreach ($this->input($request) as $key => $value) {
            $input[$key] = is_string($value) ? $value : '';
        }
        Flash::put('document_old', $input);
        Flash::put('error', $error);
    }

    private function oldDocument(array $fallback): array
    {
        $old = Flash::pull('document_old', []);
        if (!is_array($old)) {
            return $fallback;
        }

        foreach (['title', 'content', 'category'] as $field) {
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
