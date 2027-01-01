@php
    $subscriptionsCount = $subscriptionsCount ?? 0;
    $installmentsCount = $installmentsCount ?? 0;
    $giftCardsCount = $giftCardsCount ?? 0;

    // ONE list of tabs. It feeds the strip (from a tablet up) and the dropdown a phone gets: the
    // old strip had no way to scroll, so on a phone Installments and Gift cards were off the edge
    // of the page and could not be reached at all.
    $salesTabs = array_values(array_filter([
        ['id' => 'sales', 'label' => __('messages.sales'), 'count' => 0],
        $waitlistCount > 0 ? ['id' => 'waitlist', 'label' => __('messages.waitlist'), 'count' => $waitlistCount] : null,
        $hasPro ? ['id' => 'feedback', 'label' => __('messages.feedback'), 'count' => 0] : null,
        ($hasPro || $subscriptionsCount > 0) ? ['id' => 'subscriptions', 'label' => __('messages.subscriptions'), 'count' => $subscriptionsCount] : null,
        ($hasPro || $installmentsCount > 0) ? ['id' => 'installments', 'label' => __('messages.installments'), 'count' => $installmentsCount] : null,
        ($hasPro || $giftCardsCount > 0) ? ['id' => 'gift-cards', 'label' => __('messages.gift_cards'), 'count' => $giftCardsCount] : null,
    ]));
    $hasTabs = count($salesTabs) > 1;
@endphp

