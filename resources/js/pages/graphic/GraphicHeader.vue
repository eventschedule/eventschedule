<template>
    <div class="gfx-field gfx-built">
        <p v-if="state.error && ! open" class="gfx-error" role="alert">{{ state.error }}</p>
        <button type="button" class="gfx-built-preview" :aria-label="words.edit" @click="edit">
            <img v-if="state.src" :src="state.src" alt=""><span v-else class="gfx-built-wait" :style="{ aspectRatio: String(1 / modelValue.height) }"></span>
        </button>
        <button type="button" class="page-tool" @click="edit">{{ words.edit }}</button>

        <!-- The header is the server's own drawing (HeaderDrawing); what can be taken hold of lies over it. -->
        <dialog ref="dialog" class="gfx-editor" aria-labelledby="gfx-editor-title" @cancel.self.prevent="cancelled" @close="closed">
            <div v-if="open" class="gfx-editor-page">
                <!-- The header stays in sight while it is worked on: a color is chosen looking at it. -->
                <div class="gfx-editor-top">
                    <header class="gfx-editor-bar" :class="{ 'is-asking': asking }">
                        <h2 id="gfx-editor-title">{{ words.title }}</h2>
                        <div class="gfx-editor-acts" v-if="! asking">
                            <button type="button" class="page-tool gfx-slim" :disabled="! past.length" :aria-label="words.undo" @click="undo"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3" /></svg><span>{{ words.undo }}</span></button>
                            <button type="button" class="page-tool gfx-slim" :aria-label="words.leave" @click="leave"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg><span>{{ words.leave }}</span></button>
                            <button type="button" class="gfx-editor-done" @click="done">{{ words.done }}</button>
                        </div>
                        <div class="gfx-editor-acts" v-else role="alert">
                            <span>{{ words.discard_ask }}</span>
                            <button type="button" class="page-tool is-danger" @click="close">{{ words.discard }}</button>
                            <button type="button" class="page-tool" @click="asking = false">{{ words.keep }}</button>
                        </div>
                    </header>
                    <div class="gfx-stagebox">
                        <div ref="stage" class="gfx-header-stage" dir="ltr" :class="{ 'is-busy': state.busy }" :style="{ aspectRatio: String(1 / draft.height), backgroundColor: draft.color, '--gfx-tall': draft.height }" @pointerdown.self="pick(null)">
                            <img v-if="state.src" :src="state.src" alt="" draggable="false">
                            <i v-if="guide.x !== null" class="gfx-guide is-x" :style="{ left: guide.x * 100 + '%' }"></i>
                            <i v-if="guide.y !== null" class="gfx-guide is-y" :style="{ top: guide.y * 100 + '%' }"></i>
                            <button v-for="item in draft.items" :key="item.key" type="button" class="gfx-handle" :class="{ 'is-on': item.key === on, 'is-moved': carried(item), 'is-strip': item.kind === 'strip' }" :style="placeOf(item)"
                                :data-key="item.key" :aria-label="nameOf(item)" :aria-pressed="item.key === on ? 'true' : 'false'" aria-describedby="gfx-editor-keys"
                                @pointerdown="grab($event, item)" @focus="pick(item)" @keydown="key($event, item)">
                                <span v-if="item.key === on" class="gfx-grip" aria-hidden="true" :style="gripOf(item)" @pointerdown.stop="grab($event, item, true)"></span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="gfx-editor-body">
                    <p class="gfx-hint is-touch">{{ words.touch }}</p>
                    <p class="gfx-hint is-mouse">{{ words.drag }} <button type="button" class="event-link" :aria-expanded="keysOpen ? 'true' : 'false'" aria-controls="gfx-editor-keys" @click="keysOpen = ! keysOpen">{{ words.shortcuts }}</button></p>
                    <p class="gfx-hint" id="gfx-editor-keys" v-show="keysOpen">{{ words.keys }}</p>
                    <p v-if="state.error" class="gfx-error" role="alert">{{ state.error }}</p>

                    <div class="gfx-editor-cols" :class="{ 'is-picked': now }">
                        <header-add :draft="draft" :words="words" :limits="limits" :logos="logos.list" :missing="logos.missing" :state="logos.state" :adding="adding" :waiting="waiting"
                            @text="addText" @strip="addStrip" @files="upload" @logo="addLogo" @all="addAll" @again="loadLogos" @clear="clear" />
                        <header-item ref="panel" :draft="draft" :now="now" :words="words" :limits="limits" :tokens="tokens" :dates="logos.dates" :dir="dir" :accent="accent" :name-of="nameOf" :busy="!! adding"
                            @choose="choose" @ground="uploadGround" @round="cutRound" @shift="shift" @remove="remove" />
                    </div>
                </div>
            </div>
        </dialog>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import HeaderAdd from './HeaderAdd.vue';
