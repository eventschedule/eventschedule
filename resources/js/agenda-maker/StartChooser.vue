<script setup>
/**
 * "Start your agenda": how a visitor begins, in the editor's card. A blank agenda, a schedule
 * pasted from somewhere else, one of the starter templates (templates.js), or one of their own
 * recent agendas (recent.js). Pointing at a template shows it in the preview before it is picked.
 */
import { TEMPLATES } from './templates.js';
import { recentLabel } from './recent.js';

defineProps({
    recent: { type: Array, default: () => [] },
    // The agenda the visitor was editing when they asked for a new one, to go back to.
    current: { type: String, default: '' },
});

const emit = defineEmits(['blank', 'paste', 'template', 'continue', 'hover', 'cancel']);

function when(at) {
    if (!at) {
        return '';
    }
    const days = Math.floor((Date.now() - at) / 86400000);
    if (days < 1) {
        return 'Today';
    }
    if (days === 1) {
        return 'Yesterday';
    }
    if (days < 7) {
        return `${days} days ago`;
    }

    return new Date(at).toLocaleDateString(document.documentElement.lang || 'en', { month: 'short', day: 'numeric' });
}

const tile = 'group flex min-h-[88px] items-start gap-3 rounded-2xl border-2 border-gray-200 bg-white p-4 text-start transition-all duration-200 hover:-translate-y-0.5 hover:border-[#4E81FA] hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2 dark:border-white/10 dark:bg-white/[0.04] dark:hover:border-[#4E81FA] dark:focus-visible:ring-offset-[#0a0a0f]';
const icon = 'flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2f5fd0] dark:bg-blue-500/15 dark:text-[#9bb8ff]';
const chip = 'inline-flex min-h-[44px] items-center rounded-full border border-gray-200 bg-white px-4 text-sm font-medium text-gray-800 transition-all duration-200 hover:border-[#4E81FA] hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:border-white/15 dark:bg-white/[0.04] dark:text-gray-200 dark:hover:text-white';
</script>

<template>
    <div>
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="am-edit-title" class="text-xl font-bold text-gray-900 dark:text-white">Start your agenda</h2>
            <button v-if="current" type="button" class="min-h-[44px] text-sm font-semibold text-[#2f5fd0] underline-offset-4 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-[#9bb8ff]" @click="emit('cancel')">
                Back to <bdi>{{ current }}</bdi>
            </button>
        </div>

        <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
            <button type="button" :class="tile" data-start="blank" @click="emit('blank')">
                <span :class="icon" aria-hidden="true">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                </span>
                <span>
                    <span class="block font-semibold text-gray-900 dark:text-white">Blank agenda</span>
                    <span class="mt-0.5 block text-sm text-gray-600 dark:text-gray-400">Start from scratch</span>
                </span>
            </button>
            <button type="button" :class="tile" data-start="paste" @click="emit('paste')">
                <span :class="icon" aria-hidden="true">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 0 1-.75.75H9a.75.75 0 0 1-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184" /></svg>
                </span>
                <span>
                    <span class="block font-semibold text-gray-900 dark:text-white">Paste a schedule</span>
                    <span class="mt-0.5 block text-sm text-gray-600 dark:text-gray-400">From an email, a doc or a chat</span>
                </span>
            </button>
        </div>

        <h3 class="mt-6 text-sm font-semibold text-gray-700 dark:text-gray-300">Or use a template</h3>
        <ul class="mt-2 flex flex-wrap gap-2" @mouseleave="emit('hover', null)">
            <li v-for="t in TEMPLATES" :key="t.id">
                <button type="button" :class="chip" :title="t.description" :data-template="t.id"
                    @mouseenter="emit('hover', t.id)" @click="emit('template', t.id)">{{ t.name }}</button>
            </li>
        </ul>

        <template v-if="recent.length">
            <h3 class="mt-6 text-sm font-semibold text-gray-700 dark:text-gray-300">Your recent agendas</h3>
            <ul class="mt-2 divide-y divide-gray-200 overflow-hidden rounded-2xl border border-gray-200 dark:divide-white/10 dark:border-white/10">
                <li v-for="item in recent" :key="item.id">
                    <button type="button" class="flex min-h-[52px] w-full items-center justify-between gap-3 px-4 py-2 text-start transition-colors duration-200 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#4E81FA] dark:hover:bg-white/[0.05]"
                        @click="emit('continue', item.id)">
                        <span class="min-w-0">
                            <span class="text-sm text-gray-500 dark:text-gray-400">Continue: </span>
                            <span class="font-semibold text-gray-900 dark:text-white"><bdi>{{ recentLabel(item) }}</bdi></span>
                        </span>
                        <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ when(item.at) }}</span>
                    </button>
                </li>
            </ul>
        </template>

    </div>
</template>
