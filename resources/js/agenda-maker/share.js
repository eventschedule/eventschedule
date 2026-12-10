/**
 * Share links for the event agenda maker: the whole agenda in the address's hash, so a link
 * carries it and no server ever sees it (a hash is not sent with the request).
 *
 *   const code = await encodeShare(state);         // 'AQF...' (base64url)
 *   location.hash = shareHash(code);               // '#a=AQF...'
 *   const state = await decodeShare(readShareHash(location.hash));
 *
 * The code is base64url of: one version byte (1), one flags byte (bit 0: the rest is
 * deflate-raw), then the agenda as JSON with short keys. Compression is used when the browser has
 * CompressionStream and it makes the code shorter; a code that says it is compressed cannot be
 * opened where DecompressionStream is missing (error `unsupported`).
 *
 * Only the fields below travel. Anything else on the state (a logo, images, a theme's uploads,
 * a future field) is left out by construction, and decodeShare() REFUSES, never repairs, a code
 * whose content is not exactly what encodeShare() writes, so a crafted link cannot put anything
 * into the page that the editor could not have typed. A field added to the state is added to
 * pack(), unpack() and the limits here in the same change, or it does not survive a share.
 */

import { LAYOUTS, MAX_DAYS, MAX_ROWS, newId } from './agenda.js';

export const SHARE_VERSION = 1;
export const SHARE_PARAM = 'a';
/** The longest code encodeShare() writes or decodeShare() reads, in characters. */
export const MAX_SHARE_LENGTH = 6000;
/** Decompressed JSON larger than this is refused (a small code cannot unpack into megabytes). */
export const MAX_JSON_BYTES = 256 * 1024;

export const LIMITS = { name: 200, title: 200, who: 200, where: 200, track: 100, note: 1000, timezone: 64, theme: 40 };

const FLAG_DEFLATE = 1;

export class ShareError extends Error {
    /**
     * @param {'too-long'|'bad-format'|'bad-version'|'invalid'|'unsupported'} code
     */
    constructor(code, message) {
        super(message);
        this.name = 'ShareError';
        this.code = code;
    }
}

/* ---------- base64url ---------- */

const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
const LOOKUP = new Map([...ALPHABET].map((c, i) => [c, i]));

export function toBase64Url(bytes) {
    let out = '';
    for (let i = 0; i < bytes.length; i += 3) {
        const n = (bytes[i] << 16) | ((bytes[i + 1] ?? 0) << 8) | (bytes[i + 2] ?? 0);
        out += ALPHABET[(n >> 18) & 63] + ALPHABET[(n >> 12) & 63];
        if (i + 1 < bytes.length) {
            out += ALPHABET[(n >> 6) & 63];
        }
        if (i + 2 < bytes.length) {
            out += ALPHABET[n & 63];
        }
    }

    return out;
}

/** @returns {Uint8Array|null} null when the text is not base64url */
export function fromBase64Url(text) {
    if (typeof text !== 'string' || !/^[A-Za-z0-9_-]*$/.test(text) || text.length % 4 === 1) {
        return null;
    }
    const bytes = new Uint8Array(Math.floor((text.length * 3) / 4));
    let j = 0;
    for (let i = 0; i < text.length; i += 4) {
        const c = [0, 1, 2, 3].map((k) => (i + k < text.length ? LOOKUP.get(text[i + k]) : 0));
        const n = (c[0] << 18) | (c[1] << 12) | (c[2] << 6) | c[3];
        bytes[j++] = (n >> 16) & 255;
        if (i + 2 < text.length) {
            bytes[j++] = (n >> 8) & 255;
        }
        if (i + 3 < text.length) {
            bytes[j++] = n & 255;
        }
    }

    return bytes.slice(0, j);
}

/* ---------- compression ---------- */

export const canCompress = () => typeof CompressionStream === 'function' && typeof Response === 'function';
const canDecompress = () => typeof DecompressionStream === 'function';

async function deflate(bytes) {
    const stream = new Blob([bytes]).stream().pipeThrough(new CompressionStream('deflate-raw'));

    return new Uint8Array(await new Response(stream).arrayBuffer());
}

async function inflate(bytes, limit) {
    const reader = new Blob([bytes]).stream().pipeThrough(new DecompressionStream('deflate-raw')).getReader();
    const chunks = [];
    let size = 0;
    for (;;) {
        const { done, value } = await reader.read();
        if (done) {
            break;
        }
        size += value.length;
        if (size > limit) {
            await reader.cancel().catch(() => {});
            throw new ShareError('invalid', 'This link unpacks to more than an agenda can hold.');
        }
        chunks.push(value);
    }
    const out = new Uint8Array(size);
    let offset = 0;
    chunks.forEach((chunk) => {
        out.set(chunk, offset);
        offset += chunk.length;
    });

    return out;
}

/* ---------- the compact form ---------- */