import HeaderItem from './HeaderItem.vue';
import { addToRow, boxOf, contrast, inRow, moved, place, placeText, plain, refit, sized, snap, stripColor, underLine, spoken } from './header-design.js';

const props = defineProps({
    modelValue: { type: Object, required: true },
    // What of the page's other settings the lines of text may name (the first event's date).
    lineup: { type: Object, required: true },
    words: { type: Object, required: true },
    urls: { type: Object, required: true },
    limits: { type: Object, required: true },
    tokens: { type: Array, required: true },
    dir: { type: String, required: true },
    accent: { type: String, default: '' },
    ask: { type: Function, required: true },
});
// `editing` says whether the editor holds changes that Done has not taken yet.
const emit = defineEmits(['update:modelValue', 'editing']);

const rtl = props.dir === 'rtl';
const dialog = ref(null);
const stage = ref(null);
const panel = ref(null);
const open = ref(false);
const asking = ref(false);
const keysOpen = ref(false);
const adding = ref(null);
const waiting = ref([]);
const on = ref(null);
const logos = reactive({ state: 'loading', list: [], missing: [], dates: {} });
const past = ref([]);
const draft = ref(null);
const guide = reactive({ x: null, y: null });
const state = reactive({ src: '', busy: false, error: '' });
// Each item as the server last drew it, and what it covered there.
const drawn = ref({});
// The copies made of logos while the page is open: put on again, a logo needs no second one.
const copies = {};
let keys = 0;
let turn = 0;
let timer = null;
let kept = '';
let undoing = false;
let escaped = 0;

const now = computed(() => draft.value.items.find((item) => item.key === on.value) || null);
const box = (item) => boxOf(item, drawn.value[item.key], draft.value.height);
const same = (one, other) => JSON.stringify(plain(one)) === JSON.stringify(plain(other));
const changed = () => open.value && ! same(draft.value, props.modelValue);
const keyed = (design) => Object.assign(JSON.parse(JSON.stringify(design)), { items: design.items.map((item) => Object.assign({}, item, { key: ++keys })) });

function nameOf(item) {
    if (item.kind === 'text') { return spoken(item.text, props.tokens, logos.dates) || props.words.text; }
    return item.kind === 'strip' ? props.words.strip : (item.name || props.words.picture);
}

/** Whether an item has left the place the picture under it shows it at. */
function carried(item) {
    const was = drawn.value[item.key];
    return !! was && item.kind !== 'strip' && (was.item.x !== item.x || was.item.y !== item.y || was.item.size !== item.size);
}

/** Where a handle lies; one that has moved takes its piece of the drawing with it until the next one comes. */
function placeOf(item) {
    const was = drawn.value[item.key];
    const at = box(item);
    const style = { left: at.x * 100 + '%', top: at.y * 100 + '%', width: at.w * 100 + '%', height: at.h * 100 + '%' };
    if (carried(item) && was.box.w < 0.99) {
        style.backgroundImage = 'url(' + state.src + ')';
        style.backgroundSize = 100 / was.box.w + '% ' + 100 / was.box.h + '%';
        style.backgroundPosition = was.box.x / (1 - was.box.w) * 100 + '% ' + (Math.abs(1 - was.box.h) < 0.001 ? 0 : was.box.y / (1 - was.box.h) * 100) + '%';
    }
    return style;
}

