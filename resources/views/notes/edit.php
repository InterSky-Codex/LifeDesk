<div class="notes-form-page">
    <header class="page-header notes-form-header">
        <div>
            <p class="eyebrow">Notes</p>
            <h1>Edit note</h1>
            <p>Update the title, body, or category.</p>
        </div>
        <a class="button button-secondary" href="/notes/<?= h($note['id']) ?>">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            Back to note
        </a>
    </header>

    <?php if (is_string($error)): ?>
        <div class="notice notice-error" role="alert">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <?= h($error) ?>
        </div>
    <?php endif; ?>

    <form class="task-form notes-form" method="post" action="/notes/<?= h($note['id']) ?>" data-notes-submit data-busy-label="Saving changes...">
        <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
        <?php require __DIR__ . '/_form.php'; ?>
        <div class="notes-form-footer">
            <p class="notes-submit-status" data-submit-status role="status" aria-live="polite"></p>
            <div class="form-actions">
                <a class="button button-secondary" href="/notes/<?= h($note['id']) ?>">Cancel</a>
                <button class="button button-primary" type="submit">
                    <i class="bi bi-check2" aria-hidden="true"></i>
                    Save changes
                </button>
            </div>
        </div>
    </form>
</div>
