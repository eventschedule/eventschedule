// The event import page's script (resources/views/event/import.blade.php, the partial both the
// schedule's Import page and the guest's Add events page include), moved out of the page's inline
// <script> into the Vite build (docs/REFACTOR_PLAN.md, F4 stage A: a verbatim relocation).
//
// Every value the server wrote into the old inline code is in ONE nonce'd data island the partial
// prints where the script was, window.EventImportConfig. A Blade @if or @unless that printed a part
// of the script is a flag of the island tested at run time: around statements an if, around the
// members of an object literal a spread of that object or of nothing, so the object has the same
// members in the same order.
//
// Load order is part of the behaviour. The partial names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js (or resources/js/guest.js), so it runs once the page is parsed, after every
// inline script (the Vue the partial loads among them: Vue is still the global build here) and
// before those two, as the inline script did. Its names were globals of a classic script; nothing
// outside it read them (views, resources/js, public/js, tests), and the one handle other code uses,
// window.__importApp, is set on window by name.

const EventImportConfig = window.EventImportConfig;

    document.addEventListener('DOMContentLoaded', function() {
        // Initialize flatpickr for any existing datepickers on page load
        initializeFlatpickr();
    });

    // Function to initialize flatpickr on date-only datepicker elements
    function initializeFlatpickr() {
        var fpLocale = window.flatpickrLocales ? window.flatpickrLocales[window.appLocale] : null;
        var localeConfig = fpLocale ? { locale: fpLocale } : {};

        // Select only date inputs (datepicker_date_X class)
        document.querySelectorAll('[class*="datepicker_date_"]').forEach(element => {
            // Destroy existing flatpickr instance if it exists
            if (element._flatpickr) {
                element._flatpickr.destroy();
            }

            // Extract index from class name for Vue model sync
            var classMatch = element.className.match(/datepicker_date_(\d+)/);
            var idx = classMatch ? parseInt(classMatch[1], 10) : null;

            var f = flatpickr(element, Object.assign({
                allowInput: true,
                enableTime: false,
                altInput: true,
                altFormat: "M j, Y",
                dateFormat: "Y-m-d",
                onChange: function(selectedDates, dateStr) {
                    // Sync flatpickr selection back to Vue model
                    if (idx !== null && window.__importApp && window.__importApp.preview && window.__importApp.preview.parsed[idx]) {
                        window.__importApp.preview.parsed[idx].event_date = dateStr;
                    }
                },
            }, localeConfig));

            // Prevent keyboard input as per edit view
            if (f && f._input) {
                f._input.onkeydown = () => false;
            }
        });
    }

    const { createApp } = Vue

    // A listed series has one card, which edits its first date. These say what each later date
    // takes from it (effectiveRow()).
    // What is a date's own whatever the card says: when it is, and which entry it is.
    const IMPORT_SERIES_OWN_FIELDS = ['event_date', 'event_date_time', 'sort_at', 'series', 'event_url', 'event_id', 'source_uid'];
    // A venue is one thing: all of these follow the first date, or none does.
    const IMPORT_SERIES_VENUE_FIELDS = ['venue_id', 'venue_name', 'venue_name_en', 'event_address', 'venue_address1_en', 'event_city', 'event_city_en',
        'event_state', 'event_state_en', 'event_postal_code', 'event_country_code', 'matched_venue_name', 'venue_subdomain', 'venue_is_claimable'];
    // The ones that say which place it is.
    const IMPORT_SERIES_VENUE_IDENTITY = ['venue_id', 'venue_name', 'event_address', 'event_city'];
    // So is when it starts and ends: a start from one date with an end from another is no time.
    const IMPORT_SERIES_TIME_FIELDS = ['event_start_time', 'event_end_time', 'event_duration'];
    // A field a schedule can require, by the key of the row that holds it.
    const IMPORT_REQUIRED_ROW_FIELDS = { short_description: 'short_description', description: 'event_details', ticket_price: 'ticket_price',
        coupon_code: 'coupon_code', registration_url: 'registration_url', category_id: 'category_id', group_id: 'group_id' };

    function importIsBlank(value) {
        return value === undefined || value === null || value === '' || (Array.isArray(value) && ! value.length);
    }

    // The same, with nothing being nothing however it is written (null, '', a list of none).
    function importSameValue(a, b) {
        return JSON.stringify(importIsBlank(a) ? null : a) === JSON.stringify(importIsBlank(b) ? null : b);
    }

    var app = createApp({
        data() {
            return {
                honeypot: '',
                eventDetails: '',
                preview: null,
                isLoading: false,
                isUploadingImage: null,
                isUploadingDetailsImage: false,
                errorMessage: null,
                savedEvents: [],
                savedEventData: [],
                saveErrors: [],
                isDragging: false,
                isDraggingDetails: false,
                dragCounter: 0,
                dragTimeout: null,
                dragStartTime: 0,
                isDragActive: false,
                showAllFields: false,
                importFields: EventImportConfig.importFields,
                requiredFields: EventImportConfig.requiredFields,
                groups: EventImportConfig.groups,
                descriptionEditors: {},
                isCurator: EventImportConfig.isCurator,
                detailsImage: null,
                detailsImageUrl: null,
                currentRequestId: null,
                // Links are an editor's: the guest submission form shares this component.
                isGuestPage: EventImportConfig.isGuestPage,
                feedsAllowed: EventImportConfig.feedsAllowed,
                feedPlanNotice: false,
                // No AI key on this install: the box takes links only.
                linksOnly: EventImportConfig.linksOnly,
                readingHost: '',
                isSlow: false,
                slowTimer: null,
                // Where events are being brought in from: the box, or Google Calendar.
                source: EventImportConfig.source,
                google: {
                    connected: EventImportConfig.googleConnected,
                    loading: false,
                    loaded: false,
                    account: null,
                    calendars: [],
                    canSwitch: false,
                    selected: null,
                    // What went wrong at Google on the way back, said beside the button.
                    error: EventImportConfig.googleError,
                },
                // The list a preview of two or more becomes.
                selectedRows: [],
                expandedRow: null,
                isAddingAll: false,
                addProgress: { done: 0, total: 0 },
                addSummary: null,
                stoppedByLimit: false,
                allDone: false,
                // Each listed series as it arrived, to tell what was edited on its first row.
                seriesOriginals: {},
                // Something was added on this visit. Outlives "Clear" and "Start over", which
                // empty the lists the Back button used to look in.
                addedAny: false,
                // How many events this visit put on the schedule, which is what the schedule
                // announces on arrival. Not the saved rows on screen: removing a row that was
                // added takes it off the screen, not off the schedule, and so does "Clear".
                addedCount: 0,
                savingEvents: [], // Track which events are currently being saved
                createAccount: false, // New data property for guest user account creation
                acceptedTerms: false,
                // A request that is waiting for the schedule's approval: what the server said about
                // it. The page shows this instead of going to an event page that does not answer yet.
                guestSent: null,
                userName: '',
                userEmail: '',
                userPassword: '',
                venues: EventImportConfig.venues,
                eventVenueTypes: [],      // 'use_existing' | 'create_new' per event
                eventSelectedVenues: [],  // selected venue object per event
                eventClaimVenue: [],      // bool per event: claim ownership of a venue nobody owns yet
                // Time picker dropdown
                activeTimeDropdown: null,
                highlightedTimeIndex: {},
                timeFilter: {},
                timeOptions: [],
            }
        },

        mounted() {
            // Component is mounted and ready
            // Show the form now that Vue.js has loaded
            this.$nextTick(() => {
                document.getElementById('event-import-app').classList.add('loaded');
            });
            if (this.source === 'google' && this.google.connected) {
                this.loadGoogleCalendars();
            }
        },

        computed: {
            canSubmit() {
                if (this.linksOnly) {
                    return this.isLink;
                }

                return this.eventDetails.trim() || this.detailsImage;
            },

            // The box holds one web address and nothing else, so it is read as a link rather than
            // as text. Decided here, by what is in the box: the server never looks for an address
            // inside pasted text.
            isLink() {
                if (this.isGuestPage || this.detailsImage) {
                    return false;
                }
                const text = this.eventDetails.trim();
                if (! text || /\s/.test(text)) {
                    return false;
                }

                return /^(https?|webcals?):\/\/\S+\.\S+/i.test(text)
                    // "venue.com/events" without the scheme. The last label has to be letters, or
                    // "8.30pm" would count.
                    || /^(?:[a-z0-9-]+\.)+[a-z]{2,}(?:[\/?#]\S*)?$/i.test(text);
            },

            linkUrl() {
                const text = this.eventDetails.trim();

                return /^[a-z][a-z0-9+.-]*:\/\//i.test(text) ? text : 'https://' + text;
            },

            // Where the link goes, without the scheme: what the person recognises.
            linkLabel() {
                return this.linkUrl.replace(/^[a-z][a-z0-9+.-]*:\/\//i, '').replace(/\/$/, '');
            },

            linkHost() {
                return this.linkLabel.split(/[\/?#]/)[0];
            },

            submitLabel() {
                if (this.isLink) {
                    return EventImportConfig.t.import_read_link;
                }
                if (this.detailsImage && ! this.eventDetails.trim()) {
                    return EventImportConfig.t.import_read_flyer;
                }

                return this.linksOnly
                    ? EventImportConfig.t.import_read_link
                    : EventImportConfig.t.import_read_text;
            },

            readingLabel() {
                return this.readingHost
                    ? EventImportConfig.t.import_reading_host.replace('__HOST__', this.readingHost)
                    : EventImportConfig.t.import_reading;
            },

            memberVenues() {
                return this.venues.filter(v => v.is_member);
            },

            followingVenues() {
                return this.venues.filter(v => !v.is_member && !v.is_connected);
            },

            connectedVenues() {
                return this.venues.filter(v => !v.is_member && v.is_connected);
            },

            venueGroupCount() {
                return [this.memberVenues, this.followingVenues, this.connectedVenues]
                    .filter(group => group.length > 0).length;
            },

            // Two or more events, for an editor: a list to choose from rather than a stack of forms.
            listMode() {
                return ! this.isGuestPage && !! (this.preview && this.preview.parsed && this.preview.parsed.length > 1);
            },

            // The header above the results: for a list, and for a single event that came from
            // a link or a calendar, which has the same things to say (where it was read, what
            // was left out, that it is a one-time copy, "Read the whole page").
            showsReadSummary() {
                return this.listMode || (! this.isGuestPage && !! (this.preview && this.preview.meta && this.preview.parsed && this.preview.parsed.length === 1));
            },

            // The rows of each listed series, by its id. Asked for by every row on every
            // render, so it is worked out once per list and not once per question.
            seriesIndex() {
                const index = {};
                if (this.preview && this.preview.parsed) {
                    this.preview.parsed.forEach((event, i) => {
                        if (event.series) {
                            (index[event.series.id] = index[event.series.id] || []).push(i);
                        }
                    });
                }

                return index;
            },

            // Whether each row could be added as it stands, by index. A listed series is one
            // row: it is complete when every one of its dates is, and each date says the same.
            completeRows() {
                const complete = [];
                if (! this.preview || ! this.preview.parsed) {
                    return complete;
                }
                this.preview.parsed.forEach((event, i) => {
                    if (complete[i] !== undefined) {
                        return;
                    }
                    const indexes = this.rowIndexes(i);
                    const whole = indexes.every(date => this.isEventComplete(this.effectiveRow(date)));
                    indexes.forEach(date => {
                        complete[date] = whole;
                    });
                });

                return complete;
            },

            // Nothing in the list is left to add.
            everythingAdded() {
                return this.listMode && this.visibleRows.length > 0 && this.visibleRows.every(i => this.rowState(i) === 'saved');
            },

            // The rows on screen. A listed series is one row, under the first of its dates.
            visibleRows() {
                return this.listMode ? this.preview.parsed.map((event, i) => i).filter(i => this.isRowVisible(i)) : [];
            },

            // Rows that could be added: complete, and not added already.
            selectableCount() {
                return this.visibleRows.filter(i => this.rowState(i) !== 'saved' && this.rowComplete(i)).length;
            },

            // Rows, for "3 of 4 selected". The button counts events: a series of twelve dates is
            // one row and twelve events, and the row says so.
            selectedRowCount() {
                return this.visibleRows.filter(i => this.rowState(i) !== 'saved' && this.rowSelected(i)).length;
            },

            // Events the button would add.
            selectedCount() {
                return this.listMode ? this.preview.parsed.filter((event, idx) => this.isQueued(idx)).length : 0;
            },

            allSelected() {
                return this.selectableCount > 0 && this.selectedRowCount === this.selectableCount;
            },

            selectedLabel() {
                return EventImportConfig.t.import_selected_count
                    .replace('__S__', this.selectedRowCount).replace('__T__', this.visibleRows.filter(i => this.rowState(i) !== 'saved').length);
            },

            addLabel() {
                if (this.allDone) {
                    return EventImportConfig.t.import_added_all.replace('__N__', this.addedCount);
                }

                // While it works the button keeps the number it was pressed with; the bar beside
                // it is what counts down. A card's own Save is not this button's work: it goes
                // on saying what is ticked.
                const count = this.isAddingAll && ! this.addProgress.card ? this.addProgress.total : this.selectedCount;

                return count === 1
                    ? EventImportConfig.t.import_add_one
                    : EventImportConfig.t.import_add_many.replace('__N__', count);
            },

            progressLabel() {
                return EventImportConfig.t.import_saving_progress
                    .replace('__D__', Math.min(this.addProgress.done + 1, this.addProgress.total)).replace('__T__', this.addProgress.total);
            },

            summaryLabel() {
                if (! this.addSummary) {
                    return '';
                }
                let label = this.addSummary.failed
                    ? EventImportConfig.t.import_added_summary
                        .replace('__A__', this.addSummary.added).replace('__F__', this.addSummary.failed)
                    : EventImportConfig.t.import_added_all2.replace('__A__', this.addSummary.added);
                if (this.stoppedByLimit) {
                    label += ' ' + EventImportConfig.t.import_stopped_daily_limit;
                }

                return label;
            },

            foundLabel() {
                const meta = this.preview.meta;
                // Counted off the page, so it stays true when a row is removed.
                const count = this.listMode ? this.visibleRows.length : this.preview.parsed.length;

                // The host is isolated (LRI ... PDI): inside a right-to-left sentence it otherwise
                // takes the count that follows it into its own left-to-right run.
                if (meta && meta.source === 'google' && meta.host) {
                    // A calendar's name is the person's own text: isolated, whichever way it runs.
                    return EventImportConfig.t.import_found_in_calendar.replace('__C__', '\u2068' + meta.host + '\u2069').replace('__N__', count);
                }

                return meta && meta.host
                    ? EventImportConfig.t.import_found_on_host.replace('__H__', '\u2066' + meta.host + '\u2069').replace('__N__', count)
                    : EventImportConfig.t.import_found_events.replace('__N__', count);
            },

            // The zone the times are in is said out loud: a wrong one is otherwise invisible until
            // every event is an hour or three off.
            timezoneLabel() {
                const zone = (this.preview.meta && this.preview.meta.timezone) || EventImportConfig.captureTimezone;

                return EventImportConfig.t.import_times_shown_in.replace('__Z__', '\u2066' + zone.replace(/_/g, ' ') + '\u2069');
            },

            // What a feed reads is what the page read without the model: a calendar, or a page's
            // own event data. Text, a flyer, a page the model read and a connected Google
            // calendar are not addresses a feed can follow.
            canKeepInSync() {
                return ! this.isGuestPage && !! (this.preview && this.preview.meta) && ['ics', 'page'].includes(this.preview.meta.source) && this.isLink;
            },

            // What the person should know before choosing: what was left out and why, and that a
            // link is copied once, not followed.
            listNotes() {
                const meta = this.preview.meta;
                if (! meta) {
                    return [];
                }
                const notes = [];
                if (meta.already_on_schedule > 0) {
                    notes.push(EventImportConfig.t.import_already_on_schedule.replace('__N__', meta.already_on_schedule));
                }
                if (meta.found - meta.already_on_schedule > meta.shown) {
                    notes.push(EventImportConfig.t.import_showing_next
                        .replace('__S__', meta.shown).replace('__F__', meta.found - meta.already_on_schedule));
                }
                if (meta.text_truncated) {
                    notes.push(EventImportConfig.t.import_text_truncated);
                }
                if (meta.calendar_truncated) {
                    notes.push(EventImportConfig.t.import_calendar_truncated);
                }
                if (meta.skipped && meta.skipped.unreadable > 0) {
                    notes.push(EventImportConfig.t.import_unreadable_left_out.replace('__N__', meta.skipped.unreadable));
                }
                notes.push(meta.source === 'google'
                    ? EventImportConfig.t.import_one_time_copy_google
                    : EventImportConfig.t.import_one_time_copy);

                return notes;
            },

            canCreateAccount() {
                // Always check event fields regardless of createAccount status
                const eventFieldsValid = this.preview?.parsed?.every(event => this.isEventComplete(event)) || false;
                
                // If createAccount is checked, also validate user fields
                if (this.createAccount) {
                    // Email validation regex
                    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                    const isEmailValid = emailRegex.test(this.userEmail.trim());
                    
                    return eventFieldsValid && 
                           this.userName.trim() && 
                           this.userEmail.trim() && 
                           isEmailValid &&
                           this.userPassword &&
                           this.acceptedTerms;
                }
                
                // If createAccount is not checked, only validate event fields
                return eventFieldsValid;
            },
        },

                    created() {
                this.loadShowAllFieldsPreference()
                this.timeOptions = this.generateTimeOptions()

                // Add global drag event listeners
                document.addEventListener('dragend', this.handleGlobalDragEnd)
                document.addEventListener('dragstart', this.handleGlobalDragStart)
                
                // Add mouse move listener to track when we're actually outside the drop zone
                document.addEventListener('mousemove', this.handleMouseMove)
            },
        
        beforeUnmount() {
            // Clean up event listeners when component is destroyed
            document.removeEventListener('dragend', this.handleGlobalDragEnd)
            document.removeEventListener('dragstart', this.handleGlobalDragStart)
            document.removeEventListener('mousemove', this.handleMouseMove)
            
            // Clear any pending timeouts
            if (this.dragTimeout) {
                clearTimeout(this.dragTimeout);
                this.dragTimeout = null;
            }
        },

        updated() {
            this.$nextTick(() => {
                // Call the global function to initialize flatpickr
                initializeFlatpickr();
            });
        },

        watch: {
            showAllFields(newVal) {
                if (newVal && this.preview) {
                    this.$nextTick(() => {
                        this.initDescriptionEditors();
                    });
                }
            },
        },

        methods: {
            toggleImportMultiselect(idx, fieldKey, option, event) {
                const current = (this.preview.parsed[idx].custom_field_values[fieldKey] || '').split(', ').map(s => s.trim()).filter(s => s);
                if (event.target.checked) {
                    if (!current.includes(option)) current.push(option);
                } else {
                    const i = current.indexOf(option);
                    if (i > -1) current.splice(i, 1);
                }
                this.preview.parsed[idx].custom_field_values[fieldKey] = current.join(', ');
            },
            // Time picker dropdown methods
            generateTimeOptions() {
                var options = [];
                var use24hr = EventImportConfig.use24hr;
                for (var m = 0; m < 1440; m += 15) {
                    var h = Math.floor(m / 60);
                    var min = m % 60;
                    var label;
                    if (use24hr) {
                        label = (h < 10 ? '0' : '') + h + ':' + (min < 10 ? '0' : '') + min;
                    } else {
                        var period = h < 12 ? 'AM' : 'PM';
                        var h12 = h % 12 || 12;
                        label = h12 + ':' + (min < 10 ? '0' : '') + min + ' ' + period;
                    }
                    options.push(label);
                }
                return options;
            },

            openTimeDropdown(idx, type) {
                if (this.savedEvents[idx]) return;
                var key = idx + '-' + type;
                this.activeTimeDropdown = key;
                this.timeFilter[key] = '';
                var self = this;
                this.$nextTick(() => {
                    // Use setTimeout to ensure DOM is fully laid out after display:block
                    setTimeout(() => {
                        self.scrollToNearestTime(idx, type);
                    }, 0);
                });
            },

            closeTimeDropdown(idx, type) {
                var key = idx + '-' + type;
                // Small delay to allow mousedown to register before closing
                setTimeout(() => {
                    if (this.activeTimeDropdown === key) {
                        this.activeTimeDropdown = null;
                        this.highlightedTimeIndex[key] = -1;
                    }
                }, 150);
            },

            filterTimeOptions(idx, type) {
                var key = idx + '-' + type;
                var value = type === 'start'
                    ? this.preview.parsed[idx].event_start_time
                    : this.preview.parsed[idx].event_end_time;
                this.timeFilter[key] = value || '';
            },

            selectTime(idx, type, time) {
                if (type === 'start') {
                    this.preview.parsed[idx].event_start_time = time;
                } else {
                    this.preview.parsed[idx].event_end_time = time;
                }
                this.activeTimeDropdown = null;
                var key = idx + '-' + type;
                this.timeFilter[key] = '';
            },

            scrollToNearestTime(idx, type) {
                var key = idx + '-' + type;
                var refKey = 'time_dropdown_' + idx + '_' + type;
                var dropdownEl = this.$refs[refKey];
                // Vue 3 dynamic refs inside v-for return arrays
                if (Array.isArray(dropdownEl)) dropdownEl = dropdownEl[0];
                if (!dropdownEl) return;

                var value = type === 'start'
                    ? this.preview.parsed[idx].event_start_time
                    : this.preview.parsed[idx].event_end_time;

                // Normalize the value to match timeOptions format
                var minutes = this.parseTimeToMinutes(value);
                if (minutes !== null) {
                    var normalizedValue = this.formatMinutesToTime(minutes);
                    var exactIndex = this.timeOptions.indexOf(normalizedValue);
                    if (exactIndex !== -1) {
                        var items = dropdownEl.querySelectorAll('.time-dropdown-item-import');
                        if (items[exactIndex]) {
                            items[exactIndex].scrollIntoView({ block: 'center' });
                            this.highlightedTimeIndex[key] = exactIndex;
                        }
                        return;
                    }
                }

                // Fall back to nearest 30-min slot
                if (minutes === null) minutes = type === 'start' ? 540 : 600; // Default 9am or 10am

                var closest = Math.round(minutes / 30) * 30;
                if (closest >= 1440) closest = 0;
                var targetTime = this.formatMinutesToTime(closest);
                var targetIndex = this.timeOptions.indexOf(targetTime);

                if (targetIndex !== -1) {
                    var items = dropdownEl.querySelectorAll('.time-dropdown-item-import');
                    if (items[targetIndex]) {
                        items[targetIndex].scrollIntoView({ block: 'center' });
                        this.highlightedTimeIndex[key] = targetIndex;
                    }
                }
            },

            handleTimeKeydown(e, idx, type) {
                var key = idx + '-' + type;
                if (this.activeTimeDropdown !== key) return;

                var visibleOptions = this.getVisibleTimeOptions(key);
                var currentHighlight = this.highlightedTimeIndex[key] || 0;

                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    var nextIndex = currentHighlight + 1;
                    if (nextIndex >= visibleOptions.length) nextIndex = 0;
                    this.highlightedTimeIndex[key] = nextIndex;
                    this.scrollHighlightedIntoView(idx, type);
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    var prevIndex = currentHighlight - 1;
                    if (prevIndex < 0) prevIndex = visibleOptions.length - 1;
                    this.highlightedTimeIndex[key] = prevIndex;
                    this.scrollHighlightedIntoView(idx, type);
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    if (visibleOptions[currentHighlight]) {
                        this.selectTime(idx, type, visibleOptions[currentHighlight]);
                    }
                } else if (e.key === 'Escape' || e.key === 'Tab') {
                    this.activeTimeDropdown = null;
                }
            },

            getVisibleTimeOptions(key) {
                var filter = (this.timeFilter[key] || '').toLowerCase();
                if (!filter) return this.timeOptions;
                return this.timeOptions.filter(t => t.toLowerCase().includes(filter));
            },

            scrollHighlightedIntoView(idx, type) {
                var refKey = 'time_dropdown_' + idx + '_' + type;
                var dropdownEl = this.$refs[refKey];
                // Vue 3 dynamic refs inside v-for return arrays
                if (Array.isArray(dropdownEl)) dropdownEl = dropdownEl[0];
                if (!dropdownEl) return;

                var key = idx + '-' + type;
                var highlightIdx = this.highlightedTimeIndex[key];
                var items = dropdownEl.querySelectorAll('.time-dropdown-item-import:not([style*="display: none"])');
                if (items[highlightIdx]) {
                    items[highlightIdx].scrollIntoView({ block: 'nearest' });
                }
            },

            parseTimeToMinutes(timeStr) {
                if (!timeStr) return null;
                timeStr = timeStr.trim();
                var use24hr = EventImportConfig.use24hr;

                // Try 24hr format: HH:mm or H:mm
                var match24 = timeStr.match(/^(\d{1,2}):(\d{2})$/);
                if (match24 && use24hr) {
                    var h = parseInt(match24[1], 10);
                    var m = parseInt(match24[2], 10);
                    if (h >= 0 && h <= 23 && m >= 0 && m <= 59) return h * 60 + m;
                }

                // Try 12hr format: h:mm AM/PM or h:mmAM/PM
                var match12 = timeStr.match(/^(\d{1,2}):(\d{2})\s*(AM|PM|am|pm)$/i);
                if (match12) {
                    var h = parseInt(match12[1], 10);
                    var m = parseInt(match12[2], 10);
                    var period = match12[3].toUpperCase();
                    if (h >= 1 && h <= 12 && m >= 0 && m <= 59) {
                        if (period === 'AM' && h === 12) h = 0;
                        else if (period === 'PM' && h !== 12) h += 12;
                        return h * 60 + m;
                    }
                }

                // Try shorthand: 2pm, 11am
                var matchShort = timeStr.match(/^(\d{1,2})\s*(AM|PM|am|pm)$/i);
                if (matchShort) {
                    var h = parseInt(matchShort[1], 10);
                    var period = matchShort[2].toUpperCase();
                    if (h >= 1 && h <= 12) {
                        if (period === 'AM' && h === 12) h = 0;
                        else if (period === 'PM' && h !== 12) h += 12;
                        return h * 60;
                    }
                }

                // Try bare HH:mm in 12hr mode
                if (!use24hr && match24) {
                    var h = parseInt(match24[1], 10);
                    var m = parseInt(match24[2], 10);
                    if (h >= 0 && h <= 23 && m >= 0 && m <= 59) return h * 60 + m;
                }

                return null;
            },

            // A date and time as text, read as it is written and never through the browser's
            // clock: { date: 'Y-m-d', minutes: since midnight, or null when no time is given },
            // false for the shape of a date that is not one, null for any other shape.
            readWrittenMoment(value) {
                const parts = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{1,2}):(\d{2})(?::\d{2})?(?:\s*([ap])\.?m\b\.?)?)?/i.exec(value || '');
                if (! parts) {
                    return null;
                }

                const year = +parts[1];
                const month = +parts[2];
                const day = +parts[3];
                let hour = parts[4] === undefined ? null : +parts[4];
                const minute = parts[5] === undefined ? 0 : +parts[5];

                // "7:30 PM" is half past seven in the evening, not in the morning. (As a word of
                // its own: the "Am" of "19:30 America/New_York" is not one.) Beside an hour that
                // is already on the 24-hour clock ("19:30 PM") it says nothing and is passed over.
                if (hour !== null && parts[6] && hour >= 1 && hour <= 12) {
                    hour = (hour % 12) + (parts[6].toLowerCase() === 'p' ? 12 : 0);
                }
                // "24:00" is the midnight that ends the day.
                const nextDay = hour === 24 && minute === 0;
                if (nextDay) {
                    hour = 0;
                }
                if ((hour !== null && hour > 23) || minute > 59) {
                    return false;
                }

                // Built from its numbers, so no zone is involved. A day the month does not have
                // comes back as another day, which is how it is told.
                const at = new Date(year, month - 1, day);
                if (at.getFullYear() !== year || at.getMonth() !== month - 1 || at.getDate() !== day) {
                    return false;
                }
                if (nextDay) {
                    at.setDate(at.getDate() + 1);
                }
                const two = number => (number < 10 ? '0' : '') + number;

                return {
                    date: at.getFullYear() + '-' + two(at.getMonth() + 1) + '-' + two(at.getDate()),
                    minutes: hour === null ? null : hour * 60 + minute,
                };
            },

            formatMinutesToTime(minutes) {
                var use24hr = EventImportConfig.use24hr;
                var h = Math.floor(minutes / 60) % 24;
                var m = minutes % 60;
                if (use24hr) {
                    return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
                } else {
                    var period = h < 12 ? 'AM' : 'PM';
                    var h12 = h % 12 || 12;
                    return h12 + ':' + (m < 10 ? '0' : '') + m + ' ' + period;
                }
            },

            onStartTimeBlur(idx) {
                var event = this.preview.parsed[idx];
                var startMin = this.parseTimeToMinutes(event.event_start_time);
                if (startMin !== null) {
                    event.event_start_time = this.formatMinutesToTime(startMin);
                } else if (event.event_start_time.trim() !== '') {
                    event.event_start_time = '';
                }
            },

            onEndTimeBlur(idx) {
                var event = this.preview.parsed[idx];
                var endMin = this.parseTimeToMinutes(event.event_end_time);
                if (endMin !== null) {
                    event.event_end_time = this.formatMinutesToTime(endMin);
                } else if (event.event_end_time.trim() !== '') {
                    event.event_end_time = '';
                }
            },

            handleKeydown(event) {
                // Handle Enter key for form submission
                if (event.key === 'Enter') {
                    if (event.ctrlKey) {
                        // Ctrl+Enter: submit the form
                        event.preventDefault();
                        this.handleSubmit();
                    } else {
                        // Enter: allow default behavior (new line)
                        return;
                    }
                }
            },

            handleInputChange() {
                // Just update the model, don't auto-submit
                // The submit button will be enabled/disabled based on canSubmit computed property

                // What went wrong was about what the box held. Editing it is the next try.
                if (! this.isGuestPage) {
                    this.errorMessage = null;
                }
            },

            handleSubmit() {
                if (this.canSubmit) {
                    this.fetchPreview();
                }
            },

            playNotificationChime() {
                try {
                    const ctx = new (window.AudioContext || window.webkitAudioContext)();
                    if (ctx.state === 'suspended') ctx.resume();
                    const playTone = (freq, startTime, duration) => {
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.frequency.value = freq;
                        osc.type = 'sine';
                        gain.gain.setValueAtTime(0.3, startTime);
                        gain.gain.exponentialRampToValueAtTime(0.01, startTime + duration);
                        osc.start(startTime);
                        osc.stop(startTime + duration);
                    };
                    playTone(523.25, ctx.currentTime, 0.15);
                    playTone(659.25, ctx.currentTime + 0.15, 0.2);
                    setTimeout(() => ctx.close(), 1000);
                } catch (e) {
                    // Web Audio not supported
                }
            },

            notifyParseComplete() {
                this.playNotificationChime();
            },

            // Whether one event has what the save needs. Asked per row: one incomplete row used to
            // disable Save on every card, with nothing saying why.
            isEventComplete(event) {
                const hasName = event.event_name?.trim();
                const hasDate = event.event_date && event.event_start_time;

                // Any venue field (name, address, or city) is sufficient. A row read from a link
                // needs none: the server does not ask for one, and a feed often has no location.
                const hasVenueInfo = event.venue_name?.trim() ||
                                     event.event_address?.trim() ||
                                     event.event_city?.trim() ||
                                     (EventImportConfig.isCurator && EventImportConfig.roleCity) ||
                                     !! (this.preview && this.preview.meta);

                // Check required import fields
                if (this.requiredFields.short_description && !event.short_description?.trim()) return false;
                if (this.requiredFields.description && !event.event_details?.trim()) return false;
                if (this.requiredFields.ticket_price && !event.ticket_price) return false;
                if (this.requiredFields.coupon_code && !event.coupon_code?.trim()) return false;
                if (this.requiredFields.registration_url && !event.registration_url?.trim()) return false;
                if (this.requiredFields.category_id && !event.category_id) return false;
                if (this.requiredFields.group_id && !event.group_id) return false;

                return !! (hasName && hasVenueInfo && hasDate);
            },

            // A card's own Save: its own row for an editor, everything (and the account fields)
            // for a guest, who has one event.
            canSaveRow(idx) {
                if (this.isGuestPage) {
                    return this.canCreateAccount;
                }

                // In a list, not while any date of the row is on the wire: a "Select" on one of a
                // series' dates is, and a Save beside it would send that date as well.
                return ! this.isAddingAll && (this.listMode
                    ? this.rowState(idx) !== 'saving' && this.rowComplete(idx)
                    : this.isEventComplete(this.preview.parsed[idx]));
            },

            // The dates of a series that could not be one repeating event arrive as separate
            // rows sharing series.id. The list shows the first and treats them as one.
            rowIndexes(idx) {
                const series = this.preview.parsed[idx] && this.preview.parsed[idx].series;

                return series ? (this.seriesIndex[series.id] || [idx]) : [idx];
            },

            // The first of its series that is in the list. Not "the first date of the series":
            // when that one is already on the schedule it is not here, and the rest were left
            // with no row to show them, ticked all the same, and added unseen.
            isRowVisible(idx) {
                return this.rowIndexes(idx)[0] === idx;
            },

            // Whether this date of a listed series is somewhere other than its first date was
            // when the list arrived. Its venue is then its own, as a whole: the name of one
            // place with the address of another is no place.
            ownVenue(idx) {
                const row = this.preview.parsed[idx];
                const original = (row.series && this.seriesOriginals[row.series.id]) || {};

                return ! IMPORT_SERIES_VENUE_IDENTITY.every(key => importSameValue(row[key], original[key]));
            },

            // The same for its hours: a date that started late or ran long keeps its own start
            // and end together. Taken one by one, a date that arrived as 21:00 to 22:00 beside a
            // first date of 20:00 to 22:00 took the card's new end and kept its own start, and
            // was saved as running twenty-three hours.
            ownTime(idx) {
                const row = this.preview.parsed[idx];
                const original = (row.series && this.seriesOriginals[row.series.id]) || {};

                return ! IMPORT_SERIES_TIME_FIELDS.every(key => importSameValue(row[key], original[key]));
            },

            // The date of this row that looks like an event the schedule already has, or null.
            // A listed series is one row, so a look-alike among its dates is the row's to say:
            // it starts unticked with the note, and its card shows which event it resembles.
            // One that was dealt with (saved anyway, or taken with "Select") makes way for the
            // next, so a series with two of them is not stuck on its first.
            rowListedIndex(idx) {
                const found = this.rowIndexes(idx).find(i => this.preview.parsed[i] && this.preview.parsed[i].event_url && ! this.savedEvents[i]);

                return found === undefined ? null : found;
            },

            // Whose venue choice a date is saved with (the existing venue picked on a card, and
            // whether it is being claimed): the first date's, unless this date is elsewhere.
            venueIndex(idx) {
                const row = this.preview.parsed[idx];
                if (! row || ! row.series) {
                    return idx;
                }
                const lead = this.rowIndexes(idx)[0];

                return lead === idx || this.ownVenue(idx) ? idx : lead;
            },

            // One date of a listed series as it will be saved. The series has one card, which
            // edits its first date, so each later date is its own row with two things taken
            // from the first:
            //  - a field in which it arrived with the same value as the first date takes what
            //    the first date has now. An edit on the card reaches every date that shared
            //    the value, and none that the source itself made different: a date moved to
            //    another hour, another room or another name keeps it. Its hours and its venue
            //    are each one thing: different in any part, they are its own in every part.
            //  - a name, or a field this schedule requires, that it arrived without takes the
            //    first date's. Otherwise one empty date would make the row impossible to add,
            //    with nothing on its card to fill in. So a series is complete when its card is.
            effectiveRow(idx) {
                const row = this.preview.parsed[idx];
                const lead = row && row.series ? this.rowIndexes(idx)[0] : idx;
                if (lead === idx) {
                    return row;
                }

                const edited = this.preview.parsed[lead];
                const original = this.seriesOriginals[row.series.id] || {};
                const ownVenue = this.ownVenue(idx);
                const ownTime = this.ownTime(idx);
                const needed = ['event_name'].concat(Object.keys(IMPORT_REQUIRED_ROW_FIELDS).filter(key => this.requiredFields[key]).map(key => IMPORT_REQUIRED_ROW_FIELDS[key]));
                const merged = Object.assign({}, row);
                Object.keys(edited).forEach(key => {
                    if (IMPORT_SERIES_OWN_FIELDS.includes(key)
                        || (ownVenue && IMPORT_SERIES_VENUE_FIELDS.includes(key))
                        || (ownTime && IMPORT_SERIES_TIME_FIELDS.includes(key))) {
                        return;
                    }
                    if (importSameValue(row[key], original[key]) || (needed.includes(key) && importIsBlank(row[key]))) {
                        merged[key] = edited[key];
                    }
                });

                return merged;
            },

            rowComplete(idx) {
                return !! this.completeRows[idx];
            },

            // Ticked, and still able to be added: a row emptied of its name after it was ticked
            // is neither counted nor sent. A listed series goes whole or not at all: with one
            // date that could not be added its box was ticked, disabled, and the other dates
            // were sent all the same.
            isQueued(idx) {
                return !! this.selectedRows[idx] && ! this.savedEvents[idx] && this.rowComplete(idx);
            },

            rowSelected(idx) {
                return this.rowIndexes(idx).some(i => this.isQueued(i));
            },

            rowState(idx) {
                const indexes = this.rowIndexes(idx);
                if (indexes.some(i => this.savingEvents[i])) return 'saving';
                if (indexes.every(i => this.savedEvents[i])) return 'saved';
                if (indexes.some(i => this.saveErrors[i])) return 'error';

                return 'idle';
            },

            toggleRow(idx) {
                const on = ! this.rowSelected(idx) && this.rowComplete(idx);
                this.rowIndexes(idx).forEach(i => {
                    this.selectedRows[i] = on && ! this.savedEvents[i];
                });
            },

            toggleAll() {
                const on = ! this.allSelected;
                this.preview.parsed.forEach((event, i) => {
                    this.selectedRows[i] = on && ! this.savedEvents[i] && this.rowComplete(i);
                });
            },

            // A card's Save. In a list it goes through the same queue as "Add", under the same
            // lock: for a series that is every date still to add, one request after another,
            // and until the last one is back nothing else on the page can send a row. Left to
            // itself it let "Add" be pressed half way, which sent a date a second time.
            async saveRow(idx) {
                if (! this.listMode) {
                    return this.handleSave(idx);
                }

                await this.runQueue(this.rowIndexes(idx).filter(i => ! this.savedEvents[i]), false);
            },

            // What is ticked when a preview arrives: everything that could be added as it stands
            // and does not look like something the schedule already has.
            resetSelection() {
                // First, because whether a series' row is complete is read through them.
                this.seriesOriginals = {};
                this.preview.parsed.forEach((event, i) => {
                    if (event.series && this.rowIndexes(i)[0] === i) {
                        this.seriesOriginals[event.series.id] = JSON.parse(JSON.stringify(event));
                    }
                });
                this.selectedRows = this.preview.parsed.map((event, i) => this.rowComplete(i) && this.rowListedIndex(i) === null && ! event.privacy);
                this.expandedRow = null;
                this.addSummary = null;
                this.stoppedByLimit = false;
                this.allDone = false;
            },

            parseLocalDate(value) {
                const parts = /^(\d{4})-(\d{2})-(\d{2})/.exec(value || '');

                return parts ? new Date(parseInt(parts[1]), parseInt(parts[2]) - 1, parseInt(parts[3])) : null;
            },

            // The row's date chip. A repeating event shows when it next happens, not the first
            // date it ever had.
            rowDate(idx) {
                const event = this.preview.parsed[idx];
                const date = this.parseLocalDate(event.recurrence && event.sort_at ? event.sort_at : event.event_date);
                if (! date) {
                    return { month: '', day: '?' };
                }
                const locale = document.documentElement.lang || undefined;

                return { month: date.toLocaleDateString(locale, { month: 'short' }), day: String(date.getDate()) };
            },

            shortDate(value) {
                const date = this.parseLocalDate(value);

                return date ? date.toLocaleDateString(document.documentElement.lang || undefined, { day: 'numeric', month: 'short' }) : '';
            },

            repeatLabel(recurrence) {
                const locale = document.documentElement.lang || undefined;
                // 1 January 2023 was a Sunday, which is day 0.
                const days = (recurrence.days || []).map(day => new Date(2023, 0, 1 + day).toLocaleDateString(locale, { weekday: 'short' })).join(', ');
                let label = '';
                if (recurrence.frequency === 'daily') {
                    label = EventImportConfig.t.import_repeats_daily;
                } else if (recurrence.frequency === 'weekly') {
                    label = EventImportConfig.t.import_repeats_weekly.replace('__D__', days);
                } else if (recurrence.frequency === 'every_n_weeks') {
                    label = EventImportConfig.t.import_repeats_every_n_weeks.replace('__N__', recurrence.interval).replace('__D__', days);
                } else if (recurrence.frequency === 'yearly') {
                    label = EventImportConfig.t.import_repeats_yearly;
                } else {
                    label = EventImportConfig.t.import_repeats_monthly;
                }
                if (recurrence.until) {
                    label += ' ' + EventImportConfig.t.import_repeats_until.replace('__U__', this.shortDate(recurrence.until));
                }

                return label;
            },

            // The line under the name: when, where, and how it repeats.
            rowMeta(idx) {
                const event = this.preview.parsed[idx];
                const parts = [];

                parts.push(event.is_all_day ? EventImportConfig.t.import_all_day : (event.event_start_time || ''));
                if (event.recurrence) {
                    parts.push(this.repeatLabel(event.recurrence));
                } else if (event.series) {
                    const dates = this.rowIndexes(idx);
                    const last = this.preview.parsed[dates[dates.length - 1]];
                    parts.push(EventImportConfig.t.import_series_dates
                        .replace('__N__', dates.length).replace('__D__', this.shortDate(last.event_date)));
                }
                const venue = (this.eventVenueTypes[idx] === 'use_existing' && this.eventSelectedVenues[idx])
                    ? this.eventSelectedVenues[idx].name
                    : event.venue_name;
                if (venue) {
                    parts.push(venue);
                }
                if (event.local_time_zone) {
                    parts.push(EventImportConfig.t.import_local_time.replace('__Z__', String(event.local_time_zone).replace(/_/g, ' ')));
                }

                // Each part keeps its own direction (FSI ... PDI) and the parts keep the page's order.
                return parts.filter(Boolean).map(part => '\u2068' + part + '\u2069').join(' \u00B7 ');
            },

            // Why a row is not ticked or did not save, said on the row.
            rowProblem(idx) {
                const indexes = this.rowIndexes(idx);
                const failed = indexes.find(i => this.saveErrors[i]);
                if (failed !== undefined) {
                    return this.saveErrors[failed];
                }
                if (this.rowState(idx) === 'saved') {
                    return '';
                }
                if (! this.rowComplete(idx)) {
                    return EventImportConfig.t.import_row_incomplete;
                }
                if (this.rowListedIndex(idx) !== null) {
                    return EventImportConfig.t.import_already_listed;
                }
                if (this.preview.parsed[idx].privacy === 'meeting_details') {
                    return EventImportConfig.t.import_row_meeting_details;
                }
                if (this.preview.parsed[idx].privacy === 'email_thread') {
                    return EventImportConfig.t.import_row_email_thread;
                }

                return '';
            },

            // Open one row's full card in place, and close whichever was open. The card's date
            // pickers and editor exist only while it is open.
            expandRow(idx) {
                // Not while the list is being added: a Save or a Remove from an open card would
                // send a row twice, or move every row after it under the queue. Nor in the
                // moment between "all added" and leaving for the schedule.
                if (this.isAddingAll || this.allDone) {
                    return;
                }
                this.destroyDescriptionEditors();
                this.expandedRow = this.expandedRow === idx ? null : idx;

                if (this.expandedRow === null) {
                    return;
                }

                this.$nextTick(() => {
                    initializeFlatpickr();
                    this.initDescriptionEditors();
                    const venue = this.eventSelectedVenues[idx];
                    const select = document.getElementById('selected_venue_' + idx);
                    if (venue && select) {
                        select.value = venue.id;
                    }
                    // Looked up now, for the one event on screen, instead of for every row at once.
                    const performer = this.preview.parsed[idx].performers && this.preview.parsed[idx].performers[0];
                    if (performer && ! performer.talent_id && performer.videos === null && ! performer.searching) {
                        this.searchVideos(idx, 0);
                    }
                });
            },

            // Add every ticked row, one after another, saying how far along it is.
            async addSelected() {
                await this.runQueue(this.preview.parsed.map((event, i) => i).filter(i => this.isQueued(i)), true);
            },

            // Every save from a list: one at a time, under one lock. `fromList` is "Add N
            // events": the open card closes and the page moves on when all of it went in. A
            // card's own Save keeps its card open and stays, unless it was the last row.
            async runQueue(queue, fromList) {
                if (this.isAddingAll || this.allDone || ! queue.length) {
                    return;
                }

                if (fromList) {
                    this.destroyDescriptionEditors();
                    this.expandedRow = null;
                }
                this.errorMessage = null;
                this.isAddingAll = true;
                this.addSummary = null;
                this.stoppedByLimit = false;
                this.addProgress = { done: 0, total: queue.length, card: ! fromList };
                window.onbeforeunload = () => true;

                let added = 0;
                let failed = 0;
                for (const idx of queue) {
                    // Already in, or on the wire by another road (a "Select" not yet answered).
                    if (this.savedEvents[idx] || this.savingEvents[idx]) {
                        this.addProgress.done++;

                        continue;
                    }
                    let result = await this.handleSave(idx, true);
                    // The request limit is sized so a full import stays under it. If it is met
                    // anyway, wait it out once rather than fail every row after it.
                    if (! result.ok && result.status === 429) {
                        await new Promise(resolve => setTimeout(resolve, Math.min(result.retryAfter || 60, 65) * 1000));
                        result = await this.handleSave(idx, true);
                    }
                    if (result.ok) {
                        added++;
                        this.selectedRows[idx] = false;
                    } else {
                        failed++;
                        if (result.limit) {
                            // Today's allowance is used up: every row after this would fail the same way.
                            this.stoppedByLimit = true;
                            break;
                        }
                    }
                    this.addProgress.done++;
                    await new Promise(resolve => setTimeout(resolve, 150));
                }

                window.onbeforeunload = null;
                this.isAddingAll = false;

                if (failed === 0 && ! this.stoppedByLimit && (fromList || this.everythingAdded)) {
                    this.finishList();

                    return;
                }

                if (fromList || failed || this.stoppedByLimit) {
                    this.addSummary = { added, failed };
                } else {
                    // A card's Save that went in says so the way it always has, and leaves the
                    // foot of the list to what is still ticked.
                    Toastify({
                        text: added === 1
                            ? EventImportConfig.t.event_created
                            : EventImportConfig.t.import_added_all.replace('__N__', added),
                        duration: 3000,
                        position: 'center',
                        stopOnFocus: true,
                        style: {
                            background: 'var(--toast-done)',
                        }
                    }).showToast();
                }
            },

            // Everything asked for is on the schedule: show that for a beat, then go and see it.
            // Also where a list ends up when its last row was saved from its card, or its last
            // unsaved row was removed: there used to be "0 of 0 selected" beside a dead button.
            finishList() {
                if (this.allDone) {
                    return;
                }
                this.allDone = true;
                this.stoppedByLimit = false;
                this.addSummary = { added: this.addedCount, failed: 0 };
                setTimeout(() => {
                    window.location.href = EventImportConfig.importDoneUrl;
                }, 900);
            },

            // Google Calendar in place of the box.
            openGoogle() {
                this.errorMessage = null;
                this.source = 'google';
                if (this.google.connected && ! this.google.loaded && ! this.google.loading) {
                    this.loadGoogleCalendars();
                }
            },

            closeGoogle() {
                this.errorMessage = null;
                this.source = 'box';
            },

            async loadGoogleCalendars() {
                this.google.loading = true;
                this.google.error = null;

                try {
                    const response = await fetch(EventImportConfig.googleCalendarsUrl, {
                        headers: { 'Accept': 'application/json' },
                    });
                    let data = null;
                    try {
                        data = await response.json();
                    } catch (e) {
                        data = null;
                    }

                    if (! data || (! response.ok && ! data.error)) {
                        throw new Error(EventImportConfig.t.google_import_load_failed);
                    }
                    // A connection that is gone or expired puts the button back, with why.
                    this.google.connected = data.connected !== false;
                    if (data.error) {
                        this.google.error = data.error;

                        return;
                    }
                    if (! this.google.connected) {
                        return;
                    }

                    this.google.account = data.account || null;
                    this.google.calendars = Array.isArray(data.calendars) ? data.calendars : [];
                    this.google.canSwitch = !! data.can_switch_account;
                    // Nothing is chosen for the person: which calendar goes public is theirs to say.
                    this.google.selected = this.google.calendars.length === 1 ? this.google.calendars[0].id : null;
                    this.google.loaded = true;
                } catch (error) {
                    this.google.error = error.message || EventImportConfig.t.google_import_load_failed;
                } finally {
                    this.google.loading = false;
                }
            },

            showGoogleEvents() {
                const calendar = this.google.calendars.find(item => item.id === this.google.selected);
                if (calendar) {
                    this.google.error = null;
                    this.fetchPreview(false, calendar);
                }
            },

            cancelReading() {
                // The answer, when it comes, is for a request nobody is waiting on any more.
                this.currentRequestId = null;
                this.isLoading = false;
                this.stopSlowTimer();
            },

            stopSlowTimer() {
                clearTimeout(this.slowTimer);
                this.slowTimer = null;
                this.isSlow = false;
            },

            // calendar: one of the person's Google calendars, read in place of what is in the box.
            async fetchPreview(wholePage = false, calendar = null) {
                if (! calendar && !this.eventDetails.trim() && !this.detailsImage) {
                    this.preview = null;
                    return;
                }

                const readingLink = ! calendar && this.isLink;
                this.readingHost = calendar ? calendar.name : (readingLink ? this.linkHost : '');
                this.stopSlowTimer();
                this.slowTimer = setTimeout(() => { this.isSlow = true; }, 5000);

                this.isLoading = true;
                this.preview = null;
                this.errorMessage = null;
                this.savedEvents = [];
                this.savedEventData = [];
                this.saveErrors = [];
                
                // Create a unique request ID to track the latest request
                const requestId = Date.now();
                this.currentRequestId = requestId;
                
                // Don't clear preview immediately - we'll only update it if this is still the latest request
                // when the response comes back
                
                try {
                    const formData = new FormData();
                    if (EventImportConfig.isGuestPage) {
                    /* The guest form sends text and nothing else: no link field exists for it to send. */
                    formData.append('event_details', this.eventDetails);
                    formData.append('website', this.honeypot);
                    } else {
                    if (calendar) {
                        formData.append('calendar_id', calendar.id);
                    } else if (readingLink) {
                        formData.append('source_url', this.linkUrl);
                        if (wholePage) {
                            formData.append('source_mode', 'page');
                        }
                    } else {
                        formData.append('event_details', this.eventDetails);
                    }
                    }
                    if (this.detailsImage && ! calendar) {
                        formData.append('details_image', this.detailsImage);
                    }

                    const endpoint = calendar
                        ? EventImportConfig.googleEventsUrl
                        : EventImportConfig.parseUrl;
                    const response = await fetch(endpoint, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        },
                        body: formData
                    });

                    // If this is no longer the latest request, ignore the response
                    if (this.currentRequestId !== requestId) {
                        return;
                    }

                    // The server's own message first: it is written for the person and already in
                    // their language. Only an answer that carries none gets a general one.
                    let data = null;
                    try {
                        data = await response.json();
                    } catch (e) {
                        data = null;
                    }

                    if (!response.ok) {
                        // The Google connection stopped working between listing the calendars
                        // and reading one: the button comes back, with why, where it was.
                        if (calendar && data && data.reason === 'reconnect') {
                            this.google.connected = false;
                            this.google.loaded = false;
                            this.google.error = data.error;

                            return;
                        }
                        if (data && data.errors) {
                            throw new Error(Object.values(data.errors).flat().join('\n'));
                        }
                        if (data && data.error) {
                            throw new Error(data.error);
                        }
                        if (response.status === 429) {
                            throw new Error(EventImportConfig.t.ai_rate_limit);
                        }
                        if (response.status === 401 || response.status === 403 || response.status === 419) {
                            throw new Error(EventImportConfig.t.not_authorized);
                        }
                        throw new Error(EventImportConfig.t.error_occurred);
                    }

                    if (data === null) {
                        throw new Error(EventImportConfig.t.error_occurred);
                    }

                    // Ensure preview.parsed is always an array            
                    // TODO: remove this, it shouldn't be needed
                    if (data && data.parsed && !Array.isArray(data.parsed)) {
                        data.parsed = [data.parsed];
                    } else if (data && Array.isArray(data)) {
                        data = { parsed: data };
                    }

                    // For guest users, only show the first event if multiple are parsed
                    if (EventImportConfig.isGuest && data.parsed && data.parsed.length > 1) {
                        data.parsed = [data.parsed[0]];
                    }

                    // The card that was open belongs to the preview being replaced. Its editor was
                    // kept ("Read the whole page" over one event), and since an index that has an
                    // editor is not given another, the new event was saved with the old text.
                    this.destroyDescriptionEditors();

                    // Now that we have valid data and this is still the latest request, update the preview
                    this.preview = data;
                    
                    // Initialize arrays to track saved events and errors
                    if (Array.isArray(this.preview.parsed)) {
                        this.savedEvents = new Array(this.preview.parsed.length).fill(false);
                        this.savedEventData = new Array(this.preview.parsed.length).fill(null);
                        this.saveErrors = new Array(this.preview.parsed.length).fill(false);
                        this.savingEvents = new Array(this.preview.parsed.length).fill(false);

                        // Initialize venue selection arrays
                        this.eventVenueTypes = [];
                        this.eventSelectedVenues = [];
                        this.eventClaimVenue = [];

                        // Split event_date_time into separate date, start time, end time fields
                        this.preview.parsed.forEach((event) => {
                            // Read as written. Going through a Date put the browser's own clock
                            // changes into it: midnight on a day the browser's zone skips midnight
                            // came out as 1 AM, whatever zone the schedule is in.
                            var moment = this.readWrittenMoment(event.event_date_time);
                            if (moment) {
                                event.event_date = moment.date;
                                if (moment.minutes === null) {
                                    // A day with no time. Handed to the browser it is midnight UTC,
                                    // which west of there is the evening before: the wrong day, at
                                    // an hour nobody gave. The day is kept and the time is asked for.
                                    event.event_start_time = '';
                                    event.event_end_time = '';
                                } else {
                                    event.event_start_time = this.formatMinutesToTime(moment.minutes);
                                    event.event_end_time = event.event_duration
                                        ? this.formatMinutesToTime((moment.minutes + Math.round(event.event_duration * 60)) % 1440)
                                        : '';
                                }
                                delete event.event_date_time;
                            } else if (moment === false) {
                                // The shape of a date and not one. Blank, to be filled in: the
                                // browser makes 2 March of "30 February".
                                event.event_date = '';
                                event.event_start_time = '';
                                event.event_end_time = '';
                                delete event.event_date_time;
                            } else if (event.event_date_time) {
                                try {
                                    var dt = new Date(event.event_date_time.replace(' ', 'T'));
                                    if (!isNaN(dt.getTime())) {
                                        var y = dt.getFullYear();
                                        var mo = ('0' + (dt.getMonth() + 1)).slice(-2);
                                        var d = ('0' + dt.getDate()).slice(-2);
                                        event.event_date = y + '-' + mo + '-' + d;
                                        var h = dt.getHours();
                                        var m = dt.getMinutes();
                                        event.event_start_time = this.formatMinutesToTime(h * 60 + m);
                                        if (event.event_duration) {
                                            var endMin = h * 60 + m + Math.round(event.event_duration * 60);
                                            event.event_end_time = this.formatMinutesToTime(endMin % 1440);
                                        } else {
                                            event.event_end_time = '';
                                        }
                                    } else {
                                        event.event_date = '';
                                        event.event_start_time = '';
                                        event.event_end_time = '';
                                    }
                                } catch(e) {
                                    event.event_date = '';
                                    event.event_start_time = '';
                                    event.event_end_time = '';
                                }
                                delete event.event_date_time;
                            } else {
                                if (!event.event_date) event.event_date = '';
                                if (!event.event_start_time) event.event_start_time = '';
                                if (!event.event_end_time) event.event_end_time = '';
                            }
                        });

                        this.preview.parsed.forEach((event, idx) => {
                            let matchedUserVenue = null;
                            if (event.venue_id) {
                                // Check if venue is already in the list (connected or previously added)
                                matchedUserVenue = this.venues.find(v => v.id === event.venue_id);
                            }

                            // If venue matched but not in user's venues list, add it
                            if (event.venue_id && !matchedUserVenue && event.matched_venue_name) {
                                const matchedVenue = {
                                    id: event.venue_id,
                                    name: event.matched_venue_name,
                                    subdomain: event.venue_subdomain,
                                    is_claimable: !!event.venue_is_claimable,
                                    _matched: true  // Flag to identify matched venues
                                };
                                this.venues.push(matchedVenue);
                                matchedUserVenue = matchedVenue;
                            }

                            if (matchedUserVenue) {
                                this.eventVenueTypes[idx] = 'use_existing';
                                this.eventSelectedVenues[idx] = matchedUserVenue;
                            } else if (this.venues.length > 0) {
                                // Has connected venues but no match - default to use_existing
                                this.eventVenueTypes[idx] = 'use_existing';
                                this.eventSelectedVenues[idx] = null;
                            } else if (event.venue_id) {
                                // Guest user with venue match (displayed as text, not dropdown)
                                this.eventVenueTypes[idx] = 'use_existing';
                                this.eventSelectedVenues[idx] = null;
                            } else {
                                this.eventVenueTypes[idx] = 'create_new';
                                this.eventSelectedVenues[idx] = null;
                            }
                            this.eventClaimVenue[idx] = false;
                        });

                    // Initialize video properties for performers and automatically search for videos
                    this.preview.parsed.forEach((event, eventIdx) => {
                        // Initialize custom_field_values object if not present
                        if (!event.custom_field_values) {
                            event.custom_field_values = {};
                        }
                        // Ensure all custom fields have at least empty values for Vue reactivity.
                        // Same subset the form renders, so seeded keys and inputs agree.
                        const roleCustomFields = EventImportConfig.seedCustomFields;
                        Object.keys(roleCustomFields).forEach(fieldKey => {
                            if (event.custom_field_values[fieldKey] === undefined) {
                                event.custom_field_values[fieldKey] = '';
                                return;
                            }

                            // AI parsing can guess a value that is not one of the allowed options.
                            // Vue renders such a select blank while keeping the value, so leaving it
                            // would fail server validation on a field the guest sees as empty.
                            const fieldType = roleCustomFields[fieldKey].type || '';
                            if (fieldType !== 'dropdown' && fieldType !== 'multiselect') {
                                return;
                            }

                            const allowed = (roleCustomFields[fieldKey].options || '')
                                .split(',').map(s => s.trim()).filter(s => s);
                            const current = event.custom_field_values[fieldKey];

                            if (fieldType === 'dropdown') {
                                if (current && allowed.indexOf(String(current)) === -1) {
                                    event.custom_field_values[fieldKey] = '';
                                }
                            } else {
                                const kept = String(current || '').split(',')
                                    .map(s => s.trim())
                                    .filter(s => s && allowed.indexOf(s) !== -1);
                                event.custom_field_values[fieldKey] = kept.join(', ');
                            }
                        });

                        // Initialize configurable import field defaults
                        if (!event.ticket_currency_code) {
                            event.ticket_currency_code = EventImportConfig.defaultCurrency;
                        }
                        if (!event.coupon_discount_type) {
                            event.coupon_discount_type = EventImportConfig.defaultCouponDiscountType;
                        }
                        if (!event.group_id) {
                            event.group_id = '';
                        }

                        if (event.performers && Array.isArray(event.performers)) {
                            event.performers.forEach((performer, performerIdx) => {
                                // Initialize video-related properties using Object.assign for reactivity
                                Object.assign(performer, {
                                    videos: null,
                                    selectedVideos: [], // Will contain at most one video
                                    searching: false,
                                    error: null
                                });

                                // Only search for videos for the first performer when there are multiple performers.
                                // In a list it waits until the row is opened: a hundred lookups for
                                // rows nobody may look at is a hundred lookups too many.
                                if (performerIdx === 0 && ! performer.talent_id && ! this.listMode) {
                                    this.$nextTick(() => {
                                        this.searchVideos(eventIdx, performerIdx);
                                    });
                                }
                            });
                        }
                    });
                    }

                    if (Array.isArray(this.preview.parsed)) {
                        this.resetSelection();
                    }

                    // Initialize datepickers after preview is loaded
                    this.$nextTick(() => {
                        if (this.showsReadSummary) {
                            // Say what arrived to whoever cannot see it arrive.
                            const heading = document.getElementById('import-list-heading');
                            if (heading) {
                                heading.focus();
                            }
                        }
                        initializeFlatpickr();
                        // Initialize EasyMDE editors for description fields
                        this.initDescriptionEditors();
                        // Re-apply venue selections to searchable-select dropdowns
                        this.eventSelectedVenues.forEach((venue, idx) => {
                            if (venue) {
                                const select = document.getElementById('selected_venue_' + idx);
                                if (select) {
                                    select.value = venue.id;
                                }
                            }
                        });
                    });

                    this.notifyParseComplete();
                } catch (error) {
                    // Only show error if this is still the latest request
                    if (this.currentRequestId === requestId) {
                        console.error('Error fetching preview:', error)
                        this.errorMessage = error.message || EventImportConfig.t.error_occurred;
                    }
                } finally {
                    // Only update loading state if this is still the latest request
                    if (this.currentRequestId === requestId) {
                        this.isLoading = false;
                        this.stopSlowTimer();
                    }
                }
            },
            
            handlePaste(event) {
                // A pasted picture (a screenshot, usually) is a flyer.
                const files = (event.clipboardData && event.clipboardData.files) ? Array.from(event.clipboardData.files) : [];
                const image = files.find(file => file.type.startsWith('image/'));
                if (image && ! this.linksOnly) {
                    event.preventDefault();
                    this.uploadDetailsImage(image);
                }
                // Text is left to the browser, which puts it where the cursor is. This used to
                // replace the whole box with the clipboard, and blank it when a picture was pasted.
            },

            shouldShowVenueFields(idx) {
                // Hide fields if "use_existing" is selected (for auth users with venues or guest with matched venue)
                if (this.eventVenueTypes[idx] === 'use_existing') {
                    return false;
                }
                // Show fields if "create_new" selected or no venue selection available
                return true;
            },

            canClaimVenue(idx) {
                // Brand-new venue: unchanged, the user typed it in themselves.
                if (this.eventVenueTypes[idx] !== 'use_existing') {
                    return true;
                }
                // Claiming a venue that already exists is admin-portal only: the public request
                // page can create and sign in an account mid-submission, so a seconds-old
                // account must not be able to take over an ownerless venue. saveEvent()
                // enforces this server-side too.
                if (EventImportConfig.isGuest) {
                    return false;
                }
                // Only venues nobody owns yet.
                const venue = this.eventSelectedVenues[idx];
                return !!venue && !!venue.is_claimable;
            },

            onVenueTypeChange(idx) {
                if (this.eventVenueTypes[idx] === 'create_new') {
                    this.eventSelectedVenues[idx] = null;
                }
                // The tick belongs to whichever venue was showing when it was made.
                this.eventClaimVenue[idx] = false;
            },

            onVenueSelect(idx, venue) {
                this.eventSelectedVenues[idx] = venue;
                this.eventClaimVenue[idx] = false;
                if (venue) {
                    this.preview.parsed[idx].venue_id = venue.id;
                    this.preview.parsed[idx].venue_name = venue.name;
                    this.preview.parsed[idx].event_address = venue.address1;
                    this.preview.parsed[idx].event_city = venue.city;
                }
            },

            clearSelectedVenue(idx) {
                this.eventSelectedVenues[idx] = null;
                this.eventVenueTypes[idx] = 'create_new';
                this.eventClaimVenue[idx] = false;
                this.preview.parsed[idx].venue_id = null;
            },

            handleEdit(idx) {
                // For guest users, don't allow editing events
                if (EventImportConfig.isGuest) {
                    return;
                }
                
                if (this.savedEvents[idx] && this.savedEventData[idx]) {
                    window.open(this.savedEventData[idx].edit_url, '_blank');
                }
            },

            handleView(idx) {
                // No address: a request still waiting for approval has none to go to.
                if (this.savedEvents[idx] && this.savedEventData[idx] && this.savedEventData[idx].view_url) {
                    if (EventImportConfig.isGuest) {
                        // For guest users, redirect to the view URL
                        window.location.href = this.savedEventData[idx].view_url;
                    } else {
                        // For authenticated users, open in new tab
                        window.open(this.savedEventData[idx].view_url, '_blank');
                    }
                }
            },

            // quiet: called for each row of a bulk add, which reports once at the end instead of
            // raising a toast and a page-level error per row. Answers with what happened.
            async handleSave(idx, quiet = false) {
                const result = { ok: false, status: 0, limit: false, retryAfter: 0 };
                // A card's Save while the list is being added would send its row a second time.
                if (! quiet && this.isAddingAll) {
                    return result;
                }
                if (! quiet) {
                    this.errorMessage = null;
                }
                // Reset error state for this event
                this.saveErrors[idx] = false;
                // Set saving state for this event
                this.savingEvents[idx] = true;
                
                try {
                    // Get data from the Vue model
                    if (!this.preview?.parsed?.[idx]) {
                        throw new Error('Event data not found');
                    }
                    
                    // A date of a listed series is saved as effectiveRow() has it, with the
                    // venue chosen on the series' card unless the date is somewhere else.
                    const parsed = this.effectiveRow(idx);
                    const venueIdx = this.venueIndex(idx);
                    
                    // Build starts_at from split date/time fields
                    var eventDate = parsed.event_date;
                    var startMinutes = this.parseTimeToMinutes(parsed.event_start_time);
                    if (!eventDate || startMinutes === null) {
                        throw new Error('Date and start time are required');
                    }
                    var sh = Math.floor(startMinutes / 60);
                    var sm = startMinutes % 60;
                    var dateValue = eventDate + ' ' + (sh < 10 ? '0' : '') + sh + ':' + (sm < 10 ? '0' : '') + sm + ':00';

                    // Compute duration from start/end times
                    var endMinutes = this.parseTimeToMinutes(parsed.event_end_time);
                    var computedDuration = parsed.event_duration || '';
                    if (endMinutes !== null && startMinutes !== null) {
                        var diff = endMinutes - startMinutes;
                        if (diff < 0) diff += 1440;
                        computedDuration = (diff / 60);
                        // The two clock times say how far into its last day the event ends, not
                        // how many days it runs. A three-day festival kept only its final hours.
                        var wholeDays = Math.floor((parseFloat(parsed.event_duration) || 0) / 24);
                        if (wholeDays > 0) {
                            computedDuration = Math.round((wholeDays * 24 + (diff / 60)) * 1000) / 1000;
                        }
                    }
                    
                    // Prepare members data
                    const members = {};
                    
                    if (parsed.performers && parsed.performers.length > 0) {
                        parsed.performers.forEach((performer, index) => {
                            const memberData = {
                                name: performer.name,
                                name_en: performer.name_en || '',
                                email: performer.email || '',
                                website: performer.website || '',
                                language_code: EventImportConfig.languageCode,
                            };
                            
                            // Add selected videos if any
                            if (performer.selectedVideos && performer.selectedVideos.length > 0) {
                                memberData.youtube_url = performer.selectedVideos[0].url; // Only send one video URL
                            }
                            
                            // Use talent_id if available, otherwise use new_talent_${index}
                            const memberId = performer.talent_id || `new_talent_${index}`;
                            members[memberId] = memberData;
                        });
                    } else if (parsed.talent_id) {
                        members[parsed.talent_id] = {
                            name: parsed.performer_name,
                            name_en: parsed.performer_name_en || '',
                            email: parsed.performer_email || '',
                            youtube_url: parsed.performer_youtube_url || '',
                            language_code: EventImportConfig.languageCode,
                        };
                    }
                    
                    // Determine venue_id based on selection
                    let venueId = null;
                    let venueName = parsed.venue_name;
                    let venueAddress = parsed.event_address || EventImportConfig.curatorCity;
                    let venueCity = parsed.event_city;

                    if (this.eventVenueTypes[venueIdx] === 'use_existing' && this.eventSelectedVenues[venueIdx]) {
                        // Use selected existing venue
                        venueId = this.eventSelectedVenues[venueIdx].id;
                        venueName = this.eventSelectedVenues[venueIdx].name;
                        venueAddress = this.eventSelectedVenues[venueIdx].address1;
                        venueCity = this.eventSelectedVenues[venueIdx].city;
                    }

                    // Get event name from VueJS model
                    const eventName = parsed.event_name;

                    // Send request to server
                    const response = await fetch(EventImportConfig.importUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        },
                        body: JSON.stringify({
                            venue_name: venueName,
                            venue_name_en: parsed.venue_name_en,
                            venue_address1: venueAddress,
                            venue_address1_en: parsed.venue_address1_en,
                            venue_city: venueCity,
                            venue_city_en: parsed.event_city_en,
                            venue_state: parsed.event_state,
                            venue_state_en: parsed.event_state_en,
                            venue_postal_code: parsed.event_postal_code,
                            venue_country_code: parsed.event_country_code || EventImportConfig.countryCode,
                            venue_id: venueId,
                            venue_language_code: EventImportConfig.languageCode,
                            claim_venue_ownership: this.canClaimVenue(venueIdx) && !!this.eventClaimVenue[venueIdx],
                            members: members,
                            name: eventName,
                            name_en: parsed.event_name_en,
                            short_name: parsed.event_short_name,
                            short_name_en: parsed.event_short_name_en,
                            short_description: parsed.short_description,
                            short_description_en: parsed.short_description_en,
                            starts_at: dateValue,
                            duration: computedDuration,
                            description: this.descriptionEditors[idx] ? this.descriptionEditors[idx].value() : parsed.event_details,
                            social_image: parsed.social_image,
                            registration_url: parsed.registration_url,
                            ticket_price: parsed.ticket_price,
                            ticket_price_max: parsed.ticket_price_max,
                            // "Starting price": dropped by the server beside a top or a free price.
                            ticket_price_from: parsed.ticket_price_from ? 1 : 0,
                            // The ticket status the source gave (sold out, not on sale yet); kept only
                            // for an event sold elsewhere (ElsewhereSaleState::settle()).
                            external_sale_state: parsed.external_sale_state || '',
                            coupon_code: parsed.coupon_code,
                            coupon_discount: parsed.coupon_discount,
                            coupon_discount_type: parsed.coupon_discount_type,
                            ticket_currency_code: parsed.ticket_currency_code,
                            current_role_group_id: parsed.group_id || null,
                            custom_field_values: parsed.custom_field_values || {},
                            category_id: parsed.category_id,
                            ...(! EventImportConfig.isGuestPage ? {
                            // A repeating entry from a feed or a calendar, as the fields the event
                            // form itself posts for a repeating event (RecurrenceMapper).
                            ...(parsed.recurrence && parsed.recurrence.fields ? parsed.recurrence.fields : {}),
                            // Which import this preview came from. The server reads it to label
                            // the event, and treats anything it cannot verify as a pasted row.
                            import_token: (this.preview.meta && this.preview.meta.import_token) || null,
                            } : {}),
                            ...(EventImportConfig.isGuest ? {
                                website: this.honeypot,
                            } : {}),
                            ...(EventImportConfig.curatorListing ? {
                                curators: [EventImportConfig.curatorId],
                            } : {}),
                            // Optional create-account checkbox for guests (curators that do
                            // not require an account). account_* keys keep these distinct
                            // from the event's own name/email.
                            ...(EventImportConfig.isGuest && this.createAccount ? {
                                create_account: true,
                                account_name: this.userName,
                                account_email: this.userEmail,
                                account_password: this.userPassword,
                                terms: this.acceptedTerms
                            } : {})
                        })
                    });

                    // A guest's account is made and signed in by this request, and Laravel 12 gives
                    // the session a new CSRF token then: the page's next request must send it, or it
                    // answers 419 (SendRotatedCsrfToken).
                    const rotatedCsrf = response.headers.get('X-Rotated-Csrf-Token');
                    if (rotatedCsrf) {
                        document.querySelector('meta[name="csrf-token"]').setAttribute('content', rotatedCsrf);
                    }

                    // Handle response
                    if (!response.ok) {
                        const errorData = await response.json().catch(() => ({}));
                        // The daily creation cap and a refused request answer with {error}.
                        let msg = errorData.message || errorData.error || EventImportConfig.t.error;
                        if (errorData.errors) {
                            const first = Object.values(errorData.errors)[0];
                            if (Array.isArray(first) && first[0]) msg = first[0];
                        }
                        if (response.status === 429) {
                            msg = EventImportConfig.t.too_many_attempts;
                        }
                        result.status = response.status;
                        result.retryAfter = parseInt(response.headers.get('Retry-After')) || 0;
                        result.limit = errorData.code === 'event_create_limit';
                        throw new Error(msg);
                    }

                    const data = await response.json();
                    result.ok = true;
                    this.addedAny = true;
                    this.addedCount++;

                    // Store the response data in savedEventData array
                    this.savedEvents[idx] = true;
                    this.savedEventData[idx] = data.event; // Store the event object with view_url and edit_url

                    // Add the venue to venues list if it's new (for future imports in same session)
                    if (data.venue && !this.venues.find(v => v.id === data.venue.id)) {
                        this.venues.push(data.venue);
                    }

                    // A guest goes to their event when it is live. One still waiting for the schedule's
                    // approval has no public page yet (its address answers 404 to everyone outside the
                    // schedule), so the page says what happened instead.
                    if (EventImportConfig.isGuest) {
                        if (data.event.view_url) {
                            window.location.href = data.event.view_url;
                        } else {
                            this.guestSent = data.event;
                            this.createAccount = false;
                            this.handleClearForNext();
                            // After the tick in which handleClearForNext() focuses the text box:
                            // on a phone that focus scrolls to the box, below the confirmation
                            // this visitor has just been given, and it was read by nobody.
                            this.$nextTick(() => window.scrollTo({ top: 0 }));
                        }
                    } else if (! quiet) {
                        // Show success message for non-guest users
                        Toastify({
                            text: EventImportConfig.t.event_created,
                            duration: 3000,
                            position: 'center',
                            stopOnFocus: true,
                            style: {
                                background: 'var(--toast-done)',
                            }
                        }).showToast();
                    }
                    
                } catch (error) {
                    console.error('Error saving event:', error);
                    if (! quiet) {
                        this.errorMessage = error.message;
                    }
                    this.saveErrors[idx] = error.message || EventImportConfig.t.error_occurred;
                } finally {
                    // Clear saving state for this event
                    this.savingEvents[idx] = false;
                }

                return result;
            },

            getYouTubeEmbedUrl(url) {
                // Extract video ID from various YouTube URL formats
                const regExp = /^.*(youtu.be\/|v\/|u\/\w\/|embed\/|shorts\/|live\/|watch\?v=|&v=)([^#&?]*).*/;
                const match = url.match(regExp);
                const videoId = match && match[2].length === 11 ? match[2] : null;
                
                return videoId ? `https://www.youtube-nocookie.com/embed/${videoId}` : '';
            },

            getSocialImageUrl(path) {
                // Extract filename from /tmp/event_XXXXX.jpg path
                const filename = path.split('/').pop();
                return `${EventImportConfig.tmpImageUrl}/${filename}`;
            },

            ...(! EventImportConfig.isGuestPage ? {
            // Hand the address the page read to the feed's own check, which reads it again and
            // shows what it found before anything is added. Off the plan, say so here instead.
            keepInSync() {
                if (! this.feedsAllowed) {
                    this.feedPlanNotice = true;

                    return;
                }
                document.getElementById('feed-keep-address').value = this.linkUrl;
                document.getElementById('feed-keep-form').submit();
            },
            } : {}),

            handleClear() {
                const rows = (this.preview && this.preview.parsed) ? this.preview.parsed : [];
                const unsaved = rows.filter((row, idx) => ! this.savedEvents[idx]).length;
                // One unsaved row is the one being cleared. More than that is work about to be lost.
                if (rows.length > 1 && unsaved > 0 && ! confirm(EventImportConfig.t.import_clear_unsaved)) {
                    return;
                }

                this.destroyDescriptionEditors();
                this.eventDetails = '';
                this.detailsImage = null;
                this.detailsImageUrl = null;
                this.preview = null;
                this.savedEvents = [];
                this.savedEventData = [];
                this.savingEvents = [];
                this.saveErrors = [];
                this.selectedRows = [];
                this.expandedRow = null;
                this.addSummary = null;
                this.allDone = false;
                this.errorMessage = null;
                // Clear user creation fields
                this.createAccount = false;
                this.userName = '';
                this.userEmail = '';
                this.userPassword = '';
                this.$nextTick(() => {
                    document.getElementById('event_details').focus();
                });
            },

            handleClearForNext() {
                this.selectedRows = [];
                this.expandedRow = null;
                this.addSummary = null;
                this.allDone = false;
                this.destroyDescriptionEditors();
                // Clear the form state to import another event
                this.preview = null;
                this.eventDetails = '';
                this.detailsImage = null;
                this.detailsImageUrl = null;
                this.savedEvents = [];
                this.savedEventData = [];
                this.saveErrors = [];
                this.savingEvents = [];
                this.eventVenueTypes = [];
                this.eventSelectedVenues = [];
                this.eventClaimVenue = [];
                this.errorMessage = null;

                // Focus on the textarea
                this.$nextTick(() => {
                    document.getElementById('event_details').focus();
                });
            },

            initDescriptionEditors() {
                if (!this.importFields.description && !this.showAllFields) return;
                if (!this.preview || !this.preview.parsed) return;

                this.preview.parsed.forEach((event, idx) => {
                    if (this.descriptionEditors[idx] || this.savedEvents[idx]) return;
                    const el = document.getElementById('import_description_' + idx);
                    if (!el || !window.initTinyMDE) return;
                    const editor = window.initTinyMDE(el, () => {
                        this.preview.parsed[idx].event_details = editor.value();
                    });
                    this.descriptionEditors[idx] = editor;
                });
            },

            destroyDescriptionEditors() {
                Object.keys(this.descriptionEditors).forEach(idx => {
                    if (this.descriptionEditors[idx]) {
                        this.descriptionEditors[idx]._stopEditorObserver?.();
                        this.descriptionEditors[idx].toTextArea();
                    }
                });
                this.descriptionEditors = {};
            },

            dragOver(e) {
                this.isDragging = true
            },

            dragLeave(e) {
                this.isDragging = false
            },

            async handleDrop(e, idx) {
                this.isDragging = false
                const files = e.dataTransfer.files
                if (files.length > 0) {
                    await this.uploadImage(files[0], idx)
                }
            },

            openFileSelector(idx) {
                const fileInput = this.$refs[`fileInput_${idx}`];
                if (fileInput) {
                    if (Array.isArray(fileInput)) {
                        fileInput[0].click();
                    } else {
                        fileInput.click();
                    }
                }
            },

            async handleFileSelect(e, idx) {
                const files = e.target.files
                if (files.length > 0) {
                    await this.uploadImage(files[0], idx)
                }
            },

            async uploadImage(file, idx) {
                if (!file.type.startsWith('image/')) {
                    this.errorMessage = EventImportConfig.t.invalid_image_type;
                    return;
                }

                // Check file size (2.5 MB = 2.5 * 1024 * 1024 bytes)
                const maxSize = 2.5 * 1024 * 1024;
                if (file.size > maxSize) {
                    this.errorMessage = EventImportConfig.t.image_size_warning;
                    return;
                }

                this.isUploadingImage = idx;
                
                try {
                    // Create a FormData object to send the file
                    const formData = new FormData();
                    formData.append('image', file);
                    if (EventImportConfig.isGuest) {
                    formData.append('website', this.honeypot);
                    }

                    // Upload the image to get a temporary URL
                    const response = await fetch(EventImportConfig.uploadImageUrl, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        },
                        body: formData
                    });

                    if (!response.ok) throw new Error('Request failed');
                    const data = await response.json();

                    if (data.success && data.filename) {
                        // Update the social_image property for the specific event
                        this.preview.parsed[idx].social_image = data.filename;
                    } else {
                        throw new Error(data.message || EventImportConfig.t.error_uploading_image);
                    }
                } catch (error) {
                    console.error('Error uploading image:', error);
                    this.errorMessage = error.message || EventImportConfig.t.error_uploading_image;
                } finally {
                    this.isUploadingImage = null;
                }
            },

            removeImage(idx) {
                if (this.preview && this.preview.parsed && this.preview.parsed[idx]) {
                    this.preview.parsed[idx].social_image = null;
                }
            },

            saveShowAllFieldsPreference() {
                localStorage.setItem('event_import_show_all_fields', this.showAllFields)
            },

            loadShowAllFieldsPreference() {
                const savedPreference = localStorage.getItem('event_import_show_all_fields')
                if (savedPreference !== null) {
                    this.showAllFields = savedPreference === 'true'
                }
            },

            handleRemoveEvent(idx) {
                // For guest users, don't allow removing events since they only see one
                if (EventImportConfig.isGuest) {
                    return;
                }

                // Not while the list is being added, or while any single request is out: every
                // row after this one would move, and the answer would mark whichever row had
                // moved into its place.
                if (this.isAddingAll || this.savingEvents.some(Boolean)) {
                    return;
                }

                if (confirm(EventImportConfig.t.confirm_remove_event)) {
                    // The open card's editor goes with it. Whatever is on screen afterwards gets
                    // a fresh one below.
                    this.destroyDescriptionEditors();

                    // A listed series is removed whole: its other dates have no row of their
                    // own, and were added all the same when only the first was taken out.
                    // Highest index first, so the ones still to go do not move.
                    const lists = [this.savedEvents, this.savedEventData, this.savingEvents, this.saveErrors,
                        this.eventVenueTypes, this.eventSelectedVenues, this.eventClaimVenue, this.selectedRows];
                    this.rowIndexes(idx).slice().reverse().forEach(i => {
                        this.preview.parsed.splice(i, 1);
                        lists.forEach(list => list.splice(i, 1));
                    });
                    this.expandedRow = null;
                    // What the last "Add" said counted a row that is no longer here.
                    this.addSummary = null;
                    this.stoppedByLimit = false;
                    
                    // If no events left, clear the preview
                    if (this.preview.parsed.length === 0) {
                        this.preview = null;
                    } else if (this.everythingAdded) {
                        // The row taken out was the last one not added.
                        this.finishList();
                    }
                    
                    // What is left on screen needs its date pickers, and when one event is left
                    // it is a card again: its editor too, and the video lookup a list defers.
                    this.$nextTick(() => {
                        initializeFlatpickr();
                        this.initDescriptionEditors();
                        if (this.preview && this.preview.parsed.length === 1) {
                            const performer = this.preview.parsed[0].performers && this.preview.parsed[0].performers[0];
                            if (performer && ! performer.talent_id && performer.videos === null && ! performer.searching) {
                                this.searchVideos(0, 0);
                            }
                        }
                    });
                    
                    // Show success message
                    Toastify({
                        text: EventImportConfig.t.event_removed,
                        duration: 3000,
                        position: 'center',
                        stopOnFocus: true,
                        style: {
                            background: 'var(--toast-done)',
                        }
                    }).showToast();
                }
            },

            async handleSelect(idx) {
                // One thing at a time: not beside a queue that is sending rows.
                if (this.isAddingAll || this.allDone) {
                    return;
                }
                // Reset error state for this event
                this.saveErrors[idx] = false;
                // Set saving state for this event
                this.savingEvents[idx] = true;
                
                if (!this.preview?.parsed?.[idx]?.event_url) {
                    return;
                }

                const hash = this.preview.parsed[idx].event_id;

                try {
                    const url = EventImportConfig.curateUrl.replace('--hash--', hash);
                    const response = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        }
                    });

                    if (!response.ok) throw new Error('Request failed');
                    const data = await response.json();

                    if (data.success) {
                        // On the schedule now, like a row that was saved: Back goes to see it,
                        // and a list that ends this way counts it.
                        this.addedAny = true;
                        this.addedCount++;
                        // "Start over" while the answer was on its way: no row is left to mark.
                        if (! this.preview || ! this.preview.parsed || ! this.preview.parsed[idx]) {
                            return;
                        }
                        this.savedEvents[idx] = true;
                        this.savedEventData[idx] = {
                            view_url: data.event_url || this.preview.parsed[idx].event_url,
                            is_curated: true
                        };

                        // Update the is_curated flag in the preview data
                        this.preview.parsed[idx].is_curated = true;
                        
                        const eventUrl = data.event_url || this.preview.parsed[idx].event_url;
                        
                        // For guest users, redirect immediately without toast
                        if (EventImportConfig.isGuest) {
                            if (eventUrl) {
                                window.location.href = eventUrl;
                            }
                        } else {
                            // For non-guest users, show toast and redirect after delay
                            Toastify({
                                text: EventImportConfig.t.event_added_to_schedule,
                                duration: 3000,
                                position: 'center',
                                stopOnFocus: true,
                                style: {
                                    background: 'var(--toast-done)',
                                }
                            }).showToast();
                        }
                    } else {
                        throw new Error(data.message || EventImportConfig.t.error_adding_event);
                    }
                } catch (error) {
                    console.error('Error selecting event:', error);
                    this.errorMessage = error.message || EventImportConfig.t.error_adding_event;
                    // Set error state for this event
                    this.saveErrors[idx] = error.message || EventImportConfig.t.error_adding_event;
                } finally {
                    // Clear saving state for this event
                    this.savingEvents[idx] = false;
                }

                // The last row of a list, taken this way, ends the list like any other.
                if (this.preview && this.everythingAdded) {
                    this.finishList();
                }
            },

            async handleCurate(idx) {
                // For guest users, don't allow curating events
                if (EventImportConfig.isGuest) {
                    return;
                }
                
                // Reset error state for this event
                this.saveErrors[idx] = false;
                // Set saving state for this event
                this.savingEvents[idx] = true;
                
                if (!this.preview?.parsed?.[idx]?.event_url) {
                    return;
                }

                const hash = this.preview.parsed[idx].event_id;

                try {
                    const url = EventImportConfig.curateUrl.replace('--hash--', hash);
                    const response = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        }
                    });

                    if (!response.ok) throw new Error('Request failed');
                    const data = await response.json();

                    if (data.success) {
                        this.savedEvents[idx] = true;
                        this.savedEventData[idx] = {
                            view_url: data.event_url || this.preview.parsed[idx].event_url,
                            is_curated: true
                        };

                        Toastify({
                            text: EventImportConfig.t.curate_event,
                            duration: 3000,
                            position: 'center',
                            stopOnFocus: true,
                            style: {
                                background: 'var(--toast-done)',
                            }
                        }).showToast();
                    } else {
                        throw new Error(data.message || EventImportConfig.t.error_curating_event);
                    }
                } catch (error) {
                    console.error('Error curating event:', error);
                    this.errorMessage = error.message || EventImportConfig.t.error_curating_event;
                    // Set error state for this event
                    this.saveErrors[idx] = error.message || EventImportConfig.t.error_curating_event;
                } finally {
                    // Clear saving state for this event
                    this.savingEvents[idx] = false;
                }
            },

            async handleSaveAll() {
                // For guest users, don't allow save all since they only see one event
                if (EventImportConfig.isGuest) {
                    return;
                }
                
                // Check if there are any events to save
                if (!this.preview?.parsed || this.preview.parsed.length === 0) {
                    return;
                }
                
                // Prevent multiple clicks by disabling the button
                const saveAllButton = event.target;
                if (saveAllButton) {
                    saveAllButton.disabled = true;
                    saveAllButton.classList.add('opacity-50', 'cursor-not-allowed');
                }
                
                let successCount = 0;
                let errorCount = 0;
                let skippedCount = 0;
                
                // Set saving state for all events that will be processed
                for (let idx = 0; idx < this.preview.parsed.length; idx++) {
                    if (!this.savedEvents[idx] && !this.preview.parsed[idx].event_url) {
                        this.savingEvents[idx] = true;
                    }
                }
                
                // Loop through all events
                for (let idx = 0; idx < this.preview.parsed.length; idx++) {
                    // Skip already saved events
                    if (this.savedEvents[idx]) {
                        skippedCount++;
                        continue;
                    }
                    
                    // Skip events that have a matching one (indicated by event_url)
                    if (this.preview.parsed[idx].event_url) {
                        skippedCount++;
                        continue;
                    }
                    
                    try {
                        // If event has a curate button and is not already curated, curate it
                        if (this.isCurator && 
                            this.preview.parsed[idx].event_url && 
                            !this.preview.parsed[idx].is_curated &&
                            !EventImportConfig.isGuest) {
                            await this.handleCurate(idx);
                        } else {
                            // Otherwise save it normally
                            await this.handleSave(idx);
                        }
                        
                        // Check if the operation was successful
                        if (this.savedEvents[idx]) {
                            successCount++;
                        } else if (this.saveErrors[idx]) {
                            errorCount++;
                        }
                        
                        // Add a small delay between saves to prevent overwhelming the server
                        await new Promise(resolve => setTimeout(resolve, 500));
                    } catch (error) {
                        errorCount++;
                        console.error('Error processing event ' + idx + ':', error);
                    }
                }
                
                // Show appropriate message after all events are processed
                let message = '';
                if (errorCount === 0 && skippedCount === 0) {
                    message = EventImportConfig.t.all_events_processed;
                } else {
                    message = EventImportConfig.t.events_processed_with_errors.replace('{success}', successCount).replace('{errors}', errorCount);
                    if (skippedCount > 0) {
                        message += ' (' + EventImportConfig.t.events_skipped.replace('{skipped}', skippedCount) + ')';
                    }
                }

                Toastify({
                    text: message,
                    duration: 3000,
                    position: 'center',
                    stopOnFocus: true,
                    style: {
                        background: errorCount > 0 && successCount === 0 ? 'var(--toast-error)' : 
                                    skippedCount > 0 && successCount === 0 ? 'var(--toast-warning)' : 'var(--toast-done)',
                    }
                }).showToast();
                
                // Re-enable the button after processing is complete
                if (saveAllButton) {
                    saveAllButton.disabled = false;
                    saveAllButton.classList.remove('opacity-50', 'cursor-not-allowed');
                }
                
                // Clear saving state for all events
                for (let idx = 0; idx < this.preview.parsed.length; idx++) {
                    this.savingEvents[idx] = false;
                }
            },



            dragOverDetails(e) {
                e.preventDefault();
                // Don't change state here, just prevent default
            },

            dragEnterDetails(e) {
                e.preventDefault();
                e.stopPropagation();
                
                // Only handle drag enter on the main textarea
                if (e.target === this.$refs.eventDetails) {
                    // Clear any existing timeout when re-entering
                    if (this.dragTimeout) {
                        clearTimeout(this.dragTimeout);
                        this.dragTimeout = null;
                    }
                    this.isDraggingDetails = true;
                    this.isDragActive = true;
                }
            },

            dragLeaveDetails(e) {
                e.preventDefault();
                e.stopPropagation();
                
                // Don't immediately hide - let the timeout handle it
                // This prevents flickering when moving over child elements
            },

            dragOverDetails(e) {
                e.preventDefault();
                // Keep the drop zone visible while dragging over
                if (!this.isDraggingDetails) {
                    this.isDraggingDetails = true;
                }
            },

            dragEndDetails(e) {
                // Reset drag state when drag operation ends
                this.resetDragState();
            },

            handleGlobalDragEnd(e) {
                // Reset drag state when any drag operation ends globally
                this.resetDragState();
            },

            resetDragState() {
                this.isDraggingDetails = false;
                this.isDragActive = false;
                this.dragStartTime = 0;
                if (this.dragTimeout) {
                    clearTimeout(this.dragTimeout);
                    this.dragTimeout = null;
                }
            },

            handleGlobalDragStart(e) {
                // Track when a global drag operation starts
                this.isDragActive = true;
            },

            handleMouseMove(e) {
                // Only track mouse movement if we're in a drag operation
                if (!this.isDragActive || !this.isDraggingDetails) {
                    return;
                }

                // Check if mouse is outside the drop zone with some tolerance
                const dropZone = this.$refs.eventDetails;
                if (dropZone) {
                    const rect = dropZone.getBoundingClientRect();
                    const tolerance = 10; // 10px tolerance to prevent edge flickering
                    const isOutside = e.clientX < (rect.left - tolerance) || 
                                    e.clientX > (rect.right + tolerance) || 
                                    e.clientY < (rect.top - tolerance) || 
                                    e.clientY > (rect.bottom + tolerance);
                    
                    if (isOutside) {
                        // Use a longer delay to prevent flickering
                        if (this.dragTimeout) {
                            clearTimeout(this.dragTimeout);
                        }
                        this.dragTimeout = setTimeout(() => {
                            // Double-check that we're still outside before hiding
                            const currentRect = dropZone.getBoundingClientRect();
                            const stillOutside = e.clientX < (currentRect.left - tolerance) || 
                                              e.clientX > (currentRect.right + tolerance) || 
                                              e.clientY < (currentRect.top - tolerance) || 
                                              e.clientY > (currentRect.bottom + tolerance);
                            
                            if (stillOutside) {
                                this.isDraggingDetails = false;
                            }
                        }, 300); // Increased delay for more stability
                    }
                }
            },

            openDetailsFileSelector() {
                this.$refs.detailsFileInput.click();
            },

            async handleDetailsFileSelect(e) {
                const files = e.target.files;
                if (files.length > 0) {
                    await this.uploadDetailsImage(files[0]);
                }
                
                // Reset the file input to allow selecting the same file again
                e.target.value = '';
            },

            async handleDetailsImageDrop(e) {
                this.resetDragState();
                // With no AI on this install nothing can read an image, and one attached here
                // left the button disabled with nothing saying why.
                if (this.linksOnly) {
                    return;
                }
                const files = e.dataTransfer.files;
                if (files.length > 0) {
                    await this.uploadDetailsImage(files[0]);
                }
            },

            async uploadDetailsImage(file) {
                if (!file.type.startsWith('image/')) {
                    this.errorMessage = EventImportConfig.t.invalid_image_type;
                    return;
                }

                // A phone photo is routinely several megabytes. It is made smaller here rather
                // than refused: the server takes 10 MB, and a flyer read needs far less.
                if (file.size > 2.5 * 1024 * 1024) {
                    file = await this.shrinkImage(file);
                }
                if (file.size > 10 * 1024 * 1024) {
                    this.errorMessage = EventImportConfig.t.import_image_too_large;
                    return;
                }

                this.isUploadingDetailsImage = true;
                
                try {
                    this.detailsImage = file;
                    
                    // Use FileReader to create a data URL for preview
                    const reader = new FileReader();
                    reader.onload = (e) => {
                        this.detailsImageUrl = e.target.result; // This will be a data URL
                    };
                    reader.readAsDataURL(file);
                    
                    // Clear any previous error messages
                    this.errorMessage = null;
                    
                    // Don't auto-submit - user must click the submit button
                } catch (error) {
                    console.error('Error uploading details image:', error);
                    this.errorMessage = error.message || EventImportConfig.t.error_uploading_image;
                    // Reset the image state on error
                    this.detailsImage = null;
                    this.detailsImageUrl = null;
                } finally {
                    this.isUploadingDetailsImage = false;
                }
            },

            // Redraw a picture at no more than 2000px on its longer side, as a JPEG. Returns the
            // original when the browser cannot decode it, and the size check decides from there.
            async shrinkImage(file) {
                try {
                    const bitmap = await createImageBitmap(file);
                    const scale = Math.min(1, 2000 / Math.max(bitmap.width, bitmap.height));
                    const canvas = document.createElement('canvas');
                    canvas.width = Math.round(bitmap.width * scale);
                    canvas.height = Math.round(bitmap.height * scale);
                    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.85));

                    return blob && blob.size < file.size ? new File([blob], 'flyer.jpg', { type: 'image/jpeg' }) : file;
                } catch (e) {
                    return file;
                }
            },

            removeDetailsImage() {
                // No need to revoke anything with data URLs
                this.detailsImage = null;
                this.detailsImageUrl = null;
                this.errorMessage = null; // Clear any error messages when removing the image
                
                // Reset the file input to allow selecting the same file again
                if (this.$refs.detailsFileInput) {
                    this.$refs.detailsFileInput.value = '';
                }
                
                // Don't auto-submit - user must click the submit button
            },

            getDetailsImageUrl() {
                if (!this.detailsImage) return '';
                
                try {
                    // Create a new URL object each time to avoid caching issues
                    return URL.createObjectURL(this.detailsImage);
                } catch (e) {
                    console.error('Error creating object URL:', e);
                    return '';
                }
            },

            // YouTube video search methods
            formatNumber(num) {
                if (!num) return '0';
                if (num >= 1000000) {
                    return (num / 1000000).toFixed(1) + 'M';
                } else if (num >= 1000) {
                    return (num / 1000).toFixed(1) + 'K';
                }
                return num.toString();
            },

            async searchVideos(eventIdx, performerIdx) {
                const event = this.preview.parsed[eventIdx];
                const performer = event.performers[performerIdx];
                
                if (!performer || !performer.name) return;
                
                // Initialize performer properties if they don't exist
                if (!performer.videos) {
                    Object.assign(performer, { videos: [] });
                }
                if (!performer.selectedVideos) {
                    Object.assign(performer, { selectedVideos: [] }); // Will contain at most one video
                }
                
                performer.searching = true;
                performer.error = null;
                
                try {
                    const endpoint = EventImportConfig.isGuest 
                        ? EventImportConfig.guestSearchYoutubeUrl
                        : EventImportConfig.searchYoutubeUrl;
                    
                    
                    const response = await fetch(`${endpoint}?q=${encodeURIComponent(performer.name)}`);
                    if (!response.ok) throw new Error('Request failed');
                    const data = await response.json();
                    
                    if (data.success && data.videos) {
                        performer.videos = data.videos;
                        // Don't auto-select videos - let user choose
                        performer.selectedVideos = []; // Reset to empty array
                    } else {
                        performer.error = data.message || EventImportConfig.t.no_videos_found;
                    }
                } catch (error) {
                    performer.error = EventImportConfig.t.error_searching_videos;
                    console.error('Error searching videos:', error);
                } finally {
                    performer.searching = false;
                }
            },

            isVideoSelected(eventIdx, performerIdx, video) {
                const event = this.preview.parsed[eventIdx];
                const performer = event.performers[performerIdx];
                return performer && performer.selectedVideos && performer.selectedVideos.length > 0 && performer.selectedVideos[0].id === video.id;
            },

            selectVideo(eventIdx, performerIdx, video) {
                const event = this.preview.parsed[eventIdx];
                const performer = event.performers[performerIdx];

                if (!performer) return;

                if (!performer.selectedVideos) {
                    Object.assign(performer, { selectedVideos: [] });
                }

                const index = performer.selectedVideos.findIndex(v => v.id === video.id);
                if (index > -1) {
                    // Remove video if already selected
                    performer.selectedVideos.splice(index, 1);
                } else {
                    // Replace any existing video with the new one (only allow one)
                    performer.selectedVideos = [video];
                }
            },
        }
    });
    window.__importApp = app.mount('#event-import-app');
