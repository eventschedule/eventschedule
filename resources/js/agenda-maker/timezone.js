/**
 * "In your time" for the event agenda maker: an agenda is written in the time zone where the
 * event happens, and a viewer somewhere else can see each item in their own.
 *
 *   const local = inYourTime(state, 'Europe/London', viewerZone());
 *   // null when there is nothing to show (same zone, or the same clock on every item);
 *   // otherwise { items: [{ id, label, dayShift, weekday, ... }], approximate, ... }
 *
 * Only the Intl API is used (no time zone data is shipped). A wall time that does not exist
 * (inside a spring-forward gap) is moved forward by the gap, and one that happens twice (a
 * fall-back hour) is taken the first time, which is what calendars do ("compatible" in Temporal).
 */

import { formatTime, resolve } from './agenda.js';

const DAY_MS = 86400000;
const formatters = new Map();

function partsFormatter(zone) {
    if (!formatters.has(zone)) {
        formatters.set(zone, new Intl.DateTimeFormat('en-US', {
            timeZone: zone,
            hourCycle: 'h23',
            year: 'numeric',
            month: 'numeric',
            day: 'numeric',
            hour: 'numeric',
            minute: 'numeric',
            second: 'numeric',
        }));
    }

    return formatters.get(zone);
}

/** True for a zone name this browser knows. */
export function isValidZone(zone) {
    if (typeof zone !== 'string' || zone === '' || zone.length > 64) {
        return false;
    }
    try {
        partsFormatter(zone);

        return true;
    } catch (e) {
        return false;
    }
}

/** The viewer's own zone, or 'UTC' when the browser will not say. */
export function viewerZone() {
    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
    } catch (e) {
        return 'UTC';
    }
}

/** The wall clock of an instant in a zone: { y, mo, d, minutes } (mo 1-12, minutes after midnight). */
export function wallClock(instantMs, zone) {
    const parts = {};
    partsFormatter(zone).formatToParts(new Date(instantMs)).forEach((p) => {
        parts[p.type] = Number(p.value);
    });

    return { y: parts.year, mo: parts.month, d: parts.day, minutes: (parts.hour % 24) * 60 + parts.minute, seconds: parts.second };
}

/** The zone's offset from UTC at an instant, in milliseconds (east positive). */
export function zoneOffset(instantMs, zone) {
    const w = wallClock(instantMs, zone);
    const asUtc = Date.UTC(w.y, w.mo - 1, w.d, 0, w.minutes, w.seconds);

    return asUtc - Math.floor(instantMs / 1000) * 1000;
}

/**
 * The instant at which a zone's clock reads the given wall time.
 *
 * @param {string} date  'YYYY-MM-DD'
 * @param {number} minutes  after midnight of that date; 1440 and more run into the next days
 * @param {string} zone  IANA name
 * @returns {number|null} milliseconds since the epoch, null for a bad date or zone
 */
export function wallToInstant(date, minutes, zone) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date || '');
    if (!match || !Number.isFinite(minutes) || !isValidZone(zone)) {
        return null;
    }
    const wall = Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]), 0, minutes);

    // Offsets either side of a possible transition; at most one lies within a day of any wall time.
    const offsets = [...new Set([zoneOffset(wall - DAY_MS, zone), zoneOffset(wall, zone), zoneOffset(wall + DAY_MS, zone)])];
    const valid = offsets
        .map((offset) => wall - offset)
        .filter((instant) => zoneOffset(instant, zone) === wall - instant)
        .sort((a, b) => a - b);
    if (valid.length) {
        return valid[0];
    }

    // Inside a gap: read the time with the offset from before the jump, which lands past it.
    return wall - zoneOffset(wall - DAY_MS, zone);
}

