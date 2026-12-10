/**
 * The seating chart maker's model (/seating-chart-maker): the room, what stands in it, where each
 * seat is, who sits where, and the files a visitor takes away (a CSV and the lists that print).
 *
 * Everything here runs in the visitor's browser and nothing is sent anywhere: the page has no form
 * and no request, and the work is kept in localStorage under STORAGE_KEY. No DOM and no Vue in this
 * file, so EventSchedule's test suite runs it in Node (SeatingChartMakerPageTest).
 *
 * Units: 20 to the foot. A grid square is one foot, things snap to half a foot, and the sizes are
 * the ones a planner works with: a 60-inch round is 100 units across, a chair 24 units wide.
 *
 * An item's x and y are its centre in the room; its shape is drawn about (0, 0) in its own frame and
 * turned by `rot` degrees. A seat's key is `${itemId}:${n}`, n counting from 1, and a guest holds
 * the key of the seat they are on (or null). A seat that stops existing (fewer chairs at a table, a
 * table deleted) simply leaves its guest unseated: normalize() is what says so.
 */

export const STORAGE_KEY = 'es-seating-chart-maker:v1';
export const VERSION = 1;
export const UNITS_PER_FOOT = 20;
export const UNITS_PER_METRE = UNITS_PER_FOOT / 0.3048;
export const SNAP = 10;
export const CHAIR = 12;
export const MAX_ITEMS = 200;
export const MAX_GUESTS = 1500;
export const MAX_ROOM_FEET = 400;
export const MIN_ROOM_FEET = 10;

export const KINDS = ['round', 'rect', 'rows', 'stage', 'dance', 'bar', 'door', 'label'];
export const SEATED = ['round', 'rect', 'rows'];
const SIZED = ['stage', 'dance', 'bar'];

const LIMITS = {
    roundSeats: [1, 24],
    rectSeats: [0, 40],
    rows: [1, 40],
    perRow: [1, 60],
    size: [20, 4000],
};

const NAMES = {
    round: 'Table',
    rect: 'Table',
    rows: 'Block',
    stage: 'Stage',
    dance: 'Dance floor',
    bar: 'Bar',
    door: 'Door',
    label: 'Label',
};

const clip = (value, length) => String(value ?? '').replace(/[\u0000-\u001f\u007f]/g, ' ').slice(0, length);
const clamp = (value, [min, max], fallback) => {
    const n = Math.round(Number(value));

    return Number.isFinite(n) ? Math.min(max, Math.max(min, n)) : fallback;
};

export const snap = (v, step = SNAP) => Math.round(v / step) * step;

let counter = 0;

export function newId() {
    counter += 1;

    return `i${Date.now().toString(36)}${counter.toString(36)}${Math.random().toString(36).slice(2, 5)}`;
}

/* ------------------------------------------------------------------ */
/* Items and their shapes                                              */
/* ------------------------------------------------------------------ */

/** A round table's top, in units, for the number of chairs around it (a 60-inch round seats 8). */
export function roundDiameter(seats) {
    if (seats <= 4) return 70;
    if (seats <= 6) return 80;
    if (seats <= 8) return 100;
    if (seats <= 10) return 120;
    if (seats <= 12) return 140;

    return Math.round((seats * 2 * (CHAIR + 2)) / Math.PI);
}

/** A long table: 30 inches deep, two feet of edge for each chair on its longer side. */
export function rectSize(item) {
    const seats = item.seats || 0;
    const perSide = item.sides === 1 ? seats : Math.ceil(seats / 2);

    return { w: Math.max(100, perSide * 40), h: 50 };
}

const ROW_SEAT = 34;
const ROW_PITCH = 56;

/** The box an item draws in, unturned and centred on (0, 0), without its chairs. */
export function itemSize(item) {
    switch (item.kind) {
        case 'round': {
            const d = roundDiameter(item.seats);

            return { w: d, h: d };
        }
        case 'rect':
            return rectSize(item);
        case 'rows':
            return { w: item.perRow * ROW_SEAT, h: (item.rows - 1) * ROW_PITCH + ROW_SEAT };
        case 'door':
            return { w: 60, h: 60 };
        case 'label':
            return { w: Math.max(40, Math.min(60, item.name.length) * 13), h: 36 };
        default:
            return { w: item.w, h: item.h };
    }
}

