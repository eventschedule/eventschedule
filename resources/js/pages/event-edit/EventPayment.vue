<template>

<!-- No payment method configured at all. The selector below is skipped
     entirely in that case, so the whole tab used to be a currency
     dropdown and a text-xs link, and the event would save, publish and
     take no money. That was survivable while selling was Pro-only; the
     free plan sends a much larger cohort down this exact path, so the
     setup step has to be first-class.

     Opens in a new tab deliberately: this form is unsaved. -->
<!-- Said once (the 2026-11 review): while the amber band above the ticket types
     says it, this pane drops its own heading and keeps the how, and its button is
     outlined, because the save bar's Save is the form's one solid blue button.
     No icon chip. -->
<div v-if="notice === 'connect'" class="mb-6 ap-card rounded-xl p-6" v-show="event.tickets_enabled">
    <h3 class="text-base font-semibold text-gray-900 dark:text-gray-100"
        v-show="! (ticketChoice === 'tickets' && anyTicketPriced && paymentWarning && ! ticketsNeedPro)">{{ words.connect_stripe_to_get_paid }}</h3>
    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ words.connect_stripe_to_get_paid_body }}</p>
    <div class="mt-4 flex flex-wrap items-center gap-3">
        <a :href="manageUrl" class="ap-btn ap-secondary-btn inline-flex items-center justify-center px-4 py-3 border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-xl font-semibold text-base text-gray-900 dark:text-gray-100 transition-all duration-200 focus:outline-none" target="_blank" rel="noopener">
            {{ words.connect_stripe }}
        </a>
        <span class="text-sm text-gray-500 dark:text-gray-400">{{ words.connect_stripe_reload_hint }}</span>
    </div>
</div>
<!-- Stripe onboarding is asynchronous, so this window is real and had no UI
     anywhere in the panel. -->
<div v-else-if="notice === 'verifying'" class="mb-6 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3 flex items-start gap-2" v-show="event.tickets_enabled">
    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
    <div class="text-sm text-amber-800 dark:text-amber-200">{{ words.stripe_verifying }}</div>
</div>
<!-- Connected, but not to anything that can take money in this currency. The
     nudge above is Stripe-specific and would be actively wrong advice here:
     on the selfhost installs this case is commonest on, Stripe is precisely
     what is unavailable. Naming the currency instead points at the fix. -->
<div v-else-if="notice === 'currency'" class="mb-6 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3 flex items-start gap-2" v-show="event.tickets_enabled">
    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
    <div class="text-sm text-amber-800 dark:text-amber-200">
        <!-- The currency is the event's own text: it is in these words as data (TicketPaymentEditor),
             and a template compiled at build time draws it as text. -->
        <div class="font-semibold">{{ words.no_payment_method_for_currency }}</div>
        <p class="mt-1">{{ words.no_payment_method_for_currency_body }}</p>
    </div>
</div>

<!-- PayPal in test mode, which has nowhere else to announce itself.
     Payfast puts its warning on the interstitial it renders before
     redirecting; PayPal is a plain redirect, so the only signal an
     owner gets is the suffix in the dropdown below - and a forgotten
     toggle sells tickets that look entirely normal and take no money.
     Worth more here than for Payfast, because PayPal's sandbox is a
     separate API host AND a separate set of credentials, so it is
     easier to leave switched on by accident.

     v-show on the Vue model rather than a server-side branch on the
     stored method: the owner can pick PayPal without reloading. -->
<div v-if="paypalSandbox" class="mb-6 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3 flex items-start gap-2"
     v-show="event.tickets_enabled && event.payment_method === 'paypal'">
    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
    <div class="text-sm text-amber-800 dark:text-amber-200">{{ words.paypal_test_mode_warning }}</div>
</div>

<!-- Razorpay with Test Mode keys, for the reason above: a plain redirect,
     so the dropdown's "(Test mode)" suffix is all an owner would
     otherwise see. Razorpay has no sandbox switch to forget; the key
     itself decides (rzp_test_), so the way out is entering the live
     keys. -->
<div v-if="razorpayTest" class="mb-6 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3 flex items-start gap-2"
     v-show="event.tickets_enabled && event.payment_method === 'razorpay'">
    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
    <div class="text-sm text-amber-800 dark:text-amber-200">{{ words.razorpay_test_mode_warning }}</div>
