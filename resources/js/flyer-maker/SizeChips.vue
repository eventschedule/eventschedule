<script setup>
/**
 * The four sizes, above the flyer: Post, Story, Wide and Print, each with a small outline of its
 * shape, and its pixels (or its paper) in the title. Print draws on the paper chosen under Design,
 * Customize (flyer.js sizeOf()).
 */
import { computed } from 'vue';
import { CHIPS, chipOf } from './flyer.js';
import { SIZES } from './render.js';

const props = defineProps({
    size: { type: String, required: true },
    paper: { type: String, default: 'a4' },
    name: { type: String, default: 'fm-size' },
});

const emit = defineEmits(['pick']);

const SHAPES = { post: [12, 12], story: [9, 16], wide: [16, 9], print: [11.5, 16] };
const current = computed(() => chipOf(props.size));
const titles = computed(() => ({
    post: `Instagram post, ${SIZES.square.detail}`,
    story: `Story, ${SIZES.story.detail}`,
    wide: `Wide, ${SIZES.landscape.detail}`,
    print: `${SIZES[props.paper]?.label || 'A4 print'}, ${SIZES[props.paper]?.detail || ''}`,
}));
</script>

<template>
    <fieldset>
        <legend class="sr-only">Size</legend>
        <div class="flex flex-wrap gap-1.5">
            <label v-for="c in CHIPS" :key="c.id" :title="titles[c.id]" :data-chip="c.id"
                :class="['inline-flex min-h-[44px] cursor-pointer items-center gap-1.5 rounded-xl border px-3 text-sm font-semibold transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA]', current === c.id ? 'border-[#4E81FA] bg-blue-50 text-[#1f47a8] dark:bg-blue-500/15 dark:text-white' : 'border-gray-200 bg-white text-gray-700 hover:border-gray-300 dark:border-white/10 dark:bg-white/[0.04] dark:text-gray-300 dark:hover:border-white/25']">
                <input type="radio" :name="name" :value="c.id" :checked="current === c.id" class="sr-only" @change="emit('pick', c.id)">
                <svg class="h-[18px] w-[18px] shrink-0" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                    <rect :x="9 - SHAPES[c.id][0] / 2" :y="9 - SHAPES[c.id][1] / 2" :width="SHAPES[c.id][0]" :height="SHAPES[c.id][1]" rx="1.5" />
                </svg>
                {{ c.label }}
            </label>
        </div>
    </fieldset>
</template>
