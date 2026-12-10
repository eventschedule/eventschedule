/**
 * A small QR code encoder for the event agenda maker, with no dependency and no network.
 *
 * Byte mode (the text as UTF-8, no ECI header, which is what every phone camera reads),
 * error correction level M, versions 1 to 40 (a version 10 code holds 213 bytes, a version 40
 * code 2,331). The mask is chosen with the four penalty rules exactly as ZXing scores them, so a
 * matrix from here is module for module the one BaconQrCode (vendor/bacon, a ZXing port) draws;
 * tests/Feature/EventAgendaMakerModulesTest.php compares the two.
 *
 *   const qr = encodeQr('https://example.com/a');   // { version, size, mask, modules }
 *   const svg = qrSvg(qr, { margin: 4 });           // a standalone <svg> string
 *
 * `modules[y][x]` is true for a dark module; the quiet zone is not part of the matrix.
 */

// Per version (index 0 is version 1), level M: the number of error correction blocks and the
// error correction codewords in each block. From the QR specification (ISO/IEC 18004, table 9).
const BLOCKS_M = [1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49];
const EC_PER_BLOCK_M = [10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28];

const EC_LEVEL_BITS_M = 0; // L = 1, M = 0, Q = 3, H = 2

export const MAX_VERSION = 40;

export class QrError extends Error {
    constructor(code, message) {
        super(message);
        this.name = 'QrError';
        this.code = code;
    }
}

/* ---------- Galois field GF(256), polynomial x^8 + x^4 + x^3 + x^2 + 1 ---------- */

const EXP = new Uint8Array(512);
const LOG = new Uint8Array(256);
(() => {
    let x = 1;
    for (let i = 0; i < 255; i += 1) {
        EXP[i] = x;
        LOG[x] = i;
        x <<= 1;
        if (x & 0x100) {
            x ^= 0x11d;
        }
    }
    for (let i = 255; i < 512; i += 1) {
        EXP[i] = EXP[i - 255];
    }
})();

const gfMul = (a, b) => (a === 0 || b === 0 ? 0 : EXP[LOG[a] + LOG[b]]);

const generators = {};

/** The Reed-Solomon generator polynomial of the given degree, highest term first (leading 1 dropped). */
function generator(degree) {
    if (!generators[degree]) {
        let poly = [1];
        for (let i = 0; i < degree; i += 1) {
            const next = new Array(poly.length + 1).fill(0);
            for (let j = 0; j < poly.length; j += 1) {
                next[j] ^= poly[j];
                next[j + 1] ^= gfMul(poly[j], EXP[i]);
            }
            poly = next;
        }
        generators[degree] = poly.slice(1);
    }

    return generators[degree];
}

function reedSolomon(data, degree) {
    const gen = generator(degree);
    const out = new Array(degree).fill(0);
    data.forEach((byte) => {
        const factor = byte ^ out.shift();
        out.push(0);
        gen.forEach((coef, i) => {
            out[i] ^= gfMul(coef, factor);
        });
    });

    return out;
}

/* ---------- Capacity ---------- */

/** Modules left for data and error correction once every function pattern is drawn. */
function rawModules(version) {
    let result = (16 * version + 128) * version + 64;
    if (version >= 2) {
        const align = Math.floor(version / 7) + 2;
        result -= (25 * align - 10) * align - 55;
        if (version >= 7) {
            result -= 36;
        }
    }

    return result;
}

const totalCodewords = (version) => Math.floor(rawModules(version) / 8);
const dataCodewords = (version) => totalCodewords(version) - BLOCKS_M[version - 1] * EC_PER_BLOCK_M[version - 1];

/** The most bytes a byte-mode, level M code of this version holds. */
export function byteCapacity(version) {
    const bits = dataCodewords(version) * 8 - 4 - (version < 10 ? 8 : 16);

    return Math.floor(bits / 8);
}

function alignmentPositions(version) {
    if (version === 1) {
        return [];
    }
    const count = Math.floor(version / 7) + 2;
    const size = version * 4 + 17;
    const step = version === 32 ? 26 : Math.ceil((version * 4 + 4) / (count * 2 - 2)) * 2;
    const result = [6];
    for (let pos = size - 7; result.length < count; pos -= step) {
        result.splice(1, 0, pos);
    }

    return result;
}

/* ---------- Building the code ---------- */

