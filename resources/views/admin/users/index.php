<?php

$activeStatus = $filters['status'] ?? '';
$searchQuery = $filters['search'] ?? '';
$items = $directory['items'] ?? [];
$currentPageNum = (int) ($directory['page'] ?? 1);
$totalPages = (int) ($directory['total_pages'] ?? 1);
$totalMatching = (int) ($directory['total'] ?? 0);
$currentAdminIdStr = (string) ($currentAdminId ?? '');

$buildUrl = static function (array $overrides = []) use ($activeStatus, $searchQuery, $currentPageNum): string {
    $params = [
        'status' => $overrides['status'] ?? $activeStatus,
        'q' => $overrides['q'] ?? $searchQuery,
        'page' => $overrides['page'] ?? $currentPageNum,
    ];
    $query = [];
    if ($params['status'] !== '') {
        $query['status'] = $params['status'];
    }
    if ($params['q'] !== '') {
        $query['q'] = $params['q'];
    }
    if ((int) $params['page'] > 1) {
        $query['page'] = (int) $params['page'];
    }

    return $query === [] ? '/admin/users' : '/admin/users?' . http_build_query($query);
};

$statusTabs = [
    '' => ['label' => 'All accounts', 'count' => (int) ($metrics['total'] ?? 0)],
    'pending' => ['label' => 'Pending', 'count' => (int) ($metrics['pending'] ?? 0)],
    'active' => ['label' => 'Active', 'count' => (int) ($metrics['active'] ?? 0)],
    'rejected' => ['label' => 'Rejected', 'count' => (int) ($metrics['rejected'] ?? 0)],
    'inactive' => ['label' => 'Inactive', 'count' => (int) ($metrics['inactive'] ?? 0)],
];

