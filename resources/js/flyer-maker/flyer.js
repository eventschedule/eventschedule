/**
 * The event flyer maker's state, colours, dates and crop arithmetic (/event-flyer-maker).
 *
 * Everything here runs in the visitor's browser and nothing is sent anywhere: the page has no
 * form and no request, the photo and the logo are read from the visitor's own disk, and the work
 * is kept in localStorage under STORAGE_KEY (the pictures under IMAGE_KEY). This module touches no
 * DOM, so the page test runs it in Node; the drawing is ./render.js.
 */

export const STORAGE_KEY = 'es-flyer-maker:v1';
export const IMAGE_KEY = 'es-flyer-maker:images:v1';

export const DESIGN_IDS = ['spotlight', 'bold', 'minimal', 'retro', 'gig', 'elegant', 'festival', 'corporate'];
export const SIZE_IDS = ['square', 'story', 'landscape', 'a4', 'letter'];
export const PAIRING_IDS = ['auto', 'poster', 'grotesk', 'geometric', 'slab', 'condensed', 'classic', 'serif', 'rounded', 'marker', 'clean'];
export const PAPERS = ['a4', 'letter'];

/**
 * The four sizes the maker offers, as chips above the flyer: three for screens and Print, which is
 * drawn on the paper chosen under Design (A4 or US Letter). The state keeps the size itself
 * (SIZE_IDS), so a flyer saved before the chips opens as it was.
 */
export const CHIPS = [
    { id: 'post', label: 'Post' },
    { id: 'story', label: 'Story' },
    { id: 'wide', label: 'Wide' },
    { id: 'print', label: 'Print' },
];

/** The chip a size belongs to. */
export function chipOf(size) {
    return { square: 'post', story: 'story', landscape: 'wide', a4: 'print', letter: 'print' }[size] || 'post';
}

/** The size a chip draws: Print is the paper. */
export function sizeOf(chip, paper = 'a4') {
    return { post: 'square', story: 'story', wide: 'landscape', print: PAPERS.includes(paper) ? paper : 'a4' }[chip] || 'square';
}

/** Whether a size is the printed page (downloaded as a PDF) or a picture for a screen (a PNG). */
export function isPrint(size) {
    return size === 'a4' || size === 'letter';
}

/** The browser's language tag ('en-US'), or '' where there is none (Node, an old browser). */
export function browserLanguage() {
    try {
        return (typeof navigator !== 'undefined' && (navigator.language || '')) || '';
    } catch (e) {
        return '';
    }
}

/** US Letter where it is the paper in the shops (the United States, Canada, Mexico), A4 everywhere else. */
export function defaultPaper(lang = browserLanguage()) {
    return /^(en-US|en-CA|es-MX)$/i.test(String(lang || '')) ? 'letter' : 'a4';
}

/** The colour every flyer starts on, offered as "Default" before the swatches. */
export const DEFAULT_ACCENT = '#f05a28';

/**
 * The swatches offered after Default: five in view, the rest (`more`) behind More with Any color.
 * Any other colour can be picked.
 */
export const SWATCHES = [
    { value: '#d7263d', label: 'Red' },
    { value: '#f2b705', label: 'Sunflower' },
    { value: '#2bb673', label: 'Green' },
    { value: '#2e6be6', label: 'Blue' },
    { value: '#111111', label: 'Black' },
    { value: '#e84393', label: 'Pink', more: true },
    { value: '#0fa3b1', label: 'Teal', more: true },
    { value: '#7b4ae2', label: 'Violet', more: true },
    { value: '#efe2c6', label: 'Cream', more: true },
];

const MAX_TEXT = 160;
const MAX_LINK = 300;

/** What a first visit opens on: a filled-in flyer, so every design shows what it does. */
export function sampleState() {
    return {
        title: 'Midnight Jazz Session',
        tagline: 'Standards, new work and a late jam',
        date: nextFriday(),
        start: '20:00',
        end: '23:00',
        when: '',
        mode: 'venue',
        venue: 'The Blue Room',
        address: '214 Harbor Street',
        online: '',
        price: '$15 advance, $20 at the door',
        line: 'Doors 7:30 PM. All ages.',
        host: 'Harbor Arts Collective',
        link: '',
        qr: true,
        design: 'spotlight',
        size: 'square',
        paper: defaultPaper(),
        accent: DEFAULT_ACCENT,
        fonts: 'auto',
        lang: 'auto',
        focusX: 0.5,
        focusY: 0.5,
        zoom: 1,
    };
}

