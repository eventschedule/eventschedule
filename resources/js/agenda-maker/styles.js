/**
 * The agenda maker's styles: what each one is, the fonts it can be set in, and the colours worked
 * out from the one accent a visitor picks (/event-agenda-maker).
 *
 * Pure and DOM-free, so tests/Feature/EventAgendaMakerPageTest.php runs it in Node. The look of
 * each style is resources/js/agenda-maker/themes.css, keyed by `amx-t-<id>`; this file decides the
 * colours that CSS reads, so no accent a visitor can pick puts light text on a light ground or
 * dark text on a dark one: every ink is measured against the ground it sits on (WCAG contrast).
 *
 * The visitor's choices ("the look") are kept in localStorage under LOOK_KEY, beside the agenda
 * itself, and read back through cleanLook(), which accepts anything an older version stored.
 */

export const LOOK_KEY = 'es-agenda-maker:look';
export const LOOK_VERSION = 1;
export const LOGO_KEY = 'es-agenda-maker:logo';
export const BANNER_KEY = 'es-agenda-maker:banner';

/** The longest data URL a logo or a header picture may be in storage (characters). */
export const LOGO_MAX_CHARS = 300000;
export const BANNER_MAX_CHARS = 1200000;

/**
 * Each font, its folder under public/vendor/fonts (served from this site, never a font CDN) and
 * what the browser falls back to for a script the file does not cover (Hebrew, Arabic, CJK).
 */
export const FONTS = {
    'Playfair Display': { dir: 'Playfair_Display', fallback: "Georgia, 'Times New Roman', serif" },
    Lora: { dir: 'Lora', fallback: "Georgia, 'Times New Roman', serif" },
    Inter: { dir: 'Inter', fallback: "system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif" },
    Outfit: { dir: 'Outfit', fallback: "system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif" },
    'DM Sans': { dir: 'DM_Sans', fallback: "system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif" },
    Lekton: { dir: 'Lekton', fallback: "'Courier New', Courier, monospace" },
    'Bebas Neue': { dir: 'Bebas_Neue', fallback: "Impact, 'Arial Narrow', Arial, sans-serif" },
    'Archivo Black': { dir: 'Archivo_Black', fallback: "'Arial Black', Arial, sans-serif" },
    'IBM Plex Sans': { dir: 'IBM_Plex_Sans', fallback: "system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif" },
    'Great Vibes': { dir: 'Great_Vibes', fallback: "'Snell Roundhand', 'Apple Chancery', cursive" },
    'Cormorant Garamond': { dir: 'Cormorant_Garamond', fallback: "Garamond, Georgia, serif" },
    Fraunces: { dir: 'Fraunces', fallback: "Georgia, 'Times New Roman', serif" },
    'Space Grotesk': { dir: 'Space_Grotesk', fallback: "system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif" },
};

/**
 * The font pairings a visitor can pick (a heading font and a text font), beside "the style's
 * own". Four, on purpose: more is a font menu, and a font menu is how agendas end up ugly.
 */
export const FONT_PAIRS = [
    { id: 'serif', label: 'Elegant serif', display: 'Playfair Display', body: 'Lora' },
    { id: 'sans', label: 'Clean sans', display: 'Inter', body: 'Inter' },
    { id: 'friendly', label: 'Friendly', display: 'Outfit', body: 'DM Sans' },
    { id: 'mono', label: 'Typewriter', display: 'Lekton', body: 'Lekton' },
];

/** Accents offered as swatches. Any other colour can be picked with the custom picker. */
export const SWATCHES = [
    { value: '#1f4fd8', name: 'Blue' },
    { value: '#0f766e', name: 'Teal' },
    { value: '#2f7d32', name: 'Green' },
    { value: '#d92d20', name: 'Red' },
    { value: '#e8590c', name: 'Orange' },
    { value: '#8b2942', name: 'Claret' },
    { value: '#9b5c6b', name: 'Rose' },
    { value: '#1e2a3b', name: 'Ink' },
];

/**
 * The styles, in the order the gallery shows them. `header` is the header a style starts with
 * (plain or a band of the accent), `fonts` its own pairing.
 */
