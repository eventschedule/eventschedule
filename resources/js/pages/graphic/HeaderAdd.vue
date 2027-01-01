<template>
    <!-- The header's editor: what can be put on it. -->
    <section class="gfx-editor-card">
        <h3>{{ words.add }}</h3>
        <div class="gfx-editor-tools">
            <button type="button" class="page-tool" :disabled="full('text', limits.texts)" @click="$emit('text')">{{ words.add_text }}</button>
            <button type="button" class="page-tool" :disabled="full('picture', limits.pictures)" @click="$refs.files.click()">{{ words.add_pictures }}</button>
            <button type="button" class="page-tool" :disabled="full('strip', limits.strips)" @click="$emit('strip')">{{ words.add_strip }}</button>
            <input ref="files" type="file" class="sr-only" tabindex="-1" multiple accept="image/jpeg,image/png,image/gif,image/webp" :aria-label="words.add_pictures" @change="picked">
        </div>
        <p v-if="full('text', limits.texts)" class="gfx-hint">{{ words.full_texts.replace(':count', limits.texts) }}</p>
        <p v-if="full('picture', limits.pictures)" class="gfx-hint">{{ words.full_pictures.replace(':count', limits.pictures) }}</p>
        <p v-if="full('strip', limits.strips)" class="gfx-hint">{{ words.full_strips.replace(':count', limits.strips) }}</p>
        <p v-if="adding" class="gfx-hint" role="status">{{ words.adding.replace(':done', adding.done).replace(':count', adding.count) }}</p>

        <p v-if="state === 'failed'" class="gfx-error" role="alert">{{ words.logos_failed }} <button type="button" class="event-link" @click="$emit('again')">{{ words.again }}</button></p>
        <template v-else-if="state === 'ready'">
            <template v-if="logos.length">
                <p class="gfx-hint">{{ words.logos }}</p>
                <div class="gfx-editor-tools" v-if="left.length">
                    <button type="button" class="page-tool" :disabled="!! adding || full('picture', limits.pictures)" @click="$emit('all', left)">{{ words.add_all }}</button>
                </div>
                <ul class="gfx-logos">
                    <li v-for="logo in logos" :key="logo.id">
                        <button type="button" :class="{ 'is-waiting': waiting.indexOf(logo.id) !== -1 }" :disabled="waiting.indexOf(logo.id) !== -1 || (! on(logo) && full('picture', limits.pictures))" :title="logo.name" @click="$emit('logo', logo)">
                            <span class="gfx-logo"><img :src="logo.image" alt="" loading="lazy"><i v-if="on(logo)" role="img" :aria-label="words.logo_on"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12.5l4.5 4.5L19 7.5" /></svg></i></span>
                            <bdi>{{ logo.name }}</bdi>
                        </button>
                    </li>
                </ul>
            </template>
            <p v-if="! venues.length" class="gfx-hint">{{ words.no_logos }}</p>
            <p v-else-if="missing.length" class="gfx-hint">{{ said[0] }}<template v-for="(name, i) in missing.slice(0, 12)" :key="i"><template v-if="i">, </template><bdi>{{ name }}</bdi></template><template v-if="missing.length > 12"> +{{ missing.length - 12 }}</template>{{ said[1] }}</p>
        </template>

        <button v-if="draft.items.length || draft.picture" type="button" class="event-link gfx-clear" @click="$emit('clear')">{{ words.clear }}</button>
    </section>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    draft: { type: Object, required: true },
    words: { type: Object, required: true },
    limits: { type: Object, required: true },
    logos: { type: Array, required: true },
    // The venues that have no picture to offer, by name.
    missing: { type: Array, required: true },
    state: { type: String, required: true },
    // How many of how many are in, while some are on their way; and the logos being copied.
    adding: { type: Object, default: null },
    waiting: { type: Array, required: true },
});
const emit = defineEmits(['text', 'strip', 'files', 'logo', 'all', 'again', 'clear']);

const venues = computed(() => props.logos.filter((logo) => ! logo.own));
const left = computed(() => venues.value.filter((logo) => ! on(logo)));
const said = computed(() => props.words.missing.split(':names'));
const full = (kind, most) => props.draft.items.filter((item) => item.kind === kind).length >= most;

/** By the schedule it came from, or by name for a picture that was put there another way. */
function on(logo) {
    return props.draft.items.some((item) => item.kind === 'picture' && (item.from ? item.from === logo.id : item.name === logo.name));
}

function picked(event) {
    const files = Array.from(event.target.files);
    event.target.value = '';
    emit('files', files);
}
</script>