/** The corner to take hold of: at the item's own, or brought in where that one is at the header's edge or past it. */
function gripOf(item) {
    const at = box(item);
    return {
        right: 'max(-0.625rem, ' + (at.x + at.w - 1) / at.w * 100 + '%)',
        bottom: 'max(-0.625rem, ' + (at.y + at.h - 1) / at.h * 100 + '%)',
    };
}

/** Ask the server for the header as it stands. Only the last answer counts. */
function draw(design) {
    const mine = ++turn;
    const sent = JSON.parse(JSON.stringify(design));
    const body = new URLSearchParams(props.lineup);
    body.set('header_design', JSON.stringify(plain(sent)));
    state.busy = true;
    props.ask(props.urls.draw, { method: 'POST', body }).then((result) => {
        if (mine !== turn) { return; }
        state.busy = false;
        if (! result.ok || ! result.body.image) { state.error = result.body.error || result.body.message || props.words.failed; return; }
        state.error = '';
        state.src = result.body.image;
        const next = {};
        sent.items.forEach((item, i) => { if (item.key && result.body.boxes[i]) { next[item.key] = { item, box: result.body.boxes[i], height: sent.height }; } });
        drawn.value = next;
        if (open.value) { makeRoom(sent); }
    }).catch(() => { if (mine === turn) { state.busy = false; state.error = props.words.failed; } });
}

/** Lines nobody has moved get out of the way of what they were typed into; no step of its own for Undo. */
function makeRoom(sent) {
    if (! same(sent, draft.value)) { return; }
    const went = draft.value.items.filter((item) => item.free && item.kind === 'text').map((item) => refit(draft.value, item, box, rtl));
    if (went.some(Boolean)) {
        kept = JSON.stringify(draft.value);
        emit('editing', changed());
        draw(draft.value);
    }
}

function edit() {
    draft.value = keyed(props.modelValue);
    // The name a new header begins with.
    if (draft.value.items.length === 1 && draft.value.items[0].kind === 'text') { draft.value.items[0].free = true; }
    kept = JSON.stringify(draft.value);
    past.value = [];
    drawn.value = {};
    on.value = null;
    asking.value = false;
    open.value = true;
    dialog.value.showModal();
    // A step of its own for the browser's Back, which a phone has and the page has not.
    history.pushState({ gfxHeader: true }, '');
    draw(draft.value);
    loadLogos();
}

function shut() {
    open.value = false;
    asking.value = false;
    emit('editing', false);
    dialog.value.close();
    if (history.state && history.state.gfxHeader) { history.back(); }
}

function close() {
    shut();
    draw(props.modelValue);
}

function leave() {
    if (! changed()) { close(); return; }
    asking.value = true;
}

/** Escape, or a phone's Back: asks first, and pressed again while asking goes back to the work. Only the button throws it away. */
function escape() {
    if (asking.value) { asking.value = false; } else { leave(); }
}

/** The browser's own way of closing a dialog: Escape has been heard already, as a key. */
function cancelled() {
    if (Date.now() - escaped > 100) { escape(); }
}

/** Closed over our head (a second Escape or Back may not be stopped): opened again, still asking. */
function closed() {
    if (! open.value) { return; }
    dialog.value.showModal();
    asking.value = true;
}

function wentBack() {
    if (! open.value || (history.state && history.state.gfxHeader)) { return; }
    if (changed()) {
        history.pushState({ gfxHeader: true }, '');
        asking.value = true;
        return;
    }
    close();
}

