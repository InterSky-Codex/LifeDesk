<!doctype html>
<html lang="en" data-theme="dark" data-theme-preference="<?= h($themePreference ?? 'system') ?>" data-nav-open="false">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark light">
    <meta name="theme-color" content="#09090B">
    <meta name="csrf-token" content="<?= h($csrfToken) ?>">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 18 18' fill='none'%3E%3Crect width='18' height='18' rx='4' fill='%2309090B'/%3E%3Crect x='1.5' y='1.5' width='15' height='15' rx='3.5' stroke='%23FAFAFA' stroke-width='1.5'/%3E%3Cpath d='M6 5.75V12.25H11.75' stroke='%23FAFAFA' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <script>
        (() => {
            const root = document.documentElement;
            const preference = root.dataset.themePreference;
            const theme = preference === 'light' || preference === 'dark'
                ? preference
                : (window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');
            root.dataset.theme = theme;
            root.style.colorScheme = theme;
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=JetBrains+Mono:wght@400;500;600&amp;display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap-reboot.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/assets/css/app.css">
    <?php if (($currentPage ?? '') === 'Documentation'): ?>
        <link rel="stylesheet" href="/assets/css/documentation.css">
    <?php endif; ?>
    <?php if (($currentPage ?? '') === 'Calendar'): ?>
        <link rel="stylesheet" href="/assets/vendor/fullcalendar/7.1.5/skeleton.css">
        <link rel="stylesheet" href="/assets/vendor/fullcalendar/7.1.5/themes/classic/theme.css">
        <link rel="stylesheet" href="/assets/vendor/fullcalendar/7.1.5/themes/classic/palette.css">
        <link rel="stylesheet" href="/assets/css/calendar.css">
    <?php endif; ?>
    <?php if (($currentPage ?? '') === 'Notes'): ?>
        <link rel="stylesheet" href="/assets/css/notes.css">
    <?php endif; ?>
    <?php if (($currentPage ?? '') === 'Finance'): ?>
        <link rel="stylesheet" href="/assets/css/finance.css">
    <?php endif; ?>
    <?php if (in_array(($currentPage ?? ''), ['Learning Hub', 'Learning Administration'], true)): ?>
        <link rel="stylesheet" href="/assets/css/learning-admin.css">
    <?php endif; ?>
    <?php if (($currentPage ?? '') === 'User Management'): ?>
        <link rel="stylesheet" href="/assets/css/admin-users.css">
    <?php endif; ?>
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="app-shell">
    <aside class="sidebar" id="app-sidebar" aria-label="Primary navigation" aria-hidden="true" inert tabindex="-1">
        <div class="sidebar-brand">
            <a id="app-navigation-title" href="/dashboard" aria-label="LifeDesk Dashboard">
                <svg class="brand-mark" width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                    <rect x="1.5" y="1.5" width="15" height="15" rx="4" stroke="currentColor" stroke-width="1.5"/>
                    <path d="M6 5.75V12.25H11.75" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span>LifeDesk</span>
            </a>
            <button class="icon-button sidebar-close" type="button" data-nav-close aria-label="Close navigation">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>
        <nav class="sidebar-nav" aria-label="Workspace">
            <p class="nav-group-label">Workspace</p>
            <a class="nav-item<?= ($currentPage ?? 'Dashboard') === 'Dashboard' ? ' is-active' : '' ?>" href="/dashboard" aria-label="Dashboard"<?= ($currentPage ?? 'Dashboard') === 'Dashboard' ? ' aria-current="page"' : '' ?>>
                <i class="bi bi-speedometer2" aria-hidden="true"></i><span>Dashboard</span>
            </a>
            <a class="nav-item<?= ($currentPage ?? '') === 'Tasks' ? ' is-active' : '' ?>" href="/tasks" aria-label="Tasks"<?= ($currentPage ?? '') === 'Tasks' ? ' aria-current="page"' : '' ?>>
                <i class="bi bi-check2-square" aria-hidden="true"></i><span>Tasks</span>
            </a>
            <section class="module-availability" aria-labelledby="planned-modules-title">
                <p class="nav-group-label" id="planned-modules-title">Modules</p>
                <ul>
                    <li><a class="nav-item<?= ($currentPage ?? '') === 'Calendar' ? ' is-active' : '' ?>" href="/calendar" aria-label="Calendar"<?= ($currentPage ?? '') === 'Calendar' ? ' aria-current="page"' : '' ?>><i class="bi bi-calendar3" aria-hidden="true"></i><span>Calendar</span></a></li>
                    <li><a class="nav-item<?= ($currentPage ?? '') === 'Notes' ? ' is-active' : '' ?>" href="/notes" aria-label="Notes"<?= ($currentPage ?? '') === 'Notes' ? ' aria-current="page"' : '' ?>><i class="bi bi-journal-text" aria-hidden="true"></i><span>Notes</span></a></li>
                    <li><a class="nav-item<?= ($currentPage ?? '') === 'Finance' ? ' is-active' : '' ?>" href="/finance" aria-label="Finance"<?= ($currentPage ?? '') === 'Finance' ? ' aria-current="page"' : '' ?>><i class="bi bi-wallet2" aria-hidden="true"></i><span>Finance</span></a></li>
                    <li><a class="nav-item<?= ($currentPage ?? '') === 'Documentation' ? ' is-active' : '' ?>" href="/documentation" aria-label="Documentation"<?= ($currentPage ?? '') === 'Documentation' ? ' aria-current="page"' : '' ?>><i class="bi bi-folder2" aria-hidden="true"></i><span>Documentation</span></a></li>
                    <li><a class="nav-item<?= in_array(($currentPage ?? ''), ['Learning Hub', 'Learning Administration'], true) ? ' is-active' : '' ?>" href="/learning" aria-label="Learning Hub"<?= in_array(($currentPage ?? ''), ['Learning Hub', 'Learning Administration'], true) ? ' aria-current="page"' : '' ?>><i class="bi bi-youtube" aria-hidden="true"></i><span>Learning Hub</span></a></li>
                    <li><a class="nav-item<?= ($currentPage ?? '') === 'Settings' ? ' is-active' : '' ?>" href="/settings" aria-label="Settings"<?= ($currentPage ?? '') === 'Settings' ? ' aria-current="page"' : '' ?>><i class="bi bi-gear" aria-hidden="true"></i><span>Settings</span></a></li>
                </ul>
            </section>
            <?php if (($user['role'] ?? null) === 'administrator'): ?>
                <section class="module-availability" aria-labelledby="admin-modules-title">
                    <p class="nav-group-label" id="admin-modules-title">Administration</p>
                    <ul>
                        <li><a class="nav-item<?= ($currentPage ?? '') === 'User Management' ? ' is-active' : '' ?>" href="/admin/users" aria-label="User Management"<?= ($currentPage ?? '') === 'User Management' ? ' aria-current="page"' : '' ?>><i class="bi bi-people" aria-hidden="true"></i><span>User Management</span></a></li>
                    </ul>
                </section>
            <?php endif; ?>
        </nav>
    </aside>
    <div class="nav-scrim" data-nav-close aria-hidden="true"></div>
    <div class="app-stage">
        <header class="topbar">
            <button class="icon-button nav-toggle" type="button" data-nav-toggle aria-label="Open navigation" aria-controls="app-sidebar" aria-expanded="false">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>
            <nav class="breadcrumbs" aria-label="Breadcrumb"><span>Workspace</span><i class="bi bi-chevron-right" aria-hidden="true"></i><strong><?= h($currentPage ?? 'Dashboard') ?></strong></nav>
            <div class="topbar-actions">
                <button class="icon-button" type="button" data-theme-toggle aria-label="Switch color theme" aria-pressed="true">
                    <i class="bi bi-moon-stars" aria-hidden="true"></i>
                </button>
                <span class="theme-status" data-theme-status role="status" aria-live="polite"></span>
                <details class="profile-menu">
                    <summary aria-label="Open profile menu"><span class="avatar" aria-hidden="true"><i class="bi bi-person" aria-hidden="true"></i></span><span class="profile-name"><?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?></span></summary>
                    <div class="profile-popover">
                        <p class="profile-role"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $user['role'])), ENT_QUOTES, 'UTF-8') ?></p>
                        <form method="post" action="/logout">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <button class="menu-action" type="submit"><i class="bi bi-box-arrow-right" aria-hidden="true"></i>Sign out</button>
                        </form>
                    </div>
                </details>
            </div>
        </header>
        <main id="main-content" class="main-content" tabindex="-1"><?= $content ?></main>
    </div>
</div>
<script src="/assets/js/app.js" defer></script>
<?php if (($currentPage ?? '') === 'Calendar'): ?>
    <script src="/assets/vendor/fullcalendar/7.1.5/all/global.js" defer></script>
    <script src="/assets/vendor/fullcalendar/7.1.5/themes/classic/global.js" defer></script>
    <script src="/assets/js/calendar.js" defer></script>
<?php endif; ?>
<?php if (($currentPage ?? '') === 'Notes'): ?>
    <script src="/assets/js/notes.js" defer></script>
<?php endif; ?>
<?php if (($currentPage ?? '') === 'Finance'): ?>
    <script src="/assets/js/finance.js" defer></script>
<?php endif; ?>
<?php if (($currentPage ?? '') === 'Documentation'): ?>
    <script src="/assets/js/documentation.js" defer></script>
<?php endif; ?>
<?php if (in_array(($currentPage ?? ''), ['Learning Hub', 'Learning Administration'], true)): ?>
    <script src="/assets/js/learning-admin.js" defer></script>
<?php endif; ?>
<?php if (($currentPage ?? '') === 'User Management'): ?>
    <script src="/assets/js/admin-users.js" defer></script>
<?php endif; ?>
</body>
</html>
