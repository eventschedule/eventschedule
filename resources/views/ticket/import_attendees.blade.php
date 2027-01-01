<x-app-admin-layout>
    <x-slot name="head">
        <script src="{{ asset('js/vue.global.prod.js') }}" {!! nonce_attr() !!}></script>
        @if ($event && ! $requiresPro)
        <link rel="stylesheet" href="{{ asset('vendor/intl-tel-input/css/intlTelInput.css') }}">
        <script src="{{ asset('vendor/intl-tel-input/js/intlTelInput.min.js') }}" {!! nonce_attr() !!}></script>
        @endif
        <style {!! nonce_attr() !!}>
            [v-cloak] { display: none !important; }
            .iti { display: block !important; width: 100% !important; }
            .iti:not(.iti--country-only) > .iti__country-container { padding: 0 0 0 4px !important; }
            .dark .iti { --iti-dropdown-bg: rgb(var(--ap-bg)); --iti-hover-color: rgb(var(--ap-border)); --iti-border-color: rgb(var(--ap-border)); --iti-dialcode-color: rgb(var(--ap-ink-2)); --iti-arrow-color: rgb(var(--ap-ink-2)); }
            .dark .iti__dropdown-content, .dark .iti__selected-dial-code { color: rgb(var(--ap-ink-2)); }
            .dark .iti__search-input { background: rgb(var(--ap-bg)); color: rgb(var(--ap-ink-2)); border-color: rgb(var(--ap-border)); }
            .import-shell .page-filters { margin: 0 0 1rem; }
            .import-shell .page-filter select { min-width: 14rem; }
            /* The two ways in (type them, or bring a file) are the kit's tabs, inside the card. */
            .import-tabs.ap-tabs-wrap { margin: 0; padding: 1rem 1.25rem 0; }
            .import-pane { padding: 1.25rem; }
            .import-sheet { width: 100%; }
            .import-sheet th { padding: 0 0.5rem 0.5rem 0; font-size: 0.75rem; font-weight: 600; letter-spacing: 0.04em; text-align: start; text-transform: uppercase; white-space: nowrap; color: rgb(var(--ap-ink-3)); }
            .import-sheet td { padding: 0.25rem 0.5rem 0.25rem 0; vertical-align: top; }
            [dir="rtl"] .import-sheet th { padding: 0 0 0.5rem 0.5rem; }
            [dir="rtl"] .import-sheet td { padding: 0.25rem 0 0.25rem 0.5rem; }
            .import-sheet input:not([type="checkbox"]), .import-sheet select, .import-sheet textarea { min-width: 7rem; }
            .import-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem 1rem; margin-top: 1rem; border-top: 1px solid rgb(var(--ap-border)); padding-top: 1rem; }
            .import-foot-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem 1rem; }
            .import-drop { border: 2px dashed rgb(var(--ap-border-strong)); border-radius: 0.75rem; padding: 2rem 1.5rem; text-align: center; cursor: pointer; transition: border-color 0.2s, background-color 0.2s; }
            .import-drop:hover { background: var(--ap-tint-1); }
            .import-drop.is-over { border-color: var(--brand-blue); background: var(--ap-tint-1); }
        </style>
    </x-slot>

    @php $importRole = $roles->firstWhere('id', $selectedRoleId); @endphp

    {{-- Attendees brought in from somewhere else. It hangs from Sales, so its way back is named
         Sales (it used to be a grey "Back" button where the page's own actions belong). The Vue
         apps (#event-picker-app, #import-attendees-app) and their ids are as they were. --}}
    <div class="page-shell import-shell">
        <x-page-header :title="__('messages.import_attendees')" :lead="__('messages.import_attendees_lead')"
                       :back="route('sales')" :back-label="__('messages.sales')" />

        <div class="page-stack">
        <x-page-flash :keys="['status' => 'success', 'error' => 'error']" />

        {{-- Which schedule, then which of its events. A schedule whose plan has no import has no
             event to pick, so the second select is not drawn for it. --}}
        @if ($roles->count() > 1 || ($selectedRoleId && ! $requiresPro))
        <div class="page-filters">
            @if ($roles->count() > 1)
            <div class="page-filter">
                <label for="role-filter">{{ __('messages.schedule') }}</label>
                <select id="role-filter"
                    class="block w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] text-base">
                    @foreach ($roles as $r)
                        <option value="{{ \App\Utils\UrlUtils::encodeId($r->id) }}" {{ $selectedRoleId == $r->id ? 'selected' : '' }}>
                            {{ $r->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            @endif

            @if ($selectedRoleId && ! $requiresPro)
            <div class="page-filter">
                <span id="event-picker-label">{{ __('messages.event') }}</span>
                <div id="event-picker-app">
                <div class="relative" id="event-selector-dropdown">
                    <select aria-labelledby="event-picker-label" @mousedown.prevent="toggleDropdown" @keydown.space.prevent="toggleDropdown" @keydown.enter.prevent="toggleDropdown"
                        class="block w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] text-base cursor-pointer">
                        {{-- The event's name is its owner's text, inside a Vue mount: v-pre keeps Vue from compiling it. --}}
                        <option v-pre>{{ $event ? $event->translatedName() : __('messages.select_event_to_begin') }}</option>
                    </select>
                    <div v-cloak v-if="dropdownOpen" class="ap-dropdown absolute z-50 mt-1 rounded-lg ring-1 ring-black/5 dark:ring-white/[0.06] max-h-72 overflow-y-auto" style="min-width: 280px">
                        <button v-for="event in events" :key="event.id" @click="onEventChange(event.id)" type="button"
                            class="w-full flex items-center gap-3 px-3 py-2 text-start hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                            :class="event.id === selectedEventId ? 'bg-gray-50 dark:bg-gray-700/50' : ''">
                            <img v-if="event.image_url" :src="event.image_url" alt="" class="w-10 h-10 rounded object-cover flex-shrink-0">
                            <span v-else class="w-10 h-10 rounded bg-gray-100 dark:bg-gray-700 flex items-center justify-center flex-shrink-0">
                                <svg class="w-5 h-5 text-gray-400 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </span>
                            <span class="flex-1 min-w-0">
                                <span class="block truncate text-gray-900 dark:text-gray-100 text-sm font-medium">@{{ event.name }}</span>
                                <span v-if="event.starts_at" class="block truncate text-gray-500 dark:text-gray-400 text-xs">@{{ event.starts_at }}</span>
                            </span>
                            <svg v-if="event.id === selectedEventId" class="w-5 h-5 text-[var(--brand-blue)] flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                            </svg>
                        </button>
                        <div v-if="!events.length" class="px-3 py-4 text-sm text-gray-500 dark:text-gray-400 text-center">
                            {{ __('messages.no_events') }}
                        </div>
                    </div>
                </div>
                </div>
            </div>
            @endif
        </div>
        @endif

        @if ($requiresPro)
        {{-- Told which schedule it is about, so its button goes to that schedule's plan and not to
             the public pricing page. Only the owner can buy the plan. --}}
        <x-plan-gate tier="pro" :title="__('messages.import_attendees')" :role="$importRole" :subdomain="$importRole?->subdomain"
            :canUpgrade="auth()->user()->id == $importRole?->user_id">
            {{ __('messages.import_attendees_lead') }}
        </x-plan-gate>
        @elseif (! $event)
        <div class="ap-card rounded-xl">
            <x-page-empty :title="__('messages.select_event_to_begin')" :text="$events->isEmpty() ? __('messages.no_events') : null"
                icon="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
        </div>
        @else
        <div id="import-attendees-app" v-cloak>
            {{-- Event date picker (recurring events only) --}}
            <div v-if="isRecurring" class="page-filters mb-4">
                <label class="page-filter">
                    <span>{{ __('messages.event_date') }}</span>
                    <input ref="eventDatePicker" type="text"
                        class="w-48 rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] shadow-sm text-sm">
                </label>
            </div>

            {{-- Tabs --}}
            <div class="ap-card rounded-xl overflow-hidden">
                <div class="ap-tabs-wrap import-tabs">
                    <div class="ap-tabs" role="tablist">
                        <button type="button" class="ap-tab" role="tab" id="import-tab-form" aria-controls="import-pane-form" :aria-selected="tab === 'form' ? 'true' : 'false'" @click="tab = 'form'">
                            {{ __('messages.form_entry') }}
                        </button>
                        <button type="button" class="ap-tab" role="tab" id="import-tab-csv" aria-controls="import-pane-csv" :aria-selected="tab === 'csv' ? 'true' : 'false'" @click="tab = 'csv'">
                            {{ __('messages.upload_csv') }}
                        </button>
                    </div>
                </div>

                {{-- Form tab --}}
                <div v-show="tab === 'form'" class="import-pane" id="import-pane-form" role="tabpanel" aria-labelledby="import-tab-form">
                    <x-page-notice tone="error" class="mb-4" v-if="formErrors.length">
                        <ul class="list-disc list-inside">
                            <li v-for="err in formErrors" :key="err">@{{ err }}</li>
                        </ul>
                    </x-page-notice>

                    <div class="overflow-x-auto">
                        <table class="import-sheet">
                            <thead>
                                <tr>
                                    <th v-if="hasAnyCustomFields" class="w-8"></th>
                                    <th scope="col">{{ __('messages.name') }}</th>
                                    <th scope="col">{{ __('messages.email') }}</th>
                                    <th scope="col" v-if="showPhone">{{ __('messages.phone') }}</th>
                                    <th scope="col" v-if="tickets.length > 1">{{ __('messages.ticket_type') }}</th>
                                    <th scope="col" class="w-28">{{ __('messages.quantity') }}</th>
                                    <th scope="col" v-if="showAmount" class="w-28">{{ __('messages.amount') }}</th>
                                    <th scope="col" v-if="!showAmount" class="w-32">{{ __('messages.status') }}</th>
                                    <th scope="col" v-for="cf in eventCustomFields" :key="'ecf-'+cf.index">
                                        <span>@{{ cf.name }}</span><span v-if="cf.required" class="text-red-500 ms-0.5">*</span>
                                    </th>
                                    <th class="w-16"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template v-for="(entry, index) in entries" :key="entry._key">
                                    <tr>
                                        <td v-if="hasAnyCustomFields">
                                            <button v-if="ticketCustomFieldsFor(entry.ticket_id).length" type="button" @click="toggleExpand(index)"
                                                class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 p-1">
                                                <svg class="w-4 h-4 transform transition-transform" :class="expanded.includes(index) ? 'rotate-90' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                                </svg>
                                            </button>
                                        </td>
                                        <td><input v-model="entry.name" type="text" aria-label="{{ __('messages.name') }}" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm"></td>
                                        <td><input v-model="entry.email" type="email" aria-label="{{ __('messages.email') }}" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm" placeholder="email@example.com"></td>
                                        <td v-if="showPhone">
                                            <input type="tel" aria-label="{{ __('messages.phone') }}" :ref="setPhoneRef" :data-key="entry._key" :required="eventHasPhone"
                                                class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                        </td>
                                        <td v-if="tickets.length > 1">
                                            <select v-model="entry.ticket_id" aria-label="{{ __('messages.ticket_type') }}" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                                <option v-for="t in tickets" :key="t.id" :value="t.id">@{{ t.type }}</option>
                                            </select>
                                        </td>
                                        <td><input v-model.number="entry.quantity" type="number" min="1" aria-label="{{ __('messages.quantity') }}" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm"></td>
                                        <td v-if="showAmount"><input v-model="entry.amount" type="number" step="0.01" min="0" aria-label="{{ __('messages.amount') }}" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm"></td>
                                        <td v-if="!showAmount">
                                            <select v-model="entry.status" aria-label="{{ __('messages.status') }}" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                                <option value="paid">{{ __('messages.paid') }}</option>
                                                <option value="unpaid">{{ __('messages.unpaid') }}</option>
                                            </select>
                                        </td>
                                        <td v-for="cf in eventCustomFields" :key="'ecfv-'+cf.index">
                                            <select v-if="cf.type === 'switch'" v-model="entry.custom_values[cf.index]" :required="cf.required" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                                <option value=""></option>
                                                <option value="Yes">{{ __('messages.yes') }}</option>
                                                <option value="No">{{ __('messages.no') }}</option>
                                            </select>
                                            <input v-else-if="cf.type === 'date'" v-model="entry.custom_values[cf.index]" type="date" :required="cf.required" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                            <select v-else-if="cf.type === 'dropdown'" v-model="entry.custom_values[cf.index]" :required="cf.required" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                                <option value=""></option>
                                                <option v-for="opt in cf.options" :key="opt" :value="opt">@{{ opt }}</option>
                                            </select>
                                            <textarea v-else-if="cf.type === 'multiline_string'" v-model="entry.custom_values[cf.index]" :required="cf.required" rows="1" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm"></textarea>
                                            <input v-else v-model="entry.custom_values[cf.index]" type="text" :required="cf.required" :placeholder="cf.type === 'multiselect' ? commaSeparatedLabel : ''" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                        </td>
                                        <td>
                                            <button v-if="entries.length > 1" type="button" @click="removeRow(index)" class="event-link is-danger">
                                                {{ __('messages.remove') }}
                                            </button>
                                        </td>
                                    </tr>
                                    <tr v-if="expanded.includes(index) && ticketCustomFieldsFor(entry.ticket_id).length">
                                        <td></td>
                                        <td :colspan="visibleColSpan">
                                            <div class="bg-gray-50 dark:bg-gray-800 rounded-lg p-3">
                                                <p class="text-xs text-gray-500 dark:text-gray-400 mb-2">{{ __('messages.ticket_custom_fields') }}</p>
                                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                                    <div v-for="cf in ticketCustomFieldsFor(entry.ticket_id)" :key="'tcf-'+cf.index">
                                                        <label class="block text-xs text-gray-600 dark:text-gray-400 mb-1">
                                                            <span>@{{ cf.name }}</span><span v-if="cf.required" class="text-red-500 ms-0.5">*</span>
                                                        </label>
                                                        <select v-if="cf.type === 'switch'" v-model="entry.ticket_custom_values[cf.index]" :required="cf.required" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                                            <option value=""></option>
                                                            <option value="Yes">{{ __('messages.yes') }}</option>
                                                            <option value="No">{{ __('messages.no') }}</option>
                                                        </select>
                                                        <input v-else-if="cf.type === 'date'" v-model="entry.ticket_custom_values[cf.index]" type="date" :required="cf.required" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                                        <select v-else-if="cf.type === 'dropdown'" v-model="entry.ticket_custom_values[cf.index]" :required="cf.required" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                                            <option value=""></option>
                                                            <option v-for="opt in cf.options" :key="opt" :value="opt">@{{ opt }}</option>
                                                        </select>
                                                        <textarea v-else-if="cf.type === 'multiline_string'" v-model="entry.ticket_custom_values[cf.index]" :required="cf.required" rows="2" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm"></textarea>
                                                        <div v-else-if="cf.type === 'multiselect'" class="space-y-1">
                                                            <label v-for="opt in cf.options" :key="opt" class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                                                <input type="checkbox" :value="opt" :checked="multiselectContains(entry.ticket_custom_values[cf.index], opt)"
                                                                    @change="toggleMultiselect(entry.ticket_custom_values, cf.index, opt, $event.target.checked)"
                                                                    class="rounded border-gray-300 dark:border-gray-600 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                                                                @{{ opt }}
                                                            </label>
                                                        </div>
                                                        <input v-else v-model="entry.ticket_custom_values[cf.index]" type="text" :required="cf.required" class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-3">
                        <button type="button" @click="addRow()" class="event-link">
                            + {{ __('messages.add_attendee_row') }}
                        </button>
                    </div>

                    <div class="space-y-3">
                        <div class="import-foot">
                            <p class="text-sm text-gray-600 dark:text-gray-400">
                                @{{ validCount }} {{ __('messages.attendees_to_import') }}
                            </p>
                            <div class="import-foot-actions">
                                <div class="flex items-center gap-3">
                                    <label class="relative w-11 h-6 cursor-pointer flex-shrink-0">
                                        <input type="checkbox" v-model="sendEmails" class="sr-only peer">
                                        <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] transition-colors"></div>
                                        <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
                                    </label>
                                    <span class="text-sm font-medium text-gray-700 dark:text-gray-300 cursor-pointer" @click="sendEmails = !sendEmails">{{ __('messages.send_email') }}</span>
                                </div>
                                <x-brand-button @click="submit()" ::disabled="submitting || validCount === 0 || (sendEmails && !hasEmailSettings)">
                                    <span v-if="!submitting">{{ __('messages.save_n_attendees') }}</span>
                                    <span v-else>{{ __('messages.loading') }}...</span>
                                </x-brand-button>
                            </div>
                        </div>
                        @if (! $hasEmailSettings && $emailSettingsRole)
                        <x-page-notice tone="warn" v-if="sendEmails">
                            @if (config('app.hosted'))
                            {{ __('messages.notification_requires_email_settings') }}
                            <x-link href="{{ route('role.edit', ['subdomain' => $emailSettingsRole->subdomain]) }}#integration-tab-email"
                                target="_blank" rel="noopener">{{ __('messages.configure_email_settings') }}</x-link>
                            @else
                            {{-- A selfhosted install has one mailer and no Email Settings tab to link to. --}}
                            {{ __('messages.email_not_configured') }}
                            @endif
                        </x-page-notice>
                        @endif
                    </div>
                </div>

                {{-- CSV tab --}}
                <div v-show="tab === 'csv'" class="import-pane" id="import-pane-csv" role="tabpanel" aria-labelledby="import-tab-csv">
                    <x-page-notice tone="error" class="mb-4" v-if="csvErrors.length">
                        <ul class="list-disc list-inside">
                            <li v-for="err in csvErrors" :key="err">@{{ err }}</li>
                        </ul>
                    </x-page-notice>

                    <input ref="csvFileInput" type="file" accept=".csv,text/csv" @change="handleCsvFileInput" class="hidden">
                    <div v-if="!csvHeaders.length" class="mb-4">
                        <div @click="$refs.csvFileInput.click()"
                            @dragover.prevent="csvDragOver = true"
                            @dragenter.prevent="csvDragOver = true"
                            @dragleave.prevent.self="csvDragOver = false"
                            @drop.prevent="handleCsvDrop"
                            :class="{ 'is-over': csvDragOver }"
                            class="import-drop">
                            <svg class="w-8 h-8 mx-auto text-gray-400 dark:text-gray-500 mb-2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                            </svg>
                            <p class="text-sm text-gray-700 dark:text-gray-300 pointer-events-none">{{ __('messages.drop_csv_or_click') }}</p>
                        </div>
                    </div>

                    <div v-if="csvHeaders.length">
                        <p class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ __('messages.map_columns') }}</p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 mb-4">
                            <div v-for="(header, idx) in csvHeaders" :key="'map-'+idx">
                                <div class="text-xs text-gray-500 dark:text-gray-400 mb-1">@{{ header }}</div>
                                <select v-model="columnMappings[idx]"
                                    class="w-full text-sm rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
                                    <option value="skip">{{ __('messages.skip_column') }}</option>
                                    <option value="name">{{ __('messages.name') }}</option>
                                    <option value="email">{{ __('messages.email') }}</option>
                                    <option value="phone">{{ __('messages.phone') }}</option>
                                    <option value="ticket_type">{{ __('messages.ticket_type') }}</option>
                                    <option value="quantity">{{ __('messages.quantity') }}</option>
                                    <option value="amount">{{ __('messages.amount') }}</option>
                                    <option value="status">{{ __('messages.status') }}</option>
                                    <option v-for="cf in eventCustomFields" :key="'opt-ecf-'+cf.index" :value="'custom:'+cf.index">
                                        {{ __('messages.event') }}: @{{ cf.name }}
                                    </option>
                                    <option v-for="cf in uniqueTicketCustomFields" :key="'opt-tcf-'+cf.index" :value="'ticket_custom:'+cf.index">
                                        {{ __('messages.ticket') }}: @{{ cf.name }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        {{-- Clear first, the button that goes on last. --}}
                        <div class="page-form-actions">
                            <button type="button" @click="clearCsv()" class="page-tool">
                                {{ __('messages.clear') }}
                            </button>
                            <x-brand-button @click="applyCsvToForm()">
                                {{ __('messages.next') }}
                            </x-brand-button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- CSV preview in its own panel --}}
            <section v-if="tab === 'csv' && csvHeaders.length" class="ap-card rounded-xl page-card is-flush mt-4">
                <div class="page-card-head">
                    <h2 class="page-card-title">{{ __('messages.csv_preview') }}</h2>
                </div>
                <div class="page-scroll max-h-60">
                    <table class="page-table">
                        <thead>
                            <tr>
                                <th scope="col" v-for="(h, i) in csvHeaders" :key="'hh-'+i">@{{ h }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, ri) in csvRows.slice(0, 5)" :key="'rr-'+ri">
                                <td v-for="(cell, ci) in row" :key="'cc-'+ci">@{{ cell }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="page-card-foot">{{ __('messages.row_count') }}: @{{ csvRows.length }}</div>
            </section>
        </div>
        @endif
        </div>
    </div>

    @if ($selectedRoleId)
    <script {!! nonce_attr() !!}>
        (function() {
            const roleFilter = document.getElementById('role-filter');
            if (roleFilter) {
                const initialRoleValue = roleFilter.value;
                roleFilter.addEventListener('change', function() {
                    if (window._importAttendeesIsDirty && !confirm(@json(__('messages.unsaved_changes_confirm')))) {
                        this.value = initialRoleValue;
                        return;
                    }
                    window._skipUnsavedWarning = true;
                    const url = new URL(window.location.href);
                    if (this.value) {
                        url.searchParams.set('role_id', this.value);
                    } else {
                        url.searchParams.delete('role_id');
                    }
                    url.searchParams.delete('event_id');
                    window.location.href = url.toString();
                });
            }

            // No event to pick on a schedule whose plan has no import: the picker is not drawn.
            if (! document.getElementById('event-picker-app')) {
                return;
            }

            const { createApp } = Vue;

            createApp({
                data() {
                    return {
                        events: @json($events),
                        selectedEventId: @json($event ? \App\Utils\UrlUtils::encodeId($event->id) : ''),
                        dropdownOpen: false,
                    };
                },
                methods: {
                    toggleDropdown() { this.dropdownOpen = !this.dropdownOpen; },
                    closeDropdown() { this.dropdownOpen = false; },
                    onEventChange(eventId) {
                        if (window._importAttendeesIsDirty && !confirm(@json(__('messages.unsaved_changes_confirm')))) {
                            this.closeDropdown();
                            return;
                        }
                        window._skipUnsavedWarning = true;
                        this.selectedEventId = eventId;
                        this.closeDropdown();
                        const url = new URL(window.location.href);
                        if (eventId) {
                            url.searchParams.set('event_id', eventId);
                        } else {
                            url.searchParams.delete('event_id');
                        }
                        window.location.href = url.toString();
                    },
                },
                mounted() {
                    document.addEventListener('click', (e) => {
                        const el = document.getElementById('event-selector-dropdown');
                        if (el && !el.contains(e.target)) this.closeDropdown();
                    });
                    document.addEventListener('keydown', (e) => {
                        if (e.key === 'Escape') this.closeDropdown();
                    });
                },
            }).mount('#event-picker-app');
        })();
    </script>
    @endif

    @if ($event && ! $requiresPro)
    @php
        $normalizeCustomFields = function ($fields) {
            $i = 1;
            $result = [];
            foreach (($fields ?? []) as $fc) {
                $index = (int) ($fc['index'] ?? $i);
                $i++;
                if ($index >= 1 && $index <= 10) {
                    $type = $fc['type'] ?? 'string';
                    $options = [];
                    if (in_array($type, ['dropdown', 'multiselect'], true)) {
                        $raw = $fc['options'] ?? '';
                        if (is_array($raw)) {
                            $options = array_values(array_filter(array_map('trim', $raw)));
                        } else {
                            $options = array_values(array_filter(array_map('trim', explode(',', (string) $raw))));
                        }
                    }
                    $result[] = [
                        'name' => $fc['name'] ?? '',
                        'index' => $index,
                        'type' => $type,
                        'options' => $options,
                        'required' => (bool) ($fc['required'] ?? false),
                    ];
                }
            }
            return $result;
        };
        $ticketsPayload = [];
        foreach ($tickets as $t) {
            $ticketsPayload[] = [
                'id' => \App\Utils\UrlUtils::encodeId($t->id),
                'raw_id' => $t->id,
                'type' => $t->type ?: __('messages.ticket'),
                'price' => (float) $t->price,
                'price_display' => number_format((float) $t->price, 2),
                'custom_fields' => $normalizeCustomFields($t->custom_fields ?? []),
            ];
        }
        $eventCustomFieldsPayload = $normalizeCustomFields($event->custom_fields ?? []);
        $selectedRoleForCountry = $roles->firstWhere('id', $selectedRoleId);
        $initialCountry = strtolower(
            $selectedRoleForCountry->country_code
            ?? $event->creatorRole->country_code
            ?? 'us'
        );
    @endphp
    {{-- The page's script is resources/js/pages/attendee-import.js, named on the request so
         layouts/app loads it ahead of app.js; what the server tells it is this island. --}}
    @php
        request()->attributes->set('page_vite_entries', array_merge(request()->attributes->get('page_vite_entries', []), ['resources/js/pages/attendee-import.js']));
        $importAttendeesConfig = [
            'tickets' => $ticketsPayload,
            'eventCustomFields' => $eventCustomFieldsPayload,
            'eventDates' => $eventDates,
            'isRecurring' => (bool) $event->days_of_week,
            'eventHasPhone' => (bool) $event->require_phone,
            'hasEmailSettings' => (bool) $hasEmailSettings,
            'initialCountry' => $initialCountry,
            'utilsScript' => asset('vendor/intl-tel-input/js/utils.js'),
            'csrf' => csrf_token(),
            'submitUrl' => route('sales.import_store'),
            'eventId' => \App\Utils\UrlUtils::encodeId($event->id),
            't' => [
                'commaSeparated' => __('messages.comma_separated'),
                'fileTooLarge' => __('messages.file_too_large'),
                'noValidEmails' => __('messages.no_valid_emails'),
                'rowError' => __('messages.row_error', ['row' => ':row', 'error' => ':error']),
                'invalidEmail' => __('messages.invalid_email'),
                'duplicateEmail' => __('messages.duplicate_email'),
                'phoneRequired' => __('messages.phone').' '.strtolower(__('messages.required')),
                'required' => strtolower(__('messages.required')),
            ],
        ];
    @endphp
    <script {!! nonce_attr() !!}>
        window.ImportAttendeesConfig = @json($importAttendeesConfig);
    </script>
    @endif
</x-app-admin-layout>
