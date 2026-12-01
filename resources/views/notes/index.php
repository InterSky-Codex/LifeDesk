<?php

$notes = $listing['notes'];
$requestedSelection = $_GET['selected'] ?? null;
$selectedNote = null;

if (is_string($requestedSelection) && ctype_digit($requestedSelection)) {
    foreach ($notes as $candidate) {
        if ((string) $candidate['id'] === $requestedSelection) {
            $selectedNote = $candidate;
            break;
        }
    }
}

$hasSelection = $selectedNote !== null;
$selectedNote ??= $notes[0] ?? null;
$totalNotes = (int) $listing['total'];
$pinnedNotes = array_values(array_filter(
    $notes,
    static fn (array $note): bool => (int) $note['is_pinned'] === 1
));
$otherNotes = array_values(array_filter(
    $notes,
    static fn (array $note): bool => (int) $note['is_pinned'] !== 1
));
$hasFilters = ($filters['search'] ?? null) !== null || ($filters['category'] ?? null) !== null;
$listQuery = [
    'q' => $filters['search'],
    'category' => $filters['category'],
    'sort' => $filters['sort'],
    'direction' => $filters['direction'],
    'page_size' => $listing['page_size'],
    'page' => $listing['page'],
];
?>
<div class="notes-page<?= $hasSelection ? ' notes-page--selected' : '' ?>">
    <header class="page-header notes-page-header">
        <div>
            <h1>Notes</h1>
            <p>Keep useful thoughts in one private place.</p>
        </div>
        <a class="button button-primary" href="/notes/create">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            Create note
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

    <div class="notes-layout">
        <aside class="notes-list-panel" aria-labelledby="notes-list-title">
            <div class="notes-list-heading">
                <div>
                    <h2 id="notes-list-title">Your notes</h2>
                    <p><?= h($totalNotes) ?> <?= $totalNotes === 1 ? 'note' : 'notes' ?></p>
                </div>
            </div>

            <?php
            $hasAdvancedFilters = ($filters['category'] ?? null) !== null
                || ($filters['sort'] ?? 'updated_at') !== 'updated_at'
                || ($filters['direction'] ?? 'desc') !== 'desc'
                || (int) ($listing['page_size'] ?? 20) !== 20;
            ?>
            <form class="notes-filter-form" method="get" action="/notes">
                <div class="notes-search-bar">
                    <div class="notes-filter-field notes-search-field">
                        <label class="visually-hidden" for="notes-search">Search notes</label>
                        <div class="notes-search-control">
                            <i class="bi bi-search" aria-hidden="true"></i>
                            <input
                                id="notes-search"
                                name="q"
                                type="search"
                                data-note-max-length="100"
                                value="<?= h($filters['search'] ?? '') ?>"
                                placeholder="Search notes..."
                            >
                        </div>
                    </div>
                    <button
                        class="button button-secondary button-sm notes-filters-toggle"
                        type="button"
                        data-notes-filters-toggle
                        aria-expanded="<?= $hasAdvancedFilters ? 'true' : 'false' ?>"
                        aria-controls="notes-advanced-filters"
                    >
                        <i class="bi bi-sliders" aria-hidden="true"></i>
                        <span>Filters</span>
                        <?php if ($hasAdvancedFilters): ?>
                            <span class="notes-filter-active-badge" aria-label="Filters active"></span>
                        <?php endif; ?>
                    </button>
                </div>

                <div
                    id="notes-advanced-filters"
                    class="notes-advanced-filters"
                    data-notes-filters-panel
                    <?= $hasAdvancedFilters ? '' : 'hidden' ?>
                >
                    <div class="notes-filter-field notes-category-field">
                        <label for="notes-category">Category</label>
                        <input
                            id="notes-category"
                            name="category"
                            type="text"
                            data-note-max-length="80"
                            value="<?= h($filters['category'] ?? '') ?>"
                            placeholder="Exact category"
                        >
                    </div>
                    <div class="notes-filter-field">
                        <label for="notes-sort">Sort by</label>
                        <select id="notes-sort" name="sort">
                            <option value="updated_at"<?= ($filters['sort'] ?? 'updated_at') === 'updated_at' ? ' selected' : '' ?>>Updated</option>
                            <option value="created_at"<?= ($filters['sort'] ?? '') === 'created_at' ? ' selected' : '' ?>>Created</option>
                        </select>
                    </div>
                    <div class="notes-filter-field">
                        <label for="notes-direction">Order</label>
                        <select id="notes-direction" name="direction">
                            <option value="desc"<?= ($filters['direction'] ?? 'desc') === 'desc' ? ' selected' : '' ?>>Newest first</option>
                            <option value="asc"<?= ($filters['direction'] ?? '') === 'asc' ? ' selected' : '' ?>>Oldest first</option>
                        </select>
                    </div>
                    <div class="notes-filter-field">
                        <label for="notes-page-size">Per page</label>
                        <select id="notes-page-size" name="page_size">
                            <?php foreach ([10, 20, 50, 100] as $pageSize): ?>
                                <option value="<?= $pageSize ?>"<?= $listing['page_size'] === $pageSize ? ' selected' : '' ?>><?= $pageSize ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="notes-filter-actions">
                        <button class="button button-secondary button-sm notes-filter-submit" type="submit">
                            Apply filters
                        </button>
                        <?php if ($hasFilters || $hasAdvancedFilters): ?>
                            <a class="button button-ghost button-sm" href="/notes">Clear</a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>

            <?php if ($notes === []): ?>
                <section class="notes-empty-state" aria-labelledby="notes-empty-title">
                    <i class="bi <?= $hasFilters ? 'bi-search' : 'bi-journal-x' ?>" aria-hidden="true"></i>
                    <h3 id="notes-empty-title">
                        <?php if ($totalNotes > 0): ?>
                            No notes on this page
                        <?php elseif ($hasFilters): ?>
                            No matching notes
                        <?php else: ?>
                            No notes yet
                        <?php endif; ?>
                    </h3>
                    <p>
                        <?php if ($listing['total'] > 0): ?>
                            Return to the first page to see the remaining notes.
                        <?php elseif ($hasFilters): ?>
                            Change the search or category filter.
                        <?php else: ?>
                            Create a note to start your collection.
                        <?php endif; ?>
                    </p>
                    <?php if ($totalNotes > 0): ?>
                        <?php $firstPageQuery = array_merge($listQuery, ['page' => 1]); ?>
                        <a class="button button-secondary" href="/notes?<?= h(http_build_query($firstPageQuery)) ?>">Go to first page</a>
                    <?php elseif ($hasFilters): ?>
                        <a class="button button-secondary" href="/notes">Clear filters</a>
                    <?php else: ?>
                        <a class="button button-primary" href="/notes/create">Create note</a>
                    <?php endif; ?>
                </section>
            <?php else: ?>
                <div class="notes-list-scroll">
                    <?php foreach (['Pinned on this page' => $pinnedNotes, 'All notes' => $otherNotes] as $groupTitle => $groupNotes): ?>
                        <?php if ($groupNotes !== []): ?>
                            <section class="notes-list-group" aria-labelledby="notes-group-<?= $groupTitle === 'Pinned on this page' ? 'pinned' : 'all' ?>">
                                <h3 id="notes-group-<?= $groupTitle === 'Pinned on this page' ? 'pinned' : 'all' ?>">
                                    <?= h($groupTitle) ?>
                                </h3>
                                <ul class="notes-list">
                                    <?php foreach ($groupNotes as $item): ?>
                                        <?php
                                        $noteQuery = array_merge($listQuery, ['selected' => (string) $item['id']]);
                                        $isCurrent = $selectedNote !== null
                                            && (string) $selectedNote['id'] === (string) $item['id'];
                                        ?>
                                        <li>
                                            <a
                                                class="notes-list-link<?= $isCurrent ? ' is-active' : '' ?>"
                                                href="/notes?<?= h(http_build_query($noteQuery)) ?>"
                                                <?= $isCurrent ? 'aria-current="page"' : '' ?>
                                            >
                                                <span class="notes-list-title">
                                                    <?= h($item['title']) ?>
                                                    <?php if ((int) $item['is_pinned'] === 1): ?>
                                                        <span class="notes-pin-label"><i class="bi bi-pin-angle-fill" aria-hidden="true"></i>Pinned</span>
                                                    <?php endif; ?>
                                                </span>
                                                <span class="notes-list-preview"><?= h(mb_substr($item['body'], 0, 120, 'UTF-8')) ?><?= mb_strlen($item['body'], 'UTF-8') > 120 ? '...' : '' ?></span>
                                                <span class="notes-list-meta">
                                                    <?php if ($item['category'] !== null): ?>
                                                        <span><?= h($item['category']) ?></span>
                                                    <?php endif; ?>
                                                    <time datetime="<?= h(str_replace(' ', 'T', $item['updated_at'])) ?>">Updated <?= h($item['updated_at']) ?></time>
                                                </span>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </section>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>

                <?php if ($listing['pages'] > 1): ?>
                    <?php
                    $firstPage = max(1, $listing['page'] - 2);
                    $lastPage = min($listing['pages'], $listing['page'] + 2);
                    ?>
                    <nav class="pagination notes-pagination" aria-label="Note pages">
                        <?php if ($listing['page'] > 1): ?>
                            <?php $pageQuery = array_merge($listQuery, ['page' => $listing['page'] - 1]); ?>
                            <a class="notes-pagination-step" href="/notes?<?= h(http_build_query($pageQuery)) ?>">Previous</a>
                        <?php endif; ?>
                        <?php for ($number = $firstPage; $number <= $lastPage; $number++): ?>
                            <?php $pageQuery = array_merge($listQuery, ['page' => $number]); ?>
                            <a
                                class="<?= $number === $listing['page'] ? 'is-current' : '' ?>"
                                href="/notes?<?= h(http_build_query($pageQuery)) ?>"
                                <?= $number === $listing['page'] ? 'aria-current="page"' : '' ?>
                            ><?= $number ?></a>
                        <?php endfor; ?>
                        <?php if ($listing['page'] < $listing['pages']): ?>
                            <?php $pageQuery = array_merge($listQuery, ['page' => $listing['page'] + 1]); ?>
                            <a class="notes-pagination-step" href="/notes?<?= h(http_build_query($pageQuery)) ?>">Next</a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </aside>

        <section class="notes-detail-panel" aria-label="Selected note">
            <?php if ($selectedNote !== null): ?>
                <a class="notes-back-to-list" href="/notes?<?= h(http_build_query($listQuery)) ?>">
                    <i class="bi bi-arrow-left" aria-hidden="true"></i>
                    Back to notes
                </a>
                <header class="notes-detail-header">
                    <div class="notes-detail-heading">
                        <h2 id="selected-note-title"><?= h($selectedNote['title']) ?></h2>
                        <div class="notes-detail-meta">
                            <?php if ($selectedNote['category'] !== null): ?>
                                <span class="notes-category"><?= h($selectedNote['category']) ?></span>
                            <?php endif; ?>
                            <?php if ((int) $selectedNote['is_pinned'] === 1): ?>
                                <span class="notes-pin-label"><i class="bi bi-pin-angle-fill" aria-hidden="true"></i>Pinned</span>
                            <?php endif; ?>
                            <time datetime="<?= h(str_replace(' ', 'T', $selectedNote['updated_at'])) ?>">Updated <?= h($selectedNote['updated_at']) ?></time>
                        </div>
                    </div>
                    <nav class="notes-detail-actions" aria-label="Note actions">
                        <a class="button button-secondary" href="/notes/<?= h($selectedNote['id']) ?>/edit">
                            <i class="bi bi-pencil" aria-hidden="true"></i>
                            Edit
                        </a>
                        <form method="post" action="/notes/<?= h($selectedNote['id']) ?>/pin" data-notes-submit data-busy-label="<?= (int) $selectedNote['is_pinned'] === 1 ? 'Unpinning...' : 'Pinning...' ?>">
                            <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                            <input type="hidden" name="is_pinned" value="<?= (int) $selectedNote['is_pinned'] === 1 ? '0' : '1' ?>">
                            <button class="button button-secondary" type="submit">
                                <i class="bi bi-pin-angle" aria-hidden="true"></i>
                                <?= (int) $selectedNote['is_pinned'] === 1 ? 'Unpin' : 'Pin' ?>
                            </button>
                        </form>
                        <form method="post" action="/notes/<?= h($selectedNote['id']) ?>/delete" data-notes-submit data-busy-label="Deleting..." onsubmit="return confirm('Delete this note permanently?');">
                            <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                            <button class="button notes-button-danger" type="submit">
                                <i class="bi bi-trash3" aria-hidden="true"></i>
                                Delete
                            </button>
                        </form>
                    </nav>
                </header>
                <article class="notes-content" aria-labelledby="selected-note-title"><?= h($selectedNote['body']) ?></article>
                <p class="notes-submit-status" data-submit-status role="status" aria-live="polite"></p>
            <?php else: ?>
                <section class="notes-detail-empty" aria-labelledby="notes-detail-empty-title">
                    <i class="bi bi-journal-text" aria-hidden="true"></i>
                    <h2 id="notes-detail-empty-title">Choose a note</h2>
                    <p>Select a note from the list to read or edit it.</p>
                </section>
            <?php endif; ?>
        </section>
    </div>
</div>
