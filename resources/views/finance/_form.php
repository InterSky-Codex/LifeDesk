<?php
$formTransaction = $oldTransaction ?? $transaction ?? [];
$formType = $formTransaction['type'] ?? '';
$formCategory = $formTransaction['category_code'] ?? '';
$amountInput = $formTransaction['amount'] ?? '';
if (is_string($amountInput) && preg_match('/\A[0-9]+\.00\z/D', $amountInput) === 1) {
    $amountInput = \App\Helpers\FinanceFormatter::wholeRupiahInput($amountInput);
}
$isUpdate = isset($transaction);
$formTitle = $isUpdate ? 'Edit transaction' : 'Add transaction';
?>
<dialog class="finance-dialog" id="<?= h($dialogId) ?>" aria-labelledby="<?= h($dialogId) ?>-title" data-finance-dialog<?= !empty($openForm) ? ' data-open-form="true"' : '' ?>>
    <form class="finance-form" method="post" action="<?= h($formAction) ?>" data-finance-submit>
        <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
        <input type="hidden" name="currency_code" value="IDR">
        <header class="finance-dialog-header">
            <div>
                <h2 id="<?= h($dialogId) ?>-title"><?= h($formTitle) ?></h2>
                <p>Enter the transaction details in whole Rupiah.</p>
            </div>
            <button class="icon-button" type="button" aria-label="Close transaction form" data-dialog-close>
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </header>
        <?php if (is_string($formError)): ?>
            <p class="notice notice-error finance-form-error" role="alert">
                <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
                <?= h($formError) ?>
            </p>
        <?php endif; ?>
        <div class="finance-form-fields">
            <div class="form-field">
                <label for="<?= h($dialogId) ?>-type">Transaction type <span aria-hidden="true">*</span></label>
                <select id="<?= h($dialogId) ?>-type" name="type" required data-finance-type>
                    <option value="">Choose income or expense</option>
                    <option value="income"<?= $formType === 'income' ? ' selected' : '' ?>>Income</option>
                    <option value="expense"<?= $formType === 'expense' ? ' selected' : '' ?>>Expense</option>
                </select>
            </div>
            <div class="form-field">
                <label for="<?= h($dialogId) ?>-amount">Amount in Rupiah <span aria-hidden="true">*</span></label>
                <div class="finance-amount-input">
                    <span aria-hidden="true">Rp</span>
                    <input
                        id="<?= h($dialogId) ?>-amount"
                        name="amount"
                        type="text"
                        inputmode="numeric"
                        autocomplete="off"
                        pattern="[0-9]+"
                        maxlength="17"
                        required
                        value="<?= h(is_string($amountInput) ? $amountInput : '') ?>"
                        aria-describedby="<?= h($dialogId) ?>-amount-help"
                    >
                </div>
                <p class="finance-field-help" id="<?= h($dialogId) ?>-amount-help">Digits only, no decimals or separators.</p>
            </div>
            <div class="form-field">
                <label for="<?= h($dialogId) ?>-category">Category <span aria-hidden="true">*</span></label>
                <select id="<?= h($dialogId) ?>-category" name="category_code" required data-finance-category>
                    <option value="">Choose a category</option>
                    <?php foreach ($categories as $type => $typeCategories): ?>
                        <?php foreach ($typeCategories as $code => $label): ?>
                            <option value="<?= h($code) ?>" data-category-type="<?= h($type) ?>"<?= $formCategory === $code ? ' selected' : '' ?>>
                                <?= h($label) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="<?= h($dialogId) ?>-date">Transaction date <span aria-hidden="true">*</span></label>
                <input
                    id="<?= h($dialogId) ?>-date"
                    name="transaction_date"
                    type="date"
                    required
                    value="<?= h(is_string($formTransaction['transaction_date'] ?? null) ? $formTransaction['transaction_date'] : '') ?>"
                >
            </div>
            <div class="form-field finance-form-wide">
                <label for="<?= h($dialogId) ?>-description">Description</label>
                <textarea
                    id="<?= h($dialogId) ?>-description"
                    name="description"
                    rows="3"
                    maxlength="500"
                    aria-describedby="<?= h($dialogId) ?>-description-help"
                ><?= h(is_string($formTransaction['description'] ?? null) ? $formTransaction['description'] : '') ?></textarea>
                <p class="finance-field-help" id="<?= h($dialogId) ?>-description-help">Optional, up to 500 characters.</p>
            </div>
        </div>
        <p class="finance-submit-status" data-finance-submit-status role="status" aria-live="polite"></p>
        <footer class="finance-form-actions">
            <button class="button button-secondary" type="button" data-dialog-close>Cancel</button>
            <button class="button button-primary" type="submit"><?= $isUpdate ? 'Save changes' : 'Save transaction' ?></button>
        </footer>
    </form>
</dialog>