const minutes = (hhmm) => {
    const match = /^(\d{2}):(\d{2})$/.exec(hhmm || '');
    if (!match || Number(match[1]) > 23 || Number(match[2]) > 59) {
        return '';
    }

    return Number(match[1]) * 60 + Number(match[2]);
};
const hhmm = (value) => `${String(Math.floor(value / 60)).padStart(2, '0')}:${String(value % 60).padStart(2, '0')}`;
// Control characters a paste can carry are dropped here, since decodeShare() refuses them.
const text = (value, limit, multiline = false) => String(value ?? '')
    .replace(multiline ? /[\u0000-\u0008\u000b-\u001f\u007f]/g : /[\u0000-\u001f\u007f]/g, multiline ? '' : ' ')
    .slice(0, limit);

/**
 * The state as the short-keyed object that is serialised. Rows are arrays:
 * [day, start minutes or '', length minutes or '', title, who, where, note, track],
 * with empty values at the end left off.
 */
export function pack(state) {
    const days = Math.min(MAX_DAYS, Math.max(1, parseInt(state?.days, 10) || 1));
    const rows = (Array.isArray(state?.rows) ? state.rows : []).slice(0, MAX_ROWS).map((r) => {
        const length = /^\d{1,4}$/.test(String(r?.duration ?? '')) ? Number(r.duration) : '';
        const row = [
            Math.min(days, Math.max(1, parseInt(r?.day, 10) || 1)),
            minutes(r?.start),
            length === 0 ? '' : length,
            text(r?.title, LIMITS.title),
            text(r?.who, LIMITS.who),
            text(r?.where, LIMITS.where),
            text(r?.note, LIMITS.note, true),
            text(r?.track, LIMITS.track),
        ];
        while (row.length > 1 && row[row.length - 1] === '') {
            row.pop();
        }

        return row;
    });

    const out = { r: rows };
    if (state?.name) {
        out.n = text(state.name, LIMITS.name);
    }
    if (/^\d{4}-\d{2}-\d{2}$/.test(state?.date || '')) {
        out.d = state.date;
    }
    if (days > 1) {
        out.k = days;
    }
    const layout = LAYOUTS.indexOf(state?.layout);
    if (layout > 0) {
        out.l = layout;
    }
    if (state?.clock === '24') {
        out.c = 24;
    }
    if (typeof state?.timezone === 'string' && TIMEZONE.test(state.timezone)) {
        out.z = state.timezone;
    }
    if (typeof state?.theme === 'string' && THEME.test(state.theme)) {
        out.t = state.theme;
    }

    return out;
}

const TIMEZONE = /^[A-Za-z][A-Za-z0-9_+-]*(\/[A-Za-z0-9_+-]+){0,2}$/;
const THEME = /^[a-z0-9][a-z0-9-]{0,39}$/;
// C0 controls and DEL; a note may keep its line breaks and tabs.
const CONTROL = /[\u0000-\u0008\u000b-\u001f\u007f]/;
const CONTROL_LINE = /[\u0000-\u001f\u007f]/;

function fail(message) {
    throw new ShareError('invalid', message);
}

function checkText(value, limit, field, multiline = false) {
    if (typeof value !== 'string') {
        fail(`${field} is not text.`);
    }
    if (value.length > limit) {
        fail(`${field} is longer than ${limit} characters.`);
    }
    if ((multiline ? CONTROL : CONTROL_LINE).test(value)) {
        fail(`${field} holds control characters.`);
    }

    return value;
}

const isInt = (value, min, max) => Number.isInteger(value) && value >= min && value <= max;

/** The object pack() writes, checked to the letter and turned back into an editor state. */
export function unpack(data) {
    if (!data || typeof data !== 'object' || Array.isArray(data)) {
        fail('The link holds no agenda.');
    }
    const allowed = new Set(['r', 'n', 'd', 'k', 'l', 'c', 'z', 't']);
    Object.keys(data).forEach((key) => {
        if (!allowed.has(key)) {
            fail(`Unknown field "${key.slice(0, 20)}".`);
        }
    });

    const days = data.k === undefined ? 1 : data.k;
    if (!isInt(days, 1, MAX_DAYS)) {
        fail('The number of days is out of range.');
    }
    if (data.d !== undefined && (typeof data.d !== 'string' || !/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/.test(data.d))) {
        fail('The date is not a date.');
    }
    if (data.l !== undefined && !isInt(data.l, 0, LAYOUTS.length - 1)) {
        fail('Unknown layout.');
    }
    if (data.c !== undefined && data.c !== 24 && data.c !== 12) {
        fail('Unknown clock.');
    }
    if (data.z !== undefined && (typeof data.z !== 'string' || data.z.length > LIMITS.timezone || !TIMEZONE.test(data.z))) {
        fail('The time zone is not a time zone name.');
    }
    if (data.t !== undefined && (typeof data.t !== 'string' || !THEME.test(data.t))) {
        fail('Unknown theme.');
    }
    if (!Array.isArray(data.r) || data.r.length > MAX_ROWS) {
        fail(`An agenda has at most ${MAX_ROWS} items.`);
    }

    const rows = data.r.map((row, i) => {
        const at = `Item ${i + 1}`;
        if (!Array.isArray(row) || row.length < 1 || row.length > 8) {
            fail(`${at} is malformed.`);
        }
        const [day, start = '', length = '', title = '', who = '', where = '', note = '', track = ''] = row;
        if (!isInt(day, 1, days)) {
            fail(`${at} is on a day the agenda does not have.`);
        }
        if (start !== '' && !isInt(start, 0, 1439)) {
            fail(`${at} has an impossible start time.`);
        }
        if (length !== '' && !isInt(length, 1, 9999)) {
            fail(`${at} has an impossible length.`);
        }

        const out = {
            id: newId(),
            day,
            start: start === '' ? '' : hhmm(start),
            duration: length === '' ? '' : String(length),
            title: checkText(title, LIMITS.title, `${at}'s title`),
            who: checkText(who, LIMITS.who, `${at}'s speaker`),
            where: checkText(where, LIMITS.where, `${at}'s place`),
            note: checkText(note, LIMITS.note, `${at}'s note`, true),
        };
        const trackText = checkText(track, LIMITS.track, `${at}'s track`);
        if (trackText) {
            out.track = trackText;
        }

        return out;
    });

    const state = {
        name: data.n === undefined ? '' : checkText(data.n, LIMITS.name, 'The name'),
        date: data.d || '',
        days,
        layout: LAYOUTS[data.l || 0],
        clock: data.c === 24 ? '24' : '12',
        rows: rows.length ? rows : [{ id: newId(), day: 1, start: '', duration: '', title: '', who: '', where: '', note: '' }],
    };
    if (data.z) {
        state.timezone = data.z;
    }
    if (data.t) {
        state.theme = data.t;
    }

    return state;
}

