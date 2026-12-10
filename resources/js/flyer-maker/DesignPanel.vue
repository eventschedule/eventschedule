<script setup>
/**
 * The flyer maker's Design tab: the eight designs, each drawn small with the visitor's own words
 * (pointing at one shows it on the big flyer before it is picked), the colour (Default, five
 * swatches, and More for the rest and any colour), and Customize, one section open at a time, each
 * saying its value while closed: Fonts and Paper.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { DEFAULT_ACCENT, SWATCHES, isPrint } from './flyer.js';
import { DESIGNS, SIZES, renderFlyer } from './render.js';
import { DESIGN_PAIRING, PAIRINGS, loadPairing } from './fonts.js';

const props = defineProps({
    state: { type: Object, required: true },
    assets: { type: Object, default: () => ({}) },
    pageLang: { type: String, default: 'en' },
    tick: { type: Number, default: 0 },
    fontBase: { type: String, required: true },
    // Whether the tab is on screen: the thumbnails are drawn only then.
    active: { type: Boolean, default: false },
});

const emit = defineEmits(['hover-design', 'paper']);

/** The pairings offered beside each design's own; a stored choice outside them is still shown. */
const OFFERED = ['poster', 'condensed', 'geometric', 'serif', 'rounded', 'marker'];

const grid = ref(null);
const thumbs = {};
const cell = ref({ w: 96, h: 96 });
const moreColors = ref(SWATCHES.some((s) => s.more && s.value === props.state.accent));
const openSection = ref('');
let observer = null;
let timer = null;

const S = computed(() => SIZES[props.state.size] || SIZES.square);
const thumbSize = computed(() => {
    const k = Math.min(cell.value.w / S.value.w, cell.value.h / S.value.h);

    return { w: Math.max(1, Math.floor(S.value.w * k)), h: Math.max(1, Math.floor(S.value.h * k)) };
});
const shownSwatches = computed(() => SWATCHES.filter((s) => moreColors.value || !s.more));
const customAccent = computed(() => props.state.accent !== DEFAULT_ACCENT && !SWATCHES.some((s) => s.value === props.state.accent));

const shortName = (id) => PAIRINGS[id]?.label.split(':')[0] || '';
const fontChoices = computed(() => {
    const ids = OFFERED.includes(props.state.fonts) || props.state.fonts === 'auto' ? OFFERED : [...OFFERED, props.state.fonts];

    return [
        { id: 'auto', label: 'Default', family: PAIRINGS[DESIGN_PAIRING[props.state.design]]?.display.latin.family },
        ...ids.map((id) => ({ id, label: shortName(id), family: PAIRINGS[id].display.latin.family })),
    ];
});

const summaries = computed(() => ({
    fonts: props.state.fonts === 'auto' ? `Default (${shortName(DESIGN_PAIRING[props.state.design])})` : shortName(props.state.fonts),
    paper: props.state.paper === 'letter' ? 'US Letter' : 'A4',
}));

const sections = [
    { id: 'fonts', label: 'Fonts' },
    { id: 'paper', label: 'Paper' },
];

function toggleSection(id) {
    openSection.value = openSection.value === id ? '' : id;
    if (openSection.value === 'fonts') {
        // The names are drawn in their own faces: this site's copies, fetched when first shown.
        OFFERED.forEach((id) => loadPairing(props.fontBase, PAIRINGS[id], 'Aa'));
    }
}

function setPaper(paper) {
    emit('paper', paper);
}

function measure() {
    const el = grid.value?.querySelector('[data-thumb]');
    if (el && el.clientWidth) {
        const next = { w: el.clientWidth, h: el.clientHeight };
        if (next.w !== cell.value.w || next.h !== cell.value.h) {
            cell.value = next;
        }
    }
}

function drawThumbs() {
    if (!props.active) {
        return;
    }
    measure();
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    const { w, h } = thumbSize.value;
    DESIGNS.forEach((d) => {
        const c = thumbs[d.id];
        if (!c) {
            return;
        }
        c.width = Math.round(w * dpr);
        c.height = Math.round(h * dpr);
        renderFlyer(c.getContext('2d'), {
            state: props.state, size: props.state.size, design: d.id, scale: c.width / S.value.w, assets: props.assets, pageLang: props.pageLang,
        });
    });
}

