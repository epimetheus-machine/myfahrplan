/*
 * Main JavaScript entry point, included via the importmap() Twig function.
 *
 * Bootstrap registers its data API (data-bs-*) when it is imported.
 * htmx processes hx-* attributes once the document is loaded.
 *
 * The stylesheets are linked in base.html.twig, not imported here: the
 * importmap would map CSS imports to data: URLs, which the CSP blocks, and
 * then this whole module would fail to load.
 */
import 'bootstrap';
import htmx from 'htmx.org';

window.htmx = htmx;

/*
 * When an htmx request cannot be answered with the updated element, fall back
 * to a full page: after the session expired, the request is redirected to the
 * login page, which must not end up inside the form; and on error responses
 * (such as an expired CSRF token) the page is reloaded to show the saved
 * state. Without a connection nothing changes: the form keeps showing the
 * old, still correct state.
 */
document.addEventListener('htmx:beforeSwap', (event) => {
    const loginPath = document.body.dataset.loginPath;
    const url = event.detail.xhr.responseURL ? new URL(event.detail.xhr.responseURL) : null;
    if (loginPath && url && url.pathname === loginPath) {
        event.detail.shouldSwap = false;
        window.location.assign(url.href);
    }
});
document.addEventListener('htmx:responseError', () => window.location.reload());
