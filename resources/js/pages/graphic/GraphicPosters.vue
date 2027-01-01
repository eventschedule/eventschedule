<template>
    <!-- "Choose the events": what is stored is what was taken off, or, with new events not to come by
         themselves, what is on (App\Services\Graphics\EventChoice); and which of the ticked ones found
         room is the server's answer, read off the picture it has just drawn. -->
    <div class="gfx-field gfx-posters" id="graphic-posters">
        <div class="gfx-inline">
            <span class="gfx-label" id="gfx-posters-label">{{ words.title }}</span>
            <span class="gfx-posters-count" :class="{ 'is-busy': busy }" role="status"><bdi>{{ count }}</bdi></span>
        </div>
        <p v-if="state === 'loading'" class="gfx-hint">{{ words.loading }}</p>
        <p v-else-if="state === 'failed'" class="gfx-error" role="alert">{{ words.failed }} <button type="button" class="event-link" @click="load">{{ words.again }}</button></p>
        <p v-else-if="! rows.length" class="gfx-hint">{{ words.empty }}</p>
        <template v-else>
            <label class="gfx-toggle"><input type="checkbox" role="switch" class="sr-only" :checked="! only" @change="turn(! $event.target.checked)"><i aria-hidden="true"></i><span>{{ words.add_new }}</span></label>
            <!-- The number set above is the most the image holds, whatever is ticked, so the flyers never shrink
                 unasked. Said over the list, and louder once somebody is choosing. -->
            <p v-if="over" :class="modelValue.length ? 'gfx-posters-over' : 'gfx-hint'" role="status">{{ words.over.replace(':count', over) }}</p>
            <ul class="gfx-poster-list" aria-labelledby="gfx-posters-label">
                <template v-for="row in rows" :key="row.id">
                    <li v-if="row.id === cut" class="gfx-poster-cut">{{ words.no_room.replace(':count', left.length) }}</li>
                    <li>
                        <label class="gfx-poster" :class="{ 'is-unticked': ! ticked(row), 'is-left': left.indexOf(row) !== -1 }">
                            <input type="checkbox" :checked="ticked(row)" @change="tick(row, $event.target.checked)">
                            <img :src="row.image" alt="" loading="lazy" width="40" height="48">
                            <span class="gfx-poster-text">
                                <span class="gfx-poster-name"><bdi>{{ row.name }}</bdi></span>
                                <span class="gfx-poster-when"><bdi>{{ row.when }}</bdi><template v-if="row.where"> &middot; <bdi>{{ row.where }}</bdi></template><template v-if="row.series"> &middot; {{ words.series }}</template></span>
                                <span v-if="capped.indexOf(row) !== -1" class="gfx-poster-why">{{ words.capped }}</span>
                            </span>
                        </label>
                    </li>
                </template>
            </ul>
            <div class="gfx-poster-acts">
                <button type="button" class="event-link" v-if="rows.some((row) => ! ticked(row))" @click="all(true)">{{ words.all }}</button>
                <button type="button" class="event-link" v-if="rows.some(ticked)" @click="all(false)">{{ words.clear }}</button>
            </div>
        </template>
        <p v-if="state === 'ready' && without" class="gfx-hint">{{ words.no_flyer.replace(':count', without) }}</p>
        <p class="gfx-hint">{{ only ? words.help_only : words.help }}</p>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';

const props = defineProps({
    // The ids taken off, or behind the word ONLY those that are on (v-model); and the ids on the
    // picture as it was last drawn, null before one is.
    modelValue: { type: Array, required: true },
    shown: { type: Array, default: null },
    limit: { type: Number, required: true },
    noSeries: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    words: { type: Object, required: true },
    url: { type: String, required: true },
});
const emit = defineEmits(['update:modelValue']);

/** App\Services\Graphics\GraphicSettings::ONLY */
const ONLY = 'only';

const state = ref('loading');
const without = ref(0);
const found = ref([]);
// With recurring events switched off above, they are no choice here either.
const rows = computed(() => found.value.filter((row) => ! (props.noSeries && row.series)));
const only = computed(() => props.modelValue[0] === ONLY);
const ticked = (row) => (props.modelValue.indexOf(row.id) !== -1) === only.value;
const on = (row) => props.shown !== null && props.shown.indexOf(row.id) !== -1;
// Ticked and not on the picture: because there are as many as fit, which stand under one line in the
// list, or because its venue or performer has its share.
const missed = computed(() => props.shown === null ? [] : rows.value.filter((row) => ticked(row) && ! on(row)));
const left = computed(() => props.shown !== null && props.shown.length >= props.limit ? missed.value : []);
const capped = computed(() => left.value.length ? [] : missed.value);
const cut = computed(() => left.value.length ? left.value[0].id : '');
const over = computed(() => missed.value.length);
const count = computed(() => props.shown === null ? '' : props.words.count.replace(':count', props.shown.length).replace(':limit', props.limit));

function tick(row, on) {
    list(on === only.value ? props.modelValue.concat(row.id) : props.modelValue.filter((id) => id !== row.id));
}

function all(on) {
    const here = rows.value.map((row) => row.id);
    const rest = props.modelValue.filter((id) => here.indexOf(id) === -1);
    list(on === only.value ? rest.concat(here) : rest);
}

/** The switch: the other list of the same ticks, so nothing on the picture changes with it. */
function turn(to) {
    say(found.value.filter((row) => ticked(row) === to).map((row) => row.id), to);
}

function list(ids) {
    say(ids.filter((id) => id !== ONLY), only.value);
}

/** In one order, whatever was ticked first, or taking a tick off and putting it back reads as unsaved. */
function say(ids, to) {
    emit('update:modelValue', (to ? [ONLY] : []).concat(ids.slice().sort()));
}

function load() {
    state.value = 'loading';
    fetch(props.url, { headers: { Accept: 'application/json' } })
        .then((response) => response.ok ? response.json() : Promise.reject(new Error(String(response.status))))
        .then((body) => { found.value = body.events; without.value = body.without_flyer; state.value = 'ready'; })
        .catch(() => { state.value = 'failed'; });
}

onMounted(load);
</script>
