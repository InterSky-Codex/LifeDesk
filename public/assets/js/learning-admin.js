(() => {
    const forms = document.querySelectorAll('[data-material-form]');

    const updateMaterialFields = (form) => {
        const typeSelect = form.querySelector('[data-material-type]');
        if (!(typeSelect instanceof HTMLSelectElement)) {
            return;
        }

        for (const fieldset of form.querySelectorAll('[data-material-fields]')) {
            const active = fieldset.dataset.materialFields === typeSelect.value;
            fieldset.hidden = !active;
            fieldset.disabled = !active;
            for (const input of fieldset.querySelectorAll('input, textarea, select')) {
                input.disabled = !active;
                input.required = active && input.dataset.requiredFor === typeSelect.value;
            }
        }
    };

    for (const form of forms) {
        const typeSelect = form.querySelector('[data-material-type]');
        if (typeSelect instanceof HTMLSelectElement) {
            typeSelect.addEventListener('change', () => updateMaterialFields(form));
            updateMaterialFields(form);
        }
    }

    const drawer = document.querySelector('[data-learning-drawer]');
    if (drawer instanceof HTMLDialogElement) {
        let returnFocus = null;
        const openDrawer = (trigger = null) => {
            returnFocus = trigger instanceof HTMLElement ? trigger : document.activeElement;
            if (!drawer.open) {
                drawer.showModal();
            }
            drawer.querySelector('input:not([type="hidden"]), select, textarea')?.focus();
        };
        const closeDrawer = () => {
            if (drawer.open) {
                drawer.close();
            }
        };

        document.querySelectorAll('[data-learning-drawer-open]').forEach((button) => {
            button.addEventListener('click', () => openDrawer(button));
        });
        drawer.querySelectorAll('[data-learning-drawer-close]').forEach((button) => {
            button.addEventListener('click', closeDrawer);
        });
        drawer.addEventListener('click', (event) => {
            if (event.target === drawer) {
                closeDrawer();
            }
        });
        drawer.addEventListener('close', () => {
            if (returnFocus instanceof HTMLElement && returnFocus.isConnected) {
                returnFocus.focus();
            }
        });
        if (drawer.dataset.openOnLoad === 'true') {
            openDrawer();
        }
    }

    for (const form of document.querySelectorAll('form[data-learning-submit]')) {
        form.addEventListener('submit', () => {
            const submit = form.querySelector('button[type="submit"]');
            const status = form.querySelector('[data-learning-status]');
            if (submit instanceof HTMLButtonElement) {
                submit.disabled = true;
                submit.textContent = 'Saving...';
            }
            if (status instanceof HTMLElement) {
                status.textContent = 'Saving your changes.';
            }
        });
    }
})();
