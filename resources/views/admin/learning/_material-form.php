<?php
$currentMaterial = is_array($material ?? null) ? $material : [];
$oldValues = is_array($oldMaterial ?? null) ? $oldMaterial : [];
$hasOldValues = ($oldValues['_has_old_input'] ?? false) === true;
$value = static function (string $field) use ($oldValues, $currentMaterial, $hasOldValues): string {
    if ($hasOldValues && is_string($oldValues[$field] ?? null)) {
        return $oldValues[$field];
    }

    return is_string($currentMaterial[$field] ?? null) ? $currentMaterial[$field] : '';
};
$requestedType = $value('type') !== '' ? $value('type') : (string) ($formType ?? 'article');
$selectedType = in_array($requestedType, ['article', 'youtube', 'external_resource'], true)
    ? $requestedType
    : 'article';
$selectedCategory = $value('category_id');
?>
<form class="learning-form" method="post" action="<?= h($action) ?>" data-learning-submit data-material-form>
    <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
    <div class="learning-form-grid">
        <div class="form-field">
            <label for="<?= h($idPrefix) ?>-type">Material type</label>
            <select id="<?= h($idPrefix) ?>-type" name="type" data-material-type required>
                <?php foreach ([
                    'article' => 'Article',
                    'youtube' => 'YouTube',
                    'external_resource' => 'External resource',
                ] as $typeValue => $typeLabel): ?>
                    <option value="<?= h($typeValue) ?>"<?= $selectedType === $typeValue ? ' selected' : '' ?>><?= h($typeLabel) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-field">
            <label for="<?= h($idPrefix) ?>-title">Title</label>
            <input id="<?= h($idPrefix) ?>-title" name="title" type="text" maxlength="180" required value="<?= h($value('title')) ?>">
        </div>
        <div class="form-field">
            <label for="<?= h($idPrefix) ?>-slug">Slug <span class="learning-optional">(optional)</span></label>
            <input id="<?= h($idPrefix) ?>-slug" name="slug" type="text" maxlength="180" value="<?= h($value('slug')) ?>" autocomplete="off">
            <p class="learning-help">Leave blank to derive it from the title.</p>
        </div>
        <div class="form-field">
            <label for="<?= h($idPrefix) ?>-category">Category <span class="learning-optional">(optional)</span></label>
            <select id="<?= h($idPrefix) ?>-category" name="category_id">
                <option value="">No category</option>
                <?php foreach ($categories as $categoryOption): ?>
                    <?php $categoryOptionId = (string) $categoryOption['id']; ?>
                    <?php $categoryIsSelected = $hasOldValues
                        ? $selectedCategory === $categoryOptionId
                        : (string) ($currentMaterial['category_id'] ?? '') === $categoryOptionId; ?>
                    <option value="<?= h($categoryOptionId) ?>"<?= $categoryIsSelected ? ' selected' : '' ?>>
                        <?= h($categoryOption['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-field form-field-wide">
            <label for="<?= h($idPrefix) ?>-description">Description</label>
            <textarea id="<?= h($idPrefix) ?>-description" name="description" rows="3" maxlength="500" required><?= h($value('description')) ?></textarea>
            <p class="learning-help">Plain text summary, up to 500 characters.</p>
        </div>

        <fieldset class="learning-type-fields form-field-wide" data-material-fields="article"<?= $selectedType === 'article' ? '' : ' hidden disabled' ?>>
            <legend>Article content</legend>
            <div class="form-field">
                <label for="<?= h($idPrefix) ?>-article-content">Body</label>
                <textarea id="<?= h($idPrefix) ?>-article-content" name="article_content" rows="12" maxlength="100000" data-required-for="article"<?= $selectedType === 'article' ? ' required' : '' ?>><?= h($value('article_content')) ?></textarea>
                <p class="learning-help">Plain text only. HTML markup is rejected by the server.</p>
            </div>
        </fieldset>

        <fieldset class="learning-type-fields form-field-wide" data-material-fields="youtube"<?= $selectedType === 'youtube' ? '' : ' hidden disabled' ?>>
            <legend>YouTube source</legend>
            <div class="learning-form-grid">
                <div class="form-field">
                    <label for="<?= h($idPrefix) ?>-youtube-url">YouTube URL</label>
                    <input id="<?= h($idPrefix) ?>-youtube-url" name="source_url" type="url" maxlength="2048" data-required-for="youtube"<?= $selectedType === 'youtube' ? ' required' : '' ?> value="<?= $selectedType === 'youtube' ? h($value('source_url')) : '' ?>" placeholder="https://www.youtube.com/watch?v=...">
                </div>
                <div class="form-field">
                    <label for="<?= h($idPrefix) ?>-youtube-id">Video ID</label>
                    <input id="<?= h($idPrefix) ?>-youtube-id" name="youtube_video_id" type="text" maxlength="11" pattern="[A-Za-z0-9_-]{11}" data-required-for="youtube"<?= $selectedType === 'youtube' ? ' required' : '' ?> value="<?= h($value('youtube_video_id')) ?>" autocomplete="off">
                    <p class="learning-help">Use the 11-character ID from the URL.</p>
                </div>
            </div>
        </fieldset>

        <fieldset class="learning-type-fields form-field-wide" data-material-fields="external_resource"<?= $selectedType === 'external_resource' ? '' : ' hidden disabled' ?>>
            <legend>External resource</legend>
            <div class="form-field">
                <label for="<?= h($idPrefix) ?>-external-url">Resource URL</label>
                <input id="<?= h($idPrefix) ?>-external-url" name="source_url" type="url" maxlength="2048" data-required-for="external_resource"<?= $selectedType === 'external_resource' ? ' required' : '' ?> value="<?= $selectedType === 'external_resource' ? h($value('source_url')) : '' ?>" placeholder="https://example.com/resource">
                <p class="learning-help">The server validates the URL and allowed protocol.</p>
            </div>
        </fieldset>
    </div>
    <div class="form-actions">
        <?php if (!empty($drawerMode)): ?>
            <button class="button button-secondary" type="button" data-learning-drawer-close>Cancel</button>
        <?php else: ?>
            <a class="button button-secondary" href="<?= h($cancelUrl) ?>">Cancel</a>
        <?php endif; ?>
        <button class="button button-primary" type="submit"><?= h($submitLabel) ?></button>
    </div>
    <p class="learning-submit-status" data-learning-status role="status" aria-live="polite"></p>
</form>
