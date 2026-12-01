<div class="finance-page">
    <section class="finance-empty-state finance-error-state" role="alert">
        <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
        <h1><?= h($title) ?></h1>
        <p><?= h($message) ?></p>
        <a class="button button-secondary" href="<?= h($returnUrl) ?>">Try again</a>
    </section>
</div>
