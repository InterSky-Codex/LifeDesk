<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\UnsignedBigIntId;
use App\Helpers\Csrf;
use App\Helpers\Flash;
use App\Middleware\AdminMiddleware;
use App\Services\AuthService;
use App\Services\LearningCategoryService;
use App\Services\LearningMaterialService;
use App\Services\UserPreferencesService;
use DomainException;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

final class LearningController
{
    private const MATERIAL_TYPES = ['article', 'youtube', 'external_resource'];

    private ?array $currentAdminUser = null;
    private ?string $currentThemePreference = null;

    public function __construct(
        private readonly LearningCategoryService $categories,
        private readonly LearningMaterialService $materials,
        private readonly AdminMiddleware $adminMiddleware,
        private readonly ?AuthService $auth = null,
        private readonly ?UserPreferencesService $preferences = null
    ) {
    }

    public function index(Request $request): Response
    {
        if (($response = $this->requireMethod($request, 'GET')) !== null) {
            return $response;
        }

        $user = ($this->auth ?? $this->adminMiddleware->auth())->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        if (($user['role'] ?? null) === 'administrator' && $request->query('preview') !== 'member') {
            $this->currentAdminUser = $user;
            try {
                $categories = $this->categories->listForAdmin();
                $listing = $this->materials->listForAdmin([
                    'search' => $request->query('q'),
                    'type' => $request->query('type'),
                    'category_id' => $request->query('category_id'),
                    'status' => $request->query('status'),
                    'page' => $request->query('page', 1),
                    'page_size' => $request->query('page_size', 20),
                ]);
                $oldMaterial = $this->pullMaterialInput('learning_material_create_old');
                $requestedType = $request->query('form_type', 'article');
                $formType = $oldMaterial['type'] !== ''
                    && in_array($oldMaterial['type'], self::MATERIAL_TYPES, true)
                    ? $oldMaterial['type']
                    : (is_string($requestedType) && in_array($requestedType, self::MATERIAL_TYPES, true)
                        ? $requestedType
                        : 'article');

                return $this->adminPage('admin/learning/hub', [
                    'summary' => [
                        'category_count' => count($categories),
                        'material_count' => $listing['total'],
                    ],
                    'categories' => $categories,
                    'listing' => $listing,
                    'oldMaterial' => $oldMaterial,
                    'formType' => $formType,
                ], 'Learning Hub', 200, [], 'Learning Hub');
            } finally {
                $this->currentAdminUser = null;
            }
        }

        $categories = $this->categories->listPublic();
        $listing = $this->materials->listPublished([
            'search' => $request->query('q'),
            'type' => $request->query('type'),
            'category_id' => $request->query('category_id'),
            'page' => $request->query('page', 1),
            'page_size' => $request->query('page_size', 12),
        ]);

        return $this->memberPage('learning/index', [
            'categories' => $categories,
            'listing' => $listing,
        ], 'Learning Hub', $user);
    }

    public function show(Request $request): Response
    {
        if (($response = $this->requireMethod($request, 'GET')) !== null) {
            return $response;
        }

        $user = ($this->auth ?? $this->adminMiddleware->auth())->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $materialId = $this->routeId($request, 'material');
        $slug = $request->route('material');

        $material = null;
        if ($materialId !== null) {
            $material = $this->materials->findPublishedById($materialId);
        } elseif (is_string($slug) && $slug !== '') {
            $material = $this->materials->findPublishedBySlug($slug);
        }

        if ($material === null && ($user['role'] ?? null) === 'administrator') {
            $adminMaterial = null;
            if ($materialId !== null) {
                $adminMaterial = $this->materials->findForAdminById($materialId);
            } elseif (is_string($slug) && $slug !== '') {
                $adminMaterial = $this->materials->findForAdminBySlug($slug);
            }

            if ($adminMaterial !== null) {
                return Response::redirect('/admin/learning/materials/' . rawurlencode((string) $adminMaterial['id']));
            }
        }

        if ($material === null) {
            return $this->memberPage('learning/not-found', [
                'message' => 'The requested learning material could not be found or is not yet published.',
            ], 'Material not found', $user, 404);
        }

        $categoryName = null;
        if (($material['category_id'] ?? null) !== null) {
            $publicCategories = $this->categories->listPublic();
            foreach ($publicCategories as $categoryOption) {
                if ((string) $categoryOption['id'] === (string) $material['category_id']) {
                    $categoryName = $categoryOption['name'];
                    break;
                }
            }
        }

        return $this->memberPage('learning/show', [
            'material' => $material,
            'categoryName' => $categoryName,
            'isAdmin' => ($user['role'] ?? null) === 'administrator',
        ], $material['title'], $user);
    }

