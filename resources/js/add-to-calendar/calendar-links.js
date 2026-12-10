/**
 * The add to calendar generator's links, its calendar file and its button (/add-to-calendar-generator).
 *
 * Everything here runs in the visitor's browser and nothing is sent anywhere: the page has no
 * form and no request, and the work is kept in localStorage under STORAGE_KEY. The module has no
 * DOM in it, so EventAddToCalendarPageTest runs it in Node.
 *
 * Times. A timed event is typed as a wall-clock time in an IANA time zone, and every output
 * carries the instant that wall-clock time names there: the links in UTC (Google is also told
 * the zone, as `ctz`, so the entry keeps it), and the .ics with TZID and a VTIMEZONE worked out
 * from the browser's own time zone data. A time that does not exist (inside a spring-forward
 * gap) is moved forward by the length of the gap, as calendars do, and said; a time that happens
 * twice (the hour repeated in autumn) is the first of the two. An all-day event has no zone at
 * all: it is the same dates everywhere, and every service is given dates, never times.
 */

export const STORAGE_KEY = 'es-add-to-calendar:v1';
export const MAX_TITLE = 200;
export const MAX_DESCRIPTION = 2000;
export const MAX_PLACE = 300;
/** Past this a link may be cut off by an email app, a chat app or an older browser. */
export const LONG_LINK = 2000;

export const SERVICES = [
    { id: 'google', name: 'Google Calendar' },
    { id: 'apple', name: 'Apple Calendar' },
    { id: 'outlook', name: 'Outlook.com' },
    { id: 'office', name: 'Office 365' },
    { id: 'yahoo', name: 'Yahoo Calendar' },
];

/** Button colors: each holds 4.5:1 or better for white text, and for its own text on white. */
export const COLORS = [
    { id: 'blue', name: 'Blue', base: '#2563eb', hover: '#1d4ed8' },
    { id: 'black', name: 'Black', base: '#111827', hover: '#374151' },
    { id: 'green', name: 'Green', base: '#15803d', hover: '#166534' },
    { id: 'red', name: 'Red', base: '#b91c1c', hover: '#991b1b' },
    { id: 'orange', name: 'Orange', base: '#c2410c', hover: '#9a3412' },
    { id: 'teal', name: 'Teal', base: '#0f766e', hover: '#115e59' },
];
export const STYLES = ['solid', 'outline'];
export const SHAPES = ['rounded', 'pill', 'square'];

const DAY = 86400000;
const pad = (n, size = 2) => String(n).padStart(size, '0');
const clip = (value, length) => String(value ?? '').slice(0, length);

/* ------------------------------------------------------------------------------------------ */
/* State                                                                                        */
/* ------------------------------------------------------------------------------------------ */

export function newUid() {
    try {
        if (globalThis.crypto?.randomUUID) {
            return globalThis.crypto.randomUUID();
        }
    } catch (e) {
        // Fall through to the hand-made one.
    }
    const hex = () => Math.floor(Math.random() * 0x10000).toString(16).padStart(4, '0');

    return `${hex()}${hex()}-${hex()}-4${hex().slice(1)}-a${hex().slice(1)}-${hex()}${hex()}${hex()}`;
}

/** The browser's own time zone, or UTC where it cannot say. */
export function browserZone() {
    try {
        const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;

        return zone && isValidZone(zone) ? zone : 'UTC';
    } catch (e) {
        return 'UTC';
    }
}

/** Every IANA zone this browser knows, with UTC and the given ones added when missing. */
export function zoneList(...extra) {
    let zones = [];
    try {
        zones = typeof Intl.supportedValuesOf === 'function' ? Intl.supportedValuesOf('timeZone') : [];
    } catch (e) {
        zones = [];
    }
    if (!zones.length) {
        zones = [
            'America/Los_Angeles', 'America/Denver', 'America/Chicago', 'America/New_York',
            'America/Sao_Paulo', 'Europe/London', 'Europe/Paris', 'Europe/Berlin', 'Africa/Johannesburg',
            'Asia/Jerusalem', 'Asia/Dubai', 'Asia/Kolkata', 'Asia/Singapore', 'Asia/Tokyo',
            'Australia/Sydney', 'Pacific/Auckland',
        ];
    }
    const set = new Set(zones);
    ['UTC', ...extra].forEach((zone) => {
        if (zone && isValidZone(zone)) {
            set.add(zone);
        }
    });

    return [...set].sort((a, b) => (a === 'UTC' ? -1 : b === 'UTC' ? 1 : a.localeCompare(b)));
}

