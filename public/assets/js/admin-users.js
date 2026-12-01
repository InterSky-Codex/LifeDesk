(() => {
    const dialog = document.querySelector('#user-action-dialog');
    const titleEl = document.querySelector('#user-action-title');
    const descEl = document.querySelector('#user-action-description');
    const cancelBtn = document.querySelector('[data-confirm-cancel]');
    const acceptBtn = document.querySelector('[data-confirm-accept]');

    if (!(dialog instanceof HTMLDialogElement)
        || !(titleEl instanceof HTMLElement)
        || !(descEl instanceof HTMLElement)
        || !(cancelBtn instanceof HTMLButtonElement)
        || !(acceptBtn instanceof HTMLButtonElement)
    ) {
        return;
    }

    let pendingForm = null;
    let triggerButton = null;

    const closeDialog = () => {
        if (dialog.open) {
            dialog.close();
        }
        pendingForm = null;
        if (triggerButton instanceof HTMLElement && triggerButton.isConnected) {
            triggerButton.focus();
        }
        triggerButton = null;
    };

    for (const form of document.querySelectorAll('form[data-confirm-form]')) {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === 'true') {
                return;
            }

            const submitButton = event.submitter instanceof HTMLButtonElement
                ? event.submitter
                : form.querySelector('button[type="submit"]');

            if (!(submitButton instanceof HTMLButtonElement)) {
                return;
            }

            event.preventDefault();
            pendingForm = form;
            triggerButton = submitButton;

            titleEl.textContent = submitButton.dataset.confirmTitle || 'Confirm action';
            descEl.textContent = submitButton.dataset.confirmMessage || 'Proceed with this account update?';
            acceptBtn.textContent = submitButton.dataset.confirmButton || 'Confirm';

            const isDanger = submitButton.dataset.confirmTone === 'danger';
            acceptBtn.classList.toggle('button-danger', isDanger);
            acceptBtn.classList.toggle('button-primary', !isDanger);

            dialog.showModal();
            cancelBtn.focus();
        });
    }

    cancelBtn.addEventListener('click', closeDialog);

    dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        closeDialog();
    });

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            closeDialog();
        }
    });

    acceptBtn.addEventListener('click', () => {
        if (!(pendingForm instanceof HTMLFormElement)) {
            closeDialog();
            return;
        }

        const formToSubmit = pendingForm;
        formToSubmit.dataset.confirmed = 'true';
        acceptBtn.disabled = true;
        dialog.close();
        formToSubmit.submit();
    });
})();
