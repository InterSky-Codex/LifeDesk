document.querySelectorAll('[data-note-max-length]').forEach((field) => {
    const maximum = Number(field.dataset.noteMaxLength);
    const counter = field.dataset.noteCharacterCount
        ? document.getElementById(field.dataset.noteCharacterCount)
        : null;

    const updateLength = () => {
        const length = Array.from(field.value).length;
        field.setCustomValidity(length > maximum ? `Use no more than ${maximum.toLocaleString()} characters.` : '');

        if (counter) {
            counter.textContent = `${length.toLocaleString()} / ${maximum.toLocaleString()} characters`;
        }
    };

    field.addEventListener('input', updateLength);
    updateLength();
});

const notesFiltersToggle = document.querySelector('[data-notes-filters-toggle]');
const notesFiltersPanel = document.querySelector('[data-notes-filters-panel]');
if (notesFiltersToggle instanceof HTMLButtonElement && notesFiltersPanel instanceof HTMLElement) {
    notesFiltersToggle.addEventListener('click', () => {
        const isOpen = !notesFiltersPanel.hidden;
        notesFiltersPanel.hidden = isOpen;
        notesFiltersToggle.setAttribute('aria-expanded', String(!isOpen));
    });
}

document.querySelectorAll('[data-notes-submit]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (form.dataset.submitting === 'true') {
            event.preventDefault();
            return;
        }

        const submitButton = event.submitter || form.querySelector('button[type="submit"]');
        const status = form.querySelector('[data-submit-status]');

        form.dataset.submitting = 'true';
        form.setAttribute('aria-busy', 'true');

        if (submitButton instanceof HTMLButtonElement) {
            submitButton.disabled = true;
            submitButton.setAttribute('aria-busy', 'true');
            const icon = submitButton.querySelector('i');
            const label = form.dataset.busyLabel || 'Submitting...';
            if (icon) {
                submitButton.replaceChildren(icon, document.createTextNode(` ${label}`));
            } else {
                submitButton.textContent = label;
            }
        }

        if (status) {
            status.textContent = form.dataset.busyLabel || 'Submitting...';
        }
    });
});
