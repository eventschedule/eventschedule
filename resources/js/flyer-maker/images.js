/**
 * The flyer maker's pictures and files: reading a photo or a logo from the visitor's own disk,
 * keeping a copy in this browser, and the PNG and printed page made from the drawing.
 *
 * Nothing is uploaded. A chosen file is decoded in the page, scaled down to what the largest
 * print size can use, and kept in memory; a smaller copy is kept in localStorage so the flyer is
 * still there after a reload (when it fits: storage is a few megabytes, and a photo that does not
 * fit is simply not kept, which the maker says).
 */
import { SIZES, renderFlyer } from './render.js';
import { fileName } from './flyer.js';

/** The longest side a photo is kept at in memory: enough for A4 at 300 dpi, full bleed. */
export const PHOTO_MAX = 3600;
const PHOTO_STORED_MAX = 1800;
const LOGO_MAX = 1000;

function canvasOf(w, h) {
    const c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(w));
    c.height = Math.max(1, Math.round(h));

    return c;
}

async function decode(source) {
    if (typeof source !== 'string' && typeof window.createImageBitmap === 'function') {
        try {
            return await window.createImageBitmap(source);
        } catch (e) {
            // Fall through to an <img>, which some formats need.
        }
    }
    const url = typeof source === 'string' ? source : URL.createObjectURL(source);
    try {
        const img = new Image();
        img.decoding = 'async';
        img.src = url;
        await img.decode();

        return img;
    } finally {
        if (typeof source !== 'string') {
            URL.revokeObjectURL(url);
        }
    }
}

/** A picture (a File, a Blob or a data: address) as a canvas no larger than maxSide. */
export async function loadPicture(source, maxSide) {
    const img = await decode(source);
    const w = img.width || img.naturalWidth;
    const h = img.height || img.naturalHeight;
    if (!w || !h) {
        throw new Error('empty image');
    }
    const k = Math.min(1, maxSide / Math.max(w, h));
    const canvas = canvasOf(w * k, h * k);
    const g = canvas.getContext('2d');
    g.imageSmoothingQuality = 'high';
    g.drawImage(img, 0, 0, canvas.width, canvas.height);
    if (typeof img.close === 'function') {
        img.close();
    }

    return canvas;
}

let counter = 0;

/** A photo, ready to draw: with a small grid of its luminance, which the scrims are made from. */
export function photoAsset(canvas) {
    const gridW = 48;
    const gridH = Math.max(8, Math.round((48 * canvas.height) / canvas.width));
    const small = canvasOf(gridW, gridH);
    const g = small.getContext('2d');
    g.drawImage(canvas, 0, 0, gridW, gridH);
    const d = g.getImageData(0, 0, gridW, gridH).data;
    const grid = new Float32Array(gridW * gridH);
    const lin = (v) => {
        const s = v / 255;

        return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    };
    for (let i = 0; i < grid.length; i++) {
        grid[i] = 0.2126 * lin(d[i * 4]) + 0.7152 * lin(d[i * 4 + 1]) + 0.0722 * lin(d[i * 4 + 2]);
    }
    counter += 1;

    return { image: canvas, width: canvas.width, height: canvas.height, grid, gridW, gridH, id: `p${counter}` };
}

/** A logo, ready to draw: with its average colour and whether it has a see-through background. */
export function logoAsset(canvas) {
    const n = 40;
    const small = canvasOf(n, n);
    const g = small.getContext('2d');
    g.drawImage(canvas, 0, 0, n, n);
    const d = g.getImageData(0, 0, n, n).data;
    let r = 0;
    let gr = 0;
    let b = 0;
    let weight = 0;
    let clear = 0;
    for (let i = 0; i < d.length; i += 4) {
        const a = d[i + 3] / 255;
        if (a < 0.95) {
            clear++;
        }
        r += d[i] * a;
        gr += d[i + 1] * a;
        b += d[i + 2] * a;
        weight += a;
    }
    const hex = (v) => Math.round(v).toString(16).padStart(2, '0');
    const tone = weight ? `#${hex(r / weight)}${hex(gr / weight)}${hex(b / weight)}` : '#888888';
    counter += 1;

    return { image: canvas, width: canvas.width, height: canvas.height, tone, transparent: clear > n * n * 0.05, id: `l${counter}` };
}

