<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\CalendarController;
use App\Controllers\DashboardController;
use App\Controllers\DocumentController;
use App\Controllers\FinanceController;
use App\Controllers\LandingController;
use App\Controllers\Admin\LearningController;
use App\Controllers\Admin\UserController as AdminUserController;
use App\Controllers\NoteController;
use App\Controllers\RegistrationController;
use App\Controllers\SettingsController;
use App\Controllers\TaskController;
use App\Controllers\WorkspaceController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Middleware\AdminMiddleware;
use App\Middleware\AuthMiddleware;
use App\Models\AuditLog;
use App\Models\CalendarEvent;
use App\Models\Document;
use App\Models\FinanceTransaction;
use App\Models\LearningCategory;
use App\Models\LearningMaterial;
use App\Models\Note;
use App\Models\RateLimit;
use App\Models\User;
use App\Models\Task;
use App\Models\UserPreferences;
use App\Services\AdminUserManagementService;
use App\Services\AuditLogService;
use App\Services\AuthService;
use App\Services\CalendarEventService;
use App\Services\DashboardService;
use App\Services\DocumentService;
use App\Services\FinanceService;
use App\Services\LearningCategoryService;
use App\Services\LearningMaterialService;
use App\Services\NoteService;
use App\Services\RateLimiter;
use App\Services\TaskService;
use App\Services\UserPreferencesService;
use App\Services\UserRegistrationService;
use App\Validators\CalendarEventValidator;
use App\Validators\DocumentValidator;
use App\Validators\FinanceValidator;
use App\Validators\LearningCategoryValidator;
use App\Validators\LearningMaterialValidator;
use App\Validators\NoteValidator;
use App\Validators\TaskValidator;

