<?php
$filters = $listing['filters'];
$hasFilters = ($filters['search'] ?? null) !== null
    || ($filters['type'] ?? null) !== null
    || ($filters['category_code'] ?? null) !== null;
$trashPage = true;
?>
<div class="finance-page finance-trash-page">
    <header class="finance-page-header">
        <div>
            <a class="finance-back-link" href="/finance"><i class="bi bi-arrow-left" aria-hidden="true"></i>Back to Finance</a>
            <h1>Trash</h1>
            <p>Deleted transactions stay here until you restore them.</p>
        </div>
        <div class="finance-header-actions">
            <?php require BASE_PATH . '/resources/views/finance/_privacy-toggle.php'; ?>
            <a class="button button-secondary" href="/finance"><i class="bi bi-wallet2" aria-hidden="true"></i>Transactions</a>
        </div>
    </header>
    <?php if (is_string($success)): ?>
        <div class="notice notice-success" role="status"><i class="bi bi-check-circle" aria-hidden="true"></i><?= h($success) ?></div>
    <?php endif; ?>
    <?php if (is_string($error)): ?>
        <div class="notice notice-error" role="alert"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><?= h($error) ?></div>
    <?php endif; ?>
    <section class="finance-ledger" aria-labelledby="finance-trash-title">
        <header class="finance-section-heading finance-ledger-heading">
            <div>
                <h2 id="finance-trash-title">Deleted transactions</h2>
                <p><?= h($listing['total']) ?> <?= $listing['total'] === 1 ? 'transaction' : 'transactions' ?> in Trash.</p>
            </div>
        </header>
        <?php require BASE_PATH . '/resources/views/finance/_filters.php'; ?>
        <?php require BASE_PATH . '/resources/views/finance/_transaction-list.php'; ?>
        <?php require BASE_PATH . '/resources/views/finance/_pagination.php'; ?>
    </section>
</div>