/** The copy kept in localStorage: a JPEG for a photo, a PNG (which keeps transparency) for a logo. */
export function storedCopy(canvas, kind) {
    const max = kind === 'photo' ? PHOTO_STORED_MAX : LOGO_MAX;
    const k = Math.min(1, max / Math.max(canvas.width, canvas.height));
    const c = canvasOf(canvas.width * k, canvas.height * k);
    c.getContext('2d').drawImage(canvas, 0, 0, c.width, c.height);

    return kind === 'photo' ? c.toDataURL('image/jpeg', 0.86) : c.toDataURL('image/png');
}

export const LIMITS = { PHOTO_MAX, LOGO_MAX };

/** The flyer at its full size, on a canvas of its own. */
export function flyerCanvas(state, assets, pageLang, size = state.size) {
    const S = SIZES[size];
    const canvas = canvasOf(S.w, S.h);
    renderFlyer(canvas.getContext('2d'), { state, size, design: state.design, scale: 1, assets, pageLang });

    return canvas;
}

function toBlob(canvas, type = 'image/png', quality) {
    return new Promise((resolve) => canvas.toBlob(resolve, type, quality));
}

/** The flyer as a PNG file at its full size, for the system's share sheet, or null. */
export async function flyerFile(state, assets, pageLang, size = state.size) {
    const blob = await toBlob(flyerCanvas(state, assets, pageLang, size));
    if (!blob || typeof File === 'undefined') {
        return null;
    }

    return new File([blob], fileName(state.title, state.design, size, 'png'), { type: 'image/png' });
}

/** Whether this browser's share sheet takes a picture (most phones; few desktop browsers). */
export function canShareFiles() {
    try {
        return typeof navigator !== 'undefined' && typeof navigator.canShare === 'function'
            && navigator.canShare({ files: [new File([new Uint8Array(8)], 'flyer.png', { type: 'image/png' })] });
    } catch (e) {
        return false;
    }
}

/** Downloads the flyer as a PNG at its full size. Answers false when the browser could not make one. */
export async function downloadPng(state, assets, pageLang, size = state.size) {
    const blob = await toBlob(flyerCanvas(state, assets, pageLang, size));
    if (!blob) {
        return false;
    }
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = fileName(state.title, state.design, size, 'png');
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 2000);

    return true;
}

let pageSheet = null;

/**
 * Prints the flyer alone: the drawing goes into `root` (a sibling of everything else on <body>,
 * which the page's print rules hide) and the page is sized to it. A4 and US Letter fill their own
 * sheet edge to edge; the screen sizes are centred on whatever paper the printer has.
 */
export async function printFlyer(state, assets, pageLang, root, size = state.size) {
    const S = SIZES[size];
    const blob = await toBlob(flyerCanvas(state, assets, pageLang, size));
    if (!blob || !root) {
        return false;
    }
    const url = URL.createObjectURL(blob);
    const img = new Image();
    img.alt = '';
    img.src = url;
    try {
        await img.decode();
    } catch (e) {
        // Printing still works once the image has loaded.
    }
    root.replaceChildren(img);

    const rules = S.page === 'A4'
        ? '@page { size: A4 portrait; margin: 0; } #fm-print-root img { width: 210mm; height: 297mm; }'
        : S.page === 'letter'
            ? '@page { size: letter portrait; margin: 0; } #fm-print-root img { width: 8.5in; height: 11in; }'
            : `@page { size: auto; margin: 12mm; } #fm-print-root img { max-width: 100%; max-height: ${S.w > S.h ? 150 : 250}mm; margin: 0 auto; }`;
    try {
        if (!pageSheet && 'adoptedStyleSheets' in document) {
            pageSheet = new CSSStyleSheet();
            document.adoptedStyleSheets = [...document.adoptedStyleSheets, pageSheet];
        }
        pageSheet?.replaceSync(rules);
    } catch (e) {
        // Without it the page prints at the browser's own margins, which is still the flyer.
    }

    const done = () => {
        window.removeEventListener('afterprint', done);
        setTimeout(() => {
            root.replaceChildren();
            URL.revokeObjectURL(url);
        }, 500);
    };
    window.addEventListener('afterprint', done);
    window.print();

    return true;
}
