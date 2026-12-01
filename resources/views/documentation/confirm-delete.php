<section class="document-delete-page" aria-labelledby="delete-document-title">
    <header class="document-page-header">
        <a class="document-back-link" href="/documentation/<?= h($documentId) ?>">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            Back to document
        </a>
        <p class="eyebrow">Permanent deletion</p>
        <h1 id="delete-document-title">Delete this document?</h1>
    </header>

    <div class="document-confirm-panel">
        <p>You are about to permanently delete <strong><?= h($document['title']) ?></strong>.</p>
        <p>This action cannot be undone.</p>
        <form method="post" action="/documentation/<?= h($documentId) ?>/delete" data-document-submission>
            <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
            <p class="document-submit-status" data-submit-status role="status" aria-live="polite" hidden></p>
            <div class="document-actions">
                <a class="button button-secondary" href="/documentation/<?= h($documentId) ?>">Cancel</a>
                <button class="button button-danger" type="submit" data-busy-label="Deleting...">
                    Delete document
                </button>
            </div>
        </form>
    </div>
</section>
