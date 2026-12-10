<script setup>
/**
 * "Publish as a live event" for the agenda maker (AgendaMaker.vue): a quiet line under the
 * preview, the same action in the preview's More menu and in the nudge after a first PDF (both
 * call `publish()`, exposed below). The only thing in the tool that sends anything: it posts the
 * agenda (resources/js/agenda-maker/publish.js) and the browser follows the address that comes
 * back, to sign up or straight to the event form. Creates a free event page people can follow;
 * we'll copy your agenda in.
 *
 * The honeypot is the page's hidden `website` box (HoneypotUtils), sent by hand because nothing
 * here is a form.
 */
import { ref } from 'vue';
import { canPublish, publishAgenda } from '../agenda-maker/publish.js';

const props = defineProps({
    state: { type: Object, required: true },
});

const emit = defineEmits(['say']);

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
        emit('say', error.value);

        return;
    }
    busy.value = true;
    emit('say', 'Publishing your agenda.');
    try {
        window.location.assign(await publishAgenda(publishUrl(), props.state, website.value));
    } catch (e) {
        error.value = e.message;
        emit('say', e.message);
        busy.value = false;
    }
}

defineExpose({ publish });
</script>

<template>
    <div>
        <p class="text-sm text-gray-600 dark:text-gray-400">
            Want guests to follow updates?
            <button type="button" :disabled="busy" :aria-busy="busy ? 'true' : 'false'" data-publish
                class="group inline-flex min-h-[44px] items-center gap-1 font-semibold text-[#2f5fd0] underline-offset-4 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] disabled:cursor-wait disabled:opacity-70 dark:text-[#9bb8ff]"
                title="Publish as a live event: sends this agenda to Event Schedule, where you sign up or log in to finish (free)."
                @click="publish">
                {{ busy ? 'Publishing...' : 'Publish it as a free event page' }}
                <svg v-if="! busy" aria-hidden="true" class="h-4 w-4 transition-transform group-hover:translate-x-0.5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
            </button>
        </p>
        <p v-if="error" role="alert" class="text-sm font-medium text-red-700 dark:text-red-400">{{ error }}</p>
        <div style="display:none" aria-hidden="true">
            <input v-model="website" type="text" name="website" tabindex="-1" autocomplete="off">
        </div>
    </div>
</template>
