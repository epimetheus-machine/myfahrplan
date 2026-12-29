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
import { Dialog, Range } from 'bootstrap';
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
    // A link in the dialog replaces its content: it still closes to where it was opened.
    if (!dialog.contains(link)) {
        opener = link;
    }
    htmx.ajax('GET', link.href, { source: link, target: dialog, swap: 'innerHTML' });
});

document.addEventListener('htmx:afterSwap', (event) => {
    const dialog = document.getElementById('talk-dialog');
    if (!dialog) {
        return;
    }

    // The talk was loaded: show it, with the focus returning to the link on close.
    if (event.detail.target === dialog) {
        // Already open: the link to this talk was in the dialog and is gone, so its focus moves to the top.
        if (dialog.open) {
            dialog.querySelector('.btn-close')?.focus();

            return;
        }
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
                htmx.ajax('GET', dialog.dataset.scheduleUrl, { target: `#${id}`, select: `#${id}`, swap: 'outerHTML' });
            }
        }
    }
});

// After such an update, the link that opened the dialog has been replaced:
// give the focus to the new one when the dialog closes.
document.addEventListener('hidden.bs.dialog', (event) => {
    if (event.target.id === 'talk-dialog' && opener && !opener.isConnected) {
        [...document.querySelectorAll('a[data-talk-dialog]')]
            .find((link) => link.href === opener.href && !event.target.contains(link))?.focus();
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
const timeAcross = document.querySelector('.timeline-days.is-time-across') !== null;
// The sticky first column: the hours, or with time across the room names.
const hoursWidth = (scroller) => scroller.querySelector(timeAcross ? '.timeline > .timeline-room' : '.timeline-hour > span')?.offsetWidth ?? 0;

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
 * The current time, a line on the list or the timeline: rendered where it was
 * at the request, and moved on here every minute. Every day has the line,
 * hidden unless the time is within data-now-from and data-now-to.
 */
const nowClocks = [...document.querySelectorAll('.now-clock')];
const nowDays = [...document.querySelectorAll('[data-now-from]')];
const nowJump = document.querySelector('.now-jump');

// On the timeline, evenly through the day's 5-minute slots, the first on grid line 2.
const moveTimelineLine = (day, seconds) => {
    const slot = (seconds - Number(day.dataset.nowFrom)) / 300;
    for (const grid of day.querySelectorAll('.timeline, .timeline-rooms')) {
        grid.style.setProperty('--now-line', String(Math.floor(slot) + 2));
        grid.style.setProperty('--now-offset', String(slot % 1));
    }
};

// In the list, above the first talk that hasn't started, or below the last one, as in ScheduleDay::nextRow().
const moveListMarker = (day, marker, seconds) => {
    const row = [...day.querySelectorAll('.talk-row')].find((talk) => Date.parse(talk.querySelector('.talk-time time').dateTime) / 1000 > seconds) ?? null;
    if (marker.nextElementSibling !== row) {
        marker.parentElement.insertBefore(marker, row);
    }
};

if (nowClocks.length > 0) {
    const { timeZone, nowOffset, timeUrl } = nowClocks[0].dataset;
    const format = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone });
    let timer = null;
    // How far the server's clock is ahead of the device's, in milliseconds.
    let clockOffset = 0;

    const updateNow = () => {
        clearTimeout(timer);
        const now = Date.now() + clockOffset + Number(nowOffset ?? 0) * 1000;
        const seconds = Math.floor(now / 1000);
        const [hours, minutes] = format.format(now).split(':');
        for (const clock of nowClocks) {
            clock.dateTime = new Date(now).toISOString();
            clock.firstChild.data = hours;
            clock.lastChild.data = minutes;
        }

        // Undefined before, between and after the days.
        const today = nowDays.find((day) => seconds >= Number(day.dataset.nowFrom) && seconds < Number(day.dataset.nowTo));
        for (const day of nowDays) {
            const marker = day.querySelector('.now-marker');
            for (const element of day.querySelectorAll('.now-marker, .timeline-now, .timeline-now-label')) {
                element.hidden = day !== today;
            }
            if (day === today) {
                if (marker) {
                    moveListMarker(day, marker, seconds);
                } else {
                    moveTimelineLine(day, seconds);
                }
            }
        }

        if (nowJump) {
            nowJump.hidden = !today;
        }

        // Again when the next minute starts.
        timer = setTimeout(updateNow, 60000 - (now % 60000));
    };

    /*
     * The device's clock can be wrong without showing it: with the wrong time
     * zone and the time set by hand, it looks right, but Date.now() is hours
     * off. So the time comes from the server, by the Date header of a small
     * response: the page itself may be an old copy, from a restored tab.
     * Without a connection, the last known difference stays.
     */
    const syncClock = async () => {
        try {
            const sentAt = Date.now();
            const response = await fetch(timeUrl, { method: 'HEAD', cache: 'no-store', signal: AbortSignal.timeout(10000) });
            const receivedAt = Date.now();
            const serverTime = Date.parse(response.headers.get('Date'));
            if (Number.isNaN(serverTime)) {
                return;
            }
            // The header has whole seconds: half a second later on average.
            const offset = serverTime + 500 - (sentAt + receivedAt) / 2;
            const change = Math.abs(offset - clockOffset);
            clockOffset = offset;
            updateNow();
            // The line has jumped, so the start position was wrong, too.
            if (change > 60000) {
                scrollToNow();
            }
        } catch {
            // Offline or too slow.
        }
    };

    updateNow();
    syncClock();
    // Timers stand still while the device sleeps or the page is in the background.
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            updateNow();
            syncClock();
        }
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            updateNow();
            syncClock();
        }
    });
}

