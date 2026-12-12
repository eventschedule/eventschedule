<template>

    <!-- Donations (Event::offersDonations()): on free registration they need a ticket, so the pane says how. -->
    <div class="mb-6" v-if="event.rsvp_enabled && isPro">
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ words.donations_need_tickets }}</p>
    </div>
    <!-- Disabled with tickets off ("Tickets elsewhere", "Not needed"): the row is hidden then, and a
         field nobody can see must never refuse the save. -->
    <fieldset class="mb-6" v-else-if="! event.rsvp_enabled" :disabled="! event.tickets_enabled">
        <!-- Below Pro the switch is locked on its way ON only: a schedule that left Pro can still switch donations off. -->
        <div class="flex items-center gap-3" :class="(isPro || event.donations_enabled) ? '' : 'opacity-60'">
            <label class="relative w-11 h-6 flex-shrink-0" :class="(isPro || event.donations_enabled) ? 'cursor-pointer' : 'cursor-not-allowed'">
                <input id="donations_enabled_checkbox" type="checkbox"
                    :checked="event.donations_enabled"
                    @change="event.donations_enabled = $event.target.checked"
                    :disabled="! isPro && ! event.donations_enabled"
                    class="sr-only peer">
                <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] transition-colors"></div>
                <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
            </label>
            <label for="donations_enabled_checkbox" class="text-sm font-medium text-gray-700 dark:text-gray-300" :class="(isPro || event.donations_enabled) ? 'cursor-pointer' : 'cursor-not-allowed'">
                {{ words.donations_toggle }}
            </label>
            <template v-if="! isPro"><span class="inline-flex items-center gap-1 rounded-full bg-gray-100 dark:bg-white/[0.06] border border-gray-200 dark:border-white/[0.08] px-2 py-0.5 text-[11px] font-medium text-gray-500 dark:text-gray-400 align-middle">
    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
    </svg>
    {{ words.pro }}
