<?php

$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
$todayDate = \App\Helpers\PreferenceDateTimeFormatter::formatDate(
    $today->format('Y-m-d'),
    $preferences['date_format'] ?? null
);
$statusLabels = [
    'todo' => 'To do',
    'in_progress' => 'In progress',
    'completed' => 'Completed',
];
$statusBadgeClasses = [
    'todo' => 'badge-slate',
    'in_progress' => 'badge-cyan',
    'completed' => 'badge-emerald',
];
$priorityLabels = [
    'low' => 'Low',
    'medium' => 'Medium',
    'high' => 'High',
    'urgent' => 'Urgent',
];
$priorityBadgeClasses = [
    'low' => 'badge-slate',
    'medium' => 'badge-amber',
    'high' => 'badge-rose',
    'urgent' => 'badge-rose',
];
?>

<section class="dashboard-header" aria-labelledby="dashboard-title">
    <div>
        <h1 id="dashboard-title">Dashboard</h1>
        <div class="dashboard-subtitle-row">
            <p>Welcome back, <?= h($user['name']) ?>.</p>
            <?php if ($todayDate !== null): ?>
                <span class="dashboard-date-pill"><time datetime="<?= h($today->format('Y-m-d')) ?>"><?= h($todayDate) ?></time></span>
            <?php endif; ?>
        </div>
    </div>
    <a class="button button-primary dashboard-create-link" href="/tasks/create">
        <i class="bi bi-plus-lg" aria-hidden="true"></i>Create task
    </a>
</section>

<section class="metric-bar" aria-label="Task statistics">
    <article class="metric-cell">
        <div class="metric-cell-top">
            <h2>Total tasks</h2>
            <i class="bi bi-list-task metric-cell-icon" aria-hidden="true"></i>
        </div>
        <p class="metric-cell-value"><?= h($taskSummary['total']) ?></p>
    </article>
    <article class="metric-cell">
        <div class="metric-cell-top">
            <h2>To do</h2>
            <i class="bi bi-circle metric-cell-icon" aria-hidden="true"></i>
        </div>
        <p class="metric-cell-value"><?= h($taskSummary['todo']) ?></p>
    </article>
    <article class="metric-cell metric-cell--progress">
        <div class="metric-cell-top">
            <h2>In progress</h2>
            <i class="bi bi-arrow-repeat metric-cell-icon" aria-hidden="true"></i>
        </div>
        <p class="metric-cell-value"><?= h($taskSummary['in_progress']) ?></p>
    </article>
    <article class="metric-cell metric-cell--success">
        <div class="metric-cell-top">
            <h2>Completed</h2>
            <i class="bi bi-check2-circle metric-cell-icon" aria-hidden="true"></i>
        </div>
        <p class="metric-cell-value"><?= h($taskSummary['completed']) ?></p>
    </article>
    <article class="metric-cell metric-cell--danger">
        <div class="metric-cell-top">
            <h2>Overdue</h2>
            <i class="bi bi-exclamation-triangle metric-cell-icon" aria-hidden="true"></i>
        </div>
        <p class="metric-cell-value"><?= h($taskSummary['overdue']) ?></p>
    </article>
</section>

