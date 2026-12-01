<section class="notes-error-state" role="alert">
    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
    <div>
        <h1>Notes are unavailable</h1>
        <p><?= h($message) ?></p>
    </div>
    <a class="button button-secondary" href="<?= h($returnUrl) ?>">
        <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
        Return to notes
    </a>
</section>
