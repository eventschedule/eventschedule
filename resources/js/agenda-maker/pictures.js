/**
 * A logo or header picture a visitor adds to their agenda, made small enough to keep in this
 * browser's localStorage. Read and resized here, in the browser: the file is never uploaded.
 */

export const PICTURE_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];
const MAX_FILE_BYTES = 15 * 1024 * 1024;

function decode(file) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => {
            URL.revokeObjectURL(url);
            resolve(img);
        };
        img.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('unreadable'));
        };
        img.src = url;
    });
}

/**
 * The file as a data URL that fits in a `maxW` by `maxH` box and in `maxChars` characters. A logo
 * keeps its transparency (PNG, then WebP); a header picture is a JPEG. Throws an Error whose
 * message is one a visitor can be shown.
 */
export async function resizePicture(file, { maxW, maxH, maxChars, kind }) {
    if (!file || !PICTURE_TYPES.includes(file.type)) {
        throw new Error('Pick a PNG, JPEG, WebP or GIF picture.');
    }
    if (file.size > MAX_FILE_BYTES) {
        throw new Error('That picture is larger than 15 MB. Pick a smaller one.');
    }
    let img;
    try {
        img = await decode(file);
    } catch (e) {
        throw new Error('That picture could not be read. Try another one.');
    }

    const formats = kind === 'logo' ? [['image/png'], ['image/webp', 0.9]] : [['image/jpeg', 0.84], ['image/jpeg', 0.72]];
    let box = Math.min(1, maxW / img.naturalWidth, maxH / img.naturalHeight);
    for (let attempt = 0; attempt < 6; attempt++) {
        const w = Math.max(1, Math.round(img.naturalWidth * box));
        const h = Math.max(1, Math.round(img.naturalHeight * box));
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        if (kind !== 'logo') {
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, w, h);
        }
        ctx.drawImage(img, 0, 0, w, h);
        for (const [type, quality] of formats) {
            const url = canvas.toDataURL(type, quality);
            if (url.startsWith(`data:${type}`) && url.length <= maxChars) {
                return url;
            }
        }
        box *= 0.75;
    }

    throw new Error('That picture is too detailed to keep. Try a smaller or simpler one.');
}