</span></template>
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 ms-14">{{ words.donations_help }}</p>
        <input type="hidden" name="donations_enabled" :value="event.donations_enabled ? 1 : 0">
        <input type="hidden" name="donation_custom" :value="event.donation_custom ? 1 : 0">

        <div v-if="event.donations_enabled" class="mt-3 ms-14 space-y-4">
            <div v-if="! donationGatewayOk" class="flex items-start gap-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3">
                <svg class="w-5 h-5 flex-shrink-0 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
                <p class="text-sm text-amber-800 dark:text-amber-200">
                    {{ words.donations_need_online_payment }}
                    <button type="button" class="event-link ms-2" @click="emit('open', 'payment')">{{ words.payment }}</button>
                </p>
            </div>
            <div>
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.donation_suggested_amounts }}</label>
                <div class="mt-1 grid grid-cols-3 gap-2 max-w-xs">
                    <input v-for="(amount, index) in event.donation_amounts" :key="'donation-' + index"
                        type="text" inputmode="decimal" name="donation_amounts[]"
                        v-model="event.donation_amounts[index]"
                        :placeholder="donationPlaceholders[index]"
                        :aria-label="words.donation_suggested_amounts + ' ' + (index + 1)"
                        class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-md shadow-sm">
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ words.donation_suggested_amounts_help }}</p>
                <ul v-if="errors.donation_amounts && errors.donation_amounts.length" class="text-sm text-red-600 dark:text-red-400 space-y-1 mt-2"><li v-for="(message, i) in errors.donation_amounts" :key="i">{{ message }}</li></ul>
            </div>
            <div class="flex items-center gap-3">
                <label class="relative w-11 h-6 flex-shrink-0 cursor-pointer">
                    <input id="donation_custom_checkbox" type="checkbox" :checked="event.donation_custom" @change="event.donation_custom = $event.target.checked" class="sr-only peer">
                    <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] transition-colors"></div>
                    <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
                </label>
                <label for="donation_custom_checkbox" class="text-sm text-gray-700 dark:text-gray-300 cursor-pointer">{{ words.donation_custom }}</label>
            </div>
            <div class="max-w-md">
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="donation_line">{{ words.donation_line }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
                <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full" dir="auto" autocomplete="off" id="donation_line" name="donation_line" type="text" maxlength="120"
                    v-model="event.donation_line" :placeholder="words.donation_line_placeholder">
                <ul v-if="errors.donation_line && errors.donation_line.length" class="text-sm text-red-600 dark:text-red-400 space-y-1 mt-2"><li v-for="(message, i) in errors.donation_line" :key="i">{{ message }}</li></ul>
            </div>
        </div>
    </fieldset>

    <!-- Phone Number -->
    <div class="mb-6">
        <div class="flex items-center gap-3">
            <label class="relative w-11 h-6 cursor-pointer flex-shrink-0">
                <input id="ask_phone_checkbox" type="checkbox"
                    v-model="event.ask_phone"
                    class="sr-only peer"
                    @change="event.ask_phone || (event.require_phone = false, event.country_code_phone = false)">
                <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] transition-colors"></div>
                <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
            </label>
            <label for="ask_phone_checkbox" class="text-sm font-medium text-gray-700 dark:text-gray-300 cursor-pointer">
                {{ words.ask_for_phone_number }}
            </label>
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 ms-14">{{ words.ask_for_phone_number_help }}</p>
        <div class="flex items-center gap-4 mt-2 ms-14" v-if="event.ask_phone">
            <div class="flex items-center">
                <input type="checkbox" v-model="event.require_phone" id="require_phone_checkbox" class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                <label for="require_phone_checkbox" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">{{ words.field_required }}</label>
            </div>
            <div class="flex items-center">
                <input type="checkbox" v-model="event.country_code_phone" id="country_code_phone_checkbox" class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                <label for="country_code_phone_checkbox" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">{{ words.country_code }}</label>
            </div>
        </div>
        <input type="hidden" name="ask_phone" :value="event.ask_phone ? 1 : 0">
        <input type="hidden" name="require_phone" :value="event.require_phone ? 1 : 0">
        <input type="hidden" name="country_code_phone" :value="event.country_code_phone ? 1 : 0">
    </div>

    <!-- Event-level Custom Fields -->
    <template v-if="isPro">
    <div class="mb-6">
        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.custom_fields_per_order }}</label>
        <p class="event-hint mb-3">{{ words.order_fields_help }}</p>

        <div v-if="eventCustomFields && Object.keys(eventCustomFields).length > 0" id="event-custom-fields-sortable">
            <div v-for="(field, fieldKey) in eventCustomFields" :key="fieldKey" :data-event-field-key="fieldKey" class="mt-2 p-3 border border-gray-200 dark:border-gray-600 rounded-lg flex items-start gap-2">
                <div v-show="Object.keys(eventCustomFields).length > 1" class="custom-field-drag-handle cursor-grab text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 flex-shrink-0 mt-1">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                        <path d="M7 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/>
                    </svg>
                </div>
                <div class="flex-1 min-w-0">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <div>
                        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.field_name }}</label>
                        <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full text-sm" dir="auto" autocomplete="off" type="text" v-model="field.name" v-bind:required="event.tickets_enabled || event.rsvp_enabled" v-bind:class="{ 'border-red-500': formSubmitAttempted && !field.name }">
                        <p v-if="formSubmitAttempted && !field.name" class="mt-1 text-xs text-red-600">{{ words.field_name_required }}</p>
                    </div>
                    <div>
                        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.field_type }}</label>
                        <select v-model="field.type" class="mt-1 block w-full text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                            <option value="string">{{ words.type_string }}</option>
                            <option value="multiline_string">{{ words.type_multiline_string }}</option>
                            <option value="switch">{{ words.type_switch }}</option>
                            <option value="date">{{ words.type_date }}</option>
                            <option value="dropdown">{{ words.type_dropdown }}</option>
                            <option value="multiselect">{{ words.type_multiselect }}</option>
                        </select>
                    </div>
                </div>
                <div class="mt-2" v-if="englishName">
                    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.english_name }}</label>
                    <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full text-sm" dir="auto" autocomplete="off" type="text" v-model="field.name_en" :placeholder="words.auto_translated_placeholder">
                </div>
                <div class="mt-2" v-if="field.type === 'dropdown' || field.type === 'multiselect'">
                    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.field_options }}</label>
                    <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full text-sm" dir="auto" autocomplete="off" type="text" v-model="field.options" :placeholder="words.options_placeholder">
                </div>
                <div class="mt-2 flex items-center justify-between">
                    <div class="flex items-center">
                        <input type="checkbox" v-model="field.required" :id="`event_field_required_${fieldKey}`" class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                        <label :for="`event_field_required_${fieldKey}`" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">{{ words.field_required }}</label>
                    </div>
                    <button type="button" @click="removeEventCustomField(fieldKey)" class="text-red-600 hover:text-red-800 dark:text-red-400 text-sm">
                        {{ words.remove }}
                    </button>
                </div>
                </div>
            </div>
        </div>
        <input type="hidden" name="custom_fields" :value="JSON.stringify(eventCustomFields || {})">
        <button type="button" @click="addEventCustomField" class="mt-2 text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)]" v-if="getEventCustomFieldCount() < 10">
            + {{ words.add_field }}
        </button>
    </div>
    </template>
    <template v-else><slot name="upgrade"></slot></template>

    <!-- Individual Tickets -->
    <!-- Free on free registration (no money is taken), Pro with tickets, which is the
         rule SaveEvent applies. Below Pro with tickets the control carries
         its own lock: disabled rather than hidden, so a free organizer can see the
         feature exists instead of turning it on and watching saveEvent() silently scrub
         it back off. One a lapsed Pro event already sells with is kept, as the server
         keeps it (individualTicketsOn). -->
    <!-- A pass is one redeemable unit per order, so SaveEvent turns this
         off whenever a ticket type is a pass. While one is, the switch is drawn off and
         locked with the reason under it, and posts 0; the stored choice is left alone
         (not v-model), so taking the pass off again shows it as it was. -->
    <div class="mb-6">
        <div class="flex items-center gap-3" :class="(!individualTicketsPlanLocked && !hasPassTicket) ? '' : 'opacity-60'">
            <label class="relative w-11 h-6 flex-shrink-0" :class="(!individualTicketsPlanLocked && !hasPassTicket) ? 'cursor-pointer' : 'cursor-not-allowed'">
                <input id="individual_tickets_checkbox" type="checkbox"
                    :checked="individualTicketsOn"
                    @change="event.individual_tickets = $event.target.checked"
                    :disabled="individualTicketsPlanLocked || hasPassTicket"
                    class="sr-only peer">
                <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] transition-colors"></div>
                <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
            </label>
            <label for="individual_tickets_checkbox" class="text-sm font-medium text-gray-700 dark:text-gray-300" :class="(!individualTicketsPlanLocked && !hasPassTicket) ? 'cursor-pointer' : 'cursor-not-allowed'">
                {{ words.individual_tickets }}
            </label>
            <template v-if="individualTicketsPlanLocked"><span class="inline-flex items-center gap-1 rounded-full bg-gray-100 dark:bg-white/[0.06] border border-gray-200 dark:border-white/[0.08] px-2 py-0.5 text-[11px] font-medium text-gray-500 dark:text-gray-400 align-middle">
    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
    </svg>
    {{ words.pro }}
