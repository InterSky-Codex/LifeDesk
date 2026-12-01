<div class="learning-admin">
    <header class="page-header">
        <div>
            <p class="eyebrow"><a href="/admin/learning/materials">Materials</a></p>
            <h1><?= h($material['title']) ?></h1>
            <p><?= h($material['description']) ?></p>
        </div>
        <a class="button button-secondary" href="/admin/learning/materials">Back to materials</a>
    </header>

    <?php require __DIR__ . '/_alerts.php'; ?>

    <section class="learning-panel learning-material-detail" aria-labelledby="material-details-title">
        <div class="learning-section-heading">
            <div>
                <p class="eyebrow">Material details</p>
                <h2 id="material-details-title">Content and metadata</h2>
            </div>
            <span class="learning-status learning-status--<?= h($material['status']) ?>"><?= h(ucfirst($material['status'])) ?></span>
        </div>
        <dl class="learning-details">
            <div><dt>Type</dt><dd><?= h(str_replace('_', ' ', ucfirst($material['type']))) ?></dd></div>
            <div><dt>Slug</dt><dd><?= h($material['slug']) ?></dd></div>
            <div>
                <dt>Category</dt>
                <dd>
                    <?php
                    $detailCategoryName = null;
                    foreach ($categories as $categoryOption) {
                        if ((string) $categoryOption['id'] === (string) ($material['category_id'] ?? '')) {
                            $detailCategoryName = $categoryOption['name'];
                            break;
                        }
                    }
                    ?>
                    <?= $detailCategoryName === null ? 'None' : h($detailCategoryName) ?>
                </dd>
            </div>
            <div><dt>Created</dt><dd><time datetime="<?= h(str_replace(' ', 'T', $material['created_at'])) ?>"><?= h($material['created_at']) ?></time></dd></div>
            <div><dt>Updated</dt><dd><time datetime="<?= h(str_replace(' ', 'T', $material['updated_at'])) ?>"><?= h($material['updated_at']) ?></time></dd></div>
            <?php if (is_string($material['published_at'] ?? null)): ?>
                <div><dt>Published</dt><dd><time datetime="<?= h(str_replace(' ', 'T', $material['published_at'])) ?>"><?= h($material['published_at']) ?></time></dd></div>
            <?php endif; ?>
        </dl>

        <?php if ($material['type'] === 'article'): ?>
            <section class="learning-content-section" aria-labelledby="article-content-title">
                <h3 id="article-content-title">Article content</h3>
                <div class="learning-article-content"><?= h($material['article_content'] ?? '') ?></div>
            </section>
        <?php elseif ($material['type'] === 'youtube'): ?>
            <section class="learning-content-section" aria-labelledby="youtube-source-title">
                <h3 id="youtube-source-title">YouTube source</h3>
                <p>Video ID: <code><?= h($material['youtube_video_id'] ?? '') ?></code></p>
                <?php if ($safeSourceUrl !== null): ?>
                    <a class="button button-secondary learning-external-link" href="<?= h($safeSourceUrl) ?>" target="_blank" rel="noopener noreferrer">Open YouTube in a new tab</a>
                <?php endif; ?>
                <p class="learning-help">Video content is not loaded on this page.</p>
            </section>
        <?php elseif ($material['type'] === 'external_resource'): ?>
            <section class="learning-content-section" aria-labelledby="external-source-title">
                <h3 id="external-source-title">External resource</h3>
                <?php if ($safeSourceUrl !== null): ?>
                    <a class="learning-url" href="<?= h($safeSourceUrl) ?>" target="_blank" rel="noopener noreferrer"><?= h($safeSourceUrl) ?></a>
                <?php else: ?>
                    <p>No safe HTTP or HTTPS resource URL is available.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </section>

    <section class="learning-panel learning-edit-panel" aria-labelledby="material-edit-title">
        <div class="learning-section-heading">
            <div>
                <p class="eyebrow">Content</p>
                <h2 id="material-edit-title">Edit material</h2>
            </div>
        </div>
        <?php
        $action = '/admin/learning/materials/' . rawurlencode((string) $material['id']) . '/update';
        $cancelUrl = '/admin/learning/materials/' . rawurlencode((string) $material['id']);
        $submitLabel = 'Save changes';
        $idPrefix = 'edit-material';
        $formType = $material['type'];
        require __DIR__ . '/_material-form.php';
        ?>
    </section>

    <section class="learning-admin-actions" aria-label="Material actions">
        <?php if ($material['status'] === 'draft'): ?>
            <form method="post" action="/admin/learning/materials/<?= h(rawurlencode((string) $material['id'])) ?>/publish" onsubmit="return confirm('Publish this material?');">
                <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                <button class="button button-primary" type="submit">Publish material</button>
            </form>
        <?php else: ?>
            <form method="post" action="/admin/learning/materials/<?= h(rawurlencode((string) $material['id'])) ?>/unpublish" onsubmit="return confirm('Unpublish this material?');">
                <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                <button class="button button-secondary" type="submit">Unpublish material</button>
            </form>
        <?php endif; ?>
        <form method="post" action="/admin/learning/materials/<?= h(rawurlencode((string) $material['id'])) ?>/delete" onsubmit="return confirm('Delete this material permanently?');">
            <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
            <button class="button button-danger" type="submit">Delete material</button>
        </form>
    </section>
</div>
