<section class="calendar-page" data-calendar-root data-timezone="<?= h($timezone) ?>">
    <header class="page-header calendar-page-header">
        <div>
            <h1>Calendar</h1>
            <p>Times use your saved timezone: <span data-calendar-timezone-label><?= h($timezone) ?></span>.</p>
        </div>
        <button class="button button-primary" type="button" data-calendar-create>
            <i class="bi bi-plus-lg" aria-hidden="true"></i>Create event
        </button>
    </header>

    <?php if (is_string($success) && $success !== ''): ?>
        <div class="notice notice-success" role="status">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <span><?= h($success) ?></span>
        </div>
    <?php endif; ?>
    <?php if (is_string($error) && $error !== ''): ?>
        <div class="notice notice-error" role="alert">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <span><?= h($error) ?></span>
        </div>
    <?php endif; ?>

    <div class="calendar-toolbar">
        <div class="calendar-navigation segmented-control" role="group" aria-label="Calendar navigation">
            <button class="segmented-btn" type="button" data-calendar-previous aria-label="Previous period">Previous</button>
            <button class="segmented-btn" type="button" data-calendar-today>Today</button>
            <button class="segmented-btn" type="button" data-calendar-next aria-label="Next period">Next</button>
        </div>
        <h2 class="calendar-range-title" data-calendar-title aria-live="polite">Calendar range</h2>
        <div class="calendar-view-switch segmented-control" role="group" aria-label="Calendar view">
            <button class="segmented-btn" type="button" data-calendar-view="dayGridMonth" aria-pressed="false">Month</button>
            <button class="segmented-btn" type="button" data-calendar-view="timeGridWeek" aria-pressed="false">Week</button>
            <button class="segmented-btn" type="button" data-calendar-view="timeGridDay" aria-pressed="false">Day</button>
            <button class="segmented-btn" type="button" data-calendar-view="listWeek" aria-pressed="false">Agenda</button>
        </div>
    </div>

    <p class="calendar-loading" data-calendar-loading role="status" aria-live="polite" hidden>
        <span class="calendar-loading-mark" aria-hidden="true"></span>
        Loading calendar events
    </p>
    <div class="notice notice-error calendar-load-error" data-calendar-error role="alert" hidden>
        <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
        <span data-calendar-error-message>Calendar events could not be loaded.</span>
        <button class="button button-secondary" type="button" data-calendar-retry>Retry</button>
    </div>
    <div class="calendar-surface" data-calendar-host role="region" aria-label="Calendar schedule"></div>
    <aside class="calendar-empty-toast" data-calendar-empty role="status" aria-live="polite" hidden>
        <i class="bi bi-calendar3" aria-hidden="true"></i>
        <span>No events scheduled for this period.</span>
        <button class="btn btn-ghost btn-sm" type="button" data-calendar-create>Create event</button>
    </aside>
</section>

<dialog class="calendar-dialog" data-calendar-dialog aria-labelledby="calendar-dialog-title">
    <div class="calendar-dialog-heading">
        <div>
            <p class="eyebrow">Calendar event</p>
            <h2 id="calendar-dialog-title" data-calendar-dialog-title>Create event</h2>
        </div>
        <button class="icon-button" type="button" data-calendar-close aria-label="Close event form">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>

    <div class="calendar-dialog-error" data-calendar-dialog-error role="alert" hidden></div>

    <form id="calendar-event-form" class="calendar-event-form" method="post" action="/calendar/events" data-calendar-event-form>
        <input type="hidden" name="_token" value="">
        <div class="form-grid">
            <div class="form-field form-field-wide">
                <label for="calendar-event-title">Title <span aria-hidden="true">*</span></label>
                <input id="calendar-event-title" name="title" type="text" maxlength="180" required>
            </div>
            <div class="form-field form-field-wide">
                <label for="calendar-event-description">Description</label>
                <textarea id="calendar-event-description" name="description" maxlength="10000" rows="4"></textarea>
            </div>
            <div class="form-field">
                <label for="calendar-event-location">Location</label>
                <input id="calendar-event-location" name="location" type="text" maxlength="255">
            </div>
            <div class="form-field">
                <label for="calendar-event-category">Category</label>
                <input id="calendar-event-category" name="category" type="text" maxlength="80">
            </div>
            <div class="form-field form-field-wide">
                <input type="hidden" name="is_all_day" value="0">
                <label class="calendar-all-day-control" for="calendar-event-all-day">
                    <input id="calendar-event-all-day" name="is_all_day" type="checkbox" value="1" data-calendar-all-day>
                    <span>All day</span>
                </label>
            </div>
            <div class="form-field" data-calendar-timed-fields>
                <label for="calendar-event-start-local">Start date and time</label>
                <input id="calendar-event-start-local" name="start_at_local" type="datetime-local" step="60" required>
            </div>
            <div class="form-field" data-calendar-timed-fields>
                <label for="calendar-event-end-local">End date and time</label>
                <input id="calendar-event-end-local" name="end_at_local" type="datetime-local" step="60" required>
            </div>
            <div class="form-field" data-calendar-all-day-fields hidden>
                <label for="calendar-event-start-date">Start date</label>
                <input id="calendar-event-start-date" name="start_date" type="date" disabled required>
            </div>
            <div class="form-field" data-calendar-all-day-fields hidden>
                <label for="calendar-event-end-date">End date (exclusive)</label>
                <input id="calendar-event-end-date" name="end_date_exclusive" type="date" disabled required>
                <p class="calendar-field-help">The event ends before this date.</p>
            </div>
        </div>
        <p class="calendar-timezone-help">Timed values use <?= h($timezone) ?>. All-day dates stay as calendar dates.</p>
        <div class="calendar-form-actions">
            <button class="button button-danger" type="button" data-calendar-delete hidden>Delete event</button>
            <div>
                <button class="button button-secondary" type="button" data-calendar-cancel>Cancel</button>
                <button class="button button-primary" type="submit" data-calendar-save>Save event</button>
            </div>
        </div>
    </form>

    <form method="post" action="" data-calendar-delete-form hidden>
        <input type="hidden" name="_token" value="">
    </form>
</dialog>