</div>

<div class="mb-6" v-if="showMethod">
    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="payment_method">{{ words.payment_method }}</label>
    <select id="payment_method" name="payment_method" v-model="event.payment_method" :required="event.tickets_enabled"
        class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
        <!-- Ordered by config('payments.gateways'), and filtered to what this owner has
             connected and what can settle this event's currency. A gateway that cannot
             take the currency is omitted rather than shown and then rejected.

             The label can carry owner-typed text (a Payfast merchant id, an
             API-sourced company name): it is data here (TicketPaymentEditor), drawn as
             text by a template compiled at build time, never compiled itself. -->
        <option v-for="option in methods" :key="option.value" :value="option.value">{{ option.label }}</option>
        <!-- The SAVED method stays visible even when no longer offerable (currency
             changed after saving, gateway disconnected). Without this the select
             rendered blank, a blank select posts nothing, and the stale value silently
             survived every save - the state that let a USD event keep charging through
             Payfast. Showing it lets the owner see and fix it; checkout guards remain
             the authority either way. -->
        <option v-if="stored" :value="stored.value">{{ stored.label }} - {{ words.payment_method_unavailable }}</option>
    </select>
    <div class="text-xs pt-1">
        <a :href="manageUrl" class="text-blue-600 dark:text-[var(--brand-blue)] hover:underline inline-flex items-center" target="_blank" rel="noopener noreferrer">
            <span class="whitespace-normal">{{ words.manage_payment_methods }}</span>
            <svg class="ms-1 h-3 w-3 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor" stroke="currentColor" stroke-width="0.5" aria-hidden="true">
                <path fill-rule="evenodd" d="M4.25 5.5a.75.75 0 00-.75.75v8.5c0 .414.336.75.75.75h8.5a.75.75 0 00.75-.75v-4a.75.75 0 011.5 0v4A2.25 2.25 0 0112.75 17h-8.5A2.25 2.25 0 012 14.75v-8.5A2.25 2.25 0 014.25 4h5a.75.75 0 010 1.5h-5zm7.25-.75a.75.75 0 01.75-.75h3.5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0V6.31l-5.47 5.47a.75.75 0 01-1.06-1.06l5.47-5.47H12.25a.75.75 0 01-.75-.75z" clip-rule="evenodd" />
            </svg>
        </a>
    </div>
</div>

<div class="mb-6">
    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="ticket_currency_code">{{ words.currency }}</label>
    <select id="ticket_currency_code" name="ticket_currency_code" v-model="event.ticket_currency_code" :required="event.tickets_enabled" data-searchable :disabled="currencyLocked"
        class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
        <template v-for="(currency, index) in currencies" :key="currency.value">
        <option v-if="index == 2" disabled>──────────</option>
        <option :value="currency.value">
            {{ currency.value }} - {{ currency.label }}
        </option>
        </template>
    </select>
    <p v-if="currencyLocked && ! (errors.ticket_currency_code && errors.ticket_currency_code.length)" class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ words.currency_locked_after_sales }}</p>
    <ul v-if="errors.ticket_currency_code && errors.ticket_currency_code.length" class="text-sm text-red-600 dark:text-red-400 space-y-1 mt-2"><li v-for="(message, i) in errors.ticket_currency_code" :key="i">{{ message }}</li></ul>
    <div v-if="! connected" class="text-xs pt-1">
        <a :href="manageUrl" class="text-blue-600 dark:text-[var(--brand-blue)] hover:underline inline-flex items-center" target="_blank" rel="noopener noreferrer">
            <span class="whitespace-normal">{{ words.manage_payment_methods }}</span>
            <svg class="ms-1 h-3 w-3 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor" stroke="currentColor" stroke-width="0.5" aria-hidden="true">
                <path fill-rule="evenodd" d="M4.25 5.5a.75.75 0 00-.75.75v8.5c0 .414.336.75.75.75h8.5a.75.75 0 00.75-.75v-4a.75.75 0 011.5 0v4A2.25 2.25 0 0112.75 17h-8.5A2.25 2.25 0 012 14.75v-8.5A2.25 2.25 0 014.25 4h5a.75.75 0 010 1.5h-5zm7.25-.75a.75.75 0 01.75-.75h3.5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0V6.31l-5.47 5.47a.75.75 0 01-1.06-1.06l5.47-5.47H12.25a.75.75 0 01-.75-.75z" clip-rule="evenodd" />
            </svg>
        </a>
    </div>
