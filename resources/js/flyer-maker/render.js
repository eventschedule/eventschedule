/**
 * Draws a flyer on a canvas: the eight designs, in any of the five sizes.
 *
 * One drawing serves the preview, the design thumbnails, the PNG download and the printed page,
 * so what is downloaded is what was seen. Everything is laid out in the size's own pixels
 * (1080 wide for a post, 2480 for A4 at 300 dpi) and the caller scales the context for a smaller
 * canvas. Type is fitted rather than set: each block is given a box and the largest size whose
 * lines fit it, with a title's lines balanced the way a designer breaks them.
 *
 * Text is never left to chance on a photo. Light text over a photo sits on a black scrim made
 * just dark enough, from the brightest part of the photo under the text, for white to read at
 * 4.5:1 (scrimAlpha() in ./flyer.js); every other colour is checked against what it sits on with
 * readableOn() or inkOn(). A flyer whose name is in Hebrew or Arabic is laid out right to left,
 * mirrored, with its text set in a face for that script (./fonts.js).
 */
import {
    buildContentParts, contrast, coverCrop, darkenTo, inkOn, luminance, mix, readableOn,
    scrimAlpha, scriptOf, shiftHue, textDir,
} from './flyer.js';
import { pairingFor } from './fonts.js';
import { encodeQr } from '../agenda-maker/qr.js';

export const SIZES = {
    square: { w: 1080, h: 1080, label: 'Instagram post', detail: '1080 × 1080 px' },
    story: { w: 1080, h: 1920, label: 'Story', detail: '1080 × 1920 px', safeTop: 0.11, safeBottom: 0.13 },
    landscape: { w: 1920, h: 1080, label: 'Landscape', detail: '1920 × 1080 px, for a Facebook event cover' },
    a4: { w: 2480, h: 3508, label: 'A4 print', detail: '210 × 297 mm at 300 dpi', page: 'A4' },
    letter: { w: 2550, h: 3300, label: 'US Letter print', detail: '8.5 × 11 in at 300 dpi', page: 'letter' },
};

export const DESIGNS = [
    { id: 'spotlight', label: 'Spotlight', hint: 'Your photo, full bleed' },
    { id: 'bold', label: 'Bold', hint: 'Huge type on color' },
    { id: 'minimal', label: 'Minimal', hint: 'Quiet, lots of space' },
    { id: 'retro', label: 'Retro', hint: 'Seventies sunset' },
    { id: 'gig', label: 'Gig poster', hint: 'Duotone and grain' },
    { id: 'elegant', label: 'Elegant', hint: 'Serif, framed' },
    { id: 'festival', label: 'Festival', hint: 'Bright and loud' },
    { id: 'corporate', label: 'Corporate', hint: 'Clean and clear' },
];

/* ------------------------------------------------------------------ */
/* Canvas helpers                                                      */
/* ------------------------------------------------------------------ */

function makeCanvas(w, h) {
    const c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(w));
    c.height = Math.max(1, Math.round(h));

    return c;
}

function roundRect(ctx, x, y, w, h, r) {
    const rr = Math.max(0, Math.min(r, w / 2, h / 2));
    ctx.beginPath();
    ctx.moveTo(x + rr, y);
    ctx.lineTo(x + w - rr, y);
    ctx.arcTo(x + w, y, x + w, y + rr, rr);
    ctx.lineTo(x + w, y + h - rr);
    ctx.arcTo(x + w, y + h, x + w - rr, y + h, rr);
    ctx.lineTo(x + rr, y + h);
    ctx.arcTo(x, y + h, x, y + h - rr, rr);
    ctx.lineTo(x, y + rr);
    ctx.arcTo(x, y, x + rr, y, rr);
    ctx.closePath();
}

function fillRect(ctx, x, y, w, h, color) {
    ctx.fillStyle = color;
    ctx.fillRect(x, y, w, h);
}