function encodeData(bytes, version) {
    const bits = [];
    const put = (value, length) => {
        for (let i = length - 1; i >= 0; i -= 1) {
            bits.push((value >>> i) & 1);
        }
    };
    put(0b0100, 4);
    put(bytes.length, version < 10 ? 8 : 16);
    bytes.forEach((b) => put(b, 8));

    const capacity = dataCodewords(version) * 8;
    put(0, Math.min(4, capacity - bits.length));
    put(0, (8 - (bits.length % 8)) % 8);
    for (let pad = 0xec; bits.length < capacity; pad ^= 0xec ^ 0x11) {
        put(pad, 8);
    }

    const codewords = [];
    for (let i = 0; i < bits.length; i += 8) {
        codewords.push(bits.slice(i, i + 8).reduce((acc, bit) => (acc << 1) | bit, 0));
    }

    // Split into blocks (the short ones first), add each block's error correction, interleave.
    const numBlocks = BLOCKS_M[version - 1];
    const ecLength = EC_PER_BLOCK_M[version - 1];
    const total = totalCodewords(version);
    const shortBlocks = numBlocks - (total % numBlocks);
    const shortLength = Math.floor(total / numBlocks) - ecLength;
    const blocks = [];
    let offset = 0;
    for (let i = 0; i < numBlocks; i += 1) {
        const length = shortLength + (i < shortBlocks ? 0 : 1);
        const data = codewords.slice(offset, offset + length);
        offset += length;
        blocks.push({ data, ec: reedSolomon(data, ecLength) });
    }

    const result = [];
    for (let i = 0; i <= shortLength; i += 1) {
        blocks.forEach((block) => {
            if (i < block.data.length) {
                result.push(block.data[i]);
            }
        });
    }
    for (let i = 0; i < ecLength; i += 1) {
        blocks.forEach((block) => result.push(block.ec[i]));
    }

    return result;
}

function bchFormat(mask) {
    const data = (EC_LEVEL_BITS_M << 3) | mask;
    let rem = data;
    for (let i = 0; i < 10; i += 1) {
        rem = (rem << 1) ^ ((rem >>> 9) * 0x537);
    }

    return ((data << 10) | rem) ^ 0x5412;
}

function bchVersion(version) {
    let rem = version;
    for (let i = 0; i < 12; i += 1) {
        rem = (rem << 1) ^ ((rem >>> 11) * 0x1f25);
    }

    return (version << 12) | rem;
}

const MASKS = [
    (x, y) => (x + y) % 2 === 0,
    (x, y) => y % 2 === 0,
    (x) => x % 3 === 0,
    (x, y) => (x + y) % 3 === 0,
    (x, y) => (Math.floor(y / 2) + Math.floor(x / 3)) % 2 === 0,
    (x, y) => ((x * y) % 2) + ((x * y) % 3) === 0,
    (x, y) => (((x * y) % 2) + ((x * y) % 3)) % 2 === 0,
    (x, y) => (((x + y) % 2) + ((x * y) % 3)) % 2 === 0,
];

/** The function patterns of a version, and which modules they take. */
function template(version) {
    const size = version * 4 + 17;
    const modules = Array.from({ length: size }, () => new Array(size).fill(false));
    const reserved = Array.from({ length: size }, () => new Array(size).fill(false));
    const set = (x, y, dark) => {
        modules[y][x] = dark;
        reserved[y][x] = true;
    };

    // Finder patterns with their separators.
    [[0, 0], [size - 7, 0], [0, size - 7]].forEach(([fx, fy]) => {
        for (let dy = -1; dy <= 7; dy += 1) {
            for (let dx = -1; dx <= 7; dx += 1) {
                const x = fx + dx;
                const y = fy + dy;
                if (x < 0 || y < 0 || x >= size || y >= size) {
                    continue;
                }
                const ring = Math.max(Math.abs(dx - 3), Math.abs(dy - 3));
                set(x, y, ring !== 2 && ring !== 4);
            }
        }
    });

    // Timing patterns.
    for (let i = 8; i < size - 8; i += 1) {
        set(i, 6, i % 2 === 0);
        set(6, i, i % 2 === 0);
    }

    // Alignment patterns, except where they would sit on a finder.
    const positions = alignmentPositions(version);
    positions.forEach((ay) => {
        positions.forEach((ax) => {
            if ((ax === 6 && ay === 6) || (ax === 6 && ay === size - 7) || (ax === size - 7 && ay === 6)) {
                return;
            }
            for (let dy = -2; dy <= 2; dy += 1) {
                for (let dx = -2; dx <= 2; dx += 1) {
                    set(ax + dx, ay + dy, Math.max(Math.abs(dx), Math.abs(dy)) !== 1);
                }
            }
        });
    });

    // Format information is drawn per mask; reserve its modules now, with the dark module.
    for (let i = 0; i < 9; i += 1) {
        reserved[8][i] = true;
        reserved[i][8] = true;
    }
    for (let i = 0; i < 8; i += 1) {
        reserved[8][size - 1 - i] = true;
        reserved[size - 1 - i][8] = true;
    }
    set(8, size - 8, true);

    // Version information, from version 7.
    if (version >= 7) {
        const bits = bchVersion(version);
        for (let i = 0; i < 18; i += 1) {
            const dark = ((bits >>> i) & 1) === 1;
            const a = size - 11 + (i % 3);
            const b = Math.floor(i / 3);
            set(a, b, dark);
            set(b, a, dark);
        }
    }

    return { size, modules, reserved };
}