<div class="dashboard-grid">
    <section class="dashboard-card progress-card" aria-labelledby="progress-title">
        <div class="card-heading">
            <h2 id="progress-title">Completion</h2>
            <i class="bi bi-check2-circle" aria-hidden="true"></i>
        </div>
        <?php if ($taskSummary['total'] === 0): ?>
            <div class="empty-state">
                <p>No tasks yet.</p>
                <span>Create a task to start tracking your progress.</span>
                <a class="text-link" href="/tasks/create">Create task</a>
            </div>
        <?php else: ?>
            <div class="progress-content">
                <p class="progress-rate"><?= h(number_format((float) $taskSummary['completion_rate'], 1)) ?>%</p>
                <label id="dashboard-completion-label" for="dashboard-completion">Task completion</label>
                <progress id="dashboard-completion" class="dashboard-progress" aria-labelledby="dashboard-completion-label" value="<?= h($taskSummary['completion_rate']) ?>" max="100">
                    <?= h($taskSummary['completion_rate']) ?>%
                </progress>
                <p class="progress-caption"><?= h($taskSummary['completed']) ?> of <?= h($taskSummary['total']) ?> tasks completed</p>
            </div>
        <?php endif; ?>
    </section>

    <section class="dashboard-card upcoming-card" aria-labelledby="upcoming-title">
        <div class="card-heading">
            <h2 id="upcoming-title">Upcoming deadlines</h2>
            <a class="card-action-link" href="/tasks">View tasks <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </div>
        <?php if ($upcomingTasks === []): ?>
            <div class="empty-state empty-state--compact">
                <i class="bi bi-calendar-check" aria-hidden="true"></i>
                <div>
                    <p>No upcoming deadlines.</p>
                    <span>No open tasks are due in the next seven days.</span>
                </div>
            </div>
        <?php else: ?>
            <ul class="dashboard-task-list">
                <?php foreach ($upcomingTasks as $task): ?>
                    <?php
                    $dueDate = \App\Helpers\PreferenceDateTimeFormatter::formatDate($task['due_date'] ?? null, $preferences['date_format'] ?? null);
                    $priorityKey = (string) ($task['priority'] ?? '');
                    $statusKey = (string) ($task['status'] ?? '');
                    ?>
                    <li>
                        <div class="dashboard-task-main">
                            <a href="/tasks/<?= h($task['id']) ?>/edit"><?= h($task['title']) ?></a>
                            <?php if ($dueDate !== null): ?>
                                <p class="dashboard-task-caption"><time datetime="<?= h($task['due_date']) ?>"><?= h($dueDate) ?></time></p>
                            <?php else: ?>
                                <p class="dashboard-task-caption">Due date unavailable</p>
                            <?php endif; ?>
                        </div>
                        <div class="dashboard-task-badges">
                            <span class="badge <?= h($priorityBadgeClasses[$priorityKey] ?? 'badge-slate') ?>"><?= h($priorityLabels[$priorityKey] ?? 'Unknown') ?></span>
                            <span class="badge <?= h($statusBadgeClasses[$statusKey] ?? 'badge-slate') ?>"><?= h($statusLabels[$statusKey] ?? 'Unknown') ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="dashboard-card recent-card" aria-labelledby="recent-title">
        <div class="card-heading">
            <h2 id="recent-title">Recent tasks</h2>
            <a class="card-action-link" href="/tasks">All tasks <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </div>
        <?php if ($recentTasks === []): ?>
            <div class="empty-state empty-state--compact">
                <i class="bi bi-inbox" aria-hidden="true"></i>
                <div>
                    <p>No recent tasks.</p>
                    <span>Tasks you create or update will appear here.</span>
                </div>
            </div>
        <?php else: ?>
            <ul class="dashboard-task-list">
                <?php foreach ($recentTasks as $task): ?>
                    <?php
                    $updatedAt = \App\Helpers\PreferenceDateTimeFormatter::formatTimestamp(
                        $task['updated_at'] ?? null,
                        $preferences['date_format'] ?? null,
                        $preferences['time_format'] ?? null
                    );
                    $statusKey = (string) ($task['status'] ?? '');
                    ?>
                    <li>
                        <div class="dashboard-task-main">
                            <a href="/tasks/<?= h($task['id']) ?>/edit"><?= h($task['title']) ?></a>
                            <?php if ($updatedAt !== null): ?>
                                <p class="dashboard-task-caption">Updated <time datetime="<?= h($updatedAt['datetime']) ?>"><?= h($updatedAt['display']) ?></time></p>
                            <?php else: ?>
                                <p class="dashboard-task-caption">Updated time unavailable</p>
                            <?php endif; ?>
                        </div>
                        <div class="dashboard-task-badges">
                            <span class="badge <?= h($statusBadgeClasses[$statusKey] ?? 'badge-slate') ?>"><?= h($statusLabels[$statusKey] ?? 'Unknown') ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="dashboard-card urgent-card" aria-labelledby="urgent-title">
        <div class="card-heading">
            <h2 id="urgent-title">Urgent tasks</h2>
            <a class="card-action-link" href="/tasks?priority=urgent">Filter urgent <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </div>
        <?php if ($urgentTasks === []): ?>
            <div class="empty-state empty-state--compact">
                <i class="bi bi-check2-all" aria-hidden="true"></i>
                <div>
                    <p>No open urgent tasks.</p>
                    <span>Urgent tasks that are not completed will appear here.</span>
                </div>
            </div>
        <?php else: ?>
            <ul class="dashboard-task-list">
                <?php foreach ($urgentTasks as $task): ?>
                    <?php
                    $priorityKey = (string) ($task['priority'] ?? '');
                    $statusKey = (string) ($task['status'] ?? '');
                    ?>
                    <li>
                        <div class="dashboard-task-main">
                            <a href="/tasks/<?= h($task['id']) ?>/edit"><?= h($task['title']) ?></a>
                            <?php if (($task['due_date'] ?? null) !== null): ?>
                                <?php $dueDate = \App\Helpers\PreferenceDateTimeFormatter::formatDate($task['due_date'] ?? null, $preferences['date_format'] ?? null); ?>
                                <?php if ($dueDate !== null): ?>
                                    <p class="dashboard-task-caption">Due <time datetime="<?= h($task['due_date']) ?>"><?= h($dueDate) ?></time></p>
                                <?php else: ?>
                                    <p class="dashboard-task-caption">Due date unavailable</p>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <div class="dashboard-task-badges">
                            <span class="badge <?= h($priorityBadgeClasses[$priorityKey] ?? 'badge-slate') ?>"><?= h($priorityLabels[$priorityKey] ?? 'Unknown') ?></span>
                            <span class="badge <?= h($statusBadgeClasses[$statusKey] ?? 'badge-slate') ?>"><?= h($statusLabels[$statusKey] ?? 'Unknown') ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="dashboard-card module-card" aria-labelledby="calendar-module-title">
        <div class="card-heading">
            <div class="module-card-head">
                <span class="module-icon-badge" aria-hidden="true"><i class="bi bi-calendar3"></i></span>
                <h2 id="calendar-module-title">Calendar</h2>
            </div>
        </div>
        <p class="module-coming-copy">View your schedule, switch between month or agenda views, and add events.</p>
        <div class="module-card-actions">
            <a class="text-link module-open-link" href="/calendar">Open Calendar <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
        </div>
    </section>

    <section class="dashboard-card module-card" aria-labelledby="notes-module-title">
        <div class="card-heading">
            <div class="module-card-head">
                <span class="module-icon-badge" aria-hidden="true"><i class="bi bi-journal-text"></i></span>
                <h2 id="notes-module-title">Notes</h2>
            </div>
        </div>
        <p class="module-coming-copy">Create, search, pin, and organize your private notes.</p>
        <div class="module-card-actions">
            <a class="text-link module-open-link" href="/notes">Open Notes <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
        </div>
    </section>

    <section class="dashboard-card module-card" aria-labelledby="finance-module-title">
        <div class="card-heading">
            <div class="module-card-head">
                <span class="module-icon-badge" aria-hidden="true"><i class="bi bi-wallet2"></i></span>
                <h2 id="finance-module-title">Finance</h2>
            </div>
        </div>
        <p class="module-coming-copy">Record IDR income and expenses, review monthly net flow, and track spending by category.</p>
        <div class="module-card-actions">
            <a class="text-link module-open-link" href="/finance">Open Finance <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
            <a class="button button-secondary button-sm" href="/finance/trash">View Trash</a>
        </div>
    </section>
</div>
