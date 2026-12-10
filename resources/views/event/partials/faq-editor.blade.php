{{-- The FAQ row of the event form: a row of the About card (#event-about), on a first event and on
     every later one. The row and its body are the page's; what is in the body is the component
     resources/js/pages/event-edit/EventFaq.vue, and what the form itself reads of it (the list,
     whether the row is open) is resources/js/pages/event-faq-editor.js, a mixin of the form's Vue
     app. Its data is the island's `faq` (App\View\Events\FaqEditor), its look event/partials/
     faq-editor-styles. Every question and answer is the owner's text and reaches the page only
     through v-model, :value and v-text; every word of the page's own comes from faq.labels.

     The inputs of a closed question stay in the page (v-show), with their names, so Save posts the
     whole list in its order and the browser's own check can find a question that is missing.
     faqs_submitted is rendered by Vue: a page whose script never started posts no list, and the
     save leaves the questions as they are. --}}
<button type="button" class="event-row faq-row" id="event-faq" @click="faqRowToggle"
    :aria-expanded="faqOpen ? 'true' : 'false'" aria-controls="event-faq-body">
    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="event-row-icon" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 5.25h.008v.008H12v-.008Z" />
    </svg>
    <span class="event-row-title">{{ __('messages.faq') }}</span>
    <span class="event-row-summary" v-cloak v-show="! faqOpen" :class="{ 'is-empty': faqSummary.empty, 'is-warn': faqSummary.warn }"><bdi v-text="faqSummary.text"></bdi></span>
    <svg class="event-row-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
    </svg>
</button>
<div id="event-faq-body" class="event-row-body faq-body" v-show="faqOpen" style="display: none" v-cloak>
<event-faq :faq="faq" v-model:open="faqOpen" :in-person="isInPerson" :venue="selectedVenue" :venue-name="venueName"
    :online="isOnline" :ticket-mode="ticketMode" :event-name="event && event.name" @changed="markTabDirty('section-details')">
    <template v-slot:suggest="{ openPick }">
        {{-- Printed only where it applies: a first event below Enterprise is never shown the lock. --}}
        @if (($faqEditor['suggest'] ?? 'hidden') === 'on')
        <button type="button" class="event-link faq-suggest"
            :aria-expanded="faq.pick && faq.pick.kind === 'ai' ? 'true' : 'false'" :disabled="!! faq.pick && faq.pick.kind !== 'ai'"
            @click="openPick('ai')">
            <svg class="faq-spark" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.455 2.456L21.75 6l-1.036.259a3.375 3.375 0 00-2.455 2.456z"/></svg>
            <span v-text="faq.labels.suggest"></span>
        </button>
        @elseif (($faqEditor['suggest'] ?? 'hidden') === 'locked')
        <button type="button" class="event-link faq-suggest is-locked" @click.prevent="openUpgrade('upgrade-ai-details')">
            <svg class="faq-spark" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.455 2.456L21.75 6l-1.036.259a3.375 3.375 0 00-2.455 2.456z"/></svg>
            <span v-text="faq.labels.suggest"></span> <x-lock-badge tier="enterprise" />
        </button>
        @endif
    </template>
    <template v-slot:payoff>
    @if ($event->exists)
    <p class="faq-payoff" v-if="faq.hasAnswered">
        <x-link :href="$event->getGuestUrl($subdomain, null, true).'#gp-faq'" target="_blank">{{ __('messages.faq_see_on_page') }}</x-link>
    </p>
    @endif
    </template>
</event-faq>
</div>