/** A, B ... Z, AA, AB: the letter of a row, counted from the front (the top of the block). */
export function rowLetter(index) {
    let n = index + 1;
    let out = '';
    while (n > 0) {
        const r = (n - 1) % 26;
        out = String.fromCharCode(65 + r) + out;
        n = Math.floor((n - 1) / 26);
    }

    return out;
}

/**
 * Where each chair of an item is, in the item's own frame: { n, x, y, ox, oy, label }, where
 * (ox, oy) points away from the table (names are written that way) and label is what a guest is
 * told ("5" at a table, "B4" in a block of rows).
 */
export function seatPositions(item) {
    const out = [];
    if (item.kind === 'round') {
        const r = roundDiameter(item.seats) / 2 + CHAIR + 4;
        for (let i = 0; i < item.seats; i++) {
            const a = -Math.PI / 2 + (i * 2 * Math.PI) / item.seats;
            const ox = Math.cos(a);
            const oy = Math.sin(a);
            out.push({ n: i + 1, x: r * ox, y: r * oy, ox, oy, label: String(i + 1) });
        }
    } else if (item.kind === 'rect') {
        const { w, h } = rectSize(item);
        const top = item.sides === 1 ? item.seats : Math.ceil(item.seats / 2);
        const bottom = item.seats - top;
        const y = h / 2 + CHAIR + 4;
        const place = (count, side) => {
            for (let i = 0; i < count; i++) {
                // Clockwise round the table: along the top left to right, back along the bottom.
                const along = side < 0 ? i : count - 1 - i;
                const x = -w / 2 + (w - count * 40) / 2 + 20 + along * 40;
                out.push({ n: out.length + 1, x, y: side * y, ox: 0, oy: side, label: String(out.length + 1) });
            }
        };
        place(top, -1);
        place(bottom, 1);
    } else if (item.kind === 'rows') {
        const { w, h } = itemSize(item);
        for (let row = 0; row < item.rows; row++) {
            for (let s = 0; s < item.perRow; s++) {
                out.push({
                    n: out.length + 1,
                    x: -w / 2 + ROW_SEAT / 2 + s * ROW_SEAT,
                    y: -h / 2 + ROW_SEAT / 2 + row * ROW_PITCH,
                    ox: 0,
                    oy: 1,
                    label: `${rowLetter(row)}${s + 1}`,
                });
            }
        }
    }

    return out;
}

/** A point in an item's frame, in the room. */
export function toRoom(item, x, y) {
    const a = ((item.rot || 0) * Math.PI) / 180;
    const cos = Math.cos(a);
    const sin = Math.sin(a);

    return { x: item.x + x * cos - y * sin, y: item.y + x * sin + y * cos };
}

/** The room-space box round an item, its chairs included. */
export function itemBounds(item) {
    const { w, h } = itemSize(item);
    const pad = SEATED.includes(item.kind) && item.kind !== 'rows' ? CHAIR * 2 + 6 : 0;
    const corners = [[-w / 2 - pad, -h / 2 - pad], [w / 2 + pad, -h / 2 - pad], [w / 2 + pad, h / 2 + pad], [-w / 2 - pad, h / 2 + pad]]
        .map(([x, y]) => toRoom(item, x, y));
    const xs = corners.map((c) => c.x);
    const ys = corners.map((c) => c.y);

    return { minX: Math.min(...xs), minY: Math.min(...ys), maxX: Math.max(...xs), maxY: Math.max(...ys) };
}

/** Everything drawn, the room included, with a margin. */
export function contentBounds(state, margin = 40) {
    let minX = 0;
    let minY = 0;
    let maxX = state.room.w;
    let maxY = state.room.h;
    state.items.forEach((item) => {
        const b = itemBounds(item);
        minX = Math.min(minX, b.minX);
        minY = Math.min(minY, b.minY);
        maxX = Math.max(maxX, b.maxX);
        maxY = Math.max(maxY, b.maxY);
    });

    return { x: minX - margin, y: minY - margin, w: maxX - minX + margin * 2, h: maxY - minY + margin * 2 };
}

export function isSeated(item) {
    return SEATED.includes(item.kind);
}

export function seatCount(item) {
    if (item.kind === 'rows') return item.rows * item.perRow;

    return isSeated(item) ? item.seats : 0;
}

/** The name a guest is told: what the owner typed, or "Table" with no number. */
export function itemName(item) {
    return item.name.trim() || NAMES[item.kind];
}

