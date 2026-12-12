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
import { Dialog } from 'bootstrap';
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

/*
 * Talk dialog: on the schedule, links with data-talk-dialog load the talk's
 * essentials into #talk-dialog and open it. They stay normal links: without
 * JavaScript, and when opened in a new tab or window (modifier keys, middle
 * click), they lead to the talk page.
 */
let opener = null;

document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-talk-dialog]');
    const dialog = document.getElementById('talk-dialog');
    if (!link || !dialog || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
        return;
    }
    event.preventDefault();
    opener = link;
    htmx.ajax('GET', link.href, { source: link, target: dialog, swap: 'innerHTML' });
});

document.addEventListener('htmx:afterSwap', (event) => {
    const dialog = document.getElementById('talk-dialog');
    if (!dialog) {
        return;
    }

    // The talk was loaded: show it, with the focus returning to the link on close.
    if (event.detail.target === dialog) {
        Dialog.getOrCreateInstance(dialog).show(event.detail.requestConfig?.elt);

        return;
    }

    // A mark or watch form in the dialog changed (while the modal dialog is open,
    // only its own forms can be used): update the talk in the schedule behind it,
    // as the server renders it now (it may also leave the filtered list).
    if (dialog.open && /\/(mark|watch)$/.test(event.detail.pathInfo?.requestPath ?? '')) {
        const talkId = dialog.querySelector('[data-talk-id]')?.dataset.talkId;
        for (const id of [`talk-${talkId}`, `tl-${talkId}`]) {
            if (document.getElementById(id)) {
                htmx.ajax('GET', window.location.href, { target: `#${id}`, select: `#${id}`, swap: 'outerHTML' });
            }
        }
    }
});

// After such an update, the link that opened the dialog has been replaced:
// give the focus to the new one when the dialog closes.
document.addEventListener('hidden.bs.dialog', (event) => {
    const talkId = event.target.querySelector('[data-talk-id]')?.dataset.talkId;
    if (talkId && opener && !opener.isConnected) {
        document.querySelector(`#talk-${talkId} a[data-talk-dialog], #tl-${talkId} a[data-talk-dialog]`)?.focus();
    }
});

// Controls marked with data-auto-submit apply on change, like the main stages switch.
document.addEventListener('change', (event) => {
    if (event.target instanceof HTMLInputElement && event.target.matches('[data-auto-submit]')) {
        event.target.form?.requestSubmit();
    }
});

// Forms with a hidden fallback for an unchecked checkbox (data-last-value-wins)
// send only the value the server uses, the last one, for cleaner URLs.
document.addEventListener('formdata', (event) => {
    if (!event.target.matches('form[data-last-value-wins]')) {
        return;
    }
    for (const name of new Set(event.formData.keys())) {
        event.formData.set(name, event.formData.getAll(name).at(-1));
    }
});

/*
 * Timeline: the room navigation of each day. The dots show how many rooms
 * there are and which are in view; they and the arrows scroll to a room,
 * which then snaps into place (see app.css). Without JavaScript, the
 * timeline still scrolls and snaps; the navigation stays hidden.
 */
const smoothScroll = () => (window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth');

for (const scroller of document.querySelectorAll('[data-timeline]')) {
    const head = scroller.parentElement.querySelector('.timeline-head');
    const nav = head?.querySelector('.timeline-nav');
    const rooms = [...scroller.querySelectorAll('.timeline-room')];
    const hours = scroller.querySelector('.timeline-corner');

    // The box takes the height left below the sticky day heading.
    const measure = () => scroller.style.setProperty('--timeline-head-height', `${head?.offsetHeight ?? 0}px`);

    if (!nav || rooms.length < 2) {
        measure();
        window.addEventListener('resize', measure);
        continue;
    }

    const dots = [...nav.querySelectorAll('[data-timeline-room]')];
    const position = nav.querySelector('.timeline-position');
    const [previous, next] = nav.querySelectorAll('[data-timeline-step]');
    let shown = [0, 0];

    // Rooms whose middle is in view, next to the sticky hours.
    const update = () => {
        const left = scroller.scrollLeft + hours.offsetWidth;
        const right = scroller.scrollLeft + scroller.clientWidth;
        const visible = rooms.map((room) => {
            const middle = room.offsetLeft + room.offsetWidth / 2;
            return middle >= left && middle <= right;
        });
        const first = Math.max(0, visible.indexOf(true));
        const last = Math.max(first, visible.lastIndexOf(true));
        shown = [first, last];
        dots.forEach((dot, index) => {
            dot.classList.toggle('active', visible[index]);
            if (visible[index]) {
                dot.setAttribute('aria-current', 'true');
            } else {
                dot.removeAttribute('aria-current');
            }
        });
        position.textContent = `${first === last ? first + 1 : `${first + 1}–${last + 1}`} / ${rooms.length}`;
        previous.disabled = first === 0;
        next.disabled = last === rooms.length - 1;

        // Nothing to navigate while all rooms fit.
        const allShown = previous.disabled && next.disabled;
        if (nav.hidden !== allShown) {
            nav.hidden = allShown;
            measure();
        }
    };

    const scrollToRoom = (index) => {
        const room = rooms[Math.min(Math.max(index, 0), rooms.length - 1)];
        scroller.scrollTo({ left: room.offsetLeft - hours.offsetWidth, behavior: smoothScroll() });
    };

    nav.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (button?.dataset.timelineRoom !== undefined) {
            scrollToRoom(Number(button.dataset.timelineRoom));
        } else if (button?.dataset.timelineStep !== undefined) {
            scrollToRoom(shown[0] + Number(button.dataset.timelineStep));
        }
    });

    let frame = null;
    const schedule = () => {
        frame ??= requestAnimationFrame(() => {
            frame = null;
            update();
        });
    };
    scroller.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', () => {
        measure();
        schedule();
    });

    measure();
    update();
}

