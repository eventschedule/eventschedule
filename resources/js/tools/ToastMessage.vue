<script setup>
/**
 * The message line of a free tool (./toast.js), at the foot of the screen, above the phone's bar
 * when there is one. The live region is always in the page; the message is written into it.
 */
defineProps({
    toast: { type: Object, default: null },
    bottom: { type: String, default: '1.25rem' },
});

const emit = defineEmits(['action', 'dismiss']);
</script>

<template>
    <div class="pointer-events-none fixed inset-x-0 z-[80] flex justify-center px-3" :style="{ bottom }">
        <div role="status" aria-live="polite" aria-atomic="true">
            <div v-if="toast" class="pointer-events-auto flex max-w-xl items-center gap-2 rounded-2xl bg-gray-900 py-1.5 pe-1.5 ps-4 text-sm text-white shadow-2xl dark:bg-white dark:text-gray-900">
                <span class="py-1.5">{{ toast.message }}</span>
                <button v-if="toast.action" type="button" data-toast-action class="min-h-[40px] shrink-0 rounded-xl px-3 font-semibold text-[#9bb8ff] hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#9bb8ff] dark:text-[#2f5fd0] dark:hover:bg-black/5" @click="emit('action')">{{ toast.action.label }}</button>
                <button type="button" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-white/70 hover:bg-white/10 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#9bb8ff] dark:text-gray-500 dark:hover:bg-black/5 dark:hover:text-gray-900" aria-label="Dismiss" @click="emit('dismiss')">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
        </div>
    </div>
</template>
