/**
 * Typing times and lengths into the agenda maker's compact rows, and what the editor says about
 * a day (its span, and which items start before the one above has ended).
 *
 *   readTime('930')            // '09:30'   ('' for an empty box, null when it cannot be read)
 *   readTime('3', { after: 600, clock: '12' })  // '15:00': the afternoon, after 10:00 AM
 *   readLength('1h30')         // '90'      ('' for an empty box, null when it cannot be read)
 *   shortLength(90)            // '1 h 30'
 *   daySpan(group, clock)      // '9:00 AM to 12:15 PM, 3 h 15 min'
 *   overlaps(group)            // { rowId: rowAbove } for each item that starts before it ends
 *
 * Pure and DOM-free, so EventAgendaMakerPageTest runs it in Node.
 */

import { formatLength, formatTime } from './agenda.js';

const pad = (n) => String(n).padStart(2, '0');
const hhmm = (minutes) => `${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}`;

/**
 * A start time as a person types it: 930, 0930, 9, 9:30, 9.30, 9h30, 9:30a, 9:30 pm, 14:30,
 * 12am, noon, midnight. Without am or pm on a 12-hour clock, an hour is read as the first of its
 * two readings that is not earlier than `after` (the item above), or, with nothing above, as the
 * afternoon from 1 to 6 and the morning otherwise; on a 24-hour clock it is read as written.
 *
 * @param {string} text
 * @param {{ clock?: '12'|'24', after?: number|null }} [options]
 * @returns {string|null} 'HH:MM', '' for an empty box, null when it is not a time
 */
export function readTime(text, options = {}) {
    const s = String(text ?? '').trim().toLowerCase().replace(/\s+/g, ' ');
    if (s === '') {
        return '';
    }
    if (/^(noon|midday)$/.test(s)) {
        return '12:00';
    }
    if (s === 'midnight') {
        return '00:00';
    }

    const match = /^(\d{1,4})(?:\s*[:.h]\s*(\d{2}))?\s*(a|p|am|pm|a\.m\.|p\.m\.)?$/.exec(s);
    if (!match) {
        return null;
    }
    let h;
    let m;
    if (match[2] !== undefined) {
        if (match[1].length > 2) {
            return null;
        }
        h = Number(match[1]);
        m = Number(match[2]);
    } else if (match[1].length <= 2) {
        h = Number(match[1]);
        m = 0;
    } else {
        // 930, 0930, 1430: the last two digits are the minutes.
        h = Number(match[1].slice(0, -2));
        m = Number(match[1].slice(-2));
    }
    const mer = match[3] ? match[3][0] : '';

    if (m > 59) {
        return null;
    }
    if (mer) {
        if (h < 1 || h > 12) {
            return null;
        }

        return hhmm((h % 12 + (mer === 'p' ? 12 : 0)) * 60 + m);
    }
    if (h > 24 || (h === 24 && m > 0)) {
        return null;
    }
    if (h === 24) {
        return '00:00';
    }

    // Written past 12, with a leading zero, or on a 24-hour clock: exactly as typed.
    if (h === 0 || h > 12 || options.clock === '24' || /^0\d/.test(match[1])) {
        return hhmm(h * 60 + m);
    }

    const morning = (h % 12) * 60 + m;
    const afternoon = morning + 720;
    const after = Number.isFinite(options.after) ? ((options.after % 1440) + 1440) % 1440 : null;
    if (after !== null) {
        if (morning >= after) {
            return hhmm(morning);
        }

        return hhmm(afternoon >= after ? afternoon : morning);
    }

    return hhmm(h >= 1 && h <= 6 ? afternoon : morning);
}

/**
 * A length as a person types it: 90, 45m, 45 min, 1h, 1h30, 1h 30, 1 h 30 min, 1:30, 1.5h,
 * 2 hours. A bare number is minutes.
 *
 * @returns {string|null} minutes as text ('90'), '' for an empty box, null when it is not a length
 */
export function readLength(text) {
    const s = String(text ?? '').trim().toLowerCase().replace(/\s+/g, ' ');
    if (s === '') {
        return '';
    }
    let minutes = null;
    let match;
    if ((match = /^(\d{1,4})\s*(m|min|mins|minutes?)?\.?$/.exec(s))) {
        minutes = Number(match[1]);
    } else if ((match = /^(\d{1,2}):(\d{2})$/.exec(s))) {
        minutes = Number(match[2]) > 59 ? null : Number(match[1]) * 60 + Number(match[2]);
    } else if ((match = /^(\d{1,2}(?:[.,]\d+)?)\s*(h|hr|hrs|hours?)\.?(?:\s*(\d{1,2})\s*(m|min|mins|minutes?)?\.?)?$/.exec(s))) {
        const hours = Number(match[1].replace(',', '.'));
        const extra = match[3] ? Number(match[3]) : 0;
        minutes = extra > 59 ? null : Math.round(hours * 60) + extra;
    }
    if (minutes === null || minutes < 1 || minutes > 1440) {
        return minutes === 0 ? '' : null;
    }

    return String(minutes);
}

/** A length for a narrow box: '45 min', '1 h', '1 h 30'. */
export function shortLength(duration) {
    const total = parseInt(duration, 10);
    if (!total) {
        return '';
    }
    const h = Math.floor(total / 60);
    const m = total % 60;
    if (!h) {
        return `${m} min`;
    }

    return m ? `${h} h ${pad(m)}` : `${h} h`;
}

/** A stored start ('HH:MM') as the box shows it on the agenda's clock. */
export function showTime(start, clock) {
    if (!/^\d{2}:\d{2}$/.test(start || '')) {
        return '';
    }
    const [h, m] = start.split(':').map(Number);

    return formatTime(h * 60 + m, clock);
}

/**
 * The span of a resolved day (agenda.js resolve()): from its first start to its last end, and how
 * long that is. '' when no item on it has a time.
 */
export function daySpan(group, clock) {
    const timed = (group?.rows || []).filter((r) => r.startMin !== null);
    if (!timed.length) {
        return '';
    }
    const first = Math.min(...timed.map((r) => r.startMin));
    const ends = timed.filter((r) => r.endMin !== null).map((r) => r.endMin);
    const last = ends.length ? Math.max(...ends, first) : null;
    if (last === null || last === first) {
        return `Starts ${formatTime(first, clock)}`;
    }

    return `${formatTime(first, clock)} to ${formatTime(last, clock)}, ${formatLength(last - first)}`;
}

const sameTrack = (a, b) => {
    const x = String(a.track || '').trim().toLowerCase().replace(/\s+/g, ' ');
    const y = String(b.track || '').trim().toLowerCase().replace(/\s+/g, ' ');

    // Sessions in two different tracks run side by side on purpose; one for everyone does not.
    return x === '' || y === '' || x === y;
};

/**
 * Each item of a resolved day whose TYPED start falls inside an item above it in the list (in
 * the same track, or either for everyone), mapped to that item. An item whose start follows on
 * from the one above can never overlap it.
 *
 * @returns {Object<string, object>} row id to the row it overlaps
 */
export function overlaps(group) {
    const out = {};
    const rows = group?.rows || [];
    rows.forEach((row, i) => {
        if (row.startMin === null || row.startAuto) {
            return;
        }
        for (let j = i - 1; j >= 0; j--) {
            const above = rows[j];
            if (above.startMin !== null && above.endMin !== null && sameTrack(row, above)
                && above.startMin <= row.startMin && row.startMin < above.endMin) {
                out[row.id] = above;
                break;
            }
        }
    });

    return out;
}

