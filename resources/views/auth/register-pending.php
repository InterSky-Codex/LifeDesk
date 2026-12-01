<!doctype html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark light">
    <meta name="theme-color" content="#09090B">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 18 18' fill='none'%3E%3Crect width='18' height='18' rx='4' fill='%2309090B'/%3E%3Crect x='1.5' y='1.5' width='15' height='15' rx='3.5' stroke='%23FAFAFA' stroke-width='1.5'/%3E%3Cpath d='M6 5.75V12.25H11.75' stroke='%23FAFAFA' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
    <title>Registration submitted | LifeDesk</title>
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
</head>
<body class="auth-page">
<main class="auth-card">
    <div class="auth-brand">
        <svg class="brand-mark" width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true">
            <rect x="1.5" y="1.5" width="15" height="15" rx="4" stroke="currentColor" stroke-width="1.5"/>
            <path d="M6 5.75V12.25H11.75" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <span>LifeDesk</span>
    </div>
    <h1>Account pending approval</h1>
    <div class="auth-notice-panel" role="status">
        <i class="bi bi-hourglass-split" aria-hidden="true"></i>
        <div>
            <p>Your registration has been received and your account is currently awaiting administrator approval.</p>
            <p>You will be able to sign in once an administrator activates your account.</p>
        </div>
    </div>
    <a class="button button-primary auth-return-button" href="/login">Return to sign in</a>
</main>
</body>
</html>
