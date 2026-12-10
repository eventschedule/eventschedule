<script setup>
/**
 * The free seating chart maker on /seating-chart-maker.
 *
 * Client-side only: no request is made, and the work is kept in this browser's localStorage so a
 * refresh does not lose it. The model (seats, guests, auto-assign, the CSV and the lists that
 * print) is resources/js/seating-chart-maker/chart.js; the room is drawn by
 * SeatingChartDrawing.vue, here on the canvas and again in the light copy teleported to <body>,
 * which is what prints and what the PNG is made from.
 *
 * Pointer input: one pointer on an item drags it (snapped to half a foot), on a chair with no drag
 * it seats the guest being placed, on the floor it pans; two pointers pinch to zoom. A guest is
 * dragged from the list by their handle onto a chair, or picked by name and placed with a tap, or
 * given a table from their select, which is the keyboard's way.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import SeatingChartDrawing from './SeatingChartDrawing.vue';
import {
    MAX_GUESTS, MAX_ITEMS, MAX_ROOM_FEET, MIN_ROOM_FEET, SNAP, STARTERS, STORAGE_KEY, UNITS_PER_FOOT, UNITS_PER_METRE,
    allSeats, autoAssign, byTable, cleanState, contentBounds, defaultUnit, fileName, findYourSeat, formatArea,
    formatLength, isSeated, itemBounds, itemName, itemSize, makeItem, newId, nextName, nextParty, normalize, parseGuests,
    roundDiameter, sampleState, seatCount, seatMap, snap, starterState, stats, toCsv,
} from '../seating-chart-maker/chart.js';

const locale = document.documentElement.lang || 'en';

function load() {
    try {
        const saved = cleanState(JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null'));
        if (saved) return saved;
    } catch (e) {
        // Private mode or a broken entry: start from the example.
    }

    return sampleState(defaultUnit(navigator.language || locale));
}

const state = reactive(load());

/* ---------------------------------------------------------------- */
/* Colours                                                           */
/* ---------------------------------------------------------------- */

const LIGHT = {
    outside: '#eef2f7', room: '#ffffff', gridMinor: '#f1f4f8', gridMajor: '#e2e8f0', wall: '#94a3b8',
    table: '#f8fafc', tableStroke: '#94a3b8', block: '#f3f6fa',
    seat: '#ffffff', seatStroke: '#94a3b8', taken: '#2f5fd0', takenText: '#ffffff',
    stage: '#e2e8f0', stageStroke: '#94a3b8', dance: '#e0f2fe', danceStroke: '#38bdf8', bar: '#fef3c7', barStroke: '#d97706',
    door: '#475569', ink: '#111827', inkSoft: '#4b5563', select: '#2f5fd0', mark: '#f59e0b', free: '#16a34a', drop: '#16a34a',
};
const DARK = {
    outside: '#0b0b10', room: '#15151d', gridMinor: '#1b1b25', gridMajor: '#272734', wall: '#525a68',
    table: '#22222d', tableStroke: '#6b7280', block: '#1c1c26',
    seat: '#15151d', seatStroke: '#6b7280', taken: '#4E81FA', takenText: '#0a0a0f',
    stage: '#262633', stageStroke: '#525a68', dance: '#0c2a3d', danceStroke: '#0ea5e9', bar: '#3a2a0a', barStroke: '#d97706',
    door: '#9ca3af', ink: '#f3f4f6', inkSoft: '#a1a1aa', select: '#7aa2ff', mark: '#fbbf24', free: '#22c55e', drop: '#22c55e',
};
const PAPER = { ...LIGHT, outside: '#ffffff', gridMinor: '#f5f7fa', gridMajor: '#e8edf3' };

const dark = ref(document.documentElement.classList.contains('dark'));
const palette = computed(() => (dark.value ? DARK : LIGHT));
let themeObserver = null;

/* ---------------------------------------------------------------- */
/* Derived                                                           */
/* ---------------------------------------------------------------- */

const seated = computed(() => seatMap(state));
const seats = computed(() => {
    const map = {};
    allSeats(state).forEach((s) => { map[s.key] = s; });

    return map;
});
const totals = computed(() => stats(state));
const seatedItems = computed(() => state.items.filter(isSeated));
const freeAt = computed(() => {
    const free = {};
    seatedItems.value.forEach((item) => {
        let n = 0;
        for (let i = 1; i <= seatCount(item); i++) if (!seated.value[`${item.id}:${i}`]) n += 1;
        free[item.id] = n;
    });

    return free;
});

const selectedId = ref(null);
const selected = computed(() => state.items.find((i) => i.id === selectedId.value) || null);
const pickedId = ref(null);
const picked = computed(() => state.guests.find((g) => g.id === pickedId.value) || null);
const search = ref('');
const shownKey = ref(null);
const status = ref('');
const pasteText = ref('');
const starter = ref('wedding');

const matches = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return null;

    return new Set(state.guests.filter((g) => g.name.toLowerCase().includes(q)).map((g) => g.id));
});
const marked = computed(() => {
    const set = new Set();
    if (matches.value) {
        state.guests.forEach((g) => {
            if (g.seat && matches.value.has(g.id)) set.add(g.seat);
        });
    }
    if (shownKey.value) set.add(shownKey.value);

    return set;
});
const LIST_CAP = 300;
const listed = computed(() => {
    const all = matches.value ? state.guests.filter((g) => matches.value.has(g.id)) : state.guests;

    return {
        waiting: all.filter((g) => !g.seat),
        placed: all.filter((g) => g.seat),
        total: all.length,
    };
});

function where(guest) {
    const s = guest.seat ? seats.value[guest.seat] : null;

    return s ? `${s.table}, seat ${s.label}` : '';
}

/* ---------------------------------------------------------------- */
/* Saving and undo                                                   */
/* ---------------------------------------------------------------- */

let saveTimer = null;
watch(state, () => {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(() => {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
        } catch (e) {
            // Storage full or turned off: the tool still works, it just will not survive a refresh.
        }
    }, 300);
}, { deep: true });

const history = ref([]);
function record(snapshot = JSON.stringify(state)) {
    if (history.value[history.value.length - 1] === snapshot) return;
    history.value.push(snapshot);
    if (history.value.length > 60) history.value.shift();
}
let editSnapshot = null;
function beginEdit() {
    editSnapshot = JSON.stringify(state);
}
function endEdit() {
    if (editSnapshot && editSnapshot !== JSON.stringify(state)) record(editSnapshot);
    editSnapshot = null;
}
function undo() {
    const snapshot = history.value.pop();
    if (!snapshot) return;
    const restored = cleanState(JSON.parse(snapshot));
    if (!restored) return;
    Object.assign(state, restored);
    if (selectedId.value && !state.items.some((i) => i.id === selectedId.value)) selectedId.value = null;
    pickedId.value = null;
    say('Undone.');
}

let statusTimer = null;
function say(message) {
    status.value = '';
    clearTimeout(statusTimer);
    // A fresh write each time, so a screen reader announces the same message twice in a row.
    nextTick(() => {
        status.value = message;
        statusTimer = setTimeout(() => { status.value = ''; }, 7000);
    });
}

function afterSeatsChanged() {
    const moved = normalize(state);
    if (moved) say(`${moved} ${moved === 1 ? 'guest is' : 'guests are'} back on the not seated list.`);
}

/* ---------------------------------------------------------------- */
/* The view: zoom and pan                                            */
/* ---------------------------------------------------------------- */

