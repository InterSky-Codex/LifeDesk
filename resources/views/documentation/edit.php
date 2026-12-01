<section class="document-form-page" aria-labelledby="edit-document-title">
    <header class="document-page-header">
        <a class="document-back-link" href="/documentation/<?= h($documentId) ?>">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            Back to document
        </a>
        <p class="eyebrow">Edit document</p>
        <h1 id="edit-document-title">Update your document</h1>
        <p>Changes are visible only to you.</p>
    </header>

    <?php
    $action = '/documentation/' . $documentId;
    $cancelUrl = '/documentation/' . $documentId;
    $submitLabel = 'Save changes';
    $busyLabel = 'Saving...';
    require BASE_PATH . '/resources/views/documentation/_form.php';
    ?>
</section>
