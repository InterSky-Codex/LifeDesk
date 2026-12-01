<?php

declare(strict_types=1);

use App\Models\Task;
use App\Services\TaskService;
use App\Validators\TaskValidator;
use App\Database\MigrationSchemaInspector;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectTask(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectInvalidTask(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException) {
        return;
    }

    throw new RuntimeException($message);
}

final class InMemoryTask extends Task
{
    /** @var array<int, array> */
    private array $records = [];
    private int $nextId = 1;

    public function __construct()
    {
    }

    public function createForUser(int|string $userId, array $task): int
    {
        $id = $this->nextId++;
        $this->records[$id] = [
            'id' => $id,
            'user_id' => $userId,
            ...$task,
            'created_at' => '2026-11-26 00:00:00',
            'updated_at' => '2026-11-26 00:00:00',
        ];

        return $id;
    }

    public function findForUser(int $taskId, int|string $userId): ?array
    {
        $task = $this->records[$taskId] ?? null;

        return $task !== null && $task['user_id'] === $userId ? $task : null;
    }

    public function listForUser(int|string $userId, array $options): array
    {
        return array_values(array_filter(
            $this->records,
            static fn (array $task): bool => $task['user_id'] === $userId
        ));
    }

    public function updateForUser(int $taskId, int|string $userId, array $task): void
    {
        if ($this->findForUser($taskId, $userId) === null) {
            return;
        }

        $this->records[$taskId] = [...$this->records[$taskId], ...$task];
    }

    public function deleteForUser(int $taskId, int|string $userId): bool
    {
        if ($this->findForUser($taskId, $userId) === null) {
            return false;
        }

        unset($this->records[$taskId]);

        return true;
    }

    public function summaryForUser(int|string $userId): array
    {
        $summary = ['total' => 0, 'todo' => 0, 'in_progress' => 0, 'completed' => 0, 'overdue' => 0];
        foreach ($this->records as $task) {
            if ($task['user_id'] !== $userId) {
                continue;
            }

            ++$summary['total'];
            ++$summary[$task['status']];
        }

        return $summary;
    }
}

$tasks = new InMemoryTask();
$service = new TaskService($tasks, new TaskValidator());
$input = [
    'user_id' => 2,
    'title' => '  Pay invoice  ',
    'description' => '  Finance team follow-up.  ',
    'status' => 'todo',
    'priority' => 'high',
    'due_date' => '2026-12-01',
    'category' => '  Finance  ',
];

$taskA = $service->createForUser(1, $input);
$created = $service->findForUser($taskA, 1);
expectTask($created !== null, 'Created task could not be found by its owner.');
expectTask($created['user_id'] === 1, 'Submitted user_id was trusted instead of the authenticated user ID.');
expectTask($created['title'] === 'Pay invoice', 'Task title was not normalized.');
expectTask($created['description'] === 'Finance team follow-up.', 'Task description was not retained.');
expectTask($created['category'] === 'Finance', 'Task category was not retained.');

$taskB = $service->createForUser(2, ['title' => 'Private task', 'status' => 'todo', 'priority' => 'low']);
expectTask($service->findForUser($taskB, 1) === null, 'User A could read User B task.');
expectTask($service->updateForUser($taskB, 1, ['title' => 'Changed', 'status' => 'completed', 'priority' => 'urgent']) === null, 'User A could update User B task.');
expectTask($service->deleteForUser($taskB, 1) === false, 'User A could delete User B task.');
expectTask($service->findForUser($taskB, 2)['title'] === 'Private task', 'Unauthorized update modified User B task.');

$completed = $service->updateForUser($taskA, 1, [
    'title' => 'Pay invoice', 'description' => null, 'status' => 'completed', 'priority' => 'high',
    'due_date' => '2026-12-01', 'category' => 'Finance', 'completed_at' => '1999-01-01 00:00:00',
]);
expectTask($completed !== null && $completed['completed_at'] !== null && $completed['completed_at'] !== '1999-01-01 00:00:00', 'Completed task did not receive a server timestamp.');
$reopened = $service->updateForUser($taskA, 1, ['title' => 'Pay invoice', 'status' => 'todo', 'priority' => 'high']);
expectTask($reopened !== null && $reopened['completed_at'] === null, 'Reopened task retained completed_at.');

expectInvalidTask(static fn () => $service->createForUser(1, ['title' => '', 'status' => 'todo', 'priority' => 'low']), 'Empty title was accepted.');
expectInvalidTask(static fn () => $service->createForUser(1, ['title' => str_repeat('a', 181), 'status' => 'todo', 'priority' => 'low']), 'Overlong title was accepted.');
expectInvalidTask(static fn () => $service->createForUser(1, ['title' => 'Invalid', 'status' => 'done', 'priority' => 'low']), 'Invalid status was accepted.');
expectInvalidTask(static fn () => $service->createForUser(1, ['title' => 'Invalid', 'status' => 'todo', 'priority' => 'now']), 'Invalid priority was accepted.');
expectInvalidTask(static fn () => $service->createForUser(1, ['title' => 'Invalid', 'status' => 'todo', 'priority' => 'low', 'due_date' => '2026-02-30']), 'Invalid due date was accepted.');
expectInvalidTask(static fn () => $service->listForUser(1, ['sort' => 'title']), 'Invalid task sort was accepted.');

$service->createForUser(1, ['title' => 'Second A', 'status' => 'in_progress', 'priority' => 'medium']);
$summaryA = $service->summaryForUser(1);
$summaryB = $service->summaryForUser(2);
expectTask($summaryA['total'] === 2 && $summaryA['todo'] === 1 && $summaryA['in_progress'] === 1, 'Task summary included incorrect counts for User A.');
expectTask($summaryB['total'] === 1 && $summaryB['todo'] === 1, 'Task summary included another user task.');
expectTask($service->deleteForUser($taskA, 1), 'Owner could not delete their task.');
expectTask($service->findForUser($taskA, 1) === null, 'Deleted task remained visible to its owner.');

$migration = require dirname(__DIR__) . '/database/migrations/20261126_002_create_tasks.php';
$schema = $migration['schema']['tasks'];
expectTask($schema['foreign_keys']['tasks_user_fk']['on_delete'] === 'CASCADE', 'Task foreign key ON DELETE contract is incorrect.');
expectTask($schema['foreign_keys']['tasks_user_fk']['on_update'] === 'RESTRICT', 'Task foreign key ON UPDATE contract is incorrect.');
expectTask($schema['foreign_keys']['tasks_user_fk']['columns'][0] === [
    'local_column' => 'user_id', 'sequence' => 1, 'referenced_table' => 'users', 'referenced_column' => 'id',
], 'Task foreign key column contract is incorrect.');
expectTask(isset($schema['indexes']['tasks_user_due_index'], $schema['indexes']['tasks_user_status_due_index'], $schema['indexes']['tasks_user_priority_due_index'], $schema['indexes']['tasks_user_category_index']), 'Expected task indexes are missing from the migration contract.');
expectTask($schema['indexes']['tasks_user_due_index']['columns'] === [
    ['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
    ['name' => 'due_date', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
], 'Task due-date index contract is incorrect.');

$inspector = new MigrationSchemaInspector();
$missingDueIndex = $schema;
unset($missingDueIndex['indexes']['tasks_user_due_index']);
$differences = $inspector->schemaDifferences($schema, $missingDueIndex, 'tasks');
expectTask(count($differences) === 1 && str_contains($differences[0], 'tasks_user_due_index'), 'Migration schema inspector did not detect a missing task due-date index.');

fwrite(STDOUT, "Task foundation tests passed.\n");