function isoDate(ms) {
    const d = new Date(ms);

    return `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}`;
}

export function addDays(date, days) {
    const [y, m, d] = date.split('-').map(Number);

    return isoDate(Date.UTC(y, m - 1, d) + days * DAY);
}

/** What a first visit opens on: an evening a week or so from today, in the visitor's zone. */
export function sampleState(zone = browserZone(), today = Date.now()) {
    const date = addDays(isoDate(today), 10);

    return {
        title: 'Spring Open House',
        allDay: false,
        startDate: date,
        startTime: '18:00',
        endDate: date,
        endTime: '20:00',
        tz: zone,
        location: '12 Market Street, Springfield',
        url: '',
        description: 'Tour the new space, meet the team and stay for snacks. Free, and everyone is welcome.',
        uid: newUid(),
        button: defaultButton(),
    };
}

export function emptyState(previous) {
    return {
        title: '',
        allDay: false,
        startDate: '',
        startTime: '',
        endDate: '',
        endTime: '',
        tz: previous?.tz || browserZone(),
        location: '',
        url: '',
        description: '',
        uid: newUid(),
        button: previous?.button ? { ...previous.button } : defaultButton(),
    };
}

export function defaultButton() {
    return { label: 'Add to calendar', style: 'solid', shape: 'rounded', color: 'blue', icsUrl: '' };
}

/** A real calendar date: JavaScript would read 2026-02-30 as March 2, so it is checked both ways. */
const isDate = (v) => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(v || '')) {
        return false;
    }
    const ms = Date.parse(`${v}T00:00:00Z`);

    return !Number.isNaN(ms) && isoDate(ms) === v;
};
const isTime = (v) => /^([01]\d|2[0-3]):[0-5]\d$/.test(v || '');

/**
 * A stored state, checked field by field. Anything that does not fit is dropped or put back to
 * its default, so a hand-edited or older entry in localStorage cannot break the page.
 */
export function cleanState(raw) {
    if (!raw || typeof raw !== 'object') {
        return null;
    }
    const button = raw.button && typeof raw.button === 'object' ? raw.button : {};

    return {
        title: clip(raw.title, MAX_TITLE),
        allDay: raw.allDay === true,
        startDate: isDate(raw.startDate) ? raw.startDate : '',
        startTime: isTime(raw.startTime) ? raw.startTime : '',
        endDate: isDate(raw.endDate) ? raw.endDate : '',
        endTime: isTime(raw.endTime) ? raw.endTime : '',
        tz: typeof raw.tz === 'string' && isValidZone(raw.tz) ? raw.tz : browserZone(),
        location: clip(raw.location, MAX_PLACE),
        url: clip(raw.url, MAX_PLACE),
        description: clip(raw.description, MAX_DESCRIPTION),
        uid: typeof raw.uid === 'string' && /^[A-Za-z0-9-]{8,64}$/.test(raw.uid) ? raw.uid : newUid(),
        button: {
            label: clip(button.label, 40) || 'Add to calendar',
            style: STYLES.includes(button.style) ? button.style : 'solid',
            shape: SHAPES.includes(button.shape) ? button.shape : 'rounded',
            color: COLORS.some((c) => c.id === button.color) ? button.color : 'blue',
            icsUrl: clip(button.icsUrl, MAX_PLACE),
        },
    };
}

/* ------------------------------------------------------------------------------------------ */
/* Time zones                                                                                   */
/* ------------------------------------------------------------------------------------------ */

const formatters = new Map();

function partsFormatter(zone) {
    let formatter = formatters.get(zone);
    if (!formatter) {
        formatter = new Intl.DateTimeFormat('en-US', {
            timeZone: zone,
            hourCycle: 'h23',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
        });
        formatters.set(zone, formatter);
    }

    return formatter;
}

export function isValidZone(zone) {
    if (typeof zone !== 'string' || !zone) {
        return false;
    }
    try {
        partsFormatter(zone);

        return true;
    } catch (e) {
        return false;
    }
}