/*
 * With time across (axes=time), the days start at the current time if it is
 * on the timeline, unless a link to a talk already scrolled it into view.
 */
const findNowLine = () => document.querySelector('.now-marker:not([hidden]), .timeline > .timeline-now:not([hidden])');
const nowLeft = (line) => Math.max(0, line.offsetLeft - hoursWidth(timelines[0]) - 32);
function scrollToNow() {
    const line = findNowLine();
    if (timeAcross && line && !window.location.hash) {
        timelines.forEach((scroller) => { scroller.scrollLeft = nowLeft(line); });
    }
}
scrollToNow();

/*
 * The button to the current time: its line in the middle of the screen, or
 * with time across the start of its day, scrolled sideways to the line.
 */
nowJump?.addEventListener('click', (event) => {
    const line = findNowLine();
    if (!line) {
        return;
    }
    event.preventDefault();
    const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth';
    if (timeAcross) {
        line.closest('.timeline-scroll').scrollTo({ left: nowLeft(line), behavior });
        window.scrollTo({ top: window.scrollY + line.closest('.timeline-day').getBoundingClientRect().top, behavior });
    } else {
        window.scrollTo({ top: window.scrollY + line.getBoundingClientRect().top - window.innerHeight / 2, behavior });
    }
});

/*
 * Timeline size: a slider, with a button for one step at each end, makes the
 * timeline smaller, from 5, as it
 * is rendered, down to 1, where talks are only colored boxes, or one step
 * larger, 6 (app.css, by data-size). Stored on this device, as it depends on the screen; an inline
 * script in _timeline.html.twig applies it early.
 *
 * The sizes 1 to 3 hide text, so the talk under the mouse pointer or with the
 * keyboard focus is shown in a readout next to it. On touch screens, a finger
 * held on the timeline, or at the smallest size also moved sideways, shows the
 * talks below it while it moves (sizes 1 and 2); the last one stays, to be opened.
 */