function schedule(delay = 220) {
    clearTimeout(timer);
    timer = setTimeout(drawThumbs, delay);
}

function setThumb(id, el) {
    if (el) {
        thumbs[id] = el;
    }
}

watch(() => [props.state, props.assets, props.tick], () => schedule(), { deep: true });
watch(() => props.active, (on) => on && nextTick(() => schedule(0)));
watch(cell, () => schedule(0));

onMounted(() => {
    if (typeof ResizeObserver !== 'undefined' && grid.value) {
        observer = new ResizeObserver(() => measure());
        observer.observe(grid.value);
    }
    schedule(0);
});

onBeforeUnmount(() => {
    observer?.disconnect();
    clearTimeout(timer);
});

const heading = 'text-sm font-semibold text-gray-900 dark:text-white';
const pill = 'inline-flex min-h-[44px] cursor-pointer items-center rounded-full border px-3.5 text-sm font-semibold transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA]';
const pillOn = 'border-[#4E81FA] bg-blue-50 text-[#1f47a8] dark:border-[#4E81FA] dark:bg-blue-500/15 dark:text-white';
const pillOff = 'border-gray-200 text-gray-700 hover:border-gray-300 dark:border-white/10 dark:text-gray-300 dark:hover:border-white/25';
const moreButton = 'inline-flex min-h-[44px] items-center rounded-full px-3 text-sm font-semibold text-[#2f5fd0] hover:bg-blue-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-[#9bb8ff] dark:hover:bg-white/10';
</script>