function pressed(event) {
    if (! open.value) { return; }
    if (event.key === 'Escape') {
        event.preventDefault();
        escaped = Date.now();
        escape();
    } else if ((event.ctrlKey || event.metaKey) && ! event.shiftKey && ! event.altKey && event.key.toLowerCase() === 'z' && ! event.target.matches('input[type="text"], input[type="number"]')) {
        // In a field the browser has an Undo of its own.
        event.preventDefault();
        undo();
    }
}

function done() {
    emit('update:modelValue', plain(JSON.parse(JSON.stringify(draft.value))));
    shut();
}

/** One step back for each rest in the changes, so a drag or a word typed is one. */
function settle() {
    clearTimeout(timer);
    const text = open.value ? JSON.stringify(draft.value) : kept;
    if (text === kept) { return; }
    if (! undoing) { past.value = past.value.concat(kept).slice(-60); }
    undoing = false;
    kept = text;
    emit('editing', changed());
    draw(draft.value);
}

function undo() {
    settle();
    if (! past.value.length) { return; }
    undoing = true;
    draft.value = JSON.parse(past.value.pop());
    if (! now.value) { on.value = null; }
}

function pick(item) { on.value = item ? item.key : null; }

function choose(value) {
    on.value = value === '' ? null : Number(value);
}

function focus(item) {
    on.value = item.key;
    nextTick(() => {
        const handle = stage.value && stage.value.querySelector('[data-key="' + item.key + '"]');
        if (handle) { handle.focus({ preventScroll: true }); handle.scrollIntoView({ block: 'nearest', inline: 'center' }); }
    });
}

/** Take hold of an item, or of its corner: with a finger only once it is chosen, so the header can be scrolled past. */
function grab(event, item, corner) {
    const was = on.value === item.key;
    on.value = item.key;
    if (event.button || (event.pointerType === 'touch' && ! was)) { return; }
    const target = event.currentTarget;
    const frame = stage.value.getBoundingClientRect();
    const from = { x: event.clientX, y: event.clientY, item: Object.assign({}, item) };
    const middle = { x: frame.left + item.x * frame.width, y: frame.top + item.y * frame.height };
    const reach = Math.hypot(from.x - middle.x, from.y - middle.y) || 1;
    const others = draft.value.items.filter((other) => other.key !== item.key);

    const move = (at) => {
        if (corner && item.kind === 'strip') {
            // Each way on its own: how far from the middle it was taken hold of, and is now.
            item.width = Math.min(1, Math.max(0.02, from.item.width + 2 * (at.clientX - from.x) / frame.width));
            sized(item, from.item.size + 2 * (at.clientY - from.y) / frame.height);
            return;
        }
        if (corner) {
            item.free = false;
            sized(item, from.item.size * Math.hypot(at.clientX - middle.x, at.clientY - middle.y) / reach);
            return;
        }
        item.free = false;
        const x = from.item.x + (at.clientX - from.x) / frame.width;
        const y = from.item.y + (at.clientY - from.y) / frame.height;
        // Alt lets go of the lines.
        guide.x = at.altKey ? null : snap(x, [0.5].concat(others.map((other) => other.x)), 6 / frame.width);
        guide.y = at.altKey ? null : snap(y, [0.5].concat(others.map((other) => other.y)), 6 / frame.height);
        moved(item, guide.x === null ? x : guide.x, guide.y === null ? y : guide.y);
    };
    const stop = () => {
        guide.x = guide.y = null;
        target.removeEventListener('pointermove', move);
        ['pointerup', 'pointercancel'].forEach((name) => target.removeEventListener(name, stop));
    };
    target.setPointerCapture(event.pointerId);
    target.addEventListener('pointermove', move);
    ['pointerup', 'pointercancel'].forEach((name) => target.addEventListener(name, stop));
}