    public function dashboard(Request $request): Response
    {
        return $this->adminAction($request, function (Request $request): Response {
            if (($response = $this->requireMethod($request, 'GET')) !== null) {
                return $response;
            }

            return Response::redirect('/learning');
        });
    }

    public function categories(Request $request): Response
    {
        return $this->adminAction($request, function (Request $request): Response {
            if (($response = $this->requireMethod($request, 'GET')) !== null) {
                return $response;
            }

            return $this->adminPage('admin/learning/categories', [
                'categories' => $this->categories->listForAdmin(),
                'oldCategory' => $this->pullCategoryInput(),
            ], 'Learning categories');
        });
    }

    public function category(Request $request): Response
    {
        return $this->adminAction($request, function (Request $request): Response {
            if (($response = $this->requireMethod($request, 'GET')) !== null) {
                return $response;
            }

            $categoryId = $this->routeId($request, 'category');
            if ($categoryId === null) {
                return $this->notFound();
            }

            $category = $this->categories->findForAdminById($categoryId);
            if ($category === null) {
                return $this->notFound();
            }

            return $this->adminPage('admin/learning/category', [
                'category' => $category,
                'oldCategory' => $this->pullCategoryInput(),
            ], 'Edit category: ' . $category['name']);
        });
    }

    public function storeCategory(Request $request): Response
    {
        return $this->adminAction($request, function (Request $request): Response {
            if (($response = $this->requirePostAndCsrf($request)) !== null) {
                return $response;
            }

            $this->categories->createForAdmin([
                'name' => $request->input('name'),
            ]);
            Flash::put('success', 'Category created.');

            return Response::redirect('/admin/learning/categories');
        });
    }

    public function updateCategory(Request $request): Response
    {
        return $this->adminAction($request, function (Request $request): Response {
            if (($response = $this->requirePostAndCsrf($request)) !== null) {
                return $response;
            }

            $categoryId = $this->routeId($request, 'category');
            if ($categoryId === null) {
                return $this->notFound();
            }

            $category = $this->categories->updateForAdmin($categoryId, [
                'name' => $request->input('name'),
            ]);
            if ($category === null) {
                return $this->notFound();
            }

            Flash::put('success', 'Category updated.');

            return Response::redirect('/admin/learning/categories/' . rawurlencode((string) $categoryId));
        });
    }

    public function deleteCategory(Request $request): Response
    {
        return $this->adminAction($request, function (Request $request): Response {
            if (($response = $this->requirePostAndCsrf($request)) !== null) {
                return $response;
            }

            $categoryId = $this->routeId($request, 'category');
            if ($categoryId === null || !$this->categories->deleteForAdmin($categoryId)) {
                return $this->notFound();
            }

            Flash::put('success', 'Category deleted.');

            return Response::redirect('/admin/learning/categories');
        });
    }

