<div class="learning-admin">
    <header class="page-header">
        <div>
            <p class="eyebrow"><a href="/admin/learning">Learning Hub</a></p>
            <h1>Categories</h1>
            <p>Group related learning materials. A category in use cannot be deleted.</p>
        </div>
        <a class="button button-secondary" href="/admin/learning">Back to overview</a>
    </header>

    <?php require __DIR__ . '/_alerts.php'; ?>

    <div class="learning-two-column">
        <section class="learning-panel" aria-labelledby="category-list-title">
            <div class="learning-section-heading">
                <div>
                    <p class="eyebrow">Existing content</p>
                    <h2 id="category-list-title">All categories</h2>
                </div>
                <span class="learning-count"><?= h(count($categories)) ?></span>
            </div>

            <?php if ($categories === []): ?>
                <div class="learning-empty" role="status">
                    <h3>No categories yet</h3>
                    <p>Create a category to organize Learning Hub materials.</p>
                </div>
            <?php else: ?>
                <ul class="learning-category-list">
                    <?php foreach ($categories as $item): ?>
                        <li>
                            <a href="/admin/learning/categories/<?= h(rawurlencode((string) $item['id'])) ?>">
                                <span><?= h($item['name']) ?></span>
                                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="learning-panel" aria-labelledby="category-create-title">
            <div class="learning-section-heading">
                <div>
                    <p class="eyebrow">New category</p>
                    <h2 id="category-create-title">Create category</h2>
                </div>
            </div>
            <form class="learning-form" method="post" action="/admin/learning/categories" data-learning-submit>
                <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                <div class="form-field">
                    <label for="category-name">Category name</label>
                    <input
                        id="category-name"
                        name="name"
                        type="text"
                        maxlength="100"
                        required
                        value="<?= h($oldCategory['name'] ?? '') ?>"
                        autocomplete="off"
                    >
                    <p class="learning-help">Use a clear name, up to 100 characters.</p>
                </div>
                <div class="form-actions">
                    <button class="button button-primary" type="submit">Create category</button>
                </div>
            </form>
        </section>
    </div>
</div>
