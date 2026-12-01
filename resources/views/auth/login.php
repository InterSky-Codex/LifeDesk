<!doctype html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark light">
    <meta name="theme-color" content="#09090B">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 18 18' fill='none'%3E%3Crect width='18' height='18' rx='4' fill='%2309090B'/%3E%3Crect x='1.5' y='1.5' width='15' height='15' rx='3.5' stroke='%23FAFAFA' stroke-width='1.5'/%3E%3Cpath d='M6 5.75V12.25H11.75' stroke='%23FAFAFA' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
    <title>Sign in | LifeDesk</title>
    <script>
        (() => {
            const saved = localStorage.getItem('lifedesk-theme');
            const theme = saved === 'light' || saved === 'dark'
                ? saved
                : (window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');
            document.documentElement.dataset.theme = theme;
            document.documentElement.style.colorScheme = theme;
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=JetBrains+Mono:wght@400;500;600&amp;display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap-reboot.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/assets/css/app.css">
    <script src="/assets/js/auth-theme.js" defer></script>
</head>
<body class="auth-page">
<main class="auth-card">
    <div class="auth-card-top">
        <a class="auth-brand auth-brand-link" href="/" aria-label="LifeDesk home">
            <svg class="brand-mark" width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                <rect x="1.5" y="1.5" width="15" height="15" rx="4" stroke="currentColor" stroke-width="1.5"/>
                <path d="M6 5.75V12.25H11.75" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span>LifeDesk</span>
        </a>
        <button
            class="icon-button auth-theme-toggle"
            type="button"
            data-theme-toggle
            aria-label="Switch to light theme"
            aria-pressed="true"
        >
            <i class="bi bi-moon-stars" aria-hidden="true"></i>
        </button>
    </div>
    <span class="auth-theme-status" data-theme-status role="status" aria-live="polite"></span>
    <h1>Sign in</h1>
    <p>Access your LifeDesk workspace.</p>
    <?php if ($error !== null): ?>
        <div class="form-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <form method="post" action="/login">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <label for="email">Email address</label>
        <input id="email" name="email" type="email" autocomplete="email" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" required>
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button class="primary-button" type="submit">Sign in</button>
    </form>
    <p class="auth-footer">
        Need an account? <a class="text-link" href="/register">Create an account</a>
    </p>
    <p class="auth-footer auth-footer-secondary">
        <a class="text-link" href="/">Back to home</a>
    </p>
</main>
</body>
</html>
