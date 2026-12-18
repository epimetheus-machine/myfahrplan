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
 * No attribute settling: before settling, htmx gives a swapped-in element the
 * classes of the old element with the same id, so CSS transitions can run
 * from old to new. The mark and watch buttons have ids (for the focus) and
 * transitions (Bootstrap's), so every button faded into its new look.
 */
htmx.config.attributesToSettle = [];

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
 * Theme: "system" follows the device's setting; light or dark is stored on
 * this device, because it depends on where the device is used (such as a dark
 * conference room). The inline script in base.html.twig applies it early.
 */
const themeInputs = document.querySelectorAll('input[name="theme"]');
const applyTheme = (theme) => {
    const forced = theme === 'light' || theme === 'dark';
    if (forced) {
        document.documentElement.dataset.bsTheme = theme;
    } else {
        delete document.documentElement.dataset.bsTheme;
    }
    themeInputs.forEach((input) => { input.checked = input.value === (forced ? theme : 'system'); });
};
const storedTheme = () => { try { return localStorage.getItem('theme'); } catch { return null; } };
applyTheme(storedTheme());
themeInputs.forEach((input) => {
    input.closest('fieldset').hidden = false;
    input.addEventListener('change', () => {
        try {
            if (input.value === 'system') {
                localStorage.removeItem('theme');
            } else {
                localStorage.setItem('theme', input.value);
            }
        } catch {
            // Without storage, the choice lasts until the next page.
        }
        applyTheme(input.value);
    });
});
// Keep other open tabs in step.
window.addEventListener('storage', (event) => {
    if (event.key === 'theme') {
        applyTheme(event.newValue);
    }
});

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
 * All days have the same columns, so scrolling one day sideways sets the
 * others to the same position. Days moved this way (is-synced) don't pass
 * their own scroll events on, which would push back an older position, nor
 * snap, until scrolling has stopped for a moment.
 */
const timelines = [...document.querySelectorAll('[data-timeline]')];
let settle = null;
const timeAcross = () => document.documentElement.dataset.timelineAxes === 'time';
// The sticky first column: the hours, or with time across the room names.
const hoursWidth = (scroller) => scroller.querySelector(timeAcross() ? '.timeline > .timeline-room' : '.timeline-hour > span')?.offsetWidth ?? 0;
const timelineUpdates = [];

for (const scroller of timelines) {
    const viewport = scroller.closest('.timeline-day')?.querySelector('.timeline-rooms-viewport');
    if (!viewport) {
        continue;
    }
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

    scroller.addEventListener('scroll', () => {
        update();
        if (scroller.classList.contains('is-synced')) {
            return;
        }
        for (const other of timelines) {
            if (other !== scroller) {
                other.classList.add('is-synced');
                other.scrollLeft = scroller.scrollLeft;
            }
        }
        clearTimeout(settle);
        settle = setTimeout(() => timelines.forEach((timeline) => timeline.classList.remove('is-synced')), 200);
    }, { passive: true });
    window.addEventListener('resize', update);
    timelineUpdates.push(update);

    // Centers the visible part on the pointer; snapping then aligns a room.
    const scrollToPointer = (event) => {
        const track = bar.getBoundingClientRect();
        const hours = hoursWidth(scroller);
        const total = scroller.scrollWidth - hours;
        scroller.scrollLeft = ((event.clientX - track.left) / track.width) * total - (scroller.clientWidth - hours) / 2;
    };
    bar.addEventListener('pointerdown', (event) => {
        bar.setPointerCapture(event.pointerId);
        scrollToPointer(event);
    });
    bar.addEventListener('pointermove', (event) => {
        if (bar.hasPointerCapture(event.pointerId)) {
            scrollToPointer(event);
        }
    });

    viewport.hidden = false;
    scroller.closest('.timeline-day').classList.add('has-sticky-rooms');
    update();
}

/*
 * The button in the bottom corner swaps the timeline's axes: time across,
 * a row per room. Stored on this device, like the theme; the inline script in
 * base.html.twig applies it early. With time across, the days start at the
 * current time if it is on the timeline, else at the start.
 */
const axesToggle = document.querySelector('[data-timeline-axes]');
const showAxes = (initial = false) => {
    axesToggle.setAttribute('aria-pressed', String(timeAcross()));
    // On load, a link to a talk already scrolled it into view.
    if (initial && (!timeAcross() || window.location.hash)) {
        return;
    }
    const now = document.querySelector('.timeline > .timeline-now');
    const left = timeAcross() && now ? Math.max(0, now.offsetLeft - hoursWidth(timelines[0]) - 32) : 0;
    timelines.forEach((scroller) => { scroller.scrollLeft = left; });
    timelineUpdates.forEach((update) => update());
};
if (axesToggle && timelines.length > 0) {
    axesToggle.hidden = false;
    axesToggle.addEventListener('click', () => {
        if (timeAcross()) {
            delete document.documentElement.dataset.timelineAxes;
        } else {
            document.documentElement.dataset.timelineAxes = 'time';
        }
        try {
            localStorage.setItem('timeline-axes', timeAcross() ? 'time' : 'rooms');
        } catch {
            // Without storage, the choice lasts until the next page.
        }
        showAxes();
    });
    showAxes(true);
}

/*
 * Departure board: a title too long for its line runs like the running
 * text, repeated and separated by "+++", at the same speed whatever its
 * length. Checked again whenever the line changes width. Without
 * JavaScript it ends in an ellipsis; with reduced motion it wraps.
 */
const marqueeSpeed = 50; // pixels per second
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

const runMarquee = (link) => {
    link.dataset.title ??= link.textContent.trim();
    const title = link.dataset.title;
    link.classList.remove('is-running');
    link.replaceChildren(title);
    if (reducedMotion.matches || link.scrollWidth <= link.clientWidth) {
        return;
    }

    const label = document.createElement('span');
    label.className = 'visually-hidden';
    label.textContent = title;
    const track = document.createElement('span');
    track.className = 'abfahrt-marquee';
    track.setAttribute('aria-hidden', 'true');
    for (let i = 0; i < 2; i++) {
        const copy = document.createElement('span');
        copy.textContent = `${title} +++`;
        track.append(copy);
    }
    link.replaceChildren(label, track);
    link.classList.add('is-running');
    track.style.setProperty('--abfahrt-marquee-duration', `${track.scrollWidth / 2 / marqueeSpeed}s`);
};

const marquees = document.querySelectorAll('[data-abfahrt-marquee]');
if (marquees.length > 0) {
    const observer = new ResizeObserver((entries) => entries.forEach((entry) => runMarquee(entry.target)));
    marquees.forEach((link) => observer.observe(link));
    reducedMotion.addEventListener('change', () => marquees.forEach(runMarquee));
}

/*
 * Copy buttons (templates/_copy_field.html.twig): copy the field's text and
 * show a check for a moment. The clipboard API needs HTTPS (or localhost);
 * without it, the text is selected for Ctrl+C.
 */
document.addEventListener('click', async (event) => {
    const button = event.target.closest('button[data-copy]');
    const field = button && document.getElementById(button.dataset.copy);
    if (!field) {
        return;
    }
    try {
        await navigator.clipboard.writeText(field.value);
    } catch {
        field.focus();
        field.select();

        return;
    }
    const status = document.getElementById(`${field.id}-status`);
    const icons = button.querySelectorAll('[data-copy-icon]');
    const show = (done) => {
        icons.forEach((icon) => icon.toggleAttribute('hidden', (icon.dataset.copyIcon === 'done') !== done));
        status.textContent = done ? status.dataset.done : '';
    };
    show(true);
    clearTimeout(button.copyTimer);
    button.copyTimer = setTimeout(() => show(false), 2000);
});
