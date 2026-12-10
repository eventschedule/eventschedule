/**
 * The event agenda maker's arithmetic and its three outputs (/event-agenda-maker).
 *
 * Everything here runs in the visitor's browser and nothing is sent anywhere: the page has no
 * form and no request, and the work is kept in localStorage under STORAGE_KEY.
 *
 * Times are minutes after midnight on the row's own day. A row with no start time follows on
 * from the end of the row above it on the same day, so a visitor can type 9:00 once and give
 * every other row a length. A run of show that goes past midnight keeps counting (1500 is 1:00
 * the next morning), and the calendar file moves those rows to the next date.
 */

export const STORAGE_KEY = 'es-agenda-maker:v1';
export const MAX_DAYS = 14;
export const MAX_ROWS = 150;
export const LAYOUTS = ['agenda', 'itinerary', 'runofshow', 'grid'];

/**
 * What a saved agenda carries. 1 had no `version` field and no track on a row; cleanState() reads
 * either, so an agenda saved before tracks opens as it was.
 */
export const STATE_VERSION = 2;

let counter = 0;

export function newId() {
    counter += 1;

    return `r${Date.now().toString(36)}${counter}${Math.random().toString(36).slice(2, 6)}`;
}

export function blankRow(day = 1) {
    return { id: newId(), day, start: '', duration: '', title: '', who: '', where: '', note: '', track: '' };
}

/** What a first visit opens on: a short morning, so the preview shows what the tool does. */
export function sampleState() {
    const row = (start, duration, title, who = '', where = '', note = '') => ({
        id: newId(), day: 1, start, duration, title, who, where, note, track: '',
    });

    return {
        version: STATE_VERSION,
        name: 'Community Planning Morning',
        date: '',
        days: 1,
        layout: 'agenda',
        clock: defaultClock(),
        timezone: '',
        rows: [
            row('09:00', '30', 'Doors open, coffee and name badges', '', 'Front hall'),
            row('', '15', 'Welcome and plan for the day', 'Sam Rivera', 'Main room'),
            row('', '45', 'What the neighborhood asked for this year', 'Priya Shah', 'Main room', 'Slides on the shared drive'),
            row('', '15', 'Break'),
            row('', '60', 'Small groups: pick next year\'s three projects', 'Table hosts', 'Rooms A to C'),
            row('', '30', 'Groups report back and vote', 'Sam Rivera', 'Main room'),
        ],
    };
}

export function emptyState(previous) {
    return {
        version: STATE_VERSION,
        name: '',
        date: '',
        days: 1,
        layout: previous?.layout || 'agenda',
        clock: previous?.clock || defaultClock(),
        timezone: '',
        rows: [blankRow(1)],
    };
}

/** The browser's language tag ('en-US'), or '' where there is none (Node, an old browser). */
export function browserLanguage() {
    try {
        return (typeof navigator !== 'undefined' && (navigator.language || '')) || '';
    } catch (e) {
        return '';
    }
}

/**
 * 12 or 24 for a language tag: the 12-hour clock for American English, the 24-hour clock
 * everywhere else (most of the world writes 14:30 on an agenda). The visitor can change it.
 */
export function defaultClock(lang = browserLanguage()) {
    return /^en-US$/i.test(String(lang || '')) ? '12' : '24';
}

const clip = (value, length) => String(value ?? '').slice(0, length);

/**
 * A stored state, checked field by field. Anything that does not fit is dropped or put back to
 * its default, so a hand-edited or older entry in localStorage cannot break the page.
 */
export function cleanState(raw) {
    if (!raw || typeof raw !== 'object' || !Array.isArray(raw.rows)) {
        return null;
    }

    const days = Math.min(MAX_DAYS, Math.max(1, parseInt(raw.days, 10) || 1));
    const rows = raw.rows.slice(0, MAX_ROWS).filter((r) => r && typeof r === 'object').map((r) => ({
        id: newId(),
        day: Math.min(days, Math.max(1, parseInt(r.day, 10) || 1)),
        start: toMinutes(r.start) !== null ? r.start : '',
        duration: /^\d{1,4}$/.test(String(r.duration ?? '')) ? String(r.duration) : '',
        title: clip(r.title, 200),
        who: clip(r.who, 200),
        where: clip(r.where, 200),
        note: clip(r.note, 1000),
        track: clip(r.track, 100),
    }));

    return {
        version: STATE_VERSION,
        name: clip(raw.name, 200),
        date: /^\d{4}-\d{2}-\d{2}$/.test(raw.date) ? raw.date : '',
        days,
        layout: LAYOUTS.includes(raw.layout) ? raw.layout : 'agenda',
        clock: raw.clock === '24' ? '24' : '12',
        // An online event's time zone (IANA), or '' for an event in one place.
        timezone: typeof raw.timezone === 'string' && ZONE_NAME.test(raw.timezone) ? raw.timezone : '',
        rows: rows.length ? rows : [blankRow(1)],
    };
}