</div>

<div class="mb-6" v-show="capabilities[event.payment_method]?.payment_instructions">
    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="payment_instructions">{{ words.payment_instructions }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
    <textarea id="payment_instructions" name="payment_instructions" v-model="event.payment_instructions" rows="4" :data-content-dir="contentDir"
        class="html-editor mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"></textarea>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ words.payment_instructions_help }}</p>
</div>

<!-- Installments. Event-level and here rather than per ticket row: the
     split is computed on the post-discount ORDER total, so a per-ticket
     flag would have states that silently do nothing (on for one ticket
     and off for another, buyer picks both, option vanishes). This is
     also where an organizer already is when thinking about how they get
     paid. Stripe only - nothing else can charge a saved card. -->
<div class="mb-6" v-show="capabilities[event.payment_method]?.installments">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <label for="installments_enabled" class="text-sm font-medium text-gray-700 dark:text-gray-300 flex items-center gap-2">
                {{ words.installments_label }}
                    <span v-if="! isPro" class="inline-flex items-center gap-1 rounded-full bg-gray-100 dark:bg-white/[0.06] border border-gray-200 dark:border-white/[0.08] px-2 py-0.5 text-[11px] font-medium text-gray-500 dark:text-gray-400 align-middle">
                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                        </svg>
                        {{ words.pro }}
                    </span>
            </label>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ words.installments_help }}</p>
        </div>
        <button type="button" role="switch" id="installments_enabled"
            :aria-checked="event.installments_enabled ? 'true' : 'false'"
            :disabled="!isPro && !event.installments_enabled"
            @click="(isPro || event.installments_enabled) && (event.installments_enabled = !event.installments_enabled)"
            :class="[event.installments_enabled ? 'bg-[var(--brand-button-bg)]' : 'bg-gray-200 dark:bg-gray-700', (!isPro && !event.installments_enabled) ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer']"
            class="relative inline-flex h-6 w-11 flex-shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800">
            <span aria-hidden="true" :class="event.installments_enabled ? 'translate-x-5 rtl:-translate-x-5' : 'translate-x-0'"
                class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200"></span>
        </button>
    </div>

    <!-- The v-else is load-bearing: with only the v-if inputs, switching
         the toggle OFF posts nothing at all and the stored values
         survive the save. Same idiom as the pass block. -->
    <template v-if="event.installments_enabled">
        <input type="hidden" name="installments_enabled" value="1">
    </template>
    <input v-else type="hidden" name="installments_enabled" value="0">

    <div v-if="event.installments_enabled" class="mt-4 pl-1 border-l-2 border-gray-100 dark:border-gray-700">
        <div class="pl-4 grid grid-cols-1 min-[900px]:grid-cols-3 gap-4">
            <div>
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="installment_count">{{ words.installment_count }}</label>
                <select id="installment_count" name="installment_count" v-model.number="event.installment_count"
                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                    <option v-for="n in [2,3,4,5,6,8,10,12]" :key="n" :value="n">{{ n }}</option>
                </select>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ words.installment_count_help }}</p>
            </div>
            <div>
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="installment_final_days_before">{{ words.installment_final_days_before }}</label>
                <input id="installment_final_days_before" name="installment_final_days_before" type="number" min="7" max="365"
                    v-model.number="event.installment_final_days_before"
                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" />
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ words.installment_final_days_before_help }}</p>
            </div>
            <div>
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="installment_min_order_amount">{{ words.installment_min_order_amount }}</label>
                <input id="installment_min_order_amount" name="installment_min_order_amount" type="number" min="0" step="0.01"
                    v-model="event.installment_min_order_amount"
                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" />
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ words.installment_min_order_amount_help }}</p>
            </div>
        </div>

        <!-- Live preview rather than a save-time validation error. By the
             time a validation message fires the organizer has already
             made their choices; this tells them, while they are choosing,
             that four monthly payments on a November event sold in August
             would land the last one after the doors open. -->
        <div class="pl-4 mt-4">
            <div v-if="installmentPreviewFits === false" class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3 flex items-start gap-2">
                <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
                <div class="text-sm text-amber-800 dark:text-amber-200">{{ installmentPreviewText }}</div>
            </div>
            <p v-else-if="installmentPreviewText" class="text-sm text-gray-600 dark:text-gray-400">{{ installmentPreviewText }}</p>
        </div>
    </div>