$hasActiveFilters = $activeStatus !== '' || $searchQuery !== '';
?>
<div class="admin-users">
    <header class="page-header">
        <div>
            <h1>User Management</h1>
            <p>Review pending registrations, manage administrator roles, and control account access.</p>
        </div>
    </header>

    <?php if (is_string($success ?? null) && $success !== ''): ?>
        <div class="notice notice-success" role="status">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <span><?= h($success) ?></span>
        </div>
    <?php endif; ?>

    <?php if (is_string($error ?? null) && $error !== ''): ?>
        <div class="notice notice-error" role="alert">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <span><?= h($error) ?></span>
        </div>
    <?php endif; ?>

    <?php if (is_string($loadError ?? null) && $loadError !== ''): ?>
        <div class="notice notice-error" role="alert">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <span><?= h($loadError) ?></span>
        </div>
    <?php endif; ?>

    <nav class="admin-users-summary" aria-label="Account status summary">
        <?php foreach ($statusTabs as $tabValue => $tabInfo): ?>
            <?php $isCurrent = $activeStatus === $tabValue; ?>
            <a
                class="admin-summary-tab<?= $isCurrent ? ' is-current' : '' ?>"
                href="<?= h($buildUrl(['status' => $tabValue, 'page' => 1])) ?>"
                <?= $isCurrent ? 'aria-current="page"' : '' ?>
            >
                <span class="admin-summary-label"><?= h($tabInfo['label']) ?></span>
                <strong class="admin-summary-value"><?= h($tabInfo['count']) ?></strong>
            </a>
        <?php endforeach; ?>
    </nav>

    <section class="admin-users-panel" aria-labelledby="users-directory-title">
        <div class="admin-users-heading">
            <div>
                <h2 id="users-directory-title">Account directory</h2>
            </div>
            <span class="admin-users-count"><?= h($totalMatching) ?> matching</span>
        </div>

        <form class="admin-users-filters" method="get" action="/admin/users">
            <div class="form-field admin-users-search">
                <label class="visually-hidden" for="user-search">Search name or email</label>
                <input
                    id="user-search"
                    name="q"
                    type="search"
                    maxlength="100"
                    value="<?= h($searchQuery) ?>"
                    placeholder="Search users by name or email..."
                >
            </div>
            <div class="form-field">
                <label class="visually-hidden" for="user-status-filter">Status</label>
                <select id="user-status-filter" name="status">
                    <option value="">All statuses</option>
                    <option value="pending"<?= $activeStatus === 'pending' ? ' selected' : '' ?>>Pending</option>
                    <option value="active"<?= $activeStatus === 'active' ? ' selected' : '' ?>>Active</option>
                    <option value="rejected"<?= $activeStatus === 'rejected' ? ' selected' : '' ?>>Rejected</option>
                    <option value="inactive"<?= $activeStatus === 'inactive' ? ' selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="admin-filter-actions">
                <button class="button button-secondary" type="submit">Apply filters</button>
                <?php if ($hasActiveFilters): ?>
                    <a class="button button-ghost" href="/admin/users">Clear filters</a>
                <?php endif; ?>
            </div>
        </form>

        <?php if ($items === []): ?>
            <div class="admin-users-empty" role="status">
                <h3><?= $hasActiveFilters ? 'No matching user accounts' : 'No user accounts found' ?></h3>
                <p><?= $hasActiveFilters ? 'No accounts match the active search or status filter.' : 'Registered accounts will appear here when available.' ?></p>
                <?php if ($hasActiveFilters): ?>
                    <a class="button button-secondary" href="/admin/users">Show all accounts</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="admin-users-list" role="list">
                <?php foreach ($items as $item): ?>
                    <?php
                    $userId = (string) ($item['id'] ?? '');
                    $userName = (string) ($item['name'] ?? '');
                    $userEmail = (string) ($item['email'] ?? '');
                    $userRole = (string) ($item['role'] ?? 'regular_user');
                    $userStatus = (string) ($item['status'] ?? 'pending');
                    $createdAt = (string) ($item['created_at'] ?? '');
                    $roleLabel = ucwords(str_replace('_', ' ', $userRole));
                    $statusLabel = ucfirst($userStatus);
                    $encodedId = rawurlencode($userId);
                    $isCurrentAdmin = $currentAdminIdStr !== '' && $userId === $currentAdminIdStr;
                    ?>
                    <article class="admin-user-row" role="listitem">
                        <div class="admin-user-identity">
                            <h3><?= h($userName) ?></h3>
                            <p class="admin-user-email"><?= h($userEmail) ?></p>
                            <div class="admin-user-meta">
                                <?php if ($createdAt !== ''): ?>
                                    <time datetime="<?= h(str_replace(' ', 'T', $createdAt)) ?>">Registered <?= h($createdAt) ?></time>
                                <?php endif; ?>
                                <?php if ($isCurrentAdmin): ?>
                                    <span class="admin-self-indicator">Your account</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="admin-user-badges">
                            <span class="user-role-badge user-role-badge--<?= h($userRole) ?>">
                                <?= h($roleLabel) ?>
                            </span>
                            <span class="user-status-badge user-status-badge--<?= h($userStatus) ?>">
                                <?= h($statusLabel) ?>
                            </span>
                        </div>

                        <div class="admin-user-actions">
                            <?php if ($userStatus === 'pending'): ?>
                                <form method="post" action="/admin/users/<?= h($encodedId) ?>/approve" data-confirm-form>
                                    <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                                    <input type="hidden" name="filter_q" value="<?= h($searchQuery) ?>">
                                    <input type="hidden" name="filter_status" value="<?= h($activeStatus) ?>">
                                    <input type="hidden" name="filter_page" value="<?= h($currentPageNum) ?>">
                                    <button
                                        class="button button-secondary button-sm"
                                        type="submit"
                                        data-confirm-title="Approve account"
                                        data-confirm-message="Approve <?= h($userName) ?> (<?= h($userEmail) ?>)? Their status will change from Pending to Active and they will be able to sign in."
                                        data-confirm-button="Approve account"
                                    >
                                        Approve
                                    </button>
                                </form>
                                <form method="post" action="/admin/users/<?= h($encodedId) ?>/reject" data-confirm-form>
                                    <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                                    <input type="hidden" name="filter_q" value="<?= h($searchQuery) ?>">
                                    <input type="hidden" name="filter_status" value="<?= h($activeStatus) ?>">
                                    <input type="hidden" name="filter_page" value="<?= h($currentPageNum) ?>">
                                    <button
                                        class="button button-danger button-sm"
                                        type="submit"
                                        data-confirm-title="Reject account"
                                        data-confirm-message="Reject <?= h($userName) ?> (<?= h($userEmail) ?>)? Their status will change from Pending to Rejected and they will not be able to sign in."
                                        data-confirm-button="Reject account"
                                        data-confirm-tone="danger"
                                    >
                                        Reject
                                    </button>
                                </form>
                            <?php elseif ($userStatus === 'rejected'): ?>
                                <form method="post" action="/admin/users/<?= h($encodedId) ?>/reopen" data-confirm-form>
                                    <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                                    <input type="hidden" name="filter_q" value="<?= h($searchQuery) ?>">
                                    <input type="hidden" name="filter_status" value="<?= h($activeStatus) ?>">
                                    <input type="hidden" name="filter_page" value="<?= h($currentPageNum) ?>">
                                    <button
                                        class="button button-secondary button-sm"
                                        type="submit"
                                        data-confirm-title="Reopen rejected account"
                                        data-confirm-message="Reopen <?= h($userName) ?> (<?= h($userEmail) ?>)? Their status will change from Rejected back to Pending for review."
                                        data-confirm-button="Reopen account"
                                    >
                                        Reopen
                                    </button>
                                </form>
                            <?php elseif ($userStatus === 'active'): ?>
                                <?php if ($isCurrentAdmin): ?>
                                    <span class="admin-action-none">Self-changes disabled</span>
                                <?php else: ?>
                                    <?php if ($userRole === 'regular_user'): ?>
                                        <form method="post" action="/admin/users/<?= h($encodedId) ?>/role" data-confirm-form>
                                            <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                                            <input type="hidden" name="role" value="administrator">
                                            <input type="hidden" name="filter_q" value="<?= h($searchQuery) ?>">
                                            <input type="hidden" name="filter_status" value="<?= h($activeStatus) ?>">
                                            <input type="hidden" name="filter_page" value="<?= h($currentPageNum) ?>">
                                            <button
                                                class="button button-secondary button-sm"
                                                type="submit"
                                                data-confirm-title="Promote to administrator"
                                                data-confirm-message="Promote <?= h($userName) ?> (<?= h($userEmail) ?>) from Regular User to Administrator? They will gain administrative access to User Management and Learning Administration."
                                                data-confirm-button="Promote to administrator"
                                            >
                                                Promote
                                            </button>
                                        </form>
                                    <?php elseif ($userRole === 'administrator'): ?>
                                        <form method="post" action="/admin/users/<?= h($encodedId) ?>/role" data-confirm-form>
                                            <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                                            <input type="hidden" name="role" value="regular_user">
                                            <input type="hidden" name="filter_q" value="<?= h($searchQuery) ?>">
                                            <input type="hidden" name="filter_status" value="<?= h($activeStatus) ?>">
                                            <input type="hidden" name="filter_page" value="<?= h($currentPageNum) ?>">
                                            <button
                                                class="button button-secondary button-sm"
                                                type="submit"
                                                data-confirm-title="Demote to regular user"
                                                data-confirm-message="Demote <?= h($userName) ?> (<?= h($userEmail) ?>) from Administrator to Regular User? Their account remains Active without administrative privileges."
                                                data-confirm-button="Demote to regular user"
                                            >
                                                Demote
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" action="/admin/users/<?= h($encodedId) ?>/deactivate" data-confirm-form>
                                        <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                                        <input type="hidden" name="filter_q" value="<?= h($searchQuery) ?>">
                                        <input type="hidden" name="filter_status" value="<?= h($activeStatus) ?>">
                                        <input type="hidden" name="filter_page" value="<?= h($currentPageNum) ?>">
                                        <button
                                            class="button button-danger button-sm"
                                            type="submit"
                                            data-confirm-title="Deactivate account"
                                            data-confirm-message="Deactivate <?= h($userName) ?> (<?= h($userEmail) ?>)? Their status will change from Active to Inactive and they will lose workspace access until reactivated."
                                            data-confirm-button="Deactivate account"
                                            data-confirm-tone="danger"
                                        >
                                            Deactivate
                                        </button>
                                    </form>
                                <?php endif; ?>
                            <?php elseif ($userStatus === 'inactive'): ?>
                                <form method="post" action="/admin/users/<?= h($encodedId) ?>/reactivate" data-confirm-form>
                                    <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                                    <input type="hidden" name="filter_q" value="<?= h($searchQuery) ?>">
                                    <input type="hidden" name="filter_status" value="<?= h($activeStatus) ?>">
                                    <input type="hidden" name="filter_page" value="<?= h($currentPageNum) ?>">
                                    <button
                                        class="button button-secondary button-sm"
                                        type="submit"
                                        data-confirm-title="Reactivate account"
                                        data-confirm-message="Reactivate <?= h($userName) ?> (<?= h($userEmail) ?>)? Their status will change from Inactive to Active and they will be able to sign in with their existing password."
                                        data-confirm-button="Reactivate account"
                                    >
                                        Reactivate
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <?php
                $firstPage = max(1, $currentPageNum - 2);
                $lastPage = min($totalPages, $currentPageNum + 2);
                ?>
                <nav class="pagination admin-users-pagination" aria-label="User directory pages">
                    <?php if ($currentPageNum > 1): ?>
                        <a class="admin-pagination-step" href="<?= h($buildUrl(['page' => $currentPageNum - 1])) ?>">Previous</a>
                    <?php endif; ?>
                    <?php for ($number = $firstPage; $number <= $lastPage; $number++): ?>
                        <a
                            class="<?= $number === $currentPageNum ? 'is-current' : '' ?>"
                            href="<?= h($buildUrl(['page' => $number])) ?>"
                            <?= $number === $currentPageNum ? 'aria-current="page"' : '' ?>
                        >
                            <?= h($number) ?>
                        </a>
                    <?php endfor; ?>
                    <?php if ($currentPageNum < $totalPages): ?>
                        <a class="admin-pagination-step" href="<?= h($buildUrl(['page' => $currentPageNum + 1])) ?>">Next</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <dialog id="user-action-dialog" class="admin-confirm-dialog" aria-labelledby="user-action-title" aria-describedby="user-action-description">
        <div class="admin-confirm-card">
            <h2 id="user-action-title">Confirm action</h2>
            <p id="user-action-description"></p>
            <div class="admin-confirm-actions">
                <button class="button button-secondary" type="button" data-confirm-cancel>Cancel</button>
                <button class="button button-primary" type="button" data-confirm-accept>Confirm</button>
            </div>
        </div>
    </dialog>
</div>