/** The shape of an IANA zone name (share.js accepts the same); whether the browser knows it is asked where it is used. */
export const ZONE_NAME = /^[A-Za-z][A-Za-z0-9_+-]*(\/[A-Za-z0-9_+-]+){0,2}$/;

export function toMinutes(hhmm) {
    if (!/^\d{2}:\d{2}$/.test(hhmm || '')) {
        return null;
    }
    const [h, m] = hhmm.split(':').map(Number);

    return h > 23 || m > 59 ? null : h * 60 + m;
}

export function formatTime(minutes, clock) {
    if (minutes === null || minutes === undefined) {
        return '';
    }
    const inDay = ((minutes % 1440) + 1440) % 1440;
    const h = Math.floor(inDay / 60);
    const m = String(inDay % 60).padStart(2, '0');

    if (clock === '24') {
        return `${String(h).padStart(2, '0')}:${m}`;
    }

    return `${h % 12 === 0 ? 12 : h % 12}:${m} ${h < 12 ? 'AM' : 'PM'}`;
}

export function formatLength(duration) {
    const total = parseInt(duration, 10);
    if (!total) {
        return '';
    }
    const h = Math.floor(total / 60);
    const m = total % 60;
    if (!h) {
        return `${m} min`;
    }

    return m ? `${h} h ${m} min` : `${h} h`;
}

/** The date of day N (1-based) of an event that starts on `date` (YYYY-MM-DD), as a local Date. */
export function dayDate(date, day) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(date || '')) {
        return null;
    }
    const [y, mo, d] = date.split('-').map(Number);

    return new Date(y, mo - 1, d + (day - 1));
}

export function formatDate(dateObj, locale, long = true) {
    if (!dateObj) {
        return '';
    }
    const options = long
        ? { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }
        : { weekday: 'long', month: 'long', day: 'numeric' };

    return dateObj.toLocaleDateString(locale || 'en', options);
}

/**
 * Every row with its times worked out, in the order the visitor put them, grouped by day.
 * `startAuto` marks a start time that was carried on from the row above rather than typed.
 */
export function resolve(state) {
    const days = Math.min(MAX_DAYS, Math.max(1, parseInt(state.days, 10) || 1));
    const groups = Array.from({ length: days }, (_, i) => ({ day: i + 1, rows: [] }));
    const cursor = {};

    state.rows.forEach((row) => {
        const day = Math.min(days, Math.max(1, parseInt(row.day, 10) || 1));
        const typed = toMinutes(row.start);
        const start = typed !== null ? typed : (cursor[day] ?? null);
        const length = parseInt(row.duration, 10) || 0;
        const end = start !== null && length > 0 ? start + length : null;
        cursor[day] = end;

        groups[day - 1].rows.push({
            ...row,
            day,
            startMin: start,
            endMin: end,
            startAuto: typed === null && start !== null,
            length,
        });
    });

    return groups;
}

export function hasContent(row) {
    return Boolean(row.title.trim() || row.who.trim() || row.where.trim() || row.note.trim() || (row.track || '').trim() || row.start || row.duration);
}

function dayHeading(state, day, locale) {
    const date = formatDate(dayDate(state.date, day), locale, false);
    if (state.days > 1) {
        return date ? `Day ${day}: ${date}` : `Day ${day}`;
    }

    return '';
}

/** The agenda as plain text, for a message, an email or a notes app. */
export function toPlainText(state, locale) {
    const lines = [];
    const groups = resolve(state);
    const time = (r) => {
        if (r.startMin === null) {
            return '';
        }

        return r.endMin !== null
            ? `${formatTime(r.startMin, state.clock)} to ${formatTime(r.endMin, state.clock)}`
            : formatTime(r.startMin, state.clock);
    };

    if (state.name.trim()) {
        lines.push(state.name.trim());
    }
    if (state.date) {
        const first = formatDate(dayDate(state.date, 1), locale);
        lines.push(state.days > 1 ? `${first} (${state.days} days)` : first);
    }

    groups.forEach((group) => {
        const rows = group.rows.filter(hasContent);
        if (!rows.length) {
            return;
        }
        lines.push('');
        const heading = dayHeading(state, group.day, locale);
        if (heading) {
            lines.push(heading.toUpperCase());
        }

        rows.forEach((r, i) => {
            const title = r.title.trim() || 'Untitled';
            if (state.layout === 'runofshow') {
                const parts = [`${i + 1}.`, formatTime(r.startMin, state.clock), r.length ? `(${formatLength(r.length)})` : '', title]
                    .filter(Boolean);
                lines.push(parts.join(' '));
            } else {
                const when = time(r);
                lines.push(when ? `${when}  ${title}` : title);
            }
            const detail = [(r.track || '').trim(), r.who.trim(), r.where.trim()].filter(Boolean).join(', ');
            if (detail) {
                lines.push(`   ${detail}`);
            }
            if (r.note.trim()) {
                r.note.trim().split(/\r?\n/).forEach((line) => lines.push(`   ${state.layout === 'runofshow' ? 'Cue: ' : ''}${line}`));
            }
        });
    });

    return lines.join('\n').trim() + '\n';
}

