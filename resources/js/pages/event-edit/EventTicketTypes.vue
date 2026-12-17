<template>
<p class="event-ticket-types-head" v-cloak v-show="tickets.length > 1 || ticketCapacityLine">
    <span>{{ words.ticket_types }} &middot; <span v-text="tickets.length"></span></span>
    <span class="event-ticket-capacity" v-text="ticketCapacityLine"></span>
</p>
<div v-for="(ticket, index) in tickets" :key="ticket.uid" class="event-ticket-card" :class="{ 'is-folded': tickets.length > 1 && ! ticketIsOpen(ticket, index), 'is-open': tickets.length > 1 && ticketIsOpen(ticket, index) }" @invalid.capture="openTicketCard(ticket)">
    <!-- 2026-11 redesign: with more than one type, each is a line (its name, price and
         quantity) that opens in place; the first and any new or refused one start open. -->
    <button v-if="tickets.length > 1" type="button" class="event-ticket-head" @click="toggleTicketCard(ticket, index)" :aria-expanded="ticketIsOpen(ticket, index) ? 'true' : 'false'">
        <span class="event-ticket-head-name"><bdi v-text="ticket.type || words.ticket_type_number.replace('__N__', index + 1)"></bdi></span>
        <span class="event-ticket-head-meta" v-text="ticketHeadMeta(ticket)"></span>
        <span class="event-ticket-head-act" v-text="ticketIsOpen(ticket, index) ? words.close : words.edit"></span>
    </button>
    <h4 v-if="tickets.length === 1" class="event-ticket-card-title" v-text="words.ticket_type_number.replace('__N__', index + 1)"></h4>
    <div v-show="tickets.length === 1 || ticketIsOpen(ticket, index)" class="event-ticket-body">
    <input type="hidden" v-bind:name="`tickets[${index}][id]`" v-model="ticket.id">
    <!-- A type not saved yet is named by this key where a promo code is limited to it
         (SyncTicketSetup gives the code the type's new id). -->
    <input v-if="! ticket.id" type="hidden" v-bind:name="`tickets[${index}][key]`" :value="ticket.key">
    <!-- The name, then the price and the quantity, under small labels of their own (the
         2026-11 design): on a new event's narrow column the three share a line. -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 event-ticket-grid">
        <div class="event-ticket-price">
            <label class="event-field-label">{{ words.price }} (<span v-cloak v-text="event.ticket_currency_code"></span>)</label>
            <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full" dir="auto" autocomplete="off" type="number" step="0.01" v-bind:name="`tickets[${index}][price]`"
                v-model="ticket.price" :placeholder="words.free">
        </div>
        <div class="event-ticket-quantity">
            <label class="event-field-label">{{ words.quantity }} {{ (! isRecurring && ticket.sold && Object.values(JSON.parse(ticket.sold))[0] > 0) ? (' - ' + Object.values(JSON.parse(ticket.sold))[0] + ' ' +soldLabel) : '' }}</label>
            <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full" dir="auto" autocomplete="off" type="number" v-bind:name="`tickets[${index}][quantity]`"
                v-model="ticket.quantity" :placeholder="words.unlimited"
                v-bind:readonly="!!ticket.seating_band && !!event.seating_plan_id" v-bind:class="{ 'opacity-60': !!ticket.seating_band && !!event.seating_plan_id }">
            <!-- The plan's while the event has one: a type keeps its band when the plan is
                 taken off (the server leaves what it is not sent), and the quantity is the
                 owner's again. -->
            <p v-if="ticket.seating_band && event.seating_plan_id" class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ words.seating_quantity_from_plan }}</p>
        </div>
        <div v-if="seatingBands.length && !ticket.is_pass">
            <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.seating_band }}</label>
            <select v-bind:name="`tickets[${index}][seating_band]`" v-model="ticket.seating_band"
                class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] shadow-sm">
                <option value="">{{ words.seating_band_none }}</option>
                <option v-for="band in seatingBands" :key="band" :value="band">{{ bandOptionLabel(band) }}</option>
            </select>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ words.seating_band_ticket_help }}</p>
        </div>
        <!-- Always shown. It used to appear only once a SECOND row
             existed, so the field that names the thing a buyer is
             choosing was invisible on the first ticket anyone made.
             Still only REQUIRED with more than one row, where an
             unnamed ticket is genuinely ambiguous. -->
        <div class="event-ticket-name">
            <!-- Plain label, not <x-input-label :value>: that binding is a
                 BLADE expression. No asterisk (the 2026-11 design): a name left
                 out where it is needed says so under the field. -->
            <label class="event-field-label">{{ words.name }}</label>
            <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full" dir="auto" autocomplete="off" type="text" v-bind:name="`tickets[${index}][type]`" v-model="ticket.type"
                :placeholder="words.ticket_type_placeholder"
                v-bind:required="event.tickets_enabled && tickets.length > 1" v-bind:class="{ 'border-red-500': formSubmitAttempted && tickets.length > 1 && !ticket.type }">
            <p v-if="formSubmitAttempted && tickets.length > 1 && !ticket.type" class="mt-1 text-xs text-red-600">{{ words.ticket_type_required }}</p>
        </div>
    </div>
    <!-- The type's description: a plain two-line box right after the price and the
         quantity (the 2026-11 design), where it was a markdown editor under everything
         else. What is stored is still markdown, and the guest page still renders it;
         this posts the same text back. v-show: opened by its chip, or when it has text. -->
    <div class="event-ticket-desc mt-4" v-show="ticket.description || ticketDescOpen[ticket.uid]">
        <label class="event-field-label" :for="`ticket-desc-${ticket.uid}`">{{ words.description_optional }}</label>
        <textarea :id="`ticket-desc-${ticket.uid}`" v-bind:name="`tickets[${index}][description]`" v-model="ticket.description" rows="2" dir="auto"
            class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"></textarea>
    </div>
    <!-- What a type can add, as short chips in the design's order. -->
    <div class="event-ticket-chips mt-3 flex flex-wrap items-center gap-2">
        <button type="button" @click="openTicketDescription(ticket)" v-if="! ticket.description && ! ticketDescOpen[ticket.uid]">
            + {{ words.ticket_chip_description }}
        </button>
        <button type="button" @click="addTicketVolumeDiscount(index)" v-if="!ticket.volume_discount">
            + {{ words.ticket_chip_discount }}
        </button>
        <button type="button" @click="addTicketMaxPerOrder(index)" v-if="!ticket.is_pass && (ticket.max_per_order === null || ticket.max_per_order === undefined)">
            + {{ words.ticket_chip_limit }}
        </button>
        <button type="button" @click="openTicketSalesDates(ticket)" v-if="! ticketShowsSalesDates(ticket)" :data-sales-dates-link="ticket.uid">
            + {{ words.ticket_chip_sales_dates }}
        </button>
        <button type="button" @click="addTicketCustomField(index)" v-if="getTicketCustomFieldCount(index) < 10">
            + {{ words.ticket_chip_field }}
        </button>
    </div>
    <div v-if="ticket.volume_discount" class="mt-4">
        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.volume_discount }}</label>
        <div class="mt-2 p-3 border border-gray-200 dark:border-gray-600 rounded-lg">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.volume_discount_min_quantity }}</label>
                <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full text-sm" dir="auto" autocomplete="off" type="number" min="2" step="1" v-model.number="ticket.volume_discount.min_quantity">
            </div>
            <div>
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.type }}</label>
                <select v-model="ticket.volume_discount.type" class="mt-1 block w-full text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                    <option value="percentage">{{ words.percentage }}</option>
                    <option value="fixed">{{ words.fixed_amount }}</option>
                </select>
            </div>
            <div>
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.volume_discount_value }}</label>
                <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full text-sm" dir="auto" autocomplete="off" type="number" step="0.01" min="0.01" v-bind:max="ticket.volume_discount.type === 'percentage' ? 100 : undefined" v-model.number="ticket.volume_discount.value">
            </div>
            </div>
            <div class="mt-2 flex justify-end">
                <button type="button" @click="removeTicketVolumeDiscount(index)" class="text-red-600 hover:text-red-800 dark:text-red-400 text-sm">
                    {{ words.remove }}
                </button>
            </div>
        </div>
    </div>
    <!-- Not on a pass: SaveEvent stores 1 per order for a pass whatever
         is typed (one redeemable unit per sale), and checkout enforces that 1. -->
    <div v-if="!ticket.is_pass && ticket.max_per_order !== null && ticket.max_per_order !== undefined" class="mt-4">
        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.max_per_order }}</label>
        <div class="mt-2 p-3 border border-gray-200 dark:border-gray-600 rounded-lg">
            <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl block w-full sm:w-48" dir="auto" autocomplete="off" type="number" min="1" step="1" v-model.number="ticket.max_per_order">
            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ words.max_per_order_help }}</p>
            <div class="mt-2 flex justify-end">
                <button type="button" @click="removeTicketMaxPerOrder(index)" class="text-red-600 hover:text-red-800 dark:text-red-400 text-sm">
                    {{ words.remove }}
                </button>
            </div>
        </div>
    </div>
    <!-- When this type is on sale. Until 2026-10 one switch in the Options row showed
         these on every type, was never saved, and switched off emptied every type's
         dates on the next save without the save bar saying so. Now a type opens its own
         with "+ Add Sales Dates", and Remove empties this type's two. v-show, never
         v-if: the date pickers are set up once per type (addTicket(), and on load), and
         the two hidden fields are always posted, an empty one meaning no date. -->
    <div class="mt-4" v-show="ticketShowsSalesDates(ticket)">
        <span class="block font-medium text-sm text-gray-700 dark:text-gray-300" :id="`sales-dates-label-${ticket.uid}`">{{ words.sales_dates }}</span>
        <div class="mt-2 p-3 border border-gray-200 dark:border-gray-600 rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)]" role="group" tabindex="-1"
            :aria-labelledby="`sales-dates-label-${ticket.uid}`" :data-sales-dates-box="ticket.uid">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.ticket_sales_start_at }}</label>
                    <div class="flex flex-wrap items-center gap-2 mt-1">
                        <input type="text"
                        class="datepicker-ticket-sales-start flex-1 min-w-[110px] border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm"
                        :data-ticket-index="index"
                        :value="ticket.sales_start_at_date"
                        autocomplete="off" />
                        <div class="relative w-28">
                        <input type="text"
                            dir="ltr" class="ticket-sales-start-time-input w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm"
                            v-typed-text="formatPartTime(ticket.sales_start_at_time)"
                            @focus="initTicketSalesStartTimePickerOnFocus($event, index)"
                            @change="onTicketSalesStartTimeChange(index, $event)"
                            autocomplete="off" :placeholder="words.time" />
                        <div class="time-dropdown" :ref="(el) => keep(startDropdowns, ticket.uid, el)"></div>
                    </div>
                    </div>
                </div>
                <div>
                    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.ticket_sales_end_at }}</label>
                    <div class="flex flex-wrap items-center gap-2 mt-1">
                        <input type="text"
                        class="datepicker-ticket-sales-end flex-1 min-w-[110px] border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm"
                        :data-ticket-index="index"
                        :value="ticket.sales_end_at_date"
                        autocomplete="off" />
                        <div class="relative w-28">
                        <input type="text"
                            dir="ltr" class="ticket-sales-end-time-input w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm"
                            v-typed-text="formatPartTime(ticket.sales_end_at_time)"
                            @focus="initTicketSalesEndTimePickerOnFocus($event, index)"
                            @change="onTicketSalesEndTimeChange(index, $event)"
                            autocomplete="off" :placeholder="words.time" />
                        <div class="time-dropdown" :ref="(el) => keep(endDropdowns, ticket.uid, el)"></div>
                    </div>
                    </div>
                </div>
            </div>
            <div class="mt-2 flex justify-end">
                <button type="button" @click="removeTicketSalesDates(ticket, index)" :aria-describedby="`sales-dates-label-${ticket.uid}`" class="text-red-600 hover:text-red-800 dark:text-red-400 text-sm">
                    {{ words.remove }}
                </button>
            </div>
        </div>
        <input type="hidden" v-bind:name="`tickets[${index}][sales_start_at]`" :value="ticket.sales_start_at_date && ticket.sales_start_at_time ? ticket.sales_start_at_date + ' ' + ticket.sales_start_at_time + ':00' : (ticket.sales_start_at_date ? ticket.sales_start_at_date + ' 00:00:00' : '')" />
        <input type="hidden" v-bind:name="`tickets[${index}][sales_end_at]`" :value="ticket.sales_end_at_date && ticket.sales_end_at_time ? ticket.sales_end_at_date + ' ' + ticket.sales_end_at_time + ':00' : (ticket.sales_end_at_date ? ticket.sales_end_at_date + ' 23:59:00' : '')" />
    </div>
    <!-- Pass / subscription configuration -->
    <!-- Pro, and locked rather than hidden for the same reason as
         the individual-tickets toggle above: turning it on below
         Pro only to have SaveEvent reset it to the
         stored value reads as the form losing the setting. An
         already-sold pass keeps its switch usable so a lapsed Pro
         schedule can still turn one OFF. -->
    <!-- The 2026-11 design: one line under a rule, the switch with its name and a Pro
         chip, and Remove type at its end. Not greyed out below Pro: pressing it there
         opens what Pro adds (data-modal-open), where it used to sit disabled with a
         second "See what Pro adds" link under it. -->
    <div class="event-ticket-pass">
        <div class="event-ticket-pass-line">
        <label class="flex min-w-0 flex-1 items-start gap-3 cursor-pointer">
            <button type="button" role="switch" :aria-checked="ticket.is_pass ? 'true' : 'false'" @click="toggleTicketPass(index)"
                :data-modal-open="(!isPro && !ticket.is_pass) ? 'upgrade-tickets' : null"
                :class="['relative inline-flex h-6 w-11 flex-shrink-0 rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800', ticket.is_pass ? 'bg-[var(--brand-button-bg)]' : 'bg-gray-200 dark:bg-gray-700']">
                <span :class="['inline-block h-5 w-5 transform rounded-full bg-white shadow transition-transform mt-0.5', ticket.is_pass ? 'translate-x-5 rtl:-translate-x-5' : 'translate-x-0.5 rtl:-translate-x-0.5']"></span>
            </button>
            <span class="min-w-0">
                <span class="flex flex-wrap items-center gap-2 text-sm font-medium text-gray-900 dark:text-gray-100">{{ words.pass_or_subscription }}<span v-if="!isPro" class="event-pro-chip">{{ words.pro }}</span></span>
                <span class="event-pass-help block text-gray-500 dark:text-gray-400">{{ words.subscription_toggle_help }}</span>
            </span>
        </label>
        <button v-if="tickets.length > 1" type="button" @click="removeTicket(index)" class="event-ticket-remove">
            {{ words.remove_type }}
        </button>
        </div>

        <div v-if="ticket.is_pass" class="mt-3 ms-14 space-y-4">
            <!-- Subscription type -->
            <div>
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.subscription_type }}</label>
                <select v-model="ticket.pass_usage_type" @change="normalizePassScope(ticket)" class="mt-1 block w-full sm:w-72 text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                    <option value="total">{{ words.pass_type_visit_pass }}</option>
                    <option value="unlimited">{{ words.pass_type_membership }}</option>
                    <option value="per_event">{{ words.pass_type_festival }}</option>
                    <option v-if="isRecurring" value="per_occurrence">{{ words.pass_type_season }}</option>
                </select>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ passTypeHelp(ticket.pass_usage_type) }}</p>
            </div>

            <!-- Admissions per event (holder + guests) -->
            <div>
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.pass_admits_per_event }}</label>
                <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full sm:w-48" dir="auto" autocomplete="off" type="number" min="1" step="1" placeholder="1" v-model.number="ticket.pass_admits_per_event">
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ words.pass_admits_per_event_help }}</p>
                <p v-if="ticket.pass_admits_per_event > 1" class="mt-1 text-xs text-[var(--brand-blue)]">{{ ticket.pass_admits_per_event }} {{ words.pass_admits_people_including_holder }}</p>
            </div>

            <!-- Visit cap (total) -->
            <div v-if="ticket.pass_usage_type === 'total'">
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.pass_max_uses }}</label>
                <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full sm:w-48" dir="auto" autocomplete="off" type="number" min="1" step="1" v-model.number="ticket.pass_max_uses">
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ words.pass_max_uses_help }}</p>
            </div>

            <!-- Validity window (not for season pass, which is bound by recurrence) -->
            <div v-if="ticket.pass_usage_type !== 'per_occurrence'">
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.pass_valid_days }}</label>
                <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full sm:w-48" dir="auto" autocomplete="off" type="number" min="1" step="1" v-model.number="ticket.pass_valid_days">
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ words.pass_valid_days_help }}</p>
            </div>

            <!-- Coverage (cross-event subscriptions) -->
            <div v-if="ticket.pass_usage_type !== 'per_occurrence'">
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.pass_coverage }}</label>
                <p class="text-xs text-gray-500 dark:text-gray-400 mb-1">{{ words.pass_coverage_help }}</p>
                <select v-model="ticket.pass_scope" class="block w-full sm:w-72 text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                    <option value="all_events">{{ words.pass_scope_all_events }}</option>
                    <option value="sub_schedule">{{ words.pass_scope_sub_schedule }}</option>
                    <option value="specific_events">{{ words.pass_scope_specific_events }}</option>
                </select>
                <p v-if="ticket.pass_scope === 'all_events'" class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ words.pass_scope_all_events_help }}</p>

                <div v-if="ticket.pass_scope === 'sub_schedule'" class="mt-2">
                    <select v-model="ticket.pass_scope_group_id" class="block w-full sm:w-72 text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                        <option value="">{{ words.select_sub_schedule }}</option>
                        <option v-for="g in passGroups" :key="g.id" :value="g.id">{{ g.name }}</option>
                    </select>
                    <p v-if="passGroups.length === 0" class="mt-1 text-xs text-amber-600 dark:text-amber-400">{{ words.pass_no_sub_schedules }}</p>
                </div>

                <div v-if="ticket.pass_scope === 'specific_events'" class="mt-2">
                    <input type="text" v-model="passEventSearch[index]" :placeholder="words.search_events" class="block w-full text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                    <div class="mt-2 max-h-48 overflow-y-auto border border-gray-200 dark:border-gray-700 rounded-lg p-2 space-y-1">
                        <label v-for="e in getFilteredPassEvents(index)" :key="e.id" class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">
                            <input type="checkbox" :value="e.id" v-model="ticket.pass_event_ids" class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                            <span>{{ e.name }}</span>
                        </label>
                        <p v-if="getFilteredPassEvents(index).length === 0" class="text-xs text-gray-500 dark:text-gray-400">{{ words.no_events_found }}</p>
                    </div>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ ticket.pass_event_ids.length }} {{ words.events_covered }}</p>
                    <p v-if="ticket.pass_event_ids.length === 0" class="mt-1 text-xs text-amber-600 dark:text-amber-400">{{ words.pass_no_events_warning }}</p>
                </div>
            </div>

            <!-- Advance booking -->
            <div>
                <label class="flex items-center gap-3 cursor-pointer">
                    <button type="button" role="switch" :aria-checked="ticket.pass_allow_booking ? 'true' : 'false'" @click="ticket.pass_allow_booking = !ticket.pass_allow_booking"
                        :class="['relative inline-flex h-6 w-11 flex-shrink-0 rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800', ticket.pass_allow_booking ? 'bg-[var(--brand-button-bg)]' : 'bg-gray-200 dark:bg-gray-700']">
                        <span :class="['inline-block h-5 w-5 transform rounded-full bg-white shadow transition-transform mt-0.5', ticket.pass_allow_booking ? 'translate-x-5 rtl:-translate-x-5' : 'translate-x-0.5 rtl:-translate-x-0.5']"></span>
                    </button>
                    <span class="text-sm text-gray-700 dark:text-gray-300">{{ words.pass_allow_booking_label }}</span>
                </label>
                <p class="mt-1 ms-14 text-xs text-gray-500 dark:text-gray-400">{{ words.pass_allow_booking_help }}</p>

                <div v-if="ticket.pass_allow_booking" class="mt-3 ms-14 space-y-3">
                    <div class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3">
                        <div class="flex items-start gap-2">
                            <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                            </svg>
                            <p class="text-xs text-amber-800 dark:text-amber-200">{{ words.pass_shared_capacity_warning }}</p>
                        </div>
                    </div>
                    <div>
                        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.pass_seats_per_occurrence }}</label>
                        <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full sm:w-48" dir="auto" autocomplete="off" type="number" min="1" step="1" v-model.number="ticket.pass_seats_per_occurrence">
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ words.pass_seats_per_occurrence_help }}</p>
                    </div>
                    <div>
                        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.pass_cancel_cutoff_label }}</label>
                        <select v-model="ticket.pass_cancel_cutoff_hours" class="mt-1 block w-full sm:w-72 text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                            <option value="">{{ words.pass_cancel_anytime }}</option>
                            <option :value="0">{{ words.pass_cancel_until_start }}</option>
                            <option v-for="cutoff in cutoffs" :key="cutoff.hours" :value="cutoff.hours">{{ cutoff.label }}</option>
                            <!-- A stored value outside the presets (e.g. restored from a backup)
                                 must stay visible and selected, not render a blank select. -->
                            <option v-if="![0, 12, 24, 48, 72, 168].includes(ticket.pass_cancel_cutoff_hours) && ticket.pass_cancel_cutoff_hours !== '' && ticket.pass_cancel_cutoff_hours !== null"
                                :value="ticket.pass_cancel_cutoff_hours">{{ passCancelHoursLabel(ticket.pass_cancel_cutoff_hours) }}</option>
                        </select>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ words.pass_cancel_cutoff_help }}</p>
                    </div>
                    <div v-if="ticket.pass_cancel_cutoff_hours !== '' && ticket.pass_cancel_cutoff_hours !== null">
                        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.pass_late_cancel_policy_label }}</label>
                        <select v-model="ticket.pass_late_cancel_policy" class="mt-1 block w-full sm:w-72 text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                            <option value="forfeit">{{ words.pass_late_cancel_forfeit }}</option>
                            <option value="block">{{ words.pass_late_cancel_block }}</option>
                        </select>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ words.pass_late_cancel_policy_help }}</p>
                    </div>
                </div>
            </div>
        </div>

        <template v-if="ticket.is_pass">
            <input type="hidden" v-bind:name="`tickets[${index}][is_pass]`" :value="1">
            <input type="hidden" v-bind:name="`tickets[${index}][pass_usage_type]`" :value="ticket.pass_usage_type">
            <input type="hidden" v-bind:name="`tickets[${index}][pass_max_uses]`" :value="ticket.pass_max_uses || ''">
            <input type="hidden" v-bind:name="`tickets[${index}][pass_valid_days]`" :value="ticket.pass_valid_days || ''">
            <input type="hidden" v-bind:name="`tickets[${index}][pass_scope]`" :value="ticket.pass_scope">
            <input type="hidden" v-bind:name="`tickets[${index}][pass_scope_group_id]`" :value="ticket.pass_scope_group_id || ''">
            <input type="hidden" v-bind:name="`tickets[${index}][pass_event_ids]`" :value="JSON.stringify(ticket.pass_event_ids || [])">
            <input type="hidden" v-bind:name="`tickets[${index}][pass_allow_booking]`" :value="ticket.pass_allow_booking ? 1 : 0">
            <input type="hidden" v-bind:name="`tickets[${index}][pass_seats_per_occurrence]`" :value="ticket.pass_seats_per_occurrence || ''">
            <input type="hidden" v-bind:name="`tickets[${index}][pass_cancel_cutoff_hours]`" :value="ticket.pass_cancel_cutoff_hours === '' || ticket.pass_cancel_cutoff_hours === null ? '' : ticket.pass_cancel_cutoff_hours">
            <input type="hidden" v-bind:name="`tickets[${index}][pass_late_cancel_policy]`" :value="ticket.pass_late_cancel_policy || 'forfeit'">
            <input type="hidden" v-bind:name="`tickets[${index}][pass_admits_per_event]`" :value="ticket.pass_admits_per_event || ''">
        </template>
        <input v-else type="hidden" v-bind:name="`tickets[${index}][is_pass]`" :value="0">
    </div>
    <!-- Ticket-level Custom Fields -->
    <div class="mt-4" v-if="ticket.custom_fields && Object.keys(ticket.custom_fields).length > 0">
        <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.custom_fields_per_ticket }}</label>
        <div :id="`ticket-${index}-custom-fields`">
        <div v-for="(field, fieldKey) in ticket.custom_fields" :key="fieldKey" :data-ticket-field-key="fieldKey" class="mt-2 p-3 border border-gray-200 dark:border-gray-600 rounded-lg flex items-start gap-2">
            <div v-show="Object.keys(ticket.custom_fields).length > 1" class="custom-field-drag-handle cursor-grab text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 flex-shrink-0 mt-1">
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
            <div v-if="englishName" class="mt-2">
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.english_name }}</label>
                <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full text-sm" dir="auto" autocomplete="off" type="text" v-model="field.name_en" :placeholder="words.auto_translated_placeholder">
            </div>
            <div class="mt-2" v-if="field.type === 'dropdown' || field.type === 'multiselect'">
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.field_options }}</label>
                <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full text-sm" dir="auto" autocomplete="off" type="text" v-model="field.options" :placeholder="words.options_placeholder">
            </div>
            <div class="mt-2 flex items-center justify-between">
                <div class="flex items-center">
                    <input type="checkbox" v-model="field.required" :id="`ticket_${index}_field_required_${fieldKey}`" class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                    <label :for="`ticket_${index}_field_required_${fieldKey}`" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">{{ words.field_required }}</label>
                </div>
                <button type="button" @click="removeTicketCustomField(index, fieldKey)" class="text-red-600 hover:text-red-800 dark:text-red-400 text-sm">
                    {{ words.remove }}
                </button>
            </div>
            </div>
        </div>
        </div>
    </div>
    <input type="hidden" v-bind:name="`tickets[${index}][custom_fields]`" :value="JSON.stringify(ticket.custom_fields || {})">
    <input type="hidden" v-bind:name="`tickets[${index}][volume_discount]`" :value="ticket.volume_discount ? JSON.stringify(ticket.volume_discount) : ''">
    <input type="hidden" v-bind:name="`tickets[${index}][max_per_order]`" :value="(ticket.max_per_order === null || ticket.max_per_order === undefined || ticket.max_per_order === '') ? '' : ticket.max_per_order">

    </div>
