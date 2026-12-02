(() => {
    const storageKey = 'societycare-theme';
    let theme = 'light';
    let toggle;

    function readSavedTheme() {
        try {
            theme = localStorage.getItem(storageKey) === 'dark' ? 'dark' : 'light';
        } catch {
            // Keep the current theme when storage is inaccessible.
        }
    }

    function applyTheme() {
        document.documentElement.dataset.theme = theme;
        const isDark = theme === 'dark';
        toggle?.setAttribute('aria-checked', String(isDark));
        document.querySelector('meta[name="theme-color"]')?.setAttribute('content', isDark ? '#1e1917' : '#bce8ff');
    }

    readSavedTheme();
    applyTheme();

    window.addEventListener('storage', event => {
        if (event.key === storageKey || event.key === null) {
            readSavedTheme();
            applyTheme();
        }
    });

    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            readSavedTheme();
            applyTheme();
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        toggle = document.querySelector('[data-theme-switch]');
        if (!toggle) return;

        applyTheme();
        toggle.hidden = false;
        toggle.addEventListener('click', () => {
            theme = theme === 'dark' ? 'light' : 'dark';
            try {
                localStorage.setItem(storageKey, theme);
            } catch {
                // Keep the current page preference even when saving fails.
            }
            applyTheme();
        });
    });
})();