</div>
</template>

<script setup>
// The Tickets tab's Payment row: how the money is taken (the method, the currency, the
// instructions, installments), and what the row says when it cannot be. Moved from event/edit and
// the form's script (Tickets step 3 of stage B). The event's fields are the form's: the row's
// summary, the presets and the save read them, so the event is edited in place. What the owner
// has connected is the server's (App\View\Events\TicketPaymentEditor).
import { computed } from 'vue';

const props = defineProps({
    event: { type: Object, required: true },
    isPro: { type: Boolean, default: false },
    ticketChoice: { type: String, default: null },
    anyTicketPriced: { type: Boolean, default: false },
    paymentWarning: { type: String, default: null },
    ticketsNeedPro: { type: Boolean, default: false },
    currencies: { type: Array, required: true },
    setup: { type: Object, required: true },
});

const words = props.setup.words;
const errors = props.setup.errors;
const notice = props.setup.notice;
const paypalSandbox = props.setup.paypalSandbox;
const razorpayTest = props.setup.razorpayTest;
const showMethod = props.setup.showMethod;
const methods = props.setup.methods;
const stored = props.setup.stored;
const connected = props.setup.connected;
const currencyLocked = props.setup.currencyLocked;
const contentDir = props.setup.contentDir;
const manageUrl = props.setup.manageUrl;
// What each gateway can do, keyed by payment_method, so the row gates on capability instead of
// naming gateways (it was the form's gatewayCapabilities).
const capabilities = props.setup.capabilities;

/**
 * Does the payment schedule finish with enough runway before the event?
 *
 * Returns null when there is nothing to judge (no start date yet), true when it fits and
 * false when the last payment would land too late. Mirrors
 * InstallmentService::scheduleFitsBeforeEvent(); the server re-checks regardless, since the
 * API and the importers never see this form.
 */
const installmentSchedulePreview = computed(() => {
    if (! props.event.installments_enabled || ! props.event.starts_at) return null;

    const count = parseInt(props.event.installment_count) || 0;
    if (count < 2) return null;

    const start = new Date(props.event.starts_at.replace(' ', 'T') + 'Z');
    if (isNaN(start.getTime())) return null;

    // Month-end clamping, matching addMonthsNoOverflow: 31 Jan + 1 month is 28 Feb, and the
    // step is always measured from the original day so it does not accumulate drift.
    const today = new Date();
    const addMonths = (d, n) => {
      const day = d.getUTCDate();
      const target = new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + n, 1));
      const lastDay = new Date(Date.UTC(target.getUTCFullYear(), target.getUTCMonth() + 1, 0)).getUTCDate();
      target.setUTCDate(Math.min(day, lastDay));
      return target;
    };

    const last = addMonths(today, count - 1);
    const days = Math.max(7, parseInt(props.event.installment_final_days_before) || 14);
    const deadline = new Date(start.getTime() - days * 86400000);

    return { last: last, deadline: deadline, fits: last <= deadline, start: start, count: count };
});
const installmentPreviewFits = computed(() => {
    const p = installmentSchedulePreview.value;
    return p === null ? null : p.fits;
});
const installmentPreviewText = computed(() => {
    const p = installmentSchedulePreview.value;
    if (p === null) return '';

    const fmt = (d) => d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });

    if (! p.fits) {
      return words.installments_does_not_fit
        .replace(':count', p.count)
        .replace(':last', fmt(p.last))
        .replace(':event', fmt(p.start));
    }

    return words.installment_preview
      .replace(':first', words.due_today)
      .replace(':count', p.count - 1)
      .replace(':last', fmt(p.last));
});
</script>