/** The next free "Table 7" style name for a new item of this kind. */
export function nextName(state, kind) {
    if (kind === 'round' || kind === 'rect') {
        const taken = new Set(state.items.map((i) => i.name.trim().toLowerCase()));
        let n = 1;
        state.items.forEach((i) => {
            const m = /^table (\d+)$/i.exec(i.name.trim());
            if (m) n = Math.max(n, Number(m[1]) + 1);
        });
        while (taken.has(`table ${n}`)) n += 1;

        return `Table ${n}`;
    }
    if (kind === 'rows') {
        const blocks = state.items.filter((i) => i.kind === 'rows').length;

        return `Block ${rowLetter(blocks)}`;
    }

    return NAMES[kind];
}

/** A new item of a kind, with sizes a planner would start from. */
export function makeItem(kind, over = {}) {
    const base = { id: newId(), kind, x: 0, y: 0, rot: 0, name: NAMES[kind] };
    switch (kind) {
        case 'round':
            Object.assign(base, { seats: 8 });
            break;
        case 'rect':
            Object.assign(base, { seats: 6, sides: 2 });
            break;
        case 'rows':
            Object.assign(base, { rows: 5, perRow: 10 });
            break;
        case 'stage':
            Object.assign(base, { w: 400, h: 200 });
            break;
        case 'dance':
            Object.assign(base, { w: 320, h: 320 });
            break;
        case 'bar':
            Object.assign(base, { w: 160, h: 50 });
            break;
        case 'label':
            base.name = 'Label';
            break;
        default:
            break;
    }

    return Object.assign(base, over);
}

/* ------------------------------------------------------------------ */
/* Seats and guests                                                    */
/* ------------------------------------------------------------------ */

export function seatKey(itemId, n) {
    return `${itemId}:${n}`;
}

/** Every seat in the room, in item order: { key, itemId, n, x, y, label, table }. */
export function allSeats(state) {
    const out = [];
    state.items.forEach((item) => {
        if (!isSeated(item)) return;
        const name = itemName(item);
        seatPositions(item).forEach((s) => {
            const p = toRoom(item, s.x, s.y);
            out.push({ key: seatKey(item.id, s.n), itemId: item.id, n: s.n, x: p.x, y: p.y, label: s.label, table: name });
        });
    });

    return out;
}

/** The seats that exist, as a Set of keys, from the items alone (no positions worked out). */
function seatKeys(state) {
    const keys = new Set();
    state.items.forEach((item) => {
        for (let n = 1; n <= seatCount(item); n++) keys.add(seatKey(item.id, n));
    });

    return keys;
}

/**
 * Unseats a guest whose seat is gone, and the second of two guests on one seat. Returns how many
 * guests it moved off, so the page can say so.
 */
export function normalize(state) {
    const keys = seatKeys(state);
    const used = new Set();
    let moved = 0;
    state.guests.forEach((g) => {
        if (g.seat && (!keys.has(g.seat) || used.has(g.seat))) {
            g.seat = null;
            moved += 1;
        }
        if (g.seat) used.add(g.seat);
    });

    return moved;
}

/** seat key -> guest */
export function seatMap(state) {
    const map = {};
    state.guests.forEach((g) => {
        if (g.seat) map[g.seat] = g;
    });

    return map;
}

/**
 * A pasted guest list: one name a line. A blank line starts a new party, and auto-assign keeps a
 * party at one table where it can. A list copied from a spreadsheet keeps its first column only.
 */
export function parseGuests(text, partyStart = 1) {
    const out = [];
    let party = partyStart;
    let inParty = false;
    String(text ?? '').split(/\r?\n/).forEach((line) => {
        const name = clip(line.split('\t')[0], 120).trim().replace(/\s+/g, ' ');
        if (!name) {
            if (inParty) {
                party += 1;
                inParty = false;
            }

            return;
        }
        inParty = true;
        out.push({ id: newId(), name, party, seat: null });
    });

    return out;
}

export function nextParty(state) {
    return state.guests.reduce((max, g) => Math.max(max, g.party || 0), 0) + 1;
}

/**
 * Seats every unseated guest in an empty seat. Parties (guests pasted together) go to the first
 * table with room for all of them, in the order tables were added; a party that fits nowhere
 * whole is split over the tables with room, rather than left standing. Rows of chairs are filled
 * front to back. Returns how many guests it seated.
 */
