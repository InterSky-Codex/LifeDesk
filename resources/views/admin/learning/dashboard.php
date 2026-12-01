<div class="learning-admin">
    <header class="page-header">
        <div>
            <p class="eyebrow">Administration</p>
            <h1>Learning Hub</h1>
            <p>Manage the categories and learning materials available in the hub.</p>
        </div>
    </header>

    <?php require __DIR__ . '/_alerts.php'; ?>

    <section class="learning-summary" aria-label="Learning Hub summary">
        <div class="learning-summary-item">
            <h2>Categories</h2>
            <p><?= h($summary['category_count']) ?></p>
        </div>
        <div class="learning-summary-item">
            <h2>Materials</h2>
            <p><?= h($summary['material_count']) ?></p>
        </div>
    </section>

    <section class="learning-management" aria-labelledby="learning-management-title">
        <div class="learning-section-heading">
            <div>
                <p class="eyebrow">Workspace</p>
                <h2 id="learning-management-title">Manage content</h2>
            </div>
        </div>
        <nav class="learning-management-links" aria-label="Learning Hub administration">
            <a class="learning-management-link" href="/admin/learning/categories">
                <span>
                    <strong>Categories</strong>
                    <small>Organize material into named groups.</small>
                </span>
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </a>
            <a class="learning-management-link" href="/admin/learning/materials">
                <span>
                    <strong>Materials</strong>
                    <small>Create drafts and manage publication.</small>
                </span>
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </a>
        </nav>
    </section>
</div>
