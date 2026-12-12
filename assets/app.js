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
 * Timeline: only the page scrolls vertically, each day sideways. The room
 * names are copied into the sticky day heading and moved along with the
 * timeline, as sticky elements can't stick to the page from inside a
 * sideways scroll container. Below them, a bar shows which part of the rooms
 * is in view; clicking or dragging it scrolls there. Without JavaScript, the
 * names stay at the top of the timeline.
 *
 * Scrolling one day sideways scrolls the others along, to the same room
 * (data-room: the position among all rooms; a day only has the rooms with
 * talks). The day scrolled by the user leads; the others don't snap while
 * following, and line up again once it stopped.
 */
const timelines = [];
let leader = null;

const hoursWidth = (scroller) => scroller.querySelector('.timeline-hour > span')?.offsetWidth ?? 0;
const gridRooms = (scroller) => [...scroller.querySelectorAll('.timeline > .timeline-room')];

const followLeader = () => {
    const x = leader.scrollLeft + hoursWidth(leader);
    const rooms = gridRooms(leader);
    const room = rooms.findLast((candidate) => candidate.offsetLeft <= x) ?? rooms[0];
    if (!room) {
        return;
    }
    const position = Number(room.dataset.room);
    const fraction = (x - room.offsetLeft) / room.offsetWidth;

    for (const scroller of timelines) {
        if (scroller === leader) {
            continue;
        }
        const own = gridRooms(scroller);
        // The same room, or else the next one this day has.
        const target = own.find((candidate) => Number(candidate.dataset.room) >= position) ?? own.at(-1);
        if (target) {
            scroller.classList.add('is-following');
            const offset = Number(target.dataset.room) === position ? fraction * target.offsetWidth : 0;
            scroller.scrollLeft = target.offsetLeft + offset - hoursWidth(scroller);
        }
    }
};

// Once the leader stopped (and snapped), the others snap again.
let settle = null;
const settleFollowers = () => {
    if (leader) {
        followLeader();
    }
    for (const scroller of timelines) {
        scroller.classList.remove('is-following');
    }
};

for (const scroller of document.querySelectorAll('[data-timeline]')) {
    const day = scroller.closest('.timeline-day');
    const viewport = day?.querySelector('.timeline-rooms-viewport');
    if (!viewport) {
        continue;
    }
    timelines.push(scroller);
    const rooms = viewport.querySelector('.timeline-rooms');
    const bar = viewport.querySelector('.timeline-bar');

    const update = () => {
        rooms.style.transform = `translateX(${-scroller.scrollLeft}px)`;
        const hours = hoursWidth(scroller);
        const total = scroller.scrollWidth - hours;
        const shown = scroller.clientWidth - hours;
        bar.style.setProperty('--timeline-start', String(total > 0 ? scroller.scrollLeft / total : 0));
        bar.style.setProperty('--timeline-size', String(total > 0 ? Math.min(1, shown / total) : 1));
        bar.classList.toggle('is-full', shown >= total - 1);
    };

    // The day the user scrolls leads.
    const lead = () => {
        leader = scroller;
        scroller.classList.remove('is-following');
    };
    for (const type of ['pointerdown', 'touchstart', 'wheel', 'keydown']) {
        scroller.addEventListener(type, lead, { passive: true });
    }

    // Centers the visible part on the pointer; snapping then aligns a room.
    const scrollToPointer = (event) => {
        const track = bar.getBoundingClientRect();
        const ratio = (event.clientX - track.left) / track.width;
        const hours = hoursWidth(scroller);
        const total = scroller.scrollWidth - hours;
        scroller.scrollLeft = ratio * total - (scroller.clientWidth - hours) / 2;
    };
    bar.addEventListener('pointerdown', (event) => {
        lead();
        bar.setPointerCapture(event.pointerId);
        scrollToPointer(event);
    });
    bar.addEventListener('pointermove', (event) => {
        if (bar.hasPointerCapture(event.pointerId)) {
            scrollToPointer(event);
        }
    });

    scroller.addEventListener('scroll', () => {
        update();
        if (scroller === leader) {
            followLeader();
            // scrollend where supported, else a pause in scrolling.
            clearTimeout(settle);
            settle = setTimeout(settleFollowers, 'onscrollend' in window ? 1000 : 150);
        }
    }, { passive: true });
    scroller.addEventListener('scrollend', () => {
        if (scroller === leader) {
            clearTimeout(settle);
            settleFollowers();
        }
    });
    window.addEventListener('resize', update);

    viewport.hidden = false;
    day.classList.add('has-sticky-rooms');
    update();
}