    public function materials(Request $request): Response
    {
        return $this->adminAction($request, function (Request $request): Response {
            if (($response = $this->requireMethod($request, 'GET')) !== null) {
                return $response;
            }

            $listing = $this->materials->listForAdmin([
                'search' => $request->query('q'),
                'type' => $request->query('type'),
                'category_id' => $request->query('category_id'),
                'status' => $request->query('status'),
                'page' => $request->query('page', 1),
                'page_size' => $request->query('page_size', 20),
            ]);
            $oldMaterial = $this->pullMaterialInput('learning_material_create_old');
            $requestedType = $request->query('form_type', 'article');
            $formType = $oldMaterial['type'] !== ''
                && in_array($oldMaterial['type'], self::MATERIAL_TYPES, true)
                ? $oldMaterial['type']
                : (is_string($requestedType) && in_array($requestedType, self::MATERIAL_TYPES, true)
                    ? $requestedType
                    : 'article');

            return $this->adminPage('admin/learning/materials', [
                'listing' => $listing,
                'categories' => $this->categories->listForAdmin(),
                'oldMaterial' => $oldMaterial,
                'formType' => $formType,
            ], 'Learning materials');
        });
    }

    public function material(Request $request): Response
    {
        return $this->adminAction($request, function (Request $request): Response {
            if (($response = $this->requireMethod($request, 'GET')) !== null) {
                return $response;
            }

            $materialId = $this->routeId($request, 'material');
            if ($materialId === null) {
                return $this->notFound();
            }

            $material = $this->materials->findForAdminById($materialId);
            if ($material === null) {
                return $this->notFound();
            }

            return $this->adminPage('admin/learning/material', [
                'material' => $material,
                'categories' => $this->categories->listForAdmin(),
                'oldMaterial' => $this->pullMaterialInput(
                    'learning_material_update_old_' . (string) $materialId
                ),
                'safeSourceUrl' => $this->safeExternalUrl($material['source_url'] ?? null),
            ], 'Material: ' . $material['title']);
        });
    }

    public function storeMaterial(Request $request): Response
    {
        return $this->adminAction($request, function (Request $request): Response {
            if (($response = $this->requirePostAndCsrf($request)) !== null) {
                return $response;
            }

            $input = $this->materialInput($request);
            $materialId = match ($request->input('type')) {
                'article' => $this->materials->createArticleDraft($input),
                'youtube' => $this->materials->createYouTubeDraft($input),
                'external_resource' => $this->materials->createExternalResourceDraft($input),
                default => throw new InvalidArgumentException('Choose a supported material type.'),
            };
            Flash::put('success', 'Draft created.');

            return Response::redirect('/admin/learning/materials/' . rawurlencode((string) $materialId));
        });
    }

    public function updateMaterial(Request $request): Response
    {
        return $this->adminAction($request, function (Request $request): Response {
            if (($response = $this->requirePostAndCsrf($request)) !== null) {
                return $response;
            }

            $materialId = $this->routeId($request, 'material');
            if ($materialId === null) {
                return $this->notFound();
            }

            $material = $this->materials->updateForAdmin(
                $materialId,
                $this->materialInput($request, true)
            );
            if ($material === null) {
                return $this->notFound();
            }

            Flash::put('success', 'Material updated.');

            return Response::redirect('/admin/learning/materials/' . rawurlencode((string) $materialId));
        });
    }

    public function publishMaterial(Request $request): Response
    {
        return $this->changePublicationStatus($request, true);
    }

    public function unpublishMaterial(Request $request): Response
    {
        return $this->changePublicationStatus($request, false);
    }

    public function deleteMaterial(Request $request): Response
    {
        return $this->adminAction($request, function (Request $request): Response {
            if (($response = $this->requirePostAndCsrf($request)) !== null) {
                return $response;
            }

            $materialId = $this->routeId($request, 'material');
            if ($materialId === null || !$this->materials->deleteForAdmin($materialId)) {
                return $this->notFound();
            }

            Flash::put('success', 'Material deleted.');

            return Response::redirect('/admin/learning/materials');
        });
    }