<x-app-admin-layout>

    <x-slot name="head">
        {{-- What this page needs beyond the kit (partials/admin-page-styles). The lists of the
             other tabs (ticket/*_table) are drawn into this page and lean on these rules too. --}}
        <style {!! nonce_attr() !!}>
            /* A row that is closed. The kit lays a phone's rows out as flex, which outranks the
               hidden class and the hidden attribute alike. */
            .page-table tr.hidden,
            .page-table tr[hidden] {
              display: none;
            }
            /* The filter box with its clear button inside it, and the switch beside it. */
            .sales-filter-box {
              position: relative;
            }
            /* !important because the kit sizes a filter's box that way (it has to, against the
               layout's own rule): without it typed text ran under the clear button. */
            /* 2026-11-24 design: the filters and the list are one card (.sales-card); the filter
               row is its top, and the rules between orders are set in from the card's edges by
               its padding, as the design draws them. */
            .sales-card {
              padding: 0 1.25rem 0.375rem;
            }
            .sales-card > .page-filters {
              margin: 0;
              padding: 1rem 0 0.625rem;
              border: 0;
              background: none;
            }
            .sales-card .sales-rows {
              border-top: 1px solid rgb(var(--ap-border));
            }
            .sales-card .sales-rows .page-empty {
              padding-inline: 0;
            }
            /* The pager under the card: what this page holds on the left, the pages on the right. */
            #sales-pager .page-pager {
              margin-top: 1.5rem;
            }
            .sales-pager {
              display: flex;
              flex-wrap: wrap;
              align-items: center;
              justify-content: space-between;
              gap: 0.625rem 1.25rem;
            }
            .sales-pager-count {
              margin: 0;
              font-size: 0.875rem;
              font-variant-numeric: tabular-nums;
              color: rgb(var(--ap-ink-2));
            }
            .sales-pager-track {
              display: flex;
              align-items: center;
              gap: 0.125rem;
              padding: 0.125rem;
              border: 1px solid rgb(var(--ap-border-strong));
              border-radius: 0.625rem;
              background: rgb(var(--ap-surface));
            }
            .sales-pager-key {
              display: inline-flex;
              align-items: center;
              justify-content: center;
              min-width: 2.5rem;
              height: 2.5rem;
              padding-inline: 0.5rem;
              border-radius: 0.5rem;
              font-size: 0.875rem;
              font-weight: 600;
              font-variant-numeric: tabular-nums;
              color: rgb(var(--ap-ink));
              transition: background-color 0.15s;
            }
            a.sales-pager-key:hover,
            .sales-pager-key.is-on {
              background: rgb(var(--ap-surface-active));
            }
            a.sales-pager-key:focus-visible {
              outline: 2px solid var(--brand-blue);
              outline-offset: -2px;
            }
            .sales-pager-key.is-arrow {
              font-size: 0.9375rem;
              font-weight: 400;
            }
            .sales-pager-key.is-off,
            .sales-pager-key.is-gap {
              color: rgb(var(--ap-ink-4));
            }
            [dir="rtl"] .sales-pager-arrow {
              display: inline-block;
              transform: scaleX(-1);
            }
            #sales-panel .sales-list thead {
              position: absolute;
              width: 1px;
              height: 1px;
              overflow: hidden;
              clip: rect(0 0 0 0);
              white-space: nowrap;
            }
            .sales-list .c-event a.sales-event {
              font-size: 0.875rem;
              font-weight: 500;
              color: rgb(var(--ap-ink));
            }
            .sales-list .sales-customer .c-strong {
              font-size: 0.9375rem;
              font-weight: 600;
              letter-spacing: -0.01em;
              color: rgb(var(--ap-ink));
            }
            .sales-list .c-event a.sales-event:hover {
              text-decoration: underline;
            }
            .sales-list .sales-email {
              color: rgb(var(--ap-ink-2));
            }
            .sales-list .sales-email:hover {
              text-decoration: underline;
            }
            .sales-list td.c-total {
              text-align: end;
            }
            .sales-list .sales-amount {
              display: block;
              font-size: 0.9375rem;
              font-weight: 600;
              color: rgb(var(--ap-ink));
              font-variant-numeric: tabular-nums;
            }
            .sales-list .sales-when {
              display: block;
              font-size: 0.8125rem;
              color: rgb(var(--ap-ink-2));
            }
            .sales-list .sales-when .event-status {
              padding: 0;
              background: none;
              border: 0;
              font-weight: 600;
            }
            .sales-list .sales-when .event-status::before {
              content: none;
            }
            .page-filters .sales-filter-box input {
              padding-inline-end: 2.5rem !important;
            }
            .sales-filter-clear {
              position: absolute;
              inset-block: 0;
              inset-inline-end: 0.5rem;
              display: flex;
              align-items: center;
              border: 0;
              background: none;
              color: rgb(var(--ap-ink-4));
              cursor: pointer;
            }
            .sales-filter-clear[hidden] {
              display: none;
            }
            .sales-filter-clear:hover {
              color: rgb(var(--ap-ink-2));
            }
            .sales-switch {
              align-self: center;
            }
            /* The little arrow that opens a row, before the name it belongs to. */
            .sales-customer {
              display: flex;
              align-items: flex-start;
              gap: 0.5rem;
              min-width: 0;
            }
            .sales-open {
              flex: none;
              margin-block: 0.0625rem 0;
              margin-inline: -0.25rem 0;
              border: 0;
              border-radius: 0.25rem;
              padding: 0.125rem;
              background: none;
              color: rgb(var(--ap-ink-3));
              cursor: pointer;
            }
            @media (max-width: 639.98px) {
              .sales-open {
                margin: -0.6875rem -0.8125rem -0.875rem -1.125rem;
                padding: 0.875rem;
              }
              [dir="rtl"] .sales-open {
                margin-inline: -1.125rem -0.8125rem;
              }
            }
            .sales-open:hover {
              color: rgb(var(--ap-ink));
            }
            .sales-open:focus-visible {
              outline: 2px solid var(--brand-blue);
              outline-offset: 1px;
            }
            .sales-open svg {
              display: block;
              width: 1rem;
              height: 1rem;
              transition: transform 0.2s;
            }
            [dir="rtl"] .sales-open svg {
              transform: scaleX(-1);
            }
            .sales-open[aria-expanded="true"] svg,
            [dir="rtl"] .sales-open[aria-expanded="true"] svg {
              transform: rotate(90deg);
            }
            /* What an opened row shows: set in from the arrow, on the list's own tint. */
            .page-table tr.sales-detail > td {
              border-top: 0;
              padding-top: 0.5rem;
              padding-bottom: 0.75rem;
              background: var(--ap-tint-1);
            }
            .sales-detail-body {
              padding-inline-start: 1.5rem;
            }
            .sales-list .c-guest-actions > * + * {
              margin-inline-start: 0.875rem;
            }
            .sales-guest-mark {
              flex: none;
              padding-inline-start: 1.5rem;
              color: rgb(var(--ap-ink-4));
            }
            .sales-fields {
              display: grid;
              gap: 0.25rem;
              margin: 0;
              font-size: 0.8125rem;
            }
            .sales-fields > div {
              display: flex;
              flex-wrap: wrap;
              gap: 0.125rem 0.5rem;
            }
            .sales-fields dt {
              font-weight: 500;
              color: rgb(var(--ap-ink-3));
            }
            .sales-fields dd {
              margin: 0;
              color: rgb(var(--ap-ink));
              overflow-wrap: anywhere;
            }
            .sales-fields .sales-fields-group dt {
              margin-top: 0.25rem;
              font-weight: 600;
              color: rgb(var(--ap-ink-2));
            }
            .sales-fields .is-nested {
              padding-inline-start: 0.75rem;
            }
            .sales-note {
              margin: 0 0 0.5rem;
              font-size: 0.8125rem;
              font-style: italic;
              color: rgb(var(--ap-ink-2));
              overflow-wrap: anywhere;
            }
            .sales-lines {
              margin: 0.5rem 0 0;
              padding: 0;
              list-style: none;
              font-size: 0.8125rem;
            }
            .sales-lines li {
              display: flex;
              flex-wrap: wrap;
              align-items: baseline;
              gap: 0.125rem 1rem;
              border-top: 1px solid rgb(var(--ap-border));
              padding: 0.375rem 0;
              color: rgb(var(--ap-ink-2));
            }
            .sales-lines li > :first-child {
              flex: 1 1 12rem;
              min-width: 0;
              color: rgb(var(--ap-ink));
              overflow-wrap: anywhere;
            }
            .sales-detail-actions {
              display: flex;
              flex-wrap: wrap;
              gap: 0.5rem 1.25rem;
              margin-top: 0.625rem;
            }
            /* The orders: seven columns in the width of a laptop, so the cells sit a little
               closer than the kit's, a code or a gift card goes under the total it took off, and
               a long reference breaks rather than pushing the row's menu off the card. */
            .sales-list .c-total {
              white-space: nowrap;
            }
            .sales-list .c-total .event-chip {
              display: table;
              margin: 0.25rem 0 0;
            }
            .sales-list .c-reference {
              max-width: 10.5rem;
              font-size: 0.8125rem;
            }
            /* The row's menu: three dots across, a 40px key right after the amount. */
            .sales-list .c-actions {
              width: 1%;
            }
            .sales-menu.page-tool {
              justify-content: center;
              width: 2.5rem;
              height: 2.5rem;
              padding: 0;
              border: 0;
              border-radius: 0.625rem;
              background: none;
              color: rgb(var(--ap-ink-2));
            }
            .sales-menu.page-tool:hover,
            .sales-menu.page-tool[aria-expanded="true"] {
              background: rgb(var(--ap-surface-active));
              color: rgb(var(--ap-ink));
            }
            .sales-menu svg {
              width: 1.25rem;
              height: 1.25rem;
            }
            /* The kit gives a phone's small links room for a thumb; under a name that room reads
               as an indent. */
            .sales-shell .page-table .c-sub a.event-link {
              margin-inline: 0;
              padding-inline: 0;
            }
            /* An address and a phone number under a name: a line each. */
            .sales-shell .page-table .sales-customer .c-sub a,
            .sales-shell .page-table .sales-customer .c-sub > span {
              display: block;
            }
            .sales-shell .page-filters > .is-end {
              align-self: center;
            }
            .sales-shell .page-filters > .is-end > .event-head-link {
              display: inline-flex;
              align-items: center;
              padding-inline: 0;
            }
            .sales-shell .page-table .event-status {
              white-space: nowrap;
            }
            @media (min-width: 640px) {
              .sales-shell .page-table.is-wide th,
              .sales-shell .page-table.is-wide td {
                padding-inline: 0.625rem;
              }
              .sales-shell .page-table.is-wide th:first-child,
              .sales-shell .page-table.is-wide td:first-child {
                padding-inline-start: 1rem;
              }
              .sales-shell .page-table.is-wide th:last-child,
              .sales-shell .page-table.is-wide td:last-child {
                padding-inline-end: 1rem;
              }
              /* Inside the card's own padding the list's outer cells start at its edge, so a
                 name lines up with the filter box above it; the menu sits close to the amount. */
              .sales-card .sales-list.is-wide td:first-child {
                padding-inline-start: 0;
              }
              .sales-card .sales-list.is-wide td:last-child {
                padding-inline-end: 0;
              }
              .sales-card .sales-list.is-wide td.c-actions {
                padding-inline-start: 0.25rem;
              }
              .sales-card .sales-list.is-wide td {
                padding-block: 0.625rem;
              }
              .sales-shell .page-table .c-event {
                min-width: 8rem;
              }
              /* When the next payment is due, and what went wrong with it, in words that keep
                 whole. */
              .sales-shell .page-table .c-due {
                min-width: 7.5rem;
              }
              .sales-shell .page-table .c-due .c-sub,
              .sales-shell .page-table .c-plan .c-sub {
                overflow-wrap: normal;
              }
              .sales-shell .page-table .c-due .event-status {
                white-space: normal;
              }
              .sales-list .c-event {
                min-width: 10rem;
              }
              .sales-list .c-reference {
                max-width: 8rem;
              }
              /* A name keeps to its line and an address that is too long for the column is cut
                 with an ellipsis (it is whole in its title, and on a phone, where it has the
                 row): broken wherever it met the edge, "zofia.kowalska@gmail.co" over "m" read
                 as two things. */
              .sales-shell .page-table .sales-customer .page-person-text {
                max-width: 12.5rem;
              }
              .sales-shell .page-table .sales-customer .c-sub a,
              .sales-shell .page-table .sales-customer .c-sub > span {
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
              }
              .sales-shell .page-table.is-wide td.c-main {
                min-width: 9rem;
              }
              /* The orders' four columns at fixed widths (the design review of 2026-11): who
                 bought, what for, the amount and the menu. Left to the table, the event column
                 took whatever the name did not, and the amount drifted to the far edge of the
                 card, a hand's width from the event it was paid for. */
              .sales-list.is-wide {
                table-layout: fixed;
              }
              .sales-list .sales-col-who {
                width: 44%;
              }
              .sales-list .sales-col-event {
                width: 34%;
              }
              .sales-list .sales-col-menu {
                width: 3rem;
              }
              .sales-shell .sales-list.page-table .c-event {
                min-width: 0;
              }
              .sales-list.is-wide td.c-total {
                white-space: normal;
              }
              .sales-list.is-wide .sales-amount,
              .sales-list.is-wide .sales-when {
                white-space: nowrap;
              }
              .sales-shell .sales-list .sales-customer .page-person-text {
                max-width: 100%;
              }
              .sales-fold-bar > .page-actions {
                margin-inline-start: auto;
              }
            }
            .sales-warning {
              max-width: 17rem;
            }
            .sales-rating {
              display: inline-flex;
              align-items: center;
              gap: 0.125rem;
              margin-inline-start: 0.5rem;
              font-size: 0.75rem;
              color: rgb(var(--ap-ink-3));
            }
            .sales-rating svg,
            .sales-stars svg {
              width: 0.9375rem;
              height: 0.9375rem;
            }
            .sales-rating svg,
            .sales-stars .is-on {
              color: #f59e0b;
            }
            .sales-stars {
              display: inline-flex;
              gap: 0.0625rem;
              vertical-align: middle;
              color: rgb(var(--ap-ink-4));
            }
            /* A word under a figure starts with a capital, whatever the sentence it was written for. */
            .sales-shell .page-stat-label::first-letter {
              text-transform: uppercase;
            }
            /* A card that folds (the two queues of the Feedback tab): its head is the summary. */
            details.sales-fold > summary {
              list-style: none;
              cursor: pointer;
            }
            details.sales-fold > summary::-webkit-details-marker {
              display: none;
            }
            details.sales-fold > summary .sales-fold-arrow {
              flex: none;
              width: 1rem;
              height: 1rem;
              color: rgb(var(--ap-ink-3));
              transition: transform 0.2s;
            }
            [dir="rtl"] details.sales-fold > summary .sales-fold-arrow {
              transform: scaleX(-1);
            }
            details.sales-fold[open] > summary .sales-fold-arrow {
              transform: rotate(90deg);
            }
            details.sales-fold:not([open]) > summary {
              border-bottom: 0;
            }
            details.sales-fold > summary:focus-visible {
              outline: 2px solid var(--brand-blue);
              outline-offset: -2px;
            }
            .sales-fold-title {
              display: flex;
              align-items: center;
              gap: 0.5rem;
              min-width: 0;
            }
            .sales-fold-bar {
              display: flex;
              flex-wrap: wrap;
              align-items: center;
              justify-content: space-between;
              gap: 0.5rem 1rem;
              border-bottom: 1px solid rgb(var(--ap-border));
              padding: 0.625rem 1.25rem;
              font-size: 0.8125rem;
              color: rgb(var(--ap-ink-3));
            }
            .sales-fold-bar form {
              display: inline-flex;
            }
            .sales-comment {
              max-width: 22rem;
            }
            @media (max-width: 639.98px) {
              /* The card's padding already sets a phone's rows in from its edges. */
              .sales-card .sales-list tr {
                padding-inline: 0;
              }
              /* An order on a phone: who, what for, then the total and what became of it, then
                 the reference with the row's menu at the end. */
              .sales-list .c-event {
                flex: 1 1 100%;
              }
              .sales-list .c-total {
                order: 1;
              }
              .sales-list td.c-total {
                text-align: start;
              }
              .sales-list .c-total .event-chip {
                display: inline-block;
                margin: 0;
                margin-inline-start: 0.25rem;
              }
              .sales-list .c-status {
                order: 2;
              }
              .sales-list .c-date {
                order: 3;
              }
              .sales-list .c-reference {
                order: 4;
                flex: 1 1 55%;
                max-width: none;
                min-width: 0;
              }
              .sales-list .c-actions {
                order: 5;
              }
              .sales-list .c-guest-actions {
                order: 5;
                flex: 1 1 100%;
              }
              .sales-list .c-guest-actions > * + * {
                margin-inline-start: 0.875rem;
              }
              .sales-detail-body,
              .sales-guest-mark {
                padding-inline-start: 0;
              }
              .sales-comment,
              .sales-shell .page-table .c-plan {
                flex: 1 1 100%;
                max-width: none;
              }
              .sales-shell .page-table .c-plan .c-sub {
                display: inline;
                margin-inline-start: 0.5rem;
              }
              /* "collected" and "outstanding" were written for the middle of a sentence. */
              .sales-shell .page-table td.c-cap::before {
                text-transform: capitalize;
              }
            }
        </style>
    </x-slot>

    {{-- Orders across every schedule this person runs. The Sales list has seven columns, so the
         page takes more than the 64rem column the portal's other lists keep to. --}}
    <div class="page-shell sales-shell">
        <x-page-header :title="__('messages.sales')" :lead="__('messages.sales_lead').' '.__('messages.sales_payouts_lead')">
            <x-slot name="actions">
                {{-- Import and the check-in DASHBOARD are Pro, and are hidden rather than shown
                     locked: greyed-out buttons dominating the head of the page is a poor first
                     impression of a tier meant to feel generous. Scanning itself is NOT Pro - a
                     free schedule that sold a ticket must still be able to admit the holder at
                     the door. --}}
                @if ($hasPro)
                {{-- 2026-11 redesign: the two quieter ways out are words beside Scan ticket. --}}
                <a href="{{ route('sales.import', request()->only(['filter', 'include_past'])) }}" class="ap-text-action">{{ __('messages.import') }}</a>
                <a href="{{ route('checkin.index') }}" class="ap-text-action">{{ __('messages.checkin_dashboard') }}</a>
                @endif
                <x-brand-link href="{{ route('ticket.scan') }}">
                    {{ __('messages.scan_ticket') }}
                </x-brand-link>
            </x-slot>
        </x-page-header>

        {{-- An attendee import ends here with how many were imported and how many rows were
             skipped, flashed as `status`, a key the layout does not toast: the result was shown
             nowhere. --}}
        <x-page-flash :keys="['status' => 'success']" class="mb-4" />

        @include('partials.team-access-notice', ['roles' => $planBlockedRoles])

        @if ($hasTabs)
        <div class="ap-tabs-select md:hidden">
            <label for="sales-tab-select" class="sr-only">{{ __('messages.select_a_tab') }}</label>
            <select id="sales-tab-select" autocomplete="off" class="block w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                @foreach ($salesTabs as $salesTab)
                <option value="tab-{{ $salesTab['id'] }}">{{ $salesTab['label'] }}{{ $salesTab['count'] > 0 ? ' ('.number_format($salesTab['count']).')' : '' }}</option>
                @endforeach
            </select>
        </div>
        <div class="ap-tabs-wrap hidden md:block" id="sales-tabs">
            <div class="ap-tabs" role="tablist" aria-label="{{ __('messages.sales') }}">
                @foreach ($salesTabs as $salesTab)
                <button type="button" id="tab-{{ $salesTab['id'] }}" class="ap-tab sales-tab" role="tab"
                    aria-selected="{{ $loop->first ? 'true' : 'false' }}" aria-controls="{{ $salesTab['id'] }}-panel">
                    {{ $salesTab['label'] }}
                    @if ($salesTab['count'] > 0)
                    <span class="ap-tab-count">{{ number_format($salesTab['count']) }}</span>
                    @endif
                </button>
                @endforeach
            </div>
        </div>
        @endif

        <div id="sales-panel" @if ($hasTabs) role="tabpanel" aria-labelledby="tab-sales" @endif>
            {{-- 2026-11-24 design: the filters and the orders are ONE card (they were two boxes
                 butted together, with a seam where a border met a shadow), and the pager sits
                 under it. --}}
            <div class="ap-card rounded-xl sales-card">
            <div class="page-filters" role="search">
                <div class="is-grow sales-filter-box">
                    <label for="filter" class="sr-only">{{ __('messages.filter') }}</label>
                    <x-text-input type="text" name="filter" id="filter" placeholder="{{ __('messages.filter_by_name_or_email') }}"
                        value="{{ request()->filter }}" autocomplete="off" class="block w-full"/>
                    <button type="button" id="clear-filter" class="sales-filter-clear" hidden>
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                        <span class="sr-only">{{ __('messages.clear') }}</span>
                    </button>
                </div>
                <div class="sales-switch">
                    <x-toggle name="include_past_sales" id="include-past-sales" :label="__('messages.include_past_events')" :checked="request()->query('include_past') == 1" />
                </div>
                {{-- Export is Pro, and hidden rather than locked like the two above. It sits with
                     the list because it exports what the list is showing: the same filter, the
                     same "Include past events". --}}
                @if ($hasPro)
                <div class="is-end">
                    <a href="{{ route('sales.export') }}" id="export-sales" class="event-head-link">{{ __('messages.export') }}</a>
                </div>
                @endif
            </div>

            <div id="sales-table">
                @include('ticket.sales_table', ['salesPart' => 'rows'])
            </div>
            </div>
            <div id="sales-pager">
                @include('ticket.sales_table', ['salesPart' => 'pager'])
            </div>
        </div>

        @if ($waitlistCount > 0)
        <div id="waitlist-panel" role="tabpanel" aria-labelledby="tab-waitlist" hidden>
            <div class="page-head">
                <p class="page-lead">{{ __('messages.waitlist_lead') }}</p>
                <div class="page-actions">
                    <x-toggle name="include_past_waitlist" id="include-past-waitlist" :label="__('messages.include_past_events')" />
                </div>
            </div>
            {{-- Filled by loadWaitlist() the first time the tab is opened. --}}
            <div id="waitlist-table"></div>
        </div>
        @endif

        @if ($hasPro)
        <div id="feedback-panel" role="tabpanel" aria-labelledby="tab-feedback" hidden>
            {{-- Filled by loadFeedback() the first time the tab is opened. --}}
            <div id="feedback-table"></div>
        </div>
        @endif

        @if ($hasPro || $subscriptionsCount > 0)
        <div id="subscriptions-panel" role="tabpanel" aria-labelledby="tab-subscriptions" hidden>
            @include('ticket.subscriptions_table', ['subscriptions' => $subscriptions ?? collect()])
        </div>
        @endif

        @if ($hasPro || $installmentsCount > 0)
        <div id="installments-panel" role="tabpanel" aria-labelledby="tab-installments" hidden>
            @include('ticket.installments_table', [
                'installments' => $installments ?? collect(),
                'installmentTotals' => $installmentTotals ?? collect(),
                'installmentForecast' => $installmentForecast ?? collect(),
            ])
        </div>
        @endif

        @if ($hasPro || $giftCardsCount > 0)
        <div id="gift-cards-panel" role="tabpanel" aria-labelledby="tab-gift-cards" hidden>
            @include('ticket.gift_cards_table', ['giftCards' => $giftCards ?? collect()])
        </div>
        @endif

        {{-- Refund dialog. Plain markup driven by the plain DOM script below, like everything else
             on this page: asking for one number does not need a Vue mount. --}}
        <div id="refund-dialog" class="fixed inset-0 z-50 items-center justify-center p-4" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="refund-dialog-title">
            <div class="absolute inset-0 bg-black/50" data-refund-dismiss></div>
            <div class="ap-card relative w-full max-w-md rounded-xl p-6">
                <h2 id="refund-dialog-title" class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('messages.refund_ticket') }}</h2>

                <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">
                    {{ __('messages.refund_remaining') }}: <span id="refund-dialog-remaining" class="font-semibold text-gray-900 dark:text-white"></span>
                </p>

                <div class="mt-4">
                    <label for="refund-dialog-amount" class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('messages.refund_amount') }}</label>
                    <input type="number" step="0.01" min="0.01" id="refund-dialog-amount"
                        class="mt-1 block w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-300 focus:ring-[var(--brand-blue)] focus:border-[var(--brand-blue)]">
                    <p id="refund-dialog-error" class="mt-2 text-sm text-red-600 dark:text-red-400" style="display: none;"></p>
                </div>

                <div class="page-form-actions">
                    <button type="button" data-refund-dismiss class="ap-secondary-btn inline-flex items-center justify-center px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg font-semibold text-base text-gray-900 dark:text-gray-100 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                        {{ __('messages.cancel') }}
                    </button>
                    <x-danger-button type="button" id="refund-dialog-confirm">
                        {{ __('messages.refund') }}
                    </x-danger-button>
                </div>
            </div>
        </div>
    </div>