function drawFormat(modules, size, mask) {
    const bits = bchFormat(mask);
    const bit = (i) => ((bits >>> i) & 1) === 1;
    // Around the top left finder.
    for (let i = 0; i <= 5; i += 1) {
        modules[i][8] = bit(i);
    }
    modules[7][8] = bit(6);
    modules[8][8] = bit(7);
    modules[8][7] = bit(8);
    for (let i = 9; i < 15; i += 1) {
        modules[8][14 - i] = bit(i);
    }
    // Split between the other two finders.
    for (let i = 0; i < 8; i += 1) {
        modules[8][size - 1 - i] = bit(i);
    }
    for (let i = 8; i < 15; i += 1) {
        modules[size - 15 + i][8] = bit(i);
    }
    modules[size - 8][8] = true;
}

function placeData(modules, reserved, size, codewords, mask) {
    const test = MASKS[mask];
    let index = 0;
    const totalBits = codewords.length * 8;
    for (let right = size - 1; right >= 1; right -= 2) {
        if (right === 6) {
            right = 5;
        }
        const upward = ((right + 1) & 2) === 0;
        for (let vert = 0; vert < size; vert += 1) {
            const y = upward ? size - 1 - vert : vert;
            for (let j = 0; j < 2; j += 1) {
                const x = right - j;
                if (reserved[y][x]) {
                    continue;
                }
                let dark = false;
                if (index < totalBits) {
                    dark = ((codewords[index >>> 3] >>> (7 - (index & 7))) & 1) === 1;
                    index += 1;
                }
                modules[y][x] = test(x, y) ? !dark : dark;
            }
        }
    }
}

/** ZXing's four mask penalty rules, as BaconQrCode's MaskUtil scores them. */
function penalty(m, size) {
    let score = 0;

    // Rule 1: runs of five or more of one colour, in rows and columns.
    for (let i = 0; i < size; i += 1) {
        for (const horizontal of [true, false]) {
            let run = 0;
            let prev = null;
            for (let j = 0; j < size; j += 1) {
                const bit = horizontal ? m[i][j] : m[j][i];
                if (bit === prev) {
                    run += 1;
                } else {
                    if (run >= 5) {
                        score += 3 + (run - 5);
                    }
                    run = 1;
                    prev = bit;
                }
            }
            if (run >= 5) {
                score += 3 + (run - 5);
            }
        }
    }

    // Rule 2: 2x2 blocks of one colour.
    for (let y = 0; y < size - 1; y += 1) {
        for (let x = 0; x < size - 1; x += 1) {
            const v = m[y][x];
            if (v === m[y][x + 1] && v === m[y + 1][x] && v === m[y + 1][x + 1]) {
                score += 3;
            }
        }
    }

    // Rule 3: 1:1:3:1:1 finder-like runs with four light modules on one side.
    const finder = [true, false, true, true, true, false, true];
    const at = (x, y, horizontal, k) => (horizontal ? m[y][x + k] : m[y + k][x]);
    for (let y = 0; y < size; y += 1) {
        for (let x = 0; x < size; x += 1) {
            for (const horizontal of [true, false]) {
                const pos = horizontal ? x : y;
                if (pos + 6 >= size || !finder.every((bit, k) => at(x, y, horizontal, k) === bit)) {
                    continue;
                }
                const after = pos + 10 < size && [7, 8, 9, 10].every((k) => !at(x, y, horizontal, k));
                const before = pos - 4 >= 0 && [-1, -2, -3, -4].every((k) => !at(x, y, horizontal, k));
                if (after || before) {
                    score += 40;
                }
            }
        }
    }

    // Rule 4: how far the share of dark modules is from half.
    let dark = 0;
    m.forEach((row) => row.forEach((bit) => {
        dark += bit ? 1 : 0;
    }));
    score += Math.floor(Math.abs(dark / (size * size) - 0.5) * 20) * 10;

    return score;
}

