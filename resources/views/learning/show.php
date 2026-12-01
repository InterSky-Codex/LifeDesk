<div class="learning-detail-view">
    <header class="page-header">
        <div>
            <p class="eyebrow"><a href="/learning"><i class="bi bi-chevron-left" aria-hidden="true"></i> Learning Hub</a></p>
            <h1><?= h($material['title']) ?></h1>
            <?php if (!empty($material['description'])): ?>
                <p class="learning-detail-lead"><?= h($material['description']) ?></p>
            <?php endif; ?>
        </div>
        <div class="learning-detail-header-actions">
            <a class="button button-secondary" href="/learning">Back to Hub</a>
            <?php if (!empty($isAdmin)): ?>
                <a class="button button-secondary" href="/admin/learning/materials/<?= h(rawurlencode((string) $material['id'])) ?>">
                    <i class="bi bi-pencil" aria-hidden="true"></i> Edit material
                </a>
            <?php endif; ?>
        </div>
    </header>

    <div class="learning-detail-meta-bar">
        <div class="learning-detail-tags">
            <?php
            $typeLabels = [
                'article' => 'Article',
                'youtube' => 'YouTube video',
                'external_resource' => 'External resource',
            ];
            $typeIcons = [
                'article' => 'bi-file-earmark-text',
                'youtube' => 'bi-youtube',
                'external_resource' => 'bi-box-arrow-up-right',
            ];
            $itemType = (string) ($material['type'] ?? 'article');
            ?>
            <span class="learning-type-tag learning-type-tag--<?= h($itemType) ?>">
                <i class="bi <?= h($typeIcons[$itemType] ?? 'bi-file-earmark') ?>" aria-hidden="true"></i>
                <?= h($typeLabels[$itemType] ?? 'Material') ?>
            </span>
            <?php if (!empty($categoryName)): ?>
                <span class="learning-category-tag"><?= h($categoryName) ?></span>
            <?php endif; ?>
        </div>
        <?php if (!empty($material['published_at'])): ?>
            <time datetime="<?= h(str_replace(' ', 'T', $material['published_at'])) ?>" class="learning-detail-date">
                Published on <?= h(substr($material['published_at'], 0, 10)) ?>
            </time>
        <?php endif; ?>
    </div>

    <main class="learning-detail-body">
        <?php if ($itemType === 'youtube'): ?>
            <section class="learning-panel" aria-labelledby="video-player-heading">
                <h2 id="video-player-heading" class="visually-hidden">Video player</h2>
                <?php if (!empty($material['youtube_video_id'])): ?>
                    <div class="learning-video-container">
                        <iframe
                            src="https://www.youtube-nocookie.com/embed/<?= h(rawurlencode($material['youtube_video_id'])) ?>"
                            title="<?= h($material['title']) ?>"
                            frameborder="0"
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                            allowfullscreen>
                        </iframe>
                    </div>
                <?php endif; ?>
                <div class="learning-external-actions">
                    <?php
                    $youtubeUrl = !empty($material['source_url'])
                        ? $material['source_url']
                        : 'https://www.youtube.com/watch?v=' . rawurlencode((string) $material['youtube_video_id']);
                    ?>
                    <a class="button button-primary" href="<?= h($youtubeUrl) ?>" target="_blank" rel="noopener noreferrer">
                        <i class="bi bi-youtube" aria-hidden="true"></i> Watch on YouTube
                    </a>
                </div>
            </section>
        <?php elseif ($itemType === 'article'): ?>
            <article class="learning-panel learning-article-panel" aria-labelledby="article-content-heading">
                <h2 id="article-content-heading" class="visually-hidden">Article content</h2>
                <div class="learning-article-content">
                    <?= nl2br(h($material['article_content'] ?? '')) ?>
                </div>
            </article>
        <?php elseif ($itemType === 'external_resource'): ?>
            <section class="learning-panel learning-resource-panel" aria-labelledby="resource-heading">
                <h2 id="resource-heading">External documentation</h2>
                <p>This reference material is hosted on an external site:</p>
                <?php if (!empty($material['source_url'])): ?>
                    <p class="learning-resource-link-box">
                        <code><?= h($material['source_url']) ?></code>
                    </p>
                    <div class="learning-external-actions">
                        <a class="button button-primary" href="<?= h($material['source_url']) ?>" target="_blank" rel="noopener noreferrer">
                            <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Open resource
                        </a>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>

    <footer class="learning-detail-footer">
        <a class="button button-secondary" href="/learning">
            <i class="bi bi-chevron-left" aria-hidden="true"></i> Back to all materials
        </a>
    </footer>
</div>
