<template>
    <div class="gfx-field gfx-built">
        <p v-if="state.error && ! open" class="gfx-error" role="alert">{{ state.error }}</p>
        <button type="button" class="gfx-built-preview" :aria-label="words.edit" @click="edit">
            <img v-if="state.src" :src="state.src" alt=""><span v-else class="gfx-built-wait" :style="{ aspectRatio: String(1 / modelValue.height) }"></span>
        </button>
        <button type="button" class="page-tool" @click="edit">{{ words.edit }}</button>

        <!-- The header is the server's own drawing (HeaderDrawing); what can be taken hold of lies over it. -->
        <dialog ref="dialog" class="gfx-editor" aria-labelledby="gfx-editor-title" @cancel.self.prevent="leave">
            <div v-if="open" class="gfx-editor-page">
                <header class="gfx-editor-bar">
                    <h2 id="gfx-editor-title">{{ words.title }}</h2>
                    <div class="gfx-editor-acts" v-if="! asking">
                        <button type="button" class="page-tool" :disabled="! past.length" @click="undo">{{ words.undo }}</button>
                        <button type="button" class="page-tool" @click="leave">{{ words.cancel }}</button>
                        <button type="button" class="gfx-editor-done" @click="done">{{ words.done }}</button>
                    </div>
                    <div class="gfx-editor-acts" v-else role="alert">
                        <span>{{ words.discard_ask }}</span>
                        <button type="button" class="page-tool" @click="asking = false">{{ words.keep }}</button>
                        <button type="button" class="page-tool is-danger" @click="close">{{ words.discard }}</button>
                    </div>
                </header>

                <div class="gfx-editor-body">
                    <div class="gfx-stagebox">
                        <div ref="stage" class="gfx-header-stage" dir="ltr" :class="{ 'is-busy': state.busy }" :style="{ aspectRatio: String(1 / draft.height), backgroundColor: draft.color }" @pointerdown.self="pick(null)">
                            <img v-if="state.src" :src="state.src" alt="" draggable="false">
                            <i v-if="guide.x !== null" class="gfx-guide is-x" :style="{ left: guide.x * 100 + '%' }"></i>
                            <i v-if="guide.y !== null" class="gfx-guide is-y" :style="{ top: guide.y * 100 + '%' }"></i>
                            <button v-for="item in draft.items" :key="item.key" type="button" class="gfx-handle" :class="{ 'is-on': item.key === on, 'is-moved': carried(item) }" :style="place(item)"
                                :data-key="item.key" :aria-label="nameOf(item)" :aria-pressed="item.key === on ? 'true' : 'false'" aria-describedby="gfx-editor-keys"
                                @pointerdown="grab($event, item)" @focus="pick(item)" @keydown="key($event, item)">
                                <span v-if="item.key === on" class="gfx-grip" aria-hidden="true" @pointerdown.stop="grab($event, item, true)"></span>
                            </button>
                        </div>
                    </div>
                    <p class="gfx-hint" id="gfx-editor-keys">{{ words.keys }}</p>
                    <p v-if="state.error" class="gfx-error" role="alert">{{ state.error }}</p>

                    <div class="gfx-editor-cols">
                        <section class="gfx-editor-card">
                            <h3>{{ words.add }}</h3>
                            <div class="gfx-editor-tools">
                                <button type="button" class="page-tool" :disabled="texts.length >= limits.texts" @click="addText">{{ words.add_text }}</button>
                                <button type="button" class="page-tool" :disabled="adding || pictures.length >= limits.pictures" @click="$refs.files.click()">{{ adding ? words.uploading : words.add_pictures }}</button>
                                <input ref="files" type="file" class="sr-only" tabindex="-1" multiple accept="image/jpeg,image/png,image/gif,image/webp" :aria-label="words.add_pictures" @change="upload($event, false)">
                            </div>
                            <template v-if="logos.length">
                                <p class="gfx-hint">{{ words.logos }}</p>
                                <ul class="gfx-logos">
                                    <li v-for="logo in logos" :key="logo.id">
                                        <button type="button" :disabled="adding || pictures.length >= limits.pictures" :title="logo.name" @click="addLogo(logo)">
                                            <img :src="logo.image" alt="" loading="lazy"><bdi>{{ logo.name }}</bdi>
                                        </button>
                                    </li>
                                </ul>
                            </template>

                            <h3>{{ words.header }}</h3>
                            <color-field id="gfx-h-color" v-model="draft.color" :label="words.color" />
                            <label class="gfx-range"><span class="gfx-label">{{ words.height }}</span>
                                <input type="range" min="4" max="50" step="0.5" :value="draft.height * 100" @input="draft.height = round($event.target.value / 100)"></label>
                            <span class="gfx-label">{{ words.background }}</span>
                            <div class="gfx-editor-tools">
                                <button type="button" class="page-tool" :disabled="adding" @click="$refs.ground.click()">{{ draft.picture ? words.replace : words.choose }}</button>
                                <button type="button" class="event-link is-danger" v-if="draft.picture" @click="draft.picture = null">{{ words.remove }}</button>
                                <input ref="ground" type="file" class="sr-only" tabindex="-1" accept="image/jpeg,image/png,image/gif,image/webp" :aria-label="words.background" @change="upload($event, true)">
                            </div>
                            <p class="gfx-hint">{{ words.background_help }}</p>
                        </section>

                        <section class="gfx-editor-card" aria-live="off">
                            <label class="gfx-field" v-if="draft.items.length"><span class="gfx-label">{{ words.selected }}</span>
                                <select :value="on === null ? '' : on" @change="choose($event.target.value)">
                                    <option value="">{{ words.nothing }}</option>
                                    <option v-for="item in draft.items" :key="item.key" :value="item.key">{{ nameOf(item) }}</option>
                                </select></label>
                            <p v-if="! now" class="gfx-hint">{{ draft.items.length ? words.pick : words.empty }}</p>
                            <template v-else>
                                <template v-if="now.kind === 'text'">
                                    <label class="gfx-field"><span class="gfx-label">{{ words.text }}</span>
                                        <input ref="line" type="text" :dir="dir" :maxlength="limits.length" v-model="now.text"></label>
                                    <div class="gfx-tokens">
                                        <button v-for="token in tokens" :key="token" type="button" class="gfx-token" dir="ltr" :aria-label="words.insert.replace(':token', token)" @click="insert(token)">{{ token }}</button>
                                    </div>
                                    <p class="gfx-hint">{{ words.stars }}</p>
                                    <div class="gfx-pair">
                                        <color-field id="gfx-t-color" v-model="now.color" :label="words.text_color" />
                                        <color-field id="gfx-t-mark" v-model="now.mark" :label="words.second_color" :none="words.none" :start="now.color" />
                                        <color-field id="gfx-t-band" v-model="now.band" :label="words.band" :none="words.none" :start="draft.color" />
                                    </div>
                                    <p v-if="faint" class="gfx-warn" role="status">{{ words.faint }}</p>
                                    <label class="gfx-range" v-if="now.band"><span class="gfx-label">{{ words.band_width }}</span>
                                        <input type="range" min="0" max="100" step="0.5" :value="now.band_width * 100" @input="now.band_width = round($event.target.value / 100)"></label>
                                    <div class="gfx-field">
                                        <span class="gfx-label" id="gfx-t-style">{{ words.lettering }}</span>
                                        <div class="gfx-opts" role="radiogroup" aria-labelledby="gfx-t-style">
                                            <label class="gfx-opt" v-for="(label, style) in { poster: words.poster, plain: words.plain }" :key="style"><input type="radio" class="sr-only" name="gfx_h_style" :value="style" v-model="now.style"><span>{{ label }}</span></label>
                                        </div>
                                    </div>
                                </template>
                                <template v-else>
                                    <label class="gfx-check"><input type="checkbox" v-model="now.round"><span>{{ words.round }}</span></label>
                                    <color-field v-if="now.round" id="gfx-p-ring" v-model="now.ring" :label="words.ring" :none="words.none" />
                                </template>

                                <div class="gfx-numbers">
                                    <label><span class="gfx-label">{{ words.across }}</span><input type="number" min="0" dir="ltr" max="100" step="0.1" :value="percent(now.x)" @change="moved(now, $event.target.value / 100, now.y)"></label>
                                    <label><span class="gfx-label">{{ words.down }}</span><input type="number" min="0" dir="ltr" max="100" step="0.1" :value="percent(now.y)" @change="moved(now, now.x, $event.target.value / 100)"></label>
                                    <label><span class="gfx-label">{{ words.size }}</span><input type="number" min="4" dir="ltr" max="150" step="0.1" :value="percent(now.size)" @change="sized(now, $event.target.value / 100)"></label>
                                </div>
                                <div class="gfx-editor-tools">
                                    <button type="button" class="page-tool" @click="now.x = 0.5">{{ words.center_across }}</button>
                                    <button type="button" class="page-tool" @click="now.y = 0.5">{{ words.center_down }}</button>
                                    <button type="button" class="page-tool" v-if="row.length > 2" @click="spaceOut(row)">{{ words.space_out }}</button>
                                    <button type="button" class="page-tool" @click="shift(now, true)">{{ words.front }}</button>
                                    <button type="button" class="page-tool" @click="shift(now, false)">{{ words.back }}</button>
                                    <button type="button" class="event-link is-danger" @click="remove(now)">{{ words.remove }}</button>
                                </div>
                            </template>
                        </section>
                    </div>
                </div>
            </div>
        </dialog>
    </div>
