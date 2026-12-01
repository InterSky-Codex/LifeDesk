<section class="page-header">
    <div>
        <p class="eyebrow">Workspace module</p>
        <h1><?= h($module['name']) ?></h1>
    </div>
    <span class="coming-soon-label">Coming Soon</span>
</section>

<section class="empty-panel workspace-placeholder" aria-labelledby="workspace-placeholder-title">
    <i class="bi <?= h($module['icon']) ?>" aria-hidden="true"></i>
    <h2 id="workspace-placeholder-title"><?= h($module['name']) ?> is not available yet</h2>
    <p>This module is planned for LifeDesk. No <?= h(strtolower($module['name'])) ?> data or actions are available here yet.</p>
    <a class="button button-secondary" href="/dashboard">Return to Dashboard</a>
</section>
