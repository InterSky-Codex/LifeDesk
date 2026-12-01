<?php
$categoryLabel = \App\Finance\FinanceCategories::label($transaction['type'], $transaction['category_code'])
    ?? $transaction['category_code'];
$formattedAmount = \App\Helpers\FinanceFormatter::rupiah($transaction['amount']);
$trashPage = false;
$openForm = $openForm || $oldTransaction !== null;
?>
<div class="finance-page finance-detail-page">
    <header class="finance-page-header">
        <div>
            <a class="finance-back-link" href="/finance"><i class="bi bi-arrow-left" aria-hidden="true"></i>Back to Finance</a>
            <h1>Transaction details</h1>
            <p>Review or update this transaction.</p>
        </div>
        <div class="finance-header-actions">
            <?php require BASE_PATH . '/resources/views/finance/_privacy-toggle.php'; ?>
            <button class="button button-primary" type="button" data-dialog-open="finance-edit-dialog">
                <i class="bi bi-pencil" aria-hidden="true"></i>
                Edit transaction
            </button>
        </div>
    </header>
    <?php if (is_string($success)): ?>
        <div class="notice notice-success" role="status"><i class="bi bi-check-circle" aria-hidden="true"></i><?= h($success) ?></div>
    <?php endif; ?>
    <?php if (is_string($error)): ?>
        <div class="notice notice-error" role="alert"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><?= h($error) ?></div>
    <?php endif; ?>
    <article class="finance-detail-card">
        <div class="finance-detail-topline">
            <span class="finance-type finance-type-<?= h($transaction['type']) ?>"><?= h(ucfirst($transaction['type'])) ?></span>
            <span class="finance-category"><?= h($categoryLabel) ?></span>
        </div>
        <p class="finance-detail-amount" data-finance-money data-money-value="<?= h($formattedAmount) ?>" aria-label="Amount hidden">Rp ••••••</p>
        <dl class="finance-detail-fields">
            <div><dt>Transaction date</dt><dd><time datetime="<?= h($transaction['transaction_date']) ?>"><?= h(date('j M Y', strtotime($transaction['transaction_date']))) ?></time></dd></div>
            <?php if (is_string($transaction['description']) && $transaction['description'] !== ''): ?>
                <div><dt>Description</dt><dd><?= h($transaction['description']) ?></dd></div>
            <?php endif; ?>
            <div><dt>Currency</dt><dd><?= h($transaction['currency_code']) ?></dd></div>
        </dl>
        <form class="finance-detail-delete" method="post" action="/finance/transactions/<?= h($transaction['id']) ?>/delete" data-finance-submit data-finance-confirm="Move this transaction to Trash? You can restore it later.">
            <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
            <button class="button button-danger" type="submit"><i class="bi bi-trash3" aria-hidden="true"></i>Move to Trash</button>
        </form>
    </article>
    <?php
    $dialogId = 'finance-edit-dialog';
    $formAction = '/finance/transactions/' . $transaction['id'];
    require BASE_PATH . '/resources/views/finance/_form.php';
    ?>
</div>
