(() => {
    const root = document.querySelector('[data-calendar-root]');
    if (!root) {
        return;
    }

    const calendarHost = root.querySelector('[data-calendar-host]');
    const loadingStatus = root.querySelector('[data-calendar-loading]');
    const emptyState = root.querySelector('[data-calendar-empty]');
    const errorPanel = root.querySelector('[data-calendar-error]');
    const errorMessage = root.querySelector('[data-calendar-error-message]');
    const retryButton = root.querySelector('[data-calendar-retry]');
    const title = root.querySelector('[data-calendar-title]');
    const dialog = document.querySelector('[data-calendar-dialog]');
    const form = document.querySelector('[data-calendar-event-form]');
    const deleteForm = document.querySelector('[data-calendar-delete-form]');
    const dialogTitle = document.querySelector('[data-calendar-dialog-title]');
    const dialogError = document.querySelector('[data-calendar-dialog-error]');
    const deleteButton = document.querySelector('[data-calendar-delete]');
    const saveButton = document.querySelector('[data-calendar-save]');
    const allDayToggle = document.querySelector('[data-calendar-all-day]');
    const timedFields = [...document.querySelectorAll('[data-calendar-timed-fields] input')];
    const allDayFields = [...document.querySelectorAll('[data-calendar-all-day-fields] input')];
    const timezone = root.dataset.timezone;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

    let calendar = null;
    let retryAction = null;
    let requestSequence = 0;
    let returnFocus = null;
    let mutationInProgress = false;
    let userSelectedView = false;

    const setError = (message, retry) => {
        loadingStatus.hidden = true;
        emptyState.hidden = true;
        errorMessage.textContent = message;
        errorPanel.hidden = false;
        retryAction = retry;
    };

    const setLoading = (loading) => {
        loadingStatus.hidden = !loading;
        if (loading) {
            emptyState.hidden = true;
            errorPanel.hidden = true;
        }
    };

    const setScheduleMode = (isAllDay) => {
        allDayFields.forEach((field) => {
            field.disabled = !isAllDay;
            field.required = isAllDay;
            field.closest('[data-calendar-all-day-fields]').hidden = !isAllDay;
        });
        timedFields.forEach((field) => {
            field.disabled = isAllDay;
            field.required = !isAllDay;
            field.closest('[data-calendar-timed-fields]').hidden = isAllDay;
        });
    };

    const civilDateAfterOneDay = (value) => {
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
        if (!match) {
            throw new Error('The selected calendar date is invalid.');
        }

        let year = Number(match[1]);
        let month = Number(match[2]);
        let day = Number(match[3]);
        const monthLengths = [31, year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        day += 1;
        if (day > monthLengths[month - 1]) {
            day = 1;
            month += 1;
            if (month > 12) {
                month = 1;
                year += 1;
            }
        }

        return `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    };

    const localDateTimeInputValue = (value) => {
        if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/.test(value)) {
            throw new Error('The event time could not be read.');
        }

        return value.slice(0, 16);
    };

    const openDialog = (trigger) => {
        returnFocus = trigger instanceof HTMLElement ? trigger : document.activeElement;
        dialogError.hidden = true;
        dialogError.textContent = '';
        dialog.showModal();
        form.querySelector('[name="title"]').focus();
    };

    const openCreateDialog = (trigger, selection = null) => {
        form.reset();
        form.action = '/calendar/events';
        form.dataset.mode = 'create';
        deleteButton.hidden = true;
        deleteForm.action = '';
        dialogTitle.textContent = 'Create event';
        saveButton.textContent = 'Create event';
        allDayToggle.checked = Boolean(selection?.isAllDay);
        setScheduleMode(allDayToggle.checked);

        if (selection?.isAllDay) {
            const startDate = selection.dateStr.slice(0, 10);
            form.elements.namedItem('start_date').value = startDate;
            form.elements.namedItem('end_date_exclusive').value = civilDateAfterOneDay(startDate);
        } else if (selection?.dateStr) {
            const startValue = selection.dateStr.slice(0, 16);
            form.elements.namedItem('start_at_local').value = startValue;
        }

        openDialog(trigger);
    };

    const readJson = async (response, fallbackMessage) => {
        let payload;
        try {
            payload = await response.json();
        } catch {
            throw new Error(fallbackMessage);
        }

        if (!response.ok) {
            throw new Error(typeof payload?.error === 'string' ? payload.error : fallbackMessage);
        }

        return payload;
    };

    const openEditDialog = async (eventId, trigger) => {
        try {
            const response = await fetch(`/calendar/events/${encodeURIComponent(eventId)}/edit`, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const payload = await readJson(response, 'Calendar event could not be loaded.');
            const event = payload?.event;
            if (
                !event
                || typeof event.id !== 'string'
                || typeof event.title !== 'string'
                || typeof event.start !== 'string'
                || typeof event.end !== 'string'
                || typeof event.allDay !== 'boolean'
                || !event.extendedProps
                || typeof event.extendedProps !== 'object'
            ) {
                throw new Error('Calendar event details were not returned in the expected format.');
            }

            form.reset();
            form.action = `/calendar/events/${encodeURIComponent(event.id)}`;
            form.dataset.mode = 'edit';
            deleteForm.action = `/calendar/events/${encodeURIComponent(event.id)}/delete`;
            dialogTitle.textContent = 'Edit event';
            saveButton.textContent = 'Save changes';
            form.elements.namedItem('title').value = event.title;
            form.elements.namedItem('description').value = event.extendedProps.description ?? '';
            form.elements.namedItem('location').value = event.extendedProps.location ?? '';
            form.elements.namedItem('category').value = event.extendedProps.category ?? '';
            allDayToggle.checked = event.allDay;
            setScheduleMode(event.allDay);

            if (event.allDay) {
                form.elements.namedItem('start_date').value = event.start;
                form.elements.namedItem('end_date_exclusive').value = event.end;
            } else {
                form.elements.namedItem('start_at_local').value = localDateTimeInputValue(event.start);
                form.elements.namedItem('end_at_local').value = localDateTimeInputValue(event.end);
            }

            deleteButton.hidden = false;
            openDialog(trigger);
        } catch (error) {
            setError(
                error instanceof Error ? error.message : 'Calendar event could not be loaded.',
                () => openEditDialog(eventId, trigger)
            );
        }
    };

    if (!timezone || !csrfToken || !calendarHost || !dialog || !form || !deleteForm) {
        setError('Calendar could not start because required page data is missing.', () => window.location.reload());
        return;
    }

    [form, deleteForm].forEach((currentForm) => {
        const tokenField = currentForm.querySelector('input[name="_token"]');
        if (tokenField) {
            tokenField.value = csrfToken;
        }
    });

    allDayToggle.addEventListener('change', () => setScheduleMode(allDayToggle.checked));
    document.querySelectorAll('[data-calendar-create]').forEach((button) => {
        button.addEventListener('click', () => openCreateDialog(button));
    });

    document.querySelector('[data-calendar-close]').addEventListener('click', () => dialog.close());
    document.querySelector('[data-calendar-cancel]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });
    dialog.addEventListener('close', () => {
        if (returnFocus instanceof HTMLElement && returnFocus.isConnected) {
            returnFocus.focus();
        }
    });

    form.addEventListener('submit', (event) => {
        if (mutationInProgress) {
            event.preventDefault();
            return;
        }
        mutationInProgress = true;
        saveButton.disabled = true;
        saveButton.textContent = form.dataset.mode === 'edit' ? 'Saving changes' : 'Creating event';
    });

    deleteButton.addEventListener('click', () => {
        const eventTitle = form.elements.namedItem('title').value.trim();
        if (!window.confirm(`Delete "${eventTitle}"? This cannot be undone.`)) {
            return;
        }
        if (mutationInProgress) {
            return;
        }
        mutationInProgress = true;
        deleteButton.disabled = true;
        deleteForm.requestSubmit();
    });

    deleteForm.addEventListener('submit', () => {
        if (mutationInProgress && deleteButton.disabled) {
            return;
        }
        mutationInProgress = true;
        deleteButton.disabled = true;
    });

    retryButton.addEventListener('click', () => {
        if (typeof retryAction === 'function') {
            retryAction();
        }
    });

    const mobileView = window.matchMedia('(max-width: 767px)');
    const initialView = mobileView.matches ? 'listWeek' : 'dayGridMonth';

    try {
        if (!window.FullCalendar?.Calendar) {
            throw new Error('The local calendar assets could not be loaded.');
        }

        calendar = new window.FullCalendar.Calendar(calendarHost, {
            timeZone: timezone,
            initialView,
            headerToolbar: false,
            height: 'auto',
            editable: false,
            eventStartEditable: false,
            eventDurationEditable: false,
            selectable: false,
            dayMaxEvents: true,
            displayEventEnd: true,
            views: {
                dayGridMonth: {
                    displayEventEnd: false,
                },
            },
            eventTimeFormat: { hour: 'numeric', minute: '2-digit' },
            events: (fetchInfo, successCallback, failureCallback) => {
                const sequence = ++requestSequence;
                const start = fetchInfo.startStr.slice(0, 10);
                const end = fetchInfo.endStr.slice(0, 10);
                const query = new URLSearchParams({ start, end });
                setLoading(true);
                retryAction = () => calendar.refetchEvents();

                fetch(`/calendar/events?${query.toString()}`, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                })
                    .then((response) => readJson(response, 'Calendar events could not be loaded.'))
                    .then((events) => {
                        if (!Array.isArray(events)) {
                            throw new Error('Calendar events were not returned in the expected format.');
                        }
                        const mappedEvents = events.map((event) => {
                            if (
                                !event
                                || typeof event.id !== 'string'
                                || typeof event.title !== 'string'
                                || typeof event.start !== 'string'
                                || typeof event.end !== 'string'
                                || typeof event.allDay !== 'boolean'
                                || !event.extendedProps
                                || typeof event.extendedProps !== 'object'
                            ) {
                                throw new Error('A calendar event was returned in the wrong format.');
                            }
                            return { ...event, extendedProps: event.extendedProps };
                        });

                        if (sequence !== requestSequence) {
                            successCallback([]);
                            return;
                        }
                        errorPanel.hidden = true;
                        successCallback(mappedEvents);
                        emptyState.hidden = mappedEvents.length !== 0;
                    })
                    .catch((error) => {
                        if (sequence !== requestSequence) {
                            failureCallback(error);
                            return;
                        }
                        const message = error instanceof Error
                            ? error.message
                            : 'Calendar events could not be loaded.';
                        setError(message, () => calendar.refetchEvents());
                        failureCallback(error);
                    })
                    .finally(() => {
                        if (sequence === requestSequence) {
                            setLoading(false);
                        }
                    });
            },
            datesSet: (info) => {
                title.textContent = info.view.title;
                document.querySelectorAll('[data-calendar-view]').forEach((button) => {
                    button.setAttribute('aria-pressed', String(button.dataset.calendarView === info.view.type));
                });
            },
            dateClick: (info) => {
                openCreateDialog(document.activeElement, {
                    isAllDay: info.allDay,
                    dateStr: info.dateStr,
                });
            },
            eventClick: (info) => {
                info.jsEvent.preventDefault();
                openEditDialog(info.event.id, info.el);
            },
            eventDidMount: (info) => {
                info.el.setAttribute('role', 'button');
                info.el.setAttribute('tabindex', '0');
                info.el.setAttribute('aria-label', `${info.event.title}, ${info.event.startStr}`);
                info.el.addEventListener('keydown', (event) => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        info.el.click();
                    }
                });
            },
        });

        document.querySelectorAll('[data-calendar-previous]').forEach((button) => {
            button.addEventListener('click', () => calendar.prev());
        });
        document.querySelectorAll('[data-calendar-next]').forEach((button) => {
            button.addEventListener('click', () => calendar.next());
        });
        document.querySelectorAll('[data-calendar-today]').forEach((button) => {
            button.addEventListener('click', () => calendar.today());
        });
        document.querySelectorAll('[data-calendar-view]').forEach((button) => {
            button.addEventListener('click', () => {
                userSelectedView = true;
                calendar.changeView(button.dataset.calendarView);
            });
        });

        mobileView.addEventListener('change', (event) => {
            if (userSelectedView) {
                return;
            }
            if (event.matches && calendar.view.type !== 'listWeek') {
                calendar.changeView('listWeek');
            } else if (!event.matches && calendar.view.type === 'listWeek') {
                calendar.changeView('dayGridMonth');
            }
        });

        calendar.render();
        calendarHost.firstElementChild?.classList.add('calendar-fullcalendar');
    } catch (error) {
        setError(
            error instanceof Error ? error.message : 'Calendar could not be started.',
            () => window.location.reload()
        );
    }
})();