export function autoAssign(state) {
    normalize(state);
    const taken = new Set(state.guests.filter((g) => g.seat).map((g) => g.seat));
    const free = state.items.filter(isSeated).map((item) => {
        const seats = [];
        for (let n = 1; n <= seatCount(item); n++) {
            const key = seatKey(item.id, n);
            if (!taken.has(key)) seats.push(key);
        }

        return { item, seats };
    });

    const waiting = state.guests.filter((g) => !g.seat);
    const parties = [];
    const byParty = new Map();
    waiting.forEach((g) => {
        if (!byParty.has(g.party)) {
            byParty.set(g.party, []);
            parties.push(byParty.get(g.party));
        }
        byParty.get(g.party).push(g);
    });

    let seated = 0;
    const sit = (guest, table) => {
        guest.seat = table.seats.shift();
        seated += 1;
    };
    parties.forEach((party) => {
        const whole = free.find((t) => t.item.kind !== 'rows' && t.seats.length >= party.length)
            || free.find((t) => t.seats.length >= party.length);
        if (whole) {
            party.forEach((g) => sit(g, whole));

            return;
        }
        party.forEach((g) => {
            const table = free.find((t) => t.seats.length);
            if (table) sit(g, table);
        });
    });

    return seated;
}

/** "Ana María López" -> "López Ana María", for the find-your-seat list in surname order. */
export function sortKey(name, by) {
    const clean = name.trim().replace(/[.,]/g, '');
    if (by !== 'last') return clean.toLowerCase();
    const parts = clean.split(/\s+/);
    // A trailing "Jr", "Sr" or numeral is not the surname.
    let last = parts.length - 1;
    if (last > 0 && /^(jr|sr|ii|iii|iv)$/i.test(parts[last])) last -= 1;
    const surname = parts[last] || '';

    return `${surname} ${parts.filter((_, i) => i !== last).join(' ')}`.toLowerCase();
}

const collator = typeof Intl !== 'undefined' ? new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' }) : null;
const compare = (a, b) => (collator ? collator.compare(a, b) : a.localeCompare(b));

/** What each guest is told: { guest, table, seat, itemId }, table '' for a guest with no seat. */
export function placements(state) {
    const seats = {};
    allSeatsLite(state).forEach((s) => { seats[s.key] = s; });

    return state.guests.map((g) => {
        const s = g.seat ? seats[g.seat] : null;

        return { guest: g.name, id: g.id, table: s ? s.table : '', seat: s ? s.label : '', itemId: s ? s.itemId : null };
    });
}

/** Seat labels and table names without positions (cheaper, and all the lists need). */
function allSeatsLite(state) {
    const out = [];
    state.items.forEach((item) => {
        if (!isSeated(item)) return;
        const name = itemName(item);
        if (item.kind === 'rows') {
            for (let r = 0; r < item.rows; r++) {
                for (let s = 0; s < item.perRow; s++) {
                    out.push({ key: seatKey(item.id, r * item.perRow + s + 1), itemId: item.id, label: `${rowLetter(r)}${s + 1}`, table: name });
                }
            }
        } else {
            for (let n = 1; n <= item.seats; n++) out.push({ key: seatKey(item.id, n), itemId: item.id, label: String(n), table: name });
        }
    });

    return out;
}

/** The alphabetical list a guest finds their name on at the door. */
export function findYourSeat(state, by = 'last') {
    return placements(state)
        .filter((p) => p.table)
        .sort((a, b) => compare(sortKey(a.guest, by), sortKey(b.guest, by)) || compare(a.table, b.table));
}

/** Each seated item with its guests, seat by seat, in table order ("Table 2" before "Table 10"). */
export function byTable(state) {
    const map = seatMap(state);
    const tables = state.items.filter(isSeated).map((item) => {
        const guests = [];
        allSeatsLite({ items: [item] }).forEach((s) => {
            if (map[s.key]) guests.push({ seat: s.label, guest: map[s.key].name });
        });

        return { id: item.id, table: itemName(item), seats: seatCount(item), guests };
    });

    return tables.sort((a, b) => compare(a.table, b.table));
}

export function unseated(state) {
    return state.guests.filter((g) => !g.seat);
}

