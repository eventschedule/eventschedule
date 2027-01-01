<template>
    <!-- "Choose the events": what is stored is what was taken off (GraphicEvents::choices()), and which
         of the ticked ones found room is the server's answer, read off the picture it has just drawn. -->
    <div class="gfx-field gfx-posters" id="graphic-posters">
        <div class="gfx-inline">
            <span class="gfx-label" id="gfx-posters-label">{{ words.title }}</span>
            <span class="gfx-posters-count" :class="{ 'is-busy': busy }" role="status"><bdi>{{ count }}</bdi></span>
        </div>
        <p v-if="state === 'loading'" class="gfx-hint">{{ words.loading }}</p>
        <p v-else-if="state === 'failed'" class="gfx-error" role="alert">{{ words.failed }} <button type="button" class="event-link" @click="load">{{ words.again }}</button></p>
        <p v-else-if="! rows.length" class="gfx-hint">{{ words.empty }}</p>
        <template v-else>
            <!-- The number set above is the most the image holds, whatever is ticked, so the flyers never shrink
                 unasked. Said over the list, and louder once somebody is choosing. -->
            <p v-if="over" :class="modelValue.length ? 'gfx-posters-over' : 'gfx-hint'" role="status">{{ words.over.replace(':count', over) }}</p>
            <ul class="gfx-poster-list" aria-labelledby="gfx-posters-label">
                <li v-for="row in rows" :key="row.id">
                    <label class="gfx-poster" :class="{ 'is-unticked': ! ticked(row) }">
                        <input type="checkbox" :checked="ticked(row)" @change="tick(row, $event.target.checked)">
                        <img :src="row.image" alt="" loading="lazy" width="40" height="48">
                        <span class="gfx-poster-text">
                            <bdi class="gfx-poster-name">{{ row.name }}</bdi>
                            <span class="gfx-poster-when"><bdi>{{ row.when }}</bdi><template v-if="row.series"> &middot; {{ words.series }}</template></span>
                            <span v-if="why(row)" class="gfx-poster-why">{{ why(row) }}</span>
                        </span>
                    </label>
                </li>
            </ul>
            <div class="gfx-poster-acts">
                <button type="button" class="event-link" v-if="rows.some((row) => ! ticked(row))" @click="all(true)">{{ words.all }}</button>
                <button type="button" class="event-link" v-if="rows.some(ticked)" @click="all(false)">{{ words.clear }}</button>
            </div>
        </template>
        <p class="gfx-hint">{{ words.help }}</p>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';

const props = defineProps({
    // The ids taken off (v-model), and the ids on the picture as it was last drawn; null before one is.
    modelValue: { type: Array, required: true },
    shown: { type: Array, default: null },
    limit: { type: Number, required: true },
    noSeries: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    words: { type: Object, required: true },
    url: { type: String, required: true },
});
const emit = defineEmits(['update:modelValue']);

const state = ref('loading');
const found = ref([]);
// With recurring events switched off above, they are no choice here either.
const rows = computed(() => found.value.filter((row) => ! (props.noSeries && row.series)));
const ticked = (row) => props.modelValue.indexOf(row.id) === -1;
const on = (row) => props.shown !== null && props.shown.indexOf(row.id) !== -1;
const over = computed(() => props.shown === null ? 0 : rows.value.filter((row) => ticked(row) && ! on(row)).length);
const count = computed(() => props.shown === null ? '' : props.words.count.replace(':count', props.shown.length).replace(':limit', props.limit));

/** Why a ticked event is not on the picture: there are as many as fit, or its venue or performer has its share. */
function why(row) {
    if (props.busy || props.shown === null || ! ticked(row) || on(row)) { return ''; }
    return props.shown.length >= props.limit ? props.words.no_room : props.words.capped;
}

function tick(row, on) {
    const off = props.modelValue.filter((id) => id !== row.id);
    say(on ? off : off.concat(row.id));
}

function all(on) {
    const here = rows.value.map((row) => row.id);
    const rest = props.modelValue.filter((id) => here.indexOf(id) === -1);
    say(on ? rest : rest.concat(here));
}

/** In one order, whatever was ticked first, or taking a tick off and putting it back reads as unsaved. */
function say(off) {
    emit('update:modelValue', off.slice().sort());
}

function load() {
    state.value = 'loading';
    fetch(props.url, { headers: { Accept: 'application/json' } })
        .then((response) => response.ok ? response.json() : Promise.reject(new Error(String(response.status))))
        .then((body) => { found.value = body.events; state.value = 'ready'; })
        .catch(() => { state.value = 'failed'; });
}

onMounted(load);
</script>