export const STYLES = [
    {
        id: 'modern', name: 'Modern', blurb: 'Clean sans, a bold accent rule',
        accent: '#1f4fd8', header: 'plain', fonts: { display: 'Inter', body: 'Inter' },
    },
    {
        id: 'classic', name: 'Classic', blurb: 'Serif, centered and elegant',
        accent: '#8b2942', header: 'plain', fonts: { display: 'Playfair Display', body: 'Lora' },
    },
    {
        id: 'timeline', name: 'Timeline', blurb: 'A line with a dot for every item',
        accent: '#0f766e', header: 'plain', fonts: { display: 'Space Grotesk', body: 'Inter' },
    },
    {
        id: 'cards', name: 'Cards', blurb: 'Every item on its own card',
        accent: '#e8590c', header: 'plain', fonts: { display: 'Outfit', body: 'DM Sans' },
    },
    {
        id: 'poster', name: 'Bold poster', blurb: 'Big type on a block of color',
        accent: '#d92d20', header: 'band', fonts: { display: 'Bebas Neue', body: 'Inter' },
    },
    {
        id: 'mono', name: 'Minimal mono', blurb: 'Typewriter, made for a run of show',
        accent: '#1e2a3b', header: 'plain', fonts: { display: 'Lekton', body: 'Lekton' },
    },
    {
        id: 'festival', name: 'Festival', blurb: 'Playful, with a color for every item',
        accent: '#e8590c', header: 'band', fonts: { display: 'Archivo Black', body: 'DM Sans' },
    },
    {
        id: 'corporate', name: 'Corporate', blurb: 'Logo bar and quiet neutrals',
        accent: '#1f4e79', header: 'plain', fonts: { display: 'IBM Plex Sans', body: 'IBM Plex Sans' },
    },
    {
        id: 'wedding', name: 'Wedding', blurb: 'Script title, soft and centered',
        accent: '#9b5c6b', header: 'plain', fonts: { display: 'Great Vibes', body: 'Cormorant Garamond' },
    },
    {
        id: 'editorial', name: 'Editorial', blurb: 'A magazine masthead and big numbers',
        accent: '#b54708', header: 'plain', fonts: { display: 'Fraunces', body: 'IBM Plex Sans' },
    },
];

export const STYLE_IDS = STYLES.map((s) => s.id);
export const HEADERS = ['style', 'plain', 'band', 'image'];
export const PAPERS = {
    a4: { label: 'A4', width: 794, height: 1123, css: 'A4' },
    letter: { label: 'US Letter', width: 816, height: 1056, css: 'letter' },
};

/** Picture sizes for the image download, in CSS pixels at the scale they are drawn. */
export const IMAGE_FORMATS = {
    page: { label: 'Page' },
    square: { label: 'Square', width: 1080, height: 1080 },
    story: { label: 'Story', width: 1080, height: 1920 },
};

export function styleById(id) {
    return STYLES.find((s) => s.id === id) || STYLES[0];
}

/** US Letter for American English, A4 everywhere else. */
export function defaultPaper(lang = '') {
    return /^en-US$/i.test(String(lang || '')) ? 'letter' : 'a4';
}

export function defaultLook() {
    return {
        v: LOOK_VERSION,
        style: 'modern',
        accent: '',
        fonts: 'style',
        header: 'style',
        paper: 'a4',
        orientation: 'portrait',
        density: 'comfortable',
        show: { end: true, who: true, where: true, note: true, track: true },
        image: 'page',
    };
}

/**
 * A stored look, field by field. Anything unknown goes back to its default, so a look saved by
 * an older version of the page (or edited by hand) still opens.
 */
export function cleanLook(raw) {
    const look = defaultLook();
    if (!raw || typeof raw !== 'object') {
        return look;
    }
    const pick = (value, allowed, fallback) => (allowed.includes(value) ? value : fallback);

    look.style = pick(raw.style, STYLE_IDS, look.style);
    look.accent = normalizeHex(raw.accent) || '';
    look.fonts = pick(raw.fonts, ['style', ...FONT_PAIRS.map((p) => p.id)], 'style');
    look.header = pick(raw.header, HEADERS, 'style');
    look.paper = pick(raw.paper, Object.keys(PAPERS), 'a4');
    look.orientation = pick(raw.orientation, ['portrait', 'landscape'], 'portrait');
    look.density = pick(raw.density, ['comfortable', 'compact'], 'comfortable');
    look.image = pick(raw.image, Object.keys(IMAGE_FORMATS), 'page');
    if (raw.show && typeof raw.show === 'object') {
        Object.keys(look.show).forEach((key) => {
            if (typeof raw.show[key] === 'boolean') {
                look.show[key] = raw.show[key];
            }
        });
    }

    return look;
}