/** The same without a mouse: arrows move (further with Shift), plus and minus size, Delete removes. */
function key(event, item) {
    if (event.ctrlKey || event.metaKey || event.altKey) { return; }
    const step = event.shiftKey ? 0.02 : 0.002;
    const way = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[event.key];
    if (way || '+=-'.indexOf(event.key) !== -1) { item.free = false; }
    if (way) {
        // As far down as across, on a header many times as wide as tall.
        moved(item, item.x + way[0] * step, item.y + way[1] * step / draft.value.height);
    } else if (event.key === '+' || event.key === '=') {
        sized(item, item.size + 0.01);
    } else if (event.key === '-') {
        sized(item, item.size - 0.01);
    } else if (event.key === 'Delete' || event.key === 'Backspace') {
        remove(item);
    } else {
        return;
    }
    event.preventDefault();
}

function shift(item, front) {
    const rest = draft.value.items.filter((other) => other.key !== item.key);
    draft.value.items = front ? rest.concat(item) : [item].concat(rest);
}

function remove(item) {
    draft.value.items = draft.value.items.filter((other) => other.key !== item.key);
    on.value = null;
}

/** Everything off it, and its picture; its color and height stay. */
function clear() {
    draft.value.items = [];
    draft.value.picture = null;
    on.value = null;
}

/** Put a thing into the design, last or behind all the others, and answer with the one that is watched. */
function put(item, behind) {
    item.key = ++keys;
    draft.value.items[behind ? 'unshift' : 'push'](item);
    return draft.value.items.find((other) => other.key === item.key);
}

function addText() {
    const readable = contrast('#ffffff', draft.value.color) >= 3 ? '#ffffff' : '#000000';
    const item = put({ kind: 'text', text: props.words.sample, x: 0.5, y: 0.5, size: 0.22, color: readable, mark: '', band: '', band_width: 0, style: 'poster', free: true });
    placeText(draft.value, item, box, rtl);
    on.value = item.key;
    nextTick(() => { if (panel.value) { panel.value.write(); } });
}

/** A strip goes behind the text that is there, for the text to stand on. */
function addStrip() {
    const text = draft.value.items.find((item) => item.kind === 'text');
    const color = stripColor(draft.value.color, text ? text.color : '#ffffff');
    const place = text ? underLine(draft.value, text, box) : { x: 0.5, y: 0.5, width: 0.9, size: 0.3 };
    focus(put(Object.assign({ kind: 'strip', color, round: true }, place), true));
}

/** Cut round, or whole again: the circle is as tall as the other logos' are, or as the logo is long. */
function cutRound(round) {
    const item = now.value;
    const ratio = Math.max(1, item.ratio || box(item).ratio || 1);
    const others = item.row ? inRow(draft.value.items).filter((other) => other !== item && other.round) : [];
    item.round = round;
    sized(item, others.length && round ? others[0].size : Math.min(0.94, round ? item.size * ratio : item.size / ratio));
}

function pictureOf(answer, more) {
    return Object.assign({ kind: 'picture', file: answer.file, name: answer.name, x: 0.5, y: 0.5, size: 0.5, round: false, ring: '', inside: 1, fill: answer.fill, row: false, from: '', ratio: answer.ratio }, more);
}

/** Venues' logos go into their row and look like the ones there; to begin with each is whole, in a circle of its own ground. */
function addLogos(made) {
    const row = inRow(draft.value.items);
    const like = row.length ? row[row.length - 1] : { round: true, ring: '', inside: 1 };
    const added = made.map((more) => put(Object.assign(more, { row: true, round: like.round, ring: like.ring, inside: like.inside })));
    addToRow(draft.value, added, box, rtl);
    return added;
}

function send(form) {
    state.error = '';
    return props.ask(props.urls.pictures, { method: 'POST', body: form }).then((result) => {
        if (! result.ok || ! result.body.file) { throw new Error(result.body.error || result.body.message || props.words.failed); }
        return result.body;
    }).catch((error) => { state.error = error instanceof TypeError ? props.words.failed : error.message; return null; });
}

