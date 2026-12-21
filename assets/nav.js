document.addEventListener('DOMContentLoaded', function () {
    const headerContainers = document.querySelectorAll('.header-container');
    headerContainers.forEach(function (container) {
        const nav = container.querySelector('.nav-links');
        if (!nav) return;

        // Avoid duplicate toggle buttons
        if (container.querySelector('.mobile-menu-toggle')) return;

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'mobile-menu-toggle';
        btn.setAttribute('aria-label', 'Open navigation menu');
        btn.setAttribute('aria-expanded', 'false');
        btn.innerHTML = '<span></span><span></span><span></span>';

        container.insertBefore(btn, nav);

        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            const isOpen = nav.classList.toggle('is-open');
            btn.classList.toggle('is-open', isOpen);
            btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });

        // Close menu when a link is clicked on mobile
        nav.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                nav.classList.remove('is-open');
                btn.classList.remove('is-open');
                btn.setAttribute('aria-expanded', 'false');
            });
        });

        // Close menu when tapping outside
        document.addEventListener('click', function (e) {
            if (!container.contains(e.target) && nav.classList.contains('is-open')) {
                nav.classList.remove('is-open');
                btn.classList.remove('is-open');
                btn.setAttribute('aria-expanded', 'false');
            }
        });
    });
});