/**
 * The style as one short word for a share link (share.js carries `state.theme`, at most 40 of
 * `a-z0-9-`): the style, then the accent when one was picked, then the font pairing when one was
 * picked, as in `poster-2f7d32-serif`. Paper, spacing and pictures stay with the browser.
 */
export function lookToTheme(look) {
    const parts = [STYLE_IDS.includes(look?.style) ? look.style : 'modern'];
    const accent = normalizeHex(look?.accent);
    if (accent) {
        parts.push(accent.slice(1));
    }
    if (FONT_PAIRS.some((p) => p.id === look?.fonts)) {
        parts.push(look.fonts);
    }

    return parts.join('-');
}

/** The look a shared theme word asks for, laid over `look`; a word it cannot read changes nothing. */
export function themeToLook(theme, look) {
    const out = cleanLook(look);
    const [style, ...rest] = String(theme || '').toLowerCase().split('-');
    if (!STYLE_IDS.includes(style)) {
        return out;
    }
    out.style = style;
    out.accent = '';
    out.fonts = 'style';
    rest.forEach((part) => {
        if (/^[0-9a-f]{6}$/.test(part)) {
            out.accent = `#${part}`;
        } else if (FONT_PAIRS.some((p) => p.id === part)) {
            out.fonts = part;
        }
    });

    return out;
}

/** A stored picture: a data URL of an image type we draw, under its size cap, or nothing. */
export function cleanPicture(value, maxChars) {
    if (typeof value !== 'string' || value.length > maxChars) {
        return '';
    }

    return /^data:image\/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$/.test(value) ? value : '';
}

export function paperSize(look) {
    const paper = PAPERS[look.paper] || PAPERS.a4;

    return look.orientation === 'landscape'
        ? { width: paper.height, height: paper.width, css: `${paper.css} landscape` }
        : { width: paper.width, height: paper.height, css: `${paper.css} portrait` };
}

export function fontPair(look) {
    const style = styleById(look.style);
    const pair = FONT_PAIRS.find((p) => p.id === look.fonts);

    return pair ? { display: pair.display, body: pair.body } : { ...style.fonts };
}

export function fontStack(family) {
    const font = FONTS[family];

    return font ? `'${family}', ${font.fallback}` : 'system-ui, sans-serif';
}

/** The header a look draws: the style's own unless the visitor chose one. */
export function headerKind(look, hasBanner) {
    const kind = look.header === 'style' ? styleById(look.style).header : look.header;

    return kind === 'image' && !hasBanner ? 'plain' : kind;
}

/* ------------------------------------------------------------------------------------------ */
/* Colour                                                                                     */
/* ------------------------------------------------------------------------------------------ */

export function normalizeHex(value) {
    const match = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(String(value ?? '').trim());
    if (!match) {
        return null;
    }
    const hex = match[1].length === 3 ? match[1].split('').map((c) => c + c).join('') : match[1];

    return `#${hex.toLowerCase()}`;
}

function rgb(hex) {
    const h = normalizeHex(hex) || '#000000';

    return [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16));
}

function toHex([r, g, b]) {
    return `#${[r, g, b].map((v) => Math.round(Math.min(255, Math.max(0, v))).toString(16).padStart(2, '0')).join('')}`;
}

