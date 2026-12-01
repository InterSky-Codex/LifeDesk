<div class="settings-page">
    <section class="page-header">
        <div>
            <h1>Profile settings</h1>
            <p>Manage your workspace identity, appearance, and regional defaults.</p>
        </div>
    </section>

    <?php if ($success !== null): ?>
        <div class="notice notice-success" role="status">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <span><?= h($success) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($notice !== null): ?>
        <div class="notice" role="status">
            <span><?= h($notice) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($formError !== null): ?>
        <div class="notice notice-error" role="alert">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <span><?= h($formError) ?></span>
        </div>
    <?php endif; ?>

    <div class="settings-sections">
        <div class="settings-section">
            <div class="settings-section-intro">
                <h2 id="profile-details-title">Account details</h2>
                <p>Update the name shown across your workspace. Role and account status are managed by workspace administrators.</p>
            </div>

            <section class="task-form settings-profile" aria-labelledby="profile-details-title">
                <dl class="settings-details">
                    <div>
                        <dt>Email</dt>
                        <dd><?= h($user['email']) ?></dd>
                    </div>
                    <div>
                        <dt>Role</dt>
                        <dd>
                            <span class="badge <?= ($user['role'] ?? '') === 'administrator' ? 'badge-cyan' : 'badge-slate' ?>">
                                <?= h(ucwords(str_replace('_', ' ', $user['role']))) ?>
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt>Account status</dt>
                        <dd>
                            <span class="badge <?= ($user['status'] ?? '') === 'active' ? 'badge-emerald' : 'badge-slate' ?>">
                                <?= h(ucwords(str_replace('_', ' ', $user['status']))) ?>
                            </span>
                        </dd>
                    </div>
                </dl>

                <form class="settings-profile-form" method="post" action="/settings/profile">
                    <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                    <div class="form-field">
                        <label for="display-name">Display name</label>
                        <input
                            id="display-name"
                            name="name"
                            type="text"
                            autocomplete="name"
                            value="<?= h($name) ?>"
                            required
                            aria-invalid="<?= $nameError !== null ? 'true' : 'false' ?>"
                            aria-describedby="display-name-help<?= $nameError !== null ? ' display-name-error' : '' ?>"
                        >
                        <p id="display-name-help">Use up to 120 characters.</p>
                        <?php if ($nameError !== null): ?>
                            <p class="field-error" id="display-name-error" role="alert"><?= h($nameError) ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">Save display name</button>
                    </div>
                </form>
            </section>
        </div>

        <div class="settings-section">
            <div class="settings-section-intro">
                <h2 id="preferences-title">Preferences</h2>
                <p>Choose how LifeDesk looks, how dates and times are formatted, and which page opens first.</p>
            </div>

            <section class="task-form settings-preferences" aria-labelledby="preferences-title">
                <?php if ($preferencesSuccess !== null): ?>
                    <div class="notice notice-success" role="status">
                        <i class="bi bi-check-circle" aria-hidden="true"></i>
                        <span><?= h($preferencesSuccess) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($preferencesError !== null): ?>
                    <div class="notice notice-error" role="alert">
                        <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
                        <span><?= h($preferencesError) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($canSavePreferences): ?>
                    <form class="settings-preferences-form" method="post" action="/settings/preferences">
                        <input type="hidden" name="_token" value="<?= h($csrfToken) ?>">
                        <div class="form-grid">
                            <div class="form-field">
                                <label for="preference-theme">Theme</label>
                                <select id="preference-theme" name="theme">
                                    <?php foreach (['system' => 'System', 'light' => 'Light', 'dark' => 'Dark'] as $value => $label): ?>
                                        <option value="<?= h($value) ?>"<?= $preferences['theme'] === $value ? ' selected' : '' ?>><?= h($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p>System follows your device appearance.</p>
                            </div>
                            <div class="form-field">
                                <label for="preference-timezone">Timezone</label>
                                <select id="preference-timezone" name="timezone">
                                    <?php
                                    $timezoneGroups = [];
                                    foreach ($timezones as $timezone) {
                                        $parts = explode('/', $timezone, 2);
                                        $group = count($parts) === 2 ? str_replace('_', ' ', $parts[0]) : 'Other';
                                        $timezoneGroups[$group][] = $timezone;
                                    }
                                    ?>
                                    <?php foreach ($timezoneGroups as $group => $identifiers): ?>
                                        <optgroup label="<?= h($group) ?>">
                                            <?php foreach ($identifiers as $timezone): ?>
                                                <option value="<?= h($timezone) ?>"<?= $preferences['timezone'] === $timezone ? ' selected' : '' ?>><?= h(str_replace('_', ' ', $timezone)) ?></option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endforeach; ?>
                                </select>
                                <p>Saved for future timezone-aware displays. Existing task timestamps keep their current behavior.</p>
                            </div>
                            <div class="form-field">
                                <label for="preference-date-format">Date format</label>
                                <select id="preference-date-format" name="date_format">
                                    <option value="dmy"<?= $preferences['date_format'] === 'dmy' ? ' selected' : '' ?>>DD/MM/YYYY</option>
                                    <option value="mdy"<?= $preferences['date_format'] === 'mdy' ? ' selected' : '' ?>>MM/DD/YYYY</option>
                                    <option value="iso"<?= $preferences['date_format'] === 'iso' ? ' selected' : '' ?>>YYYY-MM-DD</option>
                                </select>
                            </div>
                            <div class="form-field">
                                <label for="preference-time-format">Time format</label>
                                <select id="preference-time-format" name="time_format">
                                    <option value="12h"<?= $preferences['time_format'] === '12h' ? ' selected' : '' ?>>12-hour clock</option>
                                    <option value="24h"<?= $preferences['time_format'] === '24h' ? ' selected' : '' ?>>24-hour clock</option>
                                </select>
                            </div>
                            <div class="form-field">
                                <label for="preference-landing-page">Landing page</label>
                                <select id="preference-landing-page" name="landing_page">
                                    <option value="dashboard"<?= $preferences['landing_page'] === 'dashboard' ? ' selected' : '' ?>>Dashboard</option>
                                    <option value="tasks"<?= $preferences['landing_page'] === 'tasks' ? ' selected' : '' ?>>Tasks</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-actions">
                            <button class="button button-primary" type="submit">Save preferences</button>
                        </div>
                    </form>
                <?php endif; ?>
            </section>
        </div>
    </div>
</div>