/** The header's own copy of a logo; the same one when it was put on before. */
function copyOf(logo) {
    if (copies[logo.id]) { return Promise.resolve(copies[logo.id]); }
    const form = new FormData();
    form.append('logo', logo.id);
    waiting.value.push(logo.id);
    return send(form).then((answer) => {
        waiting.value.splice(waiting.value.indexOf(logo.id), 1);
        if (answer) { copies[logo.id] = Object.assign(answer, { name: logo.name }); }
        return answer;
    });
}

function addLogo(logo) {
    const there = draft.value.items.find((item) => item.kind === 'picture' && (item.from ? item.from === logo.id : item.name === logo.name));
    if (there) { focus(there); return; }
    copyOf(logo).then((answer) => {
        if (! answer || ! open.value) { return; }
        if (! logo.own) { focus(addLogos([pictureOf(answer, { from: logo.id })])[0]); return; }
        const own = put(pictureOf(answer, { from: logo.id }));
        place(draft.value, own, box, rtl);
        focus(own);
    });
}

/** Every venue's logo at once, a few copied at a time, and put on together, so one Undo takes them all off. */
async function addAll(venues) {
    const list = venues.slice(0, props.limits.pictures - draft.value.items.filter((item) => item.kind === 'picture').length);
    const answers = new Array(list.length).fill(null);
    let next = 0;
    adding.value = { done: 0, count: list.length };
    const copy = async () => {
        while (next < list.length && open.value) {
            const mine = next++;
            answers[mine] = await copyOf(list[mine]);
            adding.value.done++;
        }
    };
    await Promise.all([copy(), copy(), copy()]);
    adding.value = null;
    if (! open.value) { return; }
    const made = answers.map((answer, i) => answer && pictureOf(answer, { from: list[i].id })).filter(Boolean);
    if (made.length) { addLogos(made); }
    on.value = null;
}

async function upload(files) {
    const list = files.slice(0, props.limits.pictures - draft.value.items.filter((item) => item.kind === 'picture').length);
    const made = [];
    adding.value = { done: 0, count: list.length };
    for (const file of list) {
        const form = new FormData();
        form.append('picture', file);
        const answer = await send(form);
        if (! open.value) { break; }
        adding.value.done++;
        if (answer) { made.push(pictureOf(answer)); }
    }
    adding.value = null;
    if (! open.value || ! made.length) { return; }
    // Several at once are logos for the row, and so is one where a row stands.
    if (made.length > 1 || inRow(draft.value.items).length) {
        const added = addLogos(made);
        if (added.length === 1) { focus(added[0]); }
        return;
    }
    const item = put(made[0]);
    place(draft.value, item, box, rtl);
    focus(item);
}

function uploadGround(file) {
    const form = new FormData();
    form.append('picture', file);
    form.append('background', '1');
    adding.value = { done: 0, count: 1 };
    send(form).then((answer) => {
        adding.value = null;
        if (answer && open.value) { draft.value.picture = answer.file; }
    });
}

/** Asked for each time the editor opens: the dates are those of the events chosen now. */
function loadLogos() {
    if (! logos.list.length) { logos.state = 'loading'; }
    props.ask(props.urls.logos + '?' + new URLSearchParams(props.lineup)).then((result) => {
        if (! result.ok || ! result.body.logos) { throw new Error(); }
        Object.assign(logos, { state: 'ready', list: result.body.logos, missing: result.body.missing, dates: result.body.dates });
    }).catch(() => { logos.state = 'failed'; });
}

watch(draft, () => {
    clearTimeout(timer);
    timer = setTimeout(settle, 250);
}, { deep: true });
watch(() => props.modelValue, (design) => { if (! open.value) { draw(design); } });
onMounted(() => {
    draw(props.modelValue);
    window.addEventListener('popstate', wentBack);
    document.addEventListener('keydown', pressed);
});
onBeforeUnmount(() => {
    window.removeEventListener('popstate', wentBack);
    document.removeEventListener('keydown', pressed);
});
defineExpose({ edit });
</script>