const svgWrap = ref(null);
const view = reactive({ x: 0, y: 0, w: 1000, h: 700 });
const viewBox = computed(() => `${view.x} ${view.y} ${view.w} ${view.h}`);
const MIN_VIEW = 160;
const MAX_VIEW = 24000;

function box() {
    const el = svgWrap.value?.querySelector('svg');
    const r = el?.getBoundingClientRect();

    return r && r.width > 0 && r.height > 0 ? r : { left: 0, top: 0, width: 1000, height: 700 };
}

// On a phone the canvas takes the room's own shape (within limits), so a wide room is not a thin
// strip in the middle of a tall box. From a laptop up the CSS height stands.
const canvasStyle = ref({});
function sizeCanvas() {
    const wrap = svgWrap.value;
    if (!wrap || window.innerWidth >= 1024) {
        canvasStyle.value = {};

        return;
    }
    const b = contentBounds(state, 30);
    // 64px under the room for the zoom buttons, which sit on the canvas.
    const h = Math.round(Math.min(window.innerHeight * 0.62, Math.max(300, (wrap.clientWidth * b.h) / b.w + 64)));
    canvasStyle.value = { height: `${h}px` };
}

function fit() {
    sizeCanvas();
    const b = contentBounds(state, 30);
    const r = box();
    const height = canvasStyle.value.height ? parseFloat(canvasStyle.value.height) : r.height;
    const aspect = r.width / height;
    if (b.w / b.h > aspect) {
        view.w = b.w;
        view.h = b.w / aspect;
        view.x = b.x;
        // On a phone the room sits at the top, clear of the zoom buttons below it.
        view.y = canvasStyle.value.height ? b.y : b.y - (view.h - b.h) / 2;
    } else {
        view.h = b.h;
        view.w = b.h * aspect;
        view.y = b.y;
        view.x = b.x - (view.w - b.w) / 2;
    }
}

/** Content units under a client point. The view always has the box's shape, so this is linear. */
function toContent(clientX, clientY) {
    const r = box();

    return { x: view.x + ((clientX - r.left) / r.width) * view.w, y: view.y + ((clientY - r.top) / r.height) * view.h };
}

function zoomAt(factor, clientX, clientY) {
    const r = box();
    const cx = clientX ?? r.left + r.width / 2;
    const cy = clientY ?? r.top + r.height / 2;
    const p = toContent(cx, cy);
    const w = Math.min(MAX_VIEW, Math.max(MIN_VIEW, view.w / factor));
    const f = w / view.w;
    view.x = p.x - (p.x - view.x) * f;
    view.y = p.y - (p.y - view.y) * f;
    view.w = w;
    view.h *= f;
}

function centreOn(x, y) {
    view.x = x - view.w / 2;
    view.y = y - view.h / 2;
}

let resizeObserver = null;
function keepShape() {
    const r = box();
    const h = view.w * (r.height / r.width);
    view.y += (view.h - h) / 2;
    view.h = h;
}

function onWheel(e) {
    // The page scrolls on a plain wheel; a pinch on a trackpad arrives as ctrl + wheel.
    if (!e.ctrlKey && !e.metaKey) return;
    e.preventDefault();
    zoomAt(Math.exp(-e.deltaY * 0.01), e.clientX, e.clientY);
}

/* ---------------------------------------------------------------- */
/* Pointer: drag items, pan, pinch, tap a chair                      */
/* ---------------------------------------------------------------- */

const pointers = new Map();
let gesture = null;

function onPointerDown(e) {
    if (e.button !== undefined && e.button !== 0 && e.pointerType === 'mouse') return;
    e.currentTarget.setPointerCapture?.(e.pointerId);
    pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });

    if (pointers.size === 2) {
        const [a, b] = [...pointers.values()];
        gesture = { type: 'pinch', dist: Math.hypot(a.x - b.x, a.y - b.y) || 1 };

        return;
    }
    if (pointers.size > 2) return;

    const seatEl = e.target.closest?.('[data-seat]');
    const itemEl = e.target.closest?.('[data-item]');
    const start = toContent(e.clientX, e.clientY);
    if (itemEl) {
        const item = state.items.find((i) => i.id === itemEl.getAttribute('data-item'));
        gesture = {
            type: 'item', item, start, from: { x: item.x, y: item.y }, client: { x: e.clientX, y: e.clientY },
            moved: false, seat: seatEl?.getAttribute('data-seat') || null, snapshot: JSON.stringify(state),
        };
    } else {
        gesture = { type: 'pan', client: { x: e.clientX, y: e.clientY }, from: { x: view.x, y: view.y }, moved: false };
    }
}

function onPointerMove(e) {
    if (!pointers.has(e.pointerId)) return;
    pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (!gesture) return;

    if (gesture.type === 'pinch' && pointers.size === 2) {
        const [a, b] = [...pointers.values()];
        const dist = Math.hypot(a.x - b.x, a.y - b.y) || 1;
        zoomAt(dist / gesture.dist, (a.x + b.x) / 2, (a.y + b.y) / 2);
        gesture.dist = dist;

        return;
    }
    const dx = e.clientX - gesture.client.x;
    const dy = e.clientY - gesture.client.y;
    if (!gesture.moved && Math.hypot(dx, dy) < 4) return;

    if (gesture.type === 'item') {
        if (!gesture.moved) {
            record(gesture.snapshot);
            selectedId.value = gesture.item.id;
        }
        gesture.moved = true;
        const p = toContent(e.clientX, e.clientY);
        gesture.item.x = snap(gesture.from.x + p.x - gesture.start.x);
        gesture.item.y = snap(gesture.from.y + p.y - gesture.start.y);
    } else if (gesture.type === 'pan') {
        gesture.moved = true;
        const r = box();
        view.x = gesture.from.x - (dx / r.width) * view.w;
        view.y = gesture.from.y - (dy / r.height) * view.h;
    }
}

function onPointerUp(e) {
    pointers.delete(e.pointerId);
    const g = gesture;
    if (pointers.size === 0) gesture = null;
    else if (g?.type === 'pinch') {
        // One finger still down after a pinch: let it pan from here.
        const [rest] = [...pointers.values()];
        gesture = { type: 'pan', client: rest, from: { x: view.x, y: view.y }, moved: true };
    }
    if (!g || g.moved || e.type === 'pointercancel') return;

    if (g.type === 'item') {
        if (g.seat && (picked.value || seated.value[g.seat])) {
            tapSeat(g.seat);
        } else {
            selectedId.value = g.item.id;
        }
    } else if (g.type === 'pan') {
        selectedId.value = null;
    }
}

function tapSeat(key) {
    if (picked.value) {
        placeGuest(picked.value, key);
        pickedId.value = null;

        return;
    }
    const guest = seated.value[key];
    if (guest) {
        pickedId.value = guest.id;
        say(`Moving ${guest.name}. Choose another seat, or press Escape to leave them where they are.`);
    }
}

function placeGuest(guest, key) {
    const s = seats.value[key];
    if (!s) return;
    if (guest.seat === key) {
        say(`${guest.name} is already at ${s.table}, seat ${s.label}.`);

        return;
    }
    record();
    const other = seated.value[key];
    const from = guest.seat;
    guest.seat = key;
    if (other && other !== guest) {
        other.seat = from;
        say(from
            ? `${guest.name} is at ${s.table}, seat ${s.label}. ${other.name} took their old seat.`
            : `${guest.name} is at ${s.table}, seat ${s.label}. ${other.name} is not seated now.`);
    } else {
        say(`${guest.name} is at ${s.table}, seat ${s.label}.`);
    }
}