/** Minutes the zone's clocks are ahead of UTC at that instant (New York in winter: -300). */
export function zoneOffset(ms, zone) {
    const parts = {};
    partsFormatter(zone).formatToParts(new Date(ms)).forEach(({ type, value }) => {
        parts[type] = value;
    });
    const wall = Date.UTC(Number(parts.year), Number(parts.month) - 1, Number(parts.day), Number(parts.hour) % 24, Number(parts.minute), Number(parts.second));
    const whole = ms - (((ms % 1000) + 1000) % 1000);

    return Math.round((wall - whole) / 60000);
}

/**
 * The instant a wall-clock date and time names in a zone. `gap` when that time is skipped by a
 * spring-forward change (it is moved on by the gap, so 2:30 becomes 3:30), `repeated` when it
 * happens twice in autumn (the first, still on summer time, is used).
 */
export function wallToUtc(date, time, zone) {
    const [y, m, d] = date.split('-').map(Number);
    const [hh, mm] = time.split(':').map(Number);
    const wall = Date.UTC(y, m - 1, d, hh, mm);
    const before = zoneOffset(wall - DAY, zone);
    const after = zoneOffset(wall + DAY, zone);
    const fits = [...new Set([before, after])]
        .map((offset) => wall - offset * 60000)
        .filter((ms) => wall - ms === zoneOffset(ms, zone) * 60000);

    if (fits.length) {
        return { ms: Math.min(...fits), gap: false, repeated: fits.length > 1 };
    }

    return { ms: wall - before * 60000, gap: true, repeated: false };
}

/** The wall-clock time an instant is in a zone, as YYYYMMDDTHHMMSS. */
export function wallStamp(ms, zone) {
    const d = new Date(ms + zoneOffset(ms, zone) * 60000);

    return `${d.getUTCFullYear()}${pad(d.getUTCMonth() + 1)}${pad(d.getUTCDate())}T${pad(d.getUTCHours())}${pad(d.getUTCMinutes())}${pad(d.getUTCSeconds())}`;
}

export function utcStamp(ms) {
    const d = new Date(ms);

    return `${d.getUTCFullYear()}${pad(d.getUTCMonth() + 1)}${pad(d.getUTCDate())}T${pad(d.getUTCHours())}${pad(d.getUTCMinutes())}${pad(d.getUTCSeconds())}Z`;
}

export function isoUtc(ms) {
    return new Date(ms).toISOString().replace(/\.\d{3}Z$/, 'Z');
}

const dateStamp = (date) => date.replace(/-/g, '');

const isUtcZone = (zone) => ['UTC', 'Etc/UTC', 'Etc/UCT', 'Etc/Zulu', 'Etc/GMT', 'GMT', 'Etc/Universal', 'Universal', 'Zulu', 'UCT'].includes(zone);

/** An offset in minutes as iCalendar writes it: -0500, +0530, +1245. */
function offsetText(minutes) {
    const sign = minutes < 0 ? '-' : '+';
    const abs = Math.abs(minutes);

    return `${sign}${pad(Math.floor(abs / 60))}${pad(abs % 60)}`;
}

/** Offset changes in the zone between two instants, each to the minute. */
export function zoneTransitions(zone, fromMs, toMs) {
    const found = [];
    const step = 6 * 3600000;
    let t = fromMs;
    let offset = zoneOffset(t, zone);
    while (t < toMs) {
        const next = Math.min(t + step, toMs);
        const nextOffset = zoneOffset(next, zone);
        if (nextOffset !== offset) {
            let lo = t;
            let hi = next;
            while (hi - lo > 60000) {
                const mid = lo + Math.floor((hi - lo) / 120000) * 60000;
                if (zoneOffset(mid, zone) === offset) {
                    lo = mid;
                } else {
                    hi = mid;
                }
            }
            found.push({ ms: hi, from: offset, to: nextOffset });
            offset = nextOffset;
        }
        t = next;
    }

    return found;
}

/**
 * A VTIMEZONE for the zone, covering the year before the event to the day after it. RFC 5545
 * wants one for every TZID a file names; it is written from the browser's own zone data as one
 * observance per change (no RRULE), which every client reads the same way, and calendars that
 * know the zone by its IANA name (all the big ones) use their own rules for it.
 */
