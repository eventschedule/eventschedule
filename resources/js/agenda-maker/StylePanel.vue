<script setup>
/**
 * The agenda maker's Style tab, beside the preview: six styles (and four more behind a button),
 * a row of colours, the kind of agenda, and a Customize list of four sections, one open at a
 * time, each saying what it is set to while closed. Every thumbnail is the visitor's own agenda
 * drawn in that style, and pointing at one shows it in the big preview (`hover-style`).
 *
 * Also the picture downloads (a PNG of the paper at a page's size, a square or a story), drawn in
 * the browser by export-image.js and offered from the preview's More menu (`downloadImage`).
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import AgendaPreview from '../components/AgendaPreview.vue';
import { fileName } from './agenda.js';
import { drawPng } from './export-image.js';
import { embeddedFontCss, fontsReady, linkFonts } from './fonts.js';
import { themeCss } from './look.js';
import { PICTURE_TYPES, resizePicture } from './pictures.js';
import {
    BANNER_MAX_CHARS, FONT_PAIRS, IMAGE_FORMATS, LOGO_MAX_CHARS, PAPERS, STYLES, SWATCHES,
    allFamilies, fontStack, lookFamilies, lookVars, paperSize, styleById,
} from './styles.js';

const props = defineProps({
    state: { type: Object, required: true },
    groups: { type: Array, required: true },
    look: { type: Object, required: true },
    pictures: { type: Object, required: true },
    setPicture: { type: Function, required: true },
    locale: { type: String, default: 'en' },
});

const emit = defineEmits(['say', 'hover-style']);

/** The six styles shown first; the rest are behind More styles. */
const FEATURED = ['modern', 'classic', 'cards', 'poster', 'festival', 'wedding'];
const FEATURED_SWATCHES = 5;

const THUMB_WIDTH = 600;
const gallery = ref(null);
const thumbScale = ref(0.25);
const exportHost = ref(null);
const exporting = ref(null);
const busy = ref(false);
const moreStyles = ref(!FEATURED.includes(props.look.style));
const moreColors = ref(Boolean(props.look.accent) && SWATCHES.findIndex((s) => s.value === props.look.accent) >= FEATURED_SWATCHES);
const openSection = ref('');
let observer = null;

const shownStyles = computed(() => [
    ...FEATURED.map((id) => styleById(id)),
    ...(moreStyles.value ? STYLES.filter((s) => !FEATURED.includes(s.id)) : []),
]);
const hiddenCount = STYLES.length - FEATURED.length;
const shownSwatches = computed(() => (moreColors.value ? SWATCHES : SWATCHES.slice(0, FEATURED_SWATCHES)));
const styleAccent = computed(() => styleById(props.look.style).accent);
const customAccent = computed(() => Boolean(props.look.accent) && !SWATCHES.some((s) => s.value === props.look.accent));
const accentNow = computed(() => props.look.accent || styleAccent.value);

const kinds = [
    { value: 'agenda', label: 'Agenda', hint: 'For guests: times, sessions and who is speaking.' },
    { value: 'itinerary', label: 'Itinerary', hint: 'Day by day, with places: trips, retreats, weddings.' },
    { value: 'runofshow', label: 'Run of show', hint: 'For the crew: a numbered running order with cues.' },
    { value: 'grid', label: 'Conference grid', hint: 'Sessions side by side, a column for each track or room. Give items a track in their details.' },
];
const kindHint = computed(() => kinds.find((k) => k.value === props.state.layout)?.hint || '');

const fontChoices = computed(() => [
    { id: 'style', label: 'Default', family: styleById(props.look.style).fonts.display },
    ...FONT_PAIRS.map((p) => ({ id: p.id, label: p.label, family: p.display })),
]);

const headerChoices = [
    { value: 'style', label: 'Default' },
    { value: 'plain', label: 'Plain' },
    { value: 'band', label: 'Color band' },
    { value: 'image', label: 'Picture' },
];

const showChoices = [
    { key: 'end', label: 'End times' },
    { key: 'who', label: 'Speakers and hosts' },
    { key: 'where', label: 'Locations' },
    { key: 'track', label: 'Tracks and rooms' },
    { key: 'note', label: 'Notes and cues' },
];