</span></template>
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 ms-14">{{ words.individual_tickets_description }}</p>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 ms-14" v-if="hasPassTicket" data-individual-tickets-pass-note>{{ words.individual_tickets_off_for_passes }}</p>
        <p class="text-xs mt-1 ms-14" v-if="individualTicketsPlanLocked">
            <button type="button" data-modal-open="upgrade-tickets" class="font-medium text-[var(--brand-blue)] hover:underline">{{ words.ticket_see_pro }}</button>
        </p>
        <input type="hidden" name="individual_tickets" :value="individualTicketsOn ? 1 : 0">

        <!-- Individual Ticket Fields sub-toggle -->
        <div v-show="individualTicketsOn" class="mt-3 ms-14">
            <div class="flex items-center gap-3">
                <label class="relative w-11 h-6 cursor-pointer flex-shrink-0">
                    <input id="individual_ticket_fields_checkbox" type="checkbox"
                        v-model="event.individual_ticket_fields"
                        class="sr-only peer">
                    <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] transition-colors"></div>
                    <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
                </label>
                <label for="individual_ticket_fields_checkbox" class="text-sm font-medium text-gray-700 dark:text-gray-300 cursor-pointer">
                    {{ words.individual_ticket_fields }}
                </label>
            </div>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 ms-14">{{ words.individual_ticket_fields_description }}</p>
            <input type="hidden" name="individual_ticket_fields" :value="event.individual_ticket_fields ? 1 : 0">
        </div>
    </div>

    <div class="mb-6" v-show="event.tickets_enabled">
        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="terms_url">{{ words.terms_url }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
        <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full" dir="auto" autocomplete="off" id="terms_url" name="terms_url" type="url"
            v-model="event.terms_url">
        <ul v-if="errors.terms_url && errors.terms_url.length" class="text-sm text-red-600 dark:text-red-400 space-y-1 mt-2"><li v-for="(message, i) in errors.terms_url" :key="i">{{ message }}</li></ul>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ words.terms_url_help }}
        </p>
    </div>

    <div class="mb-6">
        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="ticket_notes" v-show="event.tickets_enabled">{{ words.ticket_notes }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="ticket_notes" v-show="!event.tickets_enabled">{{ words.registration_notes }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
        <textarea id="ticket_notes" name="ticket_notes" v-model="event.ticket_notes" rows="4" :data-content-dir="contentDir"
            class="html-editor mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"></textarea>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ words.ticket_notes_help }}</p>
        <a :href="variablesUrl" class="text-blue-600 dark:text-[var(--brand-blue)] hover:underline text-sm mt-1 inline-block" target="_blank" rel="noopener noreferrer">
            {{ words.show_available_variables }}
            <svg class="ms-1 h-3 w-3 flex-shrink-0 inline" viewBox="0 0 20 20" fill="currentColor" stroke="currentColor" stroke-width="0.5" aria-hidden="true">
                <path fill-rule="evenodd" d="M4.25 5.5a.75.75 0 00-.75.75v8.5c0 .414.336.75.75.75h8.5a.75.75 0 00.75-.75v-4a.75.75 0 011.5 0v4A2.25 2.25 0 0112.75 17h-8.5A2.25 2.25 0 012 14.75v-8.5A2.25 2.25 0 014.25 4h5a.75.75 0 010 1.5h-5zm7.25-.75a.75.75 0 01.75-.75h3.5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0V6.31l-5.47 5.47a.75.75 0 01-1.06-1.06l5.47-5.47H12.25a.75.75 0 01-.75-.75z" clip-rule="evenodd" />
            </svg>
        </a>
    </div>
