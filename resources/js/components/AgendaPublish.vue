<script setup>
/**
 * "Publish as a live event", beside the agenda maker's preview (AgendaMaker.vue). The only control
 * in the tool that sends anything: it posts the agenda (resources/js/agenda-maker/publish.js) and
 * the browser follows the address that comes back, to sign up or straight to the event form.
 *
 * The honeypot is the page's hidden `website` box (HoneypotUtils), sent by hand because nothing
 * here is a form.
 */
import { ref } from 'vue';
import { canPublish, publishAgenda } from '../agenda-maker/publish.js';

const props = defineProps({
    state: { type: Object, required: true },
});

const busy = ref(false);
const error = ref('');
const website = ref('');

function publishUrl() {
    return document.getElementById('event-agenda-maker')?.dataset.publishUrl || '/event-agenda-maker/publish';
}

async function publish() {
    if (busy.value) {
        return;
    }
    error.value = '';
    if (! canPublish(props.state)) {
        error.value = 'Give at least one item a name first, then publish.';

        return;
    }
    busy.value = true;
    try {
        window.location.assign(await publishAgenda(publishUrl(), props.state, website.value));
    } catch (e) {
        error.value = e.message;
        busy.value = false;
    }
}
</script>

<template>
    <section aria-labelledby="am-publish-title" class="rounded-3xl border border-blue-200 bg-gradient-to-br from-blue-50 via-white to-sky-50 p-5 shadow-sm dark:border-blue-400/25 dark:from-blue-500/[0.12] dark:via-white/[0.03] dark:to-sky-500/[0.08] sm:p-6">
        <h2 id="am-publish-title" class="text-lg font-bold text-gray-900 dark:text-white">Turn it into a live event page</h2>
        <p class="mt-1 text-sm text-gray-700 dark:text-gray-300">Creates a free event page people can follow; we'll copy your agenda in.</p>
        <button type="button" :disabled="busy" :aria-busy="busy ? 'true' : 'false'"
            class="group mt-4 inline-flex min-h-[52px] w-full items-center justify-center gap-2 rounded-2xl bg-gradient-to-r from-blue-600 to-sky-600 px-6 py-3 text-base font-semibold text-white shadow-lg shadow-blue-500/25 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-xl hover:shadow-blue-500/30 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-70 disabled:hover:translate-y-0 dark:focus-visible:ring-offset-[#0a0a0f] sm:w-auto"
            @click="publish">
            {{ busy ? 'Publishing...' : 'Publish as a live event' }}
            <svg v-if="! busy" aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
        </button>
        <p class="mt-3 text-xs leading-relaxed text-gray-600 dark:text-gray-400">This button sends your agenda to Event Schedule, where you sign up or log in to finish (free). Nothing else you do here leaves your browser.</p>
        <p v-if="error" role="alert" class="mt-3 text-sm font-medium text-red-700 dark:text-red-400">{{ error }}</p>
        <div style="display:none" aria-hidden="true">
            <input v-model="website" type="text" name="website" tabindex="-1" autocomplete="off">
        </div>
    </section>
</template>
