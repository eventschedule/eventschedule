<script setup>
/**
 * The photo's Adjust, opened in place under the Photo row: the photo small, where a click or a drag
 * puts the point that has to stay in view (a face, the stage), the arrow keys moving it by 5%; a
 * Zoom slider; and Reset. Every design and size crops around that point (flyer.js coverCrop()).
 * While this is open, dragging the big flyer moves the photo too (FlyerStage.vue).
 */
import { computed, ref } from 'vue';

const props = defineProps({
    src: { type: String, required: true },
    state: { type: Object, required: true },
});

const pad = ref(null);
let dragging = false;

const round = (v) => Math.round(Math.min(1, Math.max(0, v)) * 100) / 100;
const where = computed(() => `${Math.round(props.state.focusX * 100)}% across, ${Math.round(props.state.focusY * 100)}% down`);

function place(event) {
    const rect = pad.value.getBoundingClientRect();
    props.state.focusX = round((event.clientX - rect.left) / rect.width);
    props.state.focusY = round((event.clientY - rect.top) / rect.height);
}

function down(event) {
    if (event.button !== undefined && event.button !== 0) {
        return;
    }
    dragging = true;
    event.currentTarget.setPointerCapture?.(event.pointerId);
    place(event);
}

function move(event) {
    if (dragging) {
        place(event);
    }
}

function up() {
    dragging = false;
}

function key(event) {
    const step = 0.05;
    const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
    const m = moves[event.key];
    if (!m) {
        return;
    }
    event.preventDefault();
    // Left and right follow the screen, which a right-to-left page does not mirror for a photo.
    props.state.focusX = round(props.state.focusX + m[0]);
    props.state.focusY = round(props.state.focusY + m[1]);
}

function reset() {
    props.state.focusX = 0.5;
    props.state.focusY = 0.5;
    props.state.zoom = 1;
}
</script>

<template>
    <div class="rounded-2xl border border-gray-200 bg-gray-50 p-3 dark:border-white/10 dark:bg-white/[0.03]">
        <p id="fm-adjust-help" class="text-xs text-gray-600 dark:text-gray-400">Click or drag on the photo, or drag the flyer itself, to choose what stays in view.</p>
        <div class="mt-2 grid grid-cols-[minmax(0,9rem)_minmax(0,1fr)] items-start gap-3">
            <button ref="pad" type="button" data-adjust-pad
                class="relative block w-full cursor-crosshair touch-none select-none overflow-hidden rounded-xl focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA]"
                :aria-label="`What stays in view: ${where}. Use the arrow keys to move it.`" aria-describedby="fm-adjust-help"
                @pointerdown="down" @pointermove="move" @pointerup="up" @pointercancel="up" @keydown="key">
                <img :src="src" alt="" draggable="false" class="pointer-events-none block w-full">
                <span class="pointer-events-none absolute h-7 w-7 -translate-x-1/2 -translate-y-1/2 rounded-full border-[3px] border-white shadow-[0_0_0_2px_rgba(0,0,0,0.55)]" :style="{ left: `${state.focusX * 100}%`, top: `${state.focusY * 100}%` }" aria-hidden="true"></span>
            </button>
            <div class="space-y-2">
                <div>
                    <label for="fm-zoom" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Zoom</label>
                    <input id="fm-zoom" v-model.number="state.zoom" type="range" min="1" max="3" step="0.05" class="w-full accent-[#2f5fd0]">
                </div>
                <button type="button" class="min-h-[44px] text-sm font-semibold text-[#2f5fd0] underline-offset-4 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-[#9bb8ff]" @click="reset">Reset</button>
            </div>
        </div>
    </div>
</template>
