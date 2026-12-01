<?php
$items = $listing['transactions'];
?>
<?php if ($items === []): ?>
    <section class="finance-empty-state">
        <i class="bi <?= $trashPage ? 'bi-trash3' : 'bi-wallet2' ?>" aria-hidden="true"></i>
        <h3><?= $listing['total'] > 0 ? 'No transactions on this page' : ($hasFilters ? 'No matching transactions' : ($trashPage ? 'No deleted transactions this month' : 'No transactions this month')) ?></h3>
        <p>
            <?php if ($listing['total'] > 0): ?>
                Return to the first page to see the remaining transactions.
            <?php elseif ($hasFilters): ?>
                Change or clear the filters to see other transactions.
            <?php elseif ($trashPage): ?>
                Change the month filter to check for older deleted transactions.
            <?php else: ?>
                Record a transaction to see it in this ledger.
            <?php endif; ?>
        </p>
        <?php if ($listing['total'] > 0): ?>
            <?php
            $firstPageQuery = http_build_query(array_filter([
                'q' => $listing['filters']['search'],
                'month' => $listing['filters']['month'],
                'type' => $listing['filters']['type'],
                'category_code' => $listing['filters']['category_code'],
                'page_size' => $listing['page_size'],
                'page' => 1,
            ], static fn (mixed $value): bool => $value !== null && $value !== ''));
            ?>
            <a class="button button-secondary" href="<?= h(($trashPage ? '/finance/trash' : '/finance') . '?' . $firstPageQuery) ?>">Go to first page</a>
        <?php elseif ($hasFilters): ?>
            <a class="button button-secondary" href="<?= h($trashPage ? '/finance/trash' : '/finance') ?>">Clear filters</a>
        <?php elseif (!$trashPage): ?>
            <button class="button button-primary" type="button" data-dialog-open="finance-create-dialog">Add transaction</button>
        <?php endif; ?>
    </section>
<?php else: ?>
    <div class="finance-transaction-list" role="list">
        <?php foreach ($items as $item): ?>
            <?php
            $categoryLabel = \App\Finance\FinanceCategories::label($item['type'], $item['category_code'])
                ?? $item['category_code'];
            $formattedAmount = \App\Helpers\FinanceFormatter::rupiah($item['amount']);
            ?>
            <article class="finance-transaction" role="listitem">
                <div class="finance-transaction-main">
                    <div class="finance-transaction-heading">
                        <span class="finance-type finance-type-<?= h($item['type']) ?>"><?= h(ucfirst($item['type'])) ?></span>
                        <span class="finance-category"><?= h($categoryLabel) ?></span>
                        <?php if ($trashPage): ?>
                            <span class="finance-deleted-label">In Trash</span>
                        <?php endif; ?>
                    </div>
                    <?php if (is_string($item['description']) && $item['description'] !== ''): ?>
                        <p class="finance-description"><?= h($item['description']) ?></p>
                    <?php endif; ?>
                    <time class="finance-date" datetime="<?= h($item['transaction_date']) ?>"><?= h(date('j M Y', strtotime($item['transaction_date']))) ?></time>
                </div>
                <p class="finance-transaction-amount" data-finance-money data-money-value="<?= h($formattedAmount) ?>" aria-label="Amount hidden">Rp ••••••</p>
                <nav class="finance-transaction-actions" aria-label="<?= h(ucfirst($item['type']) . ' transaction actions') ?>">
                    <?php if (!$trashPage): ?>
                        <a class="button button-secondary" href="/finance/transactions/<?= h($item['id']) ?>">Details</a>
                        <a class="button button-secondary" href="/finance/transactions/<?= h($item['id']) ?>?edit=1">Edit</a>
                        <form method="post" action="/finance/transactions/<?= h($item['id']) ?>/delete" data-finance-submit data-finance-confirm="Move this transaction to Trash? You can restore it later.">
                            <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                            <button class="button button-danger" type="submit">Move to Trash</button>
                        </form>
                    <?php else: ?>
                        <form method="post" action="/finance/transactions/<?= h($item['id']) ?>/restore" data-finance-submit>
                            <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                            <button class="button button-secondary" type="submit">Restore</button>
                        </form>
                    <?php endif; ?>
                </nav>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