/** A spreadsheet cell that cannot run as a formula, quoted for CSV. */
export function csvCell(value) {
    let text = String(value ?? '');
    if (/^[=+\-@\t\r]/.test(text)) text = `'${text}`;

    return /[",\r\n]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
}

/**
 * Guest, table and seat, one guest a line in the find-your-seat order, unseated guests last. Starts
 * with a byte order mark, so Excel reads accented names as they are, and ends lines with CRLF.
 */
export function toCsv(state, by = 'last') {
    const seated = findYourSeat(state, by);
    const rest = placements(state).filter((p) => !p.table)
        .sort((a, b) => compare(sortKey(a.guest, by), sortKey(b.guest, by)));
    const lines = [['Guest', 'Table', 'Seat'], ...seated.map((p) => [p.guest, p.table, p.seat]), ...rest.map((p) => [p.guest, '', ''])];

    return `﻿${lines.map((l) => l.map(csvCell).join(',')).join('\r\n')}\r\n`;
}

/** Seats, guests and the floor area for each seat, which is how planners check a room's fit. */
export function stats(state) {
    const seats = state.items.reduce((sum, item) => sum + seatCount(item), 0);
    const seated = state.guests.filter((g) => g.seat).length;
    const sqft = (state.room.w / UNITS_PER_FOOT) * (state.room.h / UNITS_PER_FOOT);

    return {
        seats,
        guests: state.guests.length,
        seated,
        unseated: state.guests.length - seated,
        tables: state.items.filter((i) => i.kind === 'round' || i.kind === 'rect').length,
        sqft,
        perSeat: seats ? sqft / seats : 0,
    };
}

/** A length in the visitor's units: "60 ft" or "18.3 m". */
export function formatLength(units, unit) {
    if (unit === 'm') {
        const m = units / UNITS_PER_METRE;

        return `${m >= 10 ? Math.round(m) : Math.round(m * 10) / 10} m`;
    }
    const ft = units / UNITS_PER_FOOT;

    return `${Math.round(ft * 2) / 2} ft`;
}

export function formatArea(sqft, unit) {
    if (unit === 'm') {
        const m2 = sqft * 0.09290304;

        return `${m2 >= 10 ? Math.round(m2).toLocaleString('en-US') : Math.round(m2 * 10) / 10} m²`;
    }

    return `${Math.round(sqft).toLocaleString('en-US')} sq ft`;
}

/** The unit the visitor's own country measures rooms in. */
export function defaultUnit(locale) {
    const region = (() => {
        try {
            return new Intl.Locale(locale || 'en-US').maximize().region;
        } catch (e) {
            return 'US';
        }
    })();

    return ['US', 'LR', 'MM', 'GB'].includes(region) ? 'ft' : 'm';
}

export function fileName(name, extension) {
    const base = String(name || '').normalize('NFKD').replace(/[̀-ͯ]/g, '')
        .toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60);

    return `${base || 'seating-chart'}.${extension}`;
}

/* ------------------------------------------------------------------ */
/* Stored state                                                        */
/* ------------------------------------------------------------------ */

function cleanItem(raw) {
    if (!raw || typeof raw !== 'object' || !KINDS.includes(raw.kind)) return null;
    const room = [-4000, 12000];
    const item = makeItem(raw.kind, {
        id: typeof raw.id === 'string' && /^[\w-]{1,40}$/.test(raw.id) ? raw.id : newId(),
        x: clamp(raw.x, room, 0),
        y: clamp(raw.y, room, 0),
        rot: ((clamp(raw.rot, [-3600, 3600], 0) % 360) + 360) % 360,
        name: clip(raw.name, 60),
    });
    if (item.kind === 'round') item.seats = clamp(raw.seats, LIMITS.roundSeats, 8);
    if (item.kind === 'rect') {
        item.seats = clamp(raw.seats, LIMITS.rectSeats, 6);
        item.sides = Number(raw.sides) === 1 ? 1 : 2;
    }
    if (item.kind === 'rows') {
        item.rows = clamp(raw.rows, LIMITS.rows, 5);
        item.perRow = clamp(raw.perRow, LIMITS.perRow, 10);
    }
    if (SIZED.includes(item.kind)) {
        item.w = clamp(raw.w, LIMITS.size, item.w);
        item.h = clamp(raw.h, LIMITS.size, item.h);
    }

    return item;
}

/**
 * A stored state, checked field by field. Anything that does not fit is dropped or put back to its
 * default, so a hand-edited or older entry in localStorage cannot break the page. Null when there
 * is nothing usable (a first visit starts on the example).
 */
