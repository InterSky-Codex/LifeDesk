<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\UnsignedBigIntId;
use InvalidArgumentException;

class DashboardService
{
    public function __construct(private readonly TaskService $tasks)
    {
    }

    public function forUser(array $user): array
    {
        $userId = UnsignedBigIntId::normalize($user['id'] ?? null);
        if ($userId === null) {
            throw new InvalidArgumentException('Authenticated user ID is invalid.');
        }
        $userId = UnsignedBigIntId::toPhpValue($userId);
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Asia/Jakarta'));
        $through = $today->modify('+7 days');
        $taskSummary = $this->tasks->dashboardSummaryForUser($userId, $today);
        $taskSummary['completion_rate'] = $taskSummary['total'] > 0
            ? round(($taskSummary['completed'] / $taskSummary['total']) * 100, 1)
            : 0.0;

        return [
            'user' => [
                'name' => $user['name'],
                'role' => $user['role'],
            ],
            'taskSummary' => $taskSummary,
            'upcomingTasks' => $this->tasks->dashboardUpcomingForUser($userId, $today, $through),
            'recentTasks' => $this->tasks->dashboardRecentForUser($userId),
            'urgentTasks' => $this->tasks->dashboardUrgentForUser($userId),
        ];
    }
}
