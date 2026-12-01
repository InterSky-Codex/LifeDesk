<?php

declare(strict_types=1);

use App\Controllers\FinanceController;
use App\Core\Request;
use App\Core\Response;
use App\Helpers\Flash;
use App\Middleware\AuthMiddleware;
use App\Models\FinanceTransaction;
use App\Models\UserPreferences;
use App\Services\AuthService;
use App\Services\FinanceService;
use App\Services\UserPreferencesService;
use App\Validators\FinanceValidator;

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

function expectFinanceController(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class ControllerFinanceTransaction extends FinanceTransaction
{
    public array $records = [];
    private int $nextId = 1;

    public function __construct(
        private readonly string $defaultTimestamp,
        private readonly string $deletedTimestamp
    ) {
    }

    public function createForUser(int|string $userId, array $transaction): int|string
    {
        $id = $this->nextId++;
        $this->records[$id] = [
            'id' => $id,
            'user_id' => $userId,
            ...$transaction,
            'created_at' => $this->defaultTimestamp,
            'updated_at' => $this->defaultTimestamp,
            'deleted_at' => null,
        ];

        return $id;
    }

    public function findActiveForUser(int|string $transactionId, int|string $userId): ?array
    {
        $record = $this->records[$transactionId] ?? null;

        return $record !== null && $record['user_id'] === $userId && $record['deleted_at'] === null
            ? $record
            : null;
    }

    public function updateActiveForUser(int|string $transactionId, int|string $userId, array $transaction): bool
    {
        if ($this->findActiveForUser($transactionId, $userId) === null) {
            return false;
        }
        $this->records[$transactionId] = [...$this->records[$transactionId], ...$transaction];

        return true;
    }

    public function softDeleteForUser(int|string $transactionId, int|string $userId): bool
    {
        if ($this->findActiveForUser($transactionId, $userId) === null) {
            return false;
        }
        $this->records[$transactionId]['deleted_at'] = $this->deletedTimestamp;

        return true;
    }

    public function restoreForUser(int|string $transactionId, int|string $userId): bool
    {
        $record = $this->records[$transactionId] ?? null;
        if ($record === null || $record['user_id'] !== $userId || $record['deleted_at'] === null) {
            return false;
        }
        $this->records[$transactionId]['deleted_at'] = null;

        return true;
    }

    public function countActiveForUser(int|string $userId, array $filters): int
    {
        return count($this->matching($userId, $filters, false));
    }

    public function countDeletedForUser(int|string $userId, array $filters): int
    {
        return count($this->matching($userId, $filters, true));
    }

    public function listActiveForUser(int|string $userId, array $options): array
    {
        return array_slice($this->matching($userId, $options, false), $options['offset'], $options['page_size']);
    }

    public function listDeletedForUser(int|string $userId, array $options): array
    {
        return array_slice($this->matching($userId, $options, true), $options['offset'], $options['page_size']);
    }

    public function monthlySummaryForUser(int|string $userId, string $monthStart, string $nextMonthStart): array
    {
        return ['income_total' => '0.00', 'expense_total' => '0.00', 'net_flow' => '0.00'];
    }

    public function monthlyExpenseByCategoryForUser(int|string $userId, string $monthStart, string $nextMonthStart): array
    {
        return [];
    }

    private function matching(int|string $userId, array $filters, bool $deleted): array
    {
        $records = array_filter(
            $this->records,
            static function (array $record) use ($userId, $filters, $deleted): bool {
                if ($record['user_id'] !== $userId || ($record['deleted_at'] !== null) !== $deleted) {
                    return false;
                }

                return $record['transaction_date'] >= $filters['month_start']
                    && $record['transaction_date'] < $filters['next_month_start'];
            }
        );

        return array_values($records);
    }
}

final class ControllerFinanceAuth extends AuthService
{
    public function __construct(private readonly ?array $currentUser)
    {
    }

    public function user(): ?array
    {
        return $this->currentUser;
    }
}

final class ControllerFinancePreferences extends UserPreferences
{
    public function __construct()
    {
    }

    public function findForUser(int|string $userId): ?array
    {
        return null;
    }
}

$currentMonthStart = new DateTimeImmutable('first day of this month', new DateTimeZone('Asia/Jakarta'));
$currentMonthFirstDay = $currentMonthStart->format('Y-m-d');
$currentMonthSecondDay = $currentMonthStart->modify('+1 day')->format('Y-m-d');
$currentMonthDefaultTimestamp = $currentMonthFirstDay . ' 00:00:00';
$currentMonthDeletedTimestamp = $currentMonthFirstDay . ' 01:00:00';

$model = new ControllerFinanceTransaction($currentMonthDefaultTimestamp, $currentMonthDeletedTimestamp);
$auth = new ControllerFinanceAuth(['id' => 1, 'name' => 'Owner', 'role' => 'regular_user']);
$preferences = new UserPreferencesService(new ControllerFinancePreferences());
$controller = new FinanceController($auth, new FinanceService($model, new FinanceValidator()), $preferences);
$model->records[77] = [
    'id' => 77,
    'user_id' => 2,
    'type' => 'income',
    'amount' => '500.00',
    'currency_code' => 'IDR',
    'transaction_date' => $currentMonthFirstDay,
    'category_code' => 'salary',
    'description' => 'Private',
    'created_at' => $currentMonthDefaultTimestamp,
    'updated_at' => $currentMonthDefaultTimestamp,
    'deleted_at' => null,
];

$_SESSION = ['csrf_token' => 'valid-token'];
$_GET = [];
$_POST = [];
$emptyTrash = $controller->trash(new Request('GET', '/finance/trash'));
expectFinanceController(
    str_contains($emptyTrash->content(), 'No deleted transactions this month')
        && str_contains($emptyTrash->content(), 'Change the month filter to check for older deleted transactions.'),
    'Empty Finance Trash state did not render its month guidance.'
);
$_POST = ['_token' => 'invalid-token', 'type' => 'income'];
$invalidCsrf = $controller->store(new Request('POST', '/finance/transactions'));
$_POST = ['_token' => 'invalid-token'];
$invalidUpdateCsrf = $controller->update(new Request('POST', '/finance/transactions/77', ['transaction' => '77']));
$invalidDeleteCsrf = $controller->delete(new Request('POST', '/finance/transactions/77/delete', ['transaction' => '77']));
$invalidRestoreCsrf = $controller->restore(new Request('POST', '/finance/transactions/77/restore', ['transaction' => '77']));
expectFinanceController(
    $invalidCsrf->statusCode() === 419
        && $invalidUpdateCsrf->statusCode() === 419
        && $invalidDeleteCsrf->statusCode() === 419
        && $invalidRestoreCsrf->statusCode() === 419,
    'A Finance mutation accepted an invalid CSRF token.'
);

$_POST = [
    '_token' => 'valid-token',
    'type' => 'income',
    'amount' => ['100'],
    'transaction_date' => $currentMonthFirstDay,
    'category_code' => 'salary',
];
$invalidInput = $controller->store(new Request('POST', '/finance/transactions'));
expectFinanceController(
    $invalidInput->statusCode() === 302
        && $invalidInput->header('Location') === '/finance',
    'Finance validation failure did not return to the overview.'
);
$validationPage = $controller->index(new Request('GET', '/finance'));
expectFinanceController(
    str_contains($validationPage->content(), 'Enter a whole Rupiah amount using digits only.')
        && str_contains($validationPage->content(), 'data-open-form="true"')
        && str_contains($validationPage->content(), 'Add transaction'),
    'Finance validation feedback did not reopen the form with its error.'
);

$_POST = [
    '_token' => 'valid-token',
    'type' => 'income',
    'amount' => '100000',
    'transaction_date' => $currentMonthFirstDay,
    'category_code' => 'salary',
    'description' => 'Pay',
    'user_id' => '2',
];
$created = $controller->store(new Request('POST', '/finance/transactions'));
expectFinanceController(
    $created->statusCode() === 302
        && $created->header('Location') === '/finance'
        && $model->records[1]['user_id'] === 1
        && $model->records[1]['amount'] === '100000.00'
        && Flash::pull('success') === 'Transaction created.',
    'Finance controller trusted submitted user_id or did not redirect after creation.'
);

$ownId = '1';
$_POST = [
    '_token' => 'valid-token',
    'type' => 'expense',
    'amount' => '500',
    'transaction_date' => $currentMonthSecondDay,
    'category_code' => 'food',
    'user_id' => '2',
];
$updated = $controller->update(new Request(
    'POST',
    '/finance/transactions/' . $ownId,
    ['transaction' => $ownId]
));
expectFinanceController(
    $updated->statusCode() === 302
        && $updated->header('Location') === '/finance/transactions/' . $ownId
        && $model->records[(int) $ownId]['user_id'] === 1
        && $model->records[(int) $ownId]['amount'] === '500.00',
    'Finance update did not persist the owner’s validated transaction data.'
);
$_GET = [];
$overview = $controller->index(new Request('GET', '/finance'));
expectFinanceController(
    str_contains($overview->content(), 'Total income')
        && str_contains($overview->content(), 'Total expenses')
        && str_contains($overview->content(), 'Monthly net flow')
        && str_contains($overview->content(), 'Expenses by category')
        && str_contains($overview->content(), 'data-finance-money')
        && str_contains($overview->content(), 'Rp ••••••')
        && str_contains($overview->content(), 'data-category-type="expense"')
        && !str_contains($overview->content(), 'Private'),
    'Finance overview did not render masked summaries, categories, or owner-scoped transactions.'
);
$ownDetail = $controller->show(new Request('GET', '/finance/transactions/' . $ownId, ['transaction' => $ownId]));
$largeId = '9223372036854775808';
$model->records[$largeId] = [
    ...$model->records[1],
    'id' => $largeId,
];
$largeDetail = $controller->show(new Request(
    'GET',
    '/finance/transactions/' . $largeId,
    ['transaction' => $largeId]
));
$outOfRangeDetail = $controller->show(new Request(
    'GET',
    '/finance/transactions/18446744073709551616',
    ['transaction' => '18446744073709551616']
));
$otherDetail = $controller->show(new Request('GET', '/finance/transactions/77', ['transaction' => '77']));
expectFinanceController(
    $ownDetail->statusCode() === 200
        && $ownDetail->header('Content-Type') === 'text/html; charset=UTF-8'
        && str_contains($ownDetail->content(), 'Transaction details')
        && str_contains($ownDetail->content(), 'data-finance-money')
        && str_contains($ownDetail->content(), 'data-finance-privacy-toggle'),
    'Owner detail page did not render the Finance UI and privacy controls.'
);
expectFinanceController($otherDetail->statusCode() === 404, 'Cross-user transaction detail did not return 404.');
expectFinanceController(
    $largeDetail->statusCode() === 200 && $outOfRangeDetail->statusCode() === 404,
    'Finance detail did not preserve a valid large ID or reject an out-of-range ID.'
);
$_GET = ['edit' => '1'];
$editDetail = $controller->show(new Request('GET', '/finance/transactions/' . $ownId, ['transaction' => $ownId]));
expectFinanceController(
    str_contains($editDetail->content(), 'data-open-form="true"')
        && str_contains($editDetail->content(), 'Save changes'),
    'Finance detail did not open the edit form for its edit action.'
);
$_GET = [];

$_POST = [
    '_token' => 'valid-token',
    'type' => 'expense',
    'amount' => '500',
    'transaction_date' => $currentMonthFirstDay,
    'category_code' => 'food',
];
$crossUserUpdate = $controller->update(new Request('POST', '/finance/transactions/77', ['transaction' => '77']));
$crossUserDelete = $controller->delete(new Request('POST', '/finance/transactions/77/delete', ['transaction' => '77']));
expectFinanceController(
    $crossUserUpdate->statusCode() === 404 && $crossUserDelete->statusCode() === 404,
    'Cross-user Finance update or delete did not return 404.'
);

$_POST = ['_token' => 'valid-token'];
$deleted = $controller->delete(new Request(
    'POST',
    '/finance/transactions/' . $ownId . '/delete',
    ['transaction' => $ownId]
));
$trashPage = $controller->trash(new Request('GET', '/finance/trash'));
$repeatedDelete = $controller->delete(new Request(
    'POST',
    '/finance/transactions/' . $ownId . '/delete',
    ['transaction' => $ownId]
));
$restored = $controller->restore(new Request(
    'POST',
    '/finance/transactions/' . $ownId . '/restore',
    ['transaction' => $ownId]
));
$repeatedRestore = $controller->restore(new Request(
    'POST',
    '/finance/transactions/' . $ownId . '/restore',
    ['transaction' => $ownId]
));
expectFinanceController(
    $deleted->statusCode() === 302
        && $deleted->header('Location') === '/finance'
        && str_contains($trashPage->content(), 'In Trash')
        && str_contains($trashPage->content(), 'Restore')
        && $repeatedDelete->statusCode() === 404
        && $restored->statusCode() === 302
        && $restored->header('Location') === '/finance',
    'Owner could not soft-delete/restore a transaction or repeated delete was not deterministic.'
);
expectFinanceController($repeatedRestore->statusCode() === 404, 'Repeated Finance restore was not deterministic.');

$_GET = ['q' => ['array']];
$invalidFilters = $controller->index(new Request('GET', '/finance'));
expectFinanceController($invalidFilters->statusCode() === 302, 'Finance list accepted an array search query.');

$unauthenticated = new ControllerFinanceAuth(null);
$middleware = new AuthMiddleware($unauthenticated);
$redirected = $middleware->handle(
    new Request('GET', '/finance'),
    static fn (): Response => Response::json(['should_not_run' => true])
);
expectFinanceController(
    $redirected->statusCode() === 302 && $redirected->header('Location') === '/login',
    'Unauthenticated Finance request was not blocked by authentication middleware.'
);

$routes = file_get_contents(dirname(__DIR__) . '/routes/web.php');
foreach ([
    "get('/finance', [\$financeController, 'index'], [\$authMiddleware])",
    "get('/finance/trash', [\$financeController, 'trash'], [\$authMiddleware])",
    "get('/finance/transactions/{transaction}', [\$financeController, 'show'], [\$authMiddleware])",
    "post('/finance/transactions', [\$financeController, 'store'], [\$authMiddleware])",
    "post('/finance/transactions/{transaction}', [\$financeController, 'update'], [\$authMiddleware])",
    "post('/finance/transactions/{transaction}/delete', [\$financeController, 'delete'], [\$authMiddleware])",
    "post('/finance/transactions/{transaction}/restore', [\$financeController, 'restore'], [\$authMiddleware])",
] as $route) {
    expectFinanceController(str_contains($routes, '$router->' . $route), 'Finance route is missing authentication middleware: ' . $route);
}

fwrite(STDOUT, "Finance controller tests passed with in-memory dependencies.\n");