</template>

<script setup>
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import ColorField from './ColorField.vue';
import { boxOf, contrast, moved, placed, plain, round, rowOf, sized, snap, spaceOut } from './header-design.js';

const props = defineProps({
    modelValue: { type: Object, required: true },
    // What of the page's other settings the lines of text may name (the first event's date).
    lineup: { type: Object, required: true },
    words: { type: Object, required: true },
    urls: { type: Object, required: true },
    limits: { type: Object, required: true },
    tokens: { type: Array, required: true },
    dir: { type: String, required: true },
    ask: { type: Function, required: true },
});
const emit = defineEmits(['update:modelValue']);

const dialog = ref(null);
const stage = ref(null);
const line = ref(null);
const open = ref(false);
const asking = ref(false);
const adding = ref(false);
const on = ref(null);
const logos = ref([]);
const past = ref([]);
const draft = ref(null);
const guide = reactive({ x: null, y: null });
const state = reactive({ src: '', busy: false, error: '' });
// Each item as the server last drew it, and what it covered there.
const drawn = ref({});
let keys = 0;
let turn = 0;
let timer = null;
let asked = false;
let kept = '';
let undoing = false;

const now = computed(() => draft.value.items.find((item) => item.key === on.value) || null);
const row = computed(() => now.value && now.value.kind === 'picture' ? rowOf(now.value, draft.value.items) : []);
const texts = computed(() => draft.value.items.filter((item) => item.kind === 'text'));
const pictures = computed(() => draft.value.items.filter((item) => item.kind === 'picture'));
// On a band, or on a plain header, a line can be told to be hard to read; over a picture it cannot.
const faint = computed(() => {
    const ground = now.value.band || (draft.value.picture ? '' : draft.value.color);
    return !! ground && [now.value.color, now.value.mark].some((ink) => ink && contrast(ink, ground) < 3);
});