    private function changePublicationStatus(Request $request, bool $publish): Response
    {
        return $this->adminAction($request, function (Request $request) use ($publish): Response {
            if (($response = $this->requirePostAndCsrf($request)) !== null) {
                return $response;
            }

            $materialId = $this->routeId($request, 'material');
            if ($materialId === null) {
                return $this->notFound();
            }

            $changed = $publish
                ? $this->materials->publishForAdmin($materialId)
                : $this->materials->unpublishForAdmin($materialId);
            if (!$changed) {
                return $this->notFound();
            }

            Flash::put('success', $publish ? 'Material published.' : 'Material unpublished.');

            return Response::redirect('/admin/learning/materials/' . rawurlencode((string) $materialId));
        });
    }

    private function adminAction(Request $request, callable $action): Response
    {
        try {
            return $this->adminMiddleware->handle(
                $request,
                function (Request $request) use ($action): Response {
                    $this->currentAdminUser = $this->adminMiddleware->currentUser() ?? ($this->auth ?? $this->adminMiddleware->auth())->user();
                    $this->currentThemePreference = is_array($this->currentAdminUser)
                        ? $this->themePreferenceForUser($this->currentAdminUser)
                        : null;

                    return $action($request);
                }
            );
        } catch (InvalidArgumentException $exception) {
            return $this->operationFailure($request, $exception->getMessage(), 422);
        } catch (DomainException) {
            return $this->operationFailure($request, $this->conflictMessage($request), 409);
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logFailure($exception, $request->path());

            return $this->operationFailure(
                $request,
                'Learning Hub could not complete the request. Try again.',
                503
            );
        } catch (Throwable $exception) {
            $this->logFailure($exception, $request->path());

            return $this->operationFailure(
                $request,
                'Learning Hub could not complete the request. Try again.',
                500
            );
        } finally {
            $this->currentAdminUser = null;
            $this->currentThemePreference = null;
        }
    }

    private function requireMethod(Request $request, string $method): ?Response
    {
        if (strtoupper($request->method()) === $method) {
            return null;
        }

        return $this->adminPage(
            'admin/learning/error',
            ['message' => 'This request method is not allowed.'],
            'Learning Hub',
            405,
            ['Allow' => $method]
        );
    }

    private function requirePostAndCsrf(Request $request): ?Response
    {
        if (strtoupper($request->method()) !== 'POST') {
            return $this->adminPage(
                'admin/learning/error',
                ['message' => 'This request method is not allowed.'],
                'Learning Hub',
                405,
                ['Allow' => 'POST']
            );
        }

        $token = $request->input('_token');

        return Csrf::validate(is_string($token) ? $token : null)
            ? null
            : $this->adminPage(
                'admin/learning/error',
                ['message' => 'The request could not be verified. Reload the page and try again.'],
                'Request not verified',
                419
            );
    }

    private function routeId(Request $request, string $key): int|string|null
    {
        $value = $request->route($key);
        if (!is_string($value)) {
            return null;
        }

        $normalized = UnsignedBigIntId::normalize($value);

        return $normalized === null ? null : UnsignedBigIntId::toPhpValue($normalized);
    }

    private function materialInput(Request $request, bool $includeType = false): array
    {
        $input = [
            'title' => $request->input('title'),
            'slug' => $request->input('slug'),
            'description' => $request->input('description'),
            'category_id' => $request->input('category_id'),
            'article_content' => $request->input('article_content'),
            'source_url' => $request->input('source_url'),
            'youtube_video_id' => $request->input('youtube_video_id'),
        ];

        if ($includeType) {
            $input['type'] = $request->input('type');
        }

        return $input;
    }

