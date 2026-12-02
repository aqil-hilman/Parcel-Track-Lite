'use strict';
document.querySelector('.menu-toggle')?.addEventListener('click', function () {
    const open = document.body.classList.toggle('nav-open');
    this.setAttribute('aria-expanded', String(open));
});
function closeNavigation() {
    document.body.classList.remove('nav-open');
    document.querySelector('.menu-toggle')?.setAttribute('aria-expanded', 'false');
}
document.querySelector('.sidebar-close')?.addEventListener('click', closeNavigation);
document.addEventListener('keydown', event => { if (event.key === 'Escape') closeNavigation(); });
document.addEventListener('click', event => {
    if (!event.target.closest('.sidebar, .menu-toggle')) closeNavigation();
});
document.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
});
document.querySelectorAll('form[method="post"]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!event.defaultPrevented && form.checkValidity()) {
            const button = form.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
            }
        }
    });
});
