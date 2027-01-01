<template>
    <!-- The header's editor: what is selected, or the header itself. -->
    <section class="gfx-editor-card">
        <label class="gfx-field" v-if="draft.items.length"><span class="gfx-label">{{ words.selected }}</span>
            <select :value="now ? now.key : ''" @change="$emit('choose', $event.target.value)">
                <option value="">{{ words.itself }}</option>
                <option v-for="item in draft.items" :key="item.key" :value="item.key">{{ nameOf(item) }}</option>
            </select></label>
        <h3 v-else>{{ words.itself }}</h3>

        <template v-if="! now">
            <color-field id="gfx-h-color" v-model="draft.color" :label="words.color" :used="used" />
            <label class="gfx-range"><span class="gfx-label">{{ words.height }} <output>{{ percent(draft.height) }}%</output></span>
                <input type="range" min="4" max="50" step="0.5" :value="draft.height * 100" @input="draft.height = round($event.target.value / 100)"></label>
            <div>
                <span class="gfx-label">{{ words.background }}</span>
                <div class="gfx-editor-tools">
                    <button type="button" class="page-tool" :disabled="busy" @click="$refs.ground.click()">{{ draft.picture ? words.replace : words.choose }}</button>
                    <button type="button" class="event-link is-danger" v-if="draft.picture" @click="draft.picture = null">{{ words.remove }}</button>
                    <input ref="ground" type="file" class="sr-only" tabindex="-1" accept="image/jpeg,image/png,image/gif,image/webp" :aria-label="words.background" @change="picked">
                </div>
            </div>
            <p class="gfx-hint">{{ words.background_help }}</p>
        </template>

        <template v-else>
            <template v-if="now.kind === 'text'">
                <div>
                    <label class="gfx-field"><span class="gfx-label">{{ words.text }}</span>
                        <input ref="line" type="text" :dir="dir" :maxlength="limits.length" v-model="now.text"></label>
                    <!-- Pressed without taking the cursor out of the field, or a phone drops the words that were selected. -->
                    <div class="gfx-editor-tools gfx-under"><button type="button" class="page-tool" @mousedown.prevent @click="mark">{{ words.mark }}</button></div>
                    <p class="gfx-hint gfx-under">{{ words.stars }}</p>
                </div>
                <div class="gfx-tokens">
                    <button v-for="token in tokens" :key="token.token" type="button" class="gfx-token" @mousedown.prevent @click="insert(token.token)">{{ token.label }}<template v-if="token.value || dates[token.token]">: <bdi>{{ token.value || dates[token.token] }}</bdi></template></button>
                </div>
                <div class="gfx-pair">
                    <color-field id="gfx-t-color" v-model="now.color" :label="words.text_color" :used="used" />
                    <color-field id="gfx-t-mark" v-model="now.mark" :label="words.second_color" :none="words.none" :start="now.color" :used="used" />
                    <color-field id="gfx-t-band" v-model="now.band" :label="words.band" :none="words.none" :start="draft.color" :used="used" />
                </div>
                <p v-if="faint" class="gfx-warn" role="status">{{ words.faint }}</p>
                <label class="gfx-range" v-if="now.band"><span class="gfx-label">{{ words.band_width }}</span>
                    <input type="range" min="0" max="100" step="0.5" :value="now.band_width * 100" @input="now.band_width = round($event.target.value / 100)"></label>
                <choice :label="words.lettering" name="gfx_h_style" v-model="now.style" :options="{ plain: words.plain, poster: words.poster }" />
            </template>

            <template v-else-if="now.kind === 'strip'">
                <color-field id="gfx-s-color" v-model="now.color" :label="words.strip" :used="used" />
                <p v-if="faint" class="gfx-warn" role="status">{{ words.faint }}</p>
                <label class="gfx-range"><span class="gfx-label">{{ words.strip_width }} <output>{{ percent(now.width) }}%</output></span>
                    <input type="range" min="2" max="100" step="0.5" :value="now.width * 100" @input="now.width = round($event.target.value / 100)"></label>
                <label class="gfx-range"><span class="gfx-label">{{ words.strip_height }} <output>{{ percent(now.size) }}%</output></span>
                    <input type="range" min="2" max="100" step="0.5" :value="now.size * 100" @input="sized(now, $event.target.value / 100)"></label>
                <choice :label="words.ends" name="gfx_h_ends" :model-value="now.round ? 'round' : 'square'" @update:model-value="now.round = $event === 'round'" :options="{ round: words.ends_round, square: words.ends_square }" />
            </template>

            <template v-else>
                <label class="gfx-toggle"><input type="checkbox" role="switch" class="sr-only" :checked="now.round" @change="$emit('round', $event.target.checked)"><i aria-hidden="true"></i><span>{{ words.round }}</span></label>
                <template v-if="now.round">
                    <label class="gfx-range"><span class="gfx-label">{{ words.inside }}</span>
                        <input type="range" min="50" max="300" step="1" :value="now.inside * 100" @input="now.inside = round($event.target.value / 100)"></label>
                    <div class="gfx-pair">
                        <color-field id="gfx-p-fill" v-model="now.fill" :label="words.fill" :used="used" />
                        <color-field id="gfx-p-ring" v-model="now.ring" :label="words.ring" :none="words.none" :used="used" />
                    </div>
                </template>
                <div class="gfx-editor-tools" v-if="alike.length">
                    <button type="button" class="page-tool" @click="sameForAll">{{ words.same_all }}</button>
                </div>
            </template>

            <details class="gfx-exact">
                <summary>{{ words.exact }}</summary>
                <div class="gfx-numbers">
                    <label><span class="gfx-label">{{ words.across }}</span><input type="number" min="0" dir="ltr" max="100" step="0.1" :value="percent(now.x)" @change="by(now, $event.target.value / 100, now.y)"></label>
                    <label><span class="gfx-label">{{ words.down }}</span><input type="number" min="0" dir="ltr" max="100" step="0.1" :value="percent(now.y)" @change="by(now, now.x, $event.target.value / 100)"></label>
                    <label><span class="gfx-label">{{ words.size }}</span><input type="number" min="2" dir="ltr" max="150" step="0.1" :value="percent(now.size)" @change="sized(now, $event.target.value / 100)"></label>
                </div>
            </details>
            <div class="gfx-editor-tools">
                <button type="button" class="page-tool" @click="by(now, 0.5, now.y)">{{ words.center_across }}</button>
                <button type="button" class="page-tool" @click="by(now, now.x, 0.5)">{{ words.center_down }}</button>
                <button type="button" class="page-tool" v-if="row.length > 2" @click="spaceOut(row)">{{ words.space_out }}</button>
                <button type="button" class="page-tool" @click="$emit('shift', now, true)">{{ words.front }}</button>
                <button type="button" class="page-tool" @click="$emit('shift', now, false)">{{ words.back }}</button>
                <button type="button" class="event-link is-danger" @click="$emit('remove', now)">{{ words.remove }}</button>
            </div>
        </template>
    </section>