export function cleanState(raw) {
    if (!raw || typeof raw !== 'object' || raw.v !== VERSION || !Array.isArray(raw.items) || !Array.isArray(raw.guests)) {
        return null;
    }
    const feet = [MIN_ROOM_FEET * UNITS_PER_FOOT, MAX_ROOM_FEET * UNITS_PER_FOOT];
    const ids = new Set();
    const items = raw.items.slice(0, MAX_ITEMS).map(cleanItem).filter((item) => {
        if (!item || ids.has(item.id)) return false;
        ids.add(item.id);

        return true;
    });
    const guests = raw.guests.slice(0, MAX_GUESTS).filter((g) => g && typeof g === 'object').map((g) => ({
        id: typeof g.id === 'string' && /^[\w-]{1,40}$/.test(g.id) ? g.id : newId(),
        name: clip(g.name, 120).trim() || 'Guest',
        party: clamp(g.party, [1, 100000], 1),
        seat: typeof g.seat === 'string' && /^[\w-]{1,40}:\d{1,4}$/.test(g.seat) ? g.seat : null,
    }));
    const state = {
        v: VERSION,
        name: clip(raw.name, 120),
        unit: raw.unit === 'm' ? 'm' : 'ft',
        sortBy: raw.sortBy === 'first' ? 'first' : 'last',
        names: raw.names !== false,
        room: { w: clamp(raw.room?.w, feet, 1000), h: clamp(raw.room?.h, feet, 800) },
        items,
        guests,
    };
    normalize(state);

    return state;
}

/* ------------------------------------------------------------------ */
/* Starter layouts                                                     */
/* ------------------------------------------------------------------ */

const ft = (n) => n * UNITS_PER_FOOT;

const SAMPLE_GUESTS = [
    ['Olivia Bennett', 'James Bennett'],
    ['Sofia Moreno', 'Daniel Moreno', 'Lucia Moreno'],
    ['Grace Okafor', 'Samuel Okafor'],
    ['Priya Shah', 'Arjun Shah'],
    ['Hannah Weiss'],
    ['Noah Kim', 'Emma Kim'],
    ['Liam Walsh', 'Aoife Walsh'],
    ['Mateo Rossi', 'Giulia Rossi'],
    ['Chloe Martin'],
    ['Yusuf Demir', 'Elif Demir'],
];

export const STARTERS = [
    { value: 'wedding', label: 'Wedding reception' },
    { value: 'gala', label: 'Gala dinner' },
    { value: 'classroom', label: 'Classroom' },
    { value: 'theater', label: 'Theater rows' },
    { value: 'conference', label: 'Conference' },
    { value: 'empty', label: 'Empty room' },
];

