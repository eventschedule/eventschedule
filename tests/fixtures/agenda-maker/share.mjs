// Share links (resources/js/agenda-maker/share.js). Run by EventAgendaMakerModulesTest.
import assert from 'node:assert/strict';

const dir = process.argv[2];
const S = await import(`${dir}/share.js`);
const { TEMPLATES, templateState } = await import(`${dir}/templates.js`);

const strip = (state) => ({ ...state, rows: state.rows.map(({ id, ...rest }) => rest) });
const rowsOf = (state) => state.rows.map(({ id, ...rest }) => ({ track: undefined, ...rest }));

// Round trip, compressed and plain, with UTF-8 text in Hebrew, Arabic, emoji and a note's line breaks.
const state = {
    name: 'יום עיון · Journée 🎉',
    date: '2026-06-14',
    days: 2,
    layout: 'runofshow',
    clock: '24',
    timezone: 'Asia/Jerusalem',
    theme: 'midnight',
    logo: 'data:image/png;base64,AAAA',
    images: ['https://example.com/x.png'],
    rows: [
        { id: 'a', day: 1, start: '09:00', duration: '30', title: 'פתיחה', who: 'ד"ר דנה כהן', where: 'אולם A', note: 'line one\nline two', track: 'Main' },
        { id: 'b', day: 1, start: '', duration: '45', title: 'محاضرة', who: '', where: '', note: '' },
        { id: 'c', day: 2, start: '23:59', duration: '', title: 'Late 🎸', who: '', where: '', note: '', logo: 'x' },
    ],
};
for (const compress of [true, false]) {
    const code = await S.encodeShare(state, { compress });
    assert.match(code, /^[A-Za-z0-9_-]+$/);
    const back = await S.decodeShare(code);
    assert.equal(back.name, state.name);
    assert.equal(back.date, '2026-06-14');
    assert.equal(back.days, 2);
    assert.equal(back.layout, 'runofshow');
    assert.equal(back.clock, '24');
    assert.equal(back.timezone, 'Asia/Jerusalem');
    assert.equal(back.theme, 'midnight');
    assert.equal(back.logo, undefined, 'a logo never travels');
    assert.equal(back.images, undefined, 'images never travel');
    assert.deepEqual(back.rows.map(({ id, ...rest }) => rest), [
        { day: 1, start: '09:00', duration: '30', title: 'פתיחה', who: 'ד"ר דנה כהן', where: 'אולם A', note: 'line one\nline two', track: 'Main' },
        { day: 1, start: '', duration: '45', title: 'محاضرة', who: '', where: '', note: '' },
        { day: 2, start: '23:59', duration: '', title: 'Late 🎸', who: '', where: '', note: '' },
    ]);
    assert.ok(back.rows.every((r) => r.id && !['a', 'b', 'c'].includes(r.id)), 'ids are new');
}
assert.ok(S.canCompress(), 'Node has CompressionStream');
const big = templateState('festival');
const packed = await S.encodeShare(big);
const plain = await S.encodeShare(big, { compress: false });
assert.ok(packed.length < plain.length * 0.7, `compression pays (${packed.length} vs ${plain.length})`);
assert.deepEqual(strip(await S.decodeShare(packed)), strip(await S.decodeShare(plain)));

// Every template survives a share.
for (const t of TEMPLATES) {
    const s = templateState(t.id, { clock: '12' });
    const back = await S.decodeShare(await S.encodeShare(s));
    assert.deepEqual(rowsOf(back), rowsOf(s).map((r) => ({ ...r, track: r.track })), t.id);
}

// Hash helpers.
assert.equal(S.shareHash('AbC'), '#a=AbC');
assert.equal(S.readShareHash('#a=AbC-_'), 'AbC-_');
assert.equal(S.readShareHash('#x=1&a=Zz'), 'Zz');
assert.equal(S.readShareHash('#nothing'), '');

// base64url round trip over every byte value and every length remainder.
for (let n = 0; n < 260; n += 1) {
    const bytes = Uint8Array.from({ length: n }, (_, i) => (i * 37 + n) & 255);
    assert.deepEqual(S.fromBase64Url(S.toBase64Url(bytes)), bytes);
}
assert.equal(S.fromBase64Url('a+b/'), null);
assert.equal(S.fromBase64Url('abcde'), null);

