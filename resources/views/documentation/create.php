<section class="document-form-page" aria-labelledby="create-document-title">
    <header class="document-page-header">
        <a class="document-back-link" href="/documentation">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            Documentation
        </a>
        <p class="eyebrow">New document</p>
        <h1 id="create-document-title">Create a document</h1>
        <p>Add a title and plain-text content. Documents are private to your account.</p>
    </header>

    <?php
    $action = '/documentation';
    $cancelUrl = '/documentation';
    $submitLabel = 'Save document';
    $busyLabel = 'Saving...';
    require BASE_PATH . '/resources/views/documentation/_form.php';
    ?>
</section>