/* ---------------------------------------------------------------- */
/* Keyboard on the canvas                                            */
/* ---------------------------------------------------------------- */

function onCanvasKey(e) {
    const item = selected.value;
    const step = e.shiftKey ? SNAP * 5 : SNAP;
    const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
    if (moves[e.key] && item) {
        e.preventDefault();
        if (!e.repeat) record();
        item.x += moves[e.key][0];
        item.y += moves[e.key][1];
    } else if ((e.key === 'Delete' || e.key === 'Backspace') && item) {
        e.preventDefault();
        removeItem(item);
    } else if ((e.key === 'r' || e.key === 'R') && item && !e.metaKey && !e.ctrlKey) {
        e.preventDefault();
        rotate(item, e.shiftKey ? -15 : 15);
    } else if (e.key === '+' || e.key === '=') {
        e.preventDefault();
        zoomAt(1.25);
    } else if (e.key === '-') {
        e.preventDefault();
        zoomAt(0.8);
    } else if (e.key === '0') {
        e.preventDefault();
        fit();
    }
}

function onRootKey(e) {
    const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName);
    if ((e.metaKey || e.ctrlKey) && !e.shiftKey && e.key.toLowerCase() === 'z' && !typing) {
        e.preventDefault();
        undo();
    } else if (e.key === 'Escape' && pickedId.value) {
        pickedId.value = null;
        say('Nobody is being placed now.');
    }
}

/* ---------------------------------------------------------------- */
/* Items                                                             */
/* ---------------------------------------------------------------- */

const ADD = [
    { kind: 'round', label: 'Round table' },
    { kind: 'rect', label: 'Long table' },
    { kind: 'rows', label: 'Chair rows' },
    { kind: 'stage', label: 'Stage' },
    { kind: 'dance', label: 'Dance floor' },
    { kind: 'bar', label: 'Bar' },
    { kind: 'door', label: 'Door' },
    { kind: 'label', label: 'Label' },
];

/**
 * The nearest place to (x, y), inside the room, where a new item touches nothing already there:
 * rings of candidates a foot apart, then the spot itself if the room is full.
 */
function freeSpot(item, x, y) {
    const others = state.items.map(itemBounds);
    const fits = (cx, cy) => {
        const b = itemBounds({ ...item, x: cx, y: cy });
        if (b.minX < 0 || b.minY < 0 || b.maxX > state.room.w || b.maxY > state.room.h) return false;

        return !others.some((o) => b.minX < o.maxX + 10 && b.maxX > o.minX - 10 && b.minY < o.maxY + 10 && b.maxY > o.minY - 10);
    };
    for (let r = 0; r <= 60; r++) {
        for (let i = 0; i < Math.max(1, r * 8); i++) {
            const a = (i / Math.max(1, r * 8)) * Math.PI * 2;
            const cx = snap(x + Math.cos(a) * r * UNITS_PER_FOOT);
            const cy = snap(y + Math.sin(a) * r * UNITS_PER_FOOT);
            if (fits(cx, cy)) return { x: cx, y: cy };
        }
    }

    return { x, y };
}

function addItem(kind) {
    if (state.items.length >= MAX_ITEMS) {
        say(`A chart can hold up to ${MAX_ITEMS} tables and other things.`);

        return;
    }
    record();
    const cx = Math.min(state.room.w - 60, Math.max(60, view.x + view.w / 2));
    const cy = Math.min(state.room.h - 60, Math.max(60, view.y + view.h / 2));
    const item = makeItem(kind, { name: nextName(state, kind) });
    const at = kind === 'door' ? { x: snap(cx), y: state.room.h - 30 } : freeSpot(item, snap(cx), snap(cy));
    Object.assign(item, at);
    state.items.push(item);
    selectedId.value = item.id;
    say(`Added ${itemName(item)}. Drag it into place.`);
}

function duplicate(item) {
    if (state.items.length >= MAX_ITEMS) return;
    record();
    const copy = { ...JSON.parse(JSON.stringify(item)), id: newId() };
    Object.assign(copy, freeSpot(copy, item.x + 40, item.y + 40));
    if (isSeated(item) || item.kind === 'label') copy.name = isSeated(item) ? nextName(state, item.kind) : item.name;
    state.items.push(copy);
    selectedId.value = copy.id;
    say(`Added ${itemName(copy)}, a copy of ${itemName(item)}.`);
}

function removeItem(item) {
    record();
    const name = itemName(item);
    state.items.splice(state.items.indexOf(item), 1);
    selectedId.value = null;
    const moved = normalize(state);
    say(moved
        ? `Deleted ${name}. ${moved} ${moved === 1 ? 'guest is' : 'guests are'} back on the not seated list. Undo brings it back.`
        : `Deleted ${name}. Undo brings it back.`);
    nextTick(() => svgWrap.value?.querySelector('svg')?.focus());
}

function rotate(item, by) {
    record();
    item.rot = (((item.rot || 0) + by) % 360 + 360) % 360;
}

function setNumber(item, key, value, min, max) {
    const n = Math.round(Number(value));
    if (!Number.isFinite(n)) return;
    const v = Math.min(max, Math.max(min, n));
    if (item[key] === v) return;
    record();
    item[key] = v;
    afterSeatsChanged();
}

function setAngle(item, value) {
    const n = Math.round(Number(value));
    if (!Number.isFinite(n)) return;
    record();
    item.rot = ((n % 360) + 360) % 360;
}

const perUnit = computed(() => (state.unit === 'm' ? UNITS_PER_METRE : UNITS_PER_FOOT));
const inUnit = (units) => (state.unit === 'm' ? Math.round((units / UNITS_PER_METRE) * 10) / 10 : Math.round((units / UNITS_PER_FOOT) * 2) / 2);

function setLength(target, key, value, minFeet, maxFeet) {
    const n = Number(value);
    if (!Number.isFinite(n) || n <= 0) return;
    const units = snap(Math.min(maxFeet * UNITS_PER_FOOT, Math.max(minFeet * UNITS_PER_FOOT, n * perUnit.value)));
    if (target[key] === units) return;
    record();
    target[key] = units;
}

function sizeNote(item) {
    if (item.kind === 'round') {
        const d = roundDiameter(item.seats);

        return `About ${formatLength(d, 'ft').replace(' ft', '')} ft (${formatLength(d, 'm')}) across, chairs not included.`;
    }
    if (item.kind === 'rect') {
        const { w, h } = itemSize(item);

        return `About ${formatLength(w, state.unit)} by ${formatLength(h, state.unit)}, chairs not included.`;
    }
    if (item.kind === 'rows') {
        return `${seatCount(item)} chairs, rows lettered from the front (the top of the block).`;
    }

    return '';
}

function guestsAt(item) {
    const out = [];
    for (let n = 1; n <= seatCount(item); n++) {
        const g = seated.value[`${item.id}:${n}`];
        if (g) out.push({ guest: g, label: seats.value[`${item.id}:${n}`]?.label || String(n) });
    }

    return out;
}

/* ---------------------------------------------------------------- */
/* The room                                                          */
/* ---------------------------------------------------------------- */

function useStarter() {
    const label = STARTERS.find((s) => s.value === starter.value)?.label || '';
    if (state.items.length && !window.confirm(`Replace this room with the ${label.toLowerCase()} layout? Your guest list stays, and everyone on it is unseated.`)) {
        return;
    }
    record();
    Object.assign(state, starterState(starter.value, state));
    selectedId.value = null;
    pickedId.value = null;
    nextTick(fit);
    say(`Started from the ${label.toLowerCase()} layout. Undo brings back the room you had.`);
}

