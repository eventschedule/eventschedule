@php
    // Whether this event may be put in a cart at all. Mirrors the server-side guard in
    // TicketCheckoutController::checkout(): only rails that can settle a whole order in one go.
    // Embeds are excluded - an embedded widget is one event on someone else's page, and its cart
    // would live in that page's storage where the buyer can never reach the rest of it.
    //
    // Per-attendee events are excluded too: the cart collects one name and email for the whole
    // purchase and has nowhere to put a guest list, so carting one would quietly turn it into a
    // single anonymous multi-seat sale and lose exactly the attendee details the organizer turned
    // this on to collect. Those events keep the full form on this page.
    $cartEligible = payment_gateways()->supportsCart($event->payment_method)
        && ! $event->individual_tickets
        && ! request()->embed;

    // This event's gateway, or null for cash and for the provenance markers. Everything the guest
    // form needs to know about how payment behaves is asked of it rather than matched on its name.
    $paymentGateway = payment_gateways()->get($event->payment_method);
    $gatewayMinCharge = $paymentGateway
        ? ($paymentGateway->amountLimits($event->ticket_currency_code ?: 'USD')[0] ?? 0)
        : 0;

    // Does a full payment schedule still finish before this occurrence, with the organizer's
    // collection runway to spare? Computed server-side because it needs the schedule's timezone
    // and, for a recurring event, the OCCURRENCE the buyer is looking at rather than starts_at
    // (which is the recurrence anchor and sits in the past). The Vue side only reads the answer.
    $installmentsFitEvent = false;
    if ($event->installments_enabled && $event->installment_count) {
        $installmentsFitEvent = app(\App\Services\Ticketing\InstallmentService::class)->scheduleFitsBeforeEvent(
            $event,
            app(\App\Services\Ticketing\InstallmentService::class)->buildSchedule(
                1000.0, (int) $event->installment_count, $event->ticket_currency_code ?: 'USD'
            ),
            $date ?? request()->date,
        );
    }

    // Shown in the "to change or cancel, contact ..." line. Without an exit route a buyer who
    // wants out calls their bank instead of the organizer, and a stop-payment is a chargeback.
    // A configured from_address is outward-facing by design. The owner's ACCOUNT login email is
    // not - roles.show_email exists precisely to gate publishing an organizer's address - and this
    // page is the public guest ticket page, crawlable, with no installments_enabled guard on the
    // computation. Falling through to the platform address instead.
    $installmentSupportEmail = $event->getRoleWithEmailSettings()?->getEmailSettings()['from_address']
        ?? config('mail.from.address');
@endphp

<x-slot name="head">
@php
    // Shared by every seat picker on the page. Built here, NOT inline in the @ json directive: a
    // multi-line array literal inside a Blade directive does not parse and 500s the view.
    // Path-relative routes so the fetches stay same-origin on a custom domain.
    // Only built when the event actually sells allocated seats - an ordinary event should not pay
    // for three route() calls and twenty translations it will never use.
    $seatingPickerProps = ! $event->hasAllocatedSeating() ? null : [
        'eventId' => \App\Utils\UrlUtils::encodeId($event->id),
        'date' => $date ?? request()->date ?? '',
        'stateUrl' => route_path('seating.state', ['subdomain' => $subdomain]),
        'holdUrl' => route_path('seating.hold', ['subdomain' => $subdomain]),
        'csrfToken' => csrf_token(),
        'strings' => [
        'legendUnavailable' => __('messages.seating_legend_unavailable'),
        'pickYourSeats' => __('messages.seating_pick_your_seats'),
        'howMany' => __('messages.seating_how_many'),
        'findBest' => __('messages.seating_find_best'),
        'orPick' => __('messages.seating_or_pick'),
        'bestNone' => __('messages.seating_best_none'),
        'band' => __('messages.seating_band'),
        'clickToChoose' => __('messages.seating_click_to_choose'),
        'bandFull' => __('messages.seating_band_full'),
        'bandMax' => __('messages.seating_band_max'),
        'someSeatsGone' => __('messages.seating_some_seats_gone'),
        'someSeatsCapped' => __('messages.seating_some_seats_capped'),
        'seatCountOne' => __('messages.seating_seat_count_one'),
        'seatCountMany' => __('messages.seating_seat_count_many'),
        'zoomForNumbers' => __('messages.seating_zoom_for_numbers'),
        'wheelHint' => __('messages.seating_wheel_hint'),
        'wholeMap' => __('messages.seating_whole_map'),
            'mapView' => __('messages.seating_map_view'),
            'listView' => __('messages.seating_list_view'),
            'mapLabel' => __('messages.seating_map_label'),
            'holdingFor' => __('messages.seating_holding_for'),
            'moreTime' => __('messages.seating_more_time'),
            'loading' => __('messages.loading'),
            'noSeats' => __('messages.seating_no_seats_left'),
            'soldOut' => __('messages.sold_out'),
            'yourSeats' => __('messages.seating_your_seats'),
            'legendAvailable' => __('messages.seating_legend_available'),
            'legendSelected' => __('messages.seating_legend_selected'),
            'legendTaken' => __('messages.seating_legend_taken'),
            'wheelchair' => __('messages.seating_kind_wheelchair'),
            'companion' => __('messages.seating_kind_companion'),
            'restrictedView' => __('messages.seating_kind_restricted_view'),
            'wholeTable' => __('messages.seating_sold_whole_table'),
            'showAccessible' => __('messages.seating_show_accessible'),
            'maxReached' => __('messages.seating_max_reached'),
            'wholeTableGone' => __('messages.seating_whole_table_gone'),
            'holdFailed' => __('messages.seating_hold_failed'),
            'loadFailed' => __('messages.seating_load_failed'),
            'addSeat' => __('messages.seating_add_seat'),
            'keyboardHint' => __('messages.seating_keyboard_hint'),
            'rowPattern' => __('messages.seat_row_label'),
            'seatPattern' => __('messages.seat_number_label'),
            'level' => __('messages.seating_level'),
            'zoomIn' => __('messages.seating_zoom_in'),
            'zoomOut' => __('messages.seating_zoom_out'),
            'fit' => __('messages.seating_fit'),
            'holdLapsed' => __('messages.seating_hold_lapsed'),
            'pickAgain' => __('messages.seating_pick_again'),
            'removeSeat' => __('messages.seating_remove_seat'),
        ],
    ];