/**
 * Encode text as a QR code.
 *
 * @param {string} text
 * @param {{ minVersion?: number, maxVersion?: number, mask?: number }} [options]
 *   `mask` forces a mask pattern (0 to 7) instead of the one with the lowest penalty.
 * @returns {{ version: number, size: number, mask: number, modules: boolean[][] }}
 * @throws {QrError} code `too-long` when the text needs more than `maxVersion` holds.
 */
export function encodeQr(text, options = {}) {
    const bytes = Array.from(new TextEncoder().encode(String(text ?? '')));
    const minVersion = Math.max(1, Math.min(MAX_VERSION, options.minVersion || 1));
    const maxVersion = Math.max(minVersion, Math.min(MAX_VERSION, options.maxVersion || MAX_VERSION));

    let version = minVersion;
    while (version <= maxVersion && byteCapacity(version) < bytes.length) {
        version += 1;
    }
    if (version > maxVersion) {
        throw new QrError('too-long', `The text is ${bytes.length} bytes; a QR code up to version ${maxVersion} holds ${byteCapacity(maxVersion)}.`);
    }

    const codewords = encodeData(bytes, version);
    const { size, modules: base, reserved } = template(version);

    const build = (mask) => {
        const modules = base.map((row) => row.slice());
        placeData(modules, reserved, size, codewords, mask);
        drawFormat(modules, size, mask);

        return modules;
    };

    if (Number.isInteger(options.mask) && options.mask >= 0 && options.mask <= 7) {
        return { version, size, mask: options.mask, modules: build(options.mask) };
    }

    let best = null;
    for (let mask = 0; mask < 8; mask += 1) {
        const modules = build(mask);
        const score = penalty(modules, size);
        if (!best || score < best.score) {
            best = { score, mask, modules };
        }
    }

    return { version, size, mask: best.mask, modules: best.modules };
}

const COLOR = /^(#[0-9a-f]{3}|#[0-9a-f]{4}|#[0-9a-f]{6}|#[0-9a-f]{8}|[a-z]{3,20}|currentColor)$/i;

/**
 * The code as a standalone SVG string: one path of dark runs on a light square, in module units
 * (scale it with CSS or `size`). Colours are checked against a plain pattern, so nothing can be
 * written into the markup through them.
 *
 * @param {{ modules: boolean[][], size: number }} qr  what encodeQr() returned
 * @param {{ margin?: number, dark?: string, light?: string|null, size?: number, title?: string }} [options]
 *   `margin` is the quiet zone in modules (4 by default, the specification's minimum);
 *   `light: null` leaves the background transparent; `size` sets width and height in pixels.
 */
export function qrSvg(qr, options = {}) {
    const margin = Number.isInteger(options.margin) && options.margin >= 0 && options.margin <= 16 ? options.margin : 4;
    const dark = COLOR.test(options.dark || '') ? options.dark : '#000';
    const light = options.light === null ? null : (COLOR.test(options.light || '') ? options.light : '#fff');
    const full = qr.size + margin * 2;
    const pixels = Number.isFinite(options.size) && options.size > 0 ? Math.round(options.size) : null;

    let path = '';
    qr.modules.forEach((row, y) => {
        let x = 0;
        while (x < qr.size) {
            if (!row[x]) {
                x += 1;
                continue;
            }
            const start = x;
            while (x < qr.size && row[x]) {
                x += 1;
            }
            path += `M${start + margin} ${y + margin}h${x - start}v1h-${x - start}z`;
        }
    });

    const escape = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const dims = pixels ? ` width="${pixels}" height="${pixels}"` : '';
    const title = options.title ? `<title>${escape(String(options.title).slice(0, 200))}</title>` : '';
    const background = light ? `<rect width="${full}" height="${full}" fill="${light}"/>` : '';

    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${full} ${full}"${dims} shape-rendering="crispEdges" role="img">`
        + `${title}${background}<path fill="${dark}" d="${path}"/></svg>`;
}

/** encodeQr() and qrSvg() in one call. */
export function textToQrSvg(text, options = {}) {
    return qrSvg(encodeQr(text, options), options);
}