export function vtimezone(zone, startMs, endMs) {
    const from = Math.floor((startMs - 366 * DAY) / 60000) * 60000;
    const to = endMs + DAY;
    const changes = zoneTransitions(zone, from, to);
    const first = zoneOffset(from, zone);
    const lines = ['BEGIN:VTIMEZONE', `TZID:${zone}`];
    const observance = (kind, ms, offsetFrom, offsetTo) => {
        lines.push(`BEGIN:${kind}`);
        // The onset is local time on the clock that was running just before it.
        lines.push(`DTSTART:${utcStamp(ms + offsetFrom * 60000).slice(0, 15)}`);
        lines.push(`TZOFFSETFROM:${offsetText(offsetFrom)}`);
        lines.push(`TZOFFSETTO:${offsetText(offsetTo)}`);
        lines.push(`END:${kind}`);
    };
    const firstKind = changes.length && changes[0].to < changes[0].from ? 'DAYLIGHT' : 'STANDARD';
    observance(firstKind, from, first, first);
    changes.forEach((c) => observance(c.to > c.from ? 'DAYLIGHT' : 'STANDARD', c.ms, c.from, c.to));
    lines.push('END:VTIMEZONE');

    return lines;
}

/* ------------------------------------------------------------------------------------------ */
/* The event                                                                                    */
/* ------------------------------------------------------------------------------------------ */

/** A link typed without its scheme gets https://; anything that is not a web address is null. */
export function cleanUrl(value) {
    const text = String(value ?? '').trim();
    if (!text) {
        return '';
    }
    const withScheme = /^[a-z][a-z0-9+.-]*:/i.test(text) ? text : `https://${text}`;
    try {
        const url = new URL(withScheme);
        if ((url.protocol === 'https:' || url.protocol === 'http:') && url.hostname.includes('.') && !/\s/.test(text)) {
            return url.href;
        }
    } catch (e) {
        // Not an address.
    }

    return null;
}

/**
 * The state read as an event every output can use, or the reasons it cannot be one yet.
 * `errors` and `notes` are [{ field, message }].
 */
export function resolveEvent(state) {
    const errors = [];
    const notes = [];
    const title = String(state.title ?? '').trim();
    const description = String(state.description ?? '').replace(/\r\n?/g, '\n').trim();
    const location = String(state.location ?? '').trim();
    const url = cleanUrl(state.url);

    if (!title) {
        errors.push({ field: 'title', message: 'Give the event a title.' });
    }
    if (url === null) {
        errors.push({ field: 'url', message: 'The online link is not a web address. It should look like https://example.com/join.' });
    }
    if (!isDate(state.startDate)) {
        errors.push({ field: 'start', message: 'Pick the start date.' });
    }

    const event = {
        title,
        description,
        location,
        url: url || '',
        allDay: Boolean(state.allDay),
        tz: state.tz,
        uid: state.uid,
    };
    // What the services are given: the place, or the link where there is no place, and the
    // description with the link added, since not every calendar shows a location as a link.
    event.where = location || event.url;
    event.details = [description, event.url ? `Join online: ${event.url}` : ''].filter(Boolean).join('\n\n');

    if (event.allDay) {
        const endDate = isDate(state.endDate) ? state.endDate : state.startDate;
        if (isDate(state.startDate)) {
            if (endDate < state.startDate) {
                errors.push({ field: 'end', message: 'The end date is before the start date.' });
            }
            event.startDate = state.startDate;
            event.endDate = endDate;
            event.endDateExclusive = addDays(endDate, 1);
        }
    } else {
        if (!isValidZone(state.tz)) {
            errors.push({ field: 'tz', message: 'Pick a time zone.' });
        }
        if (!isTime(state.startTime)) {
            errors.push({ field: 'start', message: 'Pick the start time, or make it an all-day event.' });
        }
        if (!errors.some((e) => ['start', 'tz'].includes(e.field))) {
            const start = wallToUtc(state.startDate, state.startTime, state.tz);
            let end;
            if (isTime(state.endTime)) {
                end = wallToUtc(isDate(state.endDate) ? state.endDate : state.startDate, state.endTime, state.tz);
            } else {
                end = { ms: start.ms + 3600000, gap: false, repeated: false };
                notes.push({ field: 'end', message: 'No end time, so the event is one hour long.' });
            }
            if (end.ms <= start.ms) {
                errors.push({ field: 'end', message: 'The event ends before it starts. Check the end date and time.' });
            }
            [[start, 'start', 'start'], [end, 'end', 'end']].forEach(([when, field, word]) => {
                if (when.gap) {
                    notes.push({ field, message: `The ${word} time does not exist on that day in ${state.tz}: the clocks go forward over it. Calendars will show it as ${wallStamp(when.ms, state.tz).slice(9, 11)}:${wallStamp(when.ms, state.tz).slice(11, 13)}.` });
                } else if (when.repeated) {
                    notes.push({ field, message: `The ${word} time happens twice that night in ${state.tz}, because the clocks go back. The links use the first one.` });
                }
            });
            event.startMs = start.ms;
            event.endMs = end.ms;
        }
    }

    return { ok: errors.length === 0, errors, notes, event };
}