return static function (Router $router, array $config, ?PDO $databaseOverride = null): void {
    $database = $databaseOverride ?? Database::connection($config['database']);
    $users = new User($database);
    $auth = new AuthService($users);
    $preferences = new UserPreferencesService(new UserPreferences($database));
    $landingController = new LandingController($auth, $preferences);
    $authController = new AuthController($auth, $preferences);
    $auditLogs = new AuditLogService(new AuditLog($database));
    $registrationController = new RegistrationController(
        $auth,
        new UserRegistrationService($database, $users, $auditLogs),
        new RateLimiter(new RateLimit($database)),
        5,
        900,
        $preferences
    );
    $authMiddleware = new AuthMiddleware($auth);
    $adminMiddleware = new AdminMiddleware($auth);
    $adminUserController = new AdminUserController(
        new AdminUserManagementService($database, $users, $auditLogs),
        $adminMiddleware,
        $auth,
        $preferences
    );
    $dashboardController = new DashboardController(
        $auth,
        new DashboardService(new TaskService(new Task($database), new TaskValidator())),
        $preferences
    );
    $taskController = new TaskController($auth, new TaskService(new Task($database), new TaskValidator()), $preferences);
    $noteController = new NoteController(
        $auth,
        new NoteService(new Note($database), new NoteValidator()),
        $preferences
    );
    $documentController = new DocumentController(
        $auth,
        new DocumentService(new Document($database), new DocumentValidator()),
        $preferences
    );
    $financeController = new FinanceController(
        $auth,
        new FinanceService(new FinanceTransaction($database), new FinanceValidator()),
        $preferences
    );
    $workspaceController = new WorkspaceController($auth, $preferences);
    $calendarController = new CalendarController(
        $auth,
        new CalendarEventService(new CalendarEvent($database), new CalendarEventValidator(), $preferences),
        $preferences
    );
    $settingsController = new SettingsController($auth, new User($database), $preferences);
    $learningController = new LearningController(
        new LearningCategoryService(new LearningCategory($database), new LearningCategoryValidator(), $auth),
        new LearningMaterialService(new LearningMaterial($database), new LearningMaterialValidator(), $auth),
        $adminMiddleware,
        $auth,
        $preferences
    );

    $router->get('/', [$landingController, 'index']);
    $router->get('/dashboard', [$dashboardController, 'show'], [$authMiddleware]);
    $router->get('/documentation', [$documentController, 'index'], [$authMiddleware]);
    $router->get('/documentation/create', [$documentController, 'create'], [$authMiddleware]);
    $router->post('/documentation', [$documentController, 'store'], [$authMiddleware]);
    $router->get('/documentation/{document}/edit', [$documentController, 'edit'], [$authMiddleware]);
    $router->post('/documentation/{document}', [$documentController, 'update'], [$authMiddleware]);
    $router->post('/documentation/{document}/pin', [$documentController, 'pin'], [$authMiddleware]);
    $router->get('/documentation/{document}/delete', [$documentController, 'confirmDelete'], [$authMiddleware]);
    $router->post('/documentation/{document}/delete', [$documentController, 'delete'], [$authMiddleware]);
    $router->get('/documentation/{document}', [$documentController, 'show'], [$authMiddleware]);
    $router->get('/learning', [$learningController, 'index'], [$authMiddleware]);
    $router->get('/learning/materials/{material}', [$learningController, 'show'], [$authMiddleware]);
    $router->get('/admin/learning', [$learningController, 'dashboard']);
    $router->get('/admin/users', [$adminUserController, 'index'], [$adminMiddleware]);
    $router->post('/admin/users/{user}/approve', [$adminUserController, 'approve'], [$adminMiddleware]);
    $router->post('/admin/users/{user}/reject', [$adminUserController, 'reject'], [$adminMiddleware]);
    $router->post('/admin/users/{user}/reopen', [$adminUserController, 'reopen'], [$adminMiddleware]);
    $router->post('/admin/users/{user}/role', [$adminUserController, 'updateRole'], [$adminMiddleware]);
    $router->post('/admin/users/{user}/deactivate', [$adminUserController, 'deactivate'], [$adminMiddleware]);
    $router->post('/admin/users/{user}/reactivate', [$adminUserController, 'reactivate'], [$adminMiddleware]);
    $router->get('/admin/learning/categories', [$learningController, 'categories']);
    $router->get('/admin/learning/categories/{category}', [$learningController, 'category']);
    $router->post('/admin/learning/categories', [$learningController, 'storeCategory']);
    $router->post('/admin/learning/categories/{category}/update', [$learningController, 'updateCategory']);
    $router->post('/admin/learning/categories/{category}/delete', [$learningController, 'deleteCategory']);
    $router->get('/admin/learning/materials', [$learningController, 'materials']);
    $router->get('/admin/learning/materials/{material}', [$learningController, 'material']);
    $router->post('/admin/learning/materials', [$learningController, 'storeMaterial']);
    $router->post('/admin/learning/materials/{material}/update', [$learningController, 'updateMaterial']);
    $router->post('/admin/learning/materials/{material}/publish', [$learningController, 'publishMaterial']);
    $router->post('/admin/learning/materials/{material}/unpublish', [$learningController, 'unpublishMaterial']);
    $router->post('/admin/learning/materials/{material}/delete', [$learningController, 'deleteMaterial']);
    $router->get('/finance', [$financeController, 'index'], [$authMiddleware]);
    $router->get('/finance/trash', [$financeController, 'trash'], [$authMiddleware]);
    $router->get('/finance/transactions/{transaction}', [$financeController, 'show'], [$authMiddleware]);
    $router->post('/finance/transactions', [$financeController, 'store'], [$authMiddleware]);
    $router->post('/finance/transactions/{transaction}', [$financeController, 'update'], [$authMiddleware]);
    $router->post('/finance/transactions/{transaction}/delete', [$financeController, 'delete'], [$authMiddleware]);
    $router->post('/finance/transactions/{transaction}/restore', [$financeController, 'restore'], [$authMiddleware]);
    $router->get('/notes', [$noteController, 'index'], [$authMiddleware]);
    $router->get('/notes/create', [$noteController, 'create'], [$authMiddleware]);
    $router->post('/notes', [$noteController, 'store'], [$authMiddleware]);
    $router->get('/notes/{note}', [$noteController, 'show'], [$authMiddleware]);
    $router->get('/notes/{note}/edit', [$noteController, 'edit'], [$authMiddleware]);
    $router->post('/notes/{note}', [$noteController, 'update'], [$authMiddleware]);
    $router->post('/notes/{note}/delete', [$noteController, 'delete'], [$authMiddleware]);
    $router->post('/notes/{note}/pin', [$noteController, 'pin'], [$authMiddleware]);
    $router->get('/calendar', [$calendarController, 'index'], [$authMiddleware]);
    $router->get('/calendar/events', [$calendarController, 'events'], [$authMiddleware]);
    $router->post('/calendar/events', [$calendarController, 'store'], [$authMiddleware]);
    $router->get('/calendar/events/{event}/edit', [$calendarController, 'edit'], [$authMiddleware]);
    $router->post('/calendar/events/{event}', [$calendarController, 'update'], [$authMiddleware]);
    $router->post('/calendar/events/{event}/delete', [$calendarController, 'delete'], [$authMiddleware]);
    $router->get('/settings', [$settingsController, 'show'], [$authMiddleware]);
    $router->post('/settings/profile', [$settingsController, 'updateProfile'], [$authMiddleware]);
    $router->post('/settings/preferences', [$settingsController, 'updatePreferences'], [$authMiddleware]);
    $router->post('/settings/preferences/theme', [$settingsController, 'updateTheme'], [$authMiddleware]);
    $router->get('/tasks', [$taskController, 'index'], [$authMiddleware]);
    $router->get('/tasks/create', [$taskController, 'create'], [$authMiddleware]);
    $router->post('/tasks', [$taskController, 'store'], [$authMiddleware]);
    $router->get('/tasks/{task}/edit', [$taskController, 'edit'], [$authMiddleware]);
    $router->post('/tasks/{task}', [$taskController, 'update'], [$authMiddleware]);
    $router->post('/tasks/{task}/status', [$taskController, 'status'], [$authMiddleware]);
    $router->post('/tasks/{task}/delete', [$taskController, 'delete'], [$authMiddleware]);

    $router->get('/health', static function (): Response {
        return Response::json([
            'status' => 'ok',
            'application' => 'LifeDesk',
        ]);
    });

    $router->get('/login', [$authController, 'showLogin']);
    $router->post('/login', [$authController, 'login']);
    $router->get('/register', [$registrationController, 'showRegister']);
    $router->post('/register', [$registrationController, 'register']);
    $router->get('/register/pending', [$registrationController, 'showPending']);
    $router->post('/logout', [$authController, 'logout'], [$authMiddleware]);

    $router->get('/auth/me', static function () use ($auth): Response {
        $user = $auth->user();

        return Response::json([
            'id' => $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
        ]);
    }, [$authMiddleware]);
};
