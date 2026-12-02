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
