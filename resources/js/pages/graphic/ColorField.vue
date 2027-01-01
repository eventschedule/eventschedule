<template>
    <!-- Any color: the browser's own picker, the value to type or paste, the colors already in use, and none where that is a choice. -->
    <div class="gfx-color">
        <span class="gfx-label" :id="id + '-label'">{{ label }}</span>
        <div class="gfx-color-row" role="group" :aria-labelledby="id + '-label'">
            <input type="color" class="gfx-color-well" :class="{ 'is-none': ! modelValue && ! auto }" :value="modelValue || start" :aria-label="label" @input="say($event.target.value)">
            <input type="text" class="gfx-color-hex" dir="ltr" maxlength="7" spellcheck="false" autocapitalize="off" autocomplete="off" :placeholder="auto || none || '#000000'"
                :value="typed === null ? modelValue : typed" :aria-label="label + ' (#rrggbb)'" @focus="typed = modelValue" @input="type($event.target.value)" @blur="typed = null">
            <button type="button" class="event-link" v-if="(auto || none) && modelValue" @click="say('')">{{ auto || none }}</button>
        </div>
        <div v-if="offered.length" class="gfx-swatches" role="group" :aria-label="label">
            <button v-for="color in offered" :key="color" type="button" class="gfx-swatch" :aria-label="color" :title="color" :aria-pressed="color === modelValue ? 'true' : 'false'" @click="say(color)"><i :style="{ backgroundColor: color }"></i></button>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    modelValue: { type: String, required: true },
    id: { type: String, required: true },
    label: { type: String, required: true },
    // The word for no color; without this one and the next a color is always set.
    none: { type: String, default: '' },
    // The word for a color that is chosen for you: `start` is the one it comes to now, and is shown.
    auto: { type: String, default: '' },
    start: { type: String, default: '#ffffff' },
    used: { type: Array, default: () => [] },
});
const emit = defineEmits(['update:modelValue']);

// What is being typed stays as typed: a half-written value is no color yet and is not written over.
const typed = ref(null);
// Each once, and one of two that look the same.
const apart = (a, b) => Math.max(...[1, 3, 5].map((at) => Math.abs(parseInt(a.slice(at, at + 2), 16) - parseInt(b.slice(at, at + 2), 16))));
const offered = computed(() => props.used.filter(Boolean).reduce((kept, color) => kept.some((other) => apart(other, color) < 20) ? kept : kept.concat(color), []).slice(0, 8));

const say = (value) => emit('update:modelValue', value.toLowerCase());

function type(value) {
    typed.value = value;
    const hex = value.trim().replace(/^#?/, '#');
    if (/^#[0-9a-f]{6}$/i.test(hex)) { say(hex); }
}
</script>
