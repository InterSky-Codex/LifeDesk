<div class="notes-show-page">
    <header class="page-header notes-show-header">
        <div>
            <p class="eyebrow">Notes</p>
            <h1><?= h($note['title']) ?></h1>
            <div class="notes-detail-meta">
                <?php if ($note['category'] !== null): ?>
                    <span class="notes-category"><?= h($note['category']) ?></span>
                <?php endif; ?>
                <?php if ((int) $note['is_pinned'] === 1): ?>
                    <span class="notes-pin-label"><i class="bi bi-pin-angle-fill" aria-hidden="true"></i>Pinned</span>
                <?php endif; ?>
                <time datetime="<?= h(str_replace(' ', 'T', $note['updated_at'])) ?>">Updated <?= h($note['updated_at']) ?></time>
            </div>
        </div>
        <a class="button button-secondary" href="/notes">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            Back to notes
        </a>
    </header>

    <?php if (is_string($success)): ?>
        <div class="notice notice-success" role="status">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <?= h($success) ?>
        </div>
    <?php endif; ?>
    <?php if (is_string($error)): ?>
        <div class="notice notice-error" role="alert">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <?= h($error) ?>
        </div>
    <?php endif; ?>

    <section class="notes-show-content" aria-label="Note content">
        <article class="notes-content"><?= h($note['body']) ?></article>
        <nav class="notes-detail-actions" aria-label="Note actions">
            <a class="button button-secondary" href="/notes/<?= h($note['id']) ?>/edit">
                <i class="bi bi-pencil" aria-hidden="true"></i>
                Edit
            </a>
            <form method="post" action="/notes/<?= h($note['id']) ?>/pin" data-notes-submit data-busy-label="<?= (int) $note['is_pinned'] === 1 ? 'Unpinning...' : 'Pinning...' ?>">
                <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                <input type="hidden" name="is_pinned" value="<?= (int) $note['is_pinned'] === 1 ? '0' : '1' ?>">
                <button class="button button-secondary" type="submit">
                    <i class="bi bi-pin-angle" aria-hidden="true"></i>
                    <?= (int) $note['is_pinned'] === 1 ? 'Unpin' : 'Pin' ?>
                </button>
            </form>
            <form method="post" action="/notes/<?= h($note['id']) ?>/delete" data-notes-submit data-busy-label="Deleting..." onsubmit="return confirm('Delete this note permanently?');">
                <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                <button class="button notes-button-danger" type="submit">
                    <i class="bi bi-trash3" aria-hidden="true"></i>
                    Delete
                </button>
            </form>
        </nav>
        <p class="notes-submit-status" data-submit-status role="status" aria-live="polite"></p>
    </section>
</div>
