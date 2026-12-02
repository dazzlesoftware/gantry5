document.addEventListener('DOMContentLoaded', function () {
    let content = document.querySelector('#g-page-surround');
    if (!content) return;

    let containers = [];

    function toggleMenu(event) {
        if (event) event.stopPropagation();
        document.body.classList.toggle('show-menu');
    }

    // Every sliding menu particle on the page: its open button names its menu (data-slidingmenu-open).
    document.querySelectorAll('[data-slidingmenu-open]').forEach(function (openButton) {
        let container = document.getElementById(openButton.getAttribute('data-slidingmenu-open'));
        if (!container || containers.indexOf(container) !== -1) return;
        containers.push(container);

        let closeButton = container.querySelector('.close-button');
        document.body.prepend(container);
        let overlay = container.querySelector('.slidingmenu-overlay');
        if (overlay) content.prepend(overlay);

        openButton.addEventListener('click', toggleMenu);
        if (closeButton) closeButton.addEventListener('click', toggleMenu);
        if (overlay) overlay.addEventListener('click', toggleMenu);
    });

    if (!containers.length) return;

    // One handler for the page: clicking the content closes the open menu.
    content.addEventListener('click', function (event) {
        if (!document.body.classList.contains('show-menu')) return;
        for (let i = 0; i < containers.length; i++) {
            if (containers[i].contains(event.target)) return;
        }
        toggleMenu();
    });
});