/* ---------- the code ---------- */

/**
 * The agenda as a share code.
 *
 * @param {object} state  the editor's state (agenda.js)
 * @param {{ compress?: boolean }} [options]  compress: false forces the plain form
 * @returns {Promise<string>}
 * @throws {ShareError} `too-long` when the code would pass MAX_SHARE_LENGTH
 */
export async function encodeShare(state, options = {}) {
    const json = new TextEncoder().encode(JSON.stringify(pack(state)));
    let body = json;
    let flags = 0;

    if (options.compress !== false && canCompress()) {
        try {
            const packed = await deflate(json);
            if (packed.length < json.length) {
                body = packed;
                flags |= FLAG_DEFLATE;
            }
        } catch (e) {
            // The plain form is always a correct answer.
        }
    }

    const bytes = new Uint8Array(body.length + 2);
    bytes[0] = SHARE_VERSION;
    bytes[1] = flags;
    bytes.set(body, 2);
    const code = toBase64Url(bytes);

    if (code.length > MAX_SHARE_LENGTH) {
        throw new ShareError(
            'too-long',
            `This agenda is too long for a link (${code.length} characters, the most is ${MAX_SHARE_LENGTH}). Shorten the notes or split it into two agendas.`,
        );
    }

    return code;
}

/**
 * A share code back into an editor state, or a ShareError.
 *
 * @param {string} code  what encodeShare() wrote (the part after `#a=`)
 * @returns {Promise<object>}
 * @throws {ShareError} `too-long`, `bad-format`, `bad-version`, `unsupported` or `invalid`
 */
export async function decodeShare(code) {
    if (typeof code !== 'string' || code === '') {
        throw new ShareError('bad-format', 'The link holds no agenda.');
    }
    if (code.length > MAX_SHARE_LENGTH) {
        throw new ShareError('too-long', 'The link is longer than any agenda link.');
    }
    const bytes = fromBase64Url(code);
    if (!bytes || bytes.length < 3) {
        throw new ShareError('bad-format', 'The link is damaged or incomplete.');
    }
    if (bytes[0] !== SHARE_VERSION) {
        throw new ShareError('bad-version', 'This link was made by a newer version of the agenda maker.');
    }
    if (bytes[1] & ~FLAG_DEFLATE) {
        throw new ShareError('bad-format', 'The link is damaged or incomplete.');
    }

    let body = bytes.subarray(2);
    if (bytes[1] & FLAG_DEFLATE) {
        if (!canDecompress()) {
            throw new ShareError('unsupported', 'This browser cannot open a compressed agenda link.');
        }
        try {
            body = await inflate(body, MAX_JSON_BYTES);
        } catch (e) {
            if (e instanceof ShareError) {
                throw e;
            }
            throw new ShareError('bad-format', 'The link is damaged or incomplete.');
        }
    }
    if (body.length > MAX_JSON_BYTES) {
        throw new ShareError('invalid', 'This link holds more than an agenda can.');
    }

    let data;
    try {
        data = JSON.parse(new TextDecoder('utf-8', { fatal: true }).decode(body));
    } catch (e) {
        throw new ShareError('bad-format', 'The link is damaged or incomplete.');
    }

    return unpack(data);
}

/** '#a=<code>' */
export function shareHash(code) {
    return `#${SHARE_PARAM}=${code}`;
}

/** The code in a location hash ('#a=...', with or without '#'), or '' when there is none. */
export function readShareHash(hash) {
    const match = new RegExp(`(?:^#?|&)${SHARE_PARAM}=([A-Za-z0-9_-]*)`).exec(String(hash || ''));

    return match ? match[1] : '';
}
