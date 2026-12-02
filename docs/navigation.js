const menuToggle = document.querySelector('[data-menu-toggle]');

if (menuToggle) {
    const menu = document.getElementById(menuToggle.getAttribute('aria-controls'));
    const compactLayout = window.matchMedia('(max-width: 640px)');

    function setMenuOpen(open) {
        menu.classList.toggle('is-open', open);
        menuToggle.setAttribute('aria-expanded', String(open));
    }

    menu.classList.add('is-collapsible');
    menuToggle.hidden = false;
    menuToggle.addEventListener('click', () => setMenuOpen(!menu.classList.contains('is-open')));
    compactLayout.addEventListener('change', event => {
        const focusInMenu = menu.contains(document.activeElement);
        setMenuOpen(false);
        if (event.matches && focusInMenu) menuToggle.focus();
    });
    document.querySelector('.workspace-header').addEventListener('keydown', event => {
        if (event.key === 'Escape' && compactLayout.matches && menu.classList.contains('is-open')) {
            setMenuOpen(false);
            menuToggle.focus();
        }
    });
}

const demoRoleLabel = document.querySelector('[data-demo-role]');

if (demoRoleLabel) {
    const storageKey = 'societycare-demo-role';
    const roleLabels = new Map([
        ['resident', 'Resident'],
        ['committee', 'Committee'],
        ['worker', 'Maintenance worker'],
    ]);

    function syncDemoRole() {
        const url = new URL(window.location.href);
        const requested = url.searchParams.get('role');
        let selected = requested;

        if (!roleLabels.has(selected)) {
            try {
                selected = sessionStorage.getItem(storageKey);
            } catch {
                // Use the page's default when session storage is unavailable.
            }
        }
        if (!roleLabels.has(selected)) selected = demoRoleLabel.dataset.demoRole;
        if (!roleLabels.has(selected)) return;

        demoRoleLabel.textContent = roleLabels.get(selected);
        try {
            sessionStorage.setItem(storageKey, selected);
            if (roleLabels.has(requested)) {
                url.searchParams.delete('role');
                history.replaceState(history.state, '', url);
            }
        } catch {
            // Keep the requested role in the URL if it could not be saved.
        }
    }

    window.addEventListener('pageshow', syncDemoRole);
    syncDemoRole();
}