</div>

<!-- Total Tickets Mode Selection -->
<!-- Hidden for an allocated event: quantities come from the plan, so two
     equal sections would offer "combined" by accident and the server
     refuses it anyway (Event::hasSameTicketQuantities). -->
<div v-if="hasSameTicketQuantities && tickets.length > 1 && !event.seating_plan_id" class="mt-6 p-4 border rounded-lg bg-gray-50 dark:bg-gray-800">
    <div class="space-y-3">
        <div class="flex items-center">
            <input id="total_tickets_individual" name="total_tickets_mode" type="radio"
                value="individual" v-model="event.total_tickets_mode"
                class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300">
            <label for="total_tickets_individual" class="ms-3 block text-sm font-medium text-gray-900 dark:text-gray-100">
                {{ words.individual_quantities }} ({{ getTotalTicketQuantity }} total)
                <p class="text-xs text-gray-600 dark:text-gray-400">
                    {{ words.individual_quantities_help }}
                </p>
            </label>
        </div>
        <div class="flex items-center">
            <input id="total_tickets_combined" name="total_tickets_mode" type="radio"
                value="combined" v-model="event.total_tickets_mode"
                class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300">
            <label for="total_tickets_combined" class="ms-3 block text-sm font-medium text-gray-900 dark:text-gray-100">
                {{ words.combined_total }} ({{ getCombinedTotalQuantity }} total)
                <p class="text-xs text-gray-600 dark:text-gray-400">
                    {{ words.combined_total_help }}
                </p>
            </label>
        </div>
    </div>
