<?php
$documents = $listing['documents'];
$totalDocuments = (int) $listing['total'];
$hasFilters = ($filters['search'] ?? null) !== null
    || ($filters['category'] ?? null) !== null
    || ($filters['uncategorized'] ?? false);
$listQuery = [
    'q' => $filters['search'] ?? '',
    'category' => $filters['category_selection'],
];
?>
<section class="documentation-page" aria-labelledby="documentation-title">
    <header class="dashboard-header documentation-header">
        <div>
            <h1 id="documentation-title">Documentation</h1>
            <p>Keep personal guides, project notes, and references together.</p>
        </div>
        <a class="button button-primary" href="/documentation/create">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            New document
        </a>
    </header>

    <?php if (is_string($success ?? null) && $success !== ''): ?>
        <p class="document-notice document-notice-success" role="status"><?= h($success) ?></p>
    <?php endif; ?>
    <?php if (is_string($error ?? null) && $error !== ''): ?>
        <p class="document-notice document-notice-error" role="alert"><?= h($error) ?></p>
    <?php endif; ?>

    <section class="document-library" aria-labelledby="document-library-title">
        <header class="document-library-header">
            <h2 id="document-library-title">Your documents</h2>
            <span><?= h($totalDocuments) ?> <?= $totalDocuments === 1 ? 'document' : 'documents' ?></span>
        </header>

        <form class="document-filter-form" method="get" action="/documentation">
            <div class="document-filter-field document-search-field">
                <label class="visually-hidden" for="document-search">Search documents</label>
                <input
                    id="document-search"
                    name="q"
                    type="search"
                    maxlength="100"
                    value="<?= h($filters['search'] ?? '') ?>"
                    placeholder="Search documents..."
                >
            </div>
            <div class="document-filter-field">
                <label class="visually-hidden" for="document-category">Category</label>
                <select id="document-category" name="category">
                    <option value="all"<?= $filters['category_selection'] === 'all' ? ' selected' : '' ?>>All categories</option>
                    <?php if ($listing['has_uncategorized']): ?>
                        <option value="uncategorized"<?= $filters['uncategorized'] ? ' selected' : '' ?>>Uncategorized</option>
                    <?php endif; ?>
                    <?php foreach ($listing['categories'] as $category): ?>
                        <?php $categorySelection = 'category:' . $category; ?>
                        <option value="<?= h($categorySelection) ?>"<?= $filters['category_selection'] === $categorySelection ? ' selected' : '' ?>>
                            <?= h($category) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="button button-secondary document-filter-submit" type="submit">Apply filters</button>
            <?php if ($hasFilters): ?>
                <a class="button button-ghost document-filter-clear" href="/documentation">Clear filters</a>
            <?php endif; ?>
        </form>

        <?php if ($documents === []): ?>
            <div class="empty-panel document-empty-state">
                <i class="bi bi-journal-richtext" aria-hidden="true"></i>
                <?php if ($totalDocuments > 0): ?>
                    <h2>No documents on this page</h2>
                    <p>Return to the first page to see the remaining documents.</p>
                    <?php $firstPageQuery = array_merge($listQuery, ['page' => 1]); ?>
                    <a class="button button-secondary" href="/documentation?<?= h(http_build_query($firstPageQuery)) ?>">Go to first page</a>
                <?php elseif ($hasFilters): ?>
                    <h2>No matching documents</h2>
                    <p>Change the search or category filter.</p>
                    <a class="button button-secondary" href="/documentation">Clear filters</a>
                <?php else: ?>
                    <h2>No documents yet</h2>
                    <p>Create a private document for a guide, reference, or project note.</p>
                    <a class="button button-primary" href="/documentation/create">Create a document</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <ul class="document-list">
                <?php foreach ($documents as $document): ?>
                    <?php $isPinned = (int) ($document['is_pinned'] ?? 0) === 1; ?>
                    <li class="document-list-row">
                        <a class="document-list-item" href="/documentation/<?= h($document['id']) ?>">
                            <span class="document-list-copy">
                                <span class="document-list-title">
                                    <?= h($document['title']) ?>
                                    <?php if ($isPinned): ?>
                                        <span class="document-pin-label"><i class="bi bi-pin-angle-fill" aria-hidden="true"></i>Pinned</span>
                                    <?php endif; ?>
                                </span>
                                <span class="document-list-meta">
                                    <?php if (is_string($document['category'] ?? null) && $document['category'] !== ''): ?>
                                        <span><?= h($document['category']) ?></span>
                                    <?php endif; ?>
                                    <?php if (is_string($document['updated_at'] ?? null) && $document['updated_at'] !== ''): ?>
                                        <time datetime="<?= h(str_replace(' ', 'T', $document['updated_at'])) ?>">Updated <?= h($document['updated_at']) ?></time>
                                    <?php endif; ?>
                                </span>
                            </span>
                            <i class="bi bi-chevron-right" aria-hidden="true"></i>
                        </a>
                        <form class="document-pin-form" method="post" action="/documentation/<?= h($document['id']) ?>/pin">
                            <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                            <input type="hidden" name="is_pinned" value="<?= $isPinned ? '0' : '1' ?>">
                            <input type="hidden" name="q" value="<?= h($filters['search'] ?? '') ?>">
                            <input type="hidden" name="category" value="<?= h($filters['category_selection']) ?>">
                            <input type="hidden" name="page" value="<?= h($listing['page']) ?>">
                            <button
                                class="button button-ghost btn-sm document-pin-button"
                                type="submit"
                                aria-label="<?= h(($isPinned ? 'Unpin ' : 'Pin ') . $document['title']) ?>"
                            >
                                <i class="bi <?= $isPinned ? 'bi-pin-angle-fill' : 'bi-pin-angle' ?>" aria-hidden="true"></i>
                                <?= $isPinned ? 'Unpin' : 'Pin' ?>
                            </button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>

            <?php if ($listing['pages'] > 1): ?>
                <?php
                $firstPage = max(1, $listing['page'] - 2);
                $lastPage = min($listing['pages'], $listing['page'] + 2);
                ?>
                <nav class="pagination document-pagination" aria-label="Document pages">
                    <?php if ($listing['page'] > 1): ?>
                        <?php $pageQuery = array_merge($listQuery, ['page' => $listing['page'] - 1]); ?>
                        <a class="document-pagination-step" href="/documentation?<?= h(http_build_query($pageQuery)) ?>">Previous</a>
                    <?php endif; ?>
                    <?php for ($number = $firstPage; $number <= $lastPage; $number++): ?>
                        <?php $pageQuery = array_merge($listQuery, ['page' => $number]); ?>
                        <a
                            class="<?= $number === $listing['page'] ? 'is-current' : '' ?>"
                            href="/documentation?<?= h(http_build_query($pageQuery)) ?>"
                            <?= $number === $listing['page'] ? 'aria-current="page"' : '' ?>
                        ><?= h($number) ?></a>
                    <?php endfor; ?>
                    <?php if ($listing['page'] < $listing['pages']): ?>
                        <?php $pageQuery = array_merge($listQuery, ['page' => $listing['page'] + 1]); ?>
                        <a class="document-pagination-step" href="/documentation?<?= h(http_build_query($pageQuery)) ?>">Next</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</section>
