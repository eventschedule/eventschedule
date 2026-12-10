// The QR encoder (resources/js/agenda-maker/qr.js). Run by EventAgendaMakerModulesTest, which
// pipes in reference codes drawn by BaconQrCode (vendor/bacon, a port of ZXing):
// [{ text, version, mask, rows: ['0101...'], ecPerBlock, blocks: [[count, dataCodewords]], align: [6, ...] }].
// Each must match module for module, and each SVG this module draws is read back by the
// small decoder below, which shares no code with the encoder.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const Q = await import(`${process.argv[2]}/qr.js`);
const references = JSON.parse(readFileSync(0, 'utf8'));
assert.ok(references.length >= 10);

/* ---------- an independent reader ---------- */

function svgToMatrix(svg) {
    const box = /viewBox="0 0 (\d+) (\d+)"/.exec(svg);
    const full = Number(box[1]);
    const grid = Array.from({ length: full }, () => new Array(full).fill(false));
    const d = /<path fill="[^"]+" d="([^"]*)"/.exec(svg)[1];
    for (const m of d.matchAll(/M(\d+) (\d+)h(\d+)v1h-(\d+)z/g)) {
        const [x, y, w] = [Number(m[1]), Number(m[2]), Number(m[3])];
        assert.equal(Number(m[4]), w);
        for (let i = 0; i < w; i += 1) {
            grid[y][x + i] = true;
        }
    }
    // Find the quiet zone: the first dark module is the finder's corner.
    let margin = 0;
    while (!grid[margin][margin]) {
        margin += 1;
    }
    const size = full - margin * 2;

    return grid.slice(margin, margin + size).map((row) => row.slice(margin, margin + size));
}

function functionModules(size, version, align) {
    const f = Array.from({ length: size }, () => new Array(size).fill(false));
    const box = (x0, y0, w, h) => {
        for (let y = y0; y < y0 + h; y += 1) {
            for (let x = x0; x < x0 + w; x += 1) {
                if (x >= 0 && y >= 0 && x < size && y < size) {
                    f[y][x] = true;
                }
            }
        }
    };
    box(0, 0, 9, 9);
    box(size - 8, 0, 8, 9);
    box(0, size - 8, 9, 8);
    box(6, 0, 1, size);
    box(0, 6, size, 1);
    // Alignment centres as the reference lists them, except the three on finders.
    align.forEach((y) => align.forEach((x) => {
        const last = size - 7;
        if (!((x === 6 && y === 6) || (x === 6 && y === last) || (x === last && y === 6))) {
            box(x - 2, y - 2, 5, 5);
        }
    }));
    if (version >= 7) {
        box(size - 11, 0, 3, 6);
        box(0, size - 11, 6, 3);
    }

    return f;
}

function read(m, { blocks, ecPerBlock, align }) {
    const size = m.length;
    const version = (size - 17) / 4;
    let format = 0;
    const formatBits = [];
    for (let i = 0; i <= 5; i += 1) formatBits.push(m[i][8]);
    formatBits.push(m[7][8], m[8][8], m[8][7]);
    for (let i = 9; i < 15; i += 1) formatBits.push(m[8][14 - i]);
    formatBits.forEach((bit, i) => { format |= (bit ? 1 : 0) << i; });
    format ^= 0x5412;
    const ecl = format >>> 13;
    const mask = (format >>> 10) & 7;
    assert.equal(ecl, 0, 'level M');
    const masks = [
        (x, y) => (x + y) % 2 === 0, (x, y) => y % 2 === 0, (x) => x % 3 === 0, (x, y) => (x + y) % 3 === 0,
        (x, y) => (Math.floor(y / 2) + Math.floor(x / 3)) % 2 === 0, (x, y) => ((x * y) % 2) + ((x * y) % 3) === 0,
        (x, y) => (((x * y) % 2) + ((x * y) % 3)) % 2 === 0, (x, y) => (((x + y) % 2) + ((x * y) % 3)) % 2 === 0,
    ];
    const f = functionModules(size, version, align);
    const bits = [];
    let upward = true;
    for (let right = size - 1; right > 0; right -= 2) {
        if (right === 6) right -= 1;
        for (let i = 0; i < size; i += 1) {
            const y = upward ? size - 1 - i : i;
            for (const x of [right, right - 1]) {
                if (!f[y][x]) bits.push(m[y][x] !== masks[mask](x, y));
            }
        }
        upward = !upward;
    }
    const codewords = [];
    for (let i = 0; i + 8 <= bits.length; i += 8) {
        codewords.push(bits.slice(i, i + 8).reduce((a, b) => (a << 1) | (b ? 1 : 0), 0));
    }
    // De-interleave the data codewords.
    const lengths = blocks.flatMap(([count, data]) => Array(count).fill(data));
    const data = lengths.map(() => []);
    let k = 0;
    for (let i = 0; i < Math.max(...lengths); i += 1) {
        lengths.forEach((len, b) => { if (i < len) data[b].push(codewords[k++]); });
    }
    const stream = data.flat().flatMap((byte) => [7, 6, 5, 4, 3, 2, 1, 0].map((s) => (byte >>> s) & 1));
    let p = 0;
    const take = (n) => { let v = 0; for (let i = 0; i < n; i += 1) v = (v << 1) | stream[p++]; return v; };
    assert.equal(take(4), 0b0100, 'byte mode');
    const count = take(version < 10 ? 8 : 16);
    const bytes = Uint8Array.from({ length: count }, () => take(8));
    assert.equal(codewords.length, lengths.reduce((a, b) => a + b, 0) + lengths.length * ecPerBlock);

    return { text: new TextDecoder('utf-8', { fatal: true }).decode(bytes), mask, version };
}

/* ---------- against the reference ---------- */

const versions = new Set();
for (const ref of references) {
    const qr = Q.encodeQr(ref.text);
    versions.add(qr.version);
    assert.equal(qr.version, ref.version, `version for ${ref.text.length} bytes`);
    assert.equal(qr.size, ref.version * 4 + 17);
    assert.equal(qr.mask, ref.mask, `mask for "${ref.text.slice(0, 40)}"`);
    assert.deepEqual(qr.modules.map((row) => row.map((b) => (b ? '1' : '0')).join('')), ref.rows, `modules for "${ref.text.slice(0, 40)}"`);

    // The SVG reads back to the same text, at any quiet zone.
    for (const margin of [4, 0, 2]) {
        const svg = Q.qrSvg(qr, { margin, dark: '#111827', light: '#ffffff', size: 256, title: 'Agenda <link>' });
        const back = read(svgToMatrix(svg), ref);
        assert.equal(back.text, ref.text);
        assert.equal(back.mask, ref.mask);
    }
}
assert.ok(versions.has(1) && versions.has(10) && [...versions].some((v) => v >= 7 && v < 10), `versions tested: ${[...versions]}`);

// Capacity at level M (ISO/IEC 18004, table 7, byte mode).
assert.deepEqual([1, 2, 5, 7, 10, 20, 40].map(Q.byteCapacity), [14, 26, 84, 122, 213, 666, 2331]);
assert.throws(() => Q.encodeQr('x'.repeat(214), { maxVersion: 10 }), (e) => e instanceof Q.QrError && e.code === 'too-long');
assert.throws(() => Q.encodeQr('x'.repeat(2332)), { code: 'too-long' });
assert.equal(Q.encodeQr('').version, 1);
assert.equal(Q.encodeQr('x', { minVersion: 3 }).version, 3);
assert.equal(Q.encodeQr('x', { mask: 5 }).mask, 5);

// The SVG builder writes nothing it was not meant to.
const svg = Q.qrSvg(Q.encodeQr('https://x.io'), { dark: '"/><script>alert(1)</script>', light: 'red;fill:url(x)', title: '</title><script>x</script>' });
assert.ok(!svg.includes('<script'), 'no markup through the options');
assert.ok(svg.includes('fill="#000"') && svg.includes('fill="#fff"'), 'bad colours fall back');
assert.ok(svg.startsWith('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 29 29"'));
assert.ok(!Q.qrSvg(Q.encodeQr('a'), { light: null }).includes('<rect'));
assert.equal(Q.textToQrSvg('a', { margin: 1 }), Q.qrSvg(Q.encodeQr('a'), { margin: 1 }));

console.log('ok');
