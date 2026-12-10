<script setup>
/**
 * Share: a link that holds the whole agenda in its hash (share.js, `#a=...`), so whoever opens it
 * sees this agenda read-only and can make a copy of their own. The hash is never sent to a server
 * (browsers do not send it), and none of the page's counters reads it. No pictures travel; the
 * style does, as one word (styles.js lookToTheme()). The link is a snapshot: later changes need a
 * new link.
 */
import { nextTick, ref, watch } from 'vue';
import { copyText } from './clipboard.js';
import { encodeShare, shareHash } from './share.js';
import { lookToTheme } from './styles.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    state: { type: Object, required: true },
    look: { type: Object, required: true },
});

const emit = defineEmits(['close', 'say', 'pdf', 'publish']);

const dialog = ref(null);
const link = ref('');
const error = ref('');
const copied = ref('');
const busy = ref(false);
const canShare = typeof navigator !== 'undefined' && typeof navigator.share === 'function';

function base() {
    return `${window.location.origin}${window.location.pathname}`;
}

async function build() {
    busy.value = true;
    error.value = '';
    link.value = '';
    copied.value = '';
    try {
        const code = await encodeShare({ ...props.state, theme: lookToTheme(props.look) });
        link.value = base() + shareHash(code);
    } catch (e) {
        error.value = e && e.code === 'too-long'
            ? 'This agenda is too long for a link. Download the PDF, or publish it as a free event page and share that.'
            : 'This browser could not make a link. Download the PDF instead.';
    } finally {
        busy.value = false;
    }
}

function show() {
    if (dialog.value && !dialog.value.open) {
        dialog.value.showModal();
    }
}

watch(() => props.open, (open) => {
    if (open) {
        build();
        nextTick(show);
    } else if (dialog.value?.open) {
        dialog.value.close();
    }
});

async function copy(which) {
    const text = which === 'screen' ? `${link.value}&display` : link.value;
    const done = await copyText(text);
    copied.value = done ? which : '';
    emit('say', done
        ? (which === 'screen' ? 'Copied the link for a screen. Open it on the screen in the room.' : 'Copied the link. Anyone who opens it sees this agenda.')
        : 'Your browser did not allow copying. Select the link and copy it instead.');
}

async function shareNative() {
    try {
        await navigator.share({ title: props.state.name.trim() || 'Agenda', url: link.value });
    } catch (e) {
        // Cancelled, or not allowed here: the link is still on screen to copy.
    }
}

function selectAll(event) {
    event.target.select();
}

const primary = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl bg-[#2f5fd0] px-4 text-sm font-semibold text-white transition-all duration-200 hover:bg-[#2552bd] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2 disabled:opacity-50 dark:focus-visible:ring-offset-[#14141b]';
const secondary = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl border border-gray-300 px-4 text-sm font-semibold text-gray-800 transition-all duration-200 hover:border-[#4E81FA] hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:border-white/15 dark:text-gray-100 dark:hover:text-white';
</script>

<template>
    <dialog ref="dialog" aria-labelledby="am-share-title" class="w-[min(36rem,calc(100vw-1.5rem))] max-w-none rounded-3xl border border-gray-200 bg-white p-0 text-gray-900 shadow-2xl backdrop:bg-black/50 dark:border-white/10 dark:bg-[#14141b] dark:text-white"
        @close="emit('close')" @cancel.prevent="emit('close')">
        <div class="p-5 sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 id="am-share-title" class="text-xl font-bold">Share this agenda</h2>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Anyone with the link sees it as it is now, and can make a copy to edit. The agenda is inside the link itself, never on our servers; pictures stay with you.</p>
                </div>
                <button type="button" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-gray-500 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-white" aria-label="Close" @click="emit('close')">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>

            <div v-if="error" class="mt-4 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/20 dark:text-amber-200" role="alert">
                <svg class="h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
                <div>
                    <p>{{ error }}</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button type="button" :class="secondary" @click="emit('pdf')">Download PDF</button>
                        <button type="button" :class="secondary" @click="emit('publish')">Publish it</button>
                    </div>
                </div>
            </div>

            <template v-else>
                <label for="am-share-link" class="mt-5 block text-sm font-medium text-gray-700 dark:text-gray-300">Link</label>
                <input id="am-share-link" :value="busy ? 'Making the link...' : link" readonly dir="ltr"
                    class="mt-1 block w-full truncate rounded-lg border border-gray-300 bg-gray-50 px-3 py-2 font-mono text-sm text-gray-800 focus:border-[#4E81FA] focus:outline-none focus:ring-2 focus:ring-[#4E81FA]/40 dark:border-white/15 dark:bg-white/[0.06] dark:text-gray-100"
                    @focus="selectAll">
                <div class="mt-3 flex flex-wrap gap-2">
                    <button type="button" autofocus :class="primary" :disabled="busy || !link" @click="copy('link')">{{ copied === 'link' ? 'Copied' : 'Copy link' }}</button>
                    <button v-if="canShare" type="button" :class="secondary" :disabled="busy || !link" @click="shareNative">Share...</button>
                    <button type="button" :class="secondary" :disabled="busy || !link" @click="copy('screen')">{{ copied === 'screen' ? 'Copied' : 'Copy link for a screen' }}</button>
                </div>
                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">The link for a screen opens straight on Now and next: what is on, and what comes next, for a screen in the room.</p>
            </template>
        </div>
    </dialog>
</template>
