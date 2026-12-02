document.querySelectorAll('[data-menu-toggle]').forEach(button => {
    const sidebar = document.getElementById(button.getAttribute('aria-controls'));
    if (!sidebar) return;

    function setOpen(open) {
        sidebar.classList.toggle('open', open);
        button.setAttribute('aria-expanded', String(open));
    }

    button.addEventListener('click', () => {
        const open = !sidebar.classList.contains('open');
        setOpen(open);
        if (open) sidebar.querySelector('a').focus();
    });
    sidebar.addEventListener('click', event => {
        const link = event.target.closest('a');
        if (!link || !sidebar.classList.contains('open')) return;
        setOpen(false);
        if (link.hash && link.getAttribute('href').startsWith('#')) {
            const target = document.getElementById(link.hash.slice(1));
            if (!target) return;
            target.setAttribute('tabindex', '-1');
            target.focus({ preventScroll: true });
        }
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && sidebar.classList.contains('open')) {
            setOpen(false);
            button.focus();
        }
    });
});
