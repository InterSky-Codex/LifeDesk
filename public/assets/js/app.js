(() => {
    const root = document.documentElement;
    const sidebar = document.querySelector('#app-sidebar');
    const toggle = document.querySelector('[data-nav-toggle]');
    const closeControls = document.querySelectorAll('[data-nav-close]');
    const themeToggle = document.querySelector('[data-theme-toggle]');
    const themeStatus = document.querySelector('[data-theme-status]');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const mobileQuery = window.matchMedia('(max-width: 991px)');
    const colorSchemeQuery = window.matchMedia('(prefers-color-scheme: light)');
    let lastFocusedElement = null;
    let savingTheme = false;

    const focusableElements = () => [...(sidebar?.querySelectorAll(
        'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])'
    ) ?? [])].filter((element) => element.getClientRects().length > 0);

    const setNavigation = (open, restoreFocus = true) => {
        if (!mobileQuery.matches) {
            root.dataset.navOpen = 'false';
            sidebar?.setAttribute('aria-hidden', 'false');
            if (sidebar) {
                sidebar.inert = false;
                sidebar.removeAttribute('role');
                sidebar.removeAttribute('aria-modal');
                sidebar.removeAttribute('aria-labelledby');
            }
            toggle?.setAttribute('aria-expanded', 'false');
            return;
        }

        root.dataset.navOpen = String(open);
        toggle?.setAttribute('aria-expanded', String(open));
        toggle?.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
        sidebar?.setAttribute('aria-hidden', String(!open));
        if (sidebar) {
            sidebar.inert = !open;
            sidebar.setAttribute('role', 'dialog');
            sidebar.setAttribute('aria-modal', 'true');
            sidebar.setAttribute('aria-labelledby', 'app-navigation-title');
        }

        if (open) {
            lastFocusedElement = document.activeElement;
            focusableElements()[0]?.focus();
        } else if (restoreFocus) {
            const focusTarget = lastFocusedElement instanceof HTMLElement && lastFocusedElement.isConnected
                ? lastFocusedElement
                : toggle;
            focusTarget?.focus();
        }
    };

    const synchronizeNavigation = () => {
        if (sidebar?.contains(document.activeElement)) {
            toggle?.focus();
        }
        setNavigation(false, false);
    };

    toggle?.addEventListener('click', () => setNavigation(root.dataset.navOpen !== 'true'));
    closeControls.forEach((control) => control.addEventListener('click', () => setNavigation(false)));
    mobileQuery.addEventListener('change', synchronizeNavigation);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && root.dataset.navOpen === 'true') {
            setNavigation(false);
            return;
        }

        if (event.key !== 'Tab' || !mobileQuery.matches || root.dataset.navOpen !== 'true') {
            return;
        }

        const focusable = focusableElements();
        const first = focusable[0];
        const last = focusable[focusable.length - 1];

        if (!first || !last) {
            event.preventDefault();
            sidebar?.focus();
        } else if (event.shiftKey && (document.activeElement === first || !sidebar?.contains(document.activeElement))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !sidebar?.contains(document.activeElement))) {
            event.preventDefault();
            first.focus();
        }
    });

    const updateThemeControl = () => {
        const isDark = root.dataset.theme === 'dark';
        themeToggle?.setAttribute('aria-pressed', String(isDark));
        themeToggle?.setAttribute('aria-label', isDark ? 'Switch to light theme' : 'Switch to dark theme');
        const icon = themeToggle?.querySelector('i');
        icon?.classList.toggle('bi-moon-stars', isDark);
        icon?.classList.toggle('bi-sun', !isDark);
    };

    const applyThemePreference = (preference) => {
        const theme = preference === 'light' || preference === 'dark'
            ? preference
            : (colorSchemeQuery.matches ? 'light' : 'dark');
        root.dataset.theme = theme;
        root.style.colorScheme = theme;
        try {
            if (preference === 'light' || preference === 'dark') {
                window.localStorage?.setItem('lifedesk-theme', preference);
            } else {
                window.localStorage?.removeItem('lifedesk-theme');
            }
        } catch {}
        updateThemeControl();
    };

    synchronizeNavigation();
    updateThemeControl();
    colorSchemeQuery.addEventListener('change', () => {
        if (root.dataset.themePreference === 'system') {
            applyThemePreference('system');
        }
    });
    themeToggle?.addEventListener('click', async () => {
        if (savingTheme) {
            return;
        }

        const previousPreference = root.dataset.themePreference;
        const nextPreference = root.dataset.theme === 'dark' ? 'light' : 'dark';
        savingTheme = true;
        themeToggle.disabled = true;
        if (themeStatus) {
            themeStatus.textContent = '';
        }
        applyThemePreference(nextPreference);

        try {
            const response = await fetch('/settings/preferences/theme', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                body: new URLSearchParams({ _token: csrfToken, theme: nextPreference }),
            });
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) {
                throw new Error('Theme preference request failed.');
            }

            const result = await response.json();
            if (result.theme !== nextPreference) {
                throw new Error('Theme preference response was invalid.');
            }

            root.dataset.themePreference = result.theme;
            applyThemePreference(result.theme);
        } catch {
            root.dataset.themePreference = previousPreference;
            applyThemePreference(previousPreference);
            if (themeStatus) {
                themeStatus.textContent = 'Theme could not be saved. Try again.';
            }
        } finally {
            savingTheme = false;
            themeToggle.disabled = false;
        }
    });
})();
