<?php
$paginationFilters = [
    'q' => $listing['filters']['search'],
    'month' => $listing['filters']['month'],
    'type' => $listing['filters']['type'],
    'category_code' => $listing['filters']['category_code'],
    'page_size' => $listing['page_size'],
];
$paginationFilters = array_filter(
    $paginationFilters,
    static fn (mixed $value): bool => $value !== null && $value !== ''
);
$paginationBase = $trashPage ? '/finance/trash' : '/finance';
?>
<?php if ($listing['pages'] > 1): ?>
    <nav class="finance-pagination" aria-label="Transaction pages">
        <?php if ($listing['page'] > 1): ?>
            <?php $previousQuery = http_build_query([...$paginationFilters, 'page' => $listing['page'] - 1]); ?>
            <a class="button button-secondary" href="<?= h($paginationBase . '?' . $previousQuery) ?>">Previous</a>
        <?php endif; ?>
        <span aria-current="page">Page <?= h($listing['page']) ?> of <?= h($listing['pages']) ?></span>
        <?php if ($listing['page'] < $listing['pages']): ?>
            <?php $nextQuery = http_build_query([...$paginationFilters, 'page' => $listing['page'] + 1]); ?>
            <a class="button button-secondary" href="<?= h($paginationBase . '?' . $nextQuery) ?>">Next</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
