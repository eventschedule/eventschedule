<script setup>
/**
 * "Publish as a live event" for a free tool: a quiet line under the preview ("Want people to find
 * it online? Publish it as a free event page"), and the same action from the tool's More menu and
 * its nudge after a first download, which call `publish()` (exposed below). The only control in
 * the tool that sends anything: `publish` is the tool's own sender (it posts the work and answers
 * with the address to go to, through resources/js/tools/handoff.js), and the browser follows that
 * address, to sign up or straight to the event form. `check` answers what is missing before there
 * is anything to publish, or an empty string. `lead` says what pressing it makes, `note` what it
 * sends; both are on the button for anyone who points at it or reads it with a screen reader.
 *
 * The honeypot is the line's hidden `website` box (HoneypotUtils), sent by hand because nothing
 * here is a form. The flyer maker uses it; the agenda maker's AgendaPublish.vue is the same line.
 */
import { ref } from 'vue';

const props = defineProps({
    lead: { type: String, required: true },
    note: { type: String, required: true },
    check: { type: Function, required: true },
    publish: { type: Function, required: true },
    prompt: { type: String, default: 'Want people to find it online?' },
});

const emit = defineEmits(['say']);

const busy = ref(false);
const error = ref('');
const website = ref('');

async function publish() {
    if (busy.value) {
        return;
    }
    error.value = props.check();
    if (error.value) {
        emit('say', error.value);

        return;
    }
    busy.value = true;
    emit('say', 'Publishing your event.');
    try {
        window.location.assign(await props.publish(website.value));
    } catch (e) {
        error.value = e.message;
        emit('say', e.message);
        busy.value = false;
    }
}

defineExpose({ publish, busy });
</script>

<template>
    <div>
        <p class="text-sm text-gray-600 dark:text-gray-400">
            {{ prompt }}
            <button type="button" :disabled="busy" :aria-busy="busy ? 'true' : 'false'" data-publish
                class="group inline-flex min-h-[44px] items-center gap-1 font-semibold text-[#2f5fd0] underline-offset-4 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] disabled:cursor-wait disabled:opacity-70 dark:text-[#9bb8ff]"
                :title="`Publish as a live event. ${lead} ${note}`"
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