@endphp
  <script src="{{ asset('js/vue.global.prod.js') }}" {!! nonce_attr() !!}></script>
  @if ($event->country_code_phone)
  <link rel="stylesheet" href="{{ asset('vendor/intl-tel-input/css/intlTelInput.css') }}">
  <style {!! nonce_attr() !!}>
  .iti { display: block; }
  .dark .iti { --iti-dropdown-bg: rgb(var(--ap-bg)); --iti-hover-color: rgb(var(--ap-border)); --iti-border-color: rgb(var(--ap-border)); --iti-dialcode-color: rgb(var(--ap-ink-3)); --iti-arrow-color: rgb(var(--ap-ink-2)); }
  .dark .iti__dropdown-content { color: rgb(var(--ap-ink-2)); }
  .dark .iti__selected-dial-code { color: rgb(var(--ap-ink-2)); }
  .dark .iti__search-input { background: rgb(var(--ap-bg)); color: rgb(var(--ap-ink-2)); border-color: rgb(var(--ap-border)); }
  </style>
  <script src="{{ asset('vendor/intl-tel-input/js/intlTelInput.min.js') }}" {!! nonce_attr() !!}></script>
  @endif
  {{-- The form on the stage (partials/guest-stage-styles): it sits in the event page's raised
       card (.gk-card gk-band), so nothing inside it is a card of its own. The ticket types are
       rows divided by hairlines, the fields are wells in the stage's own colour, the total sits
       between two hairlines and the bar ends on one large Checkout. Every colour is a token, so
       light, dark and every accent follow; logical properties, so a right-to-left page mirrors.
       Here, in the head, and not in the form: Vue drops a style element from a template it mounts. --}}
  <style {!! nonce_attr() !!}>
    .gk-p-tix { color: var(--gk-ink); }
    .gk-tx-head { margin: 0 0 .5rem; font-size: clamp(1.5rem, 1.2rem + 1vw, 1.875rem); font-weight: 800; line-height: 1.15; letter-spacing: -.01em; color: var(--gk-ink); }
    .gk-tx-sec { margin-top: 2.25rem; }
    .gk-tx-sec-tight { margin-top: 1.5rem; }
    .gk-tx-ink { color: var(--gk-ink); }
    .gk-tx-ink2 { color: var(--gk-ink-2); }
    .gk-tx-ink3 { color: var(--gk-ink-3); }
    .gk-tx-ok { color: var(--gk-ok); }
    .gk-tx-bad { color: var(--gk-bad); }
    .gk-tx-accent { color: var(--es-accent-readable); }
    .gk-tx-accent-link { color: var(--es-accent-readable); font-weight: 600; text-decoration: underline; text-underline-offset: 3px; text-decoration-color: color-mix(in srgb, currentColor 40%, transparent); }
    .gk-tx-rule { border-top: 1px solid var(--gk-line); }

    {{-- What can be bought: one row per type, a hairline under each. --}}
    .gk-tx-row { padding-block: 1.25rem; border-bottom: 1px solid var(--gk-line); }
    .gk-tx-list-sub .gk-tx-row { padding-top: .5rem; }
    .gk-tx-list-sub .gk-tx-row + .gk-tx-row { padding-top: 1.25rem; }
    .gk-tx-sec > .gk-label { margin-bottom: .5rem; }
    .gk-tx-row-main { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
    .gk-tx-row-text { min-width: 0; flex: 1 1 auto; }
    .gk-tx-row-end { flex: none; }
    .gk-tx-row-end p { margin: 0; }
    .gk-tx-name { margin: 0; font-size: 1.1875rem; font-weight: 650; line-height: 1.3; color: var(--gk-ink); overflow-wrap: anywhere; }
    .gk-tx-name-sm { font-size: 1.0625rem; }
    .gk-tx-desc { margin: .25rem 0 0; font-size: .9375rem; line-height: 1.5; color: var(--gk-ink-2); overflow-wrap: anywhere; }
    .gk-tx-price { margin: .375rem 0 0; font-size: 1.0625rem; font-weight: 650; color: var(--gk-ink); font-variant-numeric: tabular-nums; }
    .gk-tx-hint { margin: .25rem 0 0; font-size: .84375rem; line-height: 1.45; color: var(--gk-ink-3); }
    .gk-tx-pass { margin-top: .375rem; }
    .gk-tx-state { font-size: 1rem; font-weight: 600; color: var(--gk-ink-3); text-align: end; }
    .gk-tx-state-sm { font-size: .875rem; font-weight: 500; }
    .gk-tx-off { opacity: .55; }
    .gk-tx-qty { width: 6.5rem; }
    .gk-tx-addon { display: flex; align-items: center; gap: .875rem; }
    .gk-tx-addon-img { flex: none; width: 3.5rem; height: 3.5rem; border-radius: .75rem; object-fit: cover; }
    .gk-tx-subfields { display: grid; gap: 1rem; margin-top: 1.25rem; }
    .gk-tx-subfields > div { margin: 0; }

    {{-- Fields: wells in the stage's colour on the raised card. layouts/app already sets their
         type size and padding for every field, with !important, so only the look is said here. --}}
    .gk-tx-field { box-sizing: border-box; min-height: 3.125rem; border: 1px solid color-mix(in srgb, var(--gk-ink) 20%, transparent); border-radius: .75rem; background-color: var(--gk-stage); color: var(--gk-ink); box-shadow: none; }
    .gk-tx-field::placeholder { color: var(--gk-ink-3); opacity: 1; }
    .gk-tx-field:focus { border-color: var(--es-accent-readable); box-shadow: 0 0 0 1px var(--es-accent-readable); outline: none; }
    .gk-tx-field:disabled { opacity: .6; }
    .gk-tx-upper { text-transform: uppercase; }
    .gk-tx-upper::placeholder { text-transform: none; }
    .gk-tx-lab { display: block; font-size: .9375rem; font-weight: 500; line-height: 1.4; color: var(--gk-ink-2); }
    {{-- minmax(0, 1fr): an auto column cannot shrink below an input's own width, which pushed the
         gift card's Apply past the card on a phone. --}}
    .gk-tx-fields { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.25rem; }
    .gk-tx-fields > * { min-width: 0; }
    .gk-tx-checklab { font-size: .9375rem; line-height: 1.5; color: var(--gk-ink-2); }
    .gk-tx-check { flex: none; width: 1.125rem; height: 1.125rem; border: 1px solid color-mix(in srgb, var(--gk-ink) 38%, transparent); border-radius: .3125rem; color: var(--es-accent-readable); }
    .gk-tx-check:not(:checked) { background-color: var(--gk-stage); }
    .gk-tx-check:focus { box-shadow: none; outline: none; }
    .gk-tx-check:focus-visible { outline: 2px solid var(--gk-ink); outline-offset: 2px; }
    .gk-tx-radio { border-radius: 999px; }
    .gk-tx-eye { color: var(--gk-ink-3); }
    .gk-tx-eye:hover { color: var(--gk-ink); }
    .gk-tx-guest { display: grid; gap: 1rem; padding-block: 1.25rem; border-top: 1px solid var(--gk-line); }
    .gk-tx-guest-name { margin: 0; font-size: 1.0625rem; font-weight: 650; color: var(--gk-ink); }
    .gk-tx-guest > div { margin: 0; }

    {{-- A code and its button, side by side. --}}
    .gk-tx-codes-name { margin-bottom: -.5rem; }
    .gk-tx-code { display: flex; gap: .5rem; }
    .gk-tx-apply { flex: none; min-height: 3.125rem; min-width: 3.125rem; padding: 0 1.125rem; border: 1px solid color-mix(in srgb, var(--gk-ink) 22%, transparent); border-radius: .75rem; background: transparent; color: var(--gk-ink); font-size: 1rem; font-weight: 600; cursor: pointer; transition: background-color var(--gk-swap); }
    .gk-tx-apply:hover { background: var(--gk-well); }
    .gk-tx-apply:disabled { opacity: .45; cursor: default; background: transparent; }
    .gk-tx-apply:focus-visible, .gk-tx-choice:focus-visible { outline: 2px solid var(--gk-ink); outline-offset: 2px; }

    {{-- A choice among a few (the donation's amounts): bordered, the chosen one in the accent. --}}
    .gk-tx-choice { min-height: 3rem; padding: 0 1.125rem; border: 1px solid color-mix(in srgb, var(--gk-ink) 22%, transparent); border-radius: .75rem; background: transparent; color: var(--gk-ink); font-size: 1rem; font-weight: 600; cursor: pointer; transition: background-color var(--gk-swap); }
    .gk-tx-choice:hover { background: var(--gk-well); }
    .gk-tx-choice[aria-pressed="true"] { border-color: var(--es-accent-readable); box-shadow: inset 0 0 0 1px var(--es-accent-readable); }

    {{-- Pay in full or monthly. --}}
    .gk-tx-options { display: grid; gap: .625rem; }
    .gk-tx-option { display: flex; align-items: flex-start; gap: .75rem; padding: 1rem 1.125rem; border: 1px solid color-mix(in srgb, var(--gk-ink) 20%, transparent); border-radius: .875rem; cursor: pointer; }
    .gk-tx-option-on { border-color: var(--es-accent-readable); box-shadow: inset 0 0 0 1px var(--es-accent-readable); }
    .gk-tx-plan { padding: 1rem 1.125rem; border-radius: .875rem; background: var(--gk-stage); }

    {{-- The total, between two hairlines, its figure large. --}}
    .gk-tx-total { margin-top: 2.25rem; padding-block: 1.25rem; border-block: 1px solid var(--gk-line); }
    .gk-tx-total > div:not(.gk-tx-sum) { margin-bottom: .25rem; }
    .gk-tx-sum { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; }
    .gk-tx-sum-split { margin-top: .625rem; padding-top: .75rem; border-top: 1px solid var(--gk-line); }
    .gk-tx-sum-label { font-size: 1.0625rem; font-weight: 600; color: var(--gk-ink); }
    .gk-tx-sum-value { font-size: 1.75rem; font-weight: 800; line-height: 1.1; letter-spacing: -.01em; color: var(--gk-ink); font-variant-numeric: tabular-nums; }

    {{-- Nothing on sale: the notice with its own way out. --}}
    .gk-tx-closed { align-items: center; }
    .gk-tx-closed-text { margin: 0; font-size: 1rem; font-weight: 650; }
    .gk-tx-closed-btn { flex: none; min-height: 2.75rem; padding: 0 1rem; border: 0; border-radius: .625rem; background: transparent; color: inherit; font-size: 1rem; font-weight: 650; cursor: pointer; }
    .gk-tx-closed-btn:hover { background: color-mix(in srgb, currentColor 10%, transparent); }

    {{-- The actions: the quiet ones first, one large Checkout at the end. --}}
    .gk-tx-actions, .gk-tx-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: .75rem; }
    .gk-tx-actions { margin-top: 1.5rem; }
    .gk-tx-problem { flex: 1 0 100%; align-items: center; font-weight: 600; }
    .gk-tx-bar .gk-cta-alt, .gk-tx-actions .gk-cta-alt { flex: 0 0 auto; white-space: nowrap; cursor: pointer; }
    .gk-tx-bar .gk-cta-main, .gk-tx-actions .gk-cta-main { flex: 1 1 13.75rem; white-space: nowrap; cursor: pointer; }
    {{-- On a phone the main button shares Cancel's row instead of dropping under it alone. --}}
    @media (max-width: 39.99rem) { .gk-tx-bar .gk-cta-main, .gk-tx-actions .gk-cta-main { flex-basis: 0; } }
    .gk-tx-cart { border-color: var(--es-accent-readable); color: var(--es-accent-readable); }
    .gk-tx-blocked { opacity: .5; cursor: not-allowed; }
    .gk-tx-blocked:active { transform: none; }
    .gk-tx-checkout:disabled { opacity: .55; cursor: default; }
    {{-- The card the event page draws around the form clips (.gk-card), and a clipping box is
         where a sticky bar sticks, inset by its padding: the bar never reached the foot of the
         screen and sat 2rem up, over the line above it. Unclipped, it sticks to the screen as it
         was made to, with the card's own corners at rest. --}}
    .gk-band:has(.gk-p-tix) { overflow: visible; }
    .gk-band .gk-tx-bar { border-radius: 0 0 1.5rem 1.5rem; }
    [data-buybar-floating] .gk-tx-bar { border-radius: 0; }
  </style>
  @if (\App\Utils\TurnstileUtils::isActiveForRequest())
  <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit" async defer {!! nonce_attr() !!}></script>
  @endif
  <script {!! nonce_attr() !!}>
    window.addEventListener('DOMContentLoaded', function() {
        if (typeof Vue === 'undefined') return;
        const { createApp, ref } = Vue;

        @php
            // Share the loaded event instance across the form's tickets so toData() does not
            // lazy-load it per ticket and passReservedSeats() memoizes one query per occurrence.
            $event->tickets->each(fn ($t) => $t->setRelation('event', $event));
        @endphp
        const app = createApp({
            data() {
                return {
                    createAccount: @json((bool) old('create_account', false)),
                    {{-- isSellable() drops the PAID rows a free schedule may not sell while leaving
                         $0 tiers in place, so a mixed event keeps selling what it may instead of
                         offering a row that only fails at submit. --}}
                    tickets: @json($event->tickets->filter(fn($t) => ((!$t->isSalesEnded() && !$t->isSalesNotStarted()) || $event->show_unavailable_tickets) && $t->setRelation('event', $event)->isSellable())->values()->map(function ($ticket) use ($date) {
                        $data = $ticket->toData($date ?? request()->date);
                        $data['selectedQty'] = min((int) (old('tickets')[$data['id']] ?? 0), $data['quantity']);
                        $data['custom_fields'] = $ticket->custom_fields ?? [];
                        $data['custom_values'] = (object) (old('ticket_custom_values')[$data['id']] ?? []);
                        $data['multiselect_values'] = (object) [];
                        $data['sales_ended'] = $ticket->isSalesEnded();
                        $data['sales_not_started'] = $ticket->isSalesNotStarted();
                        return $data;
                    })),
                    eventCustomFields: @json($event->custom_fields ?? []),
                    {{-- The occurrence this page is showing. The single-event form posts it from
                         the hidden field below, but addToCart() reads it from here - and until this
                         property existed it read `undefined`, so JSON.stringify dropped the key and
                         every cart leg went to the server with an empty date. For a recurring event
                         that meant two dates could not coexist in the cart (the dedupe compared
                         undefined to undefined), canSellTickets() skipped its past-occurrence guard,
                         and the sale was stamped with the series start instead of the date the buyer
                         picked. Same expression the waitlist fetch below already uses. --}}
                    event_date: @json($date ?? request()->date),
                    eventCustomValues: @json((object) (old('event_custom_values') ?? [])),
                    eventMultiselectValues: {},
                    name: @json(old('name', auth()->check() ? auth()->user()->name : '')),
                    email: @json(old('email', auth()->check() ? auth()->user()->email : '')),
                    phone: @json(old('phone', '')),
                    askPhone: @json((bool) $event->ask_phone),
                    requirePhone: @json((bool) $event->require_phone),
                    countryCodePhone: @json((bool) $event->country_code_phone),
                    password: @json(old('password', '')),
                    {{-- Seats left in the shared per-occurrence house, from the same source
                         of truth the checkout guard reads (it applies the same bound in
                         every mode - combined via the per-ticket cap, otherwise via the
                         array_sum check). Null = no ceiling. Deriving this from any one
                         ticket's own number is what let a single ticket's max_per_order
                         become the whole event's ceiling. --}}
                    seatingPicker: @json($seatingPickerProps),
                    // Per-band counts from the venue map, so each band row can say what it got.
                    allocatedCounts: {},
                    // Set from the picker's es-seats-changed verdict. Stays false for every event
                    // without a seating plan, so nothing else on this form changes.
                    seatsBlocked: false,
                    seatsBlockedReason: @json(__('messages.seating_selection_blocked')),
                    seatLabels: [],
                    seatsExpireAt: null,
                    sharedSeatsRemaining: @json((new \App\Queries\Events\EventStock($event))->seatsRemainingForSale($date ?? request()->date)),
                    turnstileEnabled: @json(\App\Utils\TurnstileUtils::isActiveForRequest()),
                    turnstileSiteKey: @json(\App\Utils\TurnstileUtils::getSiteKey()),
                    turnstileToken: '',
                    turnstileWidgetId: null,
                    currencyDecimals: @json(\App\Utils\MoneyUtils::decimalsFor($event->ticket_currency_code)),
                    promoCode: @json(is_string(old('promo_code')) ? old('promo_code') : ''),
                    promoCodeValid: false,
                    promoCodeMessage: '',
                    discountAmount: 0,
                    isValidatingPromo: false,
                    {{-- Donations (EventSelling::offersDonations()). No amount is chosen until the buyer
                         picks one, and pressing the chosen one again clears it: a pre-filled tip is
                         the complaint everyone has about the checkouts that do it. --}}
                    donationOffered: @json((new \App\Services\Ticketing\EventSelling($event))->offersDonations()),
                    donationAmounts: @json(array_map('floatval', (new \App\Services\Ticketing\EventSelling($event))->donationAmounts())),
                    donationCustom: @json($event->donation_custom === null || (bool) $event->donation_custom),
                    donationLimits: @json((new \App\Services\Ticketing\EventSelling($event))->donationLimits()),
                    {{-- Beside a priced ticket the gateway's minimum is met by the ticket, as on the server. --}}
                    donationMinWithTickets: @json((new \App\Services\Ticketing\EventSelling($event))->donationLimits(1.0)[0]),
                    {{-- After a refused checkout the donation comes back as it was chosen, or the
                         total would quietly drop: a suggested amount as itself, anything else as "Other". --}}
                    donationChoice: @json(is_numeric(old('donation_amount')) && (float) old('donation_amount') > 0 ? (in_array((float) old('donation_amount'), array_map('floatval', (new \App\Services\Ticketing\EventSelling($event))->donationAmounts()), true) ? (float) old('donation_amount') : 'other') : null),
                    donationOther: @json(is_numeric(old('donation_amount')) && ! in_array((float) old('donation_amount'), array_map('floatval', (new \App\Services\Ticketing\EventSelling($event))->donationAmounts()), true) ? (string) old('donation_amount') : ''),
                    giftCardCode: @json(is_string(old('gift_card_code')) ? old('gift_card_code') : ''),
                    giftCardValid: false,
                    giftCardMessage: '',
                    giftCardBalance: 0,
                    isValidatingGiftCard: false,
                    {{-- Two separate questions that used to share one isStripePayment flag: can this
                         gateway charge a saved card later (installments), and does it refuse charges
                         below a floor (which decides how much of a gift card can be applied without
                         leaving an unchargeable remainder). --}}
                    installmentsSupported: @json($paymentGateway?->supportsInstallments() ?? false),
                    hasGatewayMinimum: @json($gatewayMinCharge > 0),
                    giftCardMinCharge: @json($gatewayMinCharge),
                    isPaymentLinkMode: @json($event->payment_method === 'invoiceninja' && $event->user->invoiceninja_mode === 'payment_link'),
                    {{-- Mirrors LegGate::check()'s cart rule: a cart can only hold
                         events that could be paid for in one session. --}}
                    cartEligible: @json($cartEligible),
                    addedToCart: false,
                    isSubmitting: false,
                    problem: '',
                    problemAbout: '',
                    {{-- Installments. payMonthly defaults to FALSE: pay-in-full is the default
                         choice and a credit arrangement is never pre-selected. --}}
                    payMonthly: false,
                    installmentConsent: false,
                    installmentsEnabled: @json((bool) $event->installments_enabled),
                    installmentCount: @json((int) ($event->installment_count ?: 0)),
                    installmentMinOrder: @json($event->installment_min_order_amount ? (float) $event->installment_min_order_amount : 0),
                    installmentsFitEvent: @json($installmentsFitEvent ?? false),
                    scheduleName: @json($role->name),
                    supportEmail: @json($installmentSupportEmail),
                    allSoldOut: @json((new \App\Queries\Events\EventStock($event))->allTicketsSoldOut($date ?? request()->date)),
                    {{-- The server's answer to "can anything be bought right now", from the same
                         rows and stock this form is built from (EventSelling::ticketSale()). The form
                         used to work it out again from the rows it was sent, and had no answer
                         when it was sent none: two tiers with a gap between them drew a name
                         field, a total of zero and a Checkout button. --}}
                    saleState: @json((new \App\Services\Ticketing\EventSelling($event))->ticketSale($date ?? request()->date)['state']),
                    waitlistOpen: @json((new \App\Services\Ticketing\EventSelling($event))->ticketSale($date ?? request()->date)['waitlist']),
                    waitlistSubmitting: false,
                    waitlistMessage: '',
                    waitlistSuccess: false,
                    website: '',
                    showPassword: false,
                    individualTickets: @json((bool) $event->individual_tickets),
                    individualTicketFields: @json((bool) $event->individual_ticket_fields),
                    guests: [],
                    guestItiInstances: [],
                    oldGuests: @json(old('guests', [])),
                    oldGuestTicketCustomValues: @json(old('guest_ticket_custom_values', [])),
                    hasError: @json(session('error') || $errors->any()),
                    {{-- Back from a payment that was cancelled: what was typed is put back, as it
                         is after a refused submit (event/partials/payment-cancelled says why). --}}
                    paymentCancelled: @json((bool) \App\Http\Sessions\PaymentReturns::cancelledFor($event)),
                    {{-- Add-ons are Pro. They were only unreachable before because a free schedule could not
                         render this form at all; now it can, so a lapsed Pro schedule would otherwise keep
                         selling them. --}}
                    addons: @json(($event->addons ?? collect())->filter(fn($a) => $a->setRelation('event', $event)->isSellable())->values()->map(function ($addon) use ($date) {
                        $data = $addon->toData($date ?? request()->date);
                        $data['selectedQty'] = min((int) (old('addons')[$data['id']] ?? 0), $data['quantity']);
                        return $data;
                    })),
                };
            },
            created() {
                this.startAnswers(this.eventCustomFields, this.eventCustomValues, this.eventMultiselectValues);
                this.tickets.forEach(ticket => {
                    if (! ticket.selectedQty) {
                        ticket.selectedQty = 0;
                    }
                    this.startAnswers(ticket.custom_fields, ticket.custom_values, ticket.multiselect_values);
                });
                if (this.tickets.length === 1 && this.tickets[0].quantity > 0 && !this.tickets[0].selectedQty) {
                    this.tickets[0].selectedQty = 1;
                }
                this.rebuildGuests();
                if (this.oldGuests && Object.keys(this.oldGuests).length > 0) {
                    Object.values(this.oldGuests).forEach((oldGuest, i) => {
                        if (i < this.guests.length) {
                            this.guests[i].name = oldGuest.name || this.guests[i].name;
                            this.guests[i].email = oldGuest.email || this.guests[i].email;
                            this.guests[i].phone = oldGuest.phone || this.guests[i].phone;
                        }
                    });
                    if (this.guests.length > 0) {
                        this.name = this.guests[0].name || this.name;
                        this.email = this.guests[0].email || this.email;
                        this.phone = this.guests[0].phone || this.phone;
                    }
                }
                if (this.oldGuestTicketCustomValues && Object.keys(this.oldGuestTicketCustomValues).length > 0) {
                    Object.entries(this.oldGuestTicketCustomValues).forEach(([gIndex, values]) => {
                        if (this.guests[gIndex]) {
                            this.guests[gIndex].ticketCustomValues = Object.assign(this.guests[gIndex].ticketCustomValues || {}, values);
                        }
                    });
                }
                if (this.hasError || this.paymentCancelled) {
                    this.restoreFormState();
                }
                const urlParams = new URLSearchParams(window.location.search);
                const promoParam = urlParams.get('promo');
                if (promoParam && !this.promoCode) {
                    this.promoCode = promoParam;
                }
                // From the address, or back from a refusal or a payment that was cancelled
                this.$nextTick(() => {
                    if (this.tickets.some(t => t.selectedQty > 0)) {
                        this.applyPromoCode();
                        this.applyGiftCard();
                    }
                });
            },
            mounted() {
                // A refused order comes back open on the tickets, and what the server refused
                // is usually a field further down (a password too short, an address that
                // already has an account): its message was under that field and below the fold,
                // with nothing on screen to say anything had gone wrong. The first refusal is
                // said in the bar, which stays on screen, and its field is brought into view
                // once the form is.
                {{-- Its OWN refusal only: both checkout forms post the event's id and come back
                     with their input, where a cart refused from this page, or a fan's photo, does
                     not, and that message is not this form's to say. Built here and handed to
                     the directive as bare variables: it splits what it is given on commas, and
                     an expression with one in it loses its escaping. --}}
                @if ($errors->any() && old('event_id') !== null && ! session('cart_submitted'))
                @php
                    $refusedMessage = $errors->first();
                    $refusedField = (string) preg_replace('/[^A-Za-z0-9_-]/', '', $errors->keys()[0] ?? '');
                @endphp
                {{-- Said once the form can be seen. The page opens it a moment after it loads and
                     says so with an event, which on a slow phone has already gone by the time
                     this runs, and the embed never sends at all: so look first, then listen. --}}
                const sayRefusal = () => this.say(@json($refusedMessage), @json($refusedField) || null, 'server');
                const mount = document.getElementById('ticket-selector');
                if (mount && mount.offsetParent !== null) {
                    // Already on screen. After the page has finished bringing the form to the
                    // top (it does so a moment after opening it), so the field stays in view.
                    setTimeout(sayRefusal, 450);
                } else {
                    window.addEventListener('event-form-shown', sayRefusal, { once: true });
                }
                @endif

                // Back from the payment page by the Back button: a browser restores this page as
                // it was left, with Checkout still saying "Processing" and refusing to be pressed.
                window.addEventListener('pageshow', (event) => {
                    if (event.persisted) { this.isSubmitting = false; }
                });

                // The picker owns its own seats but this form owns the running total and the
                // submit validation, so it reports its selection rather than reaching in here.
                //
                // One venue map reports EVERY band's count in a single event, so apply the whole
                // map and recalculate once rather than once per band.
                document.addEventListener('es-seats-changed', (e) => {
                    const quantities = e.detail.quantities || {};
                    this.allocatedCounts = { ...quantities };

                    // The seats are held either way; what is refused is moving FORWARD with them.
                    // The server refuses it too, in claimForSale() - this is the affordance, not
                    // the enforcement, so a hand-posted form is still turned away.
                    this.seatsBlocked = !! e.detail.blocked;
                    this.seatsBlockedReason = e.detail.reason || @json(__('messages.seating_selection_blocked'));

                    // Carried into the cart leg below. Without them the panel could only ever say
                    // "N tickets", and nothing anywhere showed that the seats expire.
                    this.seatLabels = e.detail.seatLabels || [];
                    this.seatsExpireAt = e.detail.expiresAt || null;

                    Object.entries(quantities).forEach(([id, qty]) => {
                        const ticket = this.tickets.find(t => String(t.id) === String(id));
                        if (ticket) ticket.selectedQty = qty;
                    });

                    this.onTicketChange();
                });

                if (this.turnstileEnabled && this.turnstileSiteKey) {
                    const renderTurnstile = () => {
                        const checkTurnstile = () => {
                            if (typeof turnstile !== 'undefined') {
                                const container = document.getElementById('turnstile-checkout-widget');
                                if (!container) return;
                                this.turnstileWidgetId = turnstile.render('#turnstile-checkout-widget', {
                                    sitekey: this.turnstileSiteKey,
                                    size: 'flexible',
                                    'retry': 'auto',
                                    'refresh-expired': 'auto',
                                    callback: (token) => {
                                        this.turnstileToken = token;
                                        this.settle('check');
                                    },
                                    'error-callback': () => {
                                        this.turnstileToken = '';
                                        if (this.turnstileWidgetId !== null && typeof turnstile !== 'undefined') {
                                            turnstile.reset(this.turnstileWidgetId);
                                        }
                                        return true;
                                    },
                                });
                            } else {
                                setTimeout(checkTurnstile, 100);
                            }
                        };
                        checkTurnstile();
                    };
                    const el = document.getElementById('ticket-selector');
                    if (el && el.offsetParent !== null) {
                        renderTurnstile();
                    } else {
                        window.addEventListener('event-form-shown', () => renderTurnstile(), { once: true });
                    }
                }
                @if ($event->country_code_phone)
                const phoneEl = document.getElementById('phone_input');
                if (phoneEl && phoneEl.offsetParent !== null) {
                    this.initPrimaryIntlTel();
                } else {
                    window.addEventListener('event-form-shown', () => this.$nextTick(() => this.initPrimaryIntlTel()), { once: true });
                }
                @endif
            },
            computed: {
                /**
                 * Whether the monthly option can be shown for the CURRENT cart.
                 *
                 * Recomputed off totalAmount on purpose: a promo code or gift card applied after
                 * the buyer picked monthly can drag a part below Stripe's per-charge floor, and
                 * the option has to disappear visibly rather than fail on submit. The server
                 * re-checks all of this in TicketController::checkout() regardless.
                 */
                installmentsOffered() {
                    if (! this.installmentsEnabled || ! this.installmentsSupported) return false;
                    if (! this.installmentsFitEvent) return false;
                    if (this.installmentCount < 2) return false;
                    if (this.totalSelectedTickets < 1) return false;
                    // A pass has its own validity clock and is capped at one per order.
                    if (this.tickets.some(t => t.selectedQty > 0 && t.is_pass)) return false;
                    if (this.installmentMinOrder > 0 && this.totalAmount < this.installmentMinOrder) return false;

                    return this.installmentSchedule.every(a => a >= this.giftCardMinCharge);
                },
                /** Was it offered before discounts were applied? Drives the explanatory notice. */
                installmentsWereOffered() {
                    return this.installmentsEnabled && this.installmentsSupported
                        && this.installmentsFitEvent && this.installmentCount >= 2;
                },
                /**
                 * The split, in whole currency units, mirroring InstallmentService::buildSchedule():
                 * work in the smallest unit so the parts re-sum exactly, and put the remainder on
                 * the first payment, which is the one the buyer is about to authorise.
                 */
                installmentSchedule() {
                    const n = this.installmentCount;
                    if (n < 2) return [];

                    const mult = Math.round(1 / this.smallestUnit);
                    const totalUnits = Math.round(this.totalAmount * mult);
                    const base = Math.floor(totalUnits / n);
                    const remainder = totalUnits - base * n;

                    return Array.from({ length: n }, (_, i) => (base + (i === 0 ? remainder : 0)) / mult);
                },
                smallestUnit() {
                    return this.currencyDecimals === 0 ? 1 : 0.01;
                },
                installmentDates() {
                    const out = [];
                    const today = new Date();
                    for (let i = 0; i < this.installmentCount; i++) {
                        const day = today.getDate();
                        const t = new Date(today.getFullYear(), today.getMonth() + i, 1);
                        const lastDay = new Date(t.getFullYear(), t.getMonth() + 1, 0).getDate();
                        t.setDate(Math.min(day, lastDay));
                        out.push(t.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }));
                    }
                    return out;
                },
                installmentSummary() {
                    if (! this.installmentSchedule.length) return '';
                    return @json(__('messages.pay_monthly_detail'))
                        .replace(':first', this.formatPrice(this.installmentSchedule[0]))
                        .replace(':count', this.installmentCount - 1)
                        .replace(':amount', this.formatPrice(this.installmentSchedule[this.installmentSchedule.length - 1]));
                },
                // Pay monthly is chosen and its authorisation is not ticked yet.
                needsConsent() {
                    return this.payMonthly && this.installmentsOffered && !this.installmentConsent;
                },
                payNowLabel() {
                    return @json(__('messages.pay_amount_now'))
                        .replace(':amount', this.formatPrice(this.installmentSchedule[0] || 0));
                },
                noExtraCostText() {
                    return @json(__('messages.installments_no_extra_cost')).replace(':total', this.formatPrice(this.totalAmount));
                },
                consentText() {
                    return @json(__('messages.installments_consent')).replace(':schedule', this.scheduleName);
                },
                cancelNoteText() {
                    return @json(__('messages.installments_cancel_note')).replace(':email', this.supportEmail || '');
                },
                subtotalAmount() {
                    var ticketTotal = this.tickets.reduce((total, ticket) => {
                        return total + (ticket.price * ticket.selectedQty);
                    }, 0);
                    var addonTotal = this.addons.reduce((total, addon) => {
                        return total + (addon.price * addon.selectedQty);
                    }, 0);
                    return ticketTotal + addonTotal;
                },
                volumeDiscountTotal() {
                    var sum = 0;
                    for (var i = 0; i < this.tickets.length; i++) {
                        sum += this.volumeDiscountForTicketLine(this.tickets[i]);
                    }
                    return sum;
                },
                // What the buyer chose to give, in the currency's decimals; nothing until they choose.
                donationAmount() {
                    // Nothing to give towards until a ticket is chosen (the block is hidden then).
                    if (!this.donationOffered || this.donationChoice === null || this.totalSelectedTickets === 0) {
                        return 0;
                    }
                    if (this.donationChoice === 'other' && !this.donationCustom) {
                        return 0;
                    }
                    var raw = this.donationChoice === 'other' ? this.parseDonation(this.donationOther) : this.donationChoice;
                    if (!isFinite(raw) || raw <= 0) {
                        return 0;
                    }
                    var factor = Math.pow(10, this.currencyDecimals);
                    return Math.round(raw * factor) / factor;
                },
                donationMinimum() {
                    // As the server: beside priced tickets only the smallest unit, unless a promo code
                    // left the tickets owing less than the gateway's minimum, which the donation then
                    // makes up. A gift card's own draw keeps that rule (giftCardApplied).
                    var ticketsTotal = this.tickets.reduce((total, ticket) => total + (ticket.price * ticket.selectedQty), 0);
                    if (ticketsTotal <= 0) {
                        return this.donationLimits[0];
                    }
                    if (this.giftCardValid) {
                        return this.donationMinWithTickets;
                    }
                    var ticketsNet = Math.max(0, this.subtotalAmount - this.volumeDiscountTotal - this.discountAmount);
                    return Math.max(this.donationMinWithTickets, this.donationLimits[0] - ticketsNet);
                },
                // Something typed under Other that is not an amount: said, never quietly taken as
                // no donation, or a buyer who typed what they meant to give pays nothing and thinks
                // they gave.
                donationUnreadable() {
                    return this.donationChoice === 'other' && this.donationCustom
                        && String(this.donationOther || '').trim() !== '' && isNaN(this.parseDonation(this.donationOther));
                },
                donationOutOfRange() {
                    return this.donationAmount > 0 && (this.donationAmount < this.donationMinimum || this.donationAmount > this.donationLimits[1]);
                },
                giftCardApplied() {
                    if (!this.giftCardValid || this.giftCardBalance <= 0) {
                        return 0;
                    }
                    // The donation is part of what a gift card may pay, as on the server.
                    const orderTotal = Math.max(0, this.subtotalAmount - this.volumeDiscountTotal - this.discountAmount) + this.donationAmount;
                    let applied = Math.min(this.giftCardBalance, orderTotal);
                    // Mirror the server: Stripe refuses charges below ~50 smallest currency
                    // units, so leave either nothing to pay or at least the minimum.
                    if (this.hasGatewayMinimum) {
                        const remainder = orderTotal - applied;
                        if (remainder > 0 && remainder < this.giftCardMinCharge) {
                            applied = Math.max(0, orderTotal - this.giftCardMinCharge);
                        }
                    }
                    return applied;
                },
                giftCardRemainderAfter() {
                    return Math.max(0, this.giftCardBalance - this.giftCardApplied);
                },
                totalAmount() {
                    return Math.max(0, this.subtotalAmount - this.volumeDiscountTotal - this.discountAmount + this.donationAmount - this.giftCardApplied);
                },
                showGuestForms() {
                    return this.individualTickets && this.totalSelectedTickets > 1;
                },
                hasEventCustomFields() {
                    return this.eventCustomFields && Object.keys(this.eventCustomFields).length > 0;
                },
                totalSelectedTickets() {
                    return this.tickets.reduce((total, ticket) => total + ticket.selectedQty, 0);
                },
                ticketSelectionKey() {
                    return this.tickets.map(t => t.id + ':' + t.selectedQty).join(',');
                },
                isAllSoldOut() {
                    if (this.saleState !== 'open' || this.allSoldOut) return true;
                    const activeTickets = this.tickets.filter(t => !t.sales_ended && !t.sales_not_started);
                    if (activeTickets.length === 0) return this.tickets.length > 0;
                    return activeTickets.every(t => this.getAvailableQuantity(t) === 0);
                },
                storageKey() {
                    return 'checkout_form_' + @json(\App\Utils\UrlUtils::encodeId($event->id));
                },
                selectedTicketCount() {
                    return this.tickets.reduce((total, ticket) => total + (ticket.selectedQty || 0), 0);
                }
            },
            methods: {
                roundMoney(amount) {
                    var m = Math.pow(10, this.currencyDecimals);
                    return Math.round(amount * m) / m;
                },
                volumeDiscountHintText(ticket) {
                    var r = ticket.volume_discount;
                    if (!r || !r.min_quantity) {
                        return '';
                    }
                    var hint = @json(__('messages.volume_discount_hint'));
                    return hint.replace(':min', String(r.min_quantity));
                },
                passCancelPolicyHintText(ticket) {
                    if (ticket.pass_cancel_cutoff_hours === null || ticket.pass_cancel_cutoff_hours === undefined) {
                        return '';
                    }
                    var window = ticket.pass_cancel_cutoff_hours === 0
                        ? @json(__('messages.pass_cancel_window_until_start'))
                        : @json(__('messages.pass_cancel_window_hours')).replace(':hours', String(ticket.pass_cancel_cutoff_hours));
                    var note = ticket.pass_late_cancel_policy === 'block'
                        ? @json(__('messages.pass_late_cancel_note_block'))
                        : @json(__('messages.pass_late_cancel_note_forfeit'));
                    return window + ' ' + note;
                },
                installmentsTeaserFor(ticket) {
                    if (! this.installmentsWereOffered || ! ticket.price || ticket.is_pass) return '';
                    if (this.installmentMinOrder > 0 && ticket.price < this.installmentMinOrder) return '';

                    const n = this.installmentCount;
                    const mult = Math.round(1 / this.smallestUnit);
                    const per = Math.floor(Math.round(ticket.price * mult) / n) / mult;

                    if (per < this.giftCardMinCharge) return '';

                    return @json(__('messages.installments_teaser'))
                        .replace(':count', n)
                        .replace(':amount', this.formatPrice(per));
                },
                volumeDiscountForTicketLine(ticket) {
                    var rule = ticket.volume_discount;
                    var qty = ticket.selectedQty || 0;
                    if (!rule || !rule.min_quantity || qty < rule.min_quantity || qty < 1) {
                        return 0;
                    }
                    var price = parseFloat(ticket.price) || 0;
                    if (price <= 0) {
                        return 0;
                    }
                    var gross = price * qty;
                    var type = rule.type;
                    var value = parseFloat(rule.value) || 0;
                    if (value <= 0) {
                        return 0;
                    }
                    var discount;
                    if (type === 'percentage') {
                        value = Math.min(value, 100);
                        discount = gross * (value / 100);
                    } else {
                        discount = value;
                    }
                    return this.roundMoney(Math.min(discount, gross));
                },
                formatPrice(price) {
                    const num = Number(price);
                    const isWhole = Number.isFinite(num) && num === Math.trunc(num);
                    return new Intl.NumberFormat('{{ app()->getLocale() }}', {
                        style: 'currency',
                        currency: '{{ $event->ticket_currency_code }}',
                        currencyDisplay: 'narrowSymbol',
                        minimumFractionDigits: isWhole ? 0 : 2,
                        maximumFractionDigits: 2,
                    }).format(num);
                },
                // What is still missing, said in the page beside the button (#checkout-problem)
                // and shown: the thing itself is brought into view, and focused if it can be.
                // A browser alert box named nothing on the page and had to be dismissed first.
                // $about says what the message is about ('ticket', 'consent', 'check', or
                // 'server' for a refusal), so that only the thing that answers it takes it away:
                // the security check finishing a second after the page opens used to wipe the
                // server's refusal from the bar before anybody had read it.
                say(message, target, about = '') {
                    this.problem = message;
                    this.problemAbout = about;
                    this.$nextTick(() => {
                        const el = typeof target === 'string' ? document.getElementById(target) : target;
                        if (el) {
                            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            if (el.focus) { try { el.focus({ preventScroll: true }); } catch (err) {} }
                        }
                    });
                },
                // Where choosing a ticket starts: the first quantity that can still be chosen,
                // or the seat map, or failing both the first row (the first one may be sold out
                // or closed, and then has no box at all).
                firstTicketControl() {
                    const root = document.getElementById('ticket-selector');
                    return root.querySelector('select[id^="ticket-"]:not([disabled])')
                        || root.querySelector('.seating-picker-mount')
                        || root.querySelector('select[id^="ticket-"]');
                },
                // What the buyer typed in "Other", read the way people write money: "1,000" and
                // "1.000" are a thousand where the currency has no decimals or three digits follow the
                // only separator; "5,50" is five and a half.
                parseDonation(text) {
                    // "$5", "5 €", "kr. 50" and "5,-" are what they say: text before and after the
                    // number is dropped, never text inside it, and a separator that belongs to a
                    // word ("kr.") is not a decimal point. A minus anywhere else is refused.
                    var value = String(text || '').trim().replace(/[.,]-$/, '');
                    if (value.indexOf('-') !== -1) return NaN;
                    var lead = (value.match(/^[^0-9]*/) || [''])[0];
                    var keep = /[.,]$/.test(lead) && ! /\p{L}[.,]$/u.test(lead) ? lead.slice(-1) : '';
                    value = keep + value.slice(lead.length);
                    value = value.replace(/[^0-9]+$/, '').replace(/[\s\u00a0']/g, '');
                    if (value === '' || /[^0-9.,]/.test(value)) return NaN;
                    var lastComma = value.lastIndexOf(','), lastDot = value.lastIndexOf('.');
                    var decimalAt = Math.max(lastComma, lastDot);
                    if (decimalAt !== -1) {
                        var tail = value.length - decimalAt - 1;
                        var single = (value.split(/[.,]/).length - 1) === 1;
                        if (this.currencyDecimals === 0 || (single && tail === 3)) {
                            value = value.replace(/[.,]/g, '');
                        } else {
                            value = value.slice(0, decimalAt).replace(/[.,]/g, '') + '.' + value.slice(decimalAt + 1);
                        }
                    }
                    return /^(\d+(\.\d+)?|\.\d+)$/.test(value) ? parseFloat(value) : NaN;
                },
                validateForm(e) {
                    // The button carries aria-disabled rather than disabled, so the submit still
                    // has to be stopped here. Nothing is lost by trying: claimForSale() refuses
                    // the same selection server-side, which is what a hand-posted form meets.
                    if (this.seatsBlocked) {
                        e.preventDefault();
                        this.showSeatProblem();
                        return;
                    }
                    // What is missing, one thing at a time and in the order of the page: a
                    // ticket, then the details, then the two things asked for at its foot.
                    if (!this.isPaymentLinkMode && !this.tickets.some(t => t.selectedQty > 0)) {
                        e.preventDefault();
                        this.say(@json(__('messages.please_select_ticket')), this.firstTicketControl(), 'ticket');
                        return;
                    }
                    // A donation the server would refuse: said here, beside the amount, not after a trip.
                    if (this.donationOutOfRange || this.donationUnreadable) {
                        e.preventDefault();
                        const other = document.getElementById('donation-other');
                        if (other) { other.focus(); other.scrollIntoView({ block: 'center' }); }
                        return;
                    }
                    // The fields: the browser marks the first one that is missing, says what is
                    // wrong with it, and brings it into view.
                    if (e.target && e.target.checkValidity && !e.target.checkValidity()) {
                        e.preventDefault();
                        this.problem = '';
                        // Brought to the middle of the screen first. Left to the browser, a
                        // field is scrolled only as far as the screen's edge, which is under
                        // the bar pinned at its foot (a scroll margin does not move it there).
                        const missing = e.target.querySelector(':invalid');
                        if (missing) { missing.scrollIntoView({ block: 'center' }); }
                        e.target.reportValidity();
                        return;
                    }
                    if (this.needsConsent) {
                        e.preventDefault();
                        this.say(@json(__('messages.installments_consent_required')), 'installments-consent', 'consent');
                        return;
                    }
                    if (this.turnstileEnabled && !this.turnstileToken) {
                        e.preventDefault();
                        this.say(@json(__('messages.turnstile_verification_failed')), 'turnstile-checkout-widget', 'check');
                        return;
                    }
                    if (this.codesWait(e)) return;
                    this.problem = '';
                    this.saveFormState();
                    const url = new URL(window.location);
                    url.searchParams.set('tickets', 'true');
                    history.replaceState(null, '', url);
                    this.isSubmitting = true;
                },
                // Two bounds, kept apart. ticket.quantity is this row's own limit (its stock,
                // already capped by its own max per order); sharedSeatsRemaining is the house
                // the rows draw from together. Reading one row's number as the house is what
                // let a single "Max Per Order 2" cap every other ticket type.
                //
                // The house applies in every mode, matching the server: combined mode caps
                // the order at the shared quantity (TicketController), and every other mode
                // gets the array_sum check against occurrenceSeatsRemaining(). It only bites
                // once pass advance-bookings hold seats - otherwise the per-row limits
                // already sum to exactly the house.
                //
                // Always returns a finite number: the dropdown iterates over it.
                /**
                 * Props for one ticket's seat picker, as a JSON string on the mount element.
                 *
                 * The picker is a separately-bundled Vue app: this form runs on the global build
                 * with the runtime compiler, and an SFC from the bundle belongs to a different Vue
                 * runtime, so it cannot simply be registered as a child component here.
                 */
                pickerProps() {
                    const allocated = this.tickets.filter(t => t.is_allocated
                        && ! t.sales_ended && ! t.sales_not_started);

                    return JSON.stringify(Object.assign({
                        tickets: allocated.map(t => ({
                            id: t.id,
                            type: t.type,
                            price: t.price,
                            // Formatted here rather than in the picker: this form owns the currency,
                            // and a second money formatter is how a hardcoded symbol gets in.
                            priceLabel: t.price > 0 ? this.formatPrice(t.price) : '',
                            quantity: this.getAvailableQuantity(t),
                            // The server's own per-band ceiling, so the picker refuses the same
                            // thing rather than letting the surplus be silently dropped.
                            maxPerOrder: Number(t.max_per_order) || 0,
                        })),
                        // The REAL order ceiling. This used to be the largest single band's
                        // remaining stock, which is not a cap at all: on a house with 400 seats left
                        // it let one order take 400 while the server clamped every band to
                        // max_tickets_per_order and simply dropped the rest - so seats vanished from
                        // the selection with no message. The refusal also read "the maximum for this
                        // ticket" while enforcing an order-wide limit.
                        perOrderMax: {{ (int) (config('app.max_tickets_per_order') ?: 20) }},
                    }, this.seatingPicker));
                },

                /** The band row shows what the map gave it, since it no longer has its own control. */
                allocatedQtyLabel(ticket) {
                    const n = this.allocatedCounts[ticket.id] || 0;

                    return n ? @json(__('messages.seating_seats_chosen')).replace(':count', n) : '';
                },

                getAvailableQuantity(ticket) {
                    // Passes and add-ons draw on their own pool, never the house, exactly as
                    // TicketController::assertLegTicketsAvailable() has it.
                    if (ticket.is_addon || ticket.is_pass || this.sharedSeatsRemaining === null) {
                        return Math.max(0, ticket.quantity);
                    }

                    const otherSelected = this.tickets
                        .filter(t => t.id !== ticket.id && !t.is_pass)
                        .reduce((total, t) => total + t.selectedQty, 0);

                    return Math.max(0, Math.min(ticket.quantity, this.sharedSeatsRemaining - otherSelected));
                },
                updateTicketQuantities() {
                    // Only the shared house makes one row's availability depend on another's
                    // selection, so there is nothing to re-clamp without it. Called from a
                    // deep watcher on tickets, so it stays a no-op for the common event.
                    if (this.sharedSeatsRemaining !== null) {
                        this.tickets.forEach(ticket => {
                            const available = this.getAvailableQuantity(ticket);
                            if (ticket.selectedQty > available) {
                                ticket.selectedQty = available;
                            }
                        });
                    }
                },
                // Take the bar's message away, if it was about this.
                settle(about) {
                    if (this.problemAbout === about) { this.problem = ''; this.problemAbout = ''; }
                },
                onTicketChange() {
                    this.settle('ticket');
                    this.updateTicketQuantities();
                    this.rebuildGuests();
                    if (this.totalSelectedTickets === 0) {
                        this.addons.forEach(a => a.selectedQty = 0);
                    }
                    if (this.promoCodeValid) {
                        this.applyPromoCode();
                    }
                },
                getTicketById(id) {
                    return this.tickets.find(t => t.id === id) || null;
                },
                {{-- Every question starts with an answer: '' or a dropdown is an empty box where it
                     has "Please select" to say, and a list for the ones that are ticked, read
                     back from the words it was posted as after a refusal. --}}
                startAnswers(fields, values, lists) {
                    Object.entries(fields || {}).forEach(([key, field]) => {
                        if (field.type === 'multiselect') {
                            lists[key] = lists[key] || String(values[key] || '').split(', ').filter(Boolean);
                        } else {
                            values[key] = values[key] ?? '';
                        }
                    });
                },
                rebuildGuests() {
                    if (!this.individualTickets) return;
                    const newGuests = [];
                    this.tickets.forEach(ticket => {
                        for (let i = 0; i < ticket.selectedQty; i++) {
                            newGuests.push({ ticketId: ticket.id, ticketType: ticket.type });
                        }
                    });
                    // Preserve existing guest data where possible
                    for (let i = 0; i < newGuests.length; i++) {
                        if (i < this.guests.length && this.guests[i].ticketId === newGuests[i].ticketId) {
                            newGuests[i].name = this.guests[i].name;
                            newGuests[i].email = this.guests[i].email;
                            newGuests[i].phone = this.guests[i].phone;
                            newGuests[i].ticketCustomValues = this.guests[i].ticketCustomValues || {};
                            newGuests[i].ticketMultiselectValues = this.guests[i].ticketMultiselectValues || {};
                        } else if (i < this.guests.length) {
                            newGuests[i].name = this.guests[i].name;
                            newGuests[i].email = this.guests[i].email;
                            newGuests[i].phone = this.guests[i].phone;
                            newGuests[i].ticketCustomValues = {};
                            newGuests[i].ticketMultiselectValues = {};
                        } else {
                            newGuests[i].name = i === 0 ? this.name : '';
                            newGuests[i].email = i === 0 ? this.email : '';
                            newGuests[i].phone = i === 0 ? this.phone : '';
                            newGuests[i].ticketCustomValues = {};
                            newGuests[i].ticketMultiselectValues = {};
                        }
                        if (this.individualTicketFields) {
                            this.startAnswers(this.getTicketById(newGuests[i].ticketId)?.custom_fields, newGuests[i].ticketCustomValues, newGuests[i].ticketMultiselectValues);
                        }
                    }
                    this.guests = newGuests;
                    // Sync guest[0] back to top-level fields when switching to single form
                    if (this.guests.length > 0) {
                        this.name = this.guests[0].name || this.name;
                        this.email = this.guests[0].email || this.email;
                        this.phone = this.guests[0].phone || this.phone;
                    }
                },
                /**
                 * Hand this event's selection to the cart widget in the guest layout.
                 *
                 * Only what the server needs to re-resolve and re-price the leg is stored, plus a
                 * label for the panel. Nothing about price is trusted on the way back in: checkout
                 * re-reads every ticket from the database.
                 */
                /**
                 * The first required custom field (the event's, or a selected ticket's) left
                 * empty, as its element on the page, or null. Multi-selects carry no `required`
                 * on checkout either, so they are not asked here.
                 */
                firstMissingCustomField() {
                    var empty = function (value) { return value === undefined || value === null || String(value).trim() === ''; };
                    var find = function (id) { return document.getElementById(id); };

                    for (var [key, field] of Object.entries(this.eventCustomFields || {})) {
                        if (field.required && field.type !== 'multiselect' && empty(this.eventCustomValues[key])) {
                            var el = find('event_custom_' + key);
                            if (el) { return el; }
                        }
                    }

                    if (this.showGuestForms) {
                        return null;
                    }

                    for (var ticket of this.tickets) {
                        if (! (ticket.selectedQty > 0) || ! ticket.custom_fields) {
                            continue;
                        }
                        for (var [tkey, tfield] of Object.entries(ticket.custom_fields)) {
                            if (tfield.required && tfield.type !== 'multiselect' && empty(ticket.custom_values && ticket.custom_values[tkey])) {
                                var tel = find('ticket_custom_' + ticket.id + '_' + tkey);
                                if (tel) { return tel; }
                            }
                        }
                    }

                    return null;
                },
                addToCart() {
                    if (this.seatsBlocked) { this.showSeatProblem(); return; }

                    // Checkout has the browser refuse an empty required field; the cart posts from
                    // another form, so the same refusal is asked for here, on the field itself.
                    var missing = this.firstMissingCustomField();
                    if (missing) {
                        if (missing.reportValidity) { missing.reportValidity(); } else { missing.focus(); }
                        return;
                    }

                    var leg = {
                        event_id: @json(\App\Utils\UrlUtils::encodeId($event->id)),
                        event_date: this.event_date,
                        event_name: @json($event->translatedName()),
                        // So the cart knows whether to ask for a phone. The server unions these
                        // across legs in TicketCheckoutRequest and enforces them there; these
                        // copies only decide whether the field is rendered.
                        ask_phone: @json((bool) $event->ask_phone),
                        require_phone: @json((bool) $event->require_phone),
                        // Display only, so the panel can show a running total instead of asking
                        // the buyer to check out blind. Checkout re-reads every price from the
                        // database and never looks at these.
                        currency: @json($event->ticket_currency_code),
                        prices: {},
                        tickets: {},
                        addons: {},
                        promo_code: this.promoCode || null,
                        // Order-level, not part of the leg: the cart lifts this straight back out.
                        // It is what lets the cart panel stop asking for a name and email the buyer
                        // has just typed into this form.
                        buyer: { name: this.name, email: this.email, phone: this.phone },
                        // Display only, like `prices`. Checkout claims seats from the SESSION hold
                        // token and never reads these - but a basket that says "4 tickets" for a
                        // seated event tells the buyer nothing about what they are holding, or that
                        // it is on a clock.
                        seat_labels: this.seatLabels.slice(),
                        seats_expire_at: this.seatsExpireAt,
                    };

                    this.tickets.forEach(function (ticket) {
                        if (ticket.selectedQty > 0) {
                            leg.tickets[ticket.id] = ticket.selectedQty;
                            leg.prices[ticket.id] = Number(ticket.price) || 0;
                        }
                    });
                    this.addons.forEach(function (addon) {
                        if (addon.selectedQty > 0) {
                            leg.addons[addon.id] = addon.selectedQty;
                        }
                    });

                    if (Object.keys(leg.tickets).length === 0) {
                        return;
                    }

                    // The answers to the event's and the tickets' custom fields, as the checkout
                    // form would post them. The leg used to carry none, so a sale paid for
                    // from the cart stored no answers while the same sale from Checkout did.
                    var joinMulti = function (values) { return (values || []).join(', '); };
                    var eventCustom = {};
                    var self0 = this;
                    Object.entries(this.eventCustomFields || {}).forEach(function ([key, field]) {
                        var value = field.type === 'multiselect'
                            ? joinMulti(self0.eventMultiselectValues[key])
                            : self0.eventCustomValues[key];
                        if (value !== undefined && value !== null && value !== '') {
                            eventCustom[key] = value;
                        }
                    });
                    leg.event_custom_values = eventCustom;

                    var ticketCustom = {};
                    this.tickets.forEach(function (ticket) {
                        if (! (ticket.selectedQty > 0) || ! ticket.custom_fields) {
                            return;
                        }
                        var values = {};
                        Object.entries(ticket.custom_fields).forEach(function ([key, field]) {
                            var value = field.type === 'multiselect'
                                ? joinMulti(ticket.multiselect_values && ticket.multiselect_values[key])
                                : ticket.custom_values && ticket.custom_values[key];
                            if (value !== undefined && value !== null && value !== '') {
                                values[key] = value;
                            }
                        });
                        if (Object.keys(values).length) {
                            ticketCustom[ticket.id] = values;
                        }
                    });
                    leg.ticket_custom_values = ticketCustom;
                    // The cart keeps its legs in localStorage, and answers can be private (a
                    // field not on the event page): dated, so the cart forgets them after 30 days
                    // as it forgets the buyer's details (guest-cart's answersExpired()).
                    leg.custom_values_saved_at = Date.now();

                    window.dispatchEvent(new CustomEvent('es-cart-add', { detail: leg }));

                    this.addedToCart = true;
                    var self = this;
                    setTimeout(function () { self.addedToCart = false; }, 2500);
                },
                /**
                 * Take the buyer to the seat, rather than leaving them to work out why a button
                 * did nothing. The reason is already rendered beside the button; this is for the
                 * seat itself, which can be a long way up the page.
                 */
                showSeatProblem() {
                    // Always present when blocked: the verdict and the notice are the same thing.
                    var el = document.getElementById('seatpick-warning');
                    if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                },
                saveFormState() {
                    try {
                        const state = {
                            ticketQtys: {},
                            addonQtys: {},
                            name: this.name,
                            email: this.email,
                            phone: this.phone,
                            guests: this.guests.map(g => ({
                                ticketId: g.ticketId,
                                name: g.name,
                                email: g.email,
                                phone: g.phone,
                                ticketCustomValues: g.ticketCustomValues || {},
                                ticketMultiselectValues: g.ticketMultiselectValues || {},
                            })),
                            eventCustomValues: this.eventCustomValues,
                            eventMultiselectValues: this.eventMultiselectValues,
                            ticketCustomValues: {},
                            ticketMultiselectValues: {},
                            promoCode: this.promoCode,
                            giftCardCode: this.giftCardCode,
                            donationChoice: this.donationChoice,
                            donationOther: this.donationOther,
                        };
                        this.tickets.forEach(t => {
                            state.ticketQtys[t.id] = t.selectedQty;
                            if (t.custom_values && Object.keys(t.custom_values).length) {
                                state.ticketCustomValues[t.id] = t.custom_values;
                            }
                            state.ticketMultiselectValues[t.id] = t.multiselect_values;
                        });
                        this.addons.forEach(a => {
                            state.addonQtys[a.id] = a.selectedQty;
                        });
                        sessionStorage.setItem(this.storageKey, JSON.stringify(state));
                    } catch (e) {}
                },
                restoreFormState() {
                    try {
                        const raw = sessionStorage.getItem(this.storageKey);
                        if (!raw) return;
                        const state = JSON.parse(raw);
                        sessionStorage.removeItem(this.storageKey);

                        // Restore ticket quantities
                        if (state.ticketQtys) {
                            this.tickets.forEach(t => {
                                if (state.ticketQtys[t.id] !== undefined) {
                                    t.selectedQty = Math.min(state.ticketQtys[t.id], t.quantity);
                                }
                            });
                        }

                        // Restore add-on quantities
                        if (state.addonQtys) {
                            this.addons.forEach(a => {
                                if (state.addonQtys[a.id] !== undefined) {
                                    a.selectedQty = Math.min(state.addonQtys[a.id], a.quantity);
                                }
                            });
                        }

                        // Restore top-level fields
                        if (state.name) this.name = state.name;
                        if (state.email) this.email = state.email;
                        if (state.phone) this.phone = state.phone;

                        // The codes, tried again once the page is up (created()), and the donation
                        ['promoCode', 'giftCardCode', 'donationChoice', 'donationOther'].forEach(key => {
                            if (state[key]) this[key] = state[key];
                        });

                        // Restore the answers, the event's and then each ticket's
                        Object.assign(this.eventCustomValues, state.eventCustomValues);
                        Object.assign(this.eventMultiselectValues, state.eventMultiselectValues);
                        this.tickets.forEach(t => {
                            Object.assign(t.custom_values, state.ticketCustomValues?.[t.id]);
                            Object.assign(t.multiselect_values, state.ticketMultiselectValues?.[t.id]);
                        });

                        // Rebuild guests with restored quantities
                        this.rebuildGuests();

                        // Overlay saved guest data
                        if (state.guests && state.guests.length) {
                            state.guests.forEach((saved, i) => {
                                if (i < this.guests.length) {
                                    this.guests[i].name = saved.name || '';
                                    this.guests[i].email = saved.email || '';
                                    this.guests[i].phone = saved.phone || '';
                                    Object.assign(this.guests[i].ticketCustomValues, saved.ticketCustomValues);
                                    Object.assign(this.guests[i].ticketMultiselectValues, saved.ticketMultiselectValues);
                                }
                            });
                        }

                        // Sync first guest to top-level
                        if (this.guests.length > 0) {
                            this.name = this.guests[0].name || this.name;
                            this.email = this.guests[0].email || this.email;
                            this.phone = this.guests[0].phone || this.phone;
                        }
                    } catch (e) {}
                },
                @if ($event->country_code_phone)
                initPrimaryIntlTel() {
                    const input = document.getElementById('phone_input');
                    const hidden = document.getElementById('phone_hidden');
                    if (!input || !hidden) return;
                    const iti = window.intlTelInput(input, {
                        utilsScript: '{{ asset('vendor/intl-tel-input/js/utils.js') }}',
                        initialCountry: '{{ strtolower($role->country_code ?? 'us') }}',
                        separateDialCode: true,
                        strictMode: true,
                        nationalMode: false,
                        autoPlaceholder: 'off',
                    });
                    const vm = this;
                    function updateHidden() {
                        var number = iti.getNumber();
                        hidden.value = number || '';
                        vm.phone = number || '';
                    }
                    input.addEventListener('change', updateHidden);
                    input.addEventListener('input', updateHidden);
                    input.addEventListener('countrychange', updateHidden);
                    if (this.phone) {
                        iti.setNumber(this.phone);
                    }
                },
                initGuestIntlTel() {
                    // Destroy previous instances
                    this.guestItiInstances.forEach(iti => iti.destroy());
                    this.guestItiInstances = [];
                    if (!this.showGuestForms) return;
                    this.guests.forEach((guest, gIndex) => {
                        const input = document.getElementById('guest_phone_' + gIndex);
                        if (!input) return;
                        const iti = window.intlTelInput(input, {
                            utilsScript: '{{ asset('vendor/intl-tel-input/js/utils.js') }}',
                            initialCountry: '{{ strtolower($role->country_code ?? 'us') }}',
                            separateDialCode: true,
                            strictMode: true,
                            nationalMode: false,
                            autoPlaceholder: 'off',
                        });
                        const vm = this;
                        function updateHidden() {
                            var number = iti.getNumber();
                            vm.guests[gIndex].phone = number || '';
                        }
                        input.addEventListener('change', updateHidden);
                        input.addEventListener('input', updateHidden);
                        input.addEventListener('countrychange', updateHidden);
                        // Set initial value if guest already has a phone number
                        if (guest.phone) {
                            iti.setNumber(guest.phone);
                        }
                        vm.guestItiInstances.push(iti);
                    });
                },
                @endif
                {{-- One question to the server, in the language this page is read in. --}}
                ask(url, body) {
                    return fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify(Object.assign({
                            event_id: @json(\App\Utils\UrlUtils::encodeId($event->id)),
                            lang: @json($role->displayLanguageCode()),
                        }, body)),
                    }).then(async response => {
                        {{-- A refused field is said in its own words ("Error" was all it said). --}}
                        if (response.status === 422) return { valid: false, success: false, message: Object.values((await response.json()).errors)[0][0] };
                        if (!response.ok) throw new Error('Request failed');
                        return response.json();
                    });
                },
                {{-- A code typed and never applied: Checkout dropped it without a word and took the
                     full price. It is applied first, and the order goes on by itself. One that is
                     refused is said in the bar and stops the order once; pressed again, the
                     buyer has been told. True where the order waits. --}}
                codesWait(e) {
                    const left = () => [
                        ['promo-code-input', this.promoCode, this.promoCodeValid, this.promoCodeMessage, this.applyPromoCode],
                        ['gift-card-input', this.giftCardCode, this.giftCardValid, this.giftCardMessage, this.applyGiftCard],
                    ].filter(([id, code, valid]) => code.trim() && !valid && document.getElementById(id));
                    const untried = left().filter(([, , , message]) => !message);
                    if (!untried.length) return false;
                    e.preventDefault();
                    this.isSubmitting = true;
                    Promise.all(untried.map(([, , , , apply]) => apply())).then(() => {
                        this.isSubmitting = false;
                        const refused = left()[0];
                        if (refused) {
                            this.say(refused[3], refused[0], 'code');
                        } else {
                            this.$nextTick(() => e.target.requestSubmit());
                        }
                    });
                    return true;
                },
                applyPromoCode() {
                    if (this.isValidatingPromo) return this.promoAsked;
                    if (!this.promoCode.trim()) return;

                    const tickets = Object.fromEntries(this.tickets.filter(t => t.selectedQty > 0).map(t => [t.id, t.selectedQty]));

                    if (Object.keys(tickets).length === 0) {
                        this.promoCodeMessage = @json(__('messages.please_select_ticket'));
                        this.promoCodeValid = false;
                        return;
                    }

                    this.isValidatingPromo = true;
                    this.promoCodeMessage = '';

                    return this.promoAsked = this.ask(@json(route('promo_code.validate', ['subdomain' => $subdomain])), { code: this.promoCode.trim(), tickets: tickets })
                        .catch(() => ({ valid: false, message: @json(__('messages.something_went_wrong')) }))
                        .then(data => {
                            this.isValidatingPromo = false;
                            this.promoCodeValid = data.valid;
                            this.promoCodeMessage = data.message;
                            this.discountAmount = data.valid ? parseFloat(data.discount_amount) : 0;
                        });
                },
                removePromoCode() {
                    this.promoCode = '';
                    this.promoCodeValid = false;
                    this.promoCodeMessage = '';
                    this.discountAmount = 0;
                },
                applyGiftCard() {
                    if (this.isValidatingGiftCard) return this.giftCardAsked;
                    if (!this.giftCardCode.trim()) return;

                    this.isValidatingGiftCard = true;
                    this.giftCardMessage = '';

                    return this.giftCardAsked = this.ask(@json(route('gift_card.validate', ['subdomain' => $subdomain])), { code: this.giftCardCode.trim() })
                        .catch(() => ({ valid: false, message: @json(__('messages.something_went_wrong')) }))
                        .then(data => {
                            this.isValidatingGiftCard = false;
                            this.giftCardValid = data.valid;
                            this.giftCardMessage = data.message;
                            this.giftCardBalance = data.valid ? parseFloat(data.balance) : 0;
                        });
                },
                removeGiftCard() {
                    this.giftCardCode = '';
                    this.giftCardValid = false;
                    this.giftCardMessage = '';
                    this.giftCardBalance = 0;
                },
                hideForm() {
                    window.dispatchEvent(new CustomEvent('hide-event-form'));
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                },
                joinWaitlist() {
                    if (!this.name.trim() || !this.email.trim() || this.waitlistSubmitting) return;
                    this.waitlistSubmitting = true;
                    this.waitlistMessage = '';

                    this.ask(@json(route('waitlist.join', ['subdomain' => $subdomain])), {
                            event_date: @json($date ?? request()->date),
                            name: this.name.trim(),
                            email: this.email.trim(),
                            website: this.website,
                        })
                        .catch(() => ({ success: false, message: @json(__('messages.something_went_wrong')) }))
                        .then(data => {
                            this.waitlistSubmitting = false;
                            this.waitlistMessage = data.message;
                            this.waitlistSuccess = data.success;
                        });
                }
            },
            watch: {
                tickets: {
                    handler() {
                        this.updateTicketQuantities();
                    },
                    deep: true
                },
                ticketSelectionKey() {
                    if (this.promoCodeValid) {
                        this.applyPromoCode();
                    }
                },
                totalSelectedTickets(newVal, oldVal) {
                    if (newVal > 0 && oldVal === 0 && !this.promoCodeValid) {
                        this.applyPromoCode();
                    }
                },
                @if ($event->country_code_phone)
                showGuestForms(newVal) {
                    if (newVal) {
                        this.$nextTick(() => this.initGuestIntlTel());
                    } else {
                        this.$nextTick(() => this.initPrimaryIntlTel());
                    }
                },
                'guests.length'() {
                    this.$nextTick(() => this.initGuestIntlTel());
                },
                @endif
            },
        }).mount('#ticket-selector[data-vue-root]');
    });
</script>
</x-slot>

@if ($event->hasAllocatedSeating())
    @vite('resources/js/seating-picker.js')
@endif
<div id="ticket-selector" class="gk-p-tix" data-vue-root>
    {{-- novalidate: the browser's own check runs BEFORE the submit event and stops at the first
         empty required field in the page, which is now the name, below the tickets. So pressing
         Checkout with nothing chosen asked for a name. validateForm() asks for a ticket first and
         then hands the rest back to the browser (reportValidity()). --}}
    <form action="{{ route('event.checkout', ['subdomain' => $subdomain]) }}" method="post" novalidate v-on:submit="validateForm"
        @if (request()->embed && payment_gateways()->redirectsOffsite($event->payment_method)) target="_top" @endif>
        @csrf
        <input type="hidden" name="event_id" value="{{ \App\Utils\UrlUtils::encodeId($event->id) }}">
        <input type="hidden" name="event_date" value="{{ $date }}">
        <input type="hidden" name="subdomain" value="{{ $subdomain }}">
        {{-- The promoter link this visit came through (PromoterLinks): an embedded checkout may keep no session. --}}
        @if ($promoterVia = \App\Services\Ticketing\PromoterLinks::codeForForm(\App\Http\Sessions\PromoterTrails::read(request()), $event))
        <input type="hidden" name="via" value="{{ $promoterVia }}">
        @endif
        {{-- vmodel: the waitlist panel below sits inside this form and posts by fetch,
             so joinWaitlist() reads the same field rather than rendering a second one. --}}
        <x-honeypot vmodel="website" />
        @if (request()->embed)
        <input type="hidden" name="embed" value="true">
        @endif
        {{-- The language the guest is reading this page in, so their ticket mails follow it
             (Sale::guestReads() takes only this schedule's two languages). --}}
        <input type="hidden" name="lang" value="{{ $role->displayLanguageCode() }}">

        @if (session('error'))
        {{-- v-pre: a refusal can name an event (TicketCheckoutController::refuseCartLeg()), and this is
             inside the form's Vue mount, where a name holding a mustache would be compiled. --}}
        <div v-pre class="gk-note gk-note-bad mb-6">
            {{ session('error') }}
        </div>
        @endif

        {{-- Nothing can be bought right now: every ticket is sold, or none is inside its sales
             window. The total and the button row below are hidden in that state, so without this
             notice the form had no word of explanation and no way out. It is reached by the
             Tickets button where the owner shows unavailable tickets, and by an old link, a shared
             ?tickets=true address, the embed or a page left open everywhere else. The wording is
             the server's (EventSelling::ticketSale()), not a guess made from the rows the page was sent.
             The [v-cloak] rule is this file's own: the embed has no other, and without one this
             notice was on screen until Vue started, on an event whose tickets were on sale. --}}
        <style {!! nonce_attr() !!}>#ticket-selector [v-cloak] { display: none; }</style>
        @php
            $ticketSaleState = (new \App\Services\Ticketing\EventSelling($event))->ticketSaleState($date ?? request()->date);
            $ticketSaleStateLabel = [
                'not_started' => __('messages.sales_not_started'),
                'ended' => __('messages.ticket_sales_ended'),
            ][$ticketSaleState] ?? __('messages.sold_out');
        @endphp
        <div v-if="isAllSoldOut" v-cloak id="tickets-unavailable" data-sale-state="{{ $ticketSaleState }}" role="status"
            class="gk-note gk-note-warn gk-tx-closed mb-6">
            <svg class="gk-note-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.500-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
            </svg>
            <p class="gk-note-body gk-tx-closed-text">{{ $ticketSaleStateLabel }}</p>
            @if (! request()->embed)
            {{-- The waitlist block below carries its own Cancel; this is for when there is none. --}}
            <button type="button" @click="hideForm" v-if="!waitlistOpen"
                class="gk-tx-closed-btn">
                {{ __('messages.close') }}
            </button>
            @endif
        </div>

        @if ($errors->any() && !$errors->has('name') && !$errors->has('email') && !$errors->has('phone') && !$errors->has('password') && !$errors->has('cf-turnstile-response'))
        <div class="gk-note gk-note-bad mb-6">
            {{ __('messages.error') }}
        </div>
        @endif

        {{-- The card's name, as the mailing list's band has one. The word is the owner's
             (customLabel), so it is printed under v-pre, on a span: v-pre on the heading itself
             would skip its v-if too. --}}
        <h2 v-if="!isPaymentLinkMode" class="gk-tx-head"><span v-pre>{{ $role->customLabel('tickets') }}</span></h2>

        {{-- ONE picker for the whole venue, full width, above the bands.
             It used to be one instance per band, mounted in the narrow right-hand cell of a ticket
             row - which gave the seat map 22% of the screen, and, because each instance posted only
             its own seats while the server replaces the session's whole selection, made picking in
             a second band silently release the first. --}}
        @if ($event->hasAllocatedSeating())
        <div v-if="!isPaymentLinkMode && !isAllSoldOut" class="mb-6 w-full seating-picker-mount" :data-props="pickerProps()"></div>
        @endif

        {{-- The ticket types as rows of the card, each set off by a hairline: what it is and
             what it costs at the start, how many at the end. --}}
        <div class="gk-tx-list">
        <template v-for="(ticket, index) in tickets" :key="ticket.id">
        <div v-if="!isPaymentLinkMode && (!isAllSoldOut || ticket.sales_ended || ticket.sales_not_started)" class="gk-tx-row" :class="{'gk-tx-off': ticket.sales_ended || ticket.sales_not_started}">
            <div class="gk-tx-row-main">
                <div class="gk-tx-row-text">
                    <h3 class="gk-tx-name">@{{ ticket.type }}</h3>
                    <span v-if="ticket.is_pass" class="gk-chip gk-chip-accent gk-tx-pass">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 5h14a2 2 0 012 2v3a2 2 0 000 4v3a2 2 0 01-2 2H5a2 2 0 01-2-2v-3a2 2 0 000-4V7a2 2 0 012-2z"/></svg>
                        <template v-if="ticket.pass_usage_type === 'per_occurrence'">{{ __('messages.season_pass') }} &middot; {{ __('messages.pass_valid_all_dates') }}</template>
                        <template v-else-if="ticket.pass_usage_type === 'total' && ticket.pass_max_uses">{{ __('messages.subscription') }} &middot; @{{ ticket.pass_max_uses }} {{ __('messages.visits') }}</template>
                        <template v-else-if="ticket.pass_usage_type === 'unlimited'">{{ __('messages.subscription') }} &middot; {{ __('messages.pass_unlimited_visits') }}</template>
                        <template v-else>{{ __('messages.subscription') }}</template>
                    </span>
                    <p v-if="ticket.is_pass && ticket.pass_allow_booking" class="gk-tx-hint gk-tx-accent">{{ __('messages.pass_book_after_purchase') }}</p>
                    <p v-if="ticket.is_pass && ticket.pass_allow_booking && passCancelPolicyHintText(ticket)" class="gk-tx-hint">@{{ passCancelPolicyHintText(ticket) }}</p>
                    <p v-if="ticket.description" class="gk-tx-desc" v-html="ticket.description"></p>
                    <p class="gk-tx-price"><template v-if="!ticket.price && donationOffered">{{ __('messages.free_donations_welcome') }}</template><template v-else-if="!ticket.price">{{ __('messages.free') }}</template><template v-else>@{{ formatPrice(ticket.price) }}</template></p>
                    <p v-if="ticket.price && ticket.volume_discount && ticket.volume_discount.min_quantity" class="gk-tx-hint">@{{ volumeDiscountHintText(ticket) }}</p>
                    {{-- The affordability hook, on the price line where the sticker shock is. This
                         is what BNPL checkouts put next to a price and the reason the option
                         converts at all; the decision itself stays down by the total, where the
                         post-discount figure is finally known. --}}
                    <p v-if="installmentsTeaserFor(ticket)" class="gk-tx-hint">@{{ installmentsTeaserFor(ticket) }}</p>
                </div>
                <div class="gk-tx-row-end">
                    <p v-if="ticket.sales_ended" class="gk-tx-state">{{ __('messages.sales_ended') }}</p>
                    <p v-else-if="ticket.sales_not_started" class="gk-tx-state">{{ __('messages.sales_not_started') }}</p>
                    <p v-else-if="getAvailableQuantity(ticket) === 0" class="gk-tx-state">{{ __('messages.sold_out') }}</p>
                    {{-- Allocated bands have no quantity control of their own: the venue map above
                         owns the whole selection and posts a tickets[] line per band. --}}
                    <p v-else-if="ticket.is_allocated" class="gk-tx-state gk-tx-state-sm">
                        @{{ allocatedQtyLabel(ticket) }}
                    </p>
                    <p v-else>
                    <select
                        v-model="ticket.selectedQty"
                        @change="onTicketChange"
                        class="block gk-tx-field gk-tx-qty"
                        :aria-label="ticket.type"
                        :name="`tickets[${ticket.id}]`" :id="`ticket-${index}`"
                    >
                        <option :value="0">0</option>
                        <template v-for="n in getAvailableQuantity(ticket)">
                            <option :value="n" :selected="ticket.selectedQty === n">@{{ n }}</option>
                            </template>
                        </select>
                    </p>
                </div>
            </div>

            <!-- Ticket-level Custom Fields (shown when ticket is selected, hidden when per-guest fields are active) -->
            <div v-if="ticket.selectedQty > 0 && ticket.custom_fields && Object.keys(ticket.custom_fields).length > 0 && !showGuestForms" class="gk-tx-subfields">
                <div v-for="(field, fieldKey) in ticket.custom_fields" :key="fieldKey" class="mb-3">
                    <label :for="`ticket_custom_${ticket.id}_${fieldKey}`" class="gk-tx-lab">
                        @{{ field.name }}@{{ field.required ? ' *' : '' }}
                    </label>
                    <!-- Text input -->
                    <input v-if="field.type === 'string'" type="text"
                        :name="`ticket_custom_values[${ticket.id}][${fieldKey}]`"
                        :id="`ticket_custom_${ticket.id}_${fieldKey}`"
                        v-model="ticket.custom_values[fieldKey]"
                        :required="field.required"
                        class="mt-1 block w-full gk-tx-field" />
                    <!-- Multiline text -->
                    <textarea v-else-if="field.type === 'multiline_string'"
                        :name="`ticket_custom_values[${ticket.id}][${fieldKey}]`"
                        :id="`ticket_custom_${ticket.id}_${fieldKey}`"
                        v-model="ticket.custom_values[fieldKey]"
                        :required="field.required"
                        rows="2"
                        dir="auto"
                        class="mt-1 block w-full gk-tx-field"></textarea>
                    <!-- Yes/No switch -->
                    <div v-else-if="field.type === 'switch'" class="mt-1">
                        <select :name="`ticket_custom_values[${ticket.id}][${fieldKey}]`"
                            :id="`ticket_custom_${ticket.id}_${fieldKey}`"
                            v-model="ticket.custom_values[fieldKey]"
                            :required="field.required"
                            class="block w-full gk-tx-field">
                            <option value="">{{ __('messages.please_select') }}</option>
                            <option value="Yes">{{ __('messages.yes') }}</option>
                            <option value="No">{{ __('messages.no') }}</option>
                        </select>
                    </div>
                    <!-- Date picker -->
                    <input v-else-if="field.type === 'date'" type="date"
                        :name="`ticket_custom_values[${ticket.id}][${fieldKey}]`"
                        :id="`ticket_custom_${ticket.id}_${fieldKey}`"
                        v-model="ticket.custom_values[fieldKey]"
                        :required="field.required"
                        class="mt-1 block w-full gk-tx-field" />
                    <!-- Dropdown -->
                    <select v-else-if="field.type === 'dropdown'"
                        :name="`ticket_custom_values[${ticket.id}][${fieldKey}]`"
                        :id="`ticket_custom_${ticket.id}_${fieldKey}`"
                        v-model="ticket.custom_values[fieldKey]"
                        :required="field.required"
                        class="mt-1 block w-full gk-tx-field">
                        <option value="">{{ __('messages.please_select') }}</option>
                        <option v-for="option in (field.options || '').split(',')" :key="option.trim()" :value="option.trim()">@{{ option.trim() }}</option>
                    </select>
                    <!-- Multi-select -->
                    <div v-else-if="field.type === 'multiselect'" class="mt-1 space-y-1">
                        <input type="hidden" :name="`ticket_custom_values[${ticket.id}][${fieldKey}]`" :value="(ticket.multiselect_values && ticket.multiselect_values[fieldKey] || []).join(', ')">
                        <label v-for="option in (field.options || '').split(',')" :key="option.trim()" class="flex items-center gap-2 text-sm gk-tx-ink">
                            <input type="checkbox" :value="option.trim()"
                                v-model="ticket.multiselect_values[fieldKey]"
                                class="gk-tx-check" />
                            @{{ option.trim() }}
                        </label>
                    </div>
                </div>
            </div>
        </div>
        </template>
        </div>

        <!-- Add-ons -->
        <div v-if="addons.length > 0 && totalSelectedTickets > 0 && !isPaymentLinkMode && !isAllSoldOut" class="gk-tx-sec">
            <h3 class="gk-label">{{ __('messages.add_ons') }}</h3>
            <div class="gk-tx-list gk-tx-list-sub">
            <div v-for="(addon, aIndex) in addons" :key="addon.id" class="gk-tx-row">
                <div class="gk-tx-row-main">
                    <div class="gk-tx-row-text gk-tx-addon">
                        <img v-if="addon.image_url" :src="addon.image_url" :alt="addon.type"
                            class="gk-tx-addon-img" />
                        <div>
                            <h4 class="gk-tx-name gk-tx-name-sm">@{{ addon.type }}</h4>
                            <p v-if="addon.description" class="gk-tx-desc" v-html="addon.description"></p>
                            <p class="gk-tx-price"><template v-if="!addon.price">{{ __('messages.free') }}</template><template v-else>@{{ formatPrice(addon.price) }}</template></p>
                        </div>
                    </div>
                    <div class="gk-tx-row-end">
                        <p v-if="getAvailableQuantity(addon) === 0" class="gk-tx-state">{{ __('messages.sold_out') }}</p>
                        <select v-else
                            v-model="addon.selectedQty"
                            :aria-label="addon.type"
                            class="block gk-tx-field gk-tx-qty"
                        >
                            <option :value="0">0</option>
                            <template v-for="n in getAvailableQuantity(addon)">
                                <option :value="n">@{{ n }}</option>
                            </template>
                        </select>
                    </div>
                </div>
                <input type="hidden" :name="`addons[${addon.id}]`" :value="addon.selectedQty">
            </div>
            </div>
        </div>

        {{-- Who it is for, AFTER what is being bought. The form used to open on a name field, with
             the tickets and their prices below it: on a phone that was a keyboard over a page that
             had not yet said what anything cost. --}}
        {{-- Not over the per-guest cards, which have a heading of their own; and with no room
             above it where nothing is above it (a payment link has no rows to choose from). --}}
        <h3 v-if="(!isAllSoldOut || waitlistOpen) && !showGuestForms" v-cloak :class="isPaymentLinkMode ? 'mt-0' : 'gk-tx-sec'" class="gk-label">{{ __('messages.your_details') }}</h3>
        {{-- Nobody is asked for a name where there is nothing to give it for: nothing to buy,
             and no waitlist (which reads these same two fields). --}}
        <div v-if="!showGuestForms && (!isAllSoldOut || waitlistOpen)" class="gk-tx-fields">
        <div>
            <label for="name" class="gk-tx-lab">{{ __('messages.name') . ' *' }}</label>
            <input type="text" name="name" id="name" class="mt-1 block w-full gk-tx-field"
                v-model="name" required autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div>
            <label for="email" class="gk-tx-lab">{{ __('messages.email') . ' *' }}</label>
            <input type="email" name="email" id="email" class="mt-1 block w-full gk-tx-field"
                v-model="email" required autocomplete="email" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />

            @if (! auth()->check() && config('app.hosted') && ! request()->embed)
                <div class="mt-5">
                    <div class="flex items-center">
                        <input id="create_account" name="create_account" type="checkbox"
                            v-model="createAccount" value="1"
                            class="gk-tx-check">
                        <label for="create_account" class="ms-3 block gk-tx-checklab">
                            {{ __('messages.create_account') }}
                        </label>
                    </div>

                    <div class="mt-6" v-if="createAccount">
                        <label for="password" class="gk-tx-lab">{{ __('messages.password') . ' *' }}</label>
                        <div class="relative mt-1">
                            <input :type="showPassword ? 'text' : 'password'" name="password" id="password" class="block w-full pe-10 gk-tx-field"
                                v-model="password" required autocomplete="new-password" />
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                class="absolute inset-y-0 end-0 flex items-center pe-3 gk-tx-eye"
                            >
                                <svg v-show="!showPassword" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <svg v-show="showPassword" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="display: none;">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.542-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.542 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                </svg>
                            </button>
                        </div>
                        <x-input-error class="mt-2" :messages="$errors->get('password')" />
                    </div>

                    <div class="mt-3">
                        <div class="relative flex items-start">
                            <div class="flex h-6 items-center">
                                <input id="terms" name="terms" type="checkbox" required
                                    class="gk-tx-check">
                            </div>
                            <div class="ms-3 text-sm leading-6">
                                <label for="terms" class="gk-tx-checklab">
                                    {!! str_replace([':terms', ':privacy'], [
                                        '<a href="' . policy_url('terms') . '" target="_blank" class="gk-link"> ' . __('messages.terms_of_service') . '</a>',
                                        '<a href="' . policy_url('privacy') . '" target="_blank" class="gk-link">' . __('messages.privacy_policy') . '</a>'
                                    ], __('messages.i_accept_the_terms_and_privacy')) !!}
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Audience opt-in. See event/rsvp.blade.php for the reasoning; the two forms mirror
                 each other. Unchecked by default, and no v-model: this form posts natively
                 (v-on:submit only validates), so the browser submits a plain named checkbox. --}}
            {{-- Rendered for signed-in buyers too. captureAudienceOptIn()'s own docblock counts
                 "every signed-in buyer" among the uncaptured, and holding an account is not the
                 same as having asked this schedule for anything - most signed-in buyers on the
                 platform have never followed the schedule they are buying from.

                 STILL UNCHECKED. Showing the box to more people is a visibility fix; pre-ticking it
                 would be a consent change, and GDPR Art. 4(11) wants an affirmative act. See the
                 comment above for why a pre-ticked box on the shared platform mailer would also
                 damage deliverability for every other schedule. --}}
            @if (! request()->embed && $event->creatorRole)
                <div class="mt-5 flex items-start">
                    <input id="audience_opt_in" name="audience_opt_in" type="checkbox" value="1"
                        class="mt-1 gk-tx-check">
                    {{-- v-pre: the schedule name is user-controlled and this label sits inside a
                         Vue mount (#rsvp-form / #ticket-selector), so without it a name like
                         "{{constructor.constructor('...')()}}" is compiled as a template and runs.
                         Same guard as the custom-content block further down this file. --}}
                    <label for="audience_opt_in" v-pre class="ms-3 block gk-tx-checklab">
                        {{ __('messages.audience_opt_in_label', ['schedule' => $event->creatorRole->name]) }}
                    </label>
                </div>
            @endif
        </div>

        <div v-if="askPhone">
            <label for="phone_input" class="gk-tx-lab">{{ __('messages.phone_number') }}<span v-if="requirePhone"> *</span></label>
            @if ($event->country_code_phone)
            <input type="hidden" name="phone" id="phone_hidden" v-model="phone">
            <input type="tel" id="phone_input" class="mt-1 block w-full gk-tx-field"
                :required="requirePhone" autocomplete="tel" />
            @else
            <input type="tel" name="phone" id="phone_input" class="mt-1 block w-full gk-tx-field"
                v-model="phone" :required="requirePhone" autocomplete="tel" />
            @endif
            <x-input-error class="mt-2" :messages="$errors->get('phone')" />
        </div>
        </div>

        <!-- Per-Guest Forms (Individual Tickets) -->
        <div v-if="showGuestForms">
            <h3 class="gk-label gk-tx-sec">{{ __('messages.guest_information') }}</h3>
            <div v-for="(guest, gIndex) in guests" :key="gIndex" class="gk-tx-guest">
                <h4 class="gk-tx-guest-name">
                    {{ __('messages.guest_n', ['n' => '']) }}@{{ gIndex + 1 }} (@{{ guest.ticketType }})
                    <span v-if="gIndex === 0" class="gk-tx-ink3"> - {{ __('messages.you') }}</span>
                </h4>
                <div class="mb-3">
                    <label :for="'guest_name_' + gIndex" class="gk-tx-lab">{{ __('messages.name') }} *</label>
                    <input type="text" :id="'guest_name_' + gIndex" v-model="guest.name" required
                        class="mt-1 block w-full gk-tx-field" />
                    <input type="hidden" :name="'guests[' + gIndex + '][name]'" :value="guest.name">
                    <input type="hidden" :name="'guests[' + gIndex + '][ticket_id]'" :value="guest.ticketId">
                </div>
                <div class="mb-3">
                    <label :for="'guest_email_' + gIndex" class="gk-tx-lab">{{ __('messages.email') }} *</label>
                    <input type="email" :id="'guest_email_' + gIndex" v-model="guest.email" required
                        class="mt-1 block w-full gk-tx-field" />
                    <input type="hidden" :name="'guests[' + gIndex + '][email]'" :value="guest.email">
                </div>
                <div class="mb-3" v-if="askPhone">
                    <label :for="'guest_phone_' + gIndex" class="gk-tx-lab">{{ __('messages.phone_number') }}<span v-if="requirePhone"> *</span></label>
                    @if ($event->country_code_phone)
                    <input type="tel" :id="'guest_phone_' + gIndex" :required="requirePhone"
                        class="mt-1 block w-full gk-tx-field guest-phone-intl" />
                    <input type="hidden" :name="'guests[' + gIndex + '][phone]'" :value="guest.phone">
                    @else
                    <input type="tel" :id="'guest_phone_' + gIndex" v-model="guest.phone" :required="requirePhone"
                        class="mt-1 block w-full gk-tx-field" />
                    <input type="hidden" :name="'guests[' + gIndex + '][phone]'" :value="guest.phone">
                    @endif
                </div>

                <!-- Per-guest ticket-level custom fields -->
                <template v-if="individualTicketFields && getTicketById(guest.ticketId) && getTicketById(guest.ticketId).custom_fields && Object.keys(getTicketById(guest.ticketId).custom_fields).length > 0">
                    <div v-for="(field, fieldKey) in getTicketById(guest.ticketId).custom_fields" :key="fieldKey" class="mb-3">
                        <label :for="`guest_ticket_custom_${gIndex}_${fieldKey}`" class="gk-tx-lab">
                            @{{ field.name }}@{{ field.required ? ' *' : '' }}
                        </label>
                        <!-- Text input -->
                        <input v-if="field.type === 'string'" type="text"
                            :id="`guest_ticket_custom_${gIndex}_${fieldKey}`"
                            v-model="guest.ticketCustomValues[fieldKey]"
                            :required="field.required"
                            class="mt-1 block w-full gk-tx-field" />
                        <!-- Multiline text -->
                        <textarea v-else-if="field.type === 'multiline_string'"
                            :id="`guest_ticket_custom_${gIndex}_${fieldKey}`"
                            v-model="guest.ticketCustomValues[fieldKey]"
                            :required="field.required"
                            rows="2" dir="auto"
                            class="mt-1 block w-full gk-tx-field"></textarea>
                        <!-- Yes/No switch -->
                        <div v-else-if="field.type === 'switch'" class="mt-1">
                            <select :id="`guest_ticket_custom_${gIndex}_${fieldKey}`"
                                v-model="guest.ticketCustomValues[fieldKey]"
                                :required="field.required"
                                class="block w-full gk-tx-field">
                                <option value="">{{ __('messages.please_select') }}</option>
                                <option value="Yes">{{ __('messages.yes') }}</option>
                                <option value="No">{{ __('messages.no') }}</option>
                            </select>
                        </div>
                        <!-- Date picker -->
                        <input v-else-if="field.type === 'date'" type="date"
                            :id="`guest_ticket_custom_${gIndex}_${fieldKey}`"
                            v-model="guest.ticketCustomValues[fieldKey]"
                            :required="field.required"
                            class="mt-1 block w-full gk-tx-field" />
                        <!-- Dropdown -->
                        <select v-else-if="field.type === 'dropdown'"
                            :id="`guest_ticket_custom_${gIndex}_${fieldKey}`"
                            v-model="guest.ticketCustomValues[fieldKey]"
                            :required="field.required"
                            class="mt-1 block w-full gk-tx-field">
                            <option value="">{{ __('messages.please_select') }}</option>
                            <option v-for="option in (field.options || '').split(',')" :key="option.trim()" :value="option.trim()">@{{ option.trim() }}</option>
                        </select>
                        <!-- Multi-select -->
                        <div v-else-if="field.type === 'multiselect'" class="mt-1 space-y-1">
                            <label v-for="option in (field.options || '').split(',')" :key="option.trim()" class="flex items-center gap-2 text-sm gk-tx-ink">
                                <input type="checkbox" :value="option.trim()"
                                    v-model="guest.ticketMultiselectValues[fieldKey]"
                                    class="gk-tx-check" />
                                @{{ option.trim() }}
                            </label>
                        </div>
                        <!-- Hidden inputs for submission -->
                        <input type="hidden" :name="`guest_ticket_custom_values[${gIndex}][${fieldKey}]`"
                            :value="field.type === 'multiselect' ? (guest.ticketMultiselectValues[fieldKey] || []).join(', ') : (guest.ticketCustomValues[fieldKey] || '')">
                    </div>
                </template>

                @if (! auth()->check() && config('app.hosted') && ! request()->embed)
                <div v-if="gIndex === 0" class="mt-3">
                    <div class="flex items-center">
                        <input :id="'create_account_guest'" name="create_account" type="checkbox"
                            v-model="createAccount" value="1"
                            class="gk-tx-check">
                        <label for="create_account_guest" class="ms-3 block gk-tx-checklab">
                            {{ __('messages.create_account') }}
                        </label>
                    </div>
                    <div class="mt-3" v-if="createAccount">
                        <label for="password_guest" class="gk-tx-lab">{{ __('messages.password') }} *</label>
                        <div class="relative mt-1">
                            <input :type="showPassword ? 'text' : 'password'" name="password" id="password_guest" class="block w-full pe-10 gk-tx-field"
                                v-model="password" required autocomplete="new-password" />
                            <button type="button" @click="showPassword = !showPassword" class="absolute inset-y-0 end-0 flex items-center pe-3 gk-tx-eye">
                                <svg v-show="!showPassword" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                <svg v-show="showPassword" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="display: none;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.542-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.542 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" /></svg>
                            </button>
                        </div>

                        <div class="mt-3">
                            <div class="relative flex items-start">
                                <div class="flex h-6 items-center">
                                    <input id="terms_guest" name="terms" type="checkbox" required
                                        class="gk-tx-check">
                                </div>
                                <div class="ms-3 text-sm leading-6">
                                    <label for="terms_guest" class="gk-tx-checklab">
                                        {!! str_replace([':terms', ':privacy'], [
                                            '<a href="' . policy_url('terms') . '" target="_blank" class="gk-link"> ' . __('messages.terms_of_service') . '</a>',
                                            '<a href="' . policy_url('privacy') . '" target="_blank" class="gk-link">' . __('messages.privacy_policy') . '</a>'
                                        ], __('messages.i_accept_the_terms_and_privacy')) !!}
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                @endif
            </div>
            <!-- Sync guest 0 to top-level name/email for backend compatibility -->
            <input type="hidden" name="name" :value="guests.length > 0 ? guests[0].name : name">
            <input type="hidden" name="email" :value="guests.length > 0 ? guests[0].email : email">
            <input type="hidden" name="phone" :value="guests.length > 0 ? guests[0].phone : phone">
        </div>

        <!-- Event-level Custom Fields -->
        <div v-if="hasEventCustomFields" class="gk-tx-fields gk-tx-sec-tight">
            <div v-for="(field, fieldKey) in eventCustomFields" :key="fieldKey">
                <label :for="`event_custom_${fieldKey}`" class="gk-tx-lab">
                    @{{ field.name }}@{{ field.required ? ' *' : '' }}
                </label>
                <!-- Text input -->
                <input v-if="field.type === 'string'" type="text"
                    :name="`event_custom_values[${fieldKey}]`"
                    :id="`event_custom_${fieldKey}`"
                    v-model="eventCustomValues[fieldKey]"
                    :required="field.required"
                    class="mt-1 block w-full gk-tx-field" />
                <!-- Multiline text -->
                <textarea v-else-if="field.type === 'multiline_string'"
                    :name="`event_custom_values[${fieldKey}]`"
                    :id="`event_custom_${fieldKey}`"
                    v-model="eventCustomValues[fieldKey]"
                    :required="field.required"
                    rows="3"
                    dir="auto"
                    class="mt-1 block w-full gk-tx-field"></textarea>
                <!-- Yes/No switch -->
                <div v-else-if="field.type === 'switch'" class="mt-1">
                    <select :name="`event_custom_values[${fieldKey}]`"
                        :id="`event_custom_${fieldKey}`"
                        v-model="eventCustomValues[fieldKey]"
                        :required="field.required"
                        class="block w-full gk-tx-field">
                        <option value="">{{ __('messages.please_select') }}</option>
                        <option value="Yes">{{ __('messages.yes') }}</option>
                        <option value="No">{{ __('messages.no') }}</option>
                    </select>
                </div>
                <!-- Date picker -->
                <input v-else-if="field.type === 'date'" type="date"
                    :name="`event_custom_values[${fieldKey}]`"
                    :id="`event_custom_${fieldKey}`"
                    v-model="eventCustomValues[fieldKey]"
                    :required="field.required"
                    class="mt-1 block w-full gk-tx-field" />
                <!-- Dropdown -->
                <select v-else-if="field.type === 'dropdown'"
                    :name="`event_custom_values[${fieldKey}]`"
                    :id="`event_custom_${fieldKey}`"
                    v-model="eventCustomValues[fieldKey]"
                    :required="field.required"
                    class="mt-1 block w-full gk-tx-field">
                    <option value="">{{ __('messages.please_select') }}</option>
                    <option v-for="option in (field.options || '').split(',')" :key="option.trim()" :value="option.trim()">@{{ option.trim() }}</option>
                </select>
                <!-- Multi-select -->
                <div v-else-if="field.type === 'multiselect'" class="mt-1 space-y-1">
                    <input type="hidden" :name="`event_custom_values[${fieldKey}]`" :value="(eventMultiselectValues[fieldKey] || []).join(', ')">
                    <label v-for="option in (field.options || '').split(',')" :key="option.trim()" class="flex items-center gap-2 gk-tx-ink">
                        <input type="checkbox" :value="option.trim()"
                            v-model="eventMultiselectValues[fieldKey]"
                            class="gk-tx-check" />
                        @{{ option.trim() }}
                    </label>
                </div>
            </div>
        </div>

        <!-- Promo Code / Gift Card -->
        @php
            $showPromoField = (new \App\Services\Ticketing\EventSelling($event))->hasActivePromoCodes();
            $showGiftCardField = (new \App\Services\Ticketing\EventSelling($event))->acceptsGiftCards();
        @endphp
        @if($showPromoField || $showGiftCardField)
        <div v-if="!isPaymentLinkMode && !isAllSoldOut" class="gk-tx-sec">
            <div class="gk-tx-fields">
                @if($showPromoField && $showGiftCardField)
                <div class="gk-label gk-tx-codes-name">{{ __('messages.have_a_code') }}</div>
                @endif
                @if($showPromoField)
                <div>
                    <label for="promo-code-input" class="gk-tx-lab">{{ __('messages.promo_code') }}</label>
                    <div class="gk-tx-code mt-1">
                        <input type="text" id="promo-code-input" v-model="promoCode" :disabled="promoCodeValid" @input="promoCodeMessage = ''; settle('code')" @keydown.enter.prevent="applyPromoCode"
                            class="flex-1 min-w-0 gk-tx-field"
                            :class="{'opacity-50': promoCodeValid}"
                            placeholder="{{ __('messages.enter_promo_code') }}" />
                        <button type="button" v-if="!promoCodeValid" @click="applyPromoCode" :disabled="isValidatingPromo || !promoCode.trim()"
                            class="gk-tx-apply">
                            <span v-if="isValidatingPromo">...</span>
                            <span v-else>{{ __('messages.apply') }}</span>
                        </button>
                        <button type="button" v-else @click="removePromoCode"
                            class="gk-tx-apply" aria-label="{{ __('messages.remove') }}">
                            &times;
                        </button>
                    </div>
                    <p v-if="promoCodeMessage" class="mt-2 text-sm" :class="promoCodeValid ? 'gk-tx-ok' : 'gk-tx-bad'">
                        @{{ promoCodeMessage }}
                    </p>
                </div>
                @endif
                @if($showGiftCardField)
                <div>
                    <label for="gift-card-input" class="gk-tx-lab">{{ __('messages.gift_card') }}</label>
                    <div class="gk-tx-code mt-1">
                        <input type="text" id="gift-card-input" v-model="giftCardCode" :disabled="giftCardValid" @input="giftCardMessage = ''; settle('code')" @keydown.enter.prevent="applyGiftCard" dir="ltr" autocapitalize="characters" spellcheck="false"
                            class="flex-1 min-w-0 gk-tx-field gk-tx-upper"
                            :class="{'opacity-50': giftCardValid}"
                            placeholder="{{ __('messages.enter_gift_card_code') }}" />
                        <button type="button" v-if="!giftCardValid" @click="applyGiftCard" :disabled="isValidatingGiftCard || !giftCardCode.trim()"
                            class="gk-tx-apply">
                            <span v-if="isValidatingGiftCard">...</span>
                            <span v-else>{{ __('messages.apply') }}</span>
                        </button>
                        <button type="button" v-else @click="removeGiftCard"
                            class="gk-tx-apply" aria-label="{{ __('messages.remove') }}">
                            &times;
                        </button>
                    </div>
                    <p v-if="giftCardMessage" class="mt-2 text-sm" :class="giftCardValid ? 'gk-tx-ok' : 'gk-tx-bad'">
                        @{{ giftCardMessage }}
                    </p>
                    <p v-if="giftCardValid && giftCardApplied > 0" class="mt-1 text-sm gk-tx-ink2">
                        {{ __('messages.gift_card_applied_summary') }}: -@{{ formatPrice(giftCardApplied) }} &middot; @{{ formatPrice(giftCardRemainderAfter) }} {{ __('messages.gift_card_remains_after') }}
                    </p>
                </div>
                @endif
            </div>
            @if($showPromoField)
            <input type="hidden" name="promo_code" :value="promoCodeValid ? promoCode.trim() : ''">
            @endif
            @if($showGiftCardField)
            <input type="hidden" name="gift_card_code" :value="giftCardValid ? giftCardCode.trim() : ''">
            @endif
        </div>
        @endif

        @if ((new \App\Services\Schedules\ScheduleSelling($role))->canSellGiftCards())
        <p v-if="!isPaymentLinkMode && !isAllSoldOut" class="gk-tx-sec-tight text-sm gk-tx-ink3">
            🎁 <a href="{{ route('gift_card.purchase', ['subdomain' => $role->subdomain]) }}" target="_blank" rel="noopener" class="gk-tx-accent-link">{{ __('messages.gift_cards_available_buy') }}</a>
        </p>
        @endif

        {{-- Donation. Below the promo code and gift card, beside the total it changes, and above the
             payment plan, whose split includes it. A radiogroup of the owner's amounts, and "Other"
             when the owner allows it; nothing chosen to begin with. --}}
        <div v-if="donationOffered && !isPaymentLinkMode && !isAllSoldOut && totalSelectedTickets > 0" class="gk-tx-sec">
            {{-- The owner's line (text, so v-pre), and whom the money goes to: the event's own schedule,
                 whose account is paid, not the page it is bought from. Escaped: a schedule's name is
                 somebody's text. --}}
            <p id="donation-heading" class="gk-tx-name gk-tx-name-sm" v-pre><bdi>{{ $event->donation_line ?: __('messages.donation_heading') }}</bdi></p>
            <p class="gk-tx-hint mb-3" v-pre>{{ __('messages.donation_optional', ['organizer' => ($event->creatorRole ?? $role)->translatedName()]) }}</p>
            {{-- Toggle buttons rather than radios: pressing the chosen amount again clears it, which a
                 radio never does. --}}
            <div role="group" aria-labelledby="donation-heading" class="flex flex-wrap gap-2">
                <button v-for="amount in donationAmounts" :key="'d' + amount" type="button"
                    :aria-pressed="donationChoice === amount ? 'true' : 'false'"
                    @click="donationChoice = donationChoice === amount ? null : amount"
                    class="gk-tx-choice"><bdi dir="ltr">@{{ formatPrice(amount) }}</bdi></button>
                <button v-if="donationCustom" type="button"
                    :aria-pressed="donationChoice === 'other' ? 'true' : 'false'"
                    @click="donationChoice = donationChoice === 'other' ? null : 'other'"
                    class="gk-tx-choice">@lang('messages.donation_other')</button>
            </div>
            <div v-if="donationChoice === 'other' && donationCustom" class="mt-2 flex items-center gap-2 max-w-[12rem]">
                <span class="gk-tx-ink2" aria-hidden="true">{{ \App\Utils\MoneyUtils::symbol($event->ticket_currency_code) }}</span>
                <input id="donation-other" type="text" inputmode="decimal" v-model="donationOther" aria-label="{{ __('messages.donation_other_amount') }}"
                    :aria-invalid="(donationOutOfRange || donationUnreadable) ? 'true' : 'false'" aria-describedby="donation-range"
                    class="block w-full gk-tx-field">
            </div>
            <p id="donation-range" v-if="donationUnreadable" role="alert" class="mt-2 text-sm gk-tx-bad">@lang('messages.donation_unreadable')</p>
            <p v-else-if="donationOutOfRange" id="donation-range" role="alert" class="mt-2 text-sm gk-tx-bad">@{{ @json(__('messages.donation_out_of_range')).replace(':min', formatPrice(donationMinimum)).replace(':max', formatPrice(donationLimits[1])) }}</p>
            <p v-if="donationAmount > 0 && cartEligible" class="gk-tx-hint">@lang('messages.donation_no_cart')</p>
            <input type="hidden" name="donation_amount" :value="donationAmount > 0 ? donationAmount.toFixed(currencyDecimals) : ''">
        </div>

        {{-- Installments. Rendered HERE, below the promo and gift-card block, because the split is
             computed on the post-discount total: anything shown above this point would change
             under the buyer as soon as they applied a code.

             Two radio cards rather than a checkbox, and PAY IN FULL IS SELECTED BY DEFAULT.
             Pre-selecting a credit arrangement is a dark pattern, and for the European audience
             this is aimed at, a regulatory problem too. --}}
        <div v-if="installmentsOffered && !isPaymentLinkMode && !isAllSoldOut && totalSelectedTickets > 0" class="gk-tx-sec gk-tx-options">
            <label class="gk-tx-option" :class="{ 'gk-tx-option-on': !payMonthly }">
                <input type="radio" name="installments_choice" :value="false" v-model="payMonthly" class="mt-1 gk-tx-check gk-tx-radio">
                <span class="flex-1 flex justify-between items-center">
                    <span class="gk-tx-ink font-medium">@lang('messages.pay_in_full')</span>
                    <span class="gk-tx-ink font-medium">@{{ formatPrice(totalAmount) }}</span>
                </span>
            </label>

            <label class="gk-tx-option" :class="{ 'gk-tx-option-on': payMonthly }">
                <input type="radio" name="installments_choice" :value="true" v-model="payMonthly" class="mt-1 gk-tx-check gk-tx-radio">
                <span class="flex-1">
                    <span class="flex justify-between items-center">
                        <span class="gk-tx-ink font-medium">@lang('messages.pay_monthly')</span>
                        <span class="gk-tx-ink font-medium">@{{ formatPrice(installmentSchedule[0]) }}</span>
                    </span>
                    <span class="block text-sm gk-tx-ink3 mt-1">@{{ installmentSummary }}</span>
                </span>
            </label>

            <div v-if="payMonthly" class="gk-tx-plan">
                <p class="text-sm font-medium gk-tx-ink mb-2">@lang('messages.your_payment_schedule')</p>
                <div v-for="(row, i) in installmentSchedule" :key="i" class="flex justify-between text-sm py-1">
                    <span class="gk-tx-ink2">@{{ i === 0 ? @json(__('messages.due_today')) : installmentDates[i] }}</span>
                    <span class="gk-tx-ink">@{{ formatPrice(row) }}</span>
                </div>

                {{-- The highest-conversion sentence in the feature. Without it every buyer assumes
                     there is a catch, and it is verifiably true: the platform takes no fee on
                     ticket sales and no surcharge is added here. --}}
                <p class="text-sm gk-tx-ink2 mt-3 pt-3 gk-tx-rule">
                    @{{ noExtraCostText }}
                </p>

                <label class="flex items-start gap-2 mt-3 text-sm gk-tx-ink2 cursor-pointer">
                    <input type="checkbox" id="installments-consent" name="installments_consent" value="1" v-model="installmentConsent" @change="settle('consent')" class="mt-0.5 gk-tx-check">
                    <span>@{{ consentText }}</span>
                </label>

                <p class="text-xs gk-tx-ink3 mt-2">@{{ cancelNoteText }}</p>
                <p class="text-xs gk-tx-ink3 mt-1">@lang('messages.installments_door_note')</p>
            </div>

            <input type="hidden" name="installments" :value="payMonthly ? '1' : ''">
        </div>

        {{-- A promo code or gift card applied AFTER choosing to pay monthly can drag the order
             under Stripe's per-charge floor. Without this the buyer posts a form the server
             rejects and gets a bare "error" with no explanation. --}}
        <div v-if="installmentsWereOffered && !installmentsOffered && totalSelectedTickets > 0"
            class="gk-note gk-note-warn gk-tx-sec-tight">
            @lang('messages.installments_unavailable')
        </div>

        <!-- Total -->
        <div v-if="!isPaymentLinkMode && !isAllSoldOut" class="gk-tx-total">
            <template v-if="volumeDiscountTotal > 0 || discountAmount > 0 || giftCardApplied > 0 || donationAmount > 0">
                <div class="flex justify-between items-center mb-1">
                    <span class="gk-tx-ink2 text-sm">@lang('messages.subtotal')</span>
                    <span class="text-sm gk-tx-ink">@{{ formatPrice(subtotalAmount) }}</span>
                </div>
                <div v-if="volumeDiscountTotal > 0" class="flex justify-between items-center mb-1">
                    <span class="gk-tx-ok text-sm">@lang('messages.volume_discount')</span>
                    <span class="text-sm gk-tx-ok">-@{{ formatPrice(volumeDiscountTotal) }}</span>
                </div>
                <div v-if="discountAmount > 0" class="flex justify-between items-center mb-1">
                    <span class="gk-tx-ok text-sm">@lang('messages.promo_discount')</span>
                    <span class="text-sm gk-tx-ok">-@{{ formatPrice(discountAmount) }}</span>
                </div>
                <div v-if="donationAmount > 0" class="flex justify-between items-center mb-1">
                    <span class="gk-tx-ink2 text-sm">@lang('messages.donation')</span>
                    <span class="text-sm gk-tx-ink">@{{ formatPrice(donationAmount) }}</span>
                </div>
                <div v-if="giftCardApplied > 0" class="flex justify-between items-center mb-1">
                    <span class="gk-tx-ok text-sm">@lang('messages.gift_card')</span>
                    <span class="text-sm gk-tx-ok">-@{{ formatPrice(giftCardApplied) }}</span>
                </div>
            </template>
            {{-- On a monthly plan the buyer is about to be charged one instalment, not the total.
                 Leading with the total and then landing them on a Stripe page showing a quarter
                 of it is where disputes start, so the total is demoted and "due today" leads. --}}
            <div v-if="payMonthly && installmentsOffered" class="flex justify-between items-center mb-1">
                <span class="gk-tx-ink2 text-sm">@lang('messages.total')</span>
                <span class="text-sm gk-tx-ink">@{{ formatPrice(totalAmount) }}</span>
            </div>
            <div class="gk-tx-sum" :class="{ 'gk-tx-sum-split': volumeDiscountTotal > 0 || discountAmount > 0 || giftCardApplied > 0 || donationAmount > 0 || (payMonthly && installmentsOffered) }">
                <span class="gk-tx-sum-label">
                    @{{ payMonthly && installmentsOffered ? @json(__('messages.due_today')) : @json(__('messages.total')) }}
                </span>
                <span class="gk-tx-sum-value">
                    @{{ formatPrice(payMonthly && installmentsOffered ? installmentSchedule[0] : totalAmount) }}
                </span>
            </div>
        </div>

        <!-- Turnstile widget -->
        <div v-if="turnstileEnabled && !isAllSoldOut" class="mt-4">
            <div id="turnstile-checkout-widget"></div>
            <input type="hidden" name="cf-turnstile-response" :value="turnstileToken">
            <x-input-error :messages="$errors->get('cf-turnstile-response')" class="mt-2" />
        </div>

        {{-- The waitlist is Pro. Rendering this block on a free schedule promised a waitlist and
             then posted to an endpoint that 404s, surfacing as a bare "Error" - a dead end one
             click past the CTA. Free sold-out events fall through to the plain sold-out state. --}}
        @if ((new \App\Services\Ticketing\EventSelling($event))->canOfferWaitlist())
        {{-- waitlistOpen is EventSelling::ticketSale()'s: nothing can be bought because it sold, and
             WaitlistController will accept a join. isAllSoldOut is "nothing can be bought", which
             is also true when no ticket is on sale yet: read here, it offered a waitlist the
             endpoint then answered with "tickets are still available". --}}
        <div v-if="waitlistOpen" data-waitlist-block class="mt-6">
            <div v-if="waitlistMessage" class="gk-note mb-4" :class="waitlistSuccess ? 'gk-note-ok' : 'gk-note-bad'">
                @{{ waitlistMessage }}
            </div>
            <div v-if="!waitlistSuccess" class="gk-tx-actions">
                @if (! request()->embed)
                <button type="button" @click="hideForm" class="gk-cta-alt">
                    {{ __('messages.cancel') }}
                </button>
                @endif
                <button type="button" @click="joinWaitlist"
                    :disabled="!name.trim() || !email.trim() || waitlistSubmitting"
                    class="gk-btn gk-btn-primary gk-cta-main">
                    <span v-if="waitlistSubmitting">{{ __('messages.processing') }}</span>
                    <span v-else>{{ __('messages.join_waitlist') }}</span>
                </button>
            </div>
            @if (! request()->embed)
            <div v-else class="gk-tx-actions">
                <button type="button" @click="hideForm" class="gk-cta-alt">
                    {{ __('messages.back') }}
                </button>
            </div>
            @endif
        </div>
        @endif

        {{-- Beside the buttons, not only up in the map: a refused action whose cause is off screen
             is indistinguishable from a broken one. OUTSIDE the button row - dropped inside it,
             a full-width notice wrapped the three actions onto two lines. --}}
        <p v-if="!isAllSoldOut && seatsBlocked" id="seats-blocked-reason" role="status" aria-live="polite"
            class="gk-note gk-note-warn mt-4">
            @{{ seatsBlockedReason }}
        </p>

        @include('partials.guest-privacy-note', ['privacyNoteRole' => $event->creatorRole ?? $role ?? null])

        @if (payment_gateways()->usesPaymentInstructions($event->payment_method) && $event->payment_instructions_html)
            {{-- v-pre: this user content is inside the #ticket-selector Vue mount; without it a {{ }} in the
                 payment instructions would be compiled as a Vue expression (CSTI) in the buyer's browser.
                 demoteH1(): this form sits on the event page and in the ticket embed, and each has
                 its own <h1>, so the owner's "# Heading" prints as an <h2>. --}}
            <div class="mt-6 custom-content gk-tx-ink2" v-pre>
                {!! \App\Services\Links\TextLinks::convertUrlsToLinks(\App\Utils\MarkdownUtils::demoteH1($event->payment_instructions_html)) !!}
            </div>
        @endif

        @if ($event->expire_unpaid_tickets > 0)
            {{-- Suppressed on a monthly plan: the sale is marked paid on the first installment,
                 so "payment must be completed within N hours" is simply untrue there and would
                 read as a threat to a buyer who has just committed to three more payments. --}}
            <div class="mt-6 text-sm gk-tx-ink2" v-if="!(payMonthly && installmentsOffered)">
                @if ($event->expire_unpaid_tickets == 1)
                    {{ __('messages.payment_must_be_completed_within_hour') }}
                @else
                    {{ __('messages.payment_must_be_completed_within_hours', ['count' => $event->expire_unpaid_tickets]) }}
                @endif
            </div>
        @endif


        {{-- The actions stay at the foot of the screen while the form is longer than it (.gk-buybar),
             so the total and Checkout are never a scroll away from the tickets. --}}
        <div v-if="!isAllSoldOut" class="gk-buybar gk-tx-bar">
            {{-- Said here, IN the bar, where the alert boxes used to be: what is still missing, one
                 thing at a time. In the bar because the bar is what stays on screen: said in the
                 flow of the page it was below the fold of a phone the moment it appeared. --}}
            <p v-if="problem" v-cloak id="checkout-problem" role="alert"
                class="gk-note gk-note-warn gk-tx-problem">
                <svg class="gk-note-icon" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
                <span>@{{ problem }}</span>
            </p>
            @if (! request()->embed)
            <button type="button" @click="hideForm" class="gk-cta-alt">
                {{ __('messages.cancel') }}
            </button>
            @endif

            @if ($cartEligible)
            {{-- Adds this event to the cart instead of paying for it now, so the buyer can carry on
                 browsing. The cart widget in the guest layout owns the storage and the checkout. --}}
            <button type="button" dusk="add-to-cart"
                v-if="cartEligible && selectedTicketCount > 0 && !(payMonthly && installmentsOffered) && donationAmount === 0"
                @click="addToCart"
                v-bind:aria-disabled="seatsBlocked ? 'true' : null"
                v-bind:aria-describedby="seatsBlocked ? 'seats-blocked-reason' : null"
                v-bind:class="seatsBlocked ? 'gk-tx-blocked' : ''"
                class="gk-cta-alt gk-tx-cart">
                <span v-if="addedToCart">{{ __('messages.added_to_cart') }}</span>
                <span v-else>{{ __('messages.add_to_cart') }}</span>
            </button>
            @endif

            {{-- The label names the amount actually about to be taken. "CHECKOUT" followed by a
                 Stripe page showing a quarter of the total is where disputes start. The consent
                 checkbox gates the button rather than only being disclosed on Stripe's page,
                 because that fires after the buyer has already committed here and leaves us
                 holding no record of the mandate. --}}
            <button type="submit"
                v-bind:disabled="isSubmitting"
                {{-- aria-disabled, NOT disabled: a disabled button leaves the tab order, so a
                     screen reader never reaches it and never hears the reason. This one keeps
                     focus, points at the reason, and refuses the submit in validateForm(). The
                     pay-monthly consent is gated the same way since the button moved into the
                     bar: it used to sit two lines under that checkbox, and is now pinned to the
                     foot of the screen with the checkbox scrolled away, greyed out for no reason
                     anybody could see. Pressed without it, the bar says what is missing and the
                     checkbox is brought into view. --}}
                v-bind:aria-disabled="(seatsBlocked || needsConsent) ? 'true' : null"
                v-bind:aria-describedby="seatsBlocked ? 'seats-blocked-reason' : null"
                v-bind:class="(seatsBlocked || needsConsent) ? 'gk-tx-blocked' : ''"
                class="gk-btn gk-btn-primary gk-cta-main gk-tx-checkout">
                <span v-if="isSubmitting">{{ __('messages.processing') }}</span>
                <span v-else-if="payMonthly && installmentsOffered">@{{ payNowLabel }}</span>
                <span v-else>{{ __('messages.checkout') }}<template v-if="totalAmount > 0 && !isPaymentLinkMode"> &middot; <bdi>@{{ formatPrice(totalAmount) }}</bdi></template></span>
            </button>
        </div>

    </form>
</div>