    private function adminPage(
        string $view,
        array $data,
        string $title,
        int $statusCode = 200,
        array $headers = [],
        string $currentPage = 'Learning Administration'
    ): Response {
        $data += [
            'csrfToken' => Csrf::token(),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ];
        $adminUser = $this->currentUser();
        $content = $this->render($view, $data);
        $html = $this->render('layouts/app', [
            'pageTitle' => $title . ' | LifeDesk',
            'content' => $content,
            'user' => $adminUser,
            'csrfToken' => $data['csrfToken'],
            'themePreference' => $this->themePreferenceForUser($adminUser),
            'currentPage' => $currentPage,
        ]);

        return new Response($html, $statusCode, [
            'Content-Type' => 'text/html; charset=UTF-8',
            ...$headers,
        ]);
    }

    private function memberPage(
        string $view,
        array $data,
        string $title,
        array $user,
        int $statusCode = 200,
        array $headers = []
    ): Response {
        $data += [
            'csrfToken' => Csrf::token(),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ];
        $normalizedUser = $this->normalizeUser($user);
        $content = $this->render($view, $data);
        $html = $this->render('layouts/app', [
            'pageTitle' => $title . ' | LifeDesk',
            'content' => $content,
            'user' => $normalizedUser,
            'csrfToken' => $data['csrfToken'],
            'themePreference' => $this->themePreferenceForUser($normalizedUser),
            'currentPage' => 'Learning Hub',
        ]);

        return new Response($html, $statusCode, [
            'Content-Type' => 'text/html; charset=UTF-8',
            ...$headers,
        ]);
    }

    private function themePreferenceForUser(array $user): string
    {
        if ($this->currentThemePreference !== null) {
            return $this->currentThemePreference;
        }

        $defaults = UserPreferencesService::defaults();
        if ($this->preferences === null || !isset($user['id'])) {
            return $defaults['theme'];
        }

        try {
            $loaded = $this->preferences->forUser($user['id']);

            return $loaded['theme'] ?? $defaults['theme'];
        } catch (PDOException | UnexpectedValueException $exception) {
            $this->logFailure($exception, 'load preferences');

            return $defaults['theme'];
        }
    }

    private function normalizeUser(array $user): array
    {
        return [
            ...$user,
            'name' => is_string($user['name'] ?? null) && trim($user['name']) !== ''
                ? trim($user['name'])
                : (is_string($user['role'] ?? null) ? ucwords(str_replace('_', ' ', $user['role'])) : 'User'),
            'role' => is_string($user['role'] ?? null) && trim($user['role']) !== ''
                ? trim($user['role'])
                : 'regular_user',
        ];
    }

    private function errorPage(string $message, int $statusCode): Response
    {
        return $this->adminPage(
            'admin/learning/error',
            ['message' => $message],
            'Learning Hub',
            $statusCode
        );
    }

    private function notFound(): Response
    {
        return $this->errorPage('The requested Learning Hub item could not be found.', 404);
    }

    private function operationFailure(Request $request, string $message, int $statusCode): Response
    {
        if (strtoupper($request->method()) !== 'POST') {
            return $this->errorPage($message, $statusCode);
        }

        $this->rememberLearningInput($request);
        Flash::put('error', $message);

        return Response::redirect($this->failureDestination($request));
    }

    private function failureDestination(Request $request): string
    {
        $path = $request->path();

        if ($path === '/admin/learning/categories') {
            return $path;
        }
        if (preg_match('~\A/admin/learning/categories/([0-9]+)/(?:update|delete)\z~D', $path, $matches) === 1) {
            return '/admin/learning/categories/' . $matches[1];
        }
        if ($path === '/admin/learning/materials') {
            return $path;
        }
        if (preg_match(
            '~\A/admin/learning/materials/([0-9]+)/(?:update|publish|unpublish)\z~D',
            $path,
            $matches
        ) === 1) {
            return '/admin/learning/materials/' . $matches[1];
        }

        return '/admin/learning/materials';
    }

