<?php

declare(strict_types=1);

use App\Models\Task;
use App\Services\TaskService;
use App\Validators\TaskValidator;

function expectTaskIntegration(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectInvalidTaskIntegration(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (\InvalidArgumentException) {
        return;
    }

    throw new RuntimeException($message);
}

$config = require __DIR__ . '/bootstrap.php';
$database = connectToTestingDatabase($config);
$users = $database->query("SELECT id FROM users WHERE status = 'active' ORDER BY id LIMIT 2")->fetchAll();
expectTaskIntegration(count($users) === 2, 'Two active users are required for ownership integration tests.');

$userA = (int) $users[0]['id'];
$userB = (int) $users[1]['id'];
$tasks = new Task($database);
$service = new TaskService($tasks, new TaskValidator());
$taskCountBefore = (int) $database->query('SELECT COUNT(*) FROM tasks')->fetchColumn();
$userCountBefore = (int) $database->query('SELECT COUNT(*) FROM users')->fetchColumn();
$baselineSummaryA = $service->summaryForUser($userA);
$baselineSummaryB = $service->summaryForUser($userB);
$integrationMarker = 'owner-isolation-' . bin2hex(random_bytes(6));
$database->beginTransaction();

try {
    $taskA = $service->createForUser($userA, [
        'user_id' => $userB,
        'title' => 'Integration task A ' . $integrationMarker,
        'description' => 'Original description',
        'status' => 'todo',
        'priority' => 'high',
        'due_date' => '2026-12-01',
        'category' => 'Integration',
    ]);
    $created = $service->findForUser($taskA, $userA);
    expectTaskIntegration($created !== null && (int) $created['user_id'] === $userA, 'Create did not persist the authenticated owner.');
    expectTaskIntegration($created['description'] === 'Original description' && $created['category'] === 'Integration', 'Create did not persist permitted fields.');

    $taskB = $service->createForUser($userB, ['title' => 'Integration task B', 'status' => 'todo', 'priority' => 'low']);
    expectTaskIntegration($service->findForUser($taskB, $userA) === null, 'User A read User B task.');
    expectTaskIntegration($service->updateForUser($taskB, $userA, ['title' => 'Attack', 'status' => 'completed', 'priority' => 'urgent']) === null, 'User A updated User B task.');
    expectTaskIntegration($service->deleteForUser($taskB, $userA) === false, 'User A deleted User B task.');
    expectTaskIntegration($service->findForUser($taskB, $userB)['title'] === 'Integration task B', 'Unauthorized action changed User B task.');

    $searchMarker = 'task-search-' . bin2hex(random_bytes(6));
    $titleMatch = $service->createForUser($userA, [
        'title' => 'Title match ' . $searchMarker, 'description' => 'No matching description',
    ]);
    $descriptionMatch = $service->createForUser($userA, [
        'title' => 'Description match', 'description' => 'Description contains ' . $searchMarker,
    ]);
    $foreignMatch = $service->createForUser($userB, [
        'title' => 'Foreign match ' . $searchMarker, 'description' => 'Private search fixture',
    ]);
    expectTaskIntegration(
        count($service->listForUser($userA, ['search' => 'Title match ' . $searchMarker])) === 1,
        'Task search did not match a title.'
    );
    expectTaskIntegration(
        count($service->listForUser($userA, ['search' => 'Description contains ' . $searchMarker])) === 1,
        'Task search did not match a description.'
    );
    expectTaskIntegration(
        $service->listForUser($userA, ['search' => 'missing-' . $searchMarker]) === [],
        'Task search returned results for a term with no matches.'
    );

    $specialSearch = 'literal%_\\q-' . bin2hex(random_bytes(4));
    $specialMatch = $service->createForUser($userA, [
        'title' => 'Exact ' . $specialSearch, 'description' => null,
    ]);
    $wildcardDecoy = $service->createForUser($userA, [
        'title' => 'Exact ' . str_replace(['%', '_'], ['X', 'Y'], $specialSearch),
        'description' => null,
    ]);
    $specialResults = $service->listForUser($userA, ['search' => $specialSearch]);
    expectTaskIntegration(
        count($specialResults) === 1 && (int) $specialResults[0]['id'] === $specialMatch,
        'Task search did not treat wildcard characters literally.'
    );
    expectTaskIntegration(
        $service->findForUser($wildcardDecoy, $userA) !== null,
        'Special-character decoy fixture was not created.'
    );

    for ($index = 0; $index < 10; ++$index) {
        $service->createForUser($userA, [
            'title' => 'Paginated ' . $searchMarker . ' ' . $index, 'description' => null,
        ]);
    }
    $searchFilters = ['search' => $searchMarker];
    $searchCount = $service->countForUser($userA, $searchFilters);
    $firstSearchPage = $service->listForUser($userA, $searchFilters + ['limit' => 10, 'offset' => 0]);
    $secondSearchPage = $service->listForUser($userA, $searchFilters + ['limit' => 10, 'offset' => 10]);
    expectTaskIntegration($searchCount === 12, 'Search count included another user or missed matching tasks.');
    expectTaskIntegration(
        count($firstSearchPage) === 10 && count($secondSearchPage) === 2,
        'Search result pages did not agree with the search count.'
    );
    expectTaskIntegration(
        array_reduce(
            [...$firstSearchPage, ...$secondSearchPage],
            static fn (bool $owned, array $task): bool => $owned && (int) $task['user_id'] === $userA,
            true
        ),
        'Search pagination returned another user task.'
    );
    expectTaskIntegration(
        $service->findForUser($foreignMatch, $userB) !== null,
        'Foreign-user search fixture was not created.'
    );

    $completed = $service->updateForUser($taskA, $userA, [
        'title' => 'Updated integration task A ' . $integrationMarker,
        'description' => 'Updated description',
        'status' => 'completed',
        'priority' => 'urgent',
        'due_date' => '2026-12-02',
        'category' => 'Updated',
        'completed_at' => '1999-01-01 00:00:00',
    ]);
    expectTaskIntegration($completed !== null && $completed['completed_at'] !== null && $completed['completed_at'] !== '1999-01-01 00:00:00', 'Completion timestamp was not assigned by the server.');
    expectTaskIntegration(
        $completed['title'] === 'Updated integration task A ' . $integrationMarker
        && $completed['priority'] === 'urgent',
        'Update did not persist permitted fields.'
    );

    $reopened = $service->updateForUser($taskA, $userA, [
        'title' => 'Updated integration task A ' . $integrationMarker,
        'status' => 'todo',
        'priority' => 'urgent',
    ]);
    expectTaskIntegration($reopened !== null && $reopened['completed_at'] === null, 'Reopening a task did not clear completed_at.');

    $taskASecond = $service->createForUser($userA, [
        'title' => 'Integration task A second ' . $integrationMarker, 'status' => 'in_progress', 'priority' => 'medium',
    ]);
    $list = $service->listForUser($userA, [
        'search' => $integrationMarker, 'sort' => 'due_date', 'direction' => 'asc', 'limit' => 10,
    ]);
    expectTaskIntegration(count($list) === 2 && array_reduce($list, static fn (bool $owned, array $task): bool => $owned && (int) $task['user_id'] === $userA, true), 'List included a task not owned by User A.');
    $summary = $service->summaryForUser($userA);
    expectTaskIntegration(
        $summary['total'] === $baselineSummaryA['total'] + 16
        && $summary['todo'] === $baselineSummaryA['todo'] + 15
        && $summary['in_progress'] === $baselineSummaryA['in_progress'] + 1,
        'Summary did not remain owner-scoped.'
    );
    expectTaskIntegration(
        $service->summaryForUser($userB)['total'] === $baselineSummaryB['total'] + 2,
        'User B summary included User A tasks.'
    );

    expectInvalidTaskIntegration(static fn () => $service->createForUser($userA, ['title' => '', 'status' => 'todo', 'priority' => 'low']), 'Empty title was accepted.');
    expectInvalidTaskIntegration(static fn () => $service->createForUser($userA, ['title' => str_repeat('a', 181), 'status' => 'todo', 'priority' => 'low']), 'Overlong title was accepted.');
    expectInvalidTaskIntegration(static fn () => $service->createForUser($userA, ['title' => 'Invalid', 'description' => str_repeat('a', 65536), 'status' => 'todo', 'priority' => 'low']), 'Overlong description was accepted.');
    expectInvalidTaskIntegration(static fn () => $service->createForUser($userA, ['title' => 'Invalid', 'category' => str_repeat('a', 81), 'status' => 'todo', 'priority' => 'low']), 'Overlong category was accepted.');
    expectInvalidTaskIntegration(static fn () => $service->createForUser($userA, ['title' => 'Invalid', 'status' => 'invalid', 'priority' => 'low']), 'Invalid status was accepted.');
    expectInvalidTaskIntegration(static fn () => $service->createForUser($userA, ['title' => 'Invalid', 'status' => 'todo', 'priority' => 'invalid']), 'Invalid priority was accepted.');
    expectInvalidTaskIntegration(static fn () => $service->createForUser($userA, ['title' => 'Invalid', 'status' => 'todo', 'priority' => 'low', 'due_date' => '2026-02-30']), 'Invalid due date was accepted.');
    expectInvalidTaskIntegration(static fn () => $service->listForUser($userA, ['sort' => 'title']), 'Invalid sort was accepted.');
    expectInvalidTaskIntegration(static fn () => $service->listForUser($userA, ['direction' => 'sideways']), 'Invalid direction was accepted.');
    expectInvalidTaskIntegration(static fn () => $service->listForUser($userA, ['limit' => 101]), 'Invalid limit was accepted.');

    $invalidUserId = (int) $database->query('SELECT COALESCE(MAX(id), 0) + 1000000 FROM users')->fetchColumn();
    try {
        $tasks->createForUser($invalidUserId, [
            'title' => 'Foreign key test', 'description' => null, 'status' => 'todo', 'priority' => 'low',
            'due_date' => null, 'category' => null, 'completed_at' => null,
        ]);
        throw new RuntimeException('Foreign key accepted a nonexistent user ID.');
    } catch (\PDOException) {
    }

    $temporaryEmail = 'task-cascade-' . bin2hex(random_bytes(8)) . '@example.invalid';
    $statement = $database->prepare(
        "INSERT INTO users (name, email, password_hash, role, status)
         VALUES (:name, :email, :password_hash, 'regular_user', 'active')"
    );
    $statement->execute([
        'name' => 'Task Cascade Test',
        'email' => $temporaryEmail,
        'password_hash' => password_hash('transaction-only-password', PASSWORD_DEFAULT),
    ]);
    $temporaryUserId = (int) $database->lastInsertId();
    $temporaryTask = $service->createForUser($temporaryUserId, ['title' => 'Cascade task', 'status' => 'todo', 'priority' => 'low']);
    $statement = $database->prepare('DELETE FROM users WHERE id = :id');
    $statement->execute(['id' => $temporaryUserId]);
    $statement = $database->prepare('SELECT COUNT(*) FROM tasks WHERE id = :id');
    $statement->execute(['id' => $temporaryTask]);
    expectTaskIntegration((int) $statement->fetchColumn() === 0, 'Deleting the temporary user did not cascade to its task.');
    expectTaskIntegration($service->findForUser($taskASecond, $userA) !== null, 'Cascade deleted another user task.');

    expectTaskIntegration($service->deleteForUser($taskASecond, $userA), 'Owner could not delete their task.');
    expectTaskIntegration($service->findForUser($taskASecond, $userA) === null, 'Deleted task remained visible.');
} finally {
    if ($database->inTransaction()) {
        $database->rollBack();
    }
}

expectTaskIntegration(
    (int) $database->query('SELECT COUNT(*) FROM tasks')->fetchColumn() === $taskCountBefore,
    'PDO integration test did not roll back its task fixtures.'
);
expectTaskIntegration(
    (int) $database->query('SELECT COUNT(*) FROM users')->fetchColumn() === $userCountBefore,
    'PDO integration test did not roll back its user fixture.'
);
fwrite(STDOUT, "Task PDO integration tests passed.\n");