</div>

<div class="flex gap-2 mt-4">
    <button type="button" @click="addTicket" class="event-ticket-add">
        + {{ words.add_another_ticket_type }}
    </button>
</div>
</template>

<script setup>
// The ticket types of the event form's Tickets tab (event/edit): one line per type that opens in
// place, each with its price, quantity and name, the chips that add a description, a volume
// discount, a limit per order, its own sales dates and questions of its own, a pass and the band
// a seating plan sells it from; the limit two types of one size may share, and the button that
// adds one. Moved from event/edit and the form's script (Tickets step 5 of stage B), drawn on the
// form's own Vue app (tools/vite-page-vue.mjs). The types are the form's: the tab's summary, the
// presets, the promo codes, the Seating row, the save bar and the save's own checks read them, so
// they are handed in and edited in place, and a change made by a button the form does not hear is
// said with `changed`. What only the list uses is here: which types are open, each type's date and
// time pickers, the questions' drag, a pass's search. The form builds the pickers when the page has
// loaded, and a preset adds its types with addTicket(). App\View\Events\TicketTypesEditor says the
// words, the deadlines and the events a pass offers, and whether every type starts open.
import { computed, nextTick, onMounted, onUpdated, reactive } from 'vue';
import { formatMinutesToTime, formatPartTime, initPartTimePicker, parseTimeToMinutes } from './times.js';
import { forgetDatePicker, initRowDatePicker, rowDateField } from './dates.js';
import { newTicketKey } from './ticket-key.js';

