<section class="page-header">
    <div>
        <h1>Tasks</h1>
        <p>Keep the next useful action visible and owned by you.</p>
    </div>
    <a class="button button-primary" href="/tasks/create">
        <i class="bi bi-plus-lg" aria-hidden="true"></i>Create task
    </a>
</section>

<?php if (is_string($success)): ?>
    <div class="notice notice-success" role="status">
        <i class="bi bi-check-circle" aria-hidden="true"></i><?= h($success) ?>
    </div>
<?php endif; ?>
<?php if (is_string($error)): ?>
    <div class="notice notice-error" role="alert">
        <i class="bi bi-exclamation-circle" aria-hidden="true"></i><?= h($error) ?>
    </div>
<?php endif; ?>

<?php if ($loadError === null): ?>
    <div class="task-summary" aria-label="Task summary">
        <span><strong><?= h($summary['total']) ?></strong>Total</span>
        <span><strong><?= h($summary['todo']) ?></strong>To do</span>
        <span><strong><?= h($summary['in_progress']) ?></strong>In progress</span>
        <span><strong><?= h($summary['completed']) ?></strong>Completed</span>
    </div>
<?php endif; ?>

<form class="task-filters" method="get" action="/tasks">
    <div class="filter-field filter-search">
        <label class="visually-hidden" for="q">Search tasks</label>
        <div class="filter-input">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input id="q" name="q" value="<?= h($filters['search'] ?? '') ?>" placeholder="Search tasks...">
        </div>
    </div>
    <div class="filter-field">
        <label class="visually-hidden" for="filter-status">Status</label>
        <select id="filter-status" name="status">
            <option value="">All statuses</option>
            <?php foreach (['todo' => 'To do', 'in_progress' => 'In progress', 'completed' => 'Completed'] as $value => $label): ?>
                <option value="<?= h($value) ?>"<?= ($filters['status'] ?? '') === $value ? ' selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-field">
        <label class="visually-hidden" for="filter-priority">Priority</label>
        <select id="filter-priority" name="priority">
            <option value="">All priorities</option>
            <?php foreach (['low', 'medium', 'high', 'urgent'] as $value): ?>
                <option value="<?= h($value) ?>"<?= ($filters['priority'] ?? '') === $value ? ' selected' : '' ?>><?= h(ucfirst($value)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-field">
        <label class="visually-hidden" for="filter-sort">Sort by</label>
        <select id="filter-sort" name="sort">
            <?php foreach (['due_date' => 'Due date', 'priority' => 'Priority', 'created_at' => 'Created', 'updated_at' => 'Updated'] as $value => $label): ?>
                <option value="<?= h($value) ?>"<?= $filters['sort'] === $value ? ' selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-field">
        <label class="visually-hidden" for="filter-direction">Direction</label>
        <select id="filter-direction" name="direction">
            <option value="asc"<?= $filters['direction'] === 'asc' ? ' selected' : '' ?>>Ascending</option>
            <option value="desc"<?= $filters['direction'] === 'desc' ? ' selected' : '' ?>>Descending</option>
        </select>
    </div>
    <div class="filter-field">
        <label class="visually-hidden" for="filter-limit">Per page</label>
        <select id="filter-limit" name="limit">
            <?php foreach ([10, 20, 50, 100] as $limit): ?>
                <option value="<?= $limit ?>"<?= (int) $filters['limit'] === $limit ? ' selected' : '' ?>><?= $limit ?> tasks</option>
            <?php endforeach; ?>
        </select>
    </div>
    <button class="button button-secondary filter-submit" type="submit">Apply filters</button>
</form>

<?php if (is_string($loadError)): ?>
    <section class="empty-panel task-error-panel" role="alert">
        <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
        <h2>Tasks are unavailable</h2>
        <p><?= h($loadError) ?></p>
        <a class="button button-secondary" href="/tasks">Return to the task list</a>
    </section>
<?php elseif ($tasks === []): ?>
    <?php
    $hasFilters = isset($filters['search'])
        || isset($filters['status'])
        || isset($filters['priority'])
        || isset($filters['category']);
    $firstPageFilters = $filters;
    unset($firstPageFilters['offset']);
    $firstPageFilters['page'] = 1;
    ?>
    <section class="empty-panel">
        <i class="bi bi-check2-circle" aria-hidden="true"></i>
        <h2><?= $total > 0 ? 'No tasks on this page' : ($hasFilters ? 'No matching tasks' : 'No tasks yet') ?></h2>
        <p>
            <?php if ($total > 0): ?>
                There are tasks on other pages. Return to the first page to see them.
            <?php elseif ($hasFilters): ?>
                Try another search or adjust the filters.
            <?php else: ?>
                Create a task when you are ready to track the next step.
            <?php endif; ?>
        </p>
        <?php if ($total > 0): ?>
            <a class="button button-secondary" href="/tasks?<?= h(http_build_query($firstPageFilters)) ?>">First page</a>
        <?php elseif ($hasFilters): ?>
            <a class="button button-secondary" href="/tasks">Clear filters</a>
        <?php else: ?>
            <a class="button button-primary" href="/tasks/create">Create task</a>
        <?php endif; ?>
    </section>
<?php else: ?>
    <div class="task-list" role="list">
        <?php
        $taskStatusLabels = [
            'todo' => 'To do',
            'in_progress' => 'In progress',
            'completed' => 'Completed',
        ];
        $taskStatusBadges = [
            'todo' => 'badge-slate',
            'in_progress' => 'badge-cyan',
            'completed' => 'badge-emerald',
        ];
        $taskPriorityBadges = [
            'low' => 'badge-slate',
            'medium' => 'badge-amber',
            'high' => 'badge-rose',
            'urgent' => 'badge-rose',
        ];
        ?>
        <?php foreach ($tasks as $item): ?>
            <?php
            $statusKey = (string) ($item['status'] ?? 'todo');
            $priorityKey = (string) ($item['priority'] ?? 'low');
            ?>
            <article class="task-row" role="listitem">
                <div class="task-row-main">
                    <div class="task-row-title">
                        <span class="status-dot status-<?= h($statusKey) ?>" aria-hidden="true"></span>
                        <a href="/tasks/<?= h($item['id']) ?>/edit"><?= h($item['title']) ?></a>
                    </div>
                    <?php if (!empty($item['description'])): ?>
                        <p><?= h($item['description']) ?></p>
                    <?php endif; ?>
                    <div class="task-meta">
                        <span class="badge <?= h($taskStatusBadges[$statusKey] ?? 'badge-slate') ?>"><?= h($taskStatusLabels[$statusKey] ?? ucfirst(str_replace('_', ' ', $statusKey))) ?></span>
                        <span class="badge <?= h($taskPriorityBadges[$priorityKey] ?? 'badge-slate') ?>"><?= h(ucfirst($priorityKey)) ?> priority</span>
                        <?php if ($item['category']): ?>
                            <span class="badge badge-slate"><?= h($item['category']) ?></span>
                        <?php endif; ?>
                        <?php if (($item['due_date'] ?? null) !== null && $item['due_date'] !== ''): ?>
                            <?php $dueDate = \App\Helpers\PreferenceDateTimeFormatter::formatDate($item['due_date'], $preferences['date_format'] ?? null); ?>
                            <?php if ($dueDate !== null): ?>
                                <span class="task-due-label"><i class="bi bi-calendar3" aria-hidden="true"></i>Due <time datetime="<?= h($item['due_date']) ?>"><?= h($dueDate) ?></time></span>
                            <?php else: ?>
                                <span class="task-due-label">Due date unavailable</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="task-row-actions">
                    <form method="post" action="/tasks/<?= h($item['id']) ?>/status">
                        <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                        <input type="hidden" name="status" value="<?= $item['status'] === 'completed' ? 'todo' : 'completed' ?>">
                        <button class="icon-button" type="submit" aria-label="<?= $item['status'] === 'completed' ? 'Reopen' : 'Complete' ?> <?= h($item['title']) ?>">
                            <i class="bi <?= $item['status'] === 'completed' ? 'bi-arrow-counterclockwise' : 'bi-check2' ?>" aria-hidden="true"></i>
                        </button>
                    </form>
                    <a class="icon-button" href="/tasks/<?= h($item['id']) ?>/edit" aria-label="Edit <?= h($item['title']) ?>">
                        <i class="bi bi-pencil" aria-hidden="true"></i>
                    </a>
                    <form method="post" action="/tasks/<?= h($item['id']) ?>/delete" onsubmit="return confirm('Delete this task?');">
                        <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                        <button class="icon-button danger-button" type="submit" aria-label="Delete <?= h($item['title']) ?>">
                            <i class="bi bi-trash3" aria-hidden="true"></i>
                        </button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if ($pages > 1): ?>
        <nav class="pagination" aria-label="Task pages">
            <?php for ($number = 1; $number <= $pages; $number++): $query = $filters; unset($query['offset']); $query['page'] = $number; ?>
                <a class="<?= $number === $page ? 'is-current' : '' ?>" href="/tasks?<?= h(http_build_query($query)) ?>"<?= $number === $page ? ' aria-current="page"' : '' ?>><?= $number ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
