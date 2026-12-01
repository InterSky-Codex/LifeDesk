<div class="learning-user-hub">
    <header class="page-header">
        <div>
            <h1>Learning Hub</h1>
            <p>Explore guides, video tutorials, and technical reference materials.</p>
        </div>
    </header>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success" role="status">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <span><?= h($success) ?></span>
        </div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger" role="alert">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <span><?= h($error) ?></span>
        </div>
    <?php endif; ?>

    <section class="learning-panel" aria-labelledby="learning-filter-title">
        <h2 id="learning-filter-title" class="visually-hidden">Filter learning materials</h2>
        <form class="learning-filters" method="get" action="/learning">
            <div class="form-field learning-search">
                <label class="visually-hidden" for="catalog-search">Search</label>
                <input id="catalog-search" name="q" type="search" maxlength="100" value="<?= h($listing['filters']['search'] ?? '') ?>" placeholder="Search learning materials...">
            </div>
            <div class="form-field">
                <label class="visually-hidden" for="catalog-type-filter">Type</label>
                <select id="catalog-type-filter" name="type">
                    <option value="">All types</option>
                    <?php foreach (['article' => 'Article', 'youtube' => 'YouTube video', 'external_resource' => 'External resource'] as $typeValue => $typeLabel): ?>
                        <option value="<?= h($typeValue) ?>"<?= ($listing['filters']['type'] ?? '') === $typeValue ? ' selected' : '' ?>><?= h($typeLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label class="visually-hidden" for="catalog-category-filter">Category</label>
                <select id="catalog-category-filter" name="category_id">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $categoryOption): ?>
                        <option value="<?= h($categoryOption['id']) ?>"<?= (string) ($listing['filters']['category_id'] ?? '') === (string) $categoryOption['id'] ? ' selected' : '' ?>>
                            <?= h($categoryOption['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="button button-secondary" type="submit">Filter</button>
            <?php if (array_filter($listing['filters'], static fn (mixed $filter): bool => $filter !== null && $filter !== '') !== []): ?>
                <a class="button button-ghost" href="/learning">Clear</a>
            <?php endif; ?>
        </form>
    </section>

    <section class="learning-catalog-section" aria-labelledby="learning-catalog-heading">
        <div class="learning-section-heading">
            <div>
                <h2 id="learning-catalog-heading">Published materials</h2>
            </div>
            <span class="learning-count"><?= h($listing['total']) ?> <?= $listing['total'] === 1 ? 'material' : 'materials' ?></span>
        </div>

        <?php if ($listing['materials'] === []): ?>
            <div class="learning-empty" role="status">
                <h3>No learning materials found</h3>
                <p><?= $listing['total'] > 0 ? 'Choose another page or clear your filters.' : 'Check back later for new guides and video tutorials.' ?></p>
            </div>
        <?php else: ?>
            <div class="learning-catalog-grid">
                <?php foreach ($listing['materials'] as $item): ?>
                    <?php
                    $categoryName = null;
                    if (($item['category_id'] ?? null) !== null) {
                        foreach ($categories as $categoryOption) {
                            if ((string) $categoryOption['id'] === (string) $item['category_id']) {
                                $categoryName = $categoryOption['name'];
                                break;
                            }
                        }
                    }
                    $typeLabels = [
                        'article' => 'Article',
                        'youtube' => 'YouTube',
                        'external_resource' => 'Resource',
                    ];
                    $typeIcons = [
                        'article' => 'bi-file-earmark-text',
                        'youtube' => 'bi-youtube',
                        'external_resource' => 'bi-box-arrow-up-right',
                    ];
                    $itemType = (string) ($item['type'] ?? 'article');
                    $typeLabel = $typeLabels[$itemType] ?? 'Material';
                    $typeIcon = $typeIcons[$itemType] ?? 'bi-file-earmark';
                    ?>
                    <article class="learning-card">
                        <div class="learning-card-header">
                            <span class="learning-type-tag learning-type-tag--<?= h($itemType) ?>">
                                <i class="bi <?= h($typeIcon) ?>" aria-hidden="true"></i>
                                <?= h($typeLabel) ?>
                            </span>
                            <?php if ($categoryName !== null): ?>
                                <span class="learning-category-tag"><?= h($categoryName) ?></span>
                            <?php endif; ?>
                        </div>

                        <h3 class="learning-card-title">
                            <a href="/learning/materials/<?= h(rawurlencode((string) $item['id'])) ?>"><?= h($item['title']) ?></a>
                        </h3>

                        <?php if (!empty($item['description'])): ?>
                            <p class="learning-card-description"><?= h($item['description']) ?></p>
                        <?php endif; ?>

                        <div class="learning-card-footer">
                            <?php if (!empty($item['published_at'])): ?>
                                <time datetime="<?= h(str_replace(' ', 'T', $item['published_at'])) ?>" class="learning-card-date">
                                    Published <?= h(substr($item['published_at'], 0, 10)) ?>
                                </time>
                            <?php else: ?>
                                <span></span>
                            <?php endif; ?>

                            <a class="button button-secondary button-sm" href="/learning/materials/<?= h(rawurlencode((string) $item['id'])) ?>">
                                <?php if ($itemType === 'youtube'): ?>
                                    <i class="bi bi-play-fill" aria-hidden="true"></i> Watch tutorial
                                <?php elseif ($itemType === 'external_resource'): ?>
                                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> View resource
                                <?php else: ?>
                                    Read guide
                                <?php endif; ?>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ($listing['pages'] > 1): ?>
                <?php
                $firstPage = max(1, $listing['page'] - 2);
                $lastPage = min($listing['pages'], $listing['page'] + 2);
                $pageQuery = [
                    'q' => $listing['filters']['search'],
                    'type' => $listing['filters']['type'],
                    'category_id' => $listing['filters']['category_id'],
                ];
                ?>
                <nav class="pagination learning-pagination" aria-label="Catalog pages">
                    <?php if ($listing['page'] > 1): ?>
                        <a class="learning-pagination-step" href="/learning?<?= h(http_build_query($pageQuery + ['page' => $listing['page'] - 1])) ?>">Previous</a>
                    <?php endif; ?>
                    <?php for ($number = $firstPage; $number <= $lastPage; $number++): ?>
                        <a class="<?= $number === $listing['page'] ? 'is-current' : '' ?>" href="/learning?<?= h(http_build_query($pageQuery + ['page' => $number])) ?>"<?= $number === $listing['page'] ? ' aria-current="page"' : '' ?>><?= h($number) ?></a>
                    <?php endfor; ?>
                    <?php if ($listing['page'] < $listing['pages']): ?>
                        <a class="learning-pagination-step" href="/learning?<?= h(http_build_query($pageQuery + ['page' => $listing['page'] + 1])) ?>">Next</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