function rgba(hex, a) {
    const n = parseInt(hex.slice(1), 16);

    return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${a})`;
}

/** A seeded random number generator, so the grain and the halftone are the same on every draw. */
function seeded(seed) {
    let s = seed >>> 0;

    return () => {
        s = (s + 0x6d2b79f5) >>> 0;
        let t = s;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);

        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

let grainTile = null;

function grain(K, amount = 0.07) {
    const { ctx, W, H } = K;
    if (!grainTile) {
        grainTile = makeCanvas(180, 180);
        const g = grainTile.getContext('2d');
        const img = g.createImageData(180, 180);
        const rand = seeded(7);
        for (let i = 0; i < img.data.length; i += 4) {
            const v = rand() * 255;
            img.data[i] = v;
            img.data[i + 1] = v;
            img.data[i + 2] = v;
            img.data[i + 3] = 255;
        }
        g.putImageData(img, 0, 0);
    }
    ctx.save();
    ctx.globalAlpha = amount;
    ctx.globalCompositeOperation = 'overlay';
    const step = 180 * Math.max(1, K.u / 10.8);
    for (let y = 0; y < H; y += step) {
        for (let x = 0; x < W; x += step) {
            ctx.drawImage(grainTile, x, y, step, step);
        }
    }
    ctx.restore();
}

/* ------------------------------------------------------------------ */
/* Type                                                                */
/* ------------------------------------------------------------------ */

const ascentCache = new Map();

/** Forgets what was measured, after a face has loaded: until then a fallback stood in for it. */
export function resetMeasurements() {
    ascentCache.clear();
}

function fontCss(K, st, text, size) {
    const sc = scriptOf(text);
    const p = K.pairing;
    if (st.role === 'display') {
        const f = p.display[sc];

        return { sc, css: `${f.weight} ${size}px "${f.family}", "${p.display.he.family}", "${p.display.ar.family}", sans-serif` };
    }

    return { sc, css: `${st.bold ? 700 : 400} ${size}px "${p.text[sc]}", "${p.text.he}", "${p.text.ar}", sans-serif` };
}

function setFont(K, st, text, size) {
    const { ctx } = K;
    const { sc, css } = fontCss(K, st, text, size);
    ctx.font = css;
    const track = st.track && sc === 'latin' ? st.track * size : 0;
    if ('letterSpacing' in ctx) {
        ctx.letterSpacing = `${track}px`;
    }

    return { sc, css, track: 'letterSpacing' in ctx ? track : 0 };
}

/** The height from the baseline to the top of the letters, for the face in use. */
function ascent(K, css, sc, size) {
    const key = `${css}|${sc}`;
    if (!ascentCache.has(key)) {
        const sample = sc === 'he' ? 'ה' : sc === 'ar' ? 'ا' : 'H';
        const m = K.ctx.measureText(sample);
        ascentCache.set(key, (m.actualBoundingBoxAscent || size * 0.72) / size);
    }

    return ascentCache.get(key) * size;
}

function prep(K, text, st) {
    let t = String(text || '').replace(/\s+/g, ' ').trim();
    if (st.upper) {
        try {
            t = t.toLocaleUpperCase(K.C.lang);
        } catch (e) {
            t = t.toUpperCase();
        }
    }

    return t;
}

function measure(K, text, track) {
    return K.ctx.measureText(text).width - (text ? track : 0);
}

function wrap(K, words, maxW, track) {
    const lines = [];
    let cur = '';
    for (const word of words) {
        const test = cur ? `${cur} ${word}` : word;
        if (!cur || measure(K, test, track) <= maxW) {
            cur = test;
        } else {
            lines.push(cur);
            cur = word;
        }
    }
    if (cur) {
        lines.push(cur);
    }

    return lines;
}

/**
 * Sets `text` in the largest size from `min` to `max` whose lines fit `w` wide, `maxLines` deep
 * and `maxH` high. What still does not fit at `min` is cut with an ellipsis on its last line.
 * Answers a block to draw with drawBlock(), or null for empty text.
 */
function fit(K, text, st, { w, maxH = Infinity, maxLines = 3, min, max }) {
    const t = prep(K, text, st);
    if (!t) {
        return null;
    }
    const words = t.split(' ');
    const extra = scriptOf(t) === 'ar' ? 0.28 : scriptOf(t) === 'he' ? 0.06 : 0;
    const lh = (st.lh || 1.15) + extra;
    // Room under the last line for its descenders (none in capitals, more in Arabic).
    const desc = st.upper && scriptOf(t) === 'latin' ? 0.04 : scriptOf(t) === 'ar' ? 0.32 : 0.2;

    const at = (size) => {
        const { sc, css, track } = setFont(K, st, t, size);
        const lines = wrap(K, words, w, track);
        const widest = Math.max(...lines.map((l) => measure(K, l, track)));
        const asc = ascent(K, css, sc, size);
        const height = asc + (lines.length - 1) * size * lh + desc * size;

        return { ok: lines.length <= maxLines && widest <= w + 0.5 && height <= maxH, lines, size, asc, height, track, widest };
    };

    let best = null;
    const top = at(max);
    if (top.ok) {
        best = top;
    } else {
        let lo = min;
        let hi = max;
        for (let i = 0; i < 14; i++) {
            const mid = (lo + hi) / 2;
            const r = at(mid);
            if (r.ok) {
                best = r;
                lo = mid;
            } else {
                hi = mid;
            }
        }
    }
    if (!best) {
        best = at(min);
        // Too long for the box even at the smallest size: keep what fits.
        let lines = best.lines;
        const fitsH = Math.max(1, Math.floor((maxH - best.asc - desc * min) / (min * lh)) + 1);
        const keep = Math.max(1, Math.min(maxLines, fitsH));
        if (lines.length > keep) {
            lines = lines.slice(0, keep);
            let last = `${lines[keep - 1]}…`;
            while (last.length > 1 && measure(K, last, best.track) > w) {
                last = `${last.slice(0, -2).trimEnd()}…`;
            }
            lines[keep - 1] = last;
        }
        lines = lines.map((l) => {
            let s = l;
            while (s.length > 1 && measure(K, s, best.track) > w) {
                s = `${s.slice(0, -2)}…`;
            }

            return s;
        });
        best = { ...best, lines, height: best.asc + (lines.length - 1) * min * lh + desc * min };
    } else if (best.lines.length > 1 && st.balance !== false) {
        // Break the lines evenly, as a designer would, rather than filling each one in turn.
        setFont(K, st, t, best.size);
        let lo = w * 0.35;
        let hi = w;
        for (let i = 0; i < 12; i++) {
            const mid = (lo + hi) / 2;
            if (wrap(K, words, mid, best.track).length <= best.lines.length) {
                hi = mid;
            } else {
                lo = mid;
            }
        }
        best.lines = wrap(K, words, hi, best.track);
    }
    setFont(K, st, t, best.size);
    best.widest = Math.max(...best.lines.map((l) => measure(K, l, best.track)));

    return { ...best, st, lh: best.size * lh, text: t };
}

/** Draws a fitted block with its top at y, in a column from x, w wide. Answers the y below it. */
function drawBlock(K, b, x, y, w, align, color, opts = {}) {
    if (!b) {
        return y;
    }
    const { ctx } = K;
    b.lines.forEach((line, i) => {
        const { track } = setFont(K, b.st, line, b.size);
        const lineDir = textDir(line) || K.dir;
        ctx.direction = lineDir;
        const side = align === 'center' ? 'center' : ((align === 'start') !== K.rtl ? 'left' : 'right');
        ctx.textAlign = side;
        ctx.textBaseline = 'alphabetic';
        let ax = side === 'center' ? x + w / 2 : side === 'left' ? x : x + w;
        if (track && lineDir === 'ltr') {
            ax += side === 'center' ? track / 2 : side === 'right' ? track : 0;
        }
        const by = y + b.asc + i * b.lh;
        if (opts.shadow) {
            ctx.fillStyle = opts.shadow.color;
            ctx.fillText(line, ax + opts.shadow.dx * (K.rtl ? -1 : 1), by + opts.shadow.dy);
        }
        ctx.fillStyle = color;
        ctx.fillText(line, ax, by);
    });

    return y + b.height;
}

/** One line of text at its natural width, for labels and pills. */
function textWidth(K, text, st, size) {
    const t = prep(K, text, st);
    const { track } = setFont(K, st, t, size);

    return measure(K, t, track);
}

/* ------------------------------------------------------------------ */
/* Pictures                                                            */
/* ------------------------------------------------------------------ */

function drawPhoto(K, x, y, w, h) {
    const p = K.assets.photo;
    if (!p) {
        return null;
    }
    const s = K.state;
    const crop = coverCrop(p.width, p.height, w, h, s.focusX, s.focusY, s.zoom);
    K.ctx.drawImage(p.image, crop.sx, crop.sy, crop.sw, crop.sh, x, y, w, h);

    return { crop, x, y, w, h };
}

/**
 * The luminance of the brightest tenth of the photo under a part of the flyer, read from the
 * small grid of the photo's luminance made when it was chosen.
 */
function brightness(K, placed, rx, ry, rw, rh) {
    const p = K.assets.photo;
    if (!p || !placed) {
        return 0;
    }
    const { crop, x, y, w, h } = placed;
    const x0 = Math.max(x, rx);
    const y0 = Math.max(y, ry);
    const x1 = Math.min(x + w, rx + rw);
    const y1 = Math.min(y + h, ry + rh);
    if (x1 <= x0 || y1 <= y0) {
        return 0;
    }
    const gx = (dx) => Math.floor(((crop.sx + ((dx - x) / w) * crop.sw) / p.width) * p.gridW);
    const gy = (dy) => Math.floor(((crop.sy + ((dy - y) / h) * crop.sh) / p.height) * p.gridH);
    const values = [];
    for (let j = Math.max(0, gy(y0)); j <= Math.min(p.gridH - 1, gy(y1)); j++) {
        for (let i = Math.max(0, gx(x0)); i <= Math.min(p.gridW - 1, gx(x1)); i++) {
            values.push(p.grid[j * p.gridW + i]);
        }
    }
    if (!values.length) {
        return 0;
    }
    values.sort((a, b) => a - b);

    return values[Math.min(values.length - 1, Math.floor(values.length * 0.92))];
}

const duotoneCache = new Map();

/** The photo in two colours, its shadows in `dark` and its lights in `light`. */
function drawDuotone(K, x, y, w, h, dark, light) {
    const p = K.assets.photo;
    if (!p) {
        return null;
    }
    const s = K.state;
    const crop = coverCrop(p.width, p.height, w, h, s.focusX, s.focusY, s.zoom);
    const scale = Math.min(1, K.scale);
    const cw = Math.round(w * scale);
    const ch = Math.round(h * scale);
    const key = [p.id, crop.sx, crop.sy, crop.sw, crop.sh, cw, ch, dark, light].map((v) => (typeof v === 'number' ? Math.round(v) : v)).join('|');
    let canvas = duotoneCache.get(key);
    if (!canvas) {
        canvas = makeCanvas(cw, ch);
        const g = canvas.getContext('2d');
        g.drawImage(p.image, crop.sx, crop.sy, crop.sw, crop.sh, 0, 0, cw, ch);
        const img = g.getImageData(0, 0, cw, ch);
        const d = img.data;
        const a = parseInt(dark.slice(1), 16);
        const b = parseInt(light.slice(1), 16);
        const ar = (a >> 16) & 255;
        const ag = (a >> 8) & 255;
        const ab = a & 255;
        const br = (b >> 16) & 255;
        const bg = (b >> 8) & 255;
        const bb = b & 255;
        for (let i = 0; i < d.length; i += 4) {
            let t = (0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2]) / 255;
            t = Math.min(1, Math.max(0, (t - 0.12) * 1.35));
            t = t * t * (3 - 2 * t);
            d[i] = ar + (br - ar) * t;
            d[i + 1] = ag + (bg - ag) * t;
            d[i + 2] = ab + (bb - ab) * t;
        }
        g.putImageData(img, 0, 0);
        if (duotoneCache.size > 24) {
            duotoneCache.delete(duotoneCache.keys().next().value);
        }
        duotoneCache.set(key, canvas);
    }
    K.ctx.drawImage(canvas, x, y, w, h);

    return { crop, x, y, w, h };
}

/**
 * The logo, `h` high, at x (its start edge, mirrored for a right-to-left flyer) and y. A logo
 * that would not show on the colour behind it (a white logo on white) gets a small tile of the
 * other colour. Answers the width it took.
 */
function drawLogo(K, x, y, h, behind, align = 'start') {
    const logo = K.assets.logo;
    if (!logo) {
        return 0;
    }
    const ratio = logo.width / logo.height;
    let lw = h * Math.min(ratio, 3.2);
    let lh = lw / ratio;
    if (lh > h) {
        lh = h;
        lw = h * ratio;
    }
    const needsTile = logo.transparent && contrast(logo.tone, behind) < 2.2;
    const pad = needsTile ? h * 0.18 : 0;
    const total = lw + pad * 2;
    let left = align === 'center' ? x - total / 2 : (align === 'start') !== K.rtl ? x : x - total;
    if (needsTile) {
        K.ctx.fillStyle = luminance(logo.tone) > 0.4 ? '#16120f' : '#ffffff';
        roundRect(K.ctx, left, y + (h - lh) / 2 - pad, total, lh + pad * 2, h * 0.16);
        K.ctx.fill();
    }
    K.ctx.drawImage(logo.image, left + pad, y + (h - lh) / 2, lw, lh);

    return total;
}

const qrCache = new Map();

function qrFor(text) {
    if (!text) {
        return null;
    }
    if (!qrCache.has(text)) {
        if (qrCache.size > 20) {
            qrCache.clear();
        }
        let modules = null;
        try {
            // The agenda maker's encoder (level M, byte mode), held module for module to
            // BaconQrCode's by EventAgendaMakerModulesTest. Version 20 is 666 bytes, ample for a link.
            modules = encodeQr(text, { maxVersion: 20 }).modules;
        } catch (e) {
            modules = null;
        }
        qrCache.set(text, modules);
    }

    return qrCache.get(text);
}

/** The QR code on a light tile `size` square, quiet zone included, at its top-left corner. */
function drawQr(K, x, y, size, dark = '#111111', light = '#ffffff', radius = 0.08) {
    const matrix = qrFor(K.C.qrText);
    if (!matrix) {
        return false;
    }
    const { ctx } = K;
    // Four light modules all round, the quiet zone the specification asks for.
    const n = matrix.length + 8;
    const cell = size / n;
    ctx.fillStyle = light;
    roundRect(ctx, x, y, size, size, size * radius);
    ctx.fill();
    ctx.fillStyle = dark;
    matrix.forEach((row, j) => row.forEach((on, i) => {
        if (on) {
            // A hair of overlap, so a scaled-down preview shows no seams between modules.
            ctx.fillRect(x + (i + 4) * cell, y + (j + 4) * cell, cell + 0.4, cell + 0.4);
        }
    }));

    return true;
}

const ICONS = {
    calendar: 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5',
    clock: 'M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    pin: 'M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z',
    ticket: 'M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z',
    globe: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0 0c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3M3.6 9h16.8M3.6 15h16.8',
};

function drawIcon(K, name, x, y, size, color, weight = 1.7) {
    const { ctx } = K;
    ctx.save();
    ctx.translate(x, y);
    ctx.scale(size / 24, size / 24);
    ctx.strokeStyle = color;
    ctx.lineWidth = weight;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.stroke(new Path2D(ICONS[name]));
    ctx.restore();
}

/* ------------------------------------------------------------------ */
/* Shared pieces                                                       */
/* ------------------------------------------------------------------ */

/** The left edge of a box `w` wide that starts `x` from the flyer's start edge. */
function X(K, x, w) {
    return K.rtl ? K.W - x - w : x;
}

const T = (extra = {}) => ({ role: 'text', ...extra });
const D = (extra = {}) => ({ role: 'display', ...extra });

/** The facts a design lists, in order: when, where and what it costs, each with an icon. */
function facts(K, { price = true } = {}) {
    const { C } = K;
    const rows = [];
    const when = C.when;
    if (when.long || when.time) {
        rows.push({ icon: when.custom || !when.time ? 'calendar' : 'calendar', main: when.long || when.time, sub: when.long ? when.time : '' });
    }
    if (C.place || C.address) {
        rows.push({ icon: C.online ? 'globe' : 'pin', main: C.place || C.address, sub: C.place ? C.address : '' });
    }
    if (price && C.price) {
        rows.push({ icon: 'ticket', main: C.price, sub: '' });
    }

    return rows;
}

/**
 * The facts as rows with an icon at the start of each: answers { h, draw(y) } so a design can
 * measure them before placing them.
 */
function factRows(K, rows, { x, w, size, color, sub, icon, gap }) {
    const iconSize = size * 1.25;
    const indent = iconSize + size * 0.7;
    const blocks = rows.map((r) => {
        const main = fit(K, r.main, T({ bold: true, lh: 1.2 }), { w: w - indent, maxLines: 2, min: size * 0.7, max: size });
        const second = r.sub ? fit(K, r.sub, T({ lh: 1.2 }), { w: w - indent, maxLines: 2, min: size * 0.65, max: size * 0.92 }) : null;
        const h = Math.max(iconSize * 0.9, (main ? main.height : 0) + (second ? size * 0.45 + second.height : 0));

        return { r, main, second, h };
    });
    const total = blocks.reduce((a, b) => a + b.h, 0) + Math.max(0, blocks.length - 1) * gap;

    return {
        h: total,
        draw(y) {
            let cy = y;
            blocks.forEach((b) => {
                drawIcon(K, b.r.icon, X(K, x, iconSize) + 0, cy - iconSize * 0.12, iconSize, icon);
                let ty = drawBlock(K, b.main, X(K, x + indent, w - indent), cy, w - indent, 'start', color);
                if (b.second) {
                    drawBlock(K, b.second, X(K, x + indent, w - indent), ty + size * 0.45, w - indent, 'start', sub);
                }
                cy += b.h + gap;
            });

            return y + total;
        },
    };
}

/** A soft field of coloured light on a dark ground, for a design with no photo. */
function glow(K, base, spots) {
    const { ctx, W, H } = K;
    fillRect(ctx, 0, 0, W, H, base);
    spots.forEach(([color, cx, cy, r, a]) => {
        const g = ctx.createRadialGradient(cx * W, cy * H, 0, cx * W, cy * H, r * Math.max(W, H));
        g.addColorStop(0, rgba(color, a));
        g.addColorStop(1, rgba(color, 0));
        ctx.fillStyle = g;
        ctx.fillRect(0, 0, W, H);
    });
}

/** The link printed beside or under the QR code, or alone when there is no code. */
function linkBlock(K, w, size, color) {
    if (!K.C.link) {
        return null;
    }

    return fit(K, K.C.link, T({ bold: true, balance: false }), { w, maxLines: 2, min: size * 0.6, max: size });
}

/* ------------------------------------------------------------------ */
/* The designs                                                         */
/* ------------------------------------------------------------------ */

/** Spotlight: the photo, full bleed, with the words on a scrim at the bottom. */
function spotlight(K) {
    const { ctx, W, H, u, C } = K;
    const land = K.orient === 'landscape';
    const m = (land ? 6 : 7) * u;
    const top = m + K.safeTop;
    const bottom = H - m - K.safeBottom;
    let placed = null;
    if (K.assets.photo) {
        placed = drawPhoto(K, 0, 0, W, H);
    } else {
        const base = darkenTo(mix(K.accent, '#07070c', 0.72), 0.012);
        glow(K, base, [
            [darkenTo(K.accent, 0.2), 0.12, 0.08, 0.75, 0.9],
            [darkenTo(shiftHue(K.accent, -40), 0.12), 0.95, 0.4, 0.65, 0.75],
            [darkenTo(shiftHue(K.accent, 20), 0.1), 0.3, 1.0, 0.6, 0.6],
        ]);
    }

    const colW = land ? W * 0.58 - m : W - 2 * m;
    const colX = m;
    const white = '#ffffff';
    const qrSize = C.qrText ? (land ? 17 : K.tall ? 15 : 17) * u : 0;
    const detailW = colW - (qrSize && !land ? qrSize + 4 * u : 0);

    // Bottom up: the facts, the tagline, the title, the price.
    const rows = facts(K, { price: false });
    const factSize = (K.tall ? 3.9 : land ? 2.7 : 3.3) * u;
    const details = factRows(K, rows, { x: colX, w: detailW, size: factSize, color: white, sub: white, icon: white, gap: factSize * 0.75 });
    const line = C.line ? fit(K, C.line, T({ lh: 1.25 }), { w: detailW, maxLines: 2, min: factSize * 0.7, max: factSize * 0.95 }) : null;
    const tagline = C.tagline ? fit(K, C.tagline, T({ lh: 1.2 }), { w: colW, maxLines: 2, min: 2.6 * u, max: (land ? 3.6 : 4.4) * u }) : null;
    const pillSize = (land ? 2.4 : 2.9) * u;
    const pillH = C.price ? pillSize * 2.3 : 0;
    const stackFixed = details.h + (line ? line.height + 2.6 * u : 0) + (tagline ? tagline.height + 3 * u : 0) + 5 * u + (pillH ? pillH + 3.5 * u : 0);
    const hostH = C.host || K.assets.logo ? (land ? 6 : 7) * u : 0;
    const titleMaxH = Math.max(10 * u, bottom - top - hostH - 6 * u - stackFixed);
    const title = fit(K, C.title, D({ lh: 0.98 }), { w: colW, maxH: Math.min(titleMaxH, H * (land ? 0.52 : 0.46)), maxLines: 4, min: 5 * u, max: (land ? 13 : K.tall ? 15 : 14) * u });
    const stackH = stackFixed + (title ? title.height : 0);
    const stackTop = bottom - stackH;

    // The scrims: just dark enough for white to read on the brightest part under the words.
    if (placed) {
        if (land) {
            const a = scrimAlpha(brightness(K, placed, X(K, 0, colW + m), stackTop, colW + m, H - stackTop), 0.45);
            const g = ctx.createLinearGradient(X(K, 0, 1) === 0 ? 0 : W, 0, X(K, 0, 1) === 0 ? W * 0.82 : W * 0.18, 0);
            g.addColorStop(0, `rgba(0,0,0,${a})`);
            g.addColorStop(0.62, `rgba(0,0,0,${a * 0.92})`);
            g.addColorStop(1, 'rgba(0,0,0,0)');
            ctx.fillStyle = g;
            ctx.fillRect(0, 0, W, H);
            const b = ctx.createLinearGradient(0, stackTop - 20 * u, 0, H);
            b.addColorStop(0, 'rgba(0,0,0,0)');
            b.addColorStop(0.5, `rgba(0,0,0,${a * 0.35})`);
            b.addColorStop(1, `rgba(0,0,0,${a * 0.5})`);
            ctx.fillStyle = b;
            ctx.fillRect(0, 0, W, H);
        } else {
            const a = scrimAlpha(brightness(K, placed, 0, stackTop - 2 * u, W, H - stackTop + 2 * u), 0.4);
            const g = ctx.createLinearGradient(0, stackTop - 24 * u, 0, H);
            const start = Math.max(0, (24 * u - 6 * u) / (H - stackTop + 24 * u));
            g.addColorStop(0, 'rgba(0,0,0,0)');
            g.addColorStop(start, `rgba(0,0,0,${a * 0.88})`);
            g.addColorStop(Math.min(1, start + 0.08), `rgba(0,0,0,${a})`);
            g.addColorStop(1, `rgba(0,0,0,${Math.min(0.94, a + 0.08)})`);
            ctx.fillStyle = g;
            ctx.fillRect(0, 0, W, H);
        }
        if (hostH) {
            const a = scrimAlpha(brightness(K, placed, 0, 0, W, top + hostH + 2 * u), 0.22);
            const g = ctx.createLinearGradient(0, 0, 0, top + hostH + 10 * u);
            g.addColorStop(0, `rgba(0,0,0,${a})`);
            g.addColorStop(0.55, `rgba(0,0,0,${a * 0.8})`);
            g.addColorStop(1, 'rgba(0,0,0,0)');
            ctx.fillStyle = g;
            ctx.fillRect(0, 0, W, top + hostH + 10 * u);
        }
    }

    // The host and logo, at the top.
    if (hostH) {
        let lx = 0;
        if (K.assets.logo) {
            lx = drawLogo(K, X(K, colX, 0), top, hostH, '#000000');
            lx += lx ? 2.2 * u : 0;
        }
        if (C.host) {
            const host = fit(K, C.host, T({ bold: true, upper: true, track: 0.14, balance: false }), { w: W - 2 * m - lx, maxLines: 1, min: 1.8 * u, max: (land ? 2.1 : 2.5) * u });
            drawBlock(K, host, X(K, colX + lx, W - 2 * m - lx), top + (hostH - host.height) / 2, W - 2 * m - lx, 'start', white);
        }
    }

    let y = stackTop;
    if (pillH) {
        const pw = Math.min(colW, textWidth(K, C.price, T({ bold: true }), pillSize) + pillSize * 2.2);
        const fill = K.accent;
        ctx.fillStyle = fill;
        roundRect(ctx, X(K, colX, pw), y, pw, pillH, pillH / 2);
        ctx.fill();
        const pb = fit(K, C.price, T({ bold: true, balance: false }), { w: pw - pillSize * 2, maxLines: 1, min: pillSize * 0.6, max: pillSize });
        drawBlock(K, pb, X(K, colX, pw), y + (pillH - pb.height) / 2, pw, 'center', inkOn(fill));
        y += pillH + 3.5 * u;
    }
    y = drawBlock(K, title, X(K, colX, colW), y, colW, 'start', white);
    if (tagline) {
        y = drawBlock(K, tagline, X(K, colX, colW), y + 3 * u, colW, 'start', white);
    }
    fillRect(ctx, X(K, colX, 9 * u), y + 2.6 * u, 9 * u, 0.7 * u, K.accent);
    y += 5 * u;
    const detailTop = y;
    y = details.draw(y);
    if (line) {
        drawBlock(K, line, X(K, colX, detailW), y + 2.6 * u, detailW, 'start', white);
    }
    if (qrSize) {
        const qx = land ? W - m - qrSize : colX + colW - qrSize;
        const qy = land ? bottom - qrSize : Math.max(detailTop, bottom - qrSize);
        drawQr(K, X(K, qx, qrSize), qy, qrSize);
    } else if (C.link) {
        const lb = linkBlock(K, land ? W * 0.3 : colW, factSize * 0.9);
        if (lb && land) {
            drawBlock(K, lb, X(K, W - m - W * 0.3, W * 0.3), bottom - lb.height, W * 0.3, 'end', white);
        } else if (lb) {
            drawBlock(K, lb, X(K, colX, colW), Math.min(bottom - lb.height, y + (line ? line.height + 4 * u : 2.6 * u)), colW, 'start', white);
        }
    }
}

/** Bold: the name as big as it will go, in the accent colour, over a photo panel. */
function bold(K) {
    const { ctx, W, H, u, C } = K;
    const land = K.orient === 'landscape';
    const bg = K.accent;
    const ink = inkOn(bg);
    fillRect(ctx, 0, 0, W, H, bg);
    const m = 6 * u;
    const top = m + K.safeTop;
    const bottom = H - m - K.safeBottom;
    const textW = land ? (K.assets.photo ? W * 0.52 : W) - 2 * m : W - 2 * m;

    if (K.assets.photo && land) {
        drawPhoto(K, X(K, W * 0.52, W * 0.48), 0, W * 0.48, H);
    }

    // Top row: the host at the start, the price at the end.
    const rowSize = (land ? 2.2 : 2.6) * u;
    const rowH = rowSize * 1.4;
    let logoW = 0;
    if (K.assets.logo) {
        logoW = drawLogo(K, X(K, m, 0), top - rowSize * 0.5, rowH + rowSize * 0.6, bg);
        logoW += logoW ? 2 * u : 0;
    }
    const priceW = C.price ? Math.min(textW * 0.45, textWidth(K, C.price, T({ bold: true, upper: true, track: 0.08 }), rowSize) + 1) : 0;
    if (C.host) {
        const host = fit(K, C.host, T({ bold: true, upper: true, track: 0.14, balance: false }), { w: textW - logoW - priceW - 3 * u, maxLines: 1, min: rowSize * 0.7, max: rowSize });
        drawBlock(K, host, X(K, m + logoW, textW - logoW), top, textW - logoW, 'start', ink);
    }
    if (C.price) {
        const pb = fit(K, C.price, T({ bold: true, upper: true, track: 0.08, balance: false }), { w: textW * 0.45, maxLines: 1, min: rowSize * 0.7, max: rowSize });
        drawBlock(K, pb, X(K, m, textW), top, textW, 'end', ink);
    }
    let y = top + rowH + 3 * u;

    if (K.assets.photo && !land) {
        const ph = H * (K.tall ? 0.33 : K.orient === 'square' ? 0.3 : 0.34);
        drawPhoto(K, X(K, m, textW), y, textW, ph);
        y += ph + 3.5 * u;
    }

    // Bottom up: the facts in two columns (one, on a story), then the rule.
    const qrSize = C.qrText ? (K.tall ? 15 : land ? 15 : 14) * u : 0;
    const colGap = 4 * u;
    const twoCols = !K.tall;
    const colW = twoCols ? (textW - colGap - (qrSize ? qrSize + colGap : 0)) / 2 : textW - (qrSize ? qrSize + colGap : 0);
    const when = C.when;
    const bigDate = when.custom ? when.long : [when.weekdayShort, when.day, when.monthShort].filter(Boolean).join(' ');
    const dateB = bigDate ? fit(K, bigDate, D({ upper: true, lh: 0.95 }), { w: colW, maxLines: 2, min: 3 * u, max: (land ? 6 : 7.5) * u }) : null;
    const s = (land ? 2.6 : 3.1) * u;
    const timeB = when.time ? fit(K, when.time, T({ bold: true, balance: false }), { w: colW, maxLines: 1, min: s * 0.7, max: s }) : null;
    const placeB = C.place ? fit(K, C.place, T({ bold: true, lh: 1.15 }), { w: colW, maxLines: 2, min: s * 0.7, max: s * 1.15 }) : null;
    const addrB = C.address ? fit(K, C.address, T({ lh: 1.2 }), { w: colW, maxLines: 2, min: s * 0.65, max: s }) : null;
    const col1H = (dateB ? dateB.height : 0) + (timeB ? (dateB ? 1.6 * u : 0) + timeB.height : 0);
    const col2H = (placeB ? placeB.height : 0) + (addrB ? (placeB ? 1.3 * u : 0) + addrB.height : 0);
    const lineB = C.line ? fit(K, C.line, T({ lh: 1.25 }), { w: textW - (qrSize ? qrSize + colGap : 0), maxLines: 2, min: s * 0.65, max: s * 0.9 }) : null;
    const factsH = twoCols ? Math.max(col1H, col2H) : col1H + (col1H && col2H ? 2.4 * u : 0) + col2H;
    const blockH = Math.max(factsH + (lineB ? 2.4 * u + lineB.height : 0), qrSize);
    const ruleY = bottom - blockH - 3.4 * u;

    const tagline = C.tagline ? fit(K, C.tagline, T({ bold: true, lh: 1.2 }), { w: textW, maxLines: 2, min: 2.4 * u, max: (land ? 3.2 : 3.8) * u }) : null;
    const titleTop = y;
    const titleBottom = ruleY - 3.4 * u - (tagline ? tagline.height + 2.6 * u : 0);
    const title = fit(K, C.title, D({ upper: true, lh: 0.9 }), { w: textW, maxH: titleBottom - titleTop, maxLines: 4, min: 5 * u, max: (land ? 22 : 28) * u });
    const titleY = title ? titleBottom - title.height : titleBottom;
    drawBlock(K, title, X(K, m, textW), titleY, textW, 'start', ink);
    if (tagline) {
        drawBlock(K, tagline, X(K, m, textW), titleBottom + 2.6 * u, textW, 'start', ink);
    }
    fillRect(ctx, X(K, m, textW), ruleY, textW, 1.1 * u, ink);

    let fy = ruleY + 1.1 * u + 2.3 * u;
    const c1 = m;
    const c2 = twoCols ? m + colW + colGap : m;
    let cy = drawBlock(K, dateB, X(K, c1, colW), fy, colW, 'start', ink);
    if (timeB) {
        cy = drawBlock(K, timeB, X(K, c1, colW), cy + (dateB ? 1.6 * u : 0), colW, 'start', ink);
    }
    let py = twoCols ? fy : cy + (col1H && col2H ? 2.4 * u : 0);
    py = drawBlock(K, placeB, X(K, c2, colW), py, colW, 'start', ink);
    if (addrB) {
        py = drawBlock(K, addrB, X(K, c2, colW), py + (placeB ? 1.3 * u : 0), colW, 'start', ink);
    }
    if (lineB) {
        drawBlock(K, lineB, X(K, m, textW), fy + factsH + 2.4 * u, textW, 'start', ink);
    }
    if (qrSize) {
        drawQr(K, X(K, m + textW - qrSize, qrSize), fy, qrSize, '#111111', '#ffffff', 0.04);
    } else if (C.link) {
        const lb = linkBlock(K, textW, s * 0.9);
        drawBlock(K, lb, X(K, m, textW), bottom - lb.height, textW, 'end', ink);
    }
}

/** Minimal: paper, generous margins, one small mark of colour. */
function minimal(K) {
    const { ctx, W, H, u, C } = K;
    const land = K.orient === 'landscape';
    const paper = '#f6f4ef';
    const ink = '#171717';
    const muted = '#57534e';
    const mark = readableOn(K.accent, paper, 3);
    fillRect(ctx, 0, 0, W, H, paper);
    const m = (land ? 7 : 9) * u;
    const top = m + K.safeTop;
    const bottom = H - m - K.safeBottom;
    const photo = K.assets.photo;
    // A photo goes beside the words where the flyer is not tall, above them where it is.
    const split = photo && K.orient !== 'portrait';
    const textW = split ? W * 0.5 - m - 3 * u : W - 2 * m;

    if (split) {
        drawPhoto(K, X(K, W * 0.5 + 3 * u, W * 0.5 - m - 3 * u), m, W * 0.5 - m - 3 * u, H - 2 * m);
    }

    // The mark and the host.
    const rowSize = (land ? 2 : 2.3) * u;
    fillRect(ctx, X(K, m, rowSize * 0.9), top + rowSize * 0.05, rowSize * 0.9, rowSize * 0.9, mark);
    let logoW = 0;
    if (K.assets.logo) {
        logoW = drawLogo(K, X(K, m + textW, 0), top - rowSize, rowSize * 3, paper, 'end');
    }
    if (C.host) {
        const hw = textW - rowSize * 2 - (logoW ? logoW + 2 * u : 0);
        const host = fit(K, C.host, T({ bold: true, upper: true, track: 0.16, balance: false }), { w: hw, maxLines: 1, min: rowSize * 0.62, max: rowSize });
        drawBlock(K, host, X(K, m + rowSize * 2, hw), top + (rowSize * 0.9 - host.height) / 2 + rowSize * 0.05, hw, 'start', muted);
    }
    let y = top + rowSize * 2 + 4 * u;

    // Bottom up: the facts (three columns, or rows on a narrow flyer), the hairline.
    const qrSize = C.qrText ? (land ? 12 : 13) * u : 0;
    const qrBeside = qrSize && !split;
    const rows = facts(K);
    const cols = !K.tall && !split && rows.length > 1;
    const s = (land ? 2.6 : K.tall ? 3.4 : 2.5) * u;
    const areaW = textW - (qrBeside ? qrSize + 4 * u : 0);
    let factBlocks;
    let factsH;
    if (cols) {
        const gap = 3.5 * u;
        const cw = (areaW - gap * (rows.length - 1)) / rows.length;
        factBlocks = rows.map((r, i) => {
            const main = fit(K, r.main, T({ bold: true, lh: 1.2 }), { w: cw, maxLines: 3, min: s * 0.7, max: s });
            const sub = r.sub ? fit(K, r.sub, T({ lh: 1.2 }), { w: cw, maxLines: 2, min: s * 0.65, max: s * 0.95 }) : null;

            return { r, main, sub, x: m + i * (cw + gap), w: cw, h: s * 2.4 + main.height + (sub ? s * 0.5 + sub.height : 0) };
        });
        factsH = Math.max(...factBlocks.map((b) => b.h));
    } else {
        const fr = factRows(K, rows, { x: m, w: areaW, size: s, color: ink, sub: muted, icon: mark, gap: s * 0.9 });
        factBlocks = fr;
        factsH = fr.h;
    }
    const lineB = C.line ? fit(K, C.line, T({ lh: 1.3 }), { w: areaW, maxLines: 2, min: s * 0.7, max: s * 0.95 }) : null;
    const bottomH = Math.max(factsH + (lineB ? 3 * u + lineB.height : 0), qrBeside ? qrSize : 0);
    const hairY = bottom - bottomH - 4 * u;

    const tagline = C.tagline ? fit(K, C.tagline, T({ lh: 1.3 }), { w: textW * 0.9, maxLines: 3, min: 2.4 * u, max: (land ? 3 : 3.4) * u }) : null;
    if (photo && !split) {
        // The photo takes what the name and the facts leave, never the name's own room.
        const left = hairY - 5 * u - y - (tagline ? tagline.height + 3.5 * u : 0) - 16 * u - 5 * u;
        const ph = Math.max(10 * u, Math.min(H * 0.36, left));
        drawPhoto(K, X(K, m, textW), y, textW, ph);
        y += ph + 5 * u;
    }
    const room = hairY - 5 * u - y - (tagline ? tagline.height + 3.5 * u : 0);
    const title = fit(K, C.title, D({ lh: 1.02 }), { w: textW, maxH: room, maxLines: 4, min: 4.5 * u, max: (land ? 11.5 : photo ? 9.5 : 12) * u });
    const block = (title ? title.height : 0) + (tagline ? tagline.height + 3.5 * u : 0);
    // Without a photo the name sits a third of the way down; with one, under it.
    const ty = photo && !split ? y : Math.max(y, Math.min(hairY - 5 * u - block, top + (hairY - top) * 0.36));
    let ny = drawBlock(K, title, X(K, m, textW), ty, textW, 'start', ink);
    if (tagline) {
        drawBlock(K, tagline, X(K, m, textW * 0.9), ny + 3.5 * u, textW * 0.9, 'start', muted);
    }

    fillRect(ctx, X(K, m, textW), hairY, textW, Math.max(1, 0.14 * u), ink);
    let fy = hairY + 4 * u;
    if (cols) {
        factBlocks.forEach((b) => {
            drawIcon(K, b.r.icon, X(K, b.x, s * 1.3), fy, s * 1.3, mark);
            const by = drawBlock(K, b.main, X(K, b.x, b.w), fy + s * 2.4, b.w, 'start', ink);
            if (b.sub) {
                drawBlock(K, b.sub, X(K, b.x, b.w), by + s * 0.5, b.w, 'start', muted);
            }
        });
    } else {
        factBlocks.draw(fy);
    }
    if (lineB) {
        drawBlock(K, lineB, X(K, m, areaW), fy + factsH + 3 * u, areaW, 'start', muted);
    }
    if (qrSize && split) {
        // On the photo's bottom corner, on its own white tile.
        drawQr(K, X(K, W - m - 2.5 * u - qrSize, qrSize), H - m - 2.5 * u - qrSize, qrSize, ink, '#ffffff', 0.05);
    } else if (qrSize) {
        drawQr(K, X(K, m + textW - qrSize, qrSize), fy, qrSize, ink, '#ffffff', 0.05);
    } else if (C.link) {
        const lb = linkBlock(K, textW * 0.5, s);
        drawBlock(K, lb, X(K, m + textW * 0.5, textW * 0.5), hairY - 3 * u - lb.height, textW * 0.5, 'end', ink);
    }
}

/** Retro: cream, a striped sunset (or the photo in its place) and a slab name with a hard shadow. */
function retro(K) {
    const { ctx, W, H, u, C } = K;
    const land = K.orient === 'landscape';
    const cream = '#f3e7cf';
    const ink = '#2a1a12';
    fillRect(ctx, 0, 0, W, H, cream);
    const c1 = readableOn(K.accent, cream, 1.9);
    const c2 = readableOn(shiftHue(K.accent, -22, 0.05), cream, 1.5);
    const c3 = readableOn(shiftHue(K.accent, -44, 0.1), cream, 1.35);
    const shadow = readableOn(K.accent, cream, 1.6);
    const m = 6.5 * u;
    const top = m + K.safeTop;
    const bottom = H - m - K.safeBottom;

    const colX = m;
    const colW = land ? W * 0.56 - m : W - 2 * m;
    const align = land ? 'start' : 'center';
    const s = (land ? 2.6 : K.tall ? 3.4 : 2.9) * u;

    // The text, measured first, then the sun is given what room is left.
    const host = C.host ? fit(K, C.host, T({ bold: true, upper: true, track: 0.18, balance: false }), { w: colW, maxLines: 1, min: 1.6 * u, max: (land ? 2.2 : 2.5) * u }) : null;
    const tagline = C.tagline ? fit(K, C.tagline, T({ bold: true, lh: 1.2 }), { w: colW, maxLines: 2, min: 2.2 * u, max: (land ? 3 : 3.4) * u }) : null;
    // The QR code sits in the bottom corner, with the centred facts kept clear of it on both
    // sides; on a landscape flyer it goes under the facts.
    const qrSize = C.qrText ? (land ? 13 : K.orient === 'square' ? 11 : 12) * u : 0;
    const factsW = qrSize && !land ? colW - 2 * (qrSize + 3 * u) : colW;
    const whenText = [C.when.long, C.when.time].filter(Boolean).join('  ·  ');
    const whenB = whenText ? fit(K, whenText, T({ bold: true, upper: true, track: 0.06, lh: 1.25 }), { w: factsW, maxLines: 2, min: s * 0.7, max: s }) : null;
    const placeText = [C.place, C.address].filter(Boolean).join(', ');
    const placeB = placeText ? fit(K, placeText, T({ lh: 1.25 }), { w: factsW, maxLines: 2, min: s * 0.7, max: s }) : null;
    const extra = [C.price, C.line].filter(Boolean).join('  ·  ');
    const extraB = extra ? fit(K, extra, T({ bold: true, lh: 1.25 }), { w: factsW, maxLines: 3, min: s * 0.7, max: s * 0.95 }) : null;
    const factsH = [whenB, placeB, extraB].filter(Boolean).reduce((a, b) => a + b.height + 1.8 * u, 0);
    const foot = land ? factsH + (qrSize ? qrSize + 2 * u : 0) : Math.max(factsH, qrSize ? qrSize + 1.8 * u : 0);

    // The sun: a circle (the photo, or striped light) inside rings of colour.
    const sunGap = 3 * u;
    let cx;
    let cy;
    let r;
    let titleMax;
    if (land) {
        r = Math.min(H * 0.3, W * 0.16);
        cx = X(K, W * 0.76 - r, 2 * r) + r;
        cy = H * 0.5;
        titleMax = H - 2 * m - (host ? host.height + 4 * u : 0) - (tagline ? tagline.height + 3 * u : 0) - foot - 4 * u;
    } else {
        titleMax = (bottom - top) * (K.tall ? 0.24 : 0.26);
    }
    const title = fit(K, C.title, D({ upper: true, lh: 0.98 }), { w: colW, maxH: titleMax, maxLines: 4, min: 3.6 * u, max: (land ? 10 : 12) * u });
    const ringW = 2.6 * u;
    if (!land) {
        const head = (host ? host.height + 4 * u : 0) + (title ? title.height + 1 * u : 0) + (tagline ? tagline.height + 3 * u : 0);
        const space = bottom - top - head - foot - 2 * sunGap;
        r = Math.max(8 * u, Math.min(space / 2 - 3 * ringW, colW / 2 - 3 * ringW));
        cx = W / 2;
        cy = top + head + sunGap + 3 * ringW + r;
    }
    [c3, c2, c1].forEach((c, i) => {
        ctx.fillStyle = c;
        ctx.beginPath();
        ctx.arc(cx, cy, r + (3 - i) * ringW, 0, Math.PI * 2);
        ctx.fill();
    });
    ctx.fillStyle = cream;
    ctx.beginPath();
    ctx.arc(cx, cy, r + 0.25 * ringW, 0, Math.PI * 2);
    ctx.fill();
    ctx.save();
    ctx.beginPath();
    ctx.arc(cx, cy, r, 0, Math.PI * 2);
    ctx.clip();
    if (K.assets.photo) {
        drawPhoto(K, cx - r, cy - r, 2 * r, 2 * r);
    } else {
        const g = ctx.createLinearGradient(0, cy - r, 0, cy + r);
        g.addColorStop(0, c3);
        g.addColorStop(0.55, c1);
        g.addColorStop(1, c1);
        ctx.fillStyle = g;
        ctx.fillRect(cx - r, cy - r, 2 * r, 2 * r);
        for (let i = 0; i < 5; i++) {
            const t = i / 5;
            const by = cy + r * (0.12 + t * 0.85);
            ctx.fillStyle = cream;
            ctx.fillRect(cx - r, by, 2 * r, r * (0.035 + t * 0.05));
        }
    }
    ctx.restore();

    // The date badge, half over the sun's edge.
    // Kept inside the square around the rings, so it never reaches the words under the sun.
    const outer = r + 3 * ringW;
    const br = Math.min(11 * u, outer * 0.3 + sunGap * 0.8);
    if (C.when.day && !C.when.custom && br >= 5 * u) {
        const bx = cx + (K.rtl ? -1 : 1) * outer * 0.7;
        const by = cy + outer * 0.7;
        ctx.fillStyle = ink;
        ctx.beginPath();
        ctx.arc(bx, by, br, 0, Math.PI * 2);
        ctx.fill();
        const wd = fit(K, C.when.weekdayShort, T({ bold: true, upper: true, track: 0.1, balance: false }), { w: br * 1.3, maxLines: 1, min: br * 0.16, max: br * 0.26 });
        const dd = fit(K, C.when.day, D({ balance: false }), { w: br * 1.3, maxLines: 1, min: br * 0.4, max: br * 0.72 });
        const mo = fit(K, C.when.monthShort, T({ bold: true, upper: true, track: 0.1, balance: false }), { w: br * 1.3, maxLines: 1, min: br * 0.16, max: br * 0.26 });
        const total = wd.height + dd.height + mo.height + br * 0.22;
        let yy = by - total / 2;
        yy = drawBlock(K, wd, bx - br, yy, 2 * br, 'center', cream) + br * 0.11;
        yy = drawBlock(K, dd, bx - br, yy, 2 * br, 'center', cream) + br * 0.11;
        drawBlock(K, mo, bx - br, yy, 2 * br, 'center', cream);
    }

    // The words.
    let y = land ? top + Math.max(0, (bottom - top - ((host ? host.height + 4 * u : 0) + (title ? title.height : 0) + (tagline ? tagline.height + 3 * u : 0) + 4 * u + foot)) / 2) : top;
    const tx = X(K, colX, colW);
    if (host) {
        y = drawBlock(K, host, tx, y, colW, align, ink) + 4 * u;
    }
    y = drawBlock(K, title, tx, y, colW, align, ink, { shadow: { color: shadow, dx: 0.55 * u, dy: 0.55 * u } });
    if (tagline) {
        y = drawBlock(K, tagline, tx, y + 3 * u, colW, align, ink);
    }
    let fy = land ? y + 4 * u : bottom - foot + 1.8 * u;
    const fx = X(K, colX + (colW - factsW) / 2, factsW);
    [whenB, placeB, extraB].forEach((b) => {
        if (b) {
            fy = drawBlock(K, b, fx, fy, factsW, align, ink) + 1.8 * u;
        }
    });
    if (K.assets.logo) {
        drawLogo(K, X(K, W - m, 0), top, 6 * u, cream, 'end');
    }
    if (qrSize) {
        if (land) {
            drawQr(K, X(K, colX, qrSize), fy + 0.2 * u, qrSize, ink, '#fffaf0', 0.06);
        } else {
            drawQr(K, X(K, W - m - qrSize, qrSize), bottom - qrSize, qrSize, ink, '#fffaf0', 0.06);
        }
    } else if (C.link) {
        const lb = linkBlock(K, colW, s);
        drawBlock(K, lb, tx, fy + 1 * u, colW, align, ink);
    }
    grain(K, 0.09);
}

/** Gig poster: black, the photo in two colours, a stacked name and a big date. */
function gig(K) {
    const { ctx, W, H, u, C } = K;
    const land = K.orient === 'landscape';
    const bg = '#0d0d0f';
    const ink = '#f4f1ea';
    const acc = readableOn(K.accent, bg, 4.5);
    fillRect(ctx, 0, 0, W, H, bg);
    const m = 6 * u;

    let tx;
    let tw;
    let top;
    const bottom = H - m - K.safeBottom;
    if (land) {
        const pw = W * 0.44;
        const px = X(K, 0, pw);
        if (K.assets.photo) {
            drawDuotone(K, px, 0, pw, H, bg, acc);
        } else {
            halftone(K, px, 0, pw, H, acc);
        }
        tx = pw + m;
        tw = W - pw - 2 * m;
        top = m;
    } else {
        const ph = H * (K.tall ? 0.46 : K.orient === 'square' ? 0.42 : 0.44);
        if (K.assets.photo) {
            drawDuotone(K, 0, 0, W, ph, bg, acc);
        } else {
            halftone(K, 0, 0, W, ph, acc);
        }
        // Where the picture meets the black, a hard edge in the accent.
        fillRect(ctx, 0, ph, W, 0.8 * u, acc);
        tx = m;
        tw = W - 2 * m;
        top = ph + 0.8 * u + 4.5 * u;
    }

    const s = (land ? 2.7 : K.tall ? 3.4 : 2.8) * u;
    const when = C.when;
    const bigDate = when.custom ? when.long : [when.weekdayShort, when.day, when.monthShort].filter(Boolean).join(' ');
    const qrSize = C.qrText ? (land ? 14 : 13) * u : 0;
    const factsW = tw - (qrSize ? qrSize + 4 * u : 0);
    const rows = [];
    if (C.place || C.address) {
        rows.push(fit(K, [C.place, C.address].filter(Boolean).join(', '), T({ bold: true, upper: true, track: 0.06, lh: 1.25 }), { w: factsW, maxLines: 2, min: s * 0.7, max: s }));
    }
    if (when.time) {
        rows.push(fit(K, when.time, T({ bold: true, upper: true, track: 0.06, balance: false }), { w: factsW, maxLines: 1, min: s * 0.7, max: s }));
    }
    const priceLine = [C.price, C.line].filter(Boolean).join('  /  ');
    if (priceLine) {
        rows.push(fit(K, priceLine, T({ lh: 1.25 }), { w: factsW, maxLines: 2, min: s * 0.7, max: s * 0.95 }));
    }
    if (C.host) {
        rows.push(fit(K, C.host, T({ upper: true, track: 0.14, balance: false }), { w: factsW, maxLines: 1, min: s * 0.55, max: s * 0.75 }));
    }
    const factsH = Math.max(rows.reduce((a, b) => a + b.height + 1.8 * u, 0), qrSize);
    const dateB = bigDate ? fit(K, bigDate, D({ upper: true, lh: 0.92, balance: false }), { w: tw, maxLines: 1, min: 4 * u, max: (land ? 10 : 11) * u }) : null;
    const tagline = C.tagline ? fit(K, C.tagline, T({ bold: true, upper: true, track: 0.1, lh: 1.25 }), { w: tw, maxLines: 2, min: 1.8 * u, max: (land ? 2.4 : 2.7) * u }) : null;
    const titleRoom = bottom - top - (dateB ? dateB.height + 2.5 * u : 0) - (tagline ? tagline.height + 3 * u : 0) - factsH - 6 * u;
    const title = fit(K, C.title, D({ upper: true, lh: 0.88 }), { w: tw, maxH: titleRoom, maxLines: 4, min: 5 * u, max: (land ? 18 : 22) * u });

    let y = top;
    const x = X(K, tx, tw);
    y = drawBlock(K, dateB, x, y, tw, 'start', acc);
    if (dateB) {
        y += 2.5 * u;
    }
    y = drawBlock(K, title, x, y, tw, 'start', ink);
    if (tagline) {
        y = drawBlock(K, tagline, x, y + 3 * u, tw, 'start', ink);
    }
    let fy = bottom - factsH;
    fillRect(ctx, x, fy - 3 * u, tw, 0.3 * u, acc);
    const fx = X(K, tx, factsW);
    rows.forEach((b, i) => {
        fy = drawBlock(K, b, fx, fy, factsW, 'start', i === rows.length - 1 && C.host ? acc : ink) + 1.8 * u;
    });
    if (K.assets.logo) {
        drawLogo(K, X(K, W - m, 0), m + K.safeTop, 7 * u, land ? bg : '#000000', 'end');
    }
    if (qrSize) {
        drawQr(K, X(K, tx + tw - qrSize, qrSize), bottom - qrSize, qrSize, bg, ink, 0.02);
    } else if (C.link) {
        const lb = linkBlock(K, tw * 0.45, s);
        drawBlock(K, lb, X(K, tx + tw * 0.55, tw * 0.45), bottom - lb.height, tw * 0.45, 'end', acc);
    }
    grain(K, 0.12);
}

/** A field of dots that grow towards the bottom: the gig poster's picture when there is no photo. */
function halftone(K, x, y, w, h, color) {
    const { ctx, u } = K;
    ctx.save();
    ctx.beginPath();
    ctx.rect(x, y, w, h);
    ctx.clip();
    const step = 2.4 * u;
    ctx.fillStyle = color;
    for (let j = 0; j * step < h + step; j++) {
        for (let i = 0; i * step < w + step; i++) {
            const px = x + i * step + (j % 2 ? step / 2 : 0);
            const py = y + j * step;
            const dx = (px - (x + w * 0.7)) / w;
            const dy = (py - (y + h * 0.35)) / h;
            const t = Math.min(1, Math.max(0, 1.05 - Math.sqrt(dx * dx * 1.4 + dy * dy) * 1.5));
            const r = step * 0.48 * t;
            if (r > 0.25) {
                ctx.beginPath();
                ctx.arc(px, py, r, 0, Math.PI * 2);
                ctx.fill();
            }
        }
    }
    ctx.restore();
}

/** Elegant: a deep ground, a fine double frame, a serif name, everything centred. */
function elegant(K) {
    const { ctx, W, H, u, C } = K;
    const land = K.orient === 'landscape';
    const bg = darkenTo(mix(K.accent, '#0d0e18', 0.8), 0.02);
    const ivory = '#f5efe4';
    const gold = readableOn(mix(K.accent, '#e6d3a0', 0.62), bg, 4.5);
    fillRect(ctx, 0, 0, W, H, bg);
    const f1 = 3.4 * u;
    ctx.strokeStyle = gold;
    ctx.lineWidth = 0.24 * u;
    ctx.strokeRect(f1, f1 + K.safeTop * 0.4, W - 2 * f1, H - 2 * f1 - (K.safeTop + K.safeBottom) * 0.4);
    ctx.lineWidth = 0.1 * u;
    ctx.strokeRect(f1 + 1.1 * u, f1 + 1.1 * u + K.safeTop * 0.4, W - 2 * f1 - 2.2 * u, H - 2 * f1 - 2.2 * u - (K.safeTop + K.safeBottom) * 0.4);

    const m = 10 * u;
    const top = m + K.safeTop;
    const bottom = H - m - K.safeBottom;
    const photo = K.assets.photo;
    let colX = m;
    let colW = W - 2 * m;
    let archBox = null;
    if (photo && land) {
        const aw = H * 0.5;
        const ah = H - 2 * m;
        archBox = { x: X(K, W - m - aw, aw), y: m, w: aw, h: ah };
        colW = W - 3 * m - aw;
    }
    const s = (land ? 2.9 : K.tall ? 3.7 : 2.8) * u;
    const host = C.host ? fit(K, C.host, T({ upper: true, track: 0.3, balance: false }), { w: colW, maxLines: 1, min: 1.5 * u, max: (land ? 2.2 : K.tall ? 2.6 : 2.2) * u }) : null;
    const tagline = C.tagline ? fit(K, C.tagline, T({ lh: 1.35 }), { w: colW * 0.86, maxLines: 2, min: 2.2 * u, max: (land ? 2.8 : 3.2) * u }) : null;
    // The QR code sits in the frame's bottom corner; the centred lines below the name keep clear
    // of it on both sides.
    const lowW0 = C.qrText ? Math.min(colW, W - 2 * (m + (land ? 11 : 11.5) * u + 2 * u) - 2 * u) : colW;
    const dateB = C.when.long ? fit(K, C.when.long, T({ upper: true, track: 0.16, balance: false }), { w: lowW0, maxLines: 1, min: s * 0.6, max: s * 0.9 }) : null;
    const timeB = C.when.time ? fit(K, C.when.time, T({ bold: true, upper: true, track: 0.12, balance: false }), { w: lowW0, maxLines: 1, min: s * 0.6, max: s * 0.85 }) : null;
    const placeB = C.place ? fit(K, C.place, T({ bold: true, lh: 1.25 }), { w: lowW0, maxLines: 2, min: s * 0.7, max: s }) : null;
    const addrB = C.address ? fit(K, C.address, T({ lh: 1.25 }), { w: lowW0, maxLines: 2, min: s * 0.65, max: s * 0.9 }) : null;
    const priceB = C.price ? fit(K, C.price, T({ bold: true, upper: true, track: 0.12, lh: 1.25 }), { w: lowW0, maxLines: 2, min: s * 0.6, max: s * 0.85 }) : null;
    const lineB = C.line ? fit(K, C.line, T({ lh: 1.3 }), { w: Math.min(colW * 0.9, lowW0), maxLines: 2, min: s * 0.6, max: s * 0.85 }) : null;
    const qrSize = C.qrText ? (land ? 11 : 11.5) * u : 0;
    const groups = [[dateB, timeB], [placeB, addrB], [priceB], [lineB]].map((g) => g.filter(Boolean)).filter((g) => g.length);
    const groupGap = 3 * u;
    const factsH = groups.reduce((a, g) => a + g.reduce((b, x) => b + x.height + 1.4 * u, -1.4 * u) + groupGap, -groupGap);
    const ornament = 5 * u;
    // The logo crowns the column, above the host.
    const logoH = K.assets.logo ? (land ? 5.5 : 6) * u : 0;
    const head = (logoH ? logoH + 3 * u : 0) + (host ? host.height + 4 * u : 0);

    if (photo && !land) {
        let aw = Math.min(colW * (K.tall ? 0.62 : 0.5), W * 0.5);
        const room = bottom - top - head - 20 * u - (tagline ? tagline.height + 3 * u : 0) - ornament - Math.max(0, factsH) - 10 * u;
        const ah = Math.max(12 * u, Math.min(aw * 1.3, room));
        // An arch is taller than it is wide; with little height, it narrows rather than flattens.
        aw = Math.min(aw, ah / 1.15);
        archBox = { x: (W - aw) / 2, y: top + head + 1.2 * u, w: aw, h: ah };
    }
    if (archBox && photo) {
        const { x, y, w, h } = archBox;
        ctx.save();
        ctx.beginPath();
        ctx.moveTo(x, y + h);
        ctx.lineTo(x, y + w / 2);
        ctx.arc(x + w / 2, y + w / 2, w / 2, Math.PI, 0);
        ctx.lineTo(x + w, y + h);
        ctx.closePath();
        ctx.clip();
        drawPhoto(K, x, y, w, h);
        ctx.restore();
        ctx.strokeStyle = gold;
        ctx.lineWidth = 0.18 * u;
        ctx.beginPath();
        const o = 1.2 * u;
        ctx.moveTo(x - o, y + h + o);
        ctx.lineTo(x - o, y + w / 2);
        ctx.arc(x + w / 2, y + w / 2, w / 2 + o, Math.PI, 0);
        ctx.lineTo(x + w + o, y + h + o);
        ctx.closePath();
        ctx.stroke();
    }

    let y = top;
    const tx = X(K, colX, colW);
    if (logoH) {
        drawLogo(K, tx + colW / 2, y, logoH, bg, 'center');
        y += logoH + 3 * u;
    }
    if (host) {
        y = drawBlock(K, host, tx, y, colW, 'center', gold) + 4 * u;
    }
    if (archBox && photo && !land) {
        y = archBox.y + archBox.h + 1.2 * u + 6 * u;
    }
    const titleRoom = bottom - y - (tagline ? tagline.height + 3 * u : 0) - ornament - factsH - 4 * u;
    const title = fit(K, C.title, D({ lh: 1.0 }), { w: colW, maxH: titleRoom, maxLines: 3, min: 4.5 * u, max: (land ? 13 : K.tall ? 15 : photo ? 10 : 13) * u });
    const contentH = (title ? title.height : 0) + (tagline ? tagline.height + 3 * u : 0) + ornament + factsH;
    if (!(archBox && photo && !land)) {
        y = Math.max(y, top + (bottom - top - contentH) / 2 - (host && !land ? 0 : 0));
        y = Math.max(y, top + head);
    }
    y = drawBlock(K, title, tx, y, colW, 'center', ivory);
    if (tagline) {
        y = drawBlock(K, tagline, X(K, colX + colW * 0.07, colW * 0.86), y + 3 * u, colW * 0.86, 'center', ivory);
    }
    // The ornament: two rules and a diamond.
    const oy = y + ornament / 2;
    const cx = tx + colW / 2;
    ctx.fillStyle = gold;
    ctx.fillRect(cx - 9 * u, oy - 0.06 * u, 6.6 * u, 0.12 * u);
    ctx.fillRect(cx + 2.4 * u, oy - 0.06 * u, 6.6 * u, 0.12 * u);
    ctx.beginPath();
    ctx.moveTo(cx, oy - 1.1 * u);
    ctx.lineTo(cx + 1.1 * u, oy);
    ctx.lineTo(cx, oy + 1.1 * u);
    ctx.lineTo(cx - 1.1 * u, oy);
    ctx.closePath();
    ctx.fill();
    y += ornament;
    groups.forEach((g) => {
        g.forEach((b, i) => {
            const color = b === timeB || b === priceB ? gold : ivory;
            y = drawBlock(K, b, X(K, colX + (colW - colW) / 2, colW), y, colW, 'center', color) + (i < g.length - 1 ? 1.4 * u : 0);
        });
        y += groupGap;
    });
    if (qrSize) {
        drawQr(K, X(K, W - m + 4 * u - qrSize, qrSize), H - m + 4 * u - K.safeBottom - qrSize, qrSize, bg, ivory, 0.04);
    } else if (C.link) {
        const lb = linkBlock(K, colW, s * 0.85);
        drawBlock(K, lb, tx, bottom - lb.height, colW, 'center', gold);
    }
}

/** Festival: bright light on a dark ground, a friendly heavy name, a price sticker. */
function festival(K) {
    const { ctx, W, H, u, C } = K;
    const land = K.orient === 'landscape';
    const base = darkenTo(mix(K.accent, '#12061f', 0.62), 0.02);
    const c1 = darkenTo(K.accent, 0.17);
    const c2 = darkenTo(shiftHue(K.accent, -35, 0, 0.1), 0.15);
    const c3 = darkenTo(shiftHue(K.accent, -80, 0, 0.1), 0.13);
    glow(K, base, [
        [c1, 0.0, 0.0, 0.85, 1],
        [c2, 1.0, 0.25, 0.75, 1],
        [c3, 0.15, 1.0, 0.8, 1],
        [c1, 0.95, 0.95, 0.5, 0.8],
    ]);
    const white = '#ffffff';
    const m = 6.5 * u;
    const top = m + K.safeTop;
    const bottom = H - m - K.safeBottom;
    const photo = K.assets.photo;
    const s = (land ? 2.7 : K.tall ? 3.5 : 3) * u;
    const colX = m;
    const colW = land ? W * 0.56 - m : W - 2 * m;
    const align = land ? 'start' : 'center';
    const tx = X(K, colX, colW);
    const qrSize = C.qrText ? (land ? 14 : 12) * u : 0;
    // On a tall or square flyer the QR code takes the bottom corner and the centred facts keep
    // clear of it on both sides; on a landscape one it sits under the photo.
    const factsW = qrSize && !land ? colW - 2 * (qrSize + 3 * u) : colW;
    const logoH = K.assets.logo ? 6 * u : 0;

    const host = C.host ? fit(K, C.host, T({ bold: true, upper: true, track: 0.2, balance: false }), { w: colW, maxLines: 1, min: 1.6 * u, max: (land ? 2.1 : 2.4) * u }) : null;
    const head = (logoH ? logoH + 3 * u : 0) + (host ? host.height + 4 * u : 0);
    const tagline = C.tagline ? fit(K, C.tagline, T({ bold: true, lh: 1.2 }), { w: colW, maxLines: 2, min: 2.3 * u, max: (land ? 3 : 3.6) * u }) : null;
    const pillText = [C.when.short, C.when.time].filter(Boolean).join('  ·  ');
    const pill = pillText ? fit(K, pillText, T({ bold: true, balance: false }), { w: factsW - 2.4 * s, maxLines: 1, min: s * 0.55, max: s }) : null;
    const placeText = [C.place, C.address].filter(Boolean).join(', ');
    const placeB = placeText ? fit(K, placeText, T({ bold: true, lh: 1.25 }), { w: factsW, maxLines: 2, min: s * 0.7, max: s }) : null;
    const lineB = C.line ? fit(K, C.line, T({ lh: 1.25 }), { w: factsW, maxLines: 2, min: s * 0.65, max: s * 0.9 }) : null;
    const pillH = pill ? pill.height + s * 1.7 : 0;
    const factsH = (pillH ? pillH + 3 * u : 0) + (placeB ? placeB.height + 2 * u : 0) + (lineB ? lineB.height + 2 * u : 0);

    let circle = null;
    if (photo) {
        if (land) {
            const r = H * 0.3;
            circle = { cx: X(K, W * 0.78 - r, 2 * r) + r, cy: H * 0.48, r };
        } else {
            const r = Math.min(colW * 0.36, (bottom - top) * (K.tall ? 0.17 : 0.16));
            circle = { cx: W / 2, cy: top + head + r + 1.2 * u, r };
        }
    }
    const sr = circle ? Math.min(12 * u, Math.max(8 * u, circle.r * 0.5)) : (land ? 11 : 12) * u;
    // Without a photo the sticker sits in the top corner, so the name starts below it.
    const stickerFloor = C.price && !photo && !land ? top + sr * 1.9 + 2 * u : 0;
    let y = top;
    if (logoH) {
        drawLogo(K, align === 'center' ? W / 2 : X(K, colX, 0), y, logoH, mix(c1, base, 0.5), align);
        y += logoH + 3 * u;
    }
    if (host) {
        y = drawBlock(K, host, tx, y, colW, align, white) + 4 * u;
    }
    y = Math.max(y, stickerFloor);
    if (circle && !land) {
        y = circle.cy + circle.r + 6 * u;
    }
    const foot = land ? factsH : Math.max(factsH, qrSize ? qrSize + 2 * u : 0);
    const titleRoom = bottom - y - (tagline ? tagline.height + 3 * u : 0) - foot - 4 * u;
    const title = fit(K, C.title, D({ lh: 0.96 }), { w: colW, maxH: titleRoom, maxLines: 4, min: 5 * u, max: (land ? 14 : photo ? 13 : 17) * u });
    const block = (title ? title.height : 0) + (tagline ? tagline.height + 3 * u : 0);
    if (land) {
        y = Math.max(y, top + (bottom - top - block - factsH - 4 * u) / 2);
    } else if (!photo) {
        y = Math.max(y, y + (bottom - y - foot - block) * 0.38);
    }

    if (circle) {
        ctx.fillStyle = white;
        ctx.beginPath();
        ctx.arc(circle.cx, circle.cy, circle.r + 1.1 * u, 0, Math.PI * 2);
        ctx.fill();
        ctx.save();
        ctx.beginPath();
        ctx.arc(circle.cx, circle.cy, circle.r, 0, Math.PI * 2);
        ctx.clip();
        drawPhoto(K, circle.cx - circle.r, circle.cy - circle.r, circle.r * 2, circle.r * 2);
        ctx.restore();
    }

    ctx.save();
    ctx.shadowColor = 'rgba(0,0,0,0.35)';
    ctx.shadowBlur = 2 * u * K.scale;
    ctx.shadowOffsetY = 0.5 * u * K.scale;
    y = drawBlock(K, title, tx, y, colW, align, white);
    ctx.restore();
    if (tagline) {
        y = drawBlock(K, tagline, tx, y + 3 * u, colW, align, white);
    }
    let fy = land ? y + 4 * u : bottom - factsH + 2 * u;
    if (pill) {
        const pw = pill.widest + s * 2.4;
        const px = align === 'center' ? (W - pw) / 2 : X(K, colX, pw);
        ctx.fillStyle = white;
        roundRect(ctx, px, fy, pw, pillH, pillH / 2);
        ctx.fill();
        drawBlock(K, pill, px, fy + (pillH - pill.height) / 2, pw, 'center', darkenTo(mix(K.accent, '#120624', 0.45), 0.05));
        fy += pillH + 3 * u;
    }
    if (placeB) {
        fy = drawBlock(K, placeB, tx, fy, colW, align, white) + 2 * u;
    }
    if (lineB) {
        fy = drawBlock(K, lineB, tx, fy, colW, align, white) + 2 * u;
    }

    // The price, on a sticker.
    if (C.price) {
        let sx;
        let sy;
        if (circle) {
            sx = circle.cx + (K.rtl ? -1 : 1) * circle.r * 0.82;
            sy = circle.cy + circle.r * 0.42;
        } else {
            sy = top + sr * 0.9;
            sx = K.rtl ? m + sr : W - m - sr;
        }
        const fill = shiftHue(K.accent, 55, 0.08, 0.15);
        ctx.save();
        ctx.translate(sx, sy);
        ctx.rotate((K.rtl ? 10 : -10) * Math.PI / 180);
        ctx.fillStyle = fill;
        ctx.beginPath();
        const points = 18;
        for (let i = 0; i < points * 2; i++) {
            const rr = i % 2 ? sr * 0.88 : sr;
            const a = (i / (points * 2)) * Math.PI * 2;
            ctx.lineTo(Math.cos(a) * rr, Math.sin(a) * rr);
        }
        ctx.closePath();
        ctx.fill();
        const pb = fit(K, C.price, D({ lh: 1.0 }), { w: sr * 1.35, maxH: sr * 1.1, maxLines: 3, min: sr * 0.16, max: sr * 0.5 });
        drawBlock(K, pb, -sr, -pb.height / 2, 2 * sr, 'center', inkOn(fill));
        ctx.restore();
    }
    if (qrSize) {
        drawQr(K, X(K, W - m - qrSize, qrSize), bottom - qrSize, qrSize, '#111111', '#ffffff', 0.12);
    } else if (C.link) {
        const lb = linkBlock(K, colW, s * 0.9);
        drawBlock(K, lb, tx, land ? fy : bottom - lb.height, colW, align, white);
    }
    grain(K, 0.06);
}

/** Corporate: white, a photo band cut on the diagonal, the facts in a tidy grid with icons. */
function corporate(K) {
    const { ctx, W, H, u, C } = K;
    const land = K.orient === 'landscape';
    const white = '#ffffff';
    const ink = '#0f172a';
    const muted = '#475569';
    const acc = readableOn(K.accent, white, 4.5);
    const tint = mix(acc, white, 0.88);
    fillRect(ctx, 0, 0, W, H, white);
    const m = 7 * u;
    const bandH = C.host || C.link || K.assets.logo ? (land ? 8.5 : K.tall ? 9 : 10) * u : 0;
    const bottom = H - bandH - (bandH ? 5 * u : m) - K.safeBottom * 0.6;

    // The picture band, cut on a slant.
    let heroH;
    ctx.save();
    ctx.beginPath();
    if (land) {
        const hx = W * 0.54;
        if (K.rtl) {
            ctx.moveTo(0, 0);
            ctx.lineTo(W - hx + 8 * u, 0);
            ctx.lineTo(W - hx, H);
            ctx.lineTo(0, H);
        } else {
            ctx.moveTo(hx, 0);
            ctx.lineTo(W, 0);
            ctx.lineTo(W, H);
            ctx.lineTo(hx + 8 * u, H);
        }
        heroH = 0;
    } else {
        heroH = H * (K.tall ? 0.38 : K.orient === 'square' ? 0.36 : 0.38);
        ctx.moveTo(0, 0);
        ctx.lineTo(W, 0);
        ctx.lineTo(W, K.rtl ? heroH : heroH - 7 * u);
        ctx.lineTo(0, K.rtl ? heroH - 7 * u : heroH);
    }
    ctx.closePath();
    ctx.clip();
    const hb = land ? { x: X(K, W * 0.54, W * 0.46), y: 0, w: W * 0.46, h: H } : { x: 0, y: 0, w: W, h: heroH };
    if (K.assets.photo) {
        drawPhoto(K, hb.x, hb.y, hb.w, hb.h);
    } else {
        const g = ctx.createLinearGradient(hb.x, hb.y, hb.x + hb.w, hb.y + hb.h);
        g.addColorStop(0, K.accent);
        g.addColorStop(1, shiftHue(K.accent, 22, -0.12));
        ctx.fillStyle = g;
        ctx.fillRect(hb.x, hb.y, hb.w, hb.h);
        // A grid of dots across the colour, for texture.
        ctx.fillStyle = rgba(inkOn(K.accent), 0.14);
        const step = 3.2 * u;
        for (let yy = hb.y + step; yy < hb.y + hb.h; yy += step) {
            for (let xx = hb.x + step; xx < hb.x + hb.w; xx += step) {
                ctx.beginPath();
                ctx.arc(xx, yy, 0.28 * u, 0, Math.PI * 2);
                ctx.fill();
            }
        }
    }
    ctx.restore();

    if (K.assets.logo) {
        const lh = (land ? 6 : 7) * u;
        const pad = 1.6 * u;
        const lx = land ? X(K, m, 0) : X(K, m, 0);
        const ratio = K.assets.logo.width / K.assets.logo.height;
        const lw = Math.min(lh * ratio, lh * 3.2);
        const boxW = lw + pad * 2;
        const bx = (K.rtl ? lx - boxW : lx);
        ctx.fillStyle = white;
        roundRect(ctx, bx, (land ? m : 4 * u) + K.safeTop, boxW, lh + pad * 2, 1.4 * u);
        ctx.fill();
        drawLogo(K, bx + pad + (K.rtl ? lw : 0), (land ? m : 4 * u) + K.safeTop + pad, lh, white);
    }

    const colX = m;
    const colW = land ? W * 0.5 - m - 2 * u : W - 2 * m;
    const top = land ? m + K.safeTop + (K.assets.logo ? 12 * u : 0) : heroH + 3 * u;
    const s = (land ? 2.3 : K.tall ? 3.1 : 2.5) * u;
    const qrSize = C.qrText ? (land ? 12 : 13) * u : 0;
    const eyebrow = C.when.long ? fit(K, C.when.long, T({ bold: true, upper: true, track: 0.12, balance: false }), { w: colW, maxLines: 1, min: 1.5 * u, max: (land ? 2 : 2.3) * u }) : null;
    const tagline = C.tagline ? fit(K, C.tagline, T({ lh: 1.3 }), { w: colW, maxLines: 2, min: 2.2 * u, max: (land ? 2.8 : 3.2) * u }) : null;

    // The facts, two to a row where there is room.
    const items = [];
    if (C.when.time || (C.when.long && !eyebrow)) {
        items.push({ icon: 'clock', main: C.when.time || C.when.long, sub: '' });
    }
    if (C.place || C.address) {
        items.push({ icon: C.online ? 'globe' : 'pin', main: C.place || C.address, sub: C.place ? C.address : '' });
    }
    if (C.price) {
        items.push({ icon: 'ticket', main: C.price, sub: '' });
    }
    const gridW = colW - (qrSize ? qrSize + 4 * u : 0);
    const perRow = !K.tall && !land && items.length > 1 ? 2 : 1;
    const gap = 3 * u;
    const cellW = (gridW - gap * (perRow - 1)) / perRow;
    const chip = s * 2.3;
    const cells = items.map((it) => {
        const w = cellW - chip - 1.6 * u;
        const main = fit(K, it.main, T({ bold: true, lh: 1.2 }), { w, maxLines: 2, min: s * 0.7, max: s });
        const sub = it.sub ? fit(K, it.sub, T({ lh: 1.2 }), { w, maxLines: 2, min: s * 0.65, max: s * 0.9 }) : null;

        return { it, main, sub, h: Math.max(chip, main.height + (sub ? s * 0.45 + sub.height : 0)) };
    });
    const rowsH = [];
    for (let i = 0; i < cells.length; i += perRow) {
        rowsH.push(Math.max(...cells.slice(i, i + perRow).map((c) => c.h)));
    }
    const gridH = rowsH.reduce((a, b) => a + b, 0) + Math.max(0, rowsH.length - 1) * gap;
    const lineB = C.line ? fit(K, C.line, T({ lh: 1.3 }), { w: gridW, maxLines: 2, min: s * 0.65, max: s * 0.9 }) : null;
    const footH = Math.max(gridH + (lineB ? 2.4 * u + lineB.height : 0), qrSize);
    const titleRoom = bottom - top - (eyebrow ? eyebrow.height + 2.6 * u : 0) - (tagline ? tagline.height + 2.6 * u : 0) - footH - 5 * u;
    const title = fit(K, C.title, D({ lh: 1.05 }), { w: colW, maxH: titleRoom, maxLines: 4, min: 4.5 * u, max: (land ? 9.5 : K.tall ? 11 : 9) * u });

    const tx = X(K, colX, colW);
    let y = land ? Math.max(top, top + (bottom - top - ((eyebrow ? eyebrow.height + 2.6 * u : 0) + (title ? title.height : 0) + (tagline ? tagline.height + 2.6 * u : 0) + 5 * u + footH)) / 2) : top;
    if (eyebrow) {
        y = drawBlock(K, eyebrow, tx, y, colW, 'start', acc) + 2.6 * u;
    }
    y = drawBlock(K, title, tx, y, colW, 'start', ink);
    if (tagline) {
        y = drawBlock(K, tagline, tx, y + 2.6 * u, colW, 'start', muted);
    }
    let gy = land ? y + 5 * u : Math.max(y + 5 * u, bottom - footH);
    const gridTop = gy;
    for (let r = 0; r < rowsH.length; r++) {
        cells.slice(r * perRow, r * perRow + perRow).forEach((c, i) => {
            const cx = colX + i * (cellW + gap);
            ctx.fillStyle = tint;
            roundRect(ctx, X(K, cx, chip), gy, chip, chip, chip * 0.28);
            ctx.fill();
            drawIcon(K, c.it.icon, X(K, cx, chip) + chip * 0.22, gy + chip * 0.22, chip * 0.56, acc, 1.8);
            const w = cellW - chip - 1.6 * u;
            const textTop = gy + Math.max(0, (chip - c.main.height - (c.sub ? s * 0.45 + c.sub.height : 0)) / 2);
            const by = drawBlock(K, c.main, X(K, cx + chip + 1.6 * u, w), textTop, w, 'start', ink);
            if (c.sub) {
                drawBlock(K, c.sub, X(K, cx + chip + 1.6 * u, w), by + s * 0.45, w, 'start', muted);
            }
        });
        gy += rowsH[r] + gap;
    }
    if (lineB) {
        drawBlock(K, lineB, X(K, colX, gridW), gridTop + gridH + 2.4 * u, gridW, 'start', muted);
    }
    if (qrSize) {
        drawQr(K, X(K, colX + colW - qrSize, qrSize), gridTop, qrSize, ink, '#ffffff', 0.04);
        ctx.strokeStyle = '#e2e8f0';
        ctx.lineWidth = 0.15 * u;
        roundRect(ctx, X(K, colX + colW - qrSize, qrSize), gridTop, qrSize, qrSize, qrSize * 0.04);
        ctx.stroke();
    }

    // The band at the foot: the host, and the link.
    if (bandH) {
        const by = H - bandH;
        fillRect(ctx, 0, by, W, bandH, K.accent);
        const bandInk = inkOn(K.accent);
        const bs = bandH * 0.3;
        const linkW = C.link ? Math.min(W * 0.45, textWidth(K, C.link, T({ bold: true }), bs) + 1) : 0;
        if (C.host) {
            const hb2 = fit(K, C.host, T({ bold: true, balance: false }), { w: W - 2 * m - linkW - 3 * u, maxLines: 1, min: bs * 0.6, max: bs });
            drawBlock(K, hb2, X(K, m, W - 2 * m), by + (bandH - hb2.height) / 2, W - 2 * m, 'start', bandInk);
        }
        if (C.link) {
            const lb = fit(K, C.link, T({ bold: true, balance: false }), { w: W * 0.45, maxLines: 1, min: bs * 0.6, max: bs });
            drawBlock(K, lb, X(K, m, W - 2 * m), by + (bandH - lb.height) / 2, W - 2 * m, 'end', bandInk);
        }
    }
}

const DRAW = { spotlight, bold, minimal, retro, gig, elegant, festival, corporate };

/**
 * Draws the flyer the state describes at `size` on `ctx`, whose canvas is `scale` times the
 * size's own pixels (1 for a download, less for the preview and the thumbnails).
 * `assets` holds the photo and the logo as prepared by the maker (image, width, height, and for
 * the photo a small grid of its luminance; for the logo its tone and whether it is see-through).
 */
export function renderFlyer(ctx, { state, size, design, scale = 1, assets = {}, pageLang = 'en' }) {
    const S = SIZES[size] || SIZES.square;
    const C = buildContentParts(state, pageLang);
    const K = {
        ctx,
        W: S.w,
        H: S.h,
        u: Math.min(S.w, S.h) / 100,
        orient: S.w > S.h * 1.15 ? 'landscape' : S.h > S.w * 1.15 ? 'portrait' : 'square',
        tall: S.h / S.w > 1.6,
        safeTop: S.h * (S.safeTop || 0),
        safeBottom: S.h * (S.safeBottom || 0),
        C,
        dir: C.dir,
        rtl: C.dir === 'rtl',
        accent: state.accent,
        pairing: pairingFor(design || state.design, state.fonts),
        state,
        assets,
        scale,
    };
    ctx.save();
    ctx.setTransform(scale, 0, 0, scale, 0, 0);
    ctx.clearRect(0, 0, S.w, S.h);
    ctx.imageSmoothingQuality = 'high';
    (DRAW[design || state.design] || spotlight)(K);
    ctx.restore();
}

/** A sentence describing the flyer, for the preview's text alternative. */
export function describeFlyer(state, pageLang = 'en') {
    const C = buildContentParts(state, pageLang);
    const design = DESIGNS.find((d) => d.id === state.design)?.label || '';
    const size = SIZES[state.size]?.label || '';
    const parts = [C.title, C.tagline, [C.when.long, C.when.time].filter(Boolean).join(', '), [C.place, C.address].filter(Boolean).join(', '), C.price, C.line, C.host, C.link]
        .filter(Boolean);

    return `${design} flyer, ${size}: ${parts.join('. ') || 'no details yet'}.`;
}
