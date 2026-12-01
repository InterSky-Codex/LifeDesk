<div class="learning-admin">
    <header class="page-header">
        <div>
            <p class="eyebrow"><a href="/admin/learning/categories">Categories</a></p>
            <h1><?= h($category['name']) ?></h1>
            <p>Edit this category or remove it if no materials use it.</p>
        </div>
        <a class="button button-secondary" href="/admin/learning/categories">Back to categories</a>
    </header>

    <?php require __DIR__ . '/_alerts.php'; ?>

    <section class="learning-panel learning-form-panel" aria-labelledby="category-edit-title">
        <div class="learning-section-heading">
            <div>
                <p class="eyebrow">Category details</p>
                <h2 id="category-edit-title">Edit category</h2>
            </div>
        </div>
        <form class="learning-form" method="post" action="/admin/learning/categories/<?= h(rawurlencode((string) $category['id'])) ?>/update" data-learning-submit>
            <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
            <div class="form-field">
                <label for="category-name">Category name</label>
                <input
                    id="category-name"
                    name="name"
                    type="text"
                    maxlength="100"
                    required
                    value="<?= h(($oldCategory['_has_old_input'] ?? false) ? $oldCategory['name'] : $category['name']) ?>"
                    autocomplete="off"
                >
                <p class="learning-help">Use a clear name, up to 100 characters.</p>
            </div>
            <div class="form-actions">
                <button class="button button-primary" type="submit">Save changes</button>
            </div>
        </form>
    </section>

    <section class="learning-danger-zone" aria-labelledby="category-delete-title">
        <div>
            <h2 id="category-delete-title">Delete category</h2>
            <p>Deletion is blocked while any material still references this category.</p>
        </div>
        <form method="post" action="/admin/learning/categories/<?= h(rawurlencode((string) $category['id'])) ?>/delete" onsubmit="return confirm('Delete this category?');">
            <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
            <button class="button button-danger" type="submit">Delete category</button>
        </form>
    </section>
</div>