// Too long: a clear error on encode, refused before work on decode.
const { randomBytes } = await import('node:crypto');
const huge = { ...big, rows: Array.from({ length: 40 }, () => ({ day: 1, start: '', duration: '5', title: 'Talk', who: '', where: '', note: randomBytes(300).toString('base64') })) };
await assert.rejects(S.encodeShare(huge), (e) => e instanceof S.ShareError && e.code === 'too-long' && /too long for a link/.test(e.message));
await assert.rejects(S.decodeShare('A'.repeat(S.MAX_SHARE_LENGTH + 1)), { code: 'too-long' });

// Crafted links: every one is refused with a ShareError, never thrown raw and never repaired.
const enc = (obj, version = 1, flags = 0) => {
    const json = new TextEncoder().encode(typeof obj === 'string' ? obj : JSON.stringify(obj));
    const bytes = new Uint8Array(json.length + 2);
    bytes[0] = version;
    bytes[1] = flags;
    bytes.set(json, 2);

    return S.toBase64Url(bytes);
};
const ok = { r: [[1, 540, 30, 'Coffee']] };
assert.equal((await S.decodeShare(enc(ok))).rows[0].start, '09:00');
const bad = {
    'bad-version': [enc(ok, 2)],
    'bad-format': ['', '***', enc('{not json'), enc(ok, 1, 4), S.toBase64Url(Uint8Array.of(1, 1, 255, 255, 255)), S.toBase64Url(Uint8Array.of(1, 0, 0xc3, 0x28))],
    invalid: [
        enc([]), enc(null), enc('"text"'),
        enc({ ...ok, extra: 1 }),
        enc({ r: 'rows' }),
        enc({ r: Array(151).fill([1]) }),
        enc({ r: [[2]] }),
        enc({ r: [[1]], k: 15 }),
        enc({ r: [[1]], k: 1.5 }),
        enc({ r: [[0]] }),
        enc({ r: [['1']] }),
        enc({ r: [[1, 1440]] }),
        enc({ r: [[1, -1]] }),
        enc({ r: [[1, 9.5]] }),
        enc({ r: [[1, '', 0]] }),
        enc({ r: [[1, '', 10000]] }),
        enc({ r: [[1, '', '', { toString: 1 }]] }),
        enc({ r: [[1, '', '', 'x'.repeat(201)]] }),
        enc({ r: [[1, '', '', '<script>\u0000']] }),
        enc({ r: [[1, '', '', 'two\nlines']] }),
        enc({ r: [[1, '', '', '', '', '', 'n'.repeat(1001)]] }),
        enc({ r: [[1, '', '', '', '', '', '', '', 'ninth']] }),
        enc({ r: [], n: 5 }),
        enc({ r: [], d: '2026-13-01' }),
        enc({ r: [], d: '<img>' }),
        enc({ r: [], l: (await import(`${dir}/agenda.js`)).LAYOUTS.length }),
        enc({ r: [], c: '24' }),
        enc({ r: [], z: 'javascript:alert(1)' }),
        enc({ r: [], z: 'Europe/../../etc' }),
        enc({ r: [], t: 'Bad Theme' }),
        enc({ r: [], __proto__: { polluted: true }, constructor: 1 }),
    ],
};
for (const [code, inputs] of Object.entries(bad)) {
    for (const input of inputs) {
        await assert.rejects(S.decodeShare(input), (e) => e instanceof S.ShareError && e.code === code, `${code}: ${input.slice(0, 40)}`);
    }
}
assert.equal({}.polluted, undefined);

// A compressed body that unpacks past the limit is stopped (a zip bomb in a short link).
const bomb = new Uint8Array(await new Response(new Blob([new Uint8Array(S.MAX_JSON_BYTES + 4096).fill(32)]).stream().pipeThrough(new CompressionStream('deflate-raw'))).arrayBuffer());
const bombCode = S.toBase64Url(Uint8Array.of(1, 1, ...bomb));
assert.ok(bombCode.length < S.MAX_SHARE_LENGTH);
await assert.rejects(S.decodeShare(bombCode), { code: 'invalid' });

// Control characters typed into the editor are dropped on the way out, so the link still opens.
const messy = await S.decodeShare(await S.encodeShare({ name: 'a\tb\u0007c', rows: [{ day: 1, title: 'x\r\ny', note: 'p\r\nq\u0000' }] }));
assert.equal(messy.name, 'a b c');
assert.equal(messy.rows[0].title, 'x  y');
assert.equal(messy.rows[0].note, 'p\nq');

console.log('ok');
