<div class="notes-form-page">
    <header class="page-header notes-form-header">
        <div>
            <p class="eyebrow">Notes</p>
            <h1>Create a note</h1>
            <p>Write a title and plain-text body. Category is optional.</p>
        </div>
        <a class="button button-secondary" href="/notes">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            Back to notes
        </a>
    </header>

    <?php if (is_string($error)): ?>
        <div class="notice notice-error" role="alert">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <?= h($error) ?>
        </div>
    <?php endif; ?>

    <form class="task-form notes-form" method="post" action="/notes" data-notes-submit data-busy-label="Saving note...">
        <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
        <?php require __DIR__ . '/_form.php'; ?>
        <div class="notes-form-footer">
            <p class="notes-submit-status" data-submit-status role="status" aria-live="polite"></p>
            <div class="form-actions">
                <a class="button button-secondary" href="/notes">Cancel</a>
                <button class="button button-primary" type="submit">
                    <i class="bi bi-check2" aria-hidden="true"></i>
                    Save note
                </button>
            </div>
        </div>
    </form>
</div>