const props = defineProps({
    tickets: { type: Array, required: true },
    event: { type: Object, required: true },
    isPro: { type: Boolean, default: false },
    isRecurring: { type: Boolean, default: false },
    formSubmitAttempted: { type: Boolean, default: false },
    // The bands of the plan the event sells from, and that plan (the Seating row's, on the form).
    seatingBands: { type: Array, required: true },
    selectedSeatingPlan: { type: Object, default: null },
    setup: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const words = props.setup.words;
const englishName = props.setup.englishName;
const cutoffs = props.setup.cutoffs;

// Ticket descriptions opened by hand, by the row's uid. Never posted.
const ticketDescOpen = reactive({});
// Which ticket types are open, by uid (the 2026-11 redesign folds the others to a line).
// After a refused save every type starts open, so a message is never inside a folded one.
const ticketOpen = reactive({});
const ticketsStartOpen = props.setup.startOpen;
const freeLabel = words.free;
const capacityTemplate = words.tickets_capacity_line;
const soldLabel = words.sold_reserved;
let ticketUidCounter = props.setup.uidCounter;
// A ticket type whose "+ Add Sales Dates" was pressed, by uid: open while it has no date yet.
const ticketSalesDatesOpen = reactive({});
const passGroups = props.setup.groups;
const passEvents = props.setup.events;
const passEventSearch = reactive({});

// Each type's list of times, by the type's uid: kept by place, removing a type let its row's
// ref take the entry of the type that moved up into that place, whose times then never opened.
const startDropdowns = new Map();
const endDropdowns = new Map();

function keep(elements, key, el) {
    if (el) {
        elements.set(key, el);
    } else {
        elements.delete(key);
    }
}

// "180 tickets · $4,800 if all sell": only when every type has a quantity and a date.
const ticketCapacityLine = computed(() => {
    // Per date on a recurring event, which is what each type's quantity is.
    if (! props.event.tickets_enabled || ! props.tickets.length) { return ''; }
    var all = props.tickets.every(function (t) { return parseInt(t.quantity, 10) > 0; });
    if (! all) { return ''; }
    var total = 0, money = 0;
    props.tickets.forEach(function (t) {
      var q = parseInt(t.quantity, 10) || 0;
      total += q;
      money += q * (parseFloat(t.price) || 0);
    });
    return capacityTemplate.replace(':count', total).replace(':amount', ticketMoney(money));
});
const hasSameTicketQuantities = computed(() => {
    // Passes don't define seat capacity; judge combined mode on seat tickets only
    // (mirrors Event::hasSameTicketQuantities() on the server).
    const seatTickets = props.tickets.filter(ticket => !ticket.is_pass);
    if (seatTickets.length <= 1) {
      return false;
    }

    // Check that all seat tickets have quantities set
    const ticketsWithQuantities = seatTickets.filter(ticket => ticket.quantity > 0);
    if (ticketsWithQuantities.length !== seatTickets.length) {
      return false;
    }

    // Check that all quantities are the same
    const quantities = ticketsWithQuantities.map(ticket => ticket.quantity);
    return new Set(quantities).size === 1;
});
const getSameTicketQuantity = computed(() => {
    if (!hasSameTicketQuantities.value) {
      return null;
    }
    return props.tickets.find(ticket => !ticket.is_pass && ticket.quantity > 0).quantity;
});
const getTotalTicketQuantity = computed(() => {
    // Always return the sum of all seat-ticket quantities for display purposes
    return props.tickets.filter(ticket => !ticket.is_pass).reduce((total, ticket) => total + (ticket.quantity || 0), 0);
});
const getCombinedTotalQuantity = computed(() => {
    // For combined mode, the total should be the same as the individual quantity
    // since we're treating it as a single pool of tickets
    if (hasSameTicketQuantities.value) {
      return getSameTicketQuantity.value;
    }
    return props.tickets.filter(ticket => !ticket.is_pass).reduce((total, ticket) => total + (ticket.quantity || 0), 0);
});

function ticketIsOpen(ticket, index) {
    // `in`, not hasOwnProperty: Vue tracks a key being added only through `in` (its has trap),
    // so with hasOwnProperty the first open of a folded type changed the state and redrew
    // nothing, and the card stayed shut.
    if (ticket.uid in ticketOpen) {
      return ticketOpen[ticket.uid];
    }
    return ticketsStartOpen || index === 0 || ! ticket.type;
}
function toggleTicketCard(ticket, index) {
    ticketOpen[ticket.uid] = ! ticketIsOpen(ticket, index);
}
function openTicketCard(ticket) {
    ticketOpen[ticket.uid] = true;
}
function ticketMoney(amount) {
    try {
      return new Intl.NumberFormat(document.documentElement.lang || undefined, { style: 'currency', currency: props.event.ticket_currency_code || 'USD', maximumFractionDigits: amount % 1 ? 2 : 0 }).format(amount);
    } catch (e) {
      return String(amount);
    }
}
function ticketHeadMeta(ticket) {
    var price = parseFloat(ticket.price);
    var parts = [price > 0 ? ticketMoney(price) : freeLabel];
    var qty = parseInt(ticket.quantity, 10);
    if (qty > 0) { parts.push(String(qty)); }
    return parts.join(' · ');
}
function openTicketDescription(ticket) {
    ticketDescOpen[ticket.uid] = true;
}
// A type's sales dates show when it has one, or once "+ Add Sales Dates" was pressed.
function ticketShowsSalesDates(ticket) {
    return !! (ticket.sales_start_at_date || ticket.sales_end_at_date || ticketSalesDatesOpen[ticket.uid]);
}
// Focus goes to the box, not the start date: the date picker opens on focus, which would pop
// a calendar up for somebody who only wants an end date.
function openTicketSalesDates(ticket) {
    ticketSalesDatesOpen[ticket.uid] = true;
    nextTick(() => {
      var box = document.querySelector('[data-sales-dates-box="' + ticket.uid + '"]');
      if (box) { box.focus({ preventScroll: true }); }
    });
}
// Empties this type's two dates, in the pickers too: cleared in the data alone, the old date
// stayed on screen while an empty one was posted. Focus goes back to the link.
function removeTicketSalesDates(ticket, index) {
    ['.datepicker-ticket-sales-start', '.datepicker-ticket-sales-end'].forEach(function (selector) {
      document.querySelectorAll(selector).forEach(function (input) {
        if (input.getAttribute('data-ticket-index') == index && input._flatpickr) { input._flatpickr.clear(); }
      });
    });
    ticket.sales_start_at_date = '';
    ticket.sales_start_at_time = '';
    ticket.sales_end_at_date = '';
    ticket.sales_end_at_time = '';
    ticketSalesDatesOpen[ticket.uid] = false;
    emit('changed');
    nextTick(() => {
      var link = document.querySelector('[data-sales-dates-link="' + ticket.uid + '"]');
      if (link) { link.focus(); }
    });
}
function toggleTicketPass(index) {
    const t = props.tickets[index];
    // Passes are Pro. The switch is already disabled below Pro, so this only catches a
    // programmatic call - but turning one ON here would be reset by EventRepo::saveEvent()
    // anyway, and a control that moves and then silently snaps back is worse than one that
    // does not move. Turning an existing pass OFF stays allowed on any plan.
    if (! props.isPro && ! t.is_pass) {
      return;
    }
    t.is_pass = !t.is_pass;
    if (t.is_pass) {
      // Default to a season pass on recurring events, otherwise a cross-event subscription.
      if (!t.pass_usage_type || (t.pass_usage_type === 'per_occurrence' && !props.isRecurring)) {
        t.pass_usage_type = props.isRecurring ? 'per_occurrence' : 'total';
      }
      normalizePassScope(t);
    }
}
function normalizePassScope(ticket) {
    if (ticket.pass_usage_type === 'per_occurrence') {
      ticket.pass_scope = 'this_event';
    } else if (!ticket.pass_scope || ticket.pass_scope === 'this_event') {
      ticket.pass_scope = 'all_events';
    }
}
function passTypeHelp(type) {
    const map = {
      total: words.pass_type_visit_pass_help,
      unlimited: words.pass_type_membership_help,
      per_event: words.pass_type_festival_help,
      per_occurrence: words.pass_type_season_help,
    };
    return map[type] || '';
}
function passCancelHoursLabel(hours) {
    return words.pass_cancel_hours_before.replace(':hours', String(hours));
}
function getFilteredPassEvents(index) {
    const q = (passEventSearch[index] || '').toLowerCase().trim();
    if (!q) return passEvents;
    return passEvents.filter(e => (e.name || '').toLowerCase().includes(q));
}
function addTicket() {
    var newIndex = props.tickets.length;
    var uid = ticketUidCounter++;
    props.tickets.push({
        uid: uid,
        key: newTicketKey(uid),
        id: null,
        type: '',
        quantity: null,
        max_per_order: null,
        price: null,
        description: '',
        custom_fields: {},
        volume_discount: null,
        is_pass: false,
        pass_usage_type: 'per_occurrence',
        pass_max_uses: null,
        pass_valid_days: null,
        pass_scope: 'this_event',
        pass_allow_booking: false,
        pass_seats_per_occurrence: null,
        pass_cancel_cutoff_hours: '',
        pass_late_cancel_policy: 'forfeit',
        pass_admits_per_event: 1,
        pass_scope_group_id: '',
        pass_event_ids: [],
        sales_start_at_date: '',
        sales_start_at_time: '',
        sales_end_at_date: '',
        sales_end_at_time: '',
    });
    // A type added here stays open while it is filled in: it used to be open only while it had
    // no name, so typing its name folded it shut under the cursor.
    ticketOpen[props.tickets[newIndex].uid] = true;
    // Every type has its date pickers, shown or not: its sales dates open in place.
    nextTick(() => {
      nextTick(() => {
        initTicketSalesStartDatePicker(newIndex);
        initTicketSalesEndDatePicker(newIndex);
      });
    });
}
function removeTicket(index) {
    // Destroy flatpickr instances before removing
    document.querySelectorAll('.datepicker-ticket-sales-start').forEach(input => {
      forgetDatePicker(input);
    });
    document.querySelectorAll('.datepicker-ticket-sales-end').forEach(input => {
      forgetDatePicker(input);
    });
    props.tickets.splice(index, 1);
    if (props.tickets.length > 0) {
      nextTick(() => {
        initAllTicketSalesStartDatePickers();
        initAllTicketSalesEndDatePickers();
      });
    }
}
function initTicketSalesStartDatePicker(ticketIndex) {
    nextTick(() => {
      var input = rowDateField('.datepicker-ticket-sales-start', 'data-ticket-index', ticketIndex);
      if (!input || input._flatpickr) return;
      initRowDatePicker(input, props.tickets[ticketIndex].sales_start_at_date || null, function (dateStr) {
        props.tickets[ticketIndex].sales_start_at_date = dateStr;
      });
    });
}
function initAllTicketSalesStartDatePickers() {
    for (var i = 0; i < props.tickets.length; i++) {
      initTicketSalesStartDatePicker(i);
    }
}
function initTicketSalesStartTimePickerOnFocus(event, ticketIndex) {
    var inputEl = event.target;
    var dropdownEl = startDropdowns.get(props.tickets[ticketIndex].uid);
    if (dropdownEl && !inputEl._timepickerInit) {
      initPartTimePicker(inputEl, dropdownEl);
    }
}
function onTicketSalesStartTimeChange(ticketIndex, event) {
    var minutes = parseTimeToMinutes(event.target.value);
    if (minutes !== null) {
      var h = Math.floor(minutes / 60);
      var m = minutes % 60;
      props.tickets[ticketIndex].sales_start_at_time = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
      event.target.value = formatMinutesToTime(minutes);
    } else {
      props.tickets[ticketIndex].sales_start_at_time = '';
      event.target.value = '';
    }
}
function initTicketSalesEndDatePicker(ticketIndex) {
    nextTick(() => {
      var input = rowDateField('.datepicker-ticket-sales-end', 'data-ticket-index', ticketIndex);
      if (!input || input._flatpickr) return;
      initRowDatePicker(input, props.tickets[ticketIndex].sales_end_at_date || null, function (dateStr) {
        props.tickets[ticketIndex].sales_end_at_date = dateStr;
      });
    });
}
function initAllTicketSalesEndDatePickers() {
    for (var i = 0; i < props.tickets.length; i++) {
      initTicketSalesEndDatePicker(i);
    }
}
function initTicketSalesEndTimePickerOnFocus(event, ticketIndex) {
    var inputEl = event.target;
    var dropdownEl = endDropdowns.get(props.tickets[ticketIndex].uid);
    if (dropdownEl && !inputEl._timepickerInit) {
      initPartTimePicker(inputEl, dropdownEl);
    }
}
function onTicketSalesEndTimeChange(ticketIndex, event) {
    var minutes = parseTimeToMinutes(event.target.value);
    if (minutes !== null) {
      var h = Math.floor(minutes / 60);
      var m = minutes % 60;
      props.tickets[ticketIndex].sales_end_at_time = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
      event.target.value = formatMinutesToTime(minutes);
    } else {
      props.tickets[ticketIndex].sales_end_at_time = '';
      event.target.value = '';
    }
}
function getNextAvailableTicketFieldIndex(ticket) {
    const usedIndices = Object.values(ticket.custom_fields || {}).map(f => f.index).filter(i => i);
    for (let i = 1; i <= 10; i++) {
      if (!usedIndices.includes(i)) {
        return i;
      }
    }
    return null;
}
function addTicketVolumeDiscount(ticketIndex) {
    const ticket = props.tickets[ticketIndex];
    ticket.volume_discount = {
      min_quantity: 2,
      type: 'percentage',
      value: 10,
    };
}
function removeTicketVolumeDiscount(ticketIndex) {
    props.tickets[ticketIndex].volume_discount = null;
}
function addTicketMaxPerOrder(ticketIndex) {
    props.tickets[ticketIndex].max_per_order = 1;
}
function removeTicketMaxPerOrder(ticketIndex) {
    props.tickets[ticketIndex].max_per_order = null;
}
function addTicketCustomField(ticketIndex) {
    const ticket = props.tickets[ticketIndex];
    if (!ticket.custom_fields) {
      ticket.custom_fields = {};
    }
    const fieldCount = Object.keys(ticket.custom_fields).length;
    if (fieldCount >= 10) return;
    const fieldKey = 'field' + Date.now();
    const fieldIndex = getNextAvailableTicketFieldIndex(ticket);
    ticket.custom_fields = {
      ...ticket.custom_fields,
      [fieldKey]: { name: '', name_en: '', type: 'string', required: false, index: fieldIndex }
    };
}
function removeTicketCustomField(ticketIndex, fieldKey) {
    const ticket = props.tickets[ticketIndex];
    const newFields = { ...ticket.custom_fields };
    delete newFields[fieldKey];
    ticket.custom_fields = newFields;
}
function reorderTicketCustomFields(ticketIndex) {
    const container = document.querySelector(`#ticket-${ticketIndex}-custom-fields`);
    if (!container) return;
    const items = container.querySelectorAll('[data-ticket-field-key]');
    const ticket = props.tickets[ticketIndex];
    const newFields = {};
    items.forEach(item => {
      const key = item.dataset.ticketFieldKey;
      if (ticket.custom_fields[key]) {
        newFields[key] = ticket.custom_fields[key];
      }
    });
    ticket.custom_fields = newFields;
}
function initCustomFieldsSortable() {
    if (typeof Sortable === 'undefined') return;

    props.tickets.forEach((ticket, index) => {
      const ticketContainer = document.querySelector(`#ticket-${index}-custom-fields`);
      if (ticketContainer && !ticketContainer._sortableInitialized) {
        Sortable.create(ticketContainer, {
          handle: '.custom-field-drag-handle',
          animation: 150,
          ghostClass: 'opacity-50',
          // The type's place now, not when its list was made draggable: a type removed above it
          // moves it up, and its questions were read from a list that was no longer its own,
          // so the order shown was not the order saved.
          onEnd: () => reorderTicketCustomFields(props.tickets.indexOf(ticket)),
        });
        ticketContainer._sortableInitialized = true;
      }
    });
}
function getTicketCustomFieldCount(ticketIndex) {
    const ticket = props.tickets[ticketIndex];
    return Object.keys(ticket.custom_fields || {}).length;
}
/** "Stalls (72 seats)" - the band select was names alone, so bands were priced blind. */
function bandOptionLabel(band) {
    const plan = props.selectedSeatingPlan;
    const count = plan && plan.bandCounts ? plan.bandCounts[band] : 0;

    return count
      ? band + ' (' + count + ' ' + words.seating_seats.toLowerCase() + ')'
      : band;
}

// The questions' drag handles (Sortable): the form set this up after each of its own redraws.
onMounted(() => nextTick(() => initCustomFieldsSortable()));
onUpdated(() => nextTick(() => initCustomFieldsSortable()));

defineExpose({ addTicket, removeTicket, openTicketCard, initAllTicketSalesStartDatePickers, initAllTicketSalesEndDatePickers });
</script>