</template>

<script setup>
// The Tickets tab's Checkout row (titled Registration form on free registration): what a buyer
// is asked and told. Moved from event/edit and the form's script (Tickets step 2 of stage B).
// The event's fields and the per-order questions are the form's: the row's summary, the presets
// and the save read them, so the event is edited in place and the questions come back through
// v-model (they are replaced whole, as the form did, to keep their order).
import { computed, onMounted, onUpdated } from 'vue';

const props = defineProps({
    event: { type: Object, required: true },
    isPro: { type: Boolean, default: false },
    formSubmitAttempted: { type: Boolean, default: false },
    individualTicketsOn: { type: Boolean, default: false },
    individualTicketsPlanLocked: { type: Boolean, default: false },
    hasPassTicket: { type: Boolean, default: false },
    setup: { type: Object, required: true },
});

const eventCustomFields = defineModel('eventCustomFields', { type: [Object, Array] });

// The form opens another row of the tab (the Payment row, from the donations' gateway note).
const emit = defineEmits(['open']);

const words = props.setup.words;
const errors = props.setup.errors;
const englishName = props.setup.englishName;
const contentDir = props.setup.contentDir;
const variablesUrl = props.setup.variablesUrl;

// Donations are paid only through a gateway that charges the whole order online
// (Event::DONATION_GATEWAYS).
const donationGatewayOk = computed(() => {
    return props.setup.donationGateways.indexOf(props.event.payment_method) !== -1;
});
// The amounts checkout offers when none are typed, for the currency chosen on this page.
const donationPlaceholders = computed(() => {
    const defaults = props.setup.defaultDonationAmounts;
    return defaults[String(props.event.ticket_currency_code || 'USD').toUpperCase()] || defaults.USD;
});

function getNextAvailableEventFieldIndex() {
    const usedIndices = Object.values(eventCustomFields.value || {}).map(f => f.index).filter(i => i);
    for (let i = 1; i <= 10; i++) {
      if (!usedIndices.includes(i)) {
        return i;
      }
    }
    return null;
}
function addEventCustomField() {
    const fieldCount = Object.keys(eventCustomFields.value || {}).length;
    if (fieldCount >= 10) return;
    const fieldKey = 'field' + Date.now();
    const fieldIndex = getNextAvailableEventFieldIndex();
    eventCustomFields.value = {
      ...eventCustomFields.value,
      [fieldKey]: { name: '', name_en: '', type: 'string', required: false, index: fieldIndex }
    };
}
function removeEventCustomField(fieldKey) {
    const newFields = { ...eventCustomFields.value };
    delete newFields[fieldKey];
    eventCustomFields.value = newFields;
}
function getEventCustomFieldCount() {
    return Object.keys(eventCustomFields.value || {}).length;
}

function reorderEventCustomFields(container) {
    const items = container.querySelectorAll('[data-event-field-key]');
    const newFields = {};
    items.forEach(item => {
      const key = item.dataset.eventFieldKey;
      if (eventCustomFields.value[key]) {
        newFields[key] = eventCustomFields.value[key];
      }
    });
    eventCustomFields.value = newFields;
}

// The questions' drag handles (Sortable): the form set this up after each of its own redraws,
// which no longer include this row's.
function initEventFieldsSortable() {
    if (typeof Sortable === 'undefined') return;

    const eventFieldsContainer = document.querySelector('#event-custom-fields-sortable');
    if (eventFieldsContainer && !eventFieldsContainer._sortableInitialized) {
      Sortable.create(eventFieldsContainer, {
        handle: '.custom-field-drag-handle',
        animation: 150,
        ghostClass: 'opacity-50',
        onEnd: () => reorderEventCustomFields(eventFieldsContainer),
      });
      eventFieldsContainer._sortableInitialized = true;
    }
}

onMounted(() => initEventFieldsSortable());
onUpdated(() => initEventFieldsSortable());
</script>