/* What each Customize section is set to, said on its closed row. */
const summaries = computed(() => {
    const header = headerChoices.find((h) => h.value === props.look.header)?.label || 'Default';
    const shown = showChoices.filter((c) => props.look.show[c.key]);

    return {
        header: `${header}${props.pictures.logo ? ', with a logo' : ''}`,
        fonts: fontChoices.value.find((f) => f.id === props.look.fonts)?.label || 'Default',
        paper: [PAPERS[props.look.paper]?.label || 'A4', props.look.orientation === 'landscape' ? 'landscape' : 'portrait', props.look.density === 'compact' ? 'compact' : ''].filter(Boolean).join(', '),
        details: `${shown.length === showChoices.length ? 'All' : (shown.length ? `${shown.length} of ${showChoices.length}` : 'Times only')}, ${props.state.clock === '24' ? '24-hour clock' : '12-hour clock'}`,
    };
});

const sections = [
    { id: 'header', label: 'Header and logo' },
    { id: 'fonts', label: 'Fonts' },
    { id: 'paper', label: 'Paper and spacing' },
    { id: 'details', label: 'Details to show' },
];

function toggleSection(id) {
    openSection.value = openSection.value === id ? '' : id;
}

function measureThumbs() {
    const box = gallery.value?.querySelector('[data-thumb]');
    if (box && box.clientWidth) {
        thumbScale.value = box.clientWidth / THUMB_WIDTH;
    }
}

onMounted(() => {
    linkFonts(allFamilies());
    observer = new ResizeObserver(() => measureThumbs());
    if (gallery.value) {
        observer.observe(gallery.value);
    }
    measureThumbs();
});

onBeforeUnmount(() => observer?.disconnect());

function setAccent(value) {
    props.look.accent = value;
}

async function choosePicture(event, which) {
    const input = event.target;
    const file = input.files && input.files[0];
    input.value = '';
    if (!file) {
        return;
    }
    try {
        const url = await resizePicture(file, which === 'logo'
            ? { maxW: 600, maxH: 240, maxChars: LOGO_MAX_CHARS, kind: 'logo' }
            : { maxW: 1800, maxH: 760, maxChars: BANNER_MAX_CHARS, kind: 'banner' });
        const kept = props.setPicture(which, url);
        if (which === 'banner') {
            props.look.header = 'image';
        }
        emit('say', kept
            ? `${which === 'logo' ? 'Logo' : 'Header picture'} added. It stays in this browser and is never uploaded.`
            : `${which === 'logo' ? 'Logo' : 'Header picture'} added, but this browser has no room to keep it after you close the page.`);
    } catch (e) {
        emit('say', e.message);
    }
}

function removePicture(which) {
    props.setPicture(which, '');
    if (which === 'banner' && props.look.header === 'image') {
        props.look.header = 'style';
    }
    emit('say', which === 'logo' ? 'Logo removed.' : 'Header picture removed.');
}

function frame() {
    return new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
}

async function layOut(width, minHeight, social, column = 0) {
    exporting.value = { width, minHeight, social, column };
    await nextTick();
    await frame();

    return exportHost.value?.querySelector('.amx');
}

/**
 * Lays the paper out for the chosen picture and draws it. A square or a story too long for its
 * shape is laid out wider around the same column, then scaled down as a whole: a long agenda gets
 * smaller type rather than being cut off.
 *
 * @param {'page'|'square'|'story'} format
 */
async function downloadImage(format) {
    if (busy.value) {
        return;
    }
    busy.value = true;
    emit('say', 'Making the picture.');
    try {
        const families = lookFamilies(props.look);
        await fontsReady(families);
        const kind = IMAGE_FORMATS[format] ? format : 'page';
        let node;
        let width;
        let height;
        let output;
        if (kind === 'page') {
            const size = paperSize(props.look);
            width = size.width;
            node = await layOut(width, size.height, false);
            height = node.offsetHeight;
            output = { width: width * 2, height: height * 2 };
        } else {
            const target = IMAGE_FORMATS[kind];
            const ratio = target.height / target.width;
            const column = kind === 'story' ? 540 : 640;
            width = column;
            node = await layOut(width, Math.round(width * ratio), true);
            if (node.offsetHeight > Math.round(width * ratio) + 1) {
                // Too long for the shape: widen the sheet around the same column, so the whole
                // picture is scaled down together and the header still runs edge to edge.
                width = Math.ceil(node.offsetHeight / ratio);
                node = await layOut(width, Math.round(width * ratio), true, column);
            }
            height = node.offsetHeight;
            output = { width: target.width, height: target.height };
        }
        const css = `${themeCss}\n${await embeddedFontCss(families)}`;
        const blob = await drawPng({
            node, width, height, frame: output, css, background: lookVars(props.look)['--am-paper'],
        });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = fileName(props.state.name, 'png');
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 2000);
        emit('say', `Downloaded a ${output.width} by ${output.height} picture of your agenda.`);
    } catch (e) {
        emit('say', 'This browser could not make the picture. Use Download PDF instead.');
    } finally {
        exporting.value = null;
        busy.value = false;
    }
}

