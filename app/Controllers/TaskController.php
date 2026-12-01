<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Helpers\Flash;
use App\Services\AuthService;
use App\Services\TaskService;
use App\Services\UserPreferencesService;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use UnexpectedValueException;

final class TaskController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly TaskService $tasks,
        private readonly UserPreferencesService $preferences
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->user();
        $filters = $this->filters($request);
        $page = $this->positiveInteger($request->query('page', 1), 1);
        $filters['offset'] = ($page - 1) * $filters['limit'];
        $loadError = null;

        try {
            $total = $this->tasks->countForUser($user['id'], $filters);
            $items = $this->tasks->listForUser($user['id'], $filters);
            $summary = $this->tasks->summaryForUser($user['id']);
        } catch (InvalidArgumentException $exception) {
            Flash::put('error', $exception->getMessage());
            return Response::redirect('/tasks');
        } catch (PDOException $exception) {
            $this->logDatabaseFailure('list tasks', $exception);
            $loadError = 'Tasks could not be loaded. Return to the task list.';
            $total = 0;
            $items = [];
            $summary = ['total' => 0, 'todo' => 0, 'in_progress' => 0, 'completed' => 0, 'overdue' => 0];
        }

        try {
            $preferences = $this->preferences->forUser($user['id']);
        } catch (PDOException | UnexpectedValueException $exception) {
            error_log(sprintf(
                '[LifeDesk] Unable to load task page preferences (%s, code %s).',
                get_class($exception),
                (string) $exception->getCode()
            ));

            return Response::html('Workspace preferences could not be loaded. Try again later.', 500);
        }

        $content = $this->render('tasks/index', [
            'tasks' => $items,
            'preferences' => $preferences,
            'summary' => $summary,
            'filters' => $filters,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $filters['limit'])),
            'total' => $total,
            'loadError' => $loadError,
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
            'csrfToken' => Csrf::token(),
        ]);

        return $this->layout('Tasks | LifeDesk', $content, $user, 'Tasks', 200, $preferences);
    }

    public function create(Request $request): Response
    {
        $user = $this->user();
        $content = $this->render('tasks/create', [
            'task' => $this->oldTask(), 'error' => Flash::pull('error'), 'csrfToken' => Csrf::token(),
        ]);

        return $this->layout('Create task | LifeDesk', $content, $user, 'Tasks');
    }

    public function store(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }
        $user = $this->user();
        try {
            $this->tasks->createForUser($user['id'], $this->input($request));
            Flash::put('success', 'Task created.');
            return Response::redirect('/tasks');
        } catch (InvalidArgumentException $exception) {
            $this->rememberInput($request, $exception->getMessage());
            return Response::redirect('/tasks/create');
        } catch (PDOException $exception) {
            $this->logDatabaseFailure('create task', $exception);
            $this->rememberInput($request, 'Task could not be saved. Check the form and try again.');
            return Response::redirect('/tasks/create');
        }
    }

    public function edit(Request $request): Response
    {
        $user = $this->user();
        try {
            $task = $this->taskOrNotFound($request, $user['id']);
        } catch (PDOException $exception) {
            $this->logDatabaseFailure('load task', $exception);
            $content = $this->render('tasks/error', [
                'message' => 'This task could not be loaded. Return to the task list.',
                'returnUrl' => '/tasks',
            ]);
            return $this->layout('Task unavailable | LifeDesk', $content, $user, 'Tasks', 503);
        }
        if ($task instanceof Response) {
            return $task;
        }
        $content = $this->render('tasks/edit', [
            'task' => $this->oldTask($task), 'error' => Flash::pull('error'), 'csrfToken' => Csrf::token(),
        ]);

        return $this->layout('Edit task | LifeDesk', $content, $user, 'Tasks');
    }

    public function update(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }
        $user = $this->user();
        $taskId = $this->routeTaskId($request);
        if ($taskId === null) {
            return Response::notFound();
        }
        try {
            if ($this->tasks->updateForUser($taskId, $user['id'], $this->input($request)) === null) {
                return Response::notFound();
            }
            Flash::put('success', 'Task updated.');
            return Response::redirect('/tasks');
        } catch (InvalidArgumentException $exception) {
            $this->rememberInput($request, $exception->getMessage());
            return Response::redirect('/tasks/' . $taskId . '/edit');
        } catch (PDOException $exception) {
            $this->logDatabaseFailure('update task', $exception);
            $this->rememberInput($request, 'Task could not be updated. Check the form and try again.');
            return Response::redirect('/tasks/' . $taskId . '/edit');
        }
    }

    public function status(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }
        $user = $this->user();
        $taskId = $this->routeTaskId($request);
        $status = $request->input('status');
        if ($taskId === null || !is_string($status)) {
            return Response::notFound();
        }
        try {
            if ($this->tasks->changeStatusForUser($taskId, $user['id'], $status) === null) {
                return Response::notFound();
            }
            Flash::put('success', 'Task status updated.');
        } catch (InvalidArgumentException $exception) {
            Flash::put('error', $exception->getMessage());
        } catch (PDOException $exception) {
            $this->logDatabaseFailure('change task status', $exception);
            Flash::put('error', 'Task status could not be updated. Try again.');
        }

        return Response::redirect('/tasks');
    }

    public function delete(Request $request): Response
    {
        if (($csrf = $this->csrf($request)) !== null) {
            return $csrf;
        }
        $user = $this->user();
        $taskId = $this->routeTaskId($request);
        if ($taskId === null) {
            return Response::notFound();
        }
        try {
            if (!$this->tasks->deleteForUser($taskId, $user['id'])) {
                return Response::notFound();
            }
        } catch (PDOException $exception) {
            $this->logDatabaseFailure('delete task', $exception);
            Flash::put('error', 'Task could not be deleted. Try again.');
            return Response::redirect('/tasks');
        }
        Flash::put('success', 'Task deleted.');

        return Response::redirect('/tasks');
    }

    private function layout(
        string $title,
        string $content,
        array $user,
        string $currentPage,
        int $statusCode = 200,
        ?array $preferences = null
    ): Response
    {
        if ($preferences === null) {
            try {
                $preferences = $this->preferences->forUser($user['id']);
            } catch (PDOException | UnexpectedValueException $exception) {
                error_log(sprintf(
                    '[LifeDesk] Unable to load task page preferences (%s, code %s).',
                    get_class($exception),
                    (string) $exception->getCode()
                ));

                return Response::html('Workspace preferences could not be loaded. Try again later.', 500);
            }
        }

        return Response::html(
            $this->render('layouts/app', [
                'pageTitle' => $title,
                'content' => $content,
                'user' => $user,
                'csrfToken' => Csrf::token(),
                'themePreference' => $preferences['theme'],
                'currentPage' => $currentPage,
            ]),
            $statusCode
        );
    }

    private function user(): array
    {
        return $this->auth->user() ?? throw new RuntimeException('Authenticated task route has no user.');
    }

    private function csrf(Request $request): ?Response
    {
        $token = $request->input('_token');
        return Csrf::validate(is_string($token) ? $token : null) ? null : Response::html('Invalid request token.', 419);
    }

    private function routeTaskId(Request $request): ?int
    {
        $value = $request->route('task');
        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    private function taskOrNotFound(Request $request, int|string $userId): array|Response
    {
        $taskId = $this->routeTaskId($request);
        $task = $taskId === null ? null : $this->tasks->findForUser($taskId, $userId);
        return $task ?? Response::notFound();
    }

    private function input(Request $request): array
    {
        return ['title' => $request->input('title'), 'description' => $request->input('description'), 'status' => $request->input('status'), 'priority' => $request->input('priority'), 'due_date' => $request->input('due_date'), 'category' => $request->input('category')];
    }

    private function rememberInput(Request $request, string $error): void
    {
        Flash::put('task_old', $this->input($request));
        Flash::put('error', $error);
    }

    private function oldTask(array $fallback = []): array
    {
        $old = Flash::pull('task_old', []);
        return is_array($old) ? [...$fallback, ...$old] : $fallback;
    }

    private function filters(Request $request): array
    {
        $filters = ['sort' => $request->query('sort', 'due_date'), 'direction' => $request->query('direction', 'asc'), 'limit' => $request->query('limit', '20')];
        foreach (['status', 'priority', 'category'] as $key) {
            $value = $request->query($key);
            if (is_string($value) && $value !== '') {
                $filters[$key] = $value;
            }
        }
        $search = $request->query('q');
        if (is_string($search) && trim($search) !== '') {
            $filters['search'] = $search;
        }
        return $filters;
    }

    private function positiveInteger(mixed $value, int $default): int
    {
        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : $default;
    }

    private function render(string $view, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require BASE_PATH . '/resources/views/' . $view . '.php';
        return (string) ob_get_clean();
    }

    private function logDatabaseFailure(string $operation, PDOException $exception): void
    {
        error_log(sprintf('[LifeDesk] Unable to %s: %s', $operation, $exception->getMessage()));
    }
}
