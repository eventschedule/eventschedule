<script setup>
/**
 * The flyer, whole, in whatever box it is given: fitted to both the width and the height of its
 * parent (scale = the smaller of the two ratios), centred, never cropped and never scrolled. The
 * sticky stage beside the panel, the phone's pinned preview and its full-screen view are each one
 * of these.
 *
 * The drawing is ./render.js at the size the flyer takes on screen, times the screen's pixel ratio.
 * When the shape changes (Post to Story, say), the frame eases to the new shape over 200ms and the
 * canvas, drawn at its final size, fades in over 120ms; with reduced motion it simply changes.
 *
 * With `pan` on (while the photo's Adjust is open), dragging the flyer moves the photo: the drag is
 * reported as a share of the flyer's width and height, and the maker turns it into a new focal
 * point (it knows the photo and the crop).
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { SIZES, renderFlyer } from './render.js';

const props = defineProps({
    state: { type: Object, required: true },
    assets: { type: Object, default: () => ({}) },
    pageLang: { type: String, default: 'en' },
    // Bumped by the maker when fonts arrive, so the drawing is made again with them.
    tick: { type: Number, default: 0 },
    label: { type: String, default: '' },
    pan: { type: Boolean, default: false },
    // Room kept free around the flyer, in pixels.
    gap: { type: Number, default: 12 },
});

const emit = defineEmits(['pan', 'pan-end']);

const box = ref(null);
const canvas = ref(null);
const frame = ref({ w: 0, h: 0 });
const animate = ref(false);
const hidden = ref(false);
const dragging = ref(false);
const reduce = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
let observer = null;
let raf = 0;
let lastRatio = 0;
let animTimer = null;
let drawTimer = null;
let drawn = false;
let drag = null;

const size = computed(() => SIZES[props.state.size] || SIZES.square);

function fit() {
    const el = box.value;
    if (!el) {
        return;
    }
    const w = Math.max(0, el.clientWidth - props.gap * 2);
    const h = Math.max(0, el.clientHeight - props.gap * 2);
    const S = size.value;
    const k = Math.min(w / S.w, h / S.h);
    const next = { w: Math.max(1, Math.floor(S.w * k)), h: Math.max(1, Math.floor(S.h * k)) };
    const ratio = S.w / S.h;
    const reshaped = lastRatio && Math.abs(ratio - lastRatio) > 0.001;
    lastRatio = ratio;
    if (reshaped && !reduce) {
        animate.value = true;
        hidden.value = true;
        clearTimeout(animTimer);
        animTimer = setTimeout(() => {
            animate.value = false;
            hidden.value = false;
        }, 200);
    }
    if (next.w !== frame.value.w || next.h !== frame.value.h) {
        frame.value = next;
    }
}

function draw() {
    const c = canvas.value;
    const { w, h } = frame.value;
    if (!c || !w || !h) {
        return;
    }
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    const S = size.value;
    clearTimeout(drawTimer);
    drawn = true;
    c.width = Math.round(w * dpr);
    c.height = Math.round(h * dpr);
    renderFlyer(c.getContext('2d'), {
        state: props.state, size: props.state.size, design: props.state.design, scale: c.width / S.w, assets: props.assets, pageLang: props.pageLang,
    });
}

function schedule() {
    window.cancelAnimationFrame(raf);
    raf = window.requestAnimationFrame(() => {
        fit();
        draw();
    });
}

/**
 * The box changed size (the window, or the stage growing as the page scrolls): the frame follows at
 * once, the canvas stretching with it for a moment, and the drawing is made again once the size
 * settles, so a scroll does not redraw the flyer on every frame.
 */
function resized() {
    window.cancelAnimationFrame(raf);
    raf = window.requestAnimationFrame(() => {
        const before = frame.value;
        fit();
        if (!drawn) {
            draw();
        } else if (frame.value !== before) {
            clearTimeout(drawTimer);
            drawTimer = setTimeout(draw, 90);
        }
    });
}

watch(() => [props.state, props.assets, props.tick], schedule, { deep: true });

/* Dragging to move the photo -------------------------------------- */

function down(event) {
    if (!props.pan || (event.button !== undefined && event.button !== 0)) {
        return;
    }
    event.preventDefault();
    drag = { id: event.pointerId, x: event.clientX, y: event.clientY };
    dragging.value = true;
    event.currentTarget.setPointerCapture?.(event.pointerId);
}

function move(event) {
    if (!drag || event.pointerId !== drag.id) {
        return;
    }
    const { w, h } = frame.value;
    const dx = (event.clientX - drag.x) / (w || 1);
    const dy = (event.clientY - drag.y) / (h || 1);
    drag.x = event.clientX;
    drag.y = event.clientY;
    if (dx || dy) {
        emit('pan', { dx, dy });
    }
}

function up(event) {
    if (!drag || event.pointerId !== drag.id) {
        return;
    }
    drag = null;
    dragging.value = false;
    emit('pan-end');
}

onMounted(() => {
    if (typeof ResizeObserver !== 'undefined' && box.value) {
        observer = new ResizeObserver(() => resized());
        observer.observe(box.value);
    }
    schedule();
});

onBeforeUnmount(() => {
    observer?.disconnect();
    window.cancelAnimationFrame(raf);
    clearTimeout(animTimer);
    clearTimeout(drawTimer);
});

defineExpose({ frame });
</script>

<template>
    <div ref="box" class="flex h-full w-full items-center justify-center overflow-hidden">
        <div class="relative shrink-0 overflow-hidden rounded-[3px] shadow-lg ring-1 ring-black/10 dark:ring-white/10"
            :style="{ width: `${frame.w}px`, height: `${frame.h}px`, transition: animate ? 'width 200ms ease-out, height 200ms ease-out' : 'none' }"
            data-flyer-frame>
            <canvas ref="canvas" role="img" :aria-label="label"
                :class="['block h-full w-full', pan ? (dragging ? 'cursor-grabbing' : 'cursor-grab') : '']"
                :style="{ opacity: hidden ? 0 : 1, transition: hidden || reduce ? 'none' : 'opacity 120ms ease-out', touchAction: pan ? 'none' : 'auto' }"
                @pointerdown="down" @pointermove="move" @pointerup="up" @pointercancel="up"></canvas>
        </div>
    </div>
</template>
