<section class="admin-users-error" role="alert">
    <p class="eyebrow">Administration</p>
    <h1>Request could not be completed</h1>
    <p><?= h($message ?? 'An unexpected error occurred.') ?></p>
    <a class="button button-secondary" href="/admin/users">Return to User Management</a>
</section>
