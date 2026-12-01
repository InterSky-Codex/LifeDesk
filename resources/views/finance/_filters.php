<?php
$filterAction = $trashPage ? '/finance/trash' : '/finance';
$filterId = $trashPage ? 'finance-trash-filters' : 'finance-filters';
$filterValues = $listing['filters'];
?>
<form class="finance-filters" method="get" action="<?= h($filterAction) ?>" id="<?= h($filterId) ?>">
    <div class="finance-filter-field finance-search-field">
        <label class="visually-hidden" for="<?= h($filterId) ?>-search">Search transactions</label>
        <div class="finance-search-control">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input id="<?= h($filterId) ?>-search" name="q" type="search" maxlength="100" value="<?= h($filterValues['search'] ?? '') ?>" placeholder="Search transactions...">
        </div>
    </div>
    <div class="finance-filter-field">
        <label class="visually-hidden" for="<?= h($filterId) ?>-month">Month</label>
        <input id="<?= h($filterId) ?>-month" name="month" type="month" value="<?= h($filterValues['month']) ?>">
    </div>
    <div class="finance-filter-field">
        <label class="visually-hidden" for="<?= h($filterId) ?>-type">Type</label>
        <select id="<?= h($filterId) ?>-type" name="type" data-finance-type>
            <option value="">All types</option>
            <option value="income"<?= ($filterValues['type'] ?? '') === 'income' ? ' selected' : '' ?>>Income</option>
            <option value="expense"<?= ($filterValues['type'] ?? '') === 'expense' ? ' selected' : '' ?>>Expense</option>
        </select>
    </div>
    <div class="finance-filter-field">
        <label class="visually-hidden" for="<?= h($filterId) ?>-category">Category</label>
        <select id="<?= h($filterId) ?>-category" name="category_code" data-finance-category>
            <option value="">All categories</option>
            <?php foreach ($categories as $type => $typeCategories): ?>
                <?php foreach ($typeCategories as $code => $label): ?>
                    <option value="<?= h($code) ?>" data-category-type="<?= h($type) ?>"<?= ($filterValues['category_code'] ?? '') === $code ? ' selected' : '' ?>>
                        <?= h($label) ?>
                    </option>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </select>
    </div>
    <input type="hidden" name="page_size" value="<?= h($listing['page_size']) ?>">
    <button class="button button-secondary finance-filter-submit" type="submit">Apply filters</button>
    <a class="button button-quiet finance-filter-clear" href="<?= h($filterAction) ?>">Clear filters</a>
</form>
