(() => {
    const storageKey = 'societycare-theme';
    const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');
    let preference;

    try {
        preference = localStorage.getItem(storageKey);
    } catch {
        // The theme can still be changed for this page when storage is unavailable.
    }

    function applyTheme() {
        const theme = preference === 'light' || preference === 'dark'
            ? preference
            : (systemTheme.matches ? 'dark' : 'light');

        document.documentElement.dataset.theme = theme;
        document.querySelector('[data-theme-toggle]')?.setAttribute('aria-pressed', String(theme === 'dark'));
        document.querySelector('meta[name="theme-color"]')?.setAttribute('content', theme === 'dark' ? '#101a29' : '#13253a');
    }

    applyTheme();
    systemTheme.addEventListener('change', applyTheme);

    window.addEventListener('storage', event => {
        if (event.key === storageKey || event.key === null) {
            preference = event.newValue;
            applyTheme();
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        const toggle = document.querySelector('[data-theme-toggle]');
        if (!toggle) return;

        applyTheme();
        toggle.hidden = false;
        toggle.addEventListener('click', () => {
            preference = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
            try {
                localStorage.setItem(storageKey, preference);
            } catch {
                // Keep the current page preference even when saving fails.
            }
            applyTheme();
        });
    });
})();