function startOver() {
    if (!window.confirm('Clear the room and the guest list and start again? Undo can bring them back while this page is open.')) return;
    record();
    Object.assign(state, starterState('empty', { ...state, guests: [] }));
    state.name = '';
    selectedId.value = null;
    pickedId.value = null;
    nextTick(fit);
    say('Cleared. Pick a starting layout or add a table.');
}

/* ---------------------------------------------------------------- */
/* Guests                                                            */
/* ---------------------------------------------------------------- */

function addGuests() {
    const room = MAX_GUESTS - state.guests.length;
    const fresh = parseGuests(pasteText.value, nextParty(state));
    if (!fresh.length) {
        say('Type or paste at least one name, one name a line.');

        return;
    }
    record();
    const taken = fresh.slice(0, Math.max(0, room));
    state.guests.push(...taken);
    pasteText.value = '';
    say(taken.length < fresh.length
        ? `Added ${taken.length} guests. A chart holds up to ${MAX_GUESTS}, so ${fresh.length - taken.length} were left out.`
        : `Added ${taken.length} ${taken.length === 1 ? 'guest' : 'guests'}. Drag them onto chairs, or press Seat everyone.`);
}

function seatEveryone() {
    const waiting = state.guests.filter((g) => !g.seat).length;
    if (!waiting) {
        say('Everyone already has a seat.');

        return;
    }
    record();
    const n = autoAssign(state);
    const left = waiting - n;
    say(left
        ? `Seated ${n} ${n === 1 ? 'guest' : 'guests'}. ${left} still need a seat: add a table or more chairs.`
        : `Seated ${n} ${n === 1 ? 'guest' : 'guests'}, keeping each party at one table where there was room.`);
}

function unseatAll() {
    if (!state.guests.some((g) => g.seat)) return;
    if (!window.confirm('Take every guest off their seat? Undo puts them back.')) return;
    record();
    state.guests.forEach((g) => { g.seat = null; });
    say('Everyone is on the not seated list.');
}

function removeGuest(guest) {
    record();
    state.guests.splice(state.guests.indexOf(guest), 1);
    if (pickedId.value === guest.id) pickedId.value = null;
    say(`Removed ${guest.name}. Undo brings them back.`);
}

function removeAllGuests() {
    if (!state.guests.length || !window.confirm('Remove every guest from the list? Undo brings them back while this page is open.')) return;
    record();
    state.guests.splice(0);
    pickedId.value = null;
    say('The guest list is empty.');
}

function pick(guest) {
    if (pickedId.value === guest.id) {
        pickedId.value = null;
        say('Nobody is being placed now.');

        return;
    }
    pickedId.value = guest.id;
    say(`Placing ${guest.name}. Tap or click a chair on the chart.`);
}

function seatAtTable(guest, itemId) {
    if (!itemId) {
        if (!guest.seat) return;
        record();
        guest.seat = null;
        say(`${guest.name} is not seated now.`);

        return;
    }
    const item = state.items.find((i) => i.id === itemId);
    if (!item || guest.seat?.startsWith(`${itemId}:`)) return;
    for (let n = 1; n <= seatCount(item); n++) {
        const key = `${itemId}:${n}`;
        if (!seated.value[key]) {
            placeGuest(guest, key);

            return;
        }
    }
    say(`${itemName(item)} is full.`);
}

function show(guest) {
    const s = guest.seat ? seats.value[guest.seat] : null;
    if (!s) return;
    shownKey.value = guest.seat;
    if (view.w > 900) zoomAt(view.w / 900);
    centreOn(s.x, s.y);
    selectedId.value = null;
    say(`${guest.name}: ${s.table}, seat ${s.label}.`);
}

// Dragging a guest from the list onto a chair, with the pointer (a finger included).
const guestDrag = reactive({ id: null, name: '', x: 0, y: 0, active: false, over: null, sx: 0, sy: 0 });

function startGuestDrag(e, guest) {
    if (e.button !== undefined && e.button !== 0 && e.pointerType === 'mouse') return;
    e.preventDefault();
    Object.assign(guestDrag, { id: guest.id, name: guest.name, x: e.clientX, y: e.clientY, sx: e.clientX, sy: e.clientY, active: false, over: null });
    window.addEventListener('pointermove', moveGuestDrag);
    window.addEventListener('pointerup', endGuestDrag);
    window.addEventListener('pointercancel', cancelGuestDrag);
}

function moveGuestDrag(e) {
    guestDrag.x = e.clientX;
    guestDrag.y = e.clientY;
    if (!guestDrag.active && Math.hypot(e.clientX - guestDrag.sx, e.clientY - guestDrag.sy) > 5) guestDrag.active = true;
    if (guestDrag.active) {
        const el = document.elementFromPoint(e.clientX, e.clientY);
        guestDrag.over = el?.closest?.('#scm-canvas [data-seat]')?.getAttribute('data-seat') || null;
    }
}

function stopListening() {
    window.removeEventListener('pointermove', moveGuestDrag);
    window.removeEventListener('pointerup', endGuestDrag);
    window.removeEventListener('pointercancel', cancelGuestDrag);
}

function endGuestDrag() {
    stopListening();
    const guest = state.guests.find((g) => g.id === guestDrag.id);
    if (guest && guestDrag.active && guestDrag.over) {
        placeGuest(guest, guestDrag.over);
    } else if (guest && !guestDrag.active) {
        pick(guest);
    }
    Object.assign(guestDrag, { id: null, active: false, over: null });
}

function cancelGuestDrag() {
    stopListening();
    Object.assign(guestDrag, { id: null, active: false, over: null });
}

/* ---------------------------------------------------------------- */
/* Outputs                                                           */
/* ---------------------------------------------------------------- */

const printDrawing = ref(null);
const printBox = computed(() => contentBounds(state, 30));
const printViewBox = computed(() => `${printBox.value.x} ${printBox.value.y} ${printBox.value.w} ${printBox.value.h}`);
const findList = computed(() => findYourSeat(state, state.sortBy));
const tables = computed(() => byTable(state).filter((t) => t.seats > 0));
const notSeated = computed(() => state.guests.filter((g) => !g.seat));
const summary = computed(() => {
    const t = totals.value;
    const parts = [`${t.seats} ${t.seats === 1 ? 'seat' : 'seats'}`];
    if (t.guests) parts.push(`${t.seated} of ${t.guests} guests seated`);

    return parts.join(', ');
});

function download(blob, name) {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = name;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1500);
}

function downloadCsv() {
    if (!state.guests.length) {
        say('Add some guests first: the CSV is a list of guests and their seats.');

        return;
    }
    download(new Blob([toCsv(state, state.sortBy)], { type: 'text/csv;charset=utf-8' }), fileName(state.name, 'csv'));
    say(`Downloaded a CSV of ${state.guests.length} ${state.guests.length === 1 ? 'guest' : 'guests'}, with their table and seat.`);
}