defineExpose({ downloadImage });

const heading = 'text-sm font-semibold text-gray-900 dark:text-white';
const label = 'mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200';
const pill = 'inline-flex min-h-[44px] cursor-pointer items-center justify-center rounded-xl border px-3 py-2 text-sm font-medium transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA]';
const pillOn = 'border-[#4E81FA] bg-blue-50 text-gray-900 dark:border-[#4E81FA] dark:bg-blue-500/15 dark:text-white';
const pillOff = 'border-gray-200 text-gray-700 hover:border-gray-300 dark:border-white/10 dark:text-gray-300 dark:hover:border-white/25';
const toolButton = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-800 transition-all duration-200 hover:border-[#4E81FA] hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] disabled:cursor-wait disabled:opacity-60 dark:border-white/15 dark:bg-white/[0.06] dark:text-gray-100 dark:hover:text-white';
const textButton = 'min-h-[44px] text-sm font-semibold text-gray-600 underline-offset-4 hover:text-gray-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-300 dark:hover:text-white';
const moreButton = 'inline-flex min-h-[44px] items-center gap-1 rounded-xl px-3 text-sm font-semibold text-[#2f5fd0] hover:bg-blue-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-[#9bb8ff] dark:hover:bg-white/[0.06]';
</script>

<template>
    <div>
        <h2 id="am-style-title" class="sr-only">Style</h2>

        <!-- The styles: the visitor's own agenda in each one. -->
        <fieldset>
            <legend :class="[heading, 'mb-2']">Style</legend>
            <div ref="gallery" class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-2 min-[1440px]:grid-cols-3" @mouseleave="emit('hover-style', null)">
                <label v-for="option in shownStyles" :key="option.id" :title="option.blurb" :data-style="option.id"
                    :class="['group flex cursor-pointer flex-col rounded-2xl border-2 p-1.5 transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA] focus-within:ring-offset-2 dark:focus-within:ring-offset-[#0a0a0f]', look.style === option.id ? 'border-[#4E81FA] bg-blue-50/60 dark:bg-blue-500/10' : 'border-transparent hover:border-gray-300 dark:hover:border-white/20']"
                    @mouseenter="emit('hover-style', option.id)">
                    <input v-model="look.style" type="radio" name="am-style" :value="option.id" class="sr-only">
                    <span data-thumb class="relative block aspect-[4/3] w-full overflow-hidden rounded-xl bg-white ring-1 ring-black/10 dark:ring-white/10" aria-hidden="true" inert>
                        <span class="absolute left-0 top-0 block origin-top-left" :style="{ width: `${THUMB_WIDTH}px`, transform: `scale(${thumbScale})` }">
                            <AgendaPreview :state="state" :groups="groups" :look="{ ...look, style: option.id }" :locale="locale" :logo="pictures.logo" :banner="pictures.banner" mode="thumb" :width="THUMB_WIDTH" :max-items="3" />
                        </span>
                    </span>
                    <span class="mt-1.5 flex items-center justify-between gap-1 px-1">
                        <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ option.name }}</span>
                        <svg v-if="look.style === option.id" class="h-4 w-4 shrink-0 text-[#2f5fd0] dark:text-[#7aa2ff]" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" /></svg>
                    </span>
                </label>
            </div>
            <button v-if="!moreStyles" type="button" :class="[moreButton, 'mt-1']" @click="moreStyles = true">More styles ({{ hiddenCount }})</button>
        </fieldset>

        <!-- Colour -->
        <fieldset class="mt-5">
            <legend :class="[heading, 'mb-2']">Color</legend>
            <div class="flex flex-wrap items-center gap-1.5">
                <label :class="['relative inline-flex h-11 cursor-pointer items-center gap-2 rounded-full border px-2 pe-3 text-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA]', !look.accent ? 'border-[#4E81FA] bg-blue-50 dark:bg-blue-500/15' : 'border-gray-200 dark:border-white/10']">
                    <input type="radio" name="am-accent" value="" :checked="!look.accent" class="sr-only" @change="setAccent('')">
                    <span class="h-7 w-7 rounded-full ring-1 ring-black/10 dark:ring-white/30" :style="{ background: styleAccent }" aria-hidden="true"></span>
                    <span class="font-medium text-gray-800 dark:text-gray-200">Default</span>
                </label>
                <label v-for="swatch in shownSwatches" :key="swatch.value" :title="swatch.name"
                    :class="['relative inline-flex h-11 w-11 cursor-pointer items-center justify-center rounded-full border-2 transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA] focus-within:ring-offset-2 dark:focus-within:ring-offset-[#0a0a0f]', look.accent === swatch.value ? 'border-gray-900 dark:border-white' : 'border-transparent']">
                    <input type="radio" name="am-accent" :value="swatch.value" :checked="look.accent === swatch.value" class="sr-only" @change="setAccent(swatch.value)">
                    <span class="h-8 w-8 rounded-full ring-1 ring-black/10 dark:ring-white/30" :style="{ background: swatch.value }" aria-hidden="true"></span>
                    <span class="sr-only">{{ swatch.name }}</span>
                </label>
                <label v-if="moreColors || customAccent" :class="['relative inline-flex h-11 cursor-pointer items-center gap-2 rounded-full border px-2 pe-3 text-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA]', customAccent ? 'border-[#4E81FA] bg-blue-50 dark:bg-blue-500/15' : 'border-gray-200 dark:border-white/10']">
                    <input type="color" :value="accentNow" class="h-7 w-7 cursor-pointer rounded-full border-0 bg-transparent p-0" @input="setAccent($event.target.value)">
                    <span class="font-medium text-gray-800 dark:text-gray-200">Custom</span>
                </label>
                <button v-if="!moreColors && !customAccent" type="button" :class="moreButton" @click="moreColors = true">More</button>
            </div>
        </fieldset>

        <!-- The kind of agenda -->
        <fieldset class="mt-5">
            <legend :class="[heading, 'mb-2']">Kind of agenda</legend>
            <div class="flex flex-wrap gap-1.5">
                <label v-for="kind in kinds" :key="kind.value" :class="[pill, state.layout === kind.value ? pillOn : pillOff]">
                    <input v-model="state.layout" type="radio" name="am-layout" :value="kind.value" class="sr-only">{{ kind.label }}
                </label>
            </div>
            <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">{{ kindHint }}</p>
        </fieldset>

        <!-- Customize: one section open at a time -->
        <div class="mt-5">
            <h3 :class="[heading, 'mb-2']">Customize</h3>
            <div class="divide-y divide-gray-200 overflow-hidden rounded-2xl border border-gray-200 dark:divide-white/10 dark:border-white/10">
                <div v-for="section in sections" :key="section.id">
                    <h4>
                        <button :id="`am-cz-${section.id}`" type="button" :aria-expanded="openSection === section.id ? 'true' : 'false'" :aria-controls="`am-cz-${section.id}-body`"
                            class="flex min-h-[52px] w-full items-center justify-between gap-3 px-4 py-2 text-start transition-colors duration-200 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#4E81FA] dark:hover:bg-white/[0.04]"
                            @click="toggleSection(section.id)">
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-gray-900 dark:text-white">{{ section.label }}</span>
                                <span v-if="openSection !== section.id" class="block truncate text-xs text-gray-600 dark:text-gray-400">{{ summaries[section.id] }}</span>
                            </span>
                            <svg :class="['h-5 w-5 shrink-0 text-gray-500 transition-transform duration-200', openSection === section.id ? 'rotate-180' : '']" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                        </button>
                    </h4>
                    <div v-show="openSection === section.id" :id="`am-cz-${section.id}-body`" role="region" :aria-labelledby="`am-cz-${section.id}`" class="space-y-4 px-4 pb-4 pt-1">
                        <template v-if="section.id === 'header'">
                            <fieldset>
                                <legend :class="label">Header</legend>
                                <div class="flex flex-wrap gap-1.5">
                                    <label v-for="choice in headerChoices" :key="choice.value" :class="[pill, look.header === choice.value ? pillOn : pillOff]">
                                        <input v-model="look.header" type="radio" name="am-header" :value="choice.value" class="sr-only">
                                        {{ choice.label }}
                                    </label>
                                </div>
                                <div v-if="look.header === 'image' || pictures.banner" class="mt-3 flex flex-wrap items-center gap-3">
                                    <img v-if="pictures.banner" :src="pictures.banner" alt="" class="h-11 w-20 rounded-lg object-cover ring-1 ring-black/10">
                                    <label :class="[toolButton, 'cursor-pointer focus-within:ring-2 focus-within:ring-[#4E81FA]']">
                                        <input type="file" :accept="PICTURE_TYPES.join(',')" class="sr-only" @change="choosePicture($event, 'banner')">
                                        {{ pictures.banner ? 'Change the picture' : 'Choose a picture' }}
                                    </label>
                                    <button v-if="pictures.banner" type="button" :class="textButton" @click="removePicture('banner')">Remove</button>
                                </div>
                            </fieldset>
                            <div>
                                <p :class="label" id="am-logo-label">Logo</p>
                                <div class="flex flex-wrap items-center gap-3">
                                    <span v-if="pictures.logo" class="inline-flex h-11 items-center rounded-lg bg-white px-2 ring-1 ring-black/10"><img :src="pictures.logo" alt="Your logo" class="max-h-8 max-w-[7rem] object-contain"></span>
                                    <label :class="[toolButton, 'cursor-pointer focus-within:ring-2 focus-within:ring-[#4E81FA]']">
                                        <input type="file" :accept="PICTURE_TYPES.join(',')" class="sr-only" aria-labelledby="am-logo-label" @change="choosePicture($event, 'logo')">
                                        {{ pictures.logo ? 'Change the logo' : 'Add a logo' }}
                                    </label>
                                    <button v-if="pictures.logo" type="button" :class="textButton" @click="removePicture('logo')">Remove</button>
                                </div>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Pictures stay in this browser. Nothing is uploaded.</p>
                            </div>
                        </template>

                        <fieldset v-else-if="section.id === 'fonts'">
                            <legend class="sr-only">Fonts</legend>
                            <div class="flex flex-wrap gap-1.5">
                                <label v-for="choice in fontChoices" :key="choice.id" :class="[pill, look.fonts === choice.id ? pillOn : pillOff]">
                                    <input v-model="look.fonts" type="radio" name="am-fonts" :value="choice.id" class="sr-only">
                                    <span :style="{ fontFamily: fontStack(choice.family) }" class="text-base">{{ choice.label }}</span>
                                </label>
                            </div>
                        </fieldset>

                        <template v-else-if="section.id === 'paper'">
                            <fieldset>
                                <legend :class="label">Paper</legend>
                                <div class="flex flex-wrap gap-1.5">
                                    <label v-for="(paper, key) in PAPERS" :key="key" :class="[pill, look.paper === key ? pillOn : pillOff]">
                                        <input v-model="look.paper" type="radio" name="am-paper" :value="key" class="sr-only">{{ paper.label }}
                                    </label>
                                    <label v-for="o in ['portrait', 'landscape']" :key="o" :class="[pill, look.orientation === o ? pillOn : pillOff]">
                                        <input v-model="look.orientation" type="radio" name="am-orientation" :value="o" class="sr-only">{{ o === 'portrait' ? 'Portrait' : 'Landscape' }}
                                    </label>
                                </div>
                            </fieldset>
                            <fieldset>
                                <legend :class="label">Spacing</legend>
                                <div class="flex flex-wrap gap-1.5">
                                    <label v-for="d in ['comfortable', 'compact']" :key="d" :class="[pill, look.density === d ? pillOn : pillOff]">
                                        <input v-model="look.density" type="radio" name="am-density" :value="d" class="sr-only">{{ d === 'comfortable' ? 'Comfortable' : 'Compact' }}
                                    </label>
                                </div>
                            </fieldset>
                        </template>

                        <template v-else-if="section.id === 'details'">
                            <fieldset>
                                <legend class="sr-only">Details to show</legend>
                                <div class="grid grid-cols-1 gap-x-4 sm:grid-cols-2">
                                    <label v-for="choice in showChoices" :key="choice.key" class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 text-sm text-gray-800 dark:text-gray-200">
                                        <input v-model="look.show[choice.key]" type="checkbox" class="h-4 w-4 rounded border-gray-300 text-[#4E81FA] focus:ring-[#4E81FA]">
                                        {{ choice.label }}
                                    </label>
                                </div>
                            </fieldset>
                            <fieldset>
                                <legend :class="label">Clock</legend>
                                <div class="flex flex-wrap gap-1.5">
                                    <label v-for="c in ['12', '24']" :key="c" :class="[pill, state.clock === c ? pillOn : pillOff]">
                                        <input v-model="state.clock" type="radio" name="am-clock" :value="c" class="sr-only">{{ c === '12' ? '12-hour (2:30 PM)' : '24-hour (14:30)' }}
                                    </label>
                                </div>
                            </fieldset>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <Teleport to="body">
            <div v-if="exporting" ref="exportHost" class="am-export-host" aria-hidden="true">
                <AgendaPreview :state="state" :groups="groups" :look="look" :locale="locale" :logo="pictures.logo" :banner="pictures.banner"
                    mode="export" :width="exporting.width" :min-height="exporting.minHeight" :social="exporting.social" :column="exporting.column" />
            </div>
        </Teleport>
    </div>
</template>

<style>
.am-export-host {
    position: absolute;
    top: 0;
    left: -100000px;
    pointer-events: none;
}
</style>