const percent = (share) => Math.round(share * 1000) / 10;
const nameOf = (item) => item.kind === 'text' ? (item.text.replace(/\*/g, '') || props.words.text) : (item.name || props.words.picture);
const keyed = (design) => Object.assign(JSON.parse(JSON.stringify(design)), { items: design.items.map((item) => Object.assign({}, item, { key: ++keys })) });

/** Whether an item has left the place the picture under it shows it at. */
function carried(item) {
    const was = drawn.value[item.key];
    return !! was && (was.item.x !== item.x || was.item.y !== item.y || was.item.size !== item.size);
}

/** Where a handle lies; one that has moved takes its piece of the drawing with it until the next one comes. */
function place(item) {
    const was = drawn.value[item.key];
    const box = boxOf(item, was, draft.value.height);
    const style = { left: box.x * 100 + '%', top: box.y * 100 + '%', width: box.w * 100 + '%', height: box.h * 100 + '%' };
    if (carried(item) && was.box.w < 0.99) {
        style.backgroundImage = 'url(' + state.src + ')';
        style.backgroundSize = 100 / was.box.w + '% ' + 100 / was.box.h + '%';
        style.backgroundPosition = was.box.x / (1 - was.box.w) * 100 + '% ' + (Math.abs(1 - was.box.h) < 0.001 ? 0 : was.box.y / (1 - was.box.h) * 100) + '%';
    }
    return style;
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
        sent.items.forEach((item, i) => { if (item.key && result.body.boxes[i]) { next[item.key] = { item, box: result.body.boxes[i] }; } });
        drawn.value = next;
    }).catch(() => { if (mine === turn) { state.busy = false; state.error = props.words.failed; } });
}

