/**
 * "Now and next" for the event agenda maker: what is on at a given moment, and what follows,
 * for a screen in the room or a phone in a pocket.
 *
 *   const board = nowAndNext(state, new Date());
 *   // { status, current, running, next, upcoming }
 *
 * Times come from agenda.js's resolve(), so a row that follows on from the one above it has its
 * carried start, a run of show that passes midnight continues into the next date, and a row with
 * no start time at all is skipped. Without `timezone` the agenda's times are read on the device's
 * own clock (the same "floating" reading as the calendar file); with it they are read in that
 * zone, so a viewer elsewhere still sees what is on in the room.
 */

import { hasContent, resolve } from './agenda.js';
import { isValidZone, wallToInstant } from './timezone.js';

const MINUTE = 60000;

function localInstant(date, minutes) {
    const [y, mo, d] = date.split('-').map(Number);

    return new Date(y, mo - 1, d, 0, minutes).getTime();
}

function addDays(date, days) {
    const [y, mo, d] = date.split('-').map(Number);
    const t = new Date(Date.UTC(y, mo - 1, d + days));

    return t.toISOString().slice(0, 10);
}

function todayIn(now, zone) {
    if (zone) {
        const parts = {};
        new Intl.DateTimeFormat('en-US', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit' })
            .formatToParts(now)
            .forEach((p) => {
                parts[p.type] = p.value;
            });

        return `${parts.year}-${parts.month}-${parts.day}`;
    }
    const pad = (n) => String(n).padStart(2, '0');

    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

/**
 * Every item with a start, placed in time and sorted (items that start together keep the order
 * they were typed in). An item with no length lasts until the next item of its day starts, but
 * no longer than `maxOpen` minutes (180), and the last one of a day for `openEnded` minutes (30).
 *
 * @returns {Array<object>} resolved rows (agenda.js) plus `startsAt` and `endsAt` (ms) and `open`
 *   (true when the end was not given but worked out)
 */
export function timeline(state, options = {}) {
    const zone = options.timezone && isValidZone(options.timezone) ? options.timezone : null;
    const openEnded = Number.isFinite(options.openEnded) ? Math.max(0, options.openEnded) : 30;
    const maxOpen = Number.isFinite(options.maxOpen) ? Math.max(0, options.maxOpen) : 180;
    const first = /^\d{4}-\d{2}-\d{2}$/.test(state?.date || '') ? state.date : todayIn(options.now || new Date(), zone);
    const at = (date, minutes) => (zone ? wallToInstant(date, minutes, zone) : localInstant(date, minutes));

    const items = [];
    resolve(state).forEach((group) => {
        const date = addDays(first, group.day - 1);
        const rows = group.rows.filter((r) => r.startMin !== null && hasContent(r));
        rows.forEach((row) => {
            const startsAt = at(date, row.startMin);
            items.push({ ...row, date, startsAt, endsAt: row.endMin !== null ? at(date, row.endMin) : null, open: row.endMin === null });
        });
    });

    items.forEach((item, i) => {
        item.order = i;
    });
    items.sort((a, b) => a.startsAt - b.startsAt || a.order - b.order);

    items.forEach((item) => {
        if (item.endsAt !== null) {
            return;
        }
        const following = items.find((other) => other.day === item.day && other.startsAt > item.startsAt);
        item.endsAt = following
            ? Math.min(following.startsAt, item.startsAt + maxOpen * MINUTE)
            : item.startsAt + openEnded * MINUTE;
    });

    return items;
}

/**
 * What is on at `now`, and what comes next.
 *
 * @param {object} state  the editor's state (agenda.js)
 * @param {Date} [now]
 * @param {{ timezone?: string, upcoming?: number, openEnded?: number, maxOpen?: number }} [options]
 *   `upcoming` is how many items to list after `next` (3); `openEnded` and `maxOpen` are
 *   timeline()'s. Without a date on the agenda, day 1 is
 *   taken to be today, so an undated single-day run of show still works on the day.
 * @returns {{
 *   status: 'empty'|'before'|'live'|'between'|'after',
 *   current: object|null, running: object[], next: object|null, upcoming: object[]
 * }}
 *   `running` holds every item on at `now` (parallel tracks), `current` the one that began last.
 *   Each item adds `minutesLeft` (running) or `minutesUntil` (not started) to timeline()'s fields.
 */
export function nowAndNext(state, now = new Date(), options = {}) {
    const t = now instanceof Date ? now.getTime() : Number(now);
    const items = timeline(state, { ...options, now: new Date(t) });
    const count = Number.isInteger(options.upcoming) ? Math.max(0, options.upcoming) : 3;

    if (!items.length) {
        return { status: 'empty', current: null, running: [], next: null, upcoming: [] };
    }

    const running = items
        .filter((item) => item.startsAt <= t && t < item.endsAt)
        .map((item) => ({ ...item, minutesLeft: Math.ceil((item.endsAt - t) / MINUTE) }));
    const later = items
        .filter((item) => item.startsAt > t)
        .map((item) => ({ ...item, minutesUntil: Math.ceil((item.startsAt - t) / MINUTE) }));

    let status = 'between';
    if (running.length) {
        status = 'live';
    } else if (t < items[0].startsAt) {
        status = 'before';
    } else if (!later.length) {
        status = 'after';
    }

    return {
        status,
        current: running.length ? running[running.length - 1] : null,
        running,
        next: later[0] || null,
        upcoming: later.slice(1, 1 + count),
    };
}
