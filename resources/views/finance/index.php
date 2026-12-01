<?php
$filters = $listing['filters'];
$hasFilters = ($filters['search'] ?? null) !== null
    || ($filters['type'] ?? null) !== null
    || ($filters['category_code'] ?? null) !== null;
$monthLabel = (new DateTimeImmutable($filters['month'] . '-01'))->format('F Y');
$trashPage = false;
?>
<div class="finance-page">
    <header class="finance-page-header">
        <div>
            <h1>Finance</h1>
            <p>Review income and expenses for <strong><?= h($monthLabel) ?></strong>.</p>
        </div>
        <div class="finance-header-actions">
            <?php require BASE_PATH . '/resources/views/finance/_privacy-toggle.php'; ?>
            <a class="button button-secondary" href="/finance/trash">
                <i class="bi bi-trash3" aria-hidden="true"></i>
                Trash
            </a>
            <button class="button button-primary" type="button" data-dialog-open="finance-create-dialog">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                Add transaction
            </button>
        </div>
    </header>

    <?php if (is_string($success)): ?>
        <div class="notice notice-success" role="status"><i class="bi bi-check-circle" aria-hidden="true"></i><?= h($success) ?></div>
    <?php endif; ?>
    <?php if (is_string($error)): ?>
        <div class="notice notice-error" role="alert"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><?= h($error) ?></div>
    <?php endif; ?>

    <section class="finance-summary" aria-label="Monthly summary for <?= h($monthLabel) ?>">
        <?php foreach ([
            'Total income' => $summary['income_total'],
            'Total expenses' => $summary['expense_total'],
            'Monthly net flow' => $summary['net_flow'],
        ] as $label => $amount): ?>
            <article class="finance-metric">
                <h2><?= h($label) ?></h2>
                <p class="finance-metric-value" data-finance-money data-money-value="<?= h(\App\Helpers\FinanceFormatter::rupiah($amount)) ?>" aria-label="Amount hidden">Rp ••••••</p>
                <span class="finance-metric-month"><?= h($monthLabel) ?></span>
            </article>
        <?php endforeach; ?>
    </section>

    <section class="finance-breakdown" aria-labelledby="finance-breakdown-title">
        <header class="finance-section-heading">
            <div>
                <h2 id="finance-breakdown-title">Expenses by category</h2>
                <p>Active expenses recorded in <?= h($monthLabel) ?>.</p>
            </div>
        </header>
        <?php if ($categoryTotals === []): ?>
            <p class="finance-breakdown-empty">No expenses recorded for this month.</p>
        <?php else: ?>
            <ul class="finance-breakdown-list">
                <?php foreach ($categoryTotals as $total): ?>
                    <?php $categoryLabel = \App\Finance\FinanceCategories::label('expense', $total['category_code']) ?? $total['category_code']; ?>
                    <li>
                        <span><?= h($categoryLabel) ?></span>
                        <span data-finance-money data-money-value="<?= h(\App\Helpers\FinanceFormatter::rupiah($total['amount_total'])) ?>" aria-label="Amount hidden">Rp ••••••</span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="finance-ledger" aria-labelledby="finance-ledger-title">
        <header class="finance-section-heading finance-ledger-heading">
            <div>
                <h2 id="finance-ledger-title">Transactions</h2>
                <p><?= h($listing['total']) ?> <?= $listing['total'] === 1 ? 'transaction' : 'transactions' ?> match these filters.</p>
            </div>
        </header>
        <?php require BASE_PATH . '/resources/views/finance/_filters.php'; ?>
        <?php require BASE_PATH . '/resources/views/finance/_transaction-list.php'; ?>
        <?php require BASE_PATH . '/resources/views/finance/_pagination.php'; ?>
    </section>

    <?php
    $dialogId = 'finance-create-dialog';
    $formAction = '/finance/transactions';
    $transaction = null;
    $openForm = $oldTransaction !== null;
    require BASE_PATH . '/resources/views/finance/_form.php';
    ?>
</div>
