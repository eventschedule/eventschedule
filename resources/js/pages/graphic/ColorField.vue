<template>
    <!-- Any color: the browser's own picker, the value to type or paste, and none where that is a choice. -->
    <div class="gfx-color">
        <span class="gfx-label" :id="id + '-label'">{{ label }}</span>
        <div class="gfx-color-row" role="group" :aria-labelledby="id + '-label'">
            <input type="color" class="gfx-color-well" :class="{ 'is-none': ! modelValue }" :value="modelValue || start" :aria-label="label" @input="say($event.target.value)">
            <input type="text" class="gfx-color-hex" dir="ltr" maxlength="7" spellcheck="false" autocapitalize="off" autocomplete="off" :placeholder="none || '#000000'"
                :value="typed === null ? modelValue : typed" :aria-label="label + ' (#rrggbb)'" @focus="typed = modelValue" @input="type($event.target.value)" @blur="typed = null">
            <button type="button" class="event-link" v-if="none && modelValue" @click="say('')">{{ none }}</button>
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue';

defineProps({
    modelValue: { type: String, required: true },
    id: { type: String, required: true },
    label: { type: String, required: true },
    // The word for no color ("None", "Automatic"); without one a color is always set.
    none: { type: String, default: '' },
    start: { type: String, default: '#ffffff' },
});
const emit = defineEmits(['update:modelValue']);

// What is being typed stays as typed: a half-written value is no color yet and is not written over.
const typed = ref(null);

const say = (value) => emit('update:modelValue', value.toLowerCase());

function type(value) {
    typed.value = value;
    const hex = value.trim().replace(/^#?/, '#');
    if (/^#[0-9a-f]{6}$/i.test(hex)) { say(hex); }
}
</script>