/* ------------------------------------------------------------------------------------------ */
/* Links                                                                                        */
/* ------------------------------------------------------------------------------------------ */

/** A query string with every value encoded but the ones in `raw`, which hold only safe characters. */
function query(params, raw = []) {
    return Object.entries(params)
        .filter(([, value]) => value !== '' && value !== null && value !== undefined)
        .map(([key, value]) => `${key}=${raw.includes(key) ? value : encodeURIComponent(value)}`)
        .join('&');
}

export function googleUrl(event) {
    const dates = event.allDay
        ? `${dateStamp(event.startDate)}/${dateStamp(event.endDateExclusive)}`
        : `${utcStamp(event.startMs)}/${utcStamp(event.endMs)}`;

    return `https://calendar.google.com/calendar/render?${query({
        action: 'TEMPLATE',
        text: event.title,
        dates,
        details: event.details,
        location: event.where,
        ctz: event.allDay ? '' : event.tz,
    }, ['dates'])}`;
}

/** Outlook.com (personal accounts) or Office 365 (work and school accounts). */
export function outlookUrl(event, host = 'live') {
    const base = host === 'office' ? 'https://outlook.office.com' : 'https://outlook.live.com';

    return `${base}/calendar/0/action/compose?${query({
        allday: event.allDay ? 'true' : 'false',
        subject: event.title,
        body: event.details,
        location: event.where,
        startdt: event.allDay ? event.startDate : isoUtc(event.startMs),
        enddt: event.allDay ? event.endDateExclusive : isoUtc(event.endMs),
        path: '/calendar/action/compose',
        rru: 'addevent',
    }, ['startdt', 'enddt'])}`;
}

/** Yahoo takes an all-day event's last day as it is, not the day after it. */
export function yahooUrl(event) {
    const params = { v: '60', title: event.title };
    if (event.allDay) {
        params.st = dateStamp(event.startDate);
        params.et = dateStamp(event.endDate);
        params.dur = 'allday';
    } else {
        params.st = utcStamp(event.startMs);
        params.et = utcStamp(event.endMs);
    }
    params.desc = event.details;
    params.in_loc = event.where;

    return `https://calendar.yahoo.com/?${query(params, ['st', 'et'])}`;
}

export function links(event) {
    return {
        google: googleUrl(event),
        outlook: outlookUrl(event, 'live'),
        office: outlookUrl(event, 'office'),
        yahoo: yahooUrl(event),
    };
}

/* ------------------------------------------------------------------------------------------ */
/* The .ics file                                                                                */
/* ------------------------------------------------------------------------------------------ */

/** RFC 5545 TEXT: backslash, semicolon and comma escaped, a line break as \n, no control characters. */
export function escapeText(value) {
    return String(value ?? '')
        .replace(/\r\n?/g, '\n')
        // eslint-disable-next-line no-control-regex
        .replace(/[\u0000-\u0008\u000B-\u001F\u007F]/g, '')
        .replace(/\\/g, '\\\\')
        .replace(/;/g, '\\;')
        .replace(/,/g, '\\,')
        .replace(/\n/g, '\\n');
}

