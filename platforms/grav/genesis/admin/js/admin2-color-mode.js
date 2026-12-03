/**
 * Genesis administration on Grav 2 (Admin2): the operating system's colour mode.
 *
 * The page (templates/genesis_admin2.html.twig) is rendered with Admin2's appearance setting of the user:
 * data-genesis-color-mode="light|dark|system" on <html>, and data-bs-theme="light|dark" when the setting is
 * light or dark (read on the server, see Genesis\Grav\Admin2\Standalone::colorMode()). With "system" (Admin2's
 * "Follow the operating system", its default), this script sets data-bs-theme from prefers-color-scheme and
 * keeps it up to date when the operating system's appearance changes, as Admin2 does.
 *
 * Loaded in <head>, before the page is painted (no flash of the other mode), from a file (no inline script:
 * Content-Security-Policy script-src 'self').
 */
(() => {
    const root = document.documentElement;
    if (root.getAttribute('data-genesis-color-mode') !== 'system' || typeof window.matchMedia !== 'function') {
        return;
    }

    const query = window.matchMedia('(prefers-color-scheme: dark)');
    const apply = () => root.setAttribute('data-bs-theme', query.matches ? 'dark' : 'light');

    apply();
    query.addEventListener('change', apply);
})();