function layout(kind) {
    const T = (over) => makeItem(over.kind, over);
    switch (kind) {
        case 'wedding': {
            const items = [];
            let n = 1;
            [[ft(8), ft(15)], [ft(21), ft(15)], [ft(49), ft(15)], [ft(62), ft(15)],
                [ft(8), ft(27)], [ft(21), ft(27)], [ft(49), ft(27)], [ft(62), ft(27)],
                [ft(14.5), ft(38)], [ft(27.5), ft(38)], [ft(42.5), ft(38)], [ft(55.5), ft(38)]].forEach(([x, y]) => {
                items.push(T({ kind: 'round', name: `Table ${n++}`, seats: 8, x, y }));
            });
            // After the rounds: auto-assign fills tables in the order they were added, and the
            // head table is the one a planner fills by hand.
            items.push(
                T({ kind: 'rect', name: 'Head table', seats: 10, sides: 1, x: ft(35), y: ft(6) }),
                T({ kind: 'dance', x: ft(35), y: ft(21), w: ft(18), h: ft(16) }),
                T({ kind: 'bar', x: ft(8), y: ft(46), w: ft(10), h: ft(3) }),
                T({ kind: 'rect', name: 'Cake table', seats: 0, x: ft(62), y: ft(46) }),
                T({ kind: 'door', name: 'Entrance', x: ft(35), y: ft(48.5) }),
            );

            return { name: 'Our wedding reception', room: { w: ft(70), h: ft(50) }, items };
        }
        case 'gala': {
            const items = [
                T({ kind: 'stage', x: ft(40), y: ft(6), w: ft(24), h: ft(9) }),
                T({ kind: 'bar', x: ft(77), y: ft(30), w: ft(12), h: ft(3), rot: 90 }),
                T({ kind: 'door', name: 'Entrance', x: ft(40), y: ft(58.5) }),
                T({ kind: 'label', name: 'Silent auction', x: ft(10), y: ft(56) }),
            ];
            let n = 1;
            [20, 32, 44].forEach((y) => {
                [10, 25, 40, 55, 70].forEach((x) => {
                    items.push(T({ kind: 'round', name: `Table ${n++}`, seats: 10, x: ft(x), y: ft(y) }));
                });
            });

            return { name: 'Annual gala dinner', room: { w: ft(80), h: ft(60) }, items };
        }
        case 'classroom': {
            const items = [];
            let n = 1;
            [12, 19, 26, 33].forEach((y) => {
                [6, 15, 25, 34].forEach((x) => {
                    items.push(T({ kind: 'rect', name: `Desk ${n++}`, seats: 2, sides: 1, rot: 180, x: ft(x), y: ft(y) }));
                });
            });
            // The teacher's desk last, so Seat everyone fills the pupils' desks.
            items.push(
                T({ kind: 'stage', name: 'Whiteboard', x: ft(20), y: ft(1.5), w: ft(14), h: ft(1.5) }),
                T({ kind: 'rect', name: 'Teacher', seats: 1, sides: 1, x: ft(32), y: ft(6) }),
                T({ kind: 'door', x: ft(37), y: ft(38.5) }),
            );

            return { name: 'Room 12, first term', room: { w: ft(40), h: ft(40) }, items };
        }
        case 'theater':
            return {
                name: 'Spring show',
                room: { w: ft(60), h: ft(58) },
                items: [
                    T({ kind: 'stage', x: ft(30), y: ft(6), w: ft(36), h: ft(10) }),
                    T({ kind: 'rows', name: 'Left', rows: 12, perRow: 6, rot: 8, x: ft(11), y: ft(32) }),
                    T({ kind: 'rows', name: 'Centre', rows: 12, perRow: 12, x: ft(30), y: ft(31) }),
                    T({ kind: 'rows', name: 'Right', rows: 12, perRow: 6, rot: 352, x: ft(49), y: ft(32) }),
                    T({ kind: 'rect', name: 'Sound desk', seats: 0, x: ft(30), y: ft(52) }),
                    T({ kind: 'door', x: ft(5), y: ft(56.5) }),
                    T({ kind: 'door', x: ft(55), y: ft(56.5) }),
                ],
            };
        case 'conference':
            return {
                name: 'Members conference',
                room: { w: ft(60), h: ft(50) },
                items: [
                    T({ kind: 'stage', name: 'Stage and screen', x: ft(30), y: ft(5), w: ft(20), h: ft(7) }),
                    T({ kind: 'rows', name: 'Left', rows: 8, perRow: 10, x: ft(19), y: ft(23) }),
                    T({ kind: 'rows', name: 'Right', rows: 8, perRow: 10, x: ft(41), y: ft(23) }),
                    T({ kind: 'rect', name: 'Registration', seats: 0, x: ft(12), y: ft(43) }),
                    T({ kind: 'bar', name: 'Coffee', x: ft(48), y: ft(44), w: ft(10), h: ft(3) }),
                    T({ kind: 'door', x: ft(30), y: ft(48.5) }),
                ],
            };
        default:
            return { name: '', room: { w: ft(50), h: ft(40) }, items: [] };
    }
}

/**
 * A starter room. Keeps the guests of the room it replaces, unseated, because a list someone
 * pasted is the part that took work; a first visit gets a few sample guests to show the idea.
 */
export function starterState(kind, previous = null) {
    const base = layout(kind);
    const guests = previous
        ? previous.guests.map((g) => ({ ...g, seat: null }))
        : [];

    return {
        v: VERSION,
        name: base.name,
        unit: previous?.unit || 'ft',
        sortBy: previous?.sortBy || 'last',
        names: previous ? previous.names : true,
        room: base.room,
        items: base.items,
        guests,
    };
}

/** What a first visit opens on: the wedding, with sample guests and most of them seated. */
export function sampleState(unit = 'ft') {
    const state = starterState('wedding');
    state.unit = unit;
    SAMPLE_GUESTS.forEach((party, i) => {
        party.forEach((name) => state.guests.push({ id: newId(), name, party: i + 1, seat: null }));
    });
    autoAssign(state);
    // Two left standing, so the unseated list and the drag onto a seat show from the start.
    state.guests.slice(-2).forEach((g) => { g.seat = null; });

    return state;
}