/** RFC 5545 folding: lines of at most 75 octets, continued with a space, never inside a character. */
export function fold(line) {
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

/** The event as an .ics file: CRLF line ends, folded, one VEVENT. `now` is for DTSTAMP. */
export function toIcs(event, now = Date.now()) {
    const lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Event Schedule//Add to Calendar Generator//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
    ];
    const utc = !event.allDay && isUtcZone(event.tz);
    if (!event.allDay && !utc) {
        lines.push(...vtimezone(event.tz, event.startMs, event.endMs));
    }
    lines.push('BEGIN:VEVENT');
    lines.push(`UID:${event.uid}`);
    lines.push(`DTSTAMP:${utcStamp(Math.floor(now / 1000) * 1000)}`);
    if (event.allDay) {
        lines.push(`DTSTART;VALUE=DATE:${dateStamp(event.startDate)}`);
        lines.push(`DTEND;VALUE=DATE:${dateStamp(event.endDateExclusive)}`);
    } else if (utc) {
        lines.push(`DTSTART:${utcStamp(event.startMs)}`);
        lines.push(`DTEND:${utcStamp(event.endMs)}`);
    } else {
        lines.push(`DTSTART;TZID=${event.tz}:${wallStamp(event.startMs, event.tz)}`);
        lines.push(`DTEND;TZID=${event.tz}:${wallStamp(event.endMs, event.tz)}`);
    }
    lines.push(`SUMMARY:${escapeText(event.title)}`);
    if (event.description) {
        lines.push(`DESCRIPTION:${escapeText(event.description)}`);
    }
    if (event.where) {
        lines.push(`LOCATION:${escapeText(event.where)}`);
    }
    if (event.url) {
        // A URI value, which is not TEXT and so is not escaped; cleanUrl() keeps line breaks out.
        lines.push(`URL:${event.url}`);
    }
    lines.push('END:VEVENT');
    lines.push('END:VCALENDAR');

    return `${lines.map(fold).join('\r\n')}\r\n`;
}

