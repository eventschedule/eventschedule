<script setup>
/**
 * What to do with the work, above its preview, in the free tools (the agenda maker and the flyer
 * maker): one primary action (Download PDF, Download PNG), then Share where the tool offers it,
 * then More, a menu of the rest. The parent does the work; this is the buttons and the menu.
 */
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

defineProps({
    // [{ id, label, hint? }]
    more: { type: Array, default: () => [] },
    primaryLabel: { type: String, default: 'Download PDF' },
    // Whether Share is drawn at all (the flyer maker draws it only where the system can share a file).
    share: { type: Boolean, default: true },
    busyShare: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    // Opens the menu upwards, for a bar at the foot of the screen.
    up: { type: Boolean, default: false },
    menuId: { type: String, default: 'am-more-menu' },
    menuLabel: { type: String, default: 'More ways to use the agenda' },
});

const emit = defineEmits(['primary', 'share', 'more']);

const open = ref(false);
const root = ref(null);

function toggle() {
    open.value = !open.value;
    if (open.value) {
        nextTick(() => root.value?.querySelector('[role="menuitem"]')?.focus());
    }
}

function pick(id) {
    open.value = false;
    emit('more', id);
}

function onKey(event) {
    const items = [...(root.value?.querySelectorAll('[role="menuitem"]') || [])];
    const i = items.indexOf(document.activeElement);
    if (event.key === 'Escape') {
        event.preventDefault();
        open.value = false;
        root.value?.querySelector('[aria-haspopup]')?.focus();
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        items[(i + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length]?.focus();
    } else if (event.key === 'Tab') {
        open.value = false;
    }
}

function outside(event) {
    if (open.value && root.value && !root.value.contains(event.target)) {
        open.value = false;
    }
}

onMounted(() => document.addEventListener('pointerdown', outside));
onBeforeUnmount(() => document.removeEventListener('pointerdown', outside));

const secondary = 'inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-gray-800 transition-all duration-200 hover:border-[#4E81FA] hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] disabled:cursor-wait disabled:opacity-60 dark:border-white/15 dark:bg-white/[0.06] dark:text-gray-100 dark:hover:text-white';
</script>

<template>
    <div ref="root" class="flex flex-wrap items-center gap-1.5 sm:gap-2">
        <button type="button" data-action="primary" :disabled="busy" :aria-busy="busy ? 'true' : 'false'"
            class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl bg-[#2f5fd0] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition-all duration-200 hover:bg-[#2552bd] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-70 dark:focus-visible:ring-offset-[#0a0a0f]"
            @click="emit('primary')">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
            {{ primaryLabel }}
        </button>
        <button v-if="share" type="button" data-action="share" :class="secondary" :disabled="busyShare" @click="emit('share')">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 1 0 0 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186 9.566-5.314m-9.566 7.5 9.566 5.314m0 0a2.25 2.25 0 1 0 3.935 2.186 2.25 2.25 0 0 0-3.935-2.186Zm0-12.814a2.25 2.25 0 1 0 3.933-2.185 2.25 2.25 0 0 0-3.933 2.185Z" /></svg>
            Share
        </button>
        <div class="relative">
            <button type="button" :class="secondary" aria-haspopup="menu" :aria-expanded="open ? 'true' : 'false'" :aria-controls="menuId" @click="toggle">
                More
                <svg :class="['h-4 w-4 transition-transform duration-200', open ? 'rotate-180' : '']" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
            </button>
            <div v-if="open" :id="menuId" role="menu" :aria-label="menuLabel"
                :class="['absolute end-0 z-30 w-72 rounded-xl border border-gray-200 bg-white p-1 shadow-xl dark:border-white/10 dark:bg-[#1b1b24]', up ? 'bottom-12' : 'top-12']"
                @keydown="onKey">
                <button v-for="item in more" :key="item.id" type="button" role="menuitem" :data-more="item.id"
                    class="flex min-h-[44px] w-full flex-col items-start justify-center rounded-lg px-3 py-2 text-start hover:bg-gray-100 focus:bg-gray-100 focus:outline-none dark:hover:bg-white/10 dark:focus:bg-white/10"
                    @click="pick(item.id)">
                    <span class="text-sm font-medium text-gray-900 dark:text-white">{{ item.label }}</span>
                    <span v-if="item.hint" class="text-xs text-gray-600 dark:text-gray-400">{{ item.hint }}</span>
                </button>
            </div>
        </div>
    </div>
</template>
