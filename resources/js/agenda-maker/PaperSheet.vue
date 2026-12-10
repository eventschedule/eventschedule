<script setup>
/**
 * A sheet of paper at its real width, scaled down to the room it is shown in, so the preview is
 * laid out exactly as the page prints (an A4 sheet is 794 CSS pixels wide on paper too).
 */
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    width: { type: Number, required: true },
});

const host = ref(null);
const sheet = ref(null);
const scale = ref(1);
const height = ref(0);
let observer = null;

function measure() {
    if (!host.value || !sheet.value) {
        return;
    }
    scale.value = Math.min(1, host.value.clientWidth / props.width);
    height.value = Math.ceil(sheet.value.offsetHeight * scale.value);
}

onMounted(() => {
    observer = new ResizeObserver(() => measure());
    observer.observe(host.value);
    observer.observe(sheet.value);
    measure();
});

onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
    <div ref="host" class="relative w-full overflow-hidden" :style="{ height: `${height}px` }">
        <div ref="sheet" class="absolute left-0 top-0 origin-top-left" :style="{ width: `${width}px`, transform: `scale(${scale})` }">
            <slot></slot>
        </div>
    </div>
</template>
