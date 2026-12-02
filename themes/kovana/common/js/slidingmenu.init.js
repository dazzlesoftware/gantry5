document.addEventListener('DOMContentLoaded', function () {
    let content = document.querySelector('#g-page-surround');
    if (!content) return;

    // Every sliding menu on the page keeps its own state: the open menu and its overlay carry the
    // show-menu class, so opening one menu leaves the others closed.
    let menus = [];

    function setOpen(menu, open) {
        menu.container.classList.toggle('show-menu', open);
        if (menu.overlay) menu.overlay.classList.toggle('show-menu', open);
        menu.openButton.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    function isOpen(menu) {
        return menu.container.classList.contains('show-menu');
    }

    // Every sliding menu particle on the page: its open button names its menu (data-slidingmenu-open).
    document.querySelectorAll('[data-slidingmenu-open]').forEach(function (openButton) {
        let container = document.getElementById(openButton.getAttribute('data-slidingmenu-open'));
        if (!container) return;
        for (let i = 0; i < menus.length; i++) {
            if (menus[i].container === container) return;
        }

        let closeButton = container.querySelector('.close-button');
        document.body.prepend(container);
        let overlay = container.querySelector('.slidingmenu-overlay');
        if (overlay) content.prepend(overlay);

        let menu = { container: container, overlay: overlay, openButton: openButton };
        menus.push(menu);
        openButton.setAttribute('aria-expanded', 'false');

        function toggle(event) {
            if (event) event.stopPropagation();
            setOpen(menu, !isOpen(menu));
        }

        openButton.addEventListener('click', toggle);
        if (closeButton) closeButton.addEventListener('click', toggle);
        if (overlay) overlay.addEventListener('click', toggle);
    });

    if (!menus.length) return;

    // One handler for the page: clicking the content outside the menus closes the open menus.
    content.addEventListener('click', function (event) {
        for (let i = 0; i < menus.length; i++) {
            if (menus[i].container.contains(event.target)) return;
        }
        menus.forEach(function (menu) {
            if (isOpen(menu)) setOpen(menu, false);
        });
    });
});
