<script setup>
/**
 * A start time or a length in one of the agenda maker's compact rows, typed the way people write
 * them (930, 9:30a, 14:30; 90, 1h30), read by entry.js. What can be read is kept as it is typed,
 * so the preview follows along; the box is tidied to the agenda's clock when it is left. What
 * cannot be read is left in the box and reported to the row (`invalid`), never stored.
 */
import { ref, watch } from 'vue';
import { readLength, readTime, shortLength, showTime } from './entry.js';

const props = defineProps({
    modelValue: { type: String, default: '' },
    kind: { type: String, default: 'time' },
    clock: { type: String, default: '12' },
    // The start of the item above, in minutes, so "3" after 10:00 AM is read as the afternoon.
    after: { type: Number, default: null },
    id: { type: String, default: '' },
    label: { type: String, default: '' },
    placeholder: { type: String, default: '' },
    describedby: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue', 'invalid', 'enter']);

const shown = (value) => (props.kind === 'time' ? showTime(value, props.clock) : shortLength(value));
const text = ref(shown(props.modelValue));
const bad = ref(false);
let focused = false;

watch(() => [props.modelValue, props.clock], () => {
    if (!focused) {
        text.value = shown(props.modelValue);
        bad.value = false;
    }
});

function read(value) {
    return props.kind === 'time'
        ? readTime(value, { clock: props.clock, after: props.after })
        : readLength(value);
}

function onInput(event) {
    text.value = event.target.value;
    const value = read(text.value);
    if (value !== null && value !== props.modelValue) {
        emit('update:modelValue', value);
    }
}

function commit() {
    const value = read(text.value);
    bad.value = value === null;
    emit('invalid', bad.value ? text.value.trim() : '');
    if (!bad.value) {
        if (value !== props.modelValue) {
            emit('update:modelValue', value);
        }
        text.value = shown(value);
    }
}

function onFocus(event) {
    focused = true;
    event.target.select();
}

function onBlur() {
    focused = false;
    commit();
}

function onEnter(event) {
    if (event.isComposing) {
        return;
    }
    commit();
    emit('enter');
}
</script>

<template>
    <input :id="id" type="text" :value="text" :placeholder="placeholder" :aria-label="label" :aria-invalid="bad ? 'true' : 'false'"
        :aria-describedby="describedby || null" autocomplete="off" spellcheck="false" dir="ltr"
        :maxlength="kind === 'time' ? 12 : 16"
         
        @input="onInput" @focus="onFocus" @blur="onBlur" @keydown.enter.prevent="onEnter">
</template>
