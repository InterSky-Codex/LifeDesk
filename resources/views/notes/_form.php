<div class="notes-form-fields">
    <div class="form-field">
        <label for="note-title">Title <span aria-hidden="true">*</span></label>
        <input
            id="note-title"
            name="title"
            type="text"
            data-note-max-length="180"
            autocomplete="off"
            required
            aria-describedby="note-title-help"
            value="<?= h($note['title'] ?? '') ?>"
        >
        <p class="notes-field-help" id="note-title-help">Required, up to 180 characters.</p>
    </div>
    <div class="form-field">
        <label for="note-body">Note body <span aria-hidden="true">*</span></label>
        <textarea
            id="note-body"
            name="body"
            data-note-max-length="100000"
            data-note-character-count="note-body-count"
            rows="16"
            required
            aria-describedby="note-body-help note-body-count"
        ><?= h($note['body'] ?? '') ?></textarea>
        <p class="notes-field-help" id="note-body-help">Required plain text, up to 100,000 characters.</p>
        <p class="notes-field-count" id="note-body-count">0 / 100,000 characters</p>
    </div>
    <div class="form-field">
        <label for="note-category">Category</label>
        <input
            id="note-category"
            name="category"
            type="text"
            data-note-max-length="80"
            autocomplete="off"
            aria-describedby="note-category-help"
            value="<?= h($note['category'] ?? '') ?>"
        >
        <p class="notes-field-help" id="note-category-help">Optional, up to 80 characters.</p>
    </div>
</div>