<template>
    <div>
        <h2 class="sr-only">Design</h2>

        <!-- The designs, each with the visitor's own flyer in it -->
        <fieldset>
            <legend :class="[heading, 'mb-2']">Design</legend>
            <div ref="grid" class="grid grid-cols-4 gap-1.5" @mouseleave="emit('hover-design', null)">
                <label v-for="d in DESIGNS" :key="d.id" :title="d.hint" :data-design="d.id"
                    :class="['flex cursor-pointer flex-col rounded-2xl border-2 p-1 transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA] focus-within:ring-offset-2 dark:focus-within:ring-offset-[#0a0a0f]', state.design === d.id ? 'border-[#4E81FA] bg-blue-50/60 dark:bg-blue-500/10' : 'border-transparent hover:border-gray-300 dark:hover:border-white/20']"
                    @mouseenter="emit('hover-design', d.id)">
                    <input v-model="state.design" type="radio" name="fm-design" :value="d.id" class="sr-only">
                    <span data-thumb class="flex h-24 w-full items-center justify-center overflow-hidden rounded-xl bg-gray-100 dark:bg-white/[0.06]" aria-hidden="true">
                        <canvas :ref="(el) => setThumb(d.id, el)" class="block rounded-[2px] shadow-sm" :style="{ width: `${thumbSize.w}px`, height: `${thumbSize.h}px` }"></canvas>
                    </span>
                    <span class="truncate px-1 pb-0.5 pt-1 text-center text-xs font-semibold text-gray-900 dark:text-white">{{ d.label }}</span>
                </label>
            </div>
        </fieldset>

        <!-- Colour -->
        <fieldset class="mt-5">
            <legend :class="[heading, 'mb-2']">Color</legend>
            <div class="flex flex-wrap items-center gap-1.5">
                <label :class="['relative inline-flex h-11 cursor-pointer items-center gap-2 rounded-full border px-2 pe-3 text-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA]', state.accent === DEFAULT_ACCENT ? 'border-[#4E81FA] bg-blue-50 dark:bg-blue-500/15' : 'border-gray-200 dark:border-white/10']">
                    <input v-model="state.accent" type="radio" name="fm-accent" :value="DEFAULT_ACCENT" class="sr-only">
                    <span class="h-7 w-7 rounded-full ring-1 ring-black/10 dark:ring-white/30" :style="{ background: DEFAULT_ACCENT }" aria-hidden="true"></span>
                    <span class="font-medium text-gray-800 dark:text-gray-200">Default</span>
                </label>
                <label v-for="swatch in shownSwatches" :key="swatch.value" :title="swatch.label"
                    :class="['relative inline-flex h-11 w-11 cursor-pointer items-center justify-center rounded-full border-2 transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA] focus-within:ring-offset-2 dark:focus-within:ring-offset-[#0a0a0f]', state.accent === swatch.value ? 'border-gray-900 dark:border-white' : 'border-transparent']">
                    <input v-model="state.accent" type="radio" name="fm-accent" :value="swatch.value" class="sr-only">
                    <span class="h-8 w-8 rounded-full ring-1 ring-black/10 dark:ring-white/30" :style="{ background: swatch.value }" aria-hidden="true"></span>
                    <span class="sr-only">{{ swatch.label }}</span>
                </label>
                <label v-if="moreColors || customAccent" :class="['relative inline-flex h-11 cursor-pointer items-center gap-2 rounded-full border px-2 pe-3 text-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA]', customAccent ? 'border-[#4E81FA] bg-blue-50 dark:bg-blue-500/15' : 'border-gray-200 dark:border-white/10']">
                    <input id="fm-accent-custom" v-model="state.accent" type="color" class="h-7 w-7 cursor-pointer rounded-full border-0 bg-transparent p-0">
                    <span class="font-medium text-gray-800 dark:text-gray-200">Any color</span>
                </label>
                <button v-if="!moreColors && !customAccent" type="button" :class="moreButton" data-more-colors @click="moreColors = true">More</button>
            </div>
        </fieldset>

        <!-- Customize: one section open at a time -->
        <div class="mt-5">
            <h3 :class="[heading, 'mb-2']">Customize</h3>
            <div class="divide-y divide-gray-200 overflow-hidden rounded-2xl border border-gray-200 dark:divide-white/10 dark:border-white/10">
                <div v-for="section in sections" :key="section.id">
                    <h4>
                        <button :id="`fm-cz-${section.id}`" type="button" :aria-expanded="openSection === section.id ? 'true' : 'false'" :aria-controls="`fm-cz-${section.id}-body`"
                            class="flex min-h-[52px] w-full items-center justify-between gap-3 px-4 py-2 text-start transition-colors duration-200 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#4E81FA] dark:hover:bg-white/[0.04]"
                            @click="toggleSection(section.id)">
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-gray-900 dark:text-white">{{ section.label }}</span>
                                <span v-if="openSection !== section.id" class="block truncate text-xs text-gray-600 dark:text-gray-400">{{ summaries[section.id] }}</span>
                            </span>
                            <svg :class="['h-5 w-5 shrink-0 text-gray-500 transition-transform duration-200', openSection === section.id ? 'rotate-180' : '']" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                        </button>
                    </h4>
                    <div v-show="openSection === section.id" :id="`fm-cz-${section.id}-body`" role="region" :aria-labelledby="`fm-cz-${section.id}`" class="px-4 pb-4 pt-1">
                        <fieldset v-if="section.id === 'fonts'">
                            <legend class="sr-only">Fonts</legend>
                            <div class="flex flex-wrap gap-1.5">
                                <label v-for="choice in fontChoices" :key="choice.id" :class="[pill, state.fonts === choice.id ? pillOn : pillOff]">
                                    <input v-model="state.fonts" type="radio" name="fm-fonts" :value="choice.id" class="sr-only">
                                    <span :style="{ fontFamily: choice.family ? `'${choice.family}', system-ui, sans-serif` : undefined }" class="text-base font-normal">{{ choice.label }}</span>
                                </label>
                            </div>
                        </fieldset>
                        <fieldset v-else-if="section.id === 'paper'">
                            <legend class="sr-only">Paper</legend>
                            <div class="flex flex-wrap gap-1.5">
                                <label v-for="p in [{ id: 'a4', label: 'A4' }, { id: 'letter', label: 'US Letter' }]" :key="p.id" :class="[pill, state.paper === p.id ? pillOn : pillOff]">
                                    <input type="radio" name="fm-paper" :value="p.id" :checked="state.paper === p.id" class="sr-only" @change="setPaper(p.id)">{{ p.label }}
                                </label>
                            </div>
                            <p class="mt-2 text-xs text-gray-600 dark:text-gray-400">{{ isPrint(state.size) ? 'The size Print draws on.' : 'Used when you choose Print above the flyer.' }}</p>
                        </fieldset>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