    private function rememberLearningInput(Request $request): void
    {
        $path = $request->path();
        if (
            $path === '/admin/learning/categories'
            || preg_match('~\A/admin/learning/categories/[0-9]+/update\z~D', $path) === 1
        ) {
            Flash::put('learning_category_old', [
                'name' => $this->stringInput($request->input('name')),
            ]);

            return;
        }

        if (
            $path === '/admin/learning/materials'
            || preg_match('~\A/admin/learning/materials/[0-9]+/update\z~D', $path) === 1
        ) {
            $key = $path === '/admin/learning/materials'
                ? 'learning_material_create_old'
                : 'learning_material_update_old_' . (string) $request->route('material');
            $values = [];
            foreach ([
                'type', 'title', 'slug', 'description', 'category_id',
                'article_content', 'source_url', 'youtube_video_id',
            ] as $field) {
                $values[$field] = $this->stringInput($request->input($field));
            }
            Flash::put($key, $values);
        }
    }

    private function pullCategoryInput(): array
    {
        $old = Flash::pull('learning_category_old');

        return [
            '_has_old_input' => is_array($old),
            'name' => is_array($old) && is_string($old['name'] ?? null)
                ? $old['name']
                : '',
        ];
    }

    private function pullMaterialInput(string $key): array
    {
        $old = Flash::pull($key);
        $input = ['_has_old_input' => is_array($old)];
        foreach ([
            'type', 'title', 'slug', 'description', 'category_id',
            'article_content', 'source_url', 'youtube_video_id',
        ] as $field) {
            $input[$field] = is_array($old) && is_string($old[$field] ?? null)
                ? $old[$field]
                : '';
        }

        return $input;
    }

    private function stringInput(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function conflictMessage(Request $request): string
    {
        if (preg_match('~\A/admin/learning/categories/[0-9]+/delete\z~D', $request->path()) === 1) {
            return 'This category is still used by one or more materials and cannot be deleted.';
        }

        return 'The operation conflicts with current Learning Hub data.';
    }

    private function safeExternalUrl(mixed $value): ?string
    {
        if (
            !is_string($value)
            || str_contains($value, '\\')
            || preg_match('/[\x00-\x20\x7f]/', $value) === 1
            || filter_var($value, FILTER_VALIDATE_URL) === false
        ) {
            return null;
        }

        $parts = parse_url($value);
        if (
            !is_array($parts)
            || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || !is_string($parts['host'] ?? null)
            || $parts['host'] === ''
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            return null;
        }

        return $value;
    }

    private function currentUser(): array
    {
        $user = $this->currentAdminUser
            ?? $this->adminMiddleware->currentUser()
            ?? ($this->auth ?? $this->adminMiddleware->auth())->user();

        if (!is_array($user) || ($user['role'] ?? null) !== 'administrator') {
            throw new RuntimeException('Authenticated administrator route has no valid administrator.');
        }

        return [
            ...$user,
            'name' => is_string($user['name'] ?? null) && trim($user['name']) !== ''
                ? trim($user['name'])
                : (is_string($user['role'] ?? null) ? ucwords(str_replace('_', ' ', $user['role'])) : 'Administrator'),
            'role' => is_string($user['role'] ?? null) && trim($user['role']) !== ''
                ? trim($user['role'])
                : 'administrator',
        ];
    }

    private function logFailure(Throwable $exception, string $operation = 'operation'): void
    {
        $code = (string) $exception->getCode();
        $message = trim($exception->getMessage());
        $diagnostic = $message;

        if (preg_match('/(?:SELECT|INSERT|UPDATE|DELETE|PASSWORD|TOKEN|SECRET)\b/i', $message) === 1) {
            $diagnostic = 'database statement failure';
        }

        error_log(sprintf(
            '[LifeDesk] Admin Learning %s failed (%s, code %s: %s).',
            $operation,
            get_class($exception),
            $code,
            $diagnostic !== '' ? $diagnostic : 'no details provided'
        ));
    }

    private function render(string $view, array $data): string
    {
        $path = BASE_PATH . '/resources/views/' . $view . '.php';
        extract($data, EXTR_SKIP);
        ob_start();

        try {
            require $path;

            return (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }
    }
}
