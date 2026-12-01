<div class="learning-admin">
    <header class="page-header">
        <div>
            <h1>Learning Hub</h1>
            <p>Manage categories, draft materials, and publication status directly from the workspace.</p>
        </div>
        <div class="learning-admin-header-actions">
            <a class="button button-secondary" href="/admin/learning/categories">
                <i class="bi bi-folder2" aria-hidden="true"></i> Manage categories
            </a>
            <a class="button button-secondary" href="/learning?preview=member" target="_blank" rel="noopener noreferrer">
                <i class="bi bi-eye" aria-hidden="true"></i> Member preview
            </a>
            <button class="button button-primary" type="button" data-learning-drawer-open>
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Create material
            </button>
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

    <section class="learning-panel" aria-labelledby="materials-list-title">
        <div class="learning-section-heading">
            <div>
                <h2 id="materials-list-title">All materials</h2>
            </div>
            <span class="learning-count"><?= h($listing['total']) ?> total</span>
        </div>

        <form class="learning-filters" method="get" action="/learning">
            <div class="form-field learning-search">
                <label class="visually-hidden" for="material-search">Search</label>
                <input id="material-search" name="q" type="search" maxlength="100" value="<?= h($listing['filters']['search'] ?? '') ?>" placeholder="Search materials...">
            </div>
            <div class="form-field">
                <label class="visually-hidden" for="material-type-filter">Type</label>
                <select id="material-type-filter" name="type">
                    <option value="">All types</option>
                    <?php foreach (['article' => 'Article', 'youtube' => 'YouTube', 'external_resource' => 'External resource'] as $typeValue => $typeLabel): ?>
                        <option value="<?= h($typeValue) ?>"<?= ($listing['filters']['type'] ?? '') === $typeValue ? ' selected' : '' ?>><?= h($typeLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label class="visually-hidden" for="material-category-filter">Category</label>
                <select id="material-category-filter" name="category_id">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $categoryOption): ?>
                        <option value="<?= h($categoryOption['id']) ?>"<?= (string) ($listing['filters']['category_id'] ?? '') === (string) $categoryOption['id'] ? ' selected' : '' ?>>
                            <?= h($categoryOption['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label class="visually-hidden" for="material-status-filter">Status</label>
                <select id="material-status-filter" name="status">
                    <option value="">All statuses</option>
                    <option value="draft"<?= ($listing['filters']['status'] ?? '') === 'draft' ? ' selected' : '' ?>>Draft</option>
                    <option value="published"<?= ($listing['filters']['status'] ?? '') === 'published' ? ' selected' : '' ?>>Published</option>
                </select>
            </div>
            <input type="hidden" name="page_size" value="<?= h($listing['page_size']) ?>">
            <button class="button button-secondary" type="submit">Apply filters</button>
            <?php if (array_filter($listing['filters'], static fn (mixed $filter): bool => $filter !== null && $filter !== '') !== []): ?>
                <a class="button button-ghost" href="/learning">Clear filters</a>
            <?php endif; ?>
        </form>

        <?php if ($listing['materials'] === []): ?>
            <div class="learning-empty" role="status">
                <h3><?= $listing['total'] > 0 ? 'No materials on this page' : 'No materials found' ?></h3>
                <p><?= $listing['total'] > 0 ? 'Choose another page or clear filters.' : 'Create a draft below to add the first material.' ?></p>
            </div>
        <?php else: ?>
            <div class="learning-material-list">
                <?php foreach ($listing['materials'] as $item): ?>
                    <article class="learning-material-row">
                        <div class="learning-material-main">
                            <h3><a href="/admin/learning/materials/<?= h(rawurlencode((string) $item['id'])) ?>"><?= h($item['title']) ?></a></h3>
                            <p><?= h($item['description']) ?></p>
                            <div class="learning-meta">
                                <span><?= h(str_replace('_', ' ', ucfirst($item['type']))) ?></span>
                                <?php if (($item['category_id'] ?? null) !== null): ?>
                                    <?php foreach ($categories as $categoryOption): ?>
                                        <?php if ((string) $categoryOption['id'] === (string) $item['category_id']): ?>
                                            <span><?= h($categoryOption['name']) ?></span>
                                            <?php break; ?>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                <time datetime="<?= h(str_replace(' ', 'T', $item['updated_at'])) ?>">Updated <?= h($item['updated_at']) ?></time>
                            </div>
                        </div>
                        <div class="learning-material-actions">
                            <span class="learning-status learning-status--<?= h($item['status']) ?>"><?= h(ucfirst($item['status'])) ?></span>
                            <a class="button button-secondary button-sm" href="/admin/learning/materials/<?= h(rawurlencode((string) $item['id'])) ?>">
                                Manage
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
                    'status' => $listing['filters']['status'],
                    'page_size' => $listing['page_size'],
                ];
                ?>
                <nav class="pagination learning-pagination" aria-label="Material pages">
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

    <?php $openCreateDrawer = ($oldMaterial['_has_old_input'] ?? false) === true; ?>
    <dialog
        class="learning-drawer"
        data-learning-drawer
        aria-labelledby="material-create-title"
        <?= $openCreateDrawer ? 'data-open-on-load="true"' : '' ?>
    >
        <div class="learning-drawer-surface">
            <div class="learning-drawer-header">
                <div>
                    <p class="eyebrow">New draft</p>
                    <h2 id="material-create-title">Create material</h2>
                </div>
                <button class="icon-button" type="button" data-learning-drawer-close aria-label="Close create material drawer">
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </div>
            <div class="learning-drawer-body">
                <?php
                $action = '/admin/learning/materials';
                $cancelUrl = '/learning';
                $drawerMode = true;
                $submitLabel = 'Create draft';
                $idPrefix = 'new-material';
                $material = [];
                require __DIR__ . '/_material-form.php';
                ?>
            </div>
        </div>
    </dialog>
</div>
