<section class="document-detail-page" aria-labelledby="document-title">
    <header class="document-page-header">
        <a class="document-back-link" href="/documentation">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            Documentation
        </a>
        <?php if (is_string($success ?? null) && $success !== ''): ?>
            <p class="document-notice document-notice-success" role="status"><?= h($success) ?></p>
        <?php endif; ?>
        <?php if (is_string($error ?? null) && $error !== ''): ?>
            <p class="document-notice document-notice-error" role="alert"><?= h($error) ?></p>
        <?php endif; ?>
        <p class="eyebrow">Document</p>
        <h1 id="document-title"><?= h($document['title']) ?></h1>
        <div class="document-detail-meta">
            <?php if ((int) ($document['is_pinned'] ?? 0) === 1): ?>
                <span class="document-pin-label"><i class="bi bi-pin-angle-fill" aria-hidden="true"></i>Pinned</span>
            <?php endif; ?>
            <?php if (is_string($document['category'] ?? null) && $document['category'] !== ''): ?>
                <span><?= h($document['category']) ?></span>
            <?php endif; ?>
            <?php if (is_string($document['updated_at'] ?? null) && $document['updated_at'] !== ''): ?>
                <span>Updated <time><?= h($document['updated_at']) ?></time></span>
            <?php endif; ?>
        </div>
        <nav class="document-actions" aria-label="Document actions">
            <a class="button button-secondary" href="/documentation/<?= h($document['id']) ?>/edit">
                <i class="bi bi-pencil" aria-hidden="true"></i>
                Edit
            </a>
            <a class="button button-danger" href="/documentation/<?= h($document['id']) ?>/delete">
                <i class="bi bi-trash3" aria-hidden="true"></i>
                Delete
            </a>
        </nav>
    </header>

    <article class="document-content"><?= h($document['content']) ?></article>
</section>
