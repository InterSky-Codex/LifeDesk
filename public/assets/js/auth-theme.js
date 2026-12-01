(() => {
    const root = document.documentElement;
    const THEME_STORAGE_KEY = 'lifedesk-theme';
    const toggle = document.querySelector('[data-theme-toggle]');
    const status = document.querySelector('[data-theme-status]');
    const colorSchemeQuery = window.matchMedia('(prefers-color-scheme: light)');

    if (!toggle) {
        return;
    }

    const updateControl = () => {
        const isDark = root.dataset.theme !== 'light';
        toggle.setAttribute('aria-pressed', String(isDark));
        toggle.setAttribute('aria-label', isDark ? 'Switch to light theme' : 'Switch to dark theme');
        const icon = toggle.querySelector('i');
        icon?.classList.toggle('bi-moon-stars', isDark);
        icon?.classList.toggle('bi-sun', !isDark);
    };

    const applyTheme = (theme, persist = false) => {
        const resolved = theme === 'light' ? 'light' : 'dark';
        root.classList.add('ld-theme-switching');
        root.dataset.theme = resolved;
        root.style.colorScheme = resolved;
        void root.offsetWidth;
        root.classList.remove('ld-theme-switching');

        if (persist) {
            try {
                window.localStorage.setItem(THEME_STORAGE_KEY, resolved);
            } catch {}
        }

        updateControl();
    };

    updateControl();

    colorSchemeQuery.addEventListener('change', () => {
        let saved = null;
        try {
            saved = window.localStorage.getItem(THEME_STORAGE_KEY);
        } catch {}
        if (saved !== 'light' && saved !== 'dark') {
            applyTheme(colorSchemeQuery.matches ? 'light' : 'dark', false);
        }
    });

    toggle.addEventListener('click', () => {
        const nextTheme = root.dataset.theme === 'dark' ? 'light' : 'dark';
        applyTheme(nextTheme, true);
        if (status) {
            status.textContent = nextTheme === 'light' ? 'Light theme active.' : 'Dark theme active.';
        }
    });
})();