</template>

<script setup>
import { computed, h, nextTick, ref } from 'vue';
import ColorField from './ColorField.vue';
import { groundOf, isFaint, marked, moved, round, rowOf, secondColor, sized, spaceOut, stripUnder } from './header-design.js';

const props = defineProps({
    // The design being edited, which this changes in place; undo and the drawing watch it.
    draft: { type: Object, required: true },
    now: { type: Object, default: null },
    words: { type: Object, required: true },
    limits: { type: Object, required: true },
    tokens: { type: Array, required: true },
    // What the variables that hang on the events write now.
    dates: { type: Object, required: true },
    dir: { type: String, required: true },
    accent: { type: String, default: '' },
    nameOf: { type: Function, required: true },
    busy: { type: Boolean, default: false },
});
const emit = defineEmits(['choose', 'ground', 'round', 'shift', 'remove']);

/** One of two, as pills. */
const Choice = (own, { emit: say }) => h('div', { class: 'gfx-field', role: 'radiogroup', 'aria-label': own.label }, [
    h('span', { class: 'gfx-label', 'aria-hidden': 'true' }, own.label),
    h('div', { class: 'gfx-opts' }, Object.entries(own.options).map(([value, label]) => h('label', { class: 'gfx-opt', key: value }, [
        h('input', { type: 'radio', class: 'sr-only', name: own.name, value, checked: value === own.modelValue, onChange: () => say('update:modelValue', value) }),
        h('span', label),
    ]))),
]);
Choice.props = ['label', 'name', 'options', 'modelValue'];
Choice.emits = ['update:modelValue'];

/** Put somewhere by hand: it stays there from now on (refit()). */
function by(item, x, y) {
    moved(item, x, y);
    item.free = false;
}

const line = ref(null);
const percent = (share) => Math.round(share * 1000) / 10;
const row = computed(() => props.now && props.now.kind === 'picture' ? rowOf(props.now, props.draft.items) : []);
/** The other logos of its sort: the venues' together, and the schedule's own among the rest, or one press would bring it down to their size. */
const alike = computed(() => props.draft.items.filter((item) => item.kind === 'picture' && item !== props.now && !! item.row === !! props.now.row));
const used = computed(() => [props.draft.color].concat(...props.draft.items.map((item) => [item.color, item.mark, item.band, item.ring, item.kind === 'picture' && item.round ? item.fill : '']), props.accent));
// A strip answers for the lines that stand on it.
const faint = computed(() => props.now.kind === 'strip'
    ? props.draft.items.some((item) => item.kind === 'text' && ! item.band && stripUnder(item, props.draft) === props.now && isFaint(item, props.draft))
    : isFaint(props.now, props.draft));

function sameForAll() {
    alike.value.forEach((item) => { ['round', 'ring', 'inside', 'size'].forEach((key) => { item[key] = props.now[key]; }); });
}

function mark() {
    const el = line.value;
    const [from, to] = [el.selectionStart, el.selectionEnd];
    const text = marked(props.now.text, from, to);
    if (text.length > props.limits.length) { return; }
    const grown = text.length - props.now.text.length;
    props.now.text = text;
    if (! props.now.mark) { props.now.mark = secondColor(groundOf(props.now, props.draft) || props.draft.color, props.now.color); }
    nextTick(() => { el.focus(); el.setSelectionRange(Math.max(0, to + grown), Math.max(0, to + grown)); });
}

function insert(token) {
    const el = line.value;
    const text = props.now.text;
    if (text.length + token.length > props.limits.length) { return; }
    const at = [el.selectionStart, el.selectionEnd];
    props.now.text = text.slice(0, at[0]) + token + text.slice(at[1]);
    nextTick(() => { el.focus(); el.setSelectionRange(at[0] + token.length, at[0] + token.length); });
}

function picked(event) {
    const file = event.target.files[0];
    event.target.value = '';
    if (file) { emit('ground', file); }
}

/** A new line's sample words, ready to be typed over. */
function write() {
    nextTick(() => { if (line.value) { line.value.focus({ preventScroll: true }); line.value.select(); } });
}
defineExpose({ write });
</script>