function icsEscape(text) {
    return String(text)
        .replace(/\\/g, '\\\\')
        .replace(/;/g, '\\;')
        .replace(/,/g, '\\,')
        .replace(/\r?\n/g, '\\n');
}

/** RFC 5545 folding: lines of at most 75 octets, continued with a space. */
function fold(line) {
    const encoder = new TextEncoder();
    if (encoder.encode(line).length <= 75) {
        return line;
    }
    const out = [];
    let current = '';
    let size = 0;
    for (const char of line) {
        const bytes = encoder.encode(char).length;
        const limit = out.length ? 74 : 75;
        if (size + bytes > limit) {
            out.push(current);
            current = '';
            size = 0;
        }
        current += char;
        size += bytes;
    }
    out.push(current);

    return out.join('\r\n ');
}

function icsStamp(dateObj, minutes) {
    const d = new Date(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate());
    d.setMinutes(minutes);
    const pad = (n) => String(n).padStart(2, '0');

    return `${d.getFullYear()}${pad(d.getMonth() + 1)}${pad(d.getDate())}T${pad(d.getHours())}${pad(d.getMinutes())}00`;
}

function utcStamp(ms) {
    return new Date(ms).toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '');
}

/**
 * The rows as a calendar file. Times are "floating" (no time zone), which is what an agenda in
 * one place means: 9:00 where the event is, whoever opens the file. An online event carries its
 * zone: give `toInstant(date, minutes, zone)` (timezone.js wallToInstant) and every time is
 * written as the exact moment in UTC, which every calendar shows in its owner's own time, with
 * the zone named in X-WR-TIMEZONE. A row with no start time cannot be placed in a calendar and is
 * left out; `count` says how many went in.
 *
 * @param {object} state
 * @param {{ toInstant?: function(string, number, string): (number|null) }} [options]
 */
export function toIcs(state, options = {}) {
    const now = new Date();
    const stamp = now.toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '');
    const lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Event Schedule//Event Agenda Maker//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
    ];
    if (state.name.trim()) {
        lines.push(`X-WR-CALNAME:${icsEscape(state.name.trim())}`);
    }
    const zone = state.timezone && typeof options.toInstant === 'function' ? state.timezone : '';
    if (zone) {
        lines.push(`X-WR-TIMEZONE:${zone}`);
    }
    const isoDay = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const when = (date, minutes) => {
        if (zone) {
            const at = options.toInstant(isoDay(date), minutes, zone);
            if (at !== null) {
                return utcStamp(at);
            }
        }

        return icsStamp(date, minutes);
    };

    let count = 0;
    resolve(state).forEach((group) => {
        const date = dayDate(state.date, group.day);
        group.rows.forEach((r) => {
            if (!date || r.startMin === null || !hasContent(r)) {
                return;
            }
            count += 1;
            const description = [r.who.trim(), r.note.trim()].filter(Boolean).join('\n');
            lines.push('BEGIN:VEVENT');
            lines.push(`UID:${r.id}-${stamp}@event-agenda-maker`);
            lines.push(`DTSTAMP:${stamp}`);
            lines.push(`DTSTART:${when(date, r.startMin)}`);
            if (r.endMin !== null) {
                lines.push(`DTEND:${when(date, r.endMin)}`);
            }
            lines.push(`SUMMARY:${icsEscape(r.title.trim() || 'Untitled')}`);
            const place = [r.where.trim(), (r.track || '').trim()].filter(Boolean).join(', ');
            if (place) {
                lines.push(`LOCATION:${icsEscape(place)}`);
            }
            if (description) {
                lines.push(`DESCRIPTION:${icsEscape(description)}`);
            }
            lines.push('END:VEVENT');
        });
    });
    lines.push('END:VCALENDAR');

    return { text: lines.map(fold).join('\r\n') + '\r\n', count };
}

export function fileName(name, extension) {
    const slug = String(name || '')
        .normalize('NFKD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 60);

    return `${slug || 'agenda'}.${extension}`;
}
