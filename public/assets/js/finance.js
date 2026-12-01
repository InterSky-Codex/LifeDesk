(() => {
    const page = document.querySelector('.finance-page');
    if (!page) {
        return;
    }

    const storageKey = 'lifedesk-finance-privacy';
    const privacyButtons = [...document.querySelectorAll('[data-finance-privacy-toggle]')];
    const moneyValues = [...document.querySelectorAll('[data-finance-money]')];
    let masked = true;

    try {
        masked = window.sessionStorage.getItem(storageKey) !== 'visible';
    } catch {
        masked = true;
    }

    const applyPrivacy = () => {
        document.documentElement.dataset.financePrivacy = masked ? 'masked' : 'visible';
        moneyValues.forEach((element) => {
            const value = element.dataset.moneyValue || 'Rp ••••••';
            element.textContent = masked ? 'Rp ••••••' : value;
            element.setAttribute('aria-label', masked ? 'Amount hidden' : value);
        });
        privacyButtons.forEach((button) => {
            button.setAttribute('aria-pressed', String(!masked));
            const label = button.querySelector('[data-finance-privacy-label]');
            const icon = button.querySelector('i');
            if (label) {
                label.textContent = masked ? 'Show amounts' : 'Hide amounts';
            }
            icon?.classList.toggle('bi-eye-slash', masked);
            icon?.classList.toggle('bi-eye', !masked);
        });
    };

    privacyButtons.forEach((button) => {
        button.addEventListener('click', () => {
            masked = !masked;
            applyPrivacy();
            const status = document.querySelector('[data-finance-privacy-status]');
            if (status) {
                status.textContent = '';
            }
            try {
                window.sessionStorage.setItem(storageKey, masked ? 'masked' : 'visible');
            } catch {
                if (status) {
                    status.textContent = 'This tab cannot save the privacy setting.';
                }
            }
        });
    });
    applyPrivacy();

    document.querySelectorAll('[data-finance-type]').forEach((typeSelect) => {
        const form = typeSelect.closest('form');
        const categorySelect = form?.querySelector('[data-finance-category]');
        if (!(categorySelect instanceof HTMLSelectElement)) {
            return;
        }

        const updateCategories = () => {
            const selectedType = typeSelect.value;
            const isTransactionForm = form.classList.contains('finance-form');
            [...categorySelect.options].forEach((option) => {
                if (!option.value) {
                    return;
                }
                const unavailable = selectedType !== '' && option.dataset.categoryType !== selectedType;
                option.hidden = unavailable;
                option.disabled = unavailable;
            });
            if (isTransactionForm) {
                categorySelect.disabled = selectedType === '';
            }
            const selectedOption = categorySelect.selectedOptions[0];
            if (selectedOption?.disabled) {
                categorySelect.value = '';
            }
        };

        typeSelect.addEventListener('change', updateCategories);
        updateCategories();
    });

    document.querySelectorAll('[data-dialog-open]').forEach((button) => {
        button.addEventListener('click', () => {
            const dialog = document.getElementById(button.dataset.dialogOpen);
            if (dialog instanceof HTMLDialogElement && !dialog.open) {
                dialog.showModal();
            }
        });
    });

    document.querySelectorAll('[data-finance-dialog]').forEach((dialog) => {
        dialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && dialog.open) {
                event.preventDefault();
                dialog.close();
            }
        });
        dialog.querySelectorAll('[data-dialog-close]').forEach((button) => {
            button.addEventListener('click', () => dialog.close());
        });
        if (dialog.dataset.openForm === 'true') {
            dialog.showModal();
        }
    });

    document.querySelectorAll('form[data-finance-submit]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }
            const confirmation = form.dataset.financeConfirm;
            if (confirmation && !window.confirm(confirmation)) {
                event.preventDefault();
                return;
            }

            form.dataset.submitting = 'true';
            form.setAttribute('aria-busy', 'true');
            form.querySelectorAll('button[type="submit"]').forEach((button) => {
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
                if (button.closest('.finance-form')) {
                    button.textContent = 'Saving...';
                }
            });
            const status = form.querySelector('[data-finance-submit-status]');
            if (status) {
                status.textContent = 'Saving transaction...';
            }
        });
    });
})();