{{-- The page's script is resources/js/pages/sales.js, named on the request so layouts/app loads
     it ahead of app.js; what the server tells it is this island. The four flags are the parts of
     the script the server used to leave out: what runs at start-up for a tab runs only where the
     page has that tab. --}}
@php
    request()->attributes->set('page_vite_entries', array_merge(request()->attributes->get('page_vite_entries', []), ['resources/js/pages/sales.js']));
    $salesConfig = [
        'sortBy' => $sortBy ?? '',
        'sortDir' => $sortDir ?? 'desc',
        'hasTabs' => (bool) $hasTabs,
        'giftCardActions' => $hasPro || $giftCardsCount > 0,
        'hasWaitlist' => $waitlistCount > 0,
        'hasPro' => (bool) $hasPro,
        'csrf' => csrf_token(),
        'giftCardResendUrl' => route('gift_card.resend_email', ['gift_card_id' => ':id']),
        'giftCardActionUrl' => route('gift_card.action', ['gift_card_id' => ':id']),
        'giftCardsTabUrl' => route('sales', ['tab' => 'gift-cards']),
        'waitlistUrl' => route('waitlist.index'),
        'waitlistRemoveUrl' => url('/waitlist/remove'),
        'feedbackUrl' => route('sales').'?tab=feedback',
        'resendFeedbackUrl' => url('/sales/resend-feedback'),
        'exportUrl' => route('sales.export'),
        'actionUrl' => url('/sales/action'),
        'resendEmailUrl' => url('/sales/resend-email'),
        't' => [
            'error' => __('messages.error'),
            'sent' => __('messages.sent'),
            'areYouSure' => __('messages.are_you_sure'),
            'waitlistRemoved' => __('messages.waitlist_removed'),
            'anErrorOccurred' => __('messages.an_error_occurred'),
            'emailSent' => __('messages.email_sent_successfully'),
            'emailFailed' => __('messages.failed_to_send_email'),
            'loadError' => e(__('messages.an_error_occurred')),
            'markPaidSuccess' => __('messages.mark_paid_success'),
            'refundSuccess' => __('messages.refund_success'),
            'cancelSuccess' => __('messages.cancel_success'),
            'deleteSuccess' => __('messages.delete_success'),
            'refundAmountInvalid' => __('messages.refund_amount_invalid'),
        ],
    ];
@endphp
<script {!! nonce_attr() !!}>
window.SalesConfig = @json($salesConfig);
</script>

</x-app-admin-layout>
