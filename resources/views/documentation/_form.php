<form class="task-form document-form" method="post" action="<?= h($action) ?>" data-document-submission>
    <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">

    <?php if (is_string($error ?? null) && $error !== ''): ?>
        <p class="document-notice document-notice-error" role="alert"><?= h($error) ?></p>
    <?php endif; ?>

    <div class="form-field">
        <label for="document-title">Title</label>
        <input
            id="document-title"
            name="title"
            type="text"
            maxlength="180"
            value="<?= h($document['title'] ?? '') ?>"
            autocomplete="off"
            required
        >
    </div>

    <div class="form-field">
        <label for="document-category">Category <span class="document-optional">(optional)</span></label>
        <input
            id="document-category"
            name="category"
            type="text"
            maxlength="80"
            value="<?= h($document['category'] ?? '') ?>"
            autocomplete="off"
        >
    </div>

    <div class="form-field">
        <label for="document-content">Content</label>
        <textarea id="document-content" name="content" rows="16" maxlength="100000" required><?= h($document['content'] ?? '') ?></textarea>
        <p class="document-field-help">Plain text only. HTML is shown as text.</p>
    </div>

    <p class="document-submit-status" data-submit-status role="status" aria-live="polite" hidden></p>
    <div class="form-actions">
        <a class="button button-secondary" href="<?= h($cancelUrl) ?>">Cancel</a>
        <button class="button button-primary" type="submit" data-busy-label="<?= h($busyLabel) ?>">
            <?= h($submitLabel) ?>
        </button>
    </div>
</form>
