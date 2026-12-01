<div class="learning-detail-view">
    <header class="page-header">
        <div>
            <p class="eyebrow"><a href="/learning"><i class="bi bi-chevron-left" aria-hidden="true"></i> Learning Hub</a></p>
            <h1>Material not found</h1>
            <p>The requested learning material could not be found or is not yet published.</p>
        </div>
    </header>

    <section class="learning-panel" aria-label="Error details">
        <div class="learning-empty" role="status">
            <h3>Content unavailable</h3>
            <p><?= h($message ?? 'This material may have been moved, unpublished, or does not exist.') ?></p>
        </div>
        <div class="learning-detail-footer" style="margin-top: 1.5rem;">
            <a class="button button-primary" href="/learning">Back to Learning Hub</a>
        </div>
    </section>
</div>
