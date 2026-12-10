<script setup>
/**
 * "Publish as a live event", the panel a free tool shows beside its preview: the only control in
 * the tool that sends anything. `publish` is the tool's own sender (it posts the work and answers
 * with the address to go to, through resources/js/tools/handoff.js), and the browser follows that
 * address, to sign up or straight to the event form. `check` answers what is missing before there
 * is anything to publish, or an empty string.
 *
 * The honeypot is the panel's hidden `website` box (HoneypotUtils), sent by hand because nothing
 * here is a form. The flyer maker uses it; the agenda maker's AgendaPublish.vue is the same panel.
 */
import { ref } from 'vue';

const props = defineProps({
    lead: { type: String, required: true },
    note: { type: String, required: true },
    check: { type: Function, required: true },
    publish: { type: Function, required: true },
    titleId: { type: String, default: 'publish-title' },
});

const busy = ref(false);
const error = ref('');
const website = ref('');

async function press() {
    if (busy.value) {
        return;
    }
    error.value = props.check();
    if (error.value) {
        return;
    }
    busy.value = true;
    try {
        window.location.assign(await props.publish(website.value));
    } catch (e) {
        error.value = e.message;
        busy.value = false;
    }
}
</script>

<template>
    <section :aria-labelledby="titleId" class="rounded-3xl border border-blue-200 bg-gradient-to-br from-blue-50 via-white to-sky-50 p-5 shadow-sm dark:border-blue-400/25 dark:from-blue-500/[0.12] dark:via-white/[0.03] dark:to-sky-500/[0.08] sm:p-6">
        <h2 :id="titleId" class="text-lg font-bold text-gray-900 dark:text-white">Turn it into a live event page</h2>
        <p class="mt-1 text-sm text-gray-700 dark:text-gray-300">{{ lead }}</p>
        <button type="button" :disabled="busy" :aria-busy="busy ? 'true' : 'false'"
            class="group mt-4 inline-flex min-h-[52px] w-full items-center justify-center gap-2 rounded-2xl bg-gradient-to-r from-blue-600 to-sky-600 px-6 py-3 text-base font-semibold text-white shadow-lg shadow-blue-500/25 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-xl hover:shadow-blue-500/30 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-70 disabled:hover:translate-y-0 dark:focus-visible:ring-offset-[#0a0a0f] sm:w-auto"
            @click="press">
            {{ busy ? 'Publishing...' : 'Publish as a live event' }}
            <svg v-if="! busy" aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
        </button>
        <p class="mt-3 text-xs leading-relaxed text-gray-600 dark:text-gray-400">{{ note }}</p>
        <p v-if="error" role="alert" class="mt-3 text-sm font-medium text-red-700 dark:text-red-400">{{ error }}</p>
        <div style="display:none" aria-hidden="true">
            <input v-model="website" type="text" name="website" tabindex="-1" autocomplete="off">
        </div>
    </section>
</template>