/** A blank flyer that keeps the look the visitor already chose. */
export function emptyState(previous) {
    const base = sampleState();

    return {
        ...base,
        title: '',
        tagline: '',
        date: '',
        start: '',
        end: '',
        when: '',
        mode: 'venue',
        venue: '',
        address: '',
        online: '',
        price: '',
        line: '',
        host: '',
        link: '',
        design: previous?.design || base.design,
        size: previous?.size || base.size,
        paper: previous?.paper || base.paper,
        accent: previous?.accent || base.accent,
        fonts: previous?.fonts || base.fonts,
        lang: previous?.lang || base.lang,
    };
}

/** Whether a flyer has anything of the visitor's in it (worth putting aside in Recent). */
export function hasContent(state) {
    return Boolean(state && ['title', 'tagline', 'date', 'when', 'venue', 'address', 'online', 'price', 'line', 'host', 'link']
        .some((k) => String(state[k] || '').trim()));
}

function nextFriday() {
    const d = new Date();
    d.setDate(d.getDate() + ((5 - d.getDay() + 7) % 7 || 7) + 7);

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

const str = (v, max = MAX_TEXT) => (typeof v === 'string' ? v.replace(/[\u0000-\u0008\u000B-\u001F\u007F]/g, '').slice(0, max) : '');
const oneOf = (v, list, fallback) => (list.includes(v) ? v : fallback);
const unit = (v, fallback) => (Number.isFinite(Number(v)) ? Math.min(1, Math.max(0, Number(v))) : fallback);

/** A stored flyer, made safe to use: every field present, every choice one the tool offers. */
export function cleanState(raw) {
    if (!raw || typeof raw !== 'object') {
        return null;
    }
    const base = sampleState();
    const time = (v) => (typeof v === 'string' && /^([01]\d|2[0-3]):[0-5]\d$/.test(v) ? v : '');

    return {
        title: str(raw.title),
        tagline: str(raw.tagline),
        date: typeof raw.date === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(raw.date) ? raw.date : '',
        start: time(raw.start),
        end: time(raw.end),
        when: str(raw.when),
        mode: oneOf(raw.mode, ['venue', 'online'], 'venue'),
        venue: str(raw.venue),
        address: str(raw.address),
        online: str(raw.online),
        price: str(raw.price, 80),
        line: str(raw.line),
        host: str(raw.host),
        link: str(raw.link, MAX_LINK),
        qr: raw.qr !== false,
        design: oneOf(raw.design, DESIGN_IDS, base.design),
        size: oneOf(raw.size, SIZE_IDS, base.size),
        // The paper Print draws on: the printed size itself when that is what was saved.
        paper: PAPERS.includes(raw.size) ? raw.size : oneOf(raw.paper, PAPERS, base.paper),
        accent: isHex(raw.accent) ? raw.accent.toLowerCase() : base.accent,
        fonts: oneOf(raw.fonts, PAIRING_IDS, 'auto'),
        lang: typeof raw.lang === 'string' && /^(auto|[a-z]{2}(-[A-Z]{2})?)$/.test(raw.lang) ? raw.lang : 'auto',
        focusX: unit(raw.focusX, 0.5),
        focusY: unit(raw.focusY, 0.5),
        zoom: Number.isFinite(Number(raw.zoom)) ? Math.min(3, Math.max(1, Number(raw.zoom))) : 1,
    };
}

/* ------------------------------------------------------------------ */
/* Colour                                                              */
/* ------------------------------------------------------------------ */

export function isHex(v) {
    return typeof v === 'string' && /^#[0-9a-fA-F]{6}$/.test(v);
}

export function hexToRgb(hex) {
    const n = parseInt(hex.slice(1), 16);

    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}

export function rgbToHex([r, g, b]) {
    const c = (v) => Math.round(Math.min(255, Math.max(0, v))).toString(16).padStart(2, '0');

    return `#${c(r)}${c(g)}${c(b)}`;
}

/** WCAG relative luminance, 0 (black) to 1 (white). */
export function luminance(hex) {
    const [r, g, b] = hexToRgb(hex).map((v) => {
        const s = v / 255;

        return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

export function contrast(a, b) {
    const la = luminance(a);
    const lb = luminance(b);

    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

export const INK_DARK = '#16120f';
export const INK_LIGHT = '#ffffff';

/** The text colour that reads best on a fill: near-black or white. */
export function inkOn(bg) {
    return contrast(INK_DARK, bg) >= contrast(INK_LIGHT, bg) ? INK_DARK : INK_LIGHT;
}

export function mix(a, b, t) {
    const x = hexToRgb(a);
    const y = hexToRgb(b);

    return rgbToHex(x.map((v, i) => v + (y[i] - v) * t));
}

export function toHsl(hex) {
    const [r, g, b] = hexToRgb(hex).map((v) => v / 255);
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    const l = (max + min) / 2;
    if (max === min) {
        return [0, 0, l];
    }
    const d = max - min;
    const s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
    let h;
    if (max === r) {
        h = (g - b) / d + (g < b ? 6 : 0);
    } else if (max === g) {
        h = (b - r) / d + 2;
    } else {
        h = (r - g) / d + 4;
    }

    return [h * 60, s, l];
}

export function fromHsl(h, s, l) {
    h = ((h % 360) + 360) % 360;
    const c = (1 - Math.abs(2 * l - 1)) * s;
    const x = c * (1 - Math.abs(((h / 60) % 2) - 1));
    const m = l - c / 2;
    const [r, g, b] = h < 60 ? [c, x, 0] : h < 120 ? [x, c, 0] : h < 180 ? [0, c, x] : h < 240 ? [0, x, c] : h < 300 ? [x, 0, c] : [c, 0, x];

    return rgbToHex([(r + m) * 255, (g + m) * 255, (b + m) * 255]);
}

export function shiftHue(hex, degrees, lightness = 0, saturation = 0) {
    const [h, s, l] = toHsl(hex);

    return fromHsl(h + degrees, Math.min(1, Math.max(0, s + saturation)), Math.min(1, Math.max(0, l + lightness)));
}

/**
 * The colour, moved lighter or darker along its own hue until it reads on `bg` at `min` (4.5 for
 * small text, 3 for large type and shapes). A colour that already reads is returned as it is.
 */
export function readableOn(color, bg, min = 4.5) {
    if (contrast(color, bg) >= min) {
        return color;
    }
    const [h, s, l] = toHsl(color);
    const up = luminance(bg) < 0.25;
    for (let i = 1; i <= 50; i++) {
        const next = fromHsl(h, s, Math.min(1, Math.max(0, l + (up ? i : -i) * 0.02)));
        if (contrast(next, bg) >= min) {
            return next;
        }
    }

    return up ? INK_LIGHT : INK_DARK;
}

/** The colour, darkened along its hue until its luminance is at most `max`. */
export function darkenTo(color, max) {
    if (luminance(color) <= max) {
        return color;
    }
    const [h, s, l] = toHsl(color);
    for (let i = 1; i <= 50; i++) {
        const next = fromHsl(h, s, Math.max(0, l - i * 0.02));
        if (luminance(next) <= max) {
            return next;
        }
    }

    return '#000000';
}

/**
 * How dark a black scrim has to be over a photo for white text on it to read at 4.5:1, given the
 * luminance of the brightest part of the photo under the text. A black scrim of opacity `a` leaves
 * roughly (1 - a)^2.2 of the light, and white on a background of luminance L reads at 4.5:1 while
 * L stays under 0.183 (aimed lower, below). Never below `floor`, so a dark photo still gets a visible base to sit on.
 */
export function scrimAlpha(brightest, floor = 0.35) {
    // 0.125 rather than the bare 0.183: white then reads at about 6:1, so a flyer seen small, at
    // a distance or on a dim phone is still clear, not just compliant.
    const target = 0.125;
    if (!(brightest > target)) {
        return floor;
    }
    const keep = (target / brightest) ** (1 / 2.2);

    return Math.min(0.94, Math.max(floor, 1 - keep));
}

/* ------------------------------------------------------------------ */
/* Direction and language                                              */
/* ------------------------------------------------------------------ */

const HEBREW = /[֐-׿יִ-ﭏ]/;
const ARABIC = /[؀-ۿݐ-ݿࢠ-ࣿﭐ-﷿ﹰ-﻿]/;
const STRONG_LTR = /[A-Za-zÀ-ɏͰ-ϿЀ-ӿ]/;

/** The direction of a piece of text: that of its first letter that has one. */
export function textDir(text) {
    for (const ch of String(text || '')) {
        if (HEBREW.test(ch) || ARABIC.test(ch)) {
            return 'rtl';
        }
        if (STRONG_LTR.test(ch)) {
            return 'ltr';
        }
    }

    return null;
}

/** Which script's fonts a piece of text needs: Hebrew, Arabic or the Latin-based rest. */
export function scriptOf(text) {
    const s = String(text || '');
    if (ARABIC.test(s)) {
        return 'ar';
    }
    if (HEBREW.test(s)) {
        return 'he';
    }

    return 'latin';
}

/** The flyer's direction, from its name first: a Hebrew or Arabic name lays the flyer out right to left. */
export function flyerDir(state) {
    return textDir(state.title) || textDir(state.tagline) || textDir(state.venue) || textDir(state.host) || 'ltr';
}

/**
 * The language the date and time are written in: the one chosen, or, on Automatic, Hebrew or
 * Arabic for a flyer written in it and the page's language otherwise.
 */
export function flyerLang(state, pageLang = 'en') {
    if (state.lang && state.lang !== 'auto') {
        return state.lang;
    }
    const script = scriptOf(`${state.title} ${state.tagline}`);
    if (script === 'he') {
        return 'he';
    }
    if (script === 'ar') {
        return 'ar';
    }

    return pageLang || 'en';
}

/* ------------------------------------------------------------------ */
/* Dates and times                                                     */
/* ------------------------------------------------------------------ */

function fmt(lang, options, date) {
    try {
        return new Intl.DateTimeFormat(lang, { timeZone: 'UTC', ...options }).format(date);
    } catch (e) {
        return new Intl.DateTimeFormat('en', { timeZone: 'UTC', ...options }).format(date);
    }
}

/** A typed time ("20:30") in the flyer's language, with no ":00" for a time on the hour. */
export function formatTime(value, lang) {
    const m = /^(\d{2}):(\d{2})$/.exec(value || '');
    if (!m) {
        return '';
    }
    const date = new Date(Date.UTC(2000, 0, 1, Number(m[1]), Number(m[2])));
    // "8 PM" reads as a time; a bare "20" does not, so a 24-hour clock always shows its minutes.
    let twelve = true;
    try {
        twelve = /h1[12]/.test(new Intl.DateTimeFormat(lang, { hour: 'numeric' }).resolvedOptions().hourCycle || 'h12');
    } catch (e) {
        twelve = true;
    }

    return fmt(lang, Number(m[2]) || !twelve ? { hour: 'numeric', minute: '2-digit' } : { hour: 'numeric' }, date);
}

/**
 * Everything a design may say about when: the long and short dates, the parts a design sets in
 * big type, and the time. A date the visitor wrote out themselves ("Every Friday in June")
 * replaces the picked date and times.
 */
export function whenParts(state, lang) {
    const time = [formatTime(state.start, lang), formatTime(state.end, lang)].filter(Boolean).join(' – ');
    const custom = (state.when || '').trim();
    if (custom) {
        return { custom: true, long: custom, short: custom, time: '', weekday: '', weekdayShort: '', day: '', month: '', monthShort: '', has: true };
    }
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(state.date || '');
    if (!m) {
        return { custom: false, long: '', short: '', time, weekday: '', weekdayShort: '', day: '', month: '', monthShort: '', has: Boolean(time) };
    }
    const date = new Date(Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3]), 12));

    return {
        custom: false,
        long: fmt(lang, { weekday: 'long', month: 'long', day: 'numeric' }, date),
        short: fmt(lang, { weekday: 'short', month: 'short', day: 'numeric' }, date),
        time,
        weekday: fmt(lang, { weekday: 'long' }, date),
        weekdayShort: fmt(lang, { weekday: 'short' }, date).replace(/\.$/, ''),
        day: fmt(lang, { day: 'numeric' }, date),
        month: fmt(lang, { month: 'long' }, date),
        monthShort: fmt(lang, { month: 'short' }, date).replace(/\.$/, ''),
        has: true,
    };
}

/* ------------------------------------------------------------------ */
/* Links                                                               */
/* ------------------------------------------------------------------ */

/** The link as printed: no scheme, no "www.", no trailing slash. */
export function linkLabel(link) {
    return String(link || '').trim().replace(/^https?:\/\//i, '').replace(/^www\./i, '').replace(/\/$/, '');
}

/**
 * What the QR code holds: the link as typed when it has a scheme, with https:// in front of
 * anything that looks like a web address, and nothing for text that is not one (a phone scanning
 * "@handle" would only search for it).
 */
export function qrTarget(link) {
    const s = String(link || '').trim();
    if (!s) {
        return '';
    }
    if (/^(https?:\/\/|mailto:|tel:)\S+$/i.test(s)) {
        return s;
    }
    if (/^[a-z0-9-]+(\.[a-z0-9-]+)+(:\d+)?(\/\S*)?$/i.test(s)) {
        return `https://${s}`;
    }

    return '';
}

/* ------------------------------------------------------------------ */
/* Pictures                                                            */
/* ------------------------------------------------------------------ */

/**
 * The part of an image (iw x ih) that fills a box (bw x bh) without stretching: the box's shape,
 * as large as the zoom allows, centred on the focal point (fx, fy, 0 to 1) and moved only as far
 * as it must to stay inside the image.
 */
export function coverCrop(iw, ih, bw, bh, fx = 0.5, fy = 0.5, zoom = 1) {
    const scale = Math.max(bw / iw, bh / ih) * Math.max(1, zoom);
    const sw = Math.min(iw, bw / scale);
    const sh = Math.min(ih, bh / scale);
    const sx = Math.min(iw - sw, Math.max(0, fx * iw - sw / 2));
    const sy = Math.min(ih - sh, Math.max(0, fy * ih - sh / 2));

    return { sx, sy, sw, sh };
}

/**
 * What the designs print, worked out once: the text as typed (trimmed), the date and time in
 * the flyer's language, the place or the online line, the link as printed and what its QR code
 * holds (nothing when the code is switched off or the link is not a web address).
 */
export function buildContentParts(state, pageLang = 'en') {
    const lang = flyerLang(state, pageLang);
    const online = state.mode === 'online';
    const t = (v) => String(v || '').trim();

    return {
        lang,
        dir: flyerDir(state),
        when: whenParts(state, lang),
        title: t(state.title),
        tagline: t(state.tagline),
        line: t(state.line),
        host: t(state.host),
        price: t(state.price),
        online,
        place: online ? t(state.online) : t(state.venue),
        address: online ? '' : t(state.address),
        link: linkLabel(state.link),
        qrText: state.qr ? qrTarget(state.link) : '',
    };
}

/** A file name for the download: the event's name, the design and the size, in plain letters. */
export function fileName(title, design, size, ext) {
    const slug = String(title || '')
        .normalize('NFKD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 60)
        .replace(/-+$/, '');

    return `${slug || 'event'}-flyer-${design}-${size}.${ext}`;
}

/**
 * A caption to paste beside the flyer in a post or a message: the name, when, where, the price and
 * the link (written in full, so a feed makes it a link), one to a line, in the flyer's language.
 */
export function caption(state, pageLang = 'en') {
    const C = buildContentParts({ ...state, qr: true }, pageLang);
    const when = [C.when.long, C.when.time].filter(Boolean).join(', ');
    const where = C.online ? C.place : [C.place, C.address].filter(Boolean).join(', ');
    const link = qrTarget(state.link) || String(state.link || '').trim();

    return [C.title, when, where, C.price, link].filter(Boolean).join('\n');
}