const isoDate = (y, mo, d) => `${String(y).padStart(4, '0')}-${String(mo).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
const dayNumber = (iso) => Date.UTC(Number(iso.slice(0, 4)), Number(iso.slice(5, 7)) - 1, Number(iso.slice(8, 10))) / DAY_MS;

function addDays(iso, days) {
    const t = new Date(Date.UTC(Number(iso.slice(0, 4)), Number(iso.slice(5, 7)) - 1, Number(iso.slice(8, 10)) + days));

    return isoDate(t.getUTCFullYear(), t.getUTCMonth() + 1, t.getUTCDate());
}

/** A short name for a zone on a date, as the viewer's locale writes it ('EDT', 'GMT+2'). */
export function zoneLabel(zone, instantMs = Date.now(), locale) {
    try {
        const part = new Intl.DateTimeFormat(locale || 'en', { timeZone: zone, timeZoneName: 'short' })
            .formatToParts(new Date(instantMs))
            .find((p) => p.type === 'timeZoneName');

        return part ? part.value : zone;
    } catch (e) {
        return zone;
    }
}

/**
 * Each item of the agenda in the viewer's time.
 *
 * @param {object} state  the editor's state (agenda.js); its `date` places the days
 * @param {string} agendaZone  where the event happens (IANA)
 * @param {string} [viewer]  the viewer's zone (IANA), the browser's own by default
 * @param {{ locale?: string, clock?: '12'|'24', referenceDate?: Date }} [options]
 *   `referenceDate` stands in for day 1 when the agenda has no date (the result is then marked
 *   `approximate`, because the offset can change with the date); `clock` defaults to the state's.
 * @returns {null|{
 *   agendaZone: string, viewerZone: string, approximate: boolean,
 *   agendaLabel: string, viewerLabel: string,
 *   items: Array<{ id: string, day: number, date: string, startMin: number, endMin: number|null,
 *                  dayShift: number, endDayShift: number, weekday: string, label: string }>
 * }}
 *   null when either zone is unknown, when the two are the same, or when every item reads the
 *   same in both (Paris and Berlin). `startMin`/`endMin` are minutes after midnight of the
 *   viewer's `date`; `dayShift` is that date's distance from the item's own day (-1, 0, 1 ...);
 *   `weekday` is the viewer's short weekday name, given only when `dayShift` is not 0.
 *   Items with no start time are left out.
 */
export function inYourTime(state, agendaZone, viewer = viewerZone(), options = {}) {
    if (!isValidZone(agendaZone) || !isValidZone(viewer) || agendaZone === viewer) {
        return null;
    }

    const locale = options.locale || 'en';
    const clock = options.clock || state?.clock || '12';
    let first = /^\d{4}-\d{2}-\d{2}$/.test(state?.date || '') ? state.date : '';
    const approximate = !first;
    if (!first) {
        const ref = options.referenceDate instanceof Date && !Number.isNaN(options.referenceDate.getTime()) ? options.referenceDate : new Date();
        const w = wallClock(ref.getTime(), agendaZone);
        first = isoDate(w.y, w.mo, w.d);
    }

    const weekday = new Intl.DateTimeFormat(locale, { timeZone: 'UTC', weekday: 'short' });
    const items = [];
    let differs = false;

    resolve(state).forEach((group) => {
        const dayDate = addDays(first, group.day - 1);
        group.rows.forEach((row) => {
            if (row.startMin === null) {
                return;
            }
            const startAt = wallToInstant(dayDate, row.startMin, agendaZone);
            const endAt = row.endMin !== null ? wallToInstant(dayDate, row.endMin, agendaZone) : null;
            const start = wallClock(startAt, viewer);
            const localDate = isoDate(start.y, start.mo, start.d);
            const dayShift = dayNumber(localDate) - dayNumber(dayDate);
            let endMin = null;
            let endDayShift = 0;
            if (endAt !== null) {
                const end = wallClock(endAt, viewer);
                endDayShift = dayNumber(isoDate(end.y, end.mo, end.d)) - dayNumber(dayDate);
                endMin = end.minutes + (endDayShift - dayShift) * 1440;
            }
            // The same offset at both ends means the same clock, whatever the zones are called.
            if (zoneOffset(startAt, viewer) !== zoneOffset(startAt, agendaZone)
                || (endAt !== null && zoneOffset(endAt, viewer) !== zoneOffset(endAt, agendaZone))) {
                differs = true;
            }

            const range = endMin !== null
                ? `${formatTime(start.minutes, clock)} to ${formatTime(endMin, clock)}`
                : formatTime(start.minutes, clock);
            items.push({
                id: row.id,
                day: group.day,
                date: localDate,
                startMin: start.minutes,
                endMin,
                dayShift,
                endDayShift,
                weekday: dayShift !== 0 ? weekday.format(new Date(dayNumber(localDate) * DAY_MS)) : '',
                label: range,
            });
        });
    });

    if (!differs) {
        return null;
    }

    const at = items.length ? wallToInstant(addDays(first, items[0].day - 1), 0, agendaZone) : Date.now();

    return {
        agendaZone,
        viewerZone: viewer,
        approximate,
        agendaLabel: zoneLabel(agendaZone, at, locale),
        viewerLabel: zoneLabel(viewer, at, locale),
        items,
    };
}
