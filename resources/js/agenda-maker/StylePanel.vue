<script setup>
/**
 * The agenda maker's style gallery and the few things a visitor can change about a style:
 * colour, fonts, header, logo, paper, density and which details show. Each thumbnail is the
 * visitor's own agenda drawn in that style. Also the image download (a PNG of the paper at a
 * page's size, a square or a story), which is drawn in the browser by export-image.js.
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

const emit = defineEmits(['say']);

const THUMB_WIDTH = 600;
const gallery = ref(null);
const thumbScale = ref(0.25);
const exportHost = ref(null);
const exporting = ref(null);
const busy = ref(false);
let observer = null;

const styleAccent = computed(() => styleById(props.look.style).accent);
const customAccent = computed(() => Boolean(props.look.accent) && !SWATCHES.some((s) => s.value === props.look.accent));
const accentNow = computed(() => props.look.accent || styleAccent.value);
const thumbLooks = computed(() => STYLES.map((s) => ({ ...props.look, style: s.id })));

const fontChoices = computed(() => [
    { id: 'style', label: 'The style\'s own', family: styleById(props.look.style).fonts.display },
    ...FONT_PAIRS.map((p) => ({ id: p.id, label: p.label, family: p.display })),
]);

const headerChoices = [
    { value: 'style', label: 'The style\'s own' },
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

function measureThumbs() {
    const box = gallery.value?.querySelector('[data-thumb]');
    if (box) {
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
 */
