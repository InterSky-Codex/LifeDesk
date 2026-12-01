<?php if (is_string($success) && $success !== ''): ?>
    <div class="notice notice-success" role="status">
        <i class="bi bi-check-circle" aria-hidden="true"></i>
        <?= h($success) ?>
    </div>
<?php endif; ?>
<?php if (is_string($error) && $error !== ''): ?>
    <div class="notice notice-error" role="alert">
        <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
        <?= h($error) ?>
    </div>
<?php endif; ?>