const timelineDays = document.querySelector('.timeline-days');
const sizeControl = document.querySelector('.timeline-size');
if (timelineDays && sizeControl) {
    const readout = document.getElementById('timeline-readout');
    const readoutLink = readout.querySelector('a');
    const sizeButtons = [...sizeControl.querySelectorAll('button')];
    const sizeRange = sizeControl.querySelector('input[type="range"]');
    const defaultSize = 5;
    const getSize = () => Number(timelineDays.dataset.size ?? defaultSize);
    let current = null;

    const hideReadout = () => {
        current?.classList.remove('is-current');
        current = null;
        readout.hidden = true;
    };

    const showReadout = (item, touchY = null) => {
        if (item !== current) {
            current?.classList.remove('is-current');
            current = item;
            item.classList.add('is-current');
            // The browser's own tooltip would show the title a second time.
            item.removeAttribute('title');
            const text = (selector) => item.querySelector(selector)?.textContent.replace(/\s+/g, ' ').replaceAll(' ,', ',').trim() ?? '';
            const link = item.querySelector('.timeline-title a');
            readout.querySelector('.timeline-readout-time').textContent = `${item.closest('.timeline-day').querySelector('.day-heading').dataset.short}, ${text('.timeline-time')}`;
            readoutLink.textContent = link.textContent;
            readoutLink.href = link.href;
            readout.querySelector('.timeline-readout-persons').textContent = text('.timeline-persons');
        }
        readout.hidden = false;
        readout.classList.toggle('is-touch', touchY !== null);
        if (touchY !== null) {
            // At the top, where the hand doesn't cover it, unless the finger is there.
            const atBottom = touchY < readout.offsetHeight + 48;
            readout.style.left = '';
            readout.style.top = atBottom ? 'auto' : '0.75rem';
            readout.style.bottom = atBottom ? 'calc(4.5rem + var(--whose-bar-height, 0px))' : 'auto';

            return;
        }
        const box = item.getBoundingClientRect();
        const { offsetWidth: width, offsetHeight: height } = readout;
        const below = box.bottom + 8 + height <= window.innerHeight;
        readout.style.bottom = 'auto';
        readout.style.top = `${below ? box.bottom + 8 : Math.max(8, box.top - height - 8)}px`;
        readout.style.left = `${Math.max(8, Math.min(box.left, document.documentElement.clientWidth - width - 8))}px`;
    };

    const showSize = () => {
        for (const button of sizeButtons) {
            const next = getSize() + Number(button.dataset.timelineSize);
            button.setAttribute('aria-disabled', String(next < Number(sizeRange.min) || next > Number(sizeRange.max)));
        }
    };

    const setSize = (size) => {
        hideReadout();
        // Keep the talk in the middle of the screen where it is.
        const middle = window.innerHeight / 2;
        let anchor = null;
        let nearest = Infinity;
        for (const item of timelineDays.querySelectorAll('.timeline-item')) {
            const box = item.getBoundingClientRect();
            const distance = Math.hypot((box.left + box.right - window.innerWidth) / 2, (box.top + box.bottom) / 2 - middle);
            if (distance < nearest) {
                nearest = distance;
                anchor = item;
            }
        }
        const visible = nearest < Math.max(window.innerHeight, window.innerWidth) / 2;
        const before = visible ? anchor.getBoundingClientRect() : null;
        if (size === defaultSize) {
            delete timelineDays.dataset.size;
        } else {
            timelineDays.dataset.size = String(size);
        }
        // The day headings and position bars are measured from the layout.
        window.dispatchEvent(new Event('resize'));
        if (before) {
            const scroller = anchor.closest('.timeline-scroll');
            scroller.scrollLeft += anchor.getBoundingClientRect().left - before.left;
            window.scrollBy({ top: anchor.getBoundingClientRect().top - before.top, behavior: 'instant' });
        }
        showSize();
    };

    sizeControl.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (!button || button.getAttribute('aria-disabled') === 'true') {
            return;
        }
        // As if the slider was moved, which Bootstrap listens to as well.
        sizeRange.value = String(getSize() + Number(button.dataset.timelineSize));
        sizeRange.dispatchEvent(new Event('input', { bubbles: true }));
        sizeRange.dispatchEvent(new Event('change', { bubbles: true }));
    });
    // Already while sliding.
    sizeRange.addEventListener('input', () => {
        const size = Number(sizeRange.value);
        if (size !== getSize()) {
            setSize(size);
        }
    });
    sizeRange.addEventListener('change', () => {
        try {
            localStorage.setItem('timeline-size', sizeRange.value);
        } catch {
            // Without storage, the size lasts until the next page.
        }
    });
    sizeRange.value = String(getSize());
    Range.getOrCreateInstance(sizeRange.closest('.form-range')).update();
    sizeControl.hidden = false;
    showSize();

    // Mouse and keyboard.
    timelineDays.addEventListener('pointerover', (event) => {
        const item = event.target.closest('.timeline-item');
        if (event.pointerType !== 'touch' && item && getSize() <= 3) {
            showReadout(item);
        }
    });
    timelineDays.addEventListener('pointerout', (event) => {
        if (event.pointerType !== 'touch' && !event.relatedTarget?.closest?.('.timeline-item')) {
            hideReadout();
        }
    });
    timelineDays.addEventListener('focusin', (event) => {
        const item = event.target.closest('.timeline-item');
        if (item && getSize() <= 3 && event.target.matches(':focus-visible')) {
            showReadout(item);
        }
    });
    timelineDays.addEventListener('focusout', () => {
        if (!readout.classList.contains('is-touch')) {
            hideReadout();
        }
    });
    // The mouse readout is placed next to a talk, which scrolls away from it.
    window.addEventListener('scroll', () => {
        if (!readout.classList.contains('is-touch')) {
            hideReadout();
        }
    }, { passive: true });

    // Touch: the talk nearest to the finger, as boxes can be much smaller than it.
    let touch = null;
    const nearestItem = (x, y) => {
        let found = null;
        let nearest = 32;
        for (const item of timelineDays.querySelectorAll('.timeline-item')) {
            const box = item.getBoundingClientRect();
            const distance = Math.hypot(Math.max(box.left - x, 0, x - box.right), Math.max(box.top - y, 0, y - box.bottom));
            if (distance < nearest) {
                nearest = distance;
                found = item;
            }
        }

        return found;
    };
    const slide = (x, y) => {
        touch.sliding = true;
        const item = nearestItem(x, y);
        if (item) {
            showReadout(item, y);
        }
    };
    const endTouch = () => {
        clearTimeout(touch?.timer);
        touch = null;
    };

    document.addEventListener('pointerdown', (event) => {
        if (!readout.hidden && !readout.contains(event.target)) {
            hideReadout();
        }
    });
    timelineDays.addEventListener('pointerdown', (event) => {
        endTouch();
        if (event.pointerType !== 'touch' || !event.isPrimary || getSize() > 2 || !event.target.closest('.timeline')) {
            return;
        }
        const { clientX: x, clientY: y } = event;
        touch = { x, y, sliding: false, timer: setTimeout(() => slide(x, y), 300) };
    });
    timelineDays.addEventListener('pointermove', (event) => {
        if (!touch || event.pointerType !== 'touch' || !event.isPrimary) {
            return;
        }
        const { clientX: x, clientY: y } = event;
        if (touch.sliding) {
            slide(x, y);
        } else if (Math.hypot(x - touch.x, y - touch.y) > 8) {
            clearTimeout(touch.timer);
            // At the smallest size, the browser only scrolls downwards: sideways is ours.
            if (getSize() === 1 && Math.abs(x - touch.x) > Math.abs(y - touch.y)) {
                slide(x, y);
            }
        }
    });
    // Once a finger slides over the talks, it no longer scrolls the page.
    timelineDays.addEventListener('touchmove', (event) => {
        if (touch?.sliding && event.cancelable) {
            event.preventDefault();
        }
    }, { passive: false });
    // Nor does holding it open the link's menu, or lifting it the talk.
    timelineDays.addEventListener('contextmenu', (event) => {
        if (touch) {
            event.preventDefault();
        }
    });
    timelineDays.addEventListener('touchend', (event) => {
        if (touch?.sliding && event.cancelable) {
            event.preventDefault();
        }
        endTouch();
    }, { passive: false });
    timelineDays.addEventListener('pointercancel', endTouch);
    // As if the talk itself was clicked, which also gets the focus back from the dialog.
    readoutLink.addEventListener('click', (event) => {
        const link = current?.querySelector('.timeline-title a');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }
        event.preventDefault();
        hideReadout();
        link.click();
    });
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
