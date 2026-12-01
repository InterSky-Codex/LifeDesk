<?php

declare(strict_types=1);

use App\Models\Task;
use App\Services\DashboardService;
use App\Services\TaskService;
use App\Validators\TaskValidator;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectDashboard(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class DashboardTaskDouble extends Task
{
    public array $calls = [];
    public array $summary = [
        'total' => 4,
        'todo' => 1,
        'in_progress' => 1,
        'completed' => 2,
        'overdue' => 1,
    ];

    public function __construct()
    {
    }

    public function dashboardSummaryForUser(int|string $userId, string $today): array
    {
        $this->calls['summary'] = [$userId, $today];

        return $this->summary;
    }

    public function dashboardUpcomingForUser(int|string $userId, string $today, string $through): array
    {
        $this->calls['upcoming'] = [$userId, $today, $through];

        return [['id' => 11]];
    }

    public function dashboardRecentForUser(int|string $userId): array
    {
        $this->calls['recent'] = [$userId];

        return [['id' => 12]];
    }

    public function dashboardUrgentForUser(int|string $userId): array
    {
        $this->calls['urgent'] = [$userId];

        return [['id' => 13]];
    }
}

$taskModel = new DashboardTaskDouble();
$service = new DashboardService(new TaskService($taskModel, new TaskValidator()));
$dashboard = $service->forUser(['id' => 7, 'name' => 'Admin User', 'role' => 'admin']);
$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
$through = $today->modify('+7 days');

expectDashboard($taskModel->calls['summary'] === [7, $today->format('Y-m-d')], 'Dashboard statistics did not use the authenticated user and Jakarta date.');
expectDashboard($taskModel->calls['upcoming'] === [7, $today->format('Y-m-d'), $through->format('Y-m-d')], 'Upcoming range did not include today through seven days ahead.');
expectDashboard($taskModel->calls['recent'] === [7] && $taskModel->calls['urgent'] === [7], 'Dashboard task lists did not use the authenticated owner ID.');
expectDashboard($dashboard['taskSummary']['completion_rate'] === 50.0, 'Completion rate was calculated incorrectly.');
expectDashboard($dashboard['upcomingTasks'] === [['id' => 11]] && $dashboard['recentTasks'] === [['id' => 12]] && $dashboard['urgentTasks'] === [['id' => 13]], 'Dashboard task lists were not passed through.');

$taskModel->summary = [
    'total' => 0,
    'todo' => 0,
    'in_progress' => 0,
    'completed' => 0,
    'overdue' => 0,
];
$emptyDashboard = $service->forUser(['id' => 8, 'name' => 'Empty User', 'role' => 'user']);
expectDashboard($emptyDashboard['taskSummary']['completion_rate'] === 0.0, 'Empty task summary did not produce a zero completion rate.');

fwrite(STDOUT, "Dashboard service tests passed.\n");
