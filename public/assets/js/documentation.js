document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('[data-document-submission]')) {
        return;
    }

    const submitter = event.submitter;
    if (!(submitter instanceof HTMLButtonElement)) {
        return;
    }

    const status = form.querySelector('[data-submit-status]');
    if (status instanceof HTMLElement) {
        status.hidden = false;
        status.textContent = submitter.dataset.busyLabel === 'Deleting...'
            ? 'Deleting document...'
            : 'Saving document...';
    }

    if (submitter.dataset.busyLabel) {
        submitter.textContent = submitter.dataset.busyLabel;
    }
    submitter.disabled = true;
});