async function downloadImage() {
    if (busy.value) {
        return;
    }
    busy.value = true;
    emit('say', 'Making the picture.');
    try {
        const families = lookFamilies(props.look);
        await fontsReady(families);
        const format = IMAGE_FORMATS[props.look.image] ? props.look.image : 'page';
        let node;
        let width;
        let height;
        let output;
        if (format === 'page') {
            const size = paperSize(props.look);
            width = size.width;
            node = await layOut(width, size.height, false);
            height = node.offsetHeight;
            output = { width: width * 2, height: height * 2 };
        } else {
            const target = IMAGE_FORMATS[format];
            const ratio = target.height / target.width;
            const column = format === 'story' ? 540 : 640;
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
        emit('say', 'This browser could not make the picture. Use Print or save as PDF instead.');
    } finally {
        exporting.value = null;
        busy.value = false;
    }
}

const label = 'mb-2 block text-sm font-semibold text-gray-800 dark:text-gray-200';
const pill = 'inline-flex min-h-[44px] cursor-pointer items-center justify-center rounded-xl border px-3 py-2 text-sm font-medium transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA]';
const pillOn = 'border-[#4E81FA] bg-blue-50 text-gray-900 dark:border-[#4E81FA] dark:bg-blue-500/15 dark:text-white';
const pillOff = 'border-gray-200 text-gray-700 hover:border-gray-300 dark:border-white/10 dark:text-gray-300 dark:hover:border-white/25';
const toolButton = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-800 transition-all duration-200 hover:border-[#4E81FA] hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] disabled:cursor-wait disabled:opacity-60 dark:border-white/15 dark:bg-white/[0.06] dark:text-gray-100 dark:hover:text-white';
const textButton = 'min-h-[44px] text-sm font-semibold text-gray-600 underline-offset-4 hover:text-gray-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-300 dark:hover:text-white';
</script>

<template>
    <section aria-labelledby="am-style-title" class="rounded-3xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/[0.04] sm:p-6">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="am-style-title" class="text-xl font-bold text-gray-900 dark:text-white">Style</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400">Every style works with every layout, and prints in black and white too.</p>
        </div>

        <!-- The gallery: the visitor's own agenda in each style. -->
        <fieldset class="mt-4">
            <legend class="sr-only">Pick a style</legend>
            <div ref="gallery" class="-mx-1 flex snap-x gap-3 overflow-x-auto px-1 pb-3 sm:mx-0 sm:grid sm:grid-cols-3 sm:overflow-visible sm:px-0 sm:pb-0 lg:grid-cols-5">
                <label v-for="(option, i) in STYLES" :key="option.id"
                    :class="['group flex w-40 shrink-0 cursor-pointer snap-start flex-col rounded-2xl border-2 p-2 transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA] focus-within:ring-offset-2 dark:focus-within:ring-offset-[#0a0a0f] sm:w-auto', look.style === option.id ? 'border-[#4E81FA] bg-blue-50/60 dark:bg-blue-500/10' : 'border-transparent hover:border-gray-300 dark:hover:border-white/20']">
                    <input v-model="look.style" type="radio" name="am-style" :value="option.id" class="sr-only">
                    <span data-thumb class="relative block aspect-square w-full overflow-hidden rounded-xl bg-white ring-1 ring-black/10 dark:ring-white/10" aria-hidden="true" inert>
                        <span class="absolute left-0 top-0 block origin-top-left" :style="{ width: `${THUMB_WIDTH}px`, transform: `scale(${thumbScale})` }">
                            <AgendaPreview :state="state" :groups="groups" :look="thumbLooks[i]" :locale="locale" :logo="pictures.logo" :banner="pictures.banner" mode="thumb" :width="THUMB_WIDTH" :max-items="4" />
                        </span>
                    </span>
                    <span class="mt-2 flex items-center justify-between gap-2 px-1">
                        <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ option.name }}</span>
                        <svg v-if="look.style === option.id" class="h-5 w-5 shrink-0 text-[#2f5fd0] dark:text-[#7aa2ff]" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" /></svg>
                    </span>
                    <span class="px-1 text-xs leading-snug text-gray-600 dark:text-gray-400">{{ option.blurb }}</span>
                </label>
            </div>
        </fieldset>

        <!-- Make it yours -->
        <div class="mt-6 grid grid-cols-1 gap-x-8 gap-y-6 border-t border-gray-200 pt-6 dark:border-white/10 md:grid-cols-2 xl:grid-cols-3">
            <fieldset>
                <legend :class="label">Color</legend>
                <div class="flex flex-wrap items-center gap-2">
                    <label :class="['relative inline-flex h-11 cursor-pointer items-center gap-2 rounded-full border px-2 pe-3 text-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA]', !look.accent ? 'border-[#4E81FA] bg-blue-50 dark:bg-blue-500/15' : 'border-gray-200 dark:border-white/10']">
                        <input type="radio" name="am-accent" value="" :checked="!look.accent" class="sr-only" @change="setAccent('')">
                        <span class="h-7 w-7 rounded-full ring-1 ring-black/10 dark:ring-white/30" :style="{ background: styleAccent }" aria-hidden="true"></span>
                        <span class="font-medium text-gray-800 dark:text-gray-200">Style's own</span>
                    </label>
                    <label v-for="swatch in SWATCHES" :key="swatch.value" :title="swatch.name"
                        :class="['relative inline-flex h-11 w-11 cursor-pointer items-center justify-center rounded-full border-2 transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA] focus-within:ring-offset-2 dark:focus-within:ring-offset-[#0a0a0f]', look.accent === swatch.value ? 'border-gray-900 dark:border-white' : 'border-transparent']">
                        <input type="radio" name="am-accent" :value="swatch.value" :checked="look.accent === swatch.value" class="sr-only" @change="setAccent(swatch.value)">
                        <span class="h-8 w-8 rounded-full ring-1 ring-black/10 dark:ring-white/30" :style="{ background: swatch.value }" aria-hidden="true"></span>
                        <span class="sr-only">{{ swatch.name }}</span>
                    </label>
                    <label :class="['relative inline-flex h-11 cursor-pointer items-center gap-2 rounded-full border px-2 pe-3 text-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA]', customAccent ? 'border-[#4E81FA] bg-blue-50 dark:bg-blue-500/15' : 'border-gray-200 dark:border-white/10']">
                        <input type="color" :value="accentNow" class="h-7 w-7 cursor-pointer rounded-full border-0 bg-transparent p-0" @input="setAccent($event.target.value)">
                        <span class="font-medium text-gray-800 dark:text-gray-200">Custom</span>
                    </label>
                </div>
            </fieldset>

            <fieldset>
                <legend :class="label">Fonts</legend>
                <div class="flex flex-wrap gap-2">
                    <label v-for="choice in fontChoices" :key="choice.id" :class="[pill, look.fonts === choice.id ? pillOn : pillOff]">
                        <input v-model="look.fonts" type="radio" name="am-fonts" :value="choice.id" class="sr-only">
                        <span :style="{ fontFamily: fontStack(choice.family) }" class="text-base">{{ choice.label }}</span>
                    </label>
                </div>
            </fieldset>

            <fieldset>
                <legend :class="label">Header</legend>
                <div class="flex flex-wrap gap-2">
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
                <p :class="label" id="am-logo-label">Logo <span class="font-normal text-gray-500 dark:text-gray-400">(optional)</span></p>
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

            <div class="space-y-3">
                <fieldset>
                    <legend :class="label">Paper</legend>
                    <div class="flex flex-wrap gap-2">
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
                    <div class="flex flex-wrap gap-2">
                        <label v-for="d in ['comfortable', 'compact']" :key="d" :class="[pill, look.density === d ? pillOn : pillOff]">
                            <input v-model="look.density" type="radio" name="am-density" :value="d" class="sr-only">{{ d === 'comfortable' ? 'Comfortable' : 'Compact' }}
                        </label>
                    </div>
                </fieldset>
            </div>

            <fieldset>
                <legend :class="label">Show</legend>
                <div class="grid grid-cols-1 gap-x-4 sm:grid-cols-2">
                    <label v-for="choice in showChoices" :key="choice.key" class="inline-flex min-h-[40px] cursor-pointer items-center gap-2 text-sm text-gray-800 dark:text-gray-200">
                        <input v-model="look.show[choice.key]" type="checkbox" class="h-4 w-4 rounded border-gray-300 text-[#4E81FA] focus:ring-[#4E81FA]">
                        {{ choice.label }}
                    </label>
                </div>
            </fieldset>
        </div>

        <!-- The picture -->
        <div class="mt-6 flex flex-wrap items-end gap-x-4 gap-y-3 border-t border-gray-200 pt-6 dark:border-white/10">
            <fieldset>
                <legend :class="label">Download as a picture</legend>
                <div class="flex flex-wrap gap-2">
                    <label v-for="(format, key) in IMAGE_FORMATS" :key="key" :class="[pill, look.image === key ? pillOn : pillOff]">
                        <input v-model="look.image" type="radio" name="am-image" :value="key" class="sr-only">
                        {{ format.label }}
                        <span class="ms-1.5 text-xs text-gray-500 dark:text-gray-400">{{ key === 'page' ? (PAPERS[look.paper]?.label || 'A4') : `${format.width} x ${format.height}` }}</span>
                    </label>
                </div>
            </fieldset>
            <button type="button" :class="toolButton" :disabled="busy" @click="downloadImage">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" /></svg>
                {{ busy ? 'Making the picture' : 'Download image (PNG)' }}
            </button>
            <p class="basis-full text-xs text-gray-500 dark:text-gray-400">Square and Story are sized for sharing in WhatsApp, Instagram and other apps.</p>
        </div>

        <Teleport to="body">
            <div v-if="exporting" ref="exportHost" class="am-export-host" aria-hidden="true">
                <AgendaPreview :state="state" :groups="groups" :look="look" :locale="locale" :logo="pictures.logo" :banner="pictures.banner"
                    mode="export" :width="exporting.width" :min-height="exporting.minHeight" :social="exporting.social" :column="exporting.column" />
            </div>
        </Teleport>
    </section>
</template>

<style>
.am-export-host {
    position: absolute;
    top: 0;
    left: -100000px;
    pointer-events: none;
}
</style>