export function luminance(hex) {
    const [r, g, b] = rgb(hex).map((v) => {
        const c = v / 255;

        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

export function contrast(a, b) {
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);

    return (hi + 0.05) / (lo + 0.05);
}

/** `a` moved toward `b` by `t` (0 to 1). */
export function mix(a, b, t) {
    const x = rgb(a);
    const y = rgb(b);

    return toHex(x.map((v, i) => v + (y[i] - v) * t));
}

const INK = '#15171c';
const WHITE = '#ffffff';

/**
 * Near-black or white, whichever reads better on `ground`. Pure black or white always reaches
 * 4.5:1 on any colour; the near-black does not quite, so on the few mid tones where it falls
 * short the ink is pure black.
 */
export function inkOn(ground) {
    const best = contrast(INK, ground) >= contrast(WHITE, ground) ? INK : WHITE;

    return contrast(best, ground) >= 4.5 ? best : '#000000';
}

/**
 * The accent as a colour for text and thin lines on `ground`: the accent itself when it reads,
 * otherwise moved toward black (or, on a dark ground, toward white) until it reaches `min`.
 */
export function readableOn(color, ground, min = 4.5) {
    const toward = luminance(ground) > 0.4 ? '#000000' : '#ffffff';
    let out = normalizeHex(color) || INK;
    for (let i = 1; i <= 20 && contrast(out, ground) < min; i++) {
        out = mix(color, toward, i / 20);
    }

    return out;
}

function hsl(hex) {
    const [r, g, b] = rgb(hex).map((v) => v / 255);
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

function fromHsl(h, s, l) {
    const k = (n) => (n + h / 30) % 12;
    const a = s * Math.min(l, 1 - l);
    const f = (n) => l - a * Math.max(-1, Math.min(k(n) - 3, Math.min(9 - k(n), 1)));

    return toHex([f(0) * 255, f(8) * 255, f(4) * 255]);
}

/**
 * Four fills for the Festival style: the accent and three turns of the colour wheel from it, each
 * with the ink that reads on it.
 */
export function festivalPalette(accent) {
    const [h, s, l] = hsl(accent);
    // Turns of the wheel that sit well together, held to a saturation and lightness that read as
    // paint rather than neon.
    const sat = s > 0.08 ? Math.min(0.68, Math.max(0.5, s)) : s;
    const light = Math.min(0.56, Math.max(0.46, l));

    // A grey accent gives greys, stepped in lightness so the items still tell apart.
    const greys = [0, 0.16, -0.14, 0.3];

    return [0, 35, 190, 325].map((turn, i) => {
        const fill = i === 0
            ? normalizeHex(accent)
            : fromHsl((h + turn) % 360, sat, s > 0.08 ? light : Math.min(0.85, Math.max(0.2, l + greys[i])));

        return { fill, ink: inkOn(fill), soft: mix(fill, WHITE, 0.86), line: readableOn(fill, WHITE, 3) };
    });
}

/**
 * Every colour the paper uses, as CSS custom properties. The paper ground is the style's own
 * (white, or a warm white for the serif styles), and each ink is checked against what it sits on.
 */
export function lookVars(look) {
    const style = styleById(look.style);
    const accent = normalizeHex(look.accent) || style.accent;
    const paper = { classic: '#fffdf8', wedding: '#fffaf7' }[style.id] || WHITE;
    const fonts = fontPair(look);
    const soft = mix(accent, WHITE, 0.9);
    const vars = {
        '--am-accent': accent,
        '--am-paper': paper,
        '--am-accent-ink': readableOn(accent, paper),
        '--am-accent-ink-soft': readableOn(accent, soft),
        '--am-on-accent': inkOn(accent),
        '--am-accent-soft': soft,
        '--am-accent-line': readableOn(accent, paper, 3),
        '--am-display': fontStack(fonts.display),
        '--am-body': fontStack(fonts.body),
    };
    festivalPalette(accent).forEach((p, i) => {
        vars[`--am-c${i}`] = p.fill;
        vars[`--am-c${i}-ink`] = p.ink;
        vars[`--am-c${i}-soft`] = p.soft;
        vars[`--am-c${i}-line`] = p.line;
    });

    return vars;
}

/** The font families a look draws with, for loading them and for putting them in a picture. */
export function lookFamilies(look) {
    const fonts = fontPair(look);
    const style = styleById(look.style);
    // The wedding style keeps its serif for small text even under another pairing's heading.
    const families = [fonts.display, fonts.body];
    if (style.id === 'wedding' && look.fonts === 'style') {
        families.push('Cormorant Garamond');
    }

    return [...new Set(families)].filter((f) => FONTS[f]);
}

/** Every family any style or pairing uses (the gallery draws all of them at once). */
export function allFamilies() {
    return Object.keys(FONTS);
}

const RTL = /[֐-ࣿיִ-﷿ﹰ-﻿]/;
const LTR = /[A-Za-zÀ-ɏͰ-ϿЀ-ӿ]/;

/**
 * The direction the paper is laid out in: right to left when the event's name (or, failing that,
 * most item titles) starts in a right-to-left script, so a Hebrew or Arabic agenda reads from
 * the right with its times on the right.
 */
export function paperDirection(state) {
    const first = (text) => {
        for (const ch of String(text || '')) {
            if (RTL.test(ch)) {
                return 'rtl';
            }
            if (LTR.test(ch)) {
                return 'ltr';
            }
        }

        return null;
    };
    const fromName = first(state.name);
    if (fromName) {
        return fromName;
    }
    let rtl = 0;
    let ltr = 0;
    (state.rows || []).forEach((r) => {
        const d = first(r.title);
        if (d === 'rtl') {
            rtl += 1;
        } else if (d === 'ltr') {
            ltr += 1;
        }
    });

    return rtl > ltr ? 'rtl' : 'ltr';
}