export function fileName(name, extension) {
    const slug = String(name || '')
        .normalize('NFKD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 60);

    return `${slug || 'event'}.${extension}`;
}

export function icsDataUri(ics) {
    return `data:text/calendar;charset=utf-8,${encodeURIComponent(ics)}`;
}

/* ------------------------------------------------------------------------------------------ */
/* What people copy                                                                             */
/* ------------------------------------------------------------------------------------------ */

export function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

/**
 * The services in menu order with their addresses. The .ics goes in only where there is an
 * address for it: the one the visitor says it will be at, or (`inline`, the web button only) the
 * file itself as a data: link.
 */
export function menuItems(event, button, ics) {
    const urls = links(event);
    const hosted = cleanUrl(button.icsUrl);
    const items = [];
    SERVICES.forEach((service) => {
        if (service.id === 'apple') {
            if (hosted) {
                items.push({ id: 'apple', name: service.name, href: hosted, file: false });
            } else if (ics) {
                items.push({ id: 'apple', name: service.name, href: icsDataUri(ics), file: true });
            }

            return;
        }
        items.push({ id: service.id, name: service.name, href: urls[service.id], file: false });
    });

    return items;
}

function colorOf(button) {
    return COLORS.find((c) => c.id === button.color) || COLORS[0];
}

function radiusOf(button) {
    return { rounded: '8px', pill: '999px', square: '2px' }[button.shape] || '8px';
}

/** A short class name unique to the event, so two buttons on one page keep their own colors. */
export function scopeClass(event, button) {
    const seed = `${event.uid}|${button.style}|${button.shape}|${button.color}`;
    let hash = 2166136261;
    for (let i = 0; i < seed.length; i++) {
        hash ^= seed.charCodeAt(i);
        hash = Math.imul(hash, 16777619);
    }

    return `atc-${(hash >>> 0).toString(36).slice(0, 6)}`;
}

/**
 * The web button: a <details> dropdown, HTML and CSS only, so it works where scripts cannot be
 * added (most site builders) and with the keyboard (Enter or Space opens it, Tab walks the menu).
 */
export function buttonHtml(event, button, ics) {
    const color = colorOf(button);
    const radius = radiusOf(button);
    const name = scopeClass(event, button);
    const solid = button.style !== 'outline';
    const label = escapeHtml(String(button.label || '').trim() || 'Add to calendar');
    const items = menuItems(event, button, ics);
    const download = fileName(event.title, 'ics');

    const css = [
        `.${name}{position:relative;display:inline-block;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;font-size:16px;line-height:1.25}`,
        `.${name} summary{display:inline-flex;align-items:center;gap:8px;padding:11px 18px;border:2px solid ${color.base};border-radius:${radius};background:${solid ? color.base : '#ffffff'};color:${solid ? '#ffffff' : color.base};font-weight:600;cursor:pointer;list-style:none;user-select:none}`,
        `.${name} summary::-webkit-details-marker{display:none}`,
        `.${name} summary:hover{background:${solid ? color.hover : '#f3f4f6'};border-color:${color.hover}}`,
        `.${name} summary:focus-visible{outline:3px solid ${color.base};outline-offset:3px}`,
        `.${name} summary svg{width:18px;height:18px;flex:none}`,
        `.${name} ul{position:absolute;z-index:1000;top:calc(100% + 6px);left:0;inset-inline-start:0;min-width:220px;margin:0;padding:6px;list-style:none;background:#ffffff;border:1px solid #e5e7eb;border-radius:10px;box-shadow:0 10px 30px rgba(17,24,39,.15)}`,
        `.${name} li{margin:0;padding:0}`,
        `.${name} a{display:block;padding:10px 12px;border-radius:6px;color:#111827;text-decoration:none;font-size:15px}`,
        `.${name} a:hover,.${name} a:focus-visible{background:#f3f4f6;outline:none}`,
    ].join('\n');

    const icon = `<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M12 14v4M10 16h4"/></svg>`;
    const rows = items.map((item) => {
        const attrs = item.file
            ? `href="${escapeHtml(item.href)}" download="${escapeHtml(download)}"`
            : `href="${escapeHtml(item.href)}" target="_blank" rel="noopener"`;

        return `    <li><a ${attrs}>${escapeHtml(item.name)}</a></li>`;
    });

    return [
        `<style>\n${css}\n</style>`,
        `<details class="${name}">`,
        `  <summary>${icon}${label}</summary>`,
        '  <ul>',
        ...rows,
        '  </ul>',
        '</details>',
    ].join('\n') + '\n';
}

/**
 * For an email: a row of links with every style inline, since mail apps drop <style>, <details>
 * and data: links. The .ics is offered only at an address the visitor gives.
 */
export function emailHtml(event, button) {
    const color = colorOf(button);
    const radius = radiusOf(button);
    const solid = button.style !== 'outline';
    const items = menuItems(event, button, null);
    const label = escapeHtml(String(button.label || '').trim() || 'Add to calendar');
    const link = (item) => `<a href="${escapeHtml(item.href)}" target="_blank" style="display:inline-block;margin:0 6px 8px 0;padding:9px 14px;border:2px solid ${color.base};border-radius:${radius};background:${solid ? color.base : '#ffffff'};color:${solid ? '#ffffff' : color.base};font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:bold;line-height:1.2;text-decoration:none;">${escapeHtml(item.name)}</a>`;

    return [
        `<p style="margin:0 0 10px;font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;color:#111827;">${label}</p>`,
        `<p style="margin:0;">${items.map(link).join('\n')}</p>`,
    ].join('\n') + '\n';
}

/** For a plain-text email, a chat message or a newsletter that takes no HTML. */
export function plainText(event, button) {
    const label = String(button.label || '').trim() || 'Add to calendar';
    const lines = [`${label}: ${event.title}`];
    menuItems(event, button, null).forEach((item) => {
        lines.push(`${item.name}: ${item.href}`);
    });

    return `${lines.join('\n')}\n`;
}

/** Every link, named, for "Copy all links". */
export function allLinksText(event, button) {
    const urls = links(event);
    const hosted = cleanUrl(button?.icsUrl);
    const lines = [event.title, ''];
    SERVICES.forEach((service) => {
        if (service.id === 'apple') {
            if (hosted) {
                lines.push(`Apple Calendar (.ics): ${hosted}`);
            }

            return;
        }
        lines.push(`${service.name}: ${urls[service.id]}`);
    });

    return `${lines.join('\n')}\n`;
}