function edit() {
    draft.value = keyed(props.modelValue);
    kept = JSON.stringify(draft.value);
    past.value = [];
    drawn.value = {};
    on.value = null;
    asking.value = false;
    open.value = true;
    dialog.value.showModal();
    draw(draft.value);
    if (asked) { return; }
    asked = true;
    props.ask(props.urls.logos).then((result) => { logos.value = result.body.logos || []; }).catch(() => { asked = false; });
}

function close() {
    open.value = false;
    dialog.value.close();
    draw(props.modelValue);
}

function leave() {
    if (asking.value || JSON.stringify(plain(draft.value)) === JSON.stringify(plain(props.modelValue))) { close(); return; }
    asking.value = true;
}

function done() {
    emit('update:modelValue', plain(JSON.parse(JSON.stringify(draft.value))));
    open.value = false;
    dialog.value.close();
}

function undo() {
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
        if (corner) {
            sized(item, from.item.size * Math.hypot(at.clientX - middle.x, at.clientY - middle.y) / reach);
            return;
        }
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

function addText() {
    draft.value.items.push({ kind: 'text', key: ++keys, text: props.words.sample, x: 0.5, y: 0.5, size: 0.22, color: contrast('#ffffff', draft.value.color) >= 3 ? '#ffffff' : '#000000', mark: '', band: '', band_width: 0, style: 'poster' });
    on.value = keys;
    nextTick(() => { if (line.value) { line.value.focus(); line.value.select(); } });
}

function addPicture(answer, name) {
    const item = placed({ kind: 'picture', key: ++keys, file: answer.file, name: name || answer.name }, draft.value.items, draft.value.height, props.dir === 'rtl');
    draft.value.items.push(item);
    return draft.value.items[draft.value.items.length - 1];
}

function send(form) {
    adding.value = true;
    state.error = '';
    return props.ask(props.urls.pictures, { method: 'POST', body: form }).then((result) => {
        if (! result.ok || ! result.body.file) { throw new Error(result.body.error || result.body.message || props.words.failed); }
        return result.body;
    }).catch((error) => { state.error = error instanceof TypeError ? props.words.failed : error.message; return null; }).finally(() => { adding.value = false; });
}

function addLogo(logo) {
    const form = new FormData();
    form.append('logo', logo.id);
    send(form).then((answer) => { if (answer && open.value) { focus(addPicture(answer, logo.name)); } });
}

async function upload(event, ground) {
    const files = Array.from(event.target.files);
    event.target.value = '';
    for (const file of files.slice(0, ground ? 1 : props.limits.pictures - pictures.value.length)) {
        const form = new FormData();
        form.append('picture', file);
        if (ground) { form.append('background', '1'); }
        const answer = await send(form);
        if (! answer || ! open.value) { return; }
        if (ground) { draft.value.picture = answer.file; } else { focus(addPicture(answer)); }
    }
}

function insert(token) {
    const el = line.value;
    const text = now.value.text;
    const at = el ? [el.selectionStart, el.selectionEnd] : [text.length, text.length];
    now.value.text = text.slice(0, at[0]) + token + text.slice(at[1]);
    nextTick(() => { if (el) { el.focus(); el.setSelectionRange(at[0] + token.length, at[0] + token.length); } });
}

// One step back for each rest in the changes, so a drag or a word typed is one.
watch(draft, () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        const text = JSON.stringify(draft.value);
        if (! open.value || text === kept) { return; }
        if (! undoing) { past.value = past.value.concat(kept).slice(-60); }
        undoing = false;
        kept = text;
        draw(draft.value);
    }, 250);
}, { deep: true });
watch(() => props.modelValue, (design) => { if (! open.value) { draw(design); } });
onMounted(() => draw(props.modelValue));
</script>