const exporting = ref(false);
async function downloadPng() {
    const svg = printDrawing.value?.$el;
    if (!svg || exporting.value) return;
    exporting.value = true;
    try {
        const b = printBox.value;
        const scale = Math.min(3, 2400 / Math.max(b.w, b.h));
        const w = Math.round(b.w * scale);
        const h = Math.round(b.h * scale);
        const head = state.name.trim() ? 120 : 70;
        const clone = svg.cloneNode(true);
        clone.setAttribute('width', w);
        clone.setAttribute('height', h);
        const xml = new window.XMLSerializer().serializeToString(clone);
        const img = new Image();
        img.src = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(xml)}`;
        await img.decode();
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h + head;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.fillStyle = '#111827';
        ctx.textBaseline = 'alphabetic';
        const font = 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif';
        if (state.name.trim()) {
            ctx.font = `700 44px ${font}`;
            ctx.fillText(state.name.trim(), 40, 62, w - 80);
        }
        ctx.fillStyle = '#4b5563';
        ctx.font = `400 26px ${font}`;
        ctx.fillText(summary.value, 40, head - 24, w - 80);
        ctx.drawImage(img, 0, head, w, h);
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
        if (!blob) throw new Error('no blob');
        download(blob, fileName(state.name, 'png'));
        say('Downloaded the chart as a PNG image.');
    } catch (e) {
        say('Your browser could not make the image. Print or save as PDF works instead.');
    } finally {
        exporting.value = false;
    }
}

function printChart() {
    window.print();
}

/* ---------------------------------------------------------------- */

onMounted(() => {
    themeObserver = new MutationObserver(() => { dark.value = document.documentElement.classList.contains('dark'); });
    themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
    fit();
    const el = svgWrap.value?.querySelector('svg');
    if (el && 'ResizeObserver' in window) {
        resizeObserver = new ResizeObserver(keepShape);
        resizeObserver.observe(el);
    }
});

onBeforeUnmount(() => {
    themeObserver?.disconnect();
    resizeObserver?.disconnect();
    stopListening();
});

watch(search, () => { shownKey.value = null; });

const field = 'block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-base text-gray-900 shadow-sm placeholder:text-gray-400 focus:border-[#4E81FA] focus:outline-none focus:ring-2 focus:ring-[#4E81FA]/40 dark:border-white/15 dark:bg-white/[0.06] dark:text-white dark:placeholder:text-gray-500 dark:[color-scheme:dark]';
const label = 'mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300';
const toolButton = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-3.5 py-2 text-sm font-semibold text-gray-800 transition-all duration-200 hover:border-[#4E81FA] hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:border-gray-300 disabled:hover:text-gray-800 dark:border-white/15 dark:bg-white/[0.06] dark:text-gray-100 dark:hover:text-white dark:disabled:hover:border-white/15 dark:disabled:hover:text-gray-100';
const iconButton = 'inline-flex h-11 w-11 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-700 transition-all duration-200 hover:border-[#4E81FA] hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:border-white/15 dark:bg-[#1a1a22] dark:text-gray-200 dark:hover:text-white';
const textAction = 'min-h-[44px] text-sm font-semibold text-gray-600 underline-offset-4 hover:text-gray-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] disabled:opacity-40 dark:text-gray-300 dark:hover:text-white';
const card = 'rounded-3xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/[0.04]';
</script>

<template>
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1fr)_21rem] lg:items-start" @keydown="onRootKey">
        <!-- The room. Sticky beside a long guest list, so a guest can be dragged onto a chair from
             anywhere in it. -->
        <section aria-labelledby="scm-room-title" :class="[card, 'p-3 sm:p-4 lg:sticky lg:top-20']">
            <h2 id="scm-room-title" class="sr-only">The room</h2>
            <div class="-mx-3 flex items-center gap-1.5 overflow-x-auto px-3 pb-1 sm:mx-0 sm:grid sm:grid-cols-4 sm:overflow-visible sm:px-0 sm:pb-0" role="toolbar" aria-label="Add to the room">
                <button v-for="a in ADD" :key="a.kind" type="button" :class="[toolButton, 'shrink-0 !px-3']" :aria-label="`Add a ${a.label.toLowerCase()}`" @click="addItem(a.kind)">
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <circle v-if="a.kind === 'round'" cx="12" cy="12" r="5" />
                        <rect v-else-if="a.kind === 'rect'" x="3" y="9" width="18" height="6" rx="1" />
                        <path v-else-if="a.kind === 'rows'" stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16" />
                        <rect v-else-if="a.kind === 'stage'" x="3" y="5" width="18" height="10" rx="1" />
                        <path v-else-if="a.kind === 'dance'" d="M4 4h16v16H4zM4 12h16M12 4v16" />
                        <path v-else-if="a.kind === 'bar'" stroke-linecap="round" d="M5 9h14v6H5zM8 15v4M16 15v4" />
                        <path v-else-if="a.kind === 'door'" stroke-linecap="round" d="M5 20V4M5 4a16 16 0 0 1 14 16M3 20h18" />
                        <path v-else stroke-linecap="round" d="M5 7h14M12 7v12" />
                    </svg>
                    {{ a.label }}
                </button>
            </div>

            <div v-if="picked" class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-2 text-sm text-emerald-900 dark:border-emerald-500/40 dark:bg-emerald-500/10 dark:text-emerald-200">
                <span>Choose a chair for <strong>{{ picked.name }}</strong>. Green chairs are free; a taken one swaps.</span>
                <button type="button" class="min-h-[44px] font-semibold underline underline-offset-4" @click="pickedId = null">Cancel</button>
            </div>

            <div id="scm-canvas" ref="svgWrap" class="relative mt-3 overflow-hidden rounded-2xl border border-gray-200 dark:border-white/10">
                <SeatingChartDrawing
                    :state="state" :palette="palette" :view-box="viewBox"
                    :seated="seated" :selected-id="selectedId" :marked="marked" :drop-key="guestDrag.active ? guestDrag.over : null"
                    :picking="!!picked || guestDrag.active" :show-names="state.names"
                    :style="canvasStyle"
                    class="block h-[62vh] min-h-[300px] w-full cursor-grab lg:h-[calc(100vh-16.5rem)] lg:max-h-[760px] lg:min-h-[420px] touch-none select-none focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#4E81FA] active:cursor-grabbing"
                    tabindex="0" role="application" aria-roledescription="seating chart"
                    aria-label="Seating chart. Drag a table to move it. With a table selected, arrow keys move it, R turns it and Delete removes it. Plus and minus zoom, 0 fits the room."
                    @pointerdown="onPointerDown" @pointermove="onPointerMove" @pointerup="onPointerUp" @pointercancel="onPointerUp"
                    @wheel="onWheel" @keydown="onCanvasKey" />
                <div class="absolute bottom-2 end-2 flex gap-1.5 sm:bottom-3 sm:end-3 sm:flex-col">
                    <button type="button" :class="iconButton" aria-label="Zoom in" @click="zoomAt(1.25)">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                    </button>
                    <button type="button" :class="iconButton" aria-label="Zoom out" @click="zoomAt(0.8)">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M5 12h14" /></svg>
                    </button>
                    <button type="button" :class="iconButton" aria-label="Fit the room on screen" @click="fit">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5" /></svg>
                    </button>
                </div>
                <p class="pointer-events-none absolute start-2 top-2 rounded-lg bg-white/85 px-2 py-0.5 text-[11px] text-gray-600 sm:text-xs shadow-sm dark:bg-black/60 dark:text-gray-300">
                    {{ formatLength(state.room.w, state.unit) }} by {{ formatLength(state.room.h, state.unit) }}. One square is 1 ft (30 cm).
                </p>
            </div>

            <div class="mt-3 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center">
                <button type="button" :class="toolButton" @click="printChart">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 9V3.75h10.5V9M6.75 18H4.5A1.5 1.5 0 0 1 3 16.5v-6A1.5 1.5 0 0 1 4.5 9h15a1.5 1.5 0 0 1 1.5 1.5v6a1.5 1.5 0 0 1-1.5 1.5h-2.25M6.75 14.25h10.5v6H6.75z" /></svg>
                    <span class="sm:hidden">Print or PDF</span><span class="hidden sm:inline">Print or save as PDF</span>
                </button>
                <button type="button" :class="toolButton" :disabled="exporting" @click="downloadPng">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.16-5.16a2.25 2.25 0 0 1 3.18 0l5.16 5.16m-1.5-1.5 1.41-1.41a2.25 2.25 0 0 1 3.18 0l2.91 2.91M3.75 19.5h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Z" /></svg>
                    <span class="sm:hidden">PNG image</span><span class="hidden sm:inline">Download PNG</span>
                </button>
                <button type="button" :class="toolButton" @click="downloadCsv">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.375 19.5h17.25m-17.25 0a1.125 1.125 0 0 1-1.125-1.125M3.375 19.5h7.5c.621 0 1.125-.504 1.125-1.125m-9.75 0V5.625m0 12.75v-1.5c0-.621.504-1.125 1.125-1.125m18.375 2.625V5.625m0 12.75c0 .621-.504 1.125-1.125 1.125m1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125m0 3.75h-7.5A1.125 1.125 0 0 1 12 18.375m9.75-12.75c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125m19.5 0v1.5c0 .621-.504 1.125-1.125 1.125M2.25 5.625v1.5c0 .621.504 1.125 1.125 1.125m0 0h17.25m-17.25 0h7.5c.621 0 1.125.504 1.125 1.125M3.375 8.25c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125m17.25-3.75h-7.5c-.621 0-1.125.504-1.125 1.125m8.625-1.125c.621 0 1.125.504 1.125 1.125v1.5c0 .621-.504 1.125-1.125 1.125m-17.25 0h7.5m-7.5 0c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125M12 10.875v-1.5m0 1.5c0 .621-.504 1.125-1.125 1.125M12 10.875c0 .621.504 1.125 1.125 1.125m-2.25 0c.621 0 1.125.504 1.125 1.125M13.125 12h7.5m-7.5 0c-.621 0-1.125.504-1.125 1.125M20.625 12c.621 0 1.125.504 1.125 1.125v1.5c0 .621-.504 1.125-1.125 1.125m-17.25 0h7.5M12 14.625v-1.5m0 1.5c0 .621-.504 1.125-1.125 1.125M12 14.625c0 .621.504 1.125 1.125 1.125m-2.25 0c.621 0 1.125.504 1.125 1.125m0 1.5v-1.5m0 0c0-.621.504-1.125 1.125-1.125m0 0h7.5" /></svg>
                    <span class="sm:hidden">CSV list</span><span class="hidden sm:inline">Download CSV</span>
                </button>
                <button type="button" :class="[toolButton, 'sm:ms-auto']" :disabled="!history.length" @click="undo">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" /></svg>
                    Undo
                </button>
            </div>
            <p role="status" aria-live="polite" class="mt-2 min-h-[1.25rem] text-sm font-medium text-emerald-700 dark:text-emerald-400">{{ status }}</p>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                Drag the floor to look around; pinch, or hold Ctrl and scroll, to zoom. Nothing you type here is sent to us: it stays in this browser, so you can close the tab and come back to it.
            </p>
        </section>

        <!-- The side panel -->
        <div class="space-y-5">
            <!-- What is selected, or the room -->
            <section :class="card" aria-labelledby="scm-edit-title">
                <div class="flex items-center justify-between gap-2">
                    <h2 id="scm-edit-title" class="text-lg font-bold text-gray-900 dark:text-white">{{ selected ? itemName(selected) : 'Room' }}</h2>
                    <button v-if="selected" type="button" :class="textAction" @click="selectedId = null">Done</button>
                </div>
                <div class="mt-3">
                    <label for="scm-select" :class="label">Edit</label>
                    <select id="scm-select" :class="field" :value="selectedId || ''" @change="selectedId = $event.target.value || null">
                        <option value="">The room</option>
                        <option v-for="item in state.items" :key="item.id" :value="item.id">{{ itemName(item) }}{{ isSeated(item) ? ` (${seatCount(item)} seats)` : '' }}</option>
                    </select>
                </div>

                <!-- An item -->
                <div v-if="selected" class="mt-4 space-y-4">
                    <div>
                        <label for="scm-item-name" :class="label">{{ isSeated(selected) ? 'Name or number' : 'Label' }}</label>
                        <input id="scm-item-name" v-model="selected.name" type="text" maxlength="60" dir="auto" autocomplete="off" :class="field" @focus="beginEdit" @change="endEdit">
                    </div>
                    <div v-if="selected.kind === 'round'">
                        <label for="scm-seats" :class="label">Chairs</label>
                        <input id="scm-seats" type="number" min="1" max="24" inputmode="numeric" :value="selected.seats" :class="field" @change="setNumber(selected, 'seats', $event.target.value, 1, 24)">
                    </div>
                    <div v-if="selected.kind === 'rect'" class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="scm-seats" :class="label">Chairs</label>
                            <input id="scm-seats" type="number" min="0" max="40" inputmode="numeric" :value="selected.seats" :class="field" @change="setNumber(selected, 'seats', $event.target.value, 0, 40)">
                        </div>
                        <div>
                            <label for="scm-sides" :class="label">Chairs on</label>
                            <select id="scm-sides" :class="field" :value="selected.sides" @change="setNumber(selected, 'sides', $event.target.value, 1, 2)">
                                <option :value="2">Both sides</option>
                                <option :value="1">One side</option>
                            </select>
                        </div>
                    </div>
                    <div v-if="selected.kind === 'rows'" class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="scm-rows" :class="label">Rows</label>
                            <input id="scm-rows" type="number" min="1" max="40" inputmode="numeric" :value="selected.rows" :class="field" @change="setNumber(selected, 'rows', $event.target.value, 1, 40)">
                        </div>
                        <div>
                            <label for="scm-per-row" :class="label">Chairs a row</label>
                            <input id="scm-per-row" type="number" min="1" max="60" inputmode="numeric" :value="selected.perRow" :class="field" @change="setNumber(selected, 'perRow', $event.target.value, 1, 60)">
                        </div>
                    </div>
                    <div v-if="['stage', 'dance', 'bar'].includes(selected.kind)" class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="scm-w" :class="label">Width ({{ state.unit }})</label>
                            <input id="scm-w" type="number" min="1" :step="state.unit === 'm' ? 0.1 : 0.5" inputmode="decimal" :value="inUnit(selected.w)" :class="field" @change="setLength(selected, 'w', $event.target.value, 1, 200)">
                        </div>
                        <div>
                            <label for="scm-h" :class="label">Depth ({{ state.unit }})</label>
                            <input id="scm-h" type="number" min="1" :step="state.unit === 'm' ? 0.1 : 0.5" inputmode="decimal" :value="inUnit(selected.h)" :class="field" @change="setLength(selected, 'h', $event.target.value, 1, 200)">
                        </div>
                    </div>
                    <p v-if="sizeNote(selected)" class="text-xs text-gray-500 dark:text-gray-400">{{ sizeNote(selected) }}</p>

                    <div>
                        <label for="scm-angle" :class="label">Angle (degrees)</label>
                        <div class="flex gap-2">
                            <button type="button" :class="iconButton" aria-label="Turn left 15 degrees" @click="rotate(selected, -15)">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h5M4.6 9A8 8 0 1 1 6 17.7" /></svg>
                            </button>
                            <input id="scm-angle" type="number" min="0" max="359" step="5" inputmode="numeric" :value="Math.round(selected.rot || 0)" :class="[field, 'w-24']" @change="setAngle(selected, $event.target.value)">
                            <button type="button" :class="iconButton" aria-label="Turn right 15 degrees" @click="rotate(selected, 15)">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 4v5h-5M19.4 9A8 8 0 1 0 18 17.7" /></svg>
                            </button>
                        </div>
                    </div>

                    <div v-if="isSeated(selected) && guestsAt(selected).length">
                        <p :class="label">Seated here</p>
                        <ul class="divide-y divide-gray-100 rounded-xl border border-gray-200 text-sm dark:divide-white/5 dark:border-white/10">
                            <li v-for="row in guestsAt(selected)" :key="row.guest.id" class="flex items-center justify-between gap-2 px-3 py-1.5">
                                <span class="min-w-0 truncate text-gray-800 dark:text-gray-200"><span class="me-2 inline-block w-8 text-gray-500 dark:text-gray-400">{{ row.label }}</span><bdi>{{ row.guest.name }}</bdi></span>
                                <button type="button" class="min-h-[36px] shrink-0 text-xs font-semibold text-gray-600 underline-offset-4 hover:underline dark:text-gray-300" :aria-label="`Unseat ${row.guest.name}`" @click="seatAtTable(row.guest, '')">Unseat</button>
                            </li>
                        </ul>
                    </div>

                    <div class="flex flex-wrap gap-2 border-t border-gray-200 pt-4 dark:border-white/10">
                        <button type="button" :class="toolButton" @click="duplicate(selected)">Duplicate</button>
                        <button type="button" :class="[toolButton, 'hover:!border-red-500 hover:!text-red-700 dark:hover:!text-red-400']" @click="removeItem(selected)">Delete</button>
                    </div>
                </div>

                <!-- The room -->
                <div v-else class="mt-4 space-y-4">
                    <div>
                        <label for="scm-name" :class="label">Event name <span class="font-normal text-gray-500 dark:text-gray-400">(optional)</span></label>
                        <input id="scm-name" v-model="state.name" type="text" maxlength="120" dir="auto" autocomplete="off" placeholder="Our wedding reception" :class="field" @focus="beginEdit" @change="endEdit">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="scm-room-w" :class="label">Room width ({{ state.unit }})</label>
                            <input id="scm-room-w" type="number" :min="state.unit === 'm' ? 3 : MIN_ROOM_FEET" :step="state.unit === 'm' ? 0.5 : 1" inputmode="decimal" :value="inUnit(state.room.w)" :class="field" @change="setLength(state.room, 'w', $event.target.value, MIN_ROOM_FEET, MAX_ROOM_FEET)">
                        </div>
                        <div>
                            <label for="scm-room-h" :class="label">Room length ({{ state.unit }})</label>
                            <input id="scm-room-h" type="number" :min="state.unit === 'm' ? 3 : MIN_ROOM_FEET" :step="state.unit === 'm' ? 0.5 : 1" inputmode="decimal" :value="inUnit(state.room.h)" :class="field" @change="setLength(state.room, 'h', $event.target.value, MIN_ROOM_FEET, MAX_ROOM_FEET)">
                        </div>
                    </div>
                    <fieldset>
                        <legend :class="label">Measure in</legend>
                        <div class="flex gap-4">
                            <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 text-sm text-gray-800 dark:text-gray-200">
                                <input v-model="state.unit" type="radio" name="scm-unit" value="ft" class="h-4 w-4 border-gray-300 text-[#4E81FA] focus:ring-[#4E81FA]"> Feet
                            </label>
                            <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 text-sm text-gray-800 dark:text-gray-200">
                                <input v-model="state.unit" type="radio" name="scm-unit" value="m" class="h-4 w-4 border-gray-300 text-[#4E81FA] focus:ring-[#4E81FA]"> Metres
                            </label>
                        </div>
                    </fieldset>
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        {{ formatArea(totals.sqft, state.unit) }} for {{ totals.seats }} {{ totals.seats === 1 ? 'seat' : 'seats' }}<template v-if="totals.seats">: {{ formatArea(totals.perSeat, state.unit) }} a seat</template>.
                        <span class="block text-xs text-gray-500 dark:text-gray-400">A seated dinner wants about 10 to 12 sq ft (1 m²) a guest, theater rows 6 to 8.</span>
                    </p>
                    <label class="flex min-h-[44px] cursor-pointer items-center justify-between gap-3 text-sm font-medium text-gray-800 dark:text-gray-200">
                        Names beside the chairs
                        <input v-model="state.names" type="checkbox" role="switch" class="peer sr-only">
                        <span aria-hidden="true" class="relative h-6 w-11 shrink-0 rounded-full bg-gray-300 transition-colors duration-200 after:absolute after:start-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-transform after:duration-200 peer-checked:bg-[#2f5fd0] peer-checked:after:translate-x-5 peer-focus-visible:ring-2 peer-focus-visible:ring-[#4E81FA] rtl:peer-checked:after:-translate-x-5 dark:bg-white/20"></span>
                    </label>
                    <div class="border-t border-gray-200 pt-4 dark:border-white/10">
                        <label for="scm-starter" :class="label">Start from a layout</label>
                        <div class="flex gap-2">
                            <select id="scm-starter" v-model="starter" :class="field">
                                <option v-for="s in STARTERS" :key="s.value" :value="s.value">{{ s.label }}</option>
                            </select>
                            <button type="button" :class="[toolButton, 'shrink-0']" @click="useStarter">Use</button>
                        </div>
                        <button type="button" :class="[textAction, 'mt-2']" @click="startOver">Clear everything and start over</button>
                    </div>
                </div>
            </section>

            <!-- Guests -->
            <section :class="card" aria-labelledby="scm-guests-title">
                <h2 id="scm-guests-title" class="text-lg font-bold text-gray-900 dark:text-white">Guests</h2>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                    {{ totals.guests }} {{ totals.guests === 1 ? 'guest' : 'guests' }}, {{ totals.seated }} seated, {{ totals.seats }} {{ totals.seats === 1 ? 'seat' : 'seats' }} in the room.
                </p>

                <div class="mt-3">
                    <label for="scm-paste" :class="label">Add guests</label>
                    <textarea id="scm-paste" v-model="pasteText" rows="4" dir="auto" :class="field" placeholder="Olivia Bennett&#10;James Bennett&#10;&#10;Sofia Moreno"></textarea>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">One name a line, or paste a column from a spreadsheet. A blank line between parties keeps each party at one table.</p>
                    <button type="button" :class="[toolButton, 'mt-2 w-full']" @click="addGuests">Add to the list</button>
                </div>

                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" class="inline-flex min-h-[44px] flex-1 items-center justify-center rounded-xl bg-[#2f5fd0] px-4 py-2 text-sm font-semibold text-white transition-all duration-200 hover:bg-[#2550b8] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2 dark:focus-visible:ring-offset-[#0a0a0f]" @click="seatEveryone">Seat everyone</button>
                    <button type="button" :class="toolButton" :disabled="!totals.seated" @click="unseatAll">Unseat all</button>
                </div>

                <div class="mt-4">
                    <label for="scm-search" :class="label">Find a guest</label>
                    <input id="scm-search" v-model="search" type="search" autocomplete="off" dir="auto" placeholder="Type a name" :class="field">
                    <p v-if="matches" class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ listed.total }} {{ listed.total === 1 ? 'match' : 'matches' }}<template v-if="marked.size">, ringed on the chart</template>.</p>
                </div>

                <div class="mt-3 max-h-[30rem] overflow-y-auto pe-1">
                    <template v-for="group in [{ key: 'waiting', title: 'Not seated yet', rows: listed.waiting }, { key: 'placed', title: 'Seated', rows: listed.placed }]" :key="group.key">
                        <h3 v-if="group.rows.length" class="sticky top-0 z-[1] bg-white py-1.5 text-xs font-bold uppercase tracking-wide text-gray-500 dark:bg-[#121218] dark:text-gray-400">{{ group.title }} ({{ group.rows.length }})</h3>
                        <ul v-if="group.rows.length" class="mb-3 space-y-1.5">
                            <li v-for="guest in group.rows.slice(0, LIST_CAP)" :key="guest.id"
                                :class="['flex items-center gap-1.5 rounded-xl border px-1.5 py-1', pickedId === guest.id ? 'border-emerald-400 bg-emerald-50 dark:border-emerald-500/50 dark:bg-emerald-500/10' : 'border-gray-200 dark:border-white/10']">
                                <span class="flex h-9 w-7 shrink-0 cursor-grab touch-none items-center justify-center text-gray-400 hover:text-gray-700 dark:hover:text-gray-200" aria-hidden="true" title="Drag onto a chair" @pointerdown="startGuestDrag($event, guest)">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><circle cx="9" cy="6" r="1.5" /><circle cx="15" cy="6" r="1.5" /><circle cx="9" cy="12" r="1.5" /><circle cx="15" cy="12" r="1.5" /><circle cx="9" cy="18" r="1.5" /><circle cx="15" cy="18" r="1.5" /></svg>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <button type="button" class="block max-w-full truncate rounded text-start text-sm font-semibold text-gray-900 hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-white dark:hover:text-[#7aa2ff]" :aria-pressed="pickedId === guest.id" :title="`Place ${guest.name} on a chair`" @click="pick(guest)"><bdi>{{ guest.name }}</bdi></button>
                                    <button v-if="guest.seat" type="button" class="block max-w-full truncate text-start text-xs text-gray-500 underline-offset-2 hover:underline dark:text-gray-400" :aria-label="`Show ${guest.name} on the chart: ${where(guest)}`" @click="show(guest)">{{ where(guest) }}</button>
                                </div>
                                <label :for="`scm-t-${guest.id}`" class="sr-only">Table for {{ guest.name }}</label>
                                <select :id="`scm-t-${guest.id}`" class="h-9 w-[6.5rem] shrink-0 rounded-lg border border-gray-300 bg-white !py-0 !pe-7 !ps-2 text-xs text-gray-800 focus:border-[#4E81FA] focus:outline-none focus:ring-2 focus:ring-[#4E81FA]/40 dark:border-white/15 dark:bg-[#1a1a22] dark:text-gray-200 dark:[color-scheme:dark]"
                                    :value="guest.seat ? guest.seat.split(':')[0] : ''" @change="seatAtTable(guest, $event.target.value)">
                                    <option value="">No seat</option>
                                    <option v-for="item in seatedItems" :key="item.id" :value="item.id" :disabled="!freeAt[item.id] && !(guest.seat || '').startsWith(item.id + ':')">{{ itemName(item) }}{{ freeAt[item.id] || (guest.seat || '').startsWith(item.id + ':') ? '' : ' (full)' }}</option>
                                </select>
                                <button type="button" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-red-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:hover:bg-white/10 dark:hover:text-red-400" :aria-label="`Remove ${guest.name} from the list`" @click="removeGuest(guest)">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" /></svg>
                                </button>
                            </li>
                        </ul>
                        <p v-if="group.rows.length > LIST_CAP" class="mb-3 text-xs text-gray-500 dark:text-gray-400">Showing {{ LIST_CAP }} of {{ group.rows.length }}. Search to find the others.</p>
                    </template>
                    <p v-if="!listed.total" class="py-4 text-center text-sm text-gray-500 dark:text-gray-400">{{ matches ? 'Nobody by that name.' : 'No guests yet. Paste your list above.' }}</p>
                </div>

                <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-1 border-t border-gray-200 pt-3 dark:border-white/10">
                    <label for="scm-sort" class="text-sm text-gray-600 dark:text-gray-400">Lists in order of</label>
                    <select id="scm-sort" v-model="state.sortBy" class="h-9 rounded-lg border border-gray-300 bg-white !py-0 !ps-2 !pe-8 text-sm text-gray-800 dark:border-white/15 dark:bg-[#1a1a22] dark:text-gray-200 dark:[color-scheme:dark]">
                        <option value="last">Last name</option>
                        <option value="first">First name</option>
                    </select>
                    <button type="button" :class="textAction" :disabled="!state.guests.length" @click="removeAllGuests">Remove all guests</button>
                </div>
            </section>
        </div>

        <!-- The guest being dragged -->
        <div v-if="guestDrag.active" class="pointer-events-none fixed z-[100] -translate-x-1/2 -translate-y-[140%] rounded-full bg-[#2f5fd0] px-3 py-1.5 text-sm font-semibold text-white shadow-lg" :style="{ left: `${guestDrag.x}px`, top: `${guestDrag.y}px` }" aria-hidden="true">
            <bdi>{{ guestDrag.name }}</bdi>
        </div>

        <!-- What prints, and what the PNG is drawn from -->
        <Teleport to="body">
            <div id="scm-print-root" aria-hidden="true">
                <div class="scm-p-page">
                    <h1 v-if="state.name.trim()" class="scm-p-title" dir="auto">{{ state.name.trim() }}</h1>
                    <p class="scm-p-sub">{{ summary }}</p>
                    <SeatingChartDrawing ref="printDrawing" class="scm-p-chart" :state="state" :palette="PAPER" :view-box="printViewBox" :seated="seated" :show-names="state.names" />
                </div>
                <div v-if="findList.length" class="scm-p-page scm-p-break">
                    <h2 class="scm-p-title">Find your seat</h2>
                    <ul class="scm-p-cols">
                        <li v-for="row in findList" :key="row.id" class="scm-p-row"><bdi class="scm-p-name">{{ row.guest }}</bdi><span class="scm-p-dots"></span><span class="scm-p-where">{{ row.table }}<template v-if="row.seat">, seat {{ row.seat }}</template></span></li>
                    </ul>
                </div>
                <div v-if="findList.length" class="scm-p-page scm-p-break">
                    <h2 class="scm-p-title">Guests by table</h2>
                    <div class="scm-p-cols">
                        <section v-for="t in tables.filter((t) => t.guests.length)" :key="t.id" class="scm-p-table">
                            <h3>{{ t.table }} <span>{{ t.guests.length }}/{{ t.seats }}</span></h3>
                            <ol>
                                <li v-for="g in t.guests" :key="g.seat"><span class="scm-p-seat">{{ g.seat }}</span><bdi>{{ g.guest }}</bdi></li>
                            </ol>
                        </section>
                        <section v-if="notSeated.length" class="scm-p-table">
                            <h3>Not seated yet <span>{{ notSeated.length }}</span></h3>
                            <ol>
                                <li v-for="g in notSeated" :key="g.id"><bdi>{{ g.name }}</bdi></li>
                            </ol>
                        </section>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
