<!doctype html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark light">
    <meta name="theme-color" content="#09090B">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 18 18' fill='none'%3E%3Crect width='18' height='18' rx='4' fill='%2309090B'/%3E%3Crect x='1.5' y='1.5' width='15' height='15' rx='3.5' stroke='%23FAFAFA' stroke-width='1.5'/%3E%3Cpath d='M6 5.75V12.25H11.75' stroke='%23FAFAFA' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
    <title>Create account | LifeDesk</title>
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
    <h1>Create account</h1>
    <p>Register for a LifeDesk account. New accounts require administrator approval before sign-in.</p>
    <?php if (isset($errors['form']) && is_string($errors['form'])): ?>
        <div class="form-error" role="alert"><?= htmlspecialchars($errors['form'], ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <form method="post" action="/register" novalidate>
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

        <label for="name">Full name</label>
        <input
            id="name"
            name="name"
            type="text"
            autocomplete="name"
            maxlength="120"
            value="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
            <?= isset($errors['name']) ? 'aria-invalid="true" aria-describedby="name-error"' : '' ?>
            required
        >
        <?php if (isset($errors['name']) && is_string($errors['name'])): ?>
            <p id="name-error" class="field-error" role="alert"><?= htmlspecialchars($errors['name'], ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <label for="email">Email address</label>
        <input
            id="email"
            name="email"
            type="email"
            autocomplete="email"
            maxlength="254"
            value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
            <?= isset($errors['email']) ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>
            required
        >
        <?php if (isset($errors['email']) && is_string($errors['email'])): ?>
            <p id="email-error" class="field-error" role="alert"><?= htmlspecialchars($errors['email'], ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <label for="password">Password</label>
        <input
            id="password"
            name="password"
            type="password"
            autocomplete="new-password"
            aria-describedby="<?= isset($errors['password']) ? 'password-error password-hint' : 'password-hint' ?>"
            <?= isset($errors['password']) ? 'aria-invalid="true"' : '' ?>
            required
        >
        <p id="password-hint" class="field-hint">Use at least 12 characters.</p>
        <?php if (isset($errors['password']) && is_string($errors['password'])): ?>
            <p id="password-error" class="field-error" role="alert"><?= htmlspecialchars($errors['password'], ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <label for="password_confirmation">Confirm password</label>
        <input
            id="password_confirmation"
            name="password_confirmation"
            type="password"
            autocomplete="new-password"
            <?= isset($errors['password_confirmation']) ? 'aria-invalid="true" aria-describedby="password-confirmation-error"' : '' ?>
            required
        >
        <?php if (isset($errors['password_confirmation']) && is_string($errors['password_confirmation'])): ?>
            <p id="password-confirmation-error" class="field-error" role="alert"><?= htmlspecialchars($errors['password_confirmation'], ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <button class="primary-button" type="submit">Create account</button>
    </form>
    <p class="auth-footer">
        Already have an account? <a class="text-link" href="/login">Sign in</a>
    </p>
</main>
</body>
</html>
