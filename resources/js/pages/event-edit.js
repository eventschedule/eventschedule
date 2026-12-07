// The event form's script (resources/views/event/edit.blade.php), moved out of the page's inline
// <script> blocks into the Vite build (docs/REFACTOR_PLAN.md, F1 stage A: a verbatim relocation).
//
// Every value the server wrote into the old inline code is in ONE nonce'd data island in the page,
// window.EventEditConfig, printed just above the form's main script; each place that held an
// interpolation reads it from there. A block the page printed only under a Blade @if runs here
// only when the island says so (a flag, or the sub-object that @if prints).
//
// Load order is part of the behaviour. This module is listed ahead of resources/js/app.js and
// ahead of public/js/searchable-select.js (layouts/app reads `page_vite_entries` off the request,
// which event/edit sets), so it runs after every inline script and before those two, as close as
// a module can come to where the inline code ran. Vue is still the global build
// (public/js/vue.global.prod.js, a classic script in the head) until every Vue consumer on the
// page has moved; this file reads `Vue` from the window.
//
// A module is strict mode and its top-level names are its own: anything another script or an
// inline handler reads is put on window explicitly.

import { faqEditorMixin } from './event-faq-editor.js';

const EventEditConfig = window.EventEditConfig;

// The shared helpers: the time pickers, the date pickers' setup, the address check and the
// flyer and link helpers the main script calls. They ran in the page's head, ahead of the form.
    // --- Global time helper functions (used by main event and parts) ---
    var use24hr = EventEditConfig.use24hr;

    function parseTimeToMinutes(timeStr) {
        if (!timeStr) return null;
        timeStr = timeStr.trim();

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

        // Try bare HH:mm in 12hr mode (assume as-is if valid)
        if (!use24hr && match24) {
            var h = parseInt(match24[1], 10);
            var m = parseInt(match24[2], 10);
            if (h >= 0 && h <= 23 && m >= 0 && m <= 59) return h * 60 + m;
        }

        return null;
    }

    // The time pickers' step: a quarter of an hour, so an agenda or an event can start at 9:45
    // or end at 10:15 from the list. A time typed by hand may be any minute.
    var TIME_STEP_MINUTES = 15;

    function formatMinutesToTime(minutes) {
        var h = Math.floor(minutes / 60) % 24;
        var m = minutes % 60;
        if (use24hr) {
            return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
        } else {
            var period = h < 12 ? 'AM' : 'PM';
            var h12 = h % 12 || 12;
            return h12 + ':' + (m < 10 ? '0' : '') + m + ' ' + period;
        }
    }

    // Simplified time picker for event parts (lazy initialization)
    function initPartTimePicker(inputEl, dropdownEl) {
        if (inputEl._timepickerInit) return; // Already initialized
        inputEl._timepickerInit = true;

        var timeOptions = [];
        for (var m = 0; m < 1440; m += TIME_STEP_MINUTES) {
            timeOptions.push(formatMinutesToTime(m));
        }

        // Build dropdown items
        timeOptions.forEach(function(label) {
            var div = document.createElement('div');
            div.className = 'time-dropdown-item';
            div.textContent = label;
            div.setAttribute('data-value', label);
            div.addEventListener('mousedown', function(e) {
                e.preventDefault();
                inputEl.value = label;
                closeDropdown();
                inputEl.dispatchEvent(new Event('change', { bubbles: true }));
            });
            dropdownEl.appendChild(div);
        });

        var highlightedIndex = -1;

        function getVisibleItems() {
            return Array.from(dropdownEl.querySelectorAll('.time-dropdown-item:not(.hidden)'));
        }

        function setHighlight(idx) {
            var items = getVisibleItems();
            items.forEach(function(el, i) {
                el.classList.toggle('highlighted', i === idx);
            });
            highlightedIndex = idx;
            if (idx >= 0 && idx < items.length) {
                items[idx].scrollIntoView({ block: 'nearest' });
            }
        }

        function showAllItems() {
            var items = dropdownEl.querySelectorAll('.time-dropdown-item');
            items.forEach(function(el) {
                el.classList.remove('hidden');
            });
            highlightedIndex = -1;
        }

        function openDropdown() {
            showAllItems();
            dropdownEl.classList.add('open');
            scrollToNearest();
        }

        function closeDropdown() {
            dropdownEl.classList.remove('open');
            highlightedIndex = -1;
        }

        function filterItems() {
            var query = inputEl.value.trim().toLowerCase();
            var items = dropdownEl.querySelectorAll('.time-dropdown-item');
            items.forEach(function(el) {
                var val = el.getAttribute('data-value').toLowerCase();
                if (!query || val.indexOf(query) !== -1) {
                    el.classList.remove('hidden');
                } else {
                    el.classList.add('hidden');
                }
            });
            highlightedIndex = -1;
        }

        function scrollToNearest() {
            var minutes = parseTimeToMinutes(inputEl.value);
            if (minutes === null) minutes = 540; // Default to 9am
            var closest = Math.round(minutes / TIME_STEP_MINUTES) * TIME_STEP_MINUTES;
            if (closest >= 1440) closest = 0;
            var target = formatMinutesToTime(closest);
            var items = getVisibleItems();
            for (var i = 0; i < items.length; i++) {
                if (items[i].getAttribute('data-value') === target) {
                    items[i].scrollIntoView({ block: 'center' });
                    setHighlight(i);
                    return;
                }
            }
        }

        inputEl.addEventListener('focus', function() {
            openDropdown();
        });

        inputEl.addEventListener('click', function() {
            if (!dropdownEl.classList.contains('open')) {
                openDropdown();
            }
        });

        inputEl.addEventListener('input', function() {
            filterItems();
            if (dropdownEl.classList.contains('open')) {
                var visible = getVisibleItems();
                if (visible.length > 0) {
                    setHighlight(0);
                }
            }
        });

        inputEl.addEventListener('blur', function() {
            closeDropdown();
        });

        inputEl.addEventListener('keydown', function(e) {
            if (!dropdownEl.classList.contains('open')) return;
            var items = getVisibleItems();
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                var next = highlightedIndex + 1;
                if (next >= items.length) next = 0;
                setHighlight(next);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                var prev = highlightedIndex - 1;
                if (prev < 0) prev = items.length - 1;
                setHighlight(prev);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (highlightedIndex >= 0 && highlightedIndex < items.length) {
                    inputEl.value = items[highlightedIndex].getAttribute('data-value');
                    closeDropdown();
                    inputEl.dispatchEvent(new Event('change', { bubbles: true }));
                }
            } else if (e.key === 'Escape' || e.key === 'Tab') {
                closeDropdown();
            }
        });

        // Close on click outside
        document.addEventListener('mousedown', function(e) {
            if (!inputEl.contains(e.target) && !dropdownEl.contains(e.target)) {
                closeDropdown();
            }
        });

        // Open immediately since this is called on focus
        openDropdown();
    }

    document.addEventListener('DOMContentLoaded', function() {
        var fpLocale = window.flatpickrLocales ? window.flatpickrLocales[window.appLocale] : null;
        var localeConfig = fpLocale ? { locale: fpLocale } : {};

        var f = flatpickr('.datepicker-date', Object.assign({
            allowInput: true,
            enableTime: false,
            altInput: true,
            altFormat: "M j, Y",
            dateFormat: "Y-m-d",
            onChange: function(selectedDates) {
                updateHiddenFields();
                if (EventEditConfig.eventIsNew) {
                // A new event's next step after the date is its time, so go there: focusing the
                // time input opens its list. After the calendar has closed and taken its focus
                // back, hence the timeout.
                var startEl = document.getElementById('start_time');
                if (selectedDates.length && startEl && ! startEl.value) {
                    setTimeout(function () { startEl.focus(); }, 0);
                }
                }
            },
        }, localeConfig));
        // https://github.com/flatpickr/flatpickr/issues/892#issuecomment-604387030
        if (f._input) f._input.onkeydown = () => false;

        // Initialize recurring end date picker if it exists on page load
        var endDateInput = document.querySelector('.datepicker-end-date');
        if (endDateInput && endDateInput.value) {
            var endDatePicker = flatpickr(endDateInput, Object.assign({
                allowInput: true,
                enableTime: false,
                altInput: true,
                altFormat: "M j, Y",
                dateFormat: "Y-m-d",
            }, localeConfig));
            if (endDatePicker._input) {
                endDatePicker._input.onkeydown = () => false;
            }
        }

        // Initialize multi-day end date picker
        var multiDayEndDateEl = document.getElementById('event_end_date');
        if (multiDayEndDateEl) {
            var startDateVal = document.getElementById('event_date')._flatpickr
                ? document.getElementById('event_date')._flatpickr.selectedDates[0]
                : null;
            var minEndDate = startDateVal ? new Date(startDateVal.getTime() + 86400000) : null;
            var multiDayEndPicker = flatpickr(multiDayEndDateEl, Object.assign({
                allowInput: true,
                enableTime: false,
                altInput: true,
                altFormat: "M j, Y",
                dateFormat: "Y-m-d",
                minDate: minEndDate,
                onChange: function() {
                    updateHiddenFields();
                },
            }, localeConfig));
            if (multiDayEndPicker._input) multiDayEndPicker._input.onkeydown = () => false;

            // Update minDate when start date changes
            var startDateFp = document.getElementById('event_date')._flatpickr;
            if (startDateFp) {
                var origOnChange = startDateFp.config.onChange;
                startDateFp.config.onChange.push(function(selectedDates) {
                    if (selectedDates[0]) {
                        var newMin = new Date(selectedDates[0].getTime() + 86400000);
                        multiDayEndPicker.set('minDate', newMin);
                        if (multiDayEndPicker.selectedDates[0] && multiDayEndPicker.selectedDates[0] <= selectedDates[0]) {
                            multiDayEndPicker.clear();
                        }
                    }
                });
            }

            // Toggle behavior
            var multiDayToggle = document.getElementById('is_multi_day');
            if (multiDayToggle) {
                multiDayToggle.addEventListener('change', function() {
                    var row = document.getElementById('multi_day_end_date_row');
                    var endTimeMultiEl = document.getElementById('end_time_multi');
                    if (this.checked) {
                        row.style.display = '';
                        if (endTimeMultiEl) endTimeMultiEl.value = endTimeEl.value;
                        if (window.vueApp) window.vueApp.isMultiDay = true;
                    } else {
                        row.style.display = 'none';
                        if (endTimeMultiEl) endTimeEl.value = endTimeMultiEl.value;
                        if (window.vueApp) window.vueApp.isMultiDay = false;
                        multiDayEndPicker.clear();
                    }
                    updateHiddenFields();
                });
            }
        }

        // --- Time combobox logic for main event ---

        function normalizeTimeInput(inputEl) {
            var val = inputEl.value;
            var minutes = parseTimeToMinutes(val);
            if (minutes !== null) {
                inputEl.value = formatMinutesToTime(minutes);
            } else if (val.trim() !== '') {
                inputEl.value = '';
            }
        }

        function updateHiddenFields() {
            var dateEl = document.getElementById('event_date');
            var startEl = document.getElementById('start_time');
            var endEl = document.getElementById('end_time');
            var hiddenStartsAt = document.getElementById('starts_at');
            var hiddenDuration = document.getElementById('duration');
            var multiDayToggle = document.getElementById('is_multi_day');

            var dateVal = dateEl._flatpickr ? dateEl._flatpickr.selectedDates[0] : null;
            var dateStr = dateVal ? dateEl._flatpickr.formatDate(dateVal, 'Y-m-d') : dateEl.value;
            var startMinutes = parseTimeToMinutes(startEl.value);
            var endMinutes = parseTimeToMinutes(endEl.value);

            if (dateStr && startMinutes !== null) {
                var hh = (Math.floor(startMinutes / 60) < 10 ? '0' : '') + Math.floor(startMinutes / 60);
                var mm = (startMinutes % 60 < 10 ? '0' : '') + (startMinutes % 60);
                hiddenStartsAt.value = dateStr + ' ' + hh + ':' + mm + ':00';
                if (window.vueApp) { window.vueApp.startsAt = hiddenStartsAt.value; }
            } else if (dateStr && multiDayToggle && multiDayToggle.checked) {
                hiddenStartsAt.value = dateStr + ' 00:00:00';
                if (window.vueApp) { window.vueApp.startsAt = hiddenStartsAt.value; }
            } else {
                hiddenStartsAt.value = '';
                if (window.vueApp) { window.vueApp.startsAt = ''; }
            }

            // Multi-day duration calculation
            if (multiDayToggle && multiDayToggle.checked) {
                var endDateEl = document.getElementById('event_end_date');
                var endDateVal = endDateEl && endDateEl._flatpickr ? endDateEl._flatpickr.selectedDates[0] : null;
                if (endDateVal && dateVal) {
                    var daysDiffMs = endDateVal.getTime() - dateVal.getTime();
                    var daysDiff = Math.round(daysDiffMs / 86400000);
                    if (startMinutes !== null && endMinutes !== null) {
                        var totalMinutes = (daysDiff * 1440) + endMinutes - startMinutes;
                        hiddenDuration.value = (totalMinutes / 60).toFixed(2).replace(/\.?0+$/, '');
                    } else {
                        hiddenDuration.value = (daysDiff * 24).toString();
                    }
                } else {
                    hiddenDuration.value = '';
                }
            } else {
                // Single-day duration calculation
                if (endMinutes !== null && startMinutes !== null) {
                    var diff = endMinutes - startMinutes;
                    if (diff < 0) diff += 1440; // crosses midnight
                    hiddenDuration.value = (diff / 60).toFixed(2).replace(/\.?0+$/, '');
                } else {
                    hiddenDuration.value = '';
                }
            }

            if (window.vueApp) { window.vueApp.currentDuration = hiddenDuration.value; }

            updateScheduleTimePreview(hiddenStartsAt.value, multiDayToggle);

            // Every date and time change comes through here, so this is where a shown
            // "date and time required" message learns it has been answered.
            if (window.vueApp && window.vueApp.refreshDateTimeError) { window.vueApp.refreshDateTimeError(); }
        }

        // Display-only preview of the entered time in the schedule's timezone. The entered wall-clock
        // already IS the schedule-local time (capture is schedule-anchored), so we format its
        // components directly (no timezone conversion) and append the schedule's timezone name.
        function updateScheduleTimePreview(startsAtVal, multiDayToggle) {
            var el = document.getElementById('starts_at_preview');
            if (! el) return;
            var tz = el.getAttribute('data-tz');
            var m = (startsAtVal || '').match(/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/);
            var isMidnightMultiDay = multiDayToggle && multiDayToggle.checked && m && m[4] === '00' && m[5] === '00';
            if (window.vueApp && ! m) {
                window.vueApp.whenLabel = '';
            }
            if (! tz || ! m || isMidnightMultiDay) {
                el.textContent = '';
                return;
            }
            try {
                var previewDate = new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]);
                var locale = document.documentElement.lang || undefined;
                var formatted = new Intl.DateTimeFormat(locale, { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }).format(previewDate);
                el.textContent = (el.getAttribute('data-prefix') || '') + ' ' + formatted;
                if (window.vueApp) {
                    window.vueApp.whenLabel = formatted;
                }
            } catch (e) {
                el.textContent = '';
            }
        }

        // Track duration for auto-adjust
        var lastDurationMinutes = 60;
        var initStart = parseTimeToMinutes(document.getElementById('start_time').value);
        var initEnd = parseTimeToMinutes(document.getElementById('end_time').value);
        if (initStart !== null && initEnd !== null) {
            var diff = initEnd - initStart;
            if (diff < 0) diff += 1440;
            lastDurationMinutes = diff;
        }

        var startTimeEl = document.getElementById('start_time');
        var endTimeEl = document.getElementById('end_time');

        startTimeEl.addEventListener('blur', function() {
            normalizeTimeInput(startTimeEl);
            updateHiddenFields();
        });

        endTimeEl.addEventListener('blur', function() {
            normalizeTimeInput(endTimeEl);
            var startMin = parseTimeToMinutes(startTimeEl.value);
            var endMin = parseTimeToMinutes(endTimeEl.value);
            if (startMin !== null && endMin !== null) {
                var diff = endMin - startMin;
                if (diff < 0) diff += 1440;
                lastDurationMinutes = diff;
            }
            updateHiddenFields();
        });

        startTimeEl.addEventListener('input', function() { updateHiddenFields(); });
        endTimeEl.addEventListener('input', function() { updateHiddenFields(); });

        // Initialize hidden fields on page load
        updateHiddenFields();

        // Custom time picker dropdown
        function initTimePicker(inputEl, dropdownEl, getDefaultMinutes) {
            var timeOptions = [];
            for (var m = 0; m < 1440; m += TIME_STEP_MINUTES) {
                timeOptions.push(formatMinutesToTime(m));
            }

            // Build dropdown items
            timeOptions.forEach(function(label) {
                var div = document.createElement('div');
                div.className = 'time-dropdown-item';
                div.textContent = label;
                div.setAttribute('data-value', label);
                div.addEventListener('mousedown', function(e) {
                    e.preventDefault();
                    inputEl.value = label;
                    closeDropdown();
                    normalizeTimeInput(inputEl);
                    updateHiddenFields();
                });
                dropdownEl.appendChild(div);
            });

            var highlightedIndex = -1;

            function getVisibleItems() {
                return Array.from(dropdownEl.querySelectorAll('.time-dropdown-item:not(.hidden)'));
            }

            function setHighlight(idx) {
                var items = getVisibleItems();
                items.forEach(function(el, i) {
                    el.classList.toggle('highlighted', i === idx);
                });
                highlightedIndex = idx;
                if (idx >= 0 && idx < items.length) {
                    items[idx].scrollIntoView({ block: 'nearest' });
                }
            }

            function showAllItems() {
                var items = dropdownEl.querySelectorAll('.time-dropdown-item');
                items.forEach(function(el) {
                    el.classList.remove('hidden');
                });
                highlightedIndex = -1;
            }

            function openDropdown() {
                showAllItems();
                dropdownEl.classList.add('open');
                scrollToNearest();
            }

            function closeDropdown() {
                dropdownEl.classList.remove('open');
                highlightedIndex = -1;
            }

            function filterItems() {
                var query = inputEl.value.trim().toLowerCase();
                var items = dropdownEl.querySelectorAll('.time-dropdown-item');
                items.forEach(function(el) {
                    var val = el.getAttribute('data-value').toLowerCase();
                    if (!query || val.indexOf(query) !== -1) {
                        el.classList.remove('hidden');
                    } else {
                        el.classList.add('hidden');
                    }
                });
                highlightedIndex = -1;
            }

            function scrollToNearest() {
                var minutes = parseTimeToMinutes(inputEl.value);
                if (minutes === null) minutes = getDefaultMinutes();
                // Find closest 30-min slot
                var closest = Math.round(minutes / TIME_STEP_MINUTES) * TIME_STEP_MINUTES;
                if (closest >= 1440) closest = 0;
                var target = formatMinutesToTime(closest);
                var items = getVisibleItems();
                for (var i = 0; i < items.length; i++) {
                    if (items[i].getAttribute('data-value') === target) {
                        items[i].scrollIntoView({ block: 'center' });
                        setHighlight(i);
                        return;
                    }
                }
            }

            inputEl.addEventListener('focus', function() {
                openDropdown();
            });

            inputEl.addEventListener('click', function() {
                if (!dropdownEl.classList.contains('open')) {
                    openDropdown();
                }
            });

            inputEl.addEventListener('input', function() {
                filterItems();
                if (dropdownEl.classList.contains('open')) {
                    var visible = getVisibleItems();
                    if (visible.length > 0) {
                        setHighlight(0);
                    }
                }
                updateHiddenFields();
            });

            inputEl.addEventListener('blur', function() {
                closeDropdown();
                normalizeTimeInput(inputEl);
                updateHiddenFields();
            });

            inputEl.addEventListener('keydown', function(e) {
                if (!dropdownEl.classList.contains('open')) return;
                var items = getVisibleItems();
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    var next = highlightedIndex + 1;
                    if (next >= items.length) next = 0;
                    setHighlight(next);
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    var prev = highlightedIndex - 1;
                    if (prev < 0) prev = items.length - 1;
                    setHighlight(prev);
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    if (highlightedIndex >= 0 && highlightedIndex < items.length) {
                        inputEl.value = items[highlightedIndex].getAttribute('data-value');
                        closeDropdown();
                        normalizeTimeInput(inputEl);
                        updateHiddenFields();
                    }
                } else if (e.key === 'Escape' || e.key === 'Tab') {
                    closeDropdown();
                }
            });

            // Close on click outside
            document.addEventListener('mousedown', function(e) {
                if (!inputEl.contains(e.target) && !dropdownEl.contains(e.target)) {
                    closeDropdown();
                }
            });
        }

        // Where the start-time list opens when nothing is picked yet: 8 PM for a new event, which
        // is also the time EventController::create() gives a day clicked on the calendar. It only
        // scrolls the list; no value is filled in.
        initTimePicker(startTimeEl, document.getElementById('start_time_dropdown'), function() { return EventEditConfig.startTimeDefaultMinutes; });
        initTimePicker(endTimeEl, document.getElementById('end_time_dropdown'), function() {
            var startMinutes = parseTimeToMinutes(startTimeEl.value);
            if (startMinutes === null) return 600;
            return (startMinutes + 60) % 1440;
        });

        var endTimeMultiEl = document.getElementById('end_time_multi');
        if (endTimeMultiEl) {
            initTimePicker(endTimeMultiEl, document.getElementById('end_time_multi_dropdown'), function() {
                var startMinutes = parseTimeToMinutes(startTimeEl.value);
                if (startMinutes === null) return 600;
                return (startMinutes + 60) % 1440;
            });

            endTimeMultiEl.addEventListener('blur', function() {
                normalizeTimeInput(endTimeMultiEl);
                endTimeEl.value = endTimeMultiEl.value;
                updateHiddenFields();
            });
            endTimeMultiEl.addEventListener('input', function() {
                endTimeEl.value = endTimeMultiEl.value;
                updateHiddenFields();
            });
        }
    });

    function onChangeDateType() {
        if (typeof window.vueApp === 'undefined' || !window.vueApp.event) {
            return;
        }
        var value = esVal(document.querySelector('input[name="schedule_type"]:checked'));
        if (value == 'one_time') {
            window.vueApp.isRecurring = false;
        } else {
            window.vueApp.isRecurring = true;
            if (!window.vueApp.event.recurring_frequency) {
                window.vueApp.event.recurring_frequency = 'weekly';
            }
            // Hide and uncheck multi-day when switching to recurring
            var multiDayToggle = document.getElementById('is_multi_day');
            if (multiDayToggle && multiDayToggle.checked) {
                multiDayToggle.checked = false;
                multiDayToggle.dispatchEvent(new Event('change'));
            }
        }
        updateRecurringFieldVisibility();
    }

    function updateRecurringFieldVisibility() {
        if (typeof window.vueApp === 'undefined' || !window.vueApp.event) {
            return;
        }
        var freq = window.vueApp.event.recurring_frequency || 'weekly';
        var showDays = window.vueApp.isRecurring && (freq === 'weekly' || freq === 'every_n_weeks');
        if (showDays) {
            esShow(document.getElementById('days_of_week_div'));
        } else {
            esHide(document.getElementById('days_of_week_div'));
        }
    }

    /* The answer line keeps what Validate found on the element itself (esValidatedAddress), where
         Accept reads it. A text of undefined is left unwritten, as .text(undefined) was a read. */
    function onValidateClick() {
        var answer = document.getElementById('address_response');
        if (answer) {
            answer.textContent = EventEditConfig.t.searching + '...';
        }
        esShow(answer);
        esHide(document.getElementById('accept_button'));
        var ci = window.getCountryInput('venue_country_code');
        var country = ci ? ci.getSelectedCountryData() : null;
        esPost(EventEditConfig.validateAddressUrl, {
            _token: EventEditConfig.csrfToken,
            address1: esVal(document.getElementById('venue_address1')),
            city: esVal(document.getElementById('venue_city')),
            state: esVal(document.getElementById('venue_state')),
            postal_code: esVal(document.getElementById('venue_postal_code')),
            country_code: country ? country.iso2 : '',
        }, function(response) {
            var answer = document.getElementById('address_response');
            if (response) {
                var address = response['data']['formatted_address'];
                if (answer && address !== undefined) {
                    answer.textContent = address;
                }
                esShow(document.getElementById('accept_button'));
                if (answer) {
                    answer.esValidatedAddress = response['data'];
                }
            } else if (answer) {
                answer.textContent = EventEditConfig.t.address_not_found;
            }
        }, function(xhr, status, error) {
            var answer = document.getElementById('address_response');
            if (answer) {
                answer.textContent = EventEditConfig.t.an_error_occurred + ': ' + error;
            }
        });
    }

    function viewMap() {
        var address = [
            esVal(document.getElementById('venue_address1')),
            esVal(document.getElementById('venue_city')),
            esVal(document.getElementById('venue_state')),
            esVal(document.getElementById('venue_postal_code')),
            (window.getCountryInput('venue_country_code') ? window.getCountryInput('venue_country_code').getSelectedCountryData().name : '')
        ].filter(Boolean).join(', ');

        if (address) {
            var url = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(address);
            window.open(url, '_blank');
        } else {
            alert(EventEditConfig.t.please_enter_address);
        }
    }

    function acceptAddress(event) {
        event.preventDefault();
        var answer = document.getElementById('address_response');
        var validatedAddress = answer ? answer.esValidatedAddress : undefined;
        if (validatedAddress) {
            // Into Vue, not into the inputs: they are v-model fields, so a value written to the
            // DOM alone is not what the hidden venue_* inputs post, and the next re-render puts
            // the old text back.
            if (window.vueApp) {
                window.vueApp.venueAddress1 = validatedAddress['address1'];
                window.vueApp.venueCity = validatedAddress['city'];
                window.vueApp.venueState = validatedAddress['state'];
                window.vueApp.venuePostalCode = validatedAddress['postal_code'];
            }

            // Hide the address response and accept button after accepting
            esHide(answer);
            esHide(document.getElementById('accept_button'));
        }
    }

    function clearFileInput(inputId) {
        var input = document.getElementById(inputId);
        input.value = '';
        // Directly hide preview instead of relying on change event
        var previewDiv = document.getElementById('image_preview');
        var filenameSpan = document.getElementById('flyer_image_filename');
        var warningElement = document.getElementById('image_size_warning');
        if (previewDiv) previewDiv.style.display = 'none';
        if (filenameSpan) filenameSpan.textContent = '';
        if (warningElement) warningElement.style.display = 'none';
        var tile = document.getElementById('flyer-choose-btn');
        if (tile && inputId === 'flyer_image') tile.style.display = '';
    }

    function previewImage(input) {
        var preview = document.getElementById('preview_img');
        var previewDiv = document.getElementById('image_preview');
        var warningElement = document.getElementById('image_size_warning');
        var filenameSpan = document.getElementById('flyer_image_filename');

        if (input.files && input.files[0]) {
            if (filenameSpan) {
                filenameSpan.textContent = input.files[0].name;
            }
            var reader = new FileReader();

            reader.onload = function(e) {
                preview.src = e.target.result;
                previewDiv.style.display = 'inline-block';
                // The picked image stands where the tile was.
                var tile = document.getElementById('flyer-choose-btn');
                if (tile) tile.style.display = 'none';
            }

            reader.readAsDataURL(input.files[0]);

            // Check file size
            var fileSize = input.files[0].size / 1024 / 1024; // in MB
            if (fileSize > 2.5) {
                warningElement.textContent = EventEditConfig.t.image_size_warning;
                warningElement.style.display = 'block';
            } else {
                warningElement.textContent = '';
                warningElement.style.display = 'none';
            }
        } else {
            if (filenameSpan) {
                filenameSpan.textContent = '';
            }
            preview.src = '#';
            previewDiv.style.display = 'none';
            warningElement.textContent = '';
            warningElement.style.display = 'none';
        }
    }

    function toggleEventSlugEdit() {
        const urlDisplay = document.getElementById('event-url-display');
        const slugEdit = document.getElementById('event-slug-edit');
        const editButton = document.getElementById('edit-slug-btn');
        const cancelButton = document.getElementById('cancel-slug-btn');
        const slugInput = document.getElementById('event_slug');

        if (urlDisplay.classList.contains('hidden')) {
            urlDisplay.classList.remove('hidden');
            slugEdit.classList.add('hidden');
            editButton.classList.remove('hidden');
            cancelButton.classList.add('hidden');
            slugInput.disabled = true;
        } else {
            urlDisplay.classList.add('hidden');
            slugEdit.classList.remove('hidden');
            editButton.classList.add('hidden');
            cancelButton.classList.remove('hidden');
            slugInput.disabled = false;
            slugInput.focus();
        }
    }


    function copyEventUrl(button) {
        const url = EventEditConfig.eventEditUrl;
        navigator.clipboard.writeText(url).then(() => {
            const originalHTML = button.innerHTML;
            button.innerHTML = `
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                </svg>
            `;
            setTimeout(() => {
                button.innerHTML = originalHTML;
            }, 2000);
        }).catch(() => {});
    }


// A function declared in the inline script was a global; in a module it is not. The ones another
// script reads stay on window: the browser tests call them from the page
// (tests/Browser/SharedScriptsJourneyTest, tests/Browser/EventFormBasicsTest).
window.onValidateClick = onValidateClick;
window.acceptAddress = acceptAddress;

// Save as template: the name modal (the page prints it on a saved event of a Pro schedule).
if (EventEditConfig.saveAsTemplate) {
      // Capture-phase delegation: the trigger buttons live inside .pop-up-menu (whose bubble-phase
      // handler calls stopPropagation) and inside the Vue #app (which re-renders the nodes), so a
      // document-level capture listener is the only robust, CSP-compliant option.
      (function () {
          function openModal() {
              var modal = document.getElementById('save-as-template-modal');
              if (! modal) return;
              modal.classList.remove('hidden');
              var input = document.getElementById('save-as-template-input');
              if (input) { input.focus(); input.select(); }
          }
          function closeModal() {
              var modal = document.getElementById('save-as-template-modal');
              if (modal) modal.classList.add('hidden');
          }
          document.addEventListener('click', function (e) {
              if (! e.target.closest) return;
              if (e.target.closest('.js-save-as-template-open')) { openModal(); }
              else if (e.target.closest('.js-save-as-template-close')) { closeModal(); }
          }, true);
          document.addEventListener('keydown', function (e) {
              if (e.key === 'Escape') closeModal();
          });
      })();
}

// The form's main script: the Vue app on #app and what the page wires around it. It ran where it
// stood, at the foot of the form; here it runs after every inline script and before app.js.
  const { createApp, ref } = Vue

  // event-section-aliases:start
  // Fragments that name a tab INSIDE Engagement, not a section of this form. Notification emails,
  // push messages and the redirects after approving fan content have always linked to
  // #section-fan-content, and the poll actions to #section-polls, and neither id exists here, so
  // every one of those links opened the first section instead. The fragment wins over
  // ?engagement=: approving fan content from a page opened with ?engagement=polls comes back with
  // both, and it is the fan content that was just acted on.
  //
  // The second half are sections that stopped being tabs of their own: the venue and the repeat
  // settings are on the Event tab, "Schedules" is part of Listing, Gallery and Sponsors are rows of
  // Page content (2026-10), and Calendar sync is the end of Listing (2026-10). Links to the old ids
  // are in sent email and in bookmarks, so they keep landing somewhere.
  //
  // Each entry is [tab, Engagement row, Page content row, element to bring into view].
  window.eventSectionAliases = {
    'section-fan-content': ['section-engagement', 'fan_content'],
    'section-polls': ['section-engagement', 'polls'],
    'section-carpool': ['section-engagement', 'carpool'],
    'section-venue': ['section-details'],
    'section-recurring': ['section-details'],
    'section-schedules': ['section-listing'],
    'section-gallery': ['section-page', '', 'gallery'],
    'section-event-settings': ['section-page', '', 'sponsors'],
    'section-calendar-sync': ['section-listing', '', '', 'listing-calendar-sync'],
    'section-google-calendar': ['section-listing', '', '', 'listing-calendar-sync'],
    'section-microsoft-calendar': ['section-listing', '', '', 'listing-calendar-sync'],
    // The FAQ is a row of the About card on the Event tab; the row opens itself on this address
    // (faqOpen in event-faq-editor.js).
    'section-faq': ['section-details', '', '', 'event-faq'],
  };
  // Sections folded behind "More options" on a first event. showSection() opens the fold when
  // something has to reach one of them.
  window.eventFoldedSections = EventEditConfig.eventFoldedSections;
  window.resolveEventSectionHash = function (hash, search) {
    var name = String(hash || '').replace('#', '');
    var alias = window.eventSectionAliases[name];
    var requested = new URLSearchParams(search || '').get('engagement');
    var tabs = ['fan_content', 'polls', 'feedback', 'carpool'];
    return {
      section: alias ? alias[0] : name,
      // The row of the Engagement tab to open; none unless the link names one.
      engagementTab: alias && alias[1] ? alias[1] : (tabs.includes(requested) ? requested : ''),
      // The row of Page content to open, and what to bring into view once the page is laid out.
      pageTab: alias && alias[2] ? alias[2] : '',
      focus: alias && alias[3] ? alias[3] : '',
    };
  };
  // event-section-aliases:end

  // The gallery's store lives outside the component so the Gallery section, the strip under the
  // flyer, the Save buttons and validateForm() all read the same uploads.
  const galleryStore = window.EsGallery.createStore({
    uploadUrl: EventEditConfig.galleryUploadUrl,
    fanPhotosUrl: EventEditConfig.galleryFanPhotosUrl,
    target: EventEditConfig.galleryTarget,
    eventHash: EventEditConfig.galleryEventHash,
    draftToken: EventEditConfig.galleryDraftToken,
    csrf: EventEditConfig.csrfTokenJson,
    max: EventEditConfig.galleryMaxImages,
    maxBytes: EventEditConfig.galleryMaxBytes,
    initialImages: EventEditConfig.galleryInitialImages,
    knownIds: EventEditConfig.galleryKnownIds,
    // A photo added, removed, moved or captioned. None of that goes through a field of the form
    // (the caption dialog is outside it), so the tab is marked here: marking only "unsaved" left
    // the bar reading "No unsaved changes" with photos waiting to be saved.
    onChange: function () {
      if (window.vueApp) {
        window.vueApp.isDirty = true;
        window.vueApp.markTabDirty('section-page');
      }
    },
  });

  window.app = createApp({
    // The FAQ row under About (event/partials/faq-editor).
    mixins: [faqEditorMixin],
    data() {
      return {
        event: {
          ...EventEditConfig.eventForPage,
          event_password: EventEditConfig.event_password,
          is_draft: EventEditConfig.is_draft,
          is_private: EventEditConfig.is_private,
          is_internal: EventEditConfig.is_internal,
          tickets_enabled: EventEditConfig.tickets_enabled,
          rsvp_enabled: EventEditConfig.rsvp_enabled,
          rsvp_limit: EventEditConfig.rsvp_limit,
          total_tickets_mode: EventEditConfig.total_tickets_mode,
          // A select bound to null renders blank, and decimal(13,3) serializes as the
          // string "15.000" which is not what a number input should start life holding.
          // A row that predates the column has no type, so it opens on the model's default
          // rather than on whichever option happens to be listed first.
          coupon_discount_type: EventEditConfig.coupon_discount_type,
          coupon_discount: EventEditConfig.coupon_discount,
          recurring_end_type: EventEditConfig.recurring_end_type,
          recurring_end_value: EventEditConfig.recurring_end_value,
          recurring_frequency: EventEditConfig.recurring_frequency,
          recurring_interval: EventEditConfig.recurring_interval,
          ask_phone: EventEditConfig.ask_phone,
          require_phone: EventEditConfig.require_phone,
          country_code_phone: EventEditConfig.country_code_phone,
          individual_tickets: EventEditConfig.individual_tickets,
          individual_ticket_fields: EventEditConfig.individual_ticket_fields,
          sell_after_start: EventEditConfig.sell_after_start,
          show_unavailable_tickets: EventEditConfig.show_unavailable_tickets,
          sponsor_mode: EventEditConfig.sponsor_mode,
          installments_enabled: EventEditConfig.installments_enabled,
          installment_count: EventEditConfig.installment_count,
          installment_final_days_before: EventEditConfig.installment_final_days_before,
          installment_min_order_amount: EventEditConfig.installment_min_order_amount,
          donations_enabled: EventEditConfig.donations_enabled,
          // Three boxes, always: the ones the owner left empty show the currency's suggestions.
          donation_amounts: EventEditConfig.donation_amounts,
          donation_custom: EventEditConfig.donation_custom,
          donation_line: EventEditConfig.donation_line,
          // Last, so it wins: the Tickets tab's fields as they were typed before a refused save
          // ($ticketFieldsTyped). An empty object on an ordinary load.
          ...EventEditConfig.ticketFieldsTyped, // typed
        },
        // What each gateway can do, keyed by payment_method, so the Payment tab gates on capability
        // instead of naming gateways. Bound through data() and read with Vue's own interpolation
        // rather than echoed into a v-show attribute, which would not survive the mount.
        gatewayCapabilities: EventEditConfig.gatewayCapabilities,
        initiallyHidden: EventEditConfig.initiallyHidden,
        // Lets the visibility description line follow the hovered/focused pill and fall
        // back to the selected one, so a locked Enterprise option still explains itself.
        hoveredVisibility: null,
        // Participants, Agenda and Engagement are folded away on a first event ($moreSectionAttrs).
        showMoreSections: EventEditConfig.showMoreSections,
        // Folded parts of the Event tab. Each starts open only when a refused save has an error inside it.
        aboutOpen: EventEditConfig.aboutOpen,
        flyerOpen: EventEditConfig.flyerOpen,
        // The Translation row under About: null where the event is not translated.
        translationOpen: EventEditConfig.translationOpen,
        translation: EventEditConfig.translation,
        showVenueContact: EventEditConfig.showVenueContact,
        showVenueMore: EventEditConfig.showVenueMore,
        // The tabs a refused save has errors on, and the tabs with changes not yet saved.
        sectionErrors: EventEditConfig.sectionErrors,
        sectionDirty: {},
        dirtyArmed: false,
        confirmingDiscard: false,
        tabLabels: EventEditConfig.tabLabels,
        calendarSummary: EventEditConfig.calendarSummary,
        aboutSummary: EventEditConfig.aboutSummary,
        fanContentPending: EventEditConfig.fanContentPending,
        eventIsSaved: EventEditConfig.eventIsSaved,
        // How the event is shown as SAVED. The save bar compares the choice on screen with it.
        savedVisibility: EventEditConfig.savedVisibility,
        savedVenueId: EventEditConfig.savedVenueId,
        // Set by the page's date helpers (updateScheduleTimePreview), which live outside Vue.
        whenLabel: '',
        categoryLabel: '',
        alsoListedOn: [],
        eventLink: EventEditConfig.eventLink,
        linkCopied: false,
        // "Tickets elsewhere" pressed before a link is typed: the one choice with nothing saved to
        // read it back from. Never posted.
        externalChosen: EventEditConfig.externalChosen,
        externalStash: null,
        sponsorFormOpen: EventEditConfig.sponsorFormOpen,
        memberMoreOpen: false,
        partDescOpen: {},
        partsImportError: '',
        sponsorFormError: EventEditConfig.sponsorFormError,
        engagementSettings: EventEditConfig.engagementSettings,
        engagementInherited: EventEditConfig.engagementInherited,
        savedSponsorCount: EventEditConfig.savedSponsorCount,
        // Add-ons go when tickets are switched off, with their pictures, where this schedule's
        // plan has them (EventRepo::saveEvent, $ticketExtrasAllowed).
        savedExternal: EventEditConfig.savedExternal,
        savedAddonCount: EventEditConfig.savedAddonCount,
        agendaImportOpen: false,
        agendaPromptOpen: false,
        ticketsTouched: false,
        // Ticket presets (App\Services\Ticketing\TicketPresets): the schedule's presets, the one the tab still
        // matches (presetLit, '' once it is edited by hand), the one the event was saved with, and,
        // for a team member the owner's switch binds, whether they pressed one (presetApply).
        presets: EventEditConfig.presets,
        presetLit: EventEditConfig.presetLit,
        presetSaved: EventEditConfig.presetSaved,
        presetApply: EventEditConfig.presetApply,
        presetLocked: EventEditConfig.presetLocked,
        presetFrozen: EventEditConfig.presetFrozen,
        presetStale: EventEditConfig.presetStale,
        presetEvent: EventEditConfig.presetEvent,
        presetWords: EventEditConfig.presetWords,
        presetCurrencyLocked: EventEditConfig.presetCurrencyLocked,
        presetApplying: false,
        // The owner pressed the preset the event has after it changed, which rebuilds its types.
        presetRebuilt: false,
        // The name of the last preset pressed, for the bar when its chip could not stay lit.
        presetPressed: '',
        presetEditedSince: false,
        // Set once the page has settled: what it does on load is not a hand edit.
        presetArmed: false,
        presetMethodNote: '',
        savePreset: { on: EventEditConfig.presetSaveOn, name: EventEditConfig.presetSaveName, isDefault: EventEditConfig.presetSaveDefault },
        // What is SAVED for tickets, for the save bar to compare the choice on screen against.
        savedTicketMode: EventEditConfig.savedTicketMode,
        savedTicketTypes: EventEditConfig.savedTicketTypes,
        // Ticket descriptions opened by hand, by the row's uid. Never posted.
        ticketDescOpen: {},
        // Which ticket types are open, by uid (the 2026-11 redesign folds the others to a line).
        // After a refused save every type starts open, so a message is never inside a folded one.
        ticketOpen: {},
        ticketsStartOpen: EventEditConfig.ticketsStartOpen,
        freeLabel: EventEditConfig.t.free,
        capacityTemplate: EventEditConfig.t.tickets_capacity_line,
        paymentLabels: EventEditConfig.paymentLabels,
        paymentWarning: EventEditConfig.paymentWarning,
        // Nothing connected at all: the Payment row says "Stripe not connected" in its own grey.
        paymentWarningIsStripe: EventEditConfig.paymentWarningIsStripe,
        // The Event tab is not shown to everyone who can open this form ($detailsShown).
        // An action that reloads the page was pressed while the form had unsaved changes.
        heldNotice: false,
        recentVenueIds: EventEditConfig.recentVenueIds,
        // The tabs a first event keeps behind "More options", by name.
        moreTabNames: '',
        // Inline in place of the alert() it used to be: says what is missing under the fields
        // themselves, so it is still on screen while they are being filled in.
        dateTimeError: '',
        // Which field the message is about, so the end-date one sits under the end-date row.
        dateTimeErrorField: '',
        isPro: EventEditConfig.isPro,
        savedIndividualTicketsSold: EventEditConfig.savedIndividualTicketsSold,
        // old() first: a refused save comes back on the choice that was on screen, where its
        // error is, not on the saved one.
        ticketMode: EventEditConfig.ticketMode,
        venues: EventEditConfig.venues,
        members: EventEditConfig.members,
        // This schedule's booking details about the participants already on the event, by their
        // encoded id: the Lineup row links to them (EventController, ParticipantDirectory).
        participantBookingLinks: EventEditConfig.participantBookingLinks,
        memberPickerSearchFrom: 15,
        memberComboQuery: '',
        memberComboOpen: false,
        memberComboActive: -1,
        venueType: EventEditConfig.venueType,
        memberType: EventEditConfig.memberType,
        venueName: EventEditConfig.venueName,
        venueEmail: EventEditConfig.venueEmail,
        venueAddress1: EventEditConfig.venueAddress1,
        venueCity: EventEditConfig.venueCity,
        venueState: EventEditConfig.venueState,
        venuePostalCode: EventEditConfig.venuePostalCode,
        venueCountryCode: EventEditConfig.venueCountryCode,
        venueWebsite: EventEditConfig.venueWebsite,
        venueSearchEmail: "",
        venueSearchResults: [],
        selectedVenue: EventEditConfig.selectedVenue,
        roleIsVenue: EventEditConfig.roleIsVenue,
        roleIsTalent: EventEditConfig.roleIsTalent,
        roleEncodedId: EventEditConfig.roleEncodedId,
        selectedMembers: EventEditConfig.selectedMembers,
        // "Keep them" on the copied-lineup notice (copiedLineupNotice). Saves nothing.
        copiedLineupKept: false,
        memberSearchResults: [],
        selectedMember: "",
        editMemberId: "",
        editMemberOriginalPhone: "",
        editMemberSnapshot: null,
        editMemberOriginalEmail: "",
        memberEmail: "",
        memberName: "",
        memberPhone: "",
        memberYoutubeUrl: "",
        showMemberTypeRadio: EventEditConfig.showMemberTypeRadio,
        showVenueAddressFields: false,
        isInPerson: false,
        isOnline: false,
        eventName: EventEditConfig.eventName,
        // What was typed into a save the server refused, or null on an ordinary load. mounted()
        // would otherwise put the saved name (or, on a new event, the schedule's) over it.
        refusedEventName: EventEditConfig.refusedEventName,
        startsAt: EventEditConfig.startsAt,
        currentDuration: EventEditConfig.currentDuration,
        // [{id, name, bands[]}] for the schedule's plans, computed in the Tickets tab markup
        // above - Blade has already executed that block by the time this line runs.
        // (Do NOT write the Blade directive name in a comment here: Blade compiles it wherever
        // it appears, including inside JS comments, and the view then dies on a parse error.)
        seatingPlanOptions: EventEditConfig.seatingPlanOptions,
        // The server's half of the paid-ticket paywall: this schedule cannot sell a priced row.
        // The other half, whether one exists, is ticketsNeedPro below. ?? because the tickets
        // section that sets it is not rendered for everyone who can open this form.
        cannotSellPaid: EventEditConfig.cannotSellPaid,
        paywallSeenUrl: EventEditConfig.paywallSeenUrl,
        paywallSeenSent: false,
        // Set by the paywall's save-then-checkout button: the save goes on to checkout.
        thenSubscribe: false,
        tickets: EventEditConfig.tickets.map((ticket, i) => ({
          uid: i,
          ...ticket,
          volume_discount: ticket.volume_discount && typeof ticket.volume_discount === 'object' ? ticket.volume_discount : null,
          max_per_order: ticket.max_per_order ?? null,
          seating_band: ticket.seating_band ?? '',
          is_pass: !!ticket.is_pass,
          pass_usage_type: ticket.pass_usage_type || 'per_occurrence',
          pass_max_uses: ticket.pass_max_uses ?? null,
          pass_valid_days: ticket.pass_valid_days ?? null,
          pass_scope: ticket.pass_scope || 'this_event',
          pass_allow_booking: !!ticket.pass_allow_booking,
          pass_seats_per_occurrence: ticket.pass_seats_per_occurrence ?? null,
          pass_cancel_cutoff_hours: ticket.pass_cancel_cutoff_hours ?? '',
          pass_late_cancel_policy: ticket.pass_late_cancel_policy || 'forfeit',
          pass_admits_per_event: ticket.pass_admits_per_event ?? 1,
          // typed_coverage: what a refused save was sent, which beats what is stored.
          pass_scope_group_id: (ticket.typed_coverage || EventEditConfig.ticketPassCoverage[ticket.id] || ticket.pass_coverage || {}).group || '',
          pass_event_ids: (ticket.typed_coverage || EventEditConfig.ticketPassCoverage[ticket.id] || ticket.pass_coverage || {}).events || [],
          custom_fields: ticket.custom_fields || {},
          sales_start_at_date: ticket.sales_start_at ? ticket.sales_start_at.substring(0, 10) : '',
          sales_start_at_time: ticket.sales_start_at ? ticket.sales_start_at.substring(11, 16) : '',
          sales_end_at_date: ticket.sales_end_at ? ticket.sales_end_at.substring(0, 10) : '',
          sales_end_at_time: ticket.sales_end_at ? ticket.sales_end_at.substring(11, 16) : '',

          // Raw value, never Intl.NumberFormat: the input below is type="number", and a
          // locale-formatted string ("25,00", "1,500.00") is not a valid floating-point
          // number, so the browser's value sanitization blanks the field - on load and
          // again on every re-render. parseFloat also drops the decimal(13,3) trailing
          // zeros MySQL returns. Same shape as the add-on prices further down.
          // undefined too: a new event's blank ticket has no price key at all, and parseFloat of
          // that is NaN, which a number input refuses with a console warning.
          price: (ticket.price === null || ticket.price === undefined || ticket.price === '') ? null : parseFloat(ticket.price)
        })),
        ticketUidCounter: EventEditConfig.ticketUidCounter,
        eventCustomFields: EventEditConfig.eventCustomFields,
        showExpireUnpaid: EventEditConfig.showExpireUnpaid,
        // A ticket type whose "+ Add Sales Dates" was pressed, by uid: open while it has no date yet.
        ticketSalesDatesOpen: {},
        isInvoiceNinjaPaymentLink: EventEditConfig.isInvoiceNinjaPaymentLink,
        // Which row of the Tickets tab is open; "tickets" means none.
        activeTicketTab: EventEditConfig.activeTicketTab,
        activeEngagementTab: (function() {
          // Deep-link support: the dashboard "Needs attention" list links here with
          // ?engagement=<tab> (plus #section-engagement, which the section nav already
          // opens on load) to land on the right Engagement sub-tab.
          // Read here, in data(), because the section script below strips the hash on load.
          return window.resolveEventSectionHash(window.location.hash, window.location.search).engagementTab;
        })(),
        // Which row of Page content is open; '' means none. A refused save opens the row its
        // message is in (or the sponsor form it brings back), and otherwise an old address names
        // one (#section-gallery, #section-event-settings).
        activePageTab: (function() {
          var onError = EventEditConfig.pageTabOnError;
          return onError || window.resolveEventSectionHash(window.location.hash, window.location.search).pageTab;
        })(),
        pageFlags: EventEditConfig.pageFlags,
        sponsorForm: EventEditConfig.sponsorForm,
        sponsorLogoPreview: null,
        sponsorLogoFile: null,
        editingSponsorIndex: -1,
        eventSponsorSortableInstance: null,
        eventSponsorFileCounter: 0,
        eventSponsors: EventEditConfig.eventSponsors,
        maxSponsors: EventEditConfig.maxSponsors,
        // PHP's max_file_uploads defaults to 20, and every unsaved sponsor adds one file input
        // to the same POST. Warn well before that so uploads can't be silently dropped.
        maxPendingSponsorUploads: 15,
        promoCodes: (() => {
          var pcs = EventEditConfig.promoCodesNow.map(pc => ({
            ...pc,
            value: pc.value ? parseFloat(pc.value) : pc.value,
            ticket_ids: pc.ticket_ids || [],
            is_active: pc.is_active ? true : false,
            expires_at_date: pc.expires_at ? pc.expires_at.substring(0, 10) : '',
            expires_at_time: pc.expires_at ? pc.expires_at.substring(11, 16) : '',
          }));
          // Not after a refused save: no codes then means the codes were taken off.
          if (pcs.length === 0 && ! EventEditConfig.ticketExtrasTyped) {
            var defaults = EventEditConfig.defaultPromoCodes;
            if (defaults.length > 0) {
              pcs = defaults.map(pc => ({
                id: null, code: pc.code || '', type: pc.type || 'percentage',
                value: pc.value ? parseFloat(pc.value) : null,
                max_uses: pc.max_uses || null, times_used: 0,
                expires_at_date: '', expires_at_time: '',
                is_active: pc.is_active ? true : true, ticket_ids: pc.ticket_ids || [],
              }));
            }
          }
          return pcs;
        })(),
        addons: EventEditConfig.addons.map((addon, i) => ({
          id: addon.id || null,
          _key: addon.id ? ('existing_' + addon.id) : ('init_' + i),
          type: addon.type || '',
          quantity: addon.quantity ?? null,
          max_per_order: addon.max_per_order ?? null,
          price: addon.price ?? null,
          description: addon.description || '',
          image_url: addon.image_url || null,
          url: addon.url || '',
          remove_image: !! addon.remove_image,
        })),
        formSubmitAttempted: false,
        isSaving: false,
        // A page that came back from a refused save holds what was typed, none of it saved.
        isDirty: EventEditConfig.isDirty,
        galleryStore: galleryStore,
        galleryFanPhotos: EventEditConfig.galleryFanPhotos,
        galleryUnsavedLabel: EventEditConfig.t.gallery_unsaved_event,
        galleryRecurringText: EventEditConfig.t.gallery_recurring_hint,
        galleryStripLabels: EventEditConfig.galleryStripLabels,
        galleryFinishingLabel: EventEditConfig.t.gallery_finishing,
        // Set while a Save waits for uploads to finish (validateForm()).
        galleryWaiting: false,
        soldLabel: EventEditConfig.t.sold_reserved,
        isRecurring: EventEditConfig.isRecurring,
        // Attendee change-notification UX (issue #94): confirm dialog on save when a key detail changed.
        registrantCount: EventEditConfig.registrantCount,
        interestedCount: EventEditConfig.interestedCount,
        scheduleHasEmailSettings: EventEditConfig.scheduleHasEmailSettings,
        attendeesNotifiedAt: EventEditConfig.attendeesNotifiedAt,
        notifyAttendees: false,
        notifyMessage: '',
        showNotifyModal: false,
        notifyConfirmed: false,
        showCancelModal: false,
        cancelMessage: '',
        isSubmittingCancel: false,
        isSubmittingRestore: false,
        origStartsAt: null,
        origDuration: null,
        origVenueId: null,
        origEventUrl: '',
        origIsOnline: false,
        origIsInPerson: false,
        passGroups: EventEditConfig.passGroups,
        passEvents: EventEditConfig.passEvents,
        passEventSearch: {},
        isMultiDay: EventEditConfig.isMultiDay,
        recurringIncludeDates: EventEditConfig.recurringIncludeDates,
        recurringExcludeDates: EventEditConfig.recurringExcludeDates,
        sendEmailToVenue: false,
        sendEmailToMembers: {},
        sendEmailToNewMember: false,
        sendSmsToVenue: false,
        sendSmsToMembers: {},
        sendSmsToNewMember: false,
        venuePhone: EventEditConfig.venuePhone,
        smsConfigured: EventEditConfig.smsConfigured,
        isHosted: EventEditConfig.isHosted,
        phoneInputInstances: {},
        eventParts: EventEditConfig.eventParts.map((part, i) => ({
          uid: i,
          id: part.id || '',
          name: part.name || '',
          description: part.description || '',
          start_time: part.start_time || '',
          end_time: part.end_time || '',
        })),
        partUidCounter: EventEditConfig.partUidCounter,
        parsingParts: false,
        parsedPartsPreview: [],
        showPartsPreview: false,
        showPartsTextInput: false,
        partsText: '',
        partsAiPrompt: EventEditConfig.partsAiPrompt,
        savePartsAiPromptDefault: false,
        // An agenda that has times opens showing them: starting from the schedule's last choice
        // opened such an event already set to remove them, which nobody had asked for.
        agendaShowTimes: EventEditConfig.agendaShowTimes,
        agendaShowDescription: true,
        saveAgendaImage: EventEditConfig.saveAgendaImage,
        agendaImageUrl: EventEditConfig.agendaImageUrl,
        agendaImageFullUrl: EventEditConfig.agendaImageFullUrl,
        partDragIndex: null,
        partDropTargetIndex: null,
        promoLinkBaseUrl: EventEditConfig.promoLinkBaseUrl,
        partEditors: {},
        polls: EventEditConfig.polls,
        eventExists: EventEditConfig.eventExists,
        pollSubmitting: false,
        pollMessage: '',
        pollError: '',
        pollLabelActive: EventEditConfig.t.poll_active,
        pollLabelClosed: EventEditConfig.t.poll_closed_status,
        pollLabelClose: EventEditConfig.t.close_poll,
        pollLabelReopen: EventEditConfig.t.reopen_poll,
      }
    },
    methods: {
      // The paywall's save-then-checkout button: the same save as the Save button, which then
      // goes on to checkout (then_subscribe). A save the form refuses stays on the page, and the
      // next Save carries on to checkout as asked.
      saveThenSubscribe() {
        if (this.isSaving) {
          return;
        }
        this.thenSubscribe = true;
        this.$nextTick(() => document.getElementById('edit-form').requestSubmit());
      },
      /** "Stalls (72 seats)" - the band select was names alone, so bands were priced blind. */
      bandOptionLabel(band) {
        const plan = this.selectedSeatingPlan;
        const count = plan && plan.bandCounts ? plan.bandCounts[band] : 0;

        return count
          ? band + ' (' + count + ' ' + EventEditConfig.t.seating_seats.toLowerCase() + ')'
          : band;
      },

      previewEventSponsorLogo(e) {
        var file = e.target.files[0];
        if (!file) {
          this.sponsorLogoPreview = null;
          this.sponsorLogoFile = null;
          return;
        }
        this.sponsorLogoFile = file;
        var reader = new FileReader();
        reader.onload = (ev) => { this.sponsorLogoPreview = ev.target.result; };
        reader.readAsDataURL(file);
      },
      addOrSaveEventSponsor() {
        var name = (this.sponsorForm.name || '').trim();
        var url = (this.sponsorForm.url || '').trim();
        var tier = this.sponsorForm.tier || '';

        if (this.editingSponsorIndex >= 0) {
          // Editing existing
          var sponsor = this.eventSponsors[this.editingSponsorIndex];
          sponsor.name = name;
          sponsor.url = url || null;
          sponsor.tier = tier;
          if (this.sponsorLogoFile) {
            sponsor.logo_url = this.sponsorLogoPreview;
            sponsor.newFile = this.sponsorLogoFile;
          }
          this.cancelEditEventSponsor();
        } else {
          // Adding new. A logo is what a sponsor is shown by: say so, where this used to do nothing.
          if (!this.sponsorLogoFile) {
            this.sponsorFormError = this.tabLabels.sponsor_needs_logo;
            return false;
          }
          if (this.eventSponsors.length >= this.maxSponsors) return false;
          this.eventSponsors.push({
            name: name,
            logo: '',
            logo_url: this.sponsorLogoPreview,
            url: url || null,
            tier: tier,
            newFile: this.sponsorLogoFile,
          });
          this.resetSponsorForm();
          this.sponsorFormOpen = false;
        }
        this.syncEventSponsorInputs();
        this.markTabDirty('section-page');

        return true;
      },
      editEventSponsor(index) {
        this.editingSponsorIndex = index;
        var sponsor = this.eventSponsors[index];
        this.sponsorForm.name = sponsor.name || '';
        this.sponsorForm.url = sponsor.url || '';
        this.sponsorForm.tier = sponsor.tier || '';
        this.sponsorLogoPreview = null;
        this.sponsorLogoFile = null;
        if (this.$refs.eventSponsorLogoInput) this.$refs.eventSponsorLogoInput.value = '';
      },
      removeEventSponsor(index) {
        if (this.editingSponsorIndex === index) {
          this.cancelEditEventSponsor();
        } else if (this.editingSponsorIndex > index) {
          this.editingSponsorIndex--;
        }
        this.eventSponsors.splice(index, 1);
        this.syncEventSponsorInputs();
      },
      cancelEditEventSponsor() {
        this.editingSponsorIndex = -1;
        this.resetSponsorForm();
      },
      resetSponsorForm() {
        this.sponsorFormError = '';
        this.sponsorForm = { name: '', url: '', tier: '' };
        this.sponsorLogoPreview = null;
        this.sponsorLogoFile = null;
        if (this.$refs.eventSponsorLogoInput) this.$refs.eventSponsorLogoInput.value = '';
      },
      syncEventSponsorInputs() {
        // Rebuild hidden file inputs for new/changed logos
        var container = document.getElementById('new-event-sponsor-inputs-container');
        if (!container) return;
        container.innerHTML = '';
        var existing = [];
        var newIdx = 0;
        this.eventSponsors.forEach((sponsor) => {
          if (sponsor.newFile) {
            var dt = new DataTransfer();
            dt.items.add(sponsor.newFile);
            var fileInput = document.createElement('input');
            fileInput.type = 'file';
            fileInput.name = 'event_sponsor_logos[' + newIdx + ']';
            fileInput.style.display = 'none';
            fileInput.files = dt.files;
            container.appendChild(fileInput);

            var nameInput = document.createElement('input');
            nameInput.type = 'hidden';
            nameInput.name = 'event_sponsor_names[' + newIdx + ']';
            nameInput.value = sponsor.name || '';
            container.appendChild(nameInput);

            var urlInput = document.createElement('input');
            urlInput.type = 'hidden';
            urlInput.name = 'event_sponsor_urls[' + newIdx + ']';
            urlInput.value = sponsor.url || '';
            container.appendChild(urlInput);

            var tierInput = document.createElement('input');
            tierInput.type = 'hidden';
            tierInput.name = 'event_sponsor_tiers[' + newIdx + ']';
            tierInput.value = sponsor.tier || '';
            container.appendChild(tierInput);
            newIdx++;
          } else {
            existing.push({ name: sponsor.name || '', logo: sponsor.logo || '', url: sponsor.url || null, tier: sponsor.tier || '' });
          }
        });
        // Update the hidden existing sponsors input via Vue data (bound in template)
      },
      initEventSponsorSortable() {
        var el = document.getElementById('event-sponsors-list');
        var rowAfter = null;
        if (el && typeof Sortable !== 'undefined') {
          if (this.eventSponsorSortableInstance) {
            this.eventSponsorSortableInstance.destroy();
          }
          this.eventSponsorSortableInstance = Sortable.create(el, {
            handle: '.drag-handle',
            animation: 150,
            ghostClass: 'opacity-50',
            onStart: (evt) => {
              rowAfter = evt.item.nextSibling;
            },
            onEnd: (evt) => {
              // The row goes back where Vue drew it, and Vue draws the new order from the list. Left
              // where it was dropped, it was moved a second time: the screen showed an order that
              // was neither the old one nor the one a save kept.
              evt.from.insertBefore(evt.item, rowAfter);
              // The one open in the form below is the same one wherever it goes.
              var editing = this.editingSponsorIndex >= 0 ? this.eventSponsors[this.editingSponsorIndex] : null;
              var item = this.eventSponsors.splice(evt.oldIndex, 1)[0];
              this.eventSponsors.splice(evt.newIndex, 0, item);
              this.editingSponsorIndex = editing ? this.eventSponsors.indexOf(editing) : -1;
              this.syncEventSponsorInputs();
            }
          });
        }
      },
      showBoostError() {
        alert(this.boostDynamicReason);
      },
      // The venue's three address buttons. The work stays in the page helpers; these exist so the
      // buttons are wired by the template that renders them (see the note beside the buttons).
      viewVenueMap() {
        viewMap();
      },
      validateVenueAddress() {
        onValidateClick();
      },
      acceptVenueAddress(event) {
        acceptAddress(event);
      },
      // A control whose `input` is followed at once by the `change` that carries its value.
      onlySearches(el) {
        return !! (el && el.hasAttribute && el.hasAttribute('data-no-dirty'));
      },
      saysItWithChange(el) {
        if (! el || ! el.tagName) {
          return false;
        }
        return el.tagName === 'SELECT' || (el.tagName === 'INPUT' && (el.type === 'checkbox' || el.type === 'radio'));
      },
      // A change anywhere in the form: remember which tab it was on.
      markDirty(el) {
        var section = el && el.closest ? el.closest('.section-content') : null;
        if (section && section.id) {
          this.sectionDirty[section.id] = true;
          this.clearTabError(section.id);
          this.notePresetEdit(section.id);
        }
        this.isDirty = true;
      },
      // Typed or pressed on the Tickets tab since the last preset was applied: a promo code, an
      // add-on, a description. Another chip would replace it, so it asks first (applyPreset()).
      notePresetEdit(sectionId) {
        if (sectionId === 'section-tickets' && ! this.presetApplying) {
          this.presetEditedSince = true;
        }
      },
      markTabDirty(sectionId) {
        if (! this.dirtyArmed) {
          return;
        }
        this.sectionDirty[sectionId] = true;
        this.clearTabError(sectionId);
        this.isDirty = true;
        this.notePresetEdit(sectionId);
      },
      // A tab a refused save pointed at stops being pointed at once something on it is changed.
      // The list was never emptied, so the bar read "Check: ..." for as long as the page was
      // open, which also kept every "Saving removes" line off it.
      clearTabError(sectionId) {
        var at = this.sectionErrors.indexOf(sectionId);
        if (at === -1) {
          return;
        }
        this.sectionErrors.splice(at, 1);
        document.querySelectorAll('.section-nav-link[data-section="' + sectionId + '"], .mobile-section-header[data-section="' + sectionId + '"]').forEach(function (tab) {
          tab.classList.remove('validation-error');
        });
      },
      goToTab(sectionId) {
        window.showEventSection(sectionId);
        // To the top of the form: on a first event the import band stands above it, and the top
        // of the page would leave the tab below the fold on a phone.
        const band = document.querySelector('.import-options');
        window.scrollTo({ top: band ? band.getBoundingClientRect().bottom + window.scrollY : 0 });
      },
      // Put the caret on one of the Event tab's fields.
      focusBasics(field) {
        this.$nextTick(() => {
          var el = null;
          if (field === 'name') {
            el = document.getElementById('event_name');
          } else if (field === 'date') {
            var date = document.getElementById('event_date');
            el = date && date._flatpickr && date._flatpickr.altInput ? date._flatpickr.altInput : date;
          }
          if (el) {
            el.focus();
            if (el.scrollIntoView) { el.scrollIntoView({ block: 'center' }); }
          }
        });
      },
      // The Translation row (EventTranslationEdits). A press fires no input event, so each says
      // itself that the tab changed.
      translationEdit(key) {
        var f = this.translation.fields[key];
        f.text = f.saved;
        f.action = '';
        f.editing = true;
        this.$nextTick(function () {
          var input = document.getElementById('translation_' + key);
          if (input) { input.focus(); }
        });
      },
      translationCancel(key) {
        var f = this.translation.fields[key];
        f.editing = false;
        f.text = f.saved;
      },
      translationKeep(key) {
        this.translation.fields[key].action = 'keep';
        this.markTabDirty('section-details');
      },
      translationAuto(key) {
        var f = this.translation.fields[key];
        f.editing = false;
        f.action = 'auto';
        this.markTabDirty('section-details');
      },
      translationUndo(key) {
        this.translation.fields[key].action = '';
      },
      // What Save sends for one field: its text (a correction), '' (back to automatic), or null
      // (nothing, which keeps whatever is stored).
      translationPost(key) {
        var f = this.translation.fields[key];
        if (f.action === 'auto') {
          return '';
        }
        if (f.editing) {
          var text = (f.text || '').trim();
          if (text === '') {
            return f.manual || f.saved ? '' : null;
          }
          // Opened and left as it was: an automatic translation is not made a person's by that.
          return text !== (f.saved || '').trim() || f.stale || f.basis ? f.text : null;
        }
        // A copy's corrections, carried as they stand.
        return f.basis && f.saved ? f.saved : null;
      },
      // A field the browser refuses the save over may be folded away; unfold what holds it.
      revealField(el) {
        if (! el || ! el.closest) { return; }
        if (el.closest('#event-about-body')) { this.aboutOpen = true; }
        if (el.closest('#event-translation-body')) { this.translationOpen = true; }
        if (el.closest('#event-faq-body')) { this.faqReveal(el); }
        // A row of the Tickets tab that is closed: open it. The ticket types themselves are
        // always showing ("tickets" is the name for no row open).
        var pane = el.closest('[data-ticket-pane]');
        if (pane) { this.activeTicketTab = pane.getAttribute('data-ticket-pane'); }
        // The same for a row of the Engagement tab, and of Page content.
        var row = el.closest('[data-engagement-pane]');
        if (row) { this.activeEngagementTab = row.getAttribute('data-engagement-pane'); }
        var pageRow = el.closest('[data-page-pane]');
        if (pageRow) { this.activePageTab = pageRow.getAttribute('data-page-pane'); }
      },
      copyEventLink() {
        var done = () => {
          this.linkCopied = true;
          setTimeout(() => { this.linkCopied = false; }, 2000);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(this.eventLink).then(done).catch(function () {});
        }
      },
      // The three tiles at the top of the Tickets tab, and "Not needed" (null). They set the
      // tab's own mode. A tile that is already on does nothing: switching off is "Not needed"
      // and nothing else, because off is not a small thing (below).
      // A team member's preset tile (event/partials/ticket-presets-team). Pressed, the server lays
      // the preset's tickets over the event's (EventRepo::saveEvent()); Custom, or the preset the
      // event already has, keeps what is stored.
      pickPreset(preset) {
        if (preset && ! preset.usable) {
          return;
        }
        var id = preset ? preset.id : '';
        if (this.presetFrozen && id !== this.presetLit) {
          return;
        }
        var apply = !! preset && (! this.eventIsSaved || id !== this.presetSaved);
        // The tile already pressed: nothing changes, and nothing is marked unsaved.
        if (id === this.presetLit && apply === this.presetApply) {
          return;
        }
        this.presetLit = id;
        this.presetApply = apply;
        this.markTabDirty('section-tickets');
      },
      // "Use Regular's current prices": the preset the event has, applied again after the owner
      // changed it.
      refreshPreset() {
        this.presetLit = this.presetSaved;
        this.presetApply = true;
        this.markTabDirty('section-tickets');
      },
      presetTileTitle(preset) {
        return this.presetStaleShown && preset.id === this.presetSaved
          ? this.presetWords.older.split(':preset').join(preset.label)
          : preset.label;
      },
      presetTileHelp(preset) {
        return this.presetStaleShown && preset.id === this.presetSaved
          ? this.presetWords.older_help.split(':event').join(this.presetEvent.types).split(':preset').join(preset.label).split(':now').join(preset.tile)
          : preset.tile;
      },
      // The owner's chip (event/partials/ticket-presets-chips): fill the tab from the preset, as
      // EventRepo::saveEvent() would apply it. Asks first when it would replace what was typed.
      applyPreset(preset) {
        var input = preset && preset.input;
        if (this.presetFrozen || ! input) {
          return;
        }
        // The chip the tab already stands on does nothing: pressed again it would rebuild every
        // ticket type as new. Unless the preset changed after the event was saved with it, when
        // pressing it is how the event takes the new prices (and the save bar says so).
        var refreshing = this.presetStale && preset.id === this.presetSaved;
        if (preset.id === this.presetLit && ! refreshing) {
          return;
        }
        if (((this.presetLit === '' && this.sectionDirty['section-tickets']) || this.presetEditedSince)
          && ! window.confirm(this.presetWords.replace_confirm.split(':preset').join(preset.label))) {
          return;
        }
        var self = this;
        var e = this.event;
        this.presetApplying = true;

        // The preset copied from the old single default never said how people sign up, and leaves
        // the tab's choice as it is.
        if (preset.kind_set !== false) {
          this.externalChosen = false;
          this.ticketMode = input.tickets_enabled ? 'tickets' : (input.rsvp_enabled ? 'rsvp' : 'external');
          e.rsvp_limit = input.rsvp_limit;
          // A link or a price left behind under "Tickets elsewhere" would still be shown to guests.
          e.registration_url = '';
          e.ticket_price = null;
          e.coupon_code = '';
          e.coupon_discount = null;
        }
        if (! this.presetCurrencyLocked) {
          e.ticket_currency_code = input.ticket_currency_code;
        }
        // A method this person's account does not offer stays as it is, and the tab says so.
        this.presetMethodNote = '';
        if (Object.prototype.hasOwnProperty.call(this.paymentLabels, input.payment_method)) {
          e.payment_method = input.payment_method;
        } else if (input.tickets_enabled) {
          this.presetMethodNote = this.presetWords.method_fallback.split(':preset').join(preset.label).split(':method').join(preset.payment_label);
        }
        e.payment_instructions = input.payment_instructions || '';
        e.ticket_notes = input.ticket_notes;
        // These two are markdown editors (EasyMDE, resources/js/app.js), which keep their own text and
        // write it back into the field on submit: the model alone would leave the old preset's
        // instructions on screen and in the save.
        ['payment_instructions', 'ticket_notes'].forEach(function (id) {
          var field = document.getElementById(id);
          if (field && field._easyMDE) {
            field._easyMDE.value(e[id] || '');
          }
        });
        ['ask_phone', 'require_phone', 'country_code_phone', 'individual_tickets', 'individual_ticket_fields', 'sell_after_start', 'show_unavailable_tickets', 'installments_enabled', 'donations_enabled', 'donation_custom'].forEach(function (field) {
          e[field] = !! input[field];
        });
        // The preset's donation ask, in the three boxes the Checkout row draws.
        e.donation_amounts = [0, 1, 2].map(function (i) { var a = (input.donation_amounts || [])[i]; return a === undefined || a === null ? '' : String(a); });
        e.donation_line = input.donation_line || null;
        ['installment_count', 'installment_final_days_before', 'installment_min_order_amount', 'terms_url', 'total_tickets_mode'].forEach(function (field) {
          e[field] = input[field];
        });
        e.expire_unpaid_tickets = input.expire_unpaid_tickets || 0;
        this.showExpireUnpaid = (parseInt(input.expire_unpaid_tickets, 10) || 0) > 0;
        try {
          this.eventCustomFields = JSON.parse(input.custom_fields) || {};
        } catch (err) {
          this.eventCustomFields = {};
        }
        // A seating plan maps the types a preset replaces (a copy of an event that had one), and is
        // cleared as the server clears it (TicketPreset::toEventInput()).
        if (Object.prototype.hasOwnProperty.call(input, 'seating_plan_id')) {
          e.seating_plan_id = input.seating_plan_id || '';
        }
        if (input.tickets_enabled) {
          document.querySelectorAll('.datepicker-ticket-sales-start, .datepicker-ticket-sales-end').forEach(function (field) {
            if (field._flatpickr) { field._flatpickr.destroy(); }
          });
          this.tickets = [];
          (input.tickets || []).forEach(function (row) {
            self.addTicket();
            var ticket = self.tickets[self.tickets.length - 1];
            ticket.type = row.type || '';
            ticket.price = row.price === null || row.price === undefined || row.price === '' ? null : parseFloat(row.price);
            ticket.quantity = row.quantity || null;
            ticket.description = row.description || '';
            ticket.max_per_order = row.max_per_order || null;
            try { ticket.custom_fields = JSON.parse(row.custom_fields || '{}') || {}; } catch (err) { ticket.custom_fields = {}; }
            try { ticket.volume_discount = row.volume_discount ? JSON.parse(row.volume_discount) : null; } catch (err) { ticket.volume_discount = null; }
          });
          this.promoCodes = (input.promo_codes || []).map(function (code) {
            return {
              id: null, code: code.code || '', type: code.type || 'percentage',
              value: code.value ? parseFloat(code.value) : null, max_uses: code.max_uses || null, times_used: 0,
              expires_at_date: '', expires_at_time: '', is_active: !! code.is_active, ticket_ids: [],
            };
          });
          this.addons = (input.addons || []).map(function (addon, i) {
            return {
              id: null, _key: 'preset_' + Date.now() + '_' + i, type: addon.type || '', quantity: addon.quantity ?? null,
              max_per_order: addon.max_per_order ?? null, price: addon.price ?? null, description: addon.description || '',
              image_url: null, url: addon.url || '', remove_image: false,
            };
          });
        }
        // A method the account could not take was left as it was, so the tab is not the preset.
        this.presetLit = this.presetMethodNote ? '' : preset.id;
        this.presetRebuilt = this.presetRebuilt || (this.eventIsSaved && this.savedTicketTypes > 0 && !! input.tickets_enabled);
        this.presetPressed = preset.label;
        this.ticketsTouched = true;
        this.markTabDirty('section-tickets');
        // Pressed again to take the preset as it is now: the tab matches it, and the note goes.
        this.presetStale = false;
        this.$nextTick(function () {
          self.presetApplying = false;
          self.presetEditedSince = false;
        });
      },
      chooseTickets(choice) {
        var was = this.ticketChoice;
        if (choice === was) {
          return;
        }
        // Saving with tickets off removes the event's ticket types (EventRepo::saveEvent), and
        // changing how sign-up works under people who have already signed up is not something to
        // do by a slip of the finger. Ask, when anybody has.
        if ((was === 'tickets' || was === 'rsvp') && this.registrantCount > 0 && ! window.confirm(this.tabLabels.signups_confirm)) {
          return;
        }
        var e = this.event;
        if (was === 'external') {
          // Kept aside, so pressing the tile again brings them back.
          this.externalStash = { registration_url: e.registration_url, ticket_price: e.ticket_price, coupon_code: e.coupon_code, coupon_discount: e.coupon_discount };
          // The other choices send these along from hidden fields the browser does not check, so
          // one left half-typed here ("not a link") goes back to what the event was saved with:
          // nobody could see it there to fix it. The tile brings what was typed back.
          if (choice) {
            var saved = this.savedExternal;
            document.querySelectorAll('#section-tickets fieldset.event-fieldset [name]').forEach(function (field) {
              if (Object.prototype.hasOwnProperty.call(saved, field.name) && ! field.checkValidity()) {
                e[field.name] = saved[field.name];
              }
            });
          }
        }
        this.externalChosen = choice === 'external';
        if (choice === 'tickets' || choice === 'rsvp') {
          this.ticketMode = choice;
        } else {
          this.ticketMode = 'external';
          if (choice === 'external' && this.externalStash) {
            Object.assign(e, this.externalStash);
          } else if (! choice) {
            // Off means off: a link or a price left behind would still be shown to guests.
            e.registration_url = '';
            e.ticket_price = null;
            e.coupon_code = '';
            e.coupon_discount = null;
          }
        }
        this.ticketsTouched = true;
        this.sectionDirty['section-tickets'] = true;
        this.isDirty = true;
        var selector = { tickets: '#section-tickets [name="tickets[0][price]"]', external: '#registration_url', rsvp: '#rsvp_limit' }[choice];
        if (selector) {
          this.$nextTick(function () {
            var field = document.querySelector(selector);
            if (field) { field.focus({ preventScroll: true }); }
          });
        }
      },
      // An action that reloads the page (approving a fan photo, removing a carpool offer, a calendar
      // sync) would take the form's unsaved changes with it. While there are any, it waits, and the
      // save bar says why.
      holdAction() {
        this.heldNotice = true;
        clearTimeout(this._heldTimer);
        this._heldTimer = setTimeout(() => { this.heldNotice = false; }, 5000);
      },
      // Enter in the name of an event with no date yet goes on to the date. It used to submit the
      // form, and the first reply a new organizer got was a date error.
      onNameEnter(e) {
        var date = document.getElementById('event_date');
        if (date && ! date.value) {
          e.preventDefault();
          this.focusBasics('date');
        }
      },
      toggleTicketRow(tab) {
        this.activeTicketTab = this.activeTicketTab === tab ? 'tickets' : tab;
      },
      // A row of Page content. Opening Sponsors closes the tall Gallery above it, and a browser
      // without scroll anchoring then leaves the row that was pressed off the screen.
      togglePageRow(tab, e) {
        this.activePageTab = this.activePageTab === tab ? '' : tab;
        var button = e && e.currentTarget;
        if (this.activePageTab && button && button.scrollIntoView) {
          this.$nextTick(() => { button.scrollIntoView({ block: 'nearest' }); });
        }
      },
      ticketIsOpen(ticket, index) {
        // `in`, not hasOwnProperty: Vue tracks a key being added only through `in` (its has trap),
        // so with hasOwnProperty the first open of a folded type changed the state and redrew
        // nothing, and the card stayed shut.
        if (ticket.uid in this.ticketOpen) {
          return this.ticketOpen[ticket.uid];
        }
        return this.ticketsStartOpen || index === 0 || ! ticket.type;
      },
      toggleTicketCard(ticket, index) {
        this.ticketOpen[ticket.uid] = ! this.ticketIsOpen(ticket, index);
      },
      openTicketCard(ticket) {
        this.ticketOpen[ticket.uid] = true;
      },
      ticketMoney(amount) {
        try {
          return new Intl.NumberFormat(document.documentElement.lang || undefined, { style: 'currency', currency: this.event.ticket_currency_code || 'USD', maximumFractionDigits: amount % 1 ? 2 : 0 }).format(amount);
        } catch (e) {
          return String(amount);
        }
      },
      ticketHeadMeta(ticket) {
        var price = parseFloat(ticket.price);
        var parts = [price > 0 ? this.ticketMoney(price) : this.freeLabel];
        var qty = parseInt(ticket.quantity, 10);
        if (qty > 0) { parts.push(String(qty)); }
        return parts.join(' · ');
      },
      openTicketDescription(ticket) {
        this.ticketDescOpen[ticket.uid] = true;
      },
      // A type's sales dates show when it has one, or once "+ Add Sales Dates" was pressed.
      ticketShowsSalesDates(ticket) {
        return !! (ticket.sales_start_at_date || ticket.sales_end_at_date || this.ticketSalesDatesOpen[ticket.uid]);
      },
      // Focus goes to the box, not the start date: the date picker opens on focus, which would pop
      // a calendar up for somebody who only wants an end date.
      openTicketSalesDates(ticket) {
        this.ticketSalesDatesOpen[ticket.uid] = true;
        this.$nextTick(() => {
          var box = document.querySelector('[data-sales-dates-box="' + ticket.uid + '"]');
          if (box) { box.focus({ preventScroll: true }); }
        });
      },
      // Empties this type's two dates, in the pickers too: cleared in the data alone, the old date
      // stayed on screen while an empty one was posted. Focus goes back to the link.
      removeTicketSalesDates(ticket, index) {
        ['.datepicker-ticket-sales-start', '.datepicker-ticket-sales-end'].forEach(function (selector) {
          document.querySelectorAll(selector).forEach(function (input) {
            if (input.getAttribute('data-ticket-index') == index && input._flatpickr) { input._flatpickr.clear(); }
          });
        });
        ticket.sales_start_at_date = '';
        ticket.sales_start_at_time = '';
        ticket.sales_end_at_date = '';
        ticket.sales_end_at_time = '';
        this.ticketSalesDatesOpen[ticket.uid] = false;
        this.markTabDirty('section-tickets');
        this.$nextTick(() => {
          var link = document.querySelector('[data-sales-dates-link="' + ticket.uid + '"]');
          if (link) { link.focus(); }
        });
      },
      // MoneyUtils::format() in the browser: the currency's decimals, a ',' between thousands, a
      // whole amount without '.00', and the symbol in front or the code after.
      formatMoney(amount, currency) {
        var rules = this.tabLabels.money;
        var code = String(currency || 'USD').toUpperCase();
        var decimals = rules.zero_decimal.indexOf(code) === -1 ? 2 : 0;
        var parts = (parseFloat(amount) || 0).toFixed(decimals).split('.');
        var number = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (parts[1] && parts[1] !== '00' ? '.' + parts[1] : '');
        return rules.symbols[code] ? rules.symbols[code] + number : number + ' ' + (rules.codes[code] || code);
      },
      // tickets.sold is a JSON map of date to count.
      soldCount(ticket) {
        if (! ticket || ! ticket.sold) { return 0; }
        try {
          var map = typeof ticket.sold === 'string' ? JSON.parse(ticket.sold) : ticket.sold;
          return Object.values(map || {}).reduce(function (n, v) { return n + (parseInt(v, 10) || 0); }, 0);
        } catch (e) {
          return 0;
        }
      },
      // Cancel. With nothing changed it leaves at once; otherwise the bar asks first, because
      // leaving through Cancel skips the browser's own "unsaved changes" warning.
      cancelEdit() {
        if (this.isDirty) {
          this.confirmingDiscard = true;
          return;
        }
        this.discardAndLeave();
      },
      discardAndLeave() {
        document.getElementById('event-cancel-real').click();
      },
      // Read what the tab summaries need from fields that are not Vue's.
      readPlainFields() {
        var category = document.getElementById('category_id');
        this.categoryLabel = category && category.value ? category.options[category.selectedIndex].text.trim() : '';
        this.alsoListedOn = Array.prototype.map.call(document.querySelectorAll('input[name="curators[]"]:checked'), function (box) {
          var label = document.querySelector('label[for="' + box.id + '"]');
          return label ? label.textContent.trim() : '';
        }).filter(Boolean);
        var short = document.getElementById('short_description');
        if (short && short.value.trim()) {
          this.aboutSummary = short.value.trim();
        }
        // The originals as they read now, for the save bar's word about corrections they move
        // away from (translationStays). The description is a markdown editor with its own text.
        if (this.translation) {
          var originals = { name: 'event_name', short_description: 'short_description', description: 'description' };
          Object.keys(originals).forEach((key) => {
            var input = document.getElementById(originals[key]);
            if (input && this.translation.fields[key]) {
              this.translation.fields[key].current = input._easyMDE ? input._easyMDE.value() : input.value;
            }
          });
        }
      },
      // Unfold the venue's contact fields, where matching a venue by email or phone happens. The
      // phone widget measures itself when it is set up, and it was set up while folded.
      openVenueContact() {
        this.showVenueContact = true;
        this.$nextTick(() => {
          this.destroyPhoneInput('venue_phone_input');
          this.initPhoneInput('venue_phone_input', (number) => { this.venuePhone = number; }, this.venuePhone);
          var email = document.getElementById('venue_email');
          if (email) { email.focus(); }
        });
      },
      openVenueMore() {
        this.showVenueMore = true;
        this.$nextTick(() => {
          if (document.getElementById('venue_country_code_tel')) {
            if (typeof window.destroyCountryInput === 'function') {
              window.destroyCountryInput('venue_country_code');
            }
            window.initCountryInput('venue_country_code', this.venueCountryCode);
            this.bindVenueCountryChange();
          }
        });
      },
      clearSelectedVenue() {
        this.selectedVenue = "";
      },
      editSelectedVenue() {
        this.showVenueAddressFields = true;
        // An existing venue's details are all shown: folding away an email it already has would
        // hide the one thing being checked.
        this.showVenueContact = true;
        this.showVenueMore = true;

        this.$nextTick(() => {
            if (typeof window.destroyCountryInput === 'function') {
                window.destroyCountryInput('venue_country_code');
            }
            var ci = window.initCountryInput('venue_country_code', this.venueCountryCode);
            if (ci) ci.setCountry(this.venueCountryCode);
            this.bindVenueCountryChange();
        });
      },
      updateSelectedVenue() {
        this.showVenueAddressFields = false;
      },
      bindVenueCountryChange() {
        var hidden = document.getElementById('venue_country_code');
        if (!hidden || hidden.dataset.vueBound === '1') return;
        hidden.addEventListener('change', () => {
          this.venueCountryCode = hidden.value;
        });
        hidden.dataset.vueBound = '1';
      },
      searchVenues() {
        if (! this.venueEmail) {
          return;
        }

        const emailInput = document.getElementById('venue_email');
        
        if (!emailInput.checkValidity()) {
          emailInput.reportValidity();
          return;
        }

        fetch(`${EventEditConfig.searchRolesUrl}?type=venue&search=${encodeURIComponent(this.venueEmail)}`, {
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
          }
        })
        .then(response => {
          if (!response.ok) throw new Error('Request failed');
          return response.json();
        })
        .then(data => {
          this.venueSearchResults = data;
        })
        .catch(error => {
          console.error('Error searching venues:', error);
        });
      },
      searchVenueByPhone() {
        if (!this.venuePhone || this.venuePhone.length < 8) {
          return;
        }

        fetch(`${EventEditConfig.searchRolesUrl}?type=venue&search=${encodeURIComponent(this.venuePhone)}`, {
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
          }
        })
        .then(response => {
          if (!response.ok) throw new Error('Request failed');
          return response.json();
        })
        .then(data => {
          this.venueSearchResults = data;
        })
        .catch(error => {
          console.error('Error searching venues:', error);
        });
      },
      selectVenue(venue) {
        this.selectedVenue = venue;
        this.venueName = venue.name;
        this.venueEmail = venue.email;
        this.venuePhone = venue.phone || '';
        this.venueAddress1 = venue.address1;
        this.venueCity = venue.city;
        this.venueState = venue.state;
        this.venuePostalCode = venue.postal_code;
        this.venueCountryCode = venue.country_code;
        this.venueWebsite = venue.website;
      },
      setFocusBasedOnVenueType() {
        this.$nextTick(() => {
          if (this.venueType === 'create_new') {
            const venueNameInput = document.getElementById('venue_name');
            if (venueNameInput) {
              venueNameInput.focus();
            }
          }
        });
      },
      showAddressFields() {
        return (this.venueType === 'use_existing' && this.selectedVenue && ! this.selectedVenue.user_id) 
            || this.venueType === 'create_new';
      },
      searchMembers() {
        if (! this.memberEmail) {
          return;
        }

        const emailInput = document.getElementById('member_email');

        if (!emailInput.checkValidity()) {
          emailInput.reportValidity();
          return;
        }

        this.searchMember(this.memberEmail);
      },
      searchByPhone() {
        if (!this.memberPhone || this.memberPhone.length < 8) {
          return;
        }

        this.searchMember(this.memberPhone);
      },
      searchMember(search) {
        fetch(`${EventEditConfig.searchRolesUrl}?type=member&search=${encodeURIComponent(search)}`, {
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
          }
        })
        .then(response => {
          if (!response.ok) throw new Error('Request failed');
          return response.json();
        })
        .then(data => {
          this.memberSearchResults = data;
        })
        .catch(error => {
          console.error('Error searching members:', error);
        });
      },
      selectMember(member) {
        if (! this.selectedMembers.some(m => m.id === member.id)) {
          this.selectedMembers.push(member);
          if (!member.user_id) {
            if (member.email) {
              this.sendEmailToMembers[member.email] = false;
            } else if (member.phone) {
              this.sendSmsToMembers[member.phone] = false;
            }
          }
        }
        this.memberSearchResults = [];
        this.memberEmail = "";
        this.memberName = "";
        this.memberPhone = "";
        this.memberYoutubeUrl = "";
        this.sendEmailToNewMember = false;
        this.sendSmsToNewMember = false;
        this.clearNewMemberPhone();
        this.memberMoreOpen = false;
        this.showMemberTypeRadio = false;
      },
      removeMember(member) {
        if (this.roleIsTalent && member.id === this.roleEncodedId) {
          return;
        }
        if (this.editMemberId === member.id) {
          this.destroyPhoneInput('edit_member_phone_' + member.id);
          this.editMemberId = "";
        }
        this.selectedMembers = this.selectedMembers.filter(m => m.id !== member.id);
        // Remove from sendEmailToMembers/sendSmsToMembers
        if (member.email && this.sendEmailToMembers[member.email] !== undefined) {
          delete this.sendEmailToMembers[member.email];
        }
        if (member.phone && this.sendSmsToMembers[member.phone] !== undefined) {
          delete this.sendSmsToMembers[member.phone];
        }
        if (this.selectedMembers.length === 0) {
          this.showMemberTypeRadio = true;
        }
      },
      migrateEditedMemberPreferences() {
        var editedMember = this.selectedMembers.find(m => m.id === this.editMemberId);
        if (!editedMember) return;
        if (this.editMemberOriginalPhone && editedMember.phone !== this.editMemberOriginalPhone) {
          if (this.sendSmsToMembers[this.editMemberOriginalPhone] !== undefined) {
            if (editedMember.phone) {
              this.sendSmsToMembers[editedMember.phone] = this.sendSmsToMembers[this.editMemberOriginalPhone];
            }
            delete this.sendSmsToMembers[this.editMemberOriginalPhone];
          }
        }
        if (this.editMemberOriginalEmail && editedMember.email !== this.editMemberOriginalEmail) {
          if (this.sendEmailToMembers[this.editMemberOriginalEmail] !== undefined) {
            if (editedMember.email) {
              this.sendEmailToMembers[editedMember.email] = this.sendEmailToMembers[this.editMemberOriginalEmail];
            }
            delete this.sendEmailToMembers[this.editMemberOriginalEmail];
          }
        }
      },
      editMember(member) {
        if (member) {
          if (this.editMemberId && this.editMemberId !== member.id) {
            this.closeMemberEdit();
          }
          // The add form closes for the edit, unless something is typed into it: that stays, and
          // Save still adds it.
          if (! this.pendingMember) {
            this.showMemberTypeRadio = false;
          }
          this.editMemberId = member.id;
          this.editMemberSnapshot = { name: member.name, email: member.email, phone: member.phone, youtube_url: member.youtube_url };
          this.editMemberOriginalPhone = member.phone || "";
          this.editMemberOriginalEmail = member.email || "";
          this.$nextTick(() => {
            const memberNameInput = document.getElementById(`edit_member_name_${member.id}`);
            if (memberNameInput) {
              memberNameInput.focus();
            }
            var editPhoneId = 'edit_member_phone_' + member.id;
            var memberData = this.selectedMembers.find(m => m.id === member.id);
            this.initPhoneInput(editPhoneId, (number) => { memberData.phone = number; }, memberData.phone);
          });
        } else {
           const memberNameInput = document.getElementById(`edit_member_name_${this.editMemberId}`);
           if (memberNameInput && !memberNameInput.checkValidity()) {
            memberNameInput.reportValidity();
            return;
          }

          const emailInput = document.getElementById(`edit_member_email_${this.editMemberId}`);
          if (emailInput && emailInput.value && !emailInput.checkValidity()) {
            emailInput.reportValidity();
            return;
          }

          const youtubeInput = document.getElementById(`edit_member_youtube_url_${this.editMemberId}`);
          if (youtubeInput && youtubeInput.value && !youtubeInput.checkValidity()) {
            youtubeInput.reportValidity();
            return;
          }

          this.closeMemberEdit();
        }
      },
      // Close the row being edited, keeping what was typed. A name left empty goes back to what it
      // was: the field is only required while its row is open, so an empty one could be posted by
      // pressing another row's Edit.
      closeMemberEdit() {
        var member = this.selectedMembers.find(m => m.id === this.editMemberId);
        if (member && ! (member.name || '').trim() && this.editMemberSnapshot) {
          member.name = this.editMemberSnapshot.name;
        }
        this.migrateEditedMemberPreferences();
        this.destroyPhoneInput('edit_member_phone_' + this.editMemberId);
        this.editMemberId = "";
        this.editMemberSnapshot = null;
      },
      // Leave the row being edited as it was before Edit was pressed.
      cancelEditMember() {
        var member = this.selectedMembers.find(m => m.id === this.editMemberId);
        if (member && this.editMemberSnapshot) {
          Object.assign(member, this.editMemberSnapshot);
        }
        this.destroyPhoneInput('edit_member_phone_' + this.editMemberId);
        this.editMemberId = "";
        this.editMemberSnapshot = null;
      },
      isBookingKey(id) {
        return typeof id === 'string' && id.indexOf(EventEditConfig.pickerKeyPrefix) === 0;
      },
      memberComboMove(step) {
        const count = this.memberComboShown.length;
        if (! count) {
          return;
        }
        this.memberComboOpen = true;
        this.memberComboActive = (this.memberComboActive + step + count) % count;
      },
      // Typing highlights the first match, so Enter takes what is shown highlighted; an empty
      // box highlights nothing.
      memberComboInput() {
        this.memberComboOpen = true;
        this.memberComboActive = (this.memberComboQuery || '').trim() && this.memberComboShown.length ? 0 : -1;
      },
      // Enter adds only the highlighted schedule: in an empty box, or after Escape, it adds nothing.
      memberComboEnter() {
        if (this.memberComboOpen && this.memberComboActive >= 0) {
          this.memberComboPick();
        }
      },
      memberComboEscape() {
        if (this.memberComboOpen) {
          this.memberComboOpen = false;
        } else {
          this.memberComboQuery = '';
        }
        this.memberComboActive = -1;
      },
      // Taken on the explicit choice (a click or Enter), never on the box's input.
      memberComboPick(member) {
        const chosen = member || this.memberComboShown[this.memberComboActive];
        if (! chosen) {
          return;
        }
        this.selectedMember = chosen;
        this.addExistingMember();
        this.memberComboQuery = '';
        this.memberComboActive = -1;
        this.memberComboOpen = false;
      },
      addExistingMember() {
        if (this.selectedMember && !this.selectedMembers.some(m => m.id === this.selectedMember.id)) {
          this.selectedMembers.push(this.selectedMember);
          // Initialize sendEmailToMembers/sendSmsToMembers for selected member
          if (!this.selectedMember.user_id) {
            if (this.selectedMember.email) {
              this.sendEmailToMembers[this.selectedMember.email] = false;
            } else if (this.selectedMember.phone) {
              this.sendSmsToMembers[this.selectedMember.phone] = false;
            }
          }
          this.$nextTick(() => {
            this.selectedMember = "";
          });
          this.showMemberTypeRadio = false;
        }
      },
      addMember() {
        // Check if name is empty (since we can't use HTML required attribute)
        if (!this.memberName.trim()) {
          const nameInput = document.getElementById('member_name');
          nameInput.focus();
          return false;
        }

        const nameInput = document.getElementById('member_name');
        if (!nameInput.checkValidity()) {
          nameInput.reportValidity();
          return false;
        }

        const emailInput = document.getElementById('member_email');    
        if (!emailInput.checkValidity()) {
          emailInput.reportValidity();
          return false;
        }

        const youtubeInput = document.getElementById('member_youtube_url');
        if (youtubeInput && youtubeInput.value && !youtubeInput.checkValidity()) {
          youtubeInput.reportValidity();
          return false;
        }

        const newMember = {
          id: 'new_' + Date.now(),
          name: this.memberName,
          email: this.memberEmail,
          phone: this.memberPhone,
          youtube_url: this.memberYoutubeUrl,
        };

        this.selectedMembers.push(newMember);
        // Initialize sendEmailToMembers/sendSmsToMembers for new member using the checkbox value
        if (newMember.email) {
          this.sendEmailToMembers[newMember.email] = this.sendEmailToNewMember;
        } else if (newMember.phone) {
          this.sendSmsToMembers[newMember.phone] = this.sendSmsToNewMember;
        }
        this.memberSearchResults = [];
        this.memberName = "";
        this.memberEmail = "";
        this.memberPhone = "";
        this.memberYoutubeUrl = "";
        this.sendEmailToNewMember = false;
        this.sendSmsToNewMember = false;
        this.clearNewMemberPhone();
        this.memberMoreOpen = false;
        this.showMemberTypeRadio = false;
        this.markTabDirty('section-participants');

        return true;
      },
      // The add form's phone field is wired once and kept (it sits under v-show): emptied, never
      // destroyed. Destroying and rewiring it per state is how it came to be unwired in three.
      clearNewMemberPhone() {
        var instance = this.phoneInputInstances['member_phone_input'];
        if (instance) {
          instance.iti.setNumber('');
        }
        this.memberPhone = "";
      },

      setFocusBasedOnMemberType() {
        this.$nextTick(() => {
          if (this.memberType === 'create_new') {
            const nameInput = document.getElementById('member_name');
            if (nameInput) {
              nameInput.focus();
            }
          }
        });
      },
      cancelAddMember() {
        this.memberName = "";
        this.memberEmail = "";
        this.memberYoutubeUrl = "";
        this.memberSearchResults = [];
        this.sendEmailToNewMember = false;
        this.sendSmsToNewMember = false;
        this.clearNewMemberPhone();
        this.memberMoreOpen = false;
        this.showMemberTypeRadio = false;
      },
      showAddMemberForm() {
        if (this.editMemberId) {
          this.closeMemberEdit();
        }
        this.showMemberTypeRadio = true;
        if (this.filteredMembers.length === 0) {
          this.memberType = 'create_new';
        }
        this.setFocusBasedOnMemberType();
      },
      initPhoneInput(inputId, callback, initialValue) {
        var input = document.getElementById(inputId);
        if (!input || this.phoneInputInstances[inputId]) return;
        var iti = window.intlTelInput(input, {
          utilsScript: EventEditConfig.utilsScript,
          initialCountry: EventEditConfig.initialCountry,
          separateDialCode: true,
          strictMode: true,
          nationalMode: false,
          autoPlaceholder: 'off',
        });
        var wrapper = input.closest('.iti');
        if (wrapper) {
          wrapper.style.setProperty('display', 'block', 'important');
          wrapper.style.setProperty('width', '100%', 'important');
        }
        if (initialValue) {
          iti.setNumber(initialValue);
        }
        var updateFn = function() {
          callback(iti.getNumber() || '');
        };
        input.addEventListener('change', updateFn);
        input.addEventListener('input', updateFn);
        input.addEventListener('countrychange', updateFn);
        this.phoneInputInstances[inputId] = { iti: iti, updateFn: updateFn };
      },
      destroyPhoneInput(inputId) {
        var instance = this.phoneInputInstances[inputId];
        if (instance) {
          var input = document.getElementById(inputId);
          if (input && instance.updateFn) {
            input.removeEventListener('change', instance.updateFn);
            input.removeEventListener('input', instance.updateFn);
            input.removeEventListener('countrychange', instance.updateFn);
          }
          instance.iti.destroy();
          delete this.phoneInputInstances[inputId];
        }
      },
      clearEventUrl() {
        this.event.event_url = "";
      },
      addPart() {
        const newPart = { uid: this.partUidCounter++, id: '', name: '', description: '', start_time: '', end_time: '' };
        this.eventParts.push(newPart);
        this.initPartEditor(newPart);
      },
      removePart(index) {
        const part = this.eventParts[index];
        this.destroyPartEditor(part);
        this.eventParts.splice(index, 1);
      },
      formatPartTime(time) {
        if (!time) return '';
        var minutes = parseTimeToMinutes(time);
        if (minutes === null) return time;
        return formatMinutesToTime(minutes);
      },
      onPartTimeChange(index, field, event) {
        var minutes = parseTimeToMinutes(event.target.value);
        if (minutes !== null) {
          var h = Math.floor(minutes / 60);
          var m = minutes % 60;
          this.eventParts[index][field] = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
          event.target.value = formatMinutesToTime(minutes);
        } else {
          this.eventParts[index][field] = '';
          event.target.value = '';
        }
      },
      initPartTimePickerOnFocus(event, uid, type) {
        var inputEl = event.target;
        var dropdownRef = 'part_' + type + '_dropdown_' + uid;
        var dropdownEl = this.$refs[dropdownRef];
        if (Array.isArray(dropdownEl)) {
          dropdownEl = dropdownEl[0];
        }
        if (dropdownEl && !inputEl._timepickerInit) {
          initPartTimePicker(inputEl, dropdownEl);
        }
      },
      movePartUp(index) {
        if (index > 0) {
          const temp = this.eventParts[index];
          this.eventParts.splice(index, 1);
          this.eventParts.splice(index - 1, 0, temp);
        }
      },
      movePartDown(index) {
        if (index < this.eventParts.length - 1) {
          const temp = this.eventParts[index];
          this.eventParts.splice(index, 1);
          this.eventParts.splice(index + 1, 0, temp);
        }
      },
      onPartDragStart(index) {
        this.partDragIndex = index;
      },
      onPartDragOver(index, event) {
        event.preventDefault();
        if (this.partDragIndex === null) return;
        const rect = event.currentTarget.getBoundingClientRect();
        const midpoint = rect.top + rect.height / 2;
        const target = event.clientY < midpoint ? index : index + 1;
        if (target === this.partDragIndex || target === this.partDragIndex + 1) {
          this.partDropTargetIndex = null;
        } else {
          this.partDropTargetIndex = target;
        }
      },
      onPartDrop() {
        if (this.partDragIndex === null || this.partDropTargetIndex === null) {
          this.partDragIndex = null;
          this.partDropTargetIndex = null;
          return;
        }
        const item = this.eventParts.splice(this.partDragIndex, 1)[0];
        const insertAt = this.partDropTargetIndex > this.partDragIndex ? this.partDropTargetIndex - 1 : this.partDropTargetIndex;
        this.eventParts.splice(insertAt, 0, item);
        this.partDragIndex = null;
        this.partDropTargetIndex = null;
      },
      onPartDragEnd() {
        this.partDragIndex = null;
        this.partDropTargetIndex = null;
      },
      onContainerPartDragOver(event) {
        if (this.partDragIndex === null || this.eventParts.length === 0) return;
        const container = event.currentTarget;
        const firstChild = container.children[0];
        if (firstChild) {
          const rect = firstChild.getBoundingClientRect();
          if (event.clientY < rect.top + rect.height / 2) {
            if (0 !== this.partDragIndex && 0 !== this.partDragIndex + 1) {
              this.partDropTargetIndex = 0;
            } else {
              this.partDropTargetIndex = null;
            }
          }
        }
      },
      openPartDescription(part) {
        this.partDescOpen[part.uid] = true;
        this.$nextTick(() => {
          var editor = this.partEditors[part.uid];
          var field = this.$refs['partDescription_' + part.uid];
          if (editor && editor.codemirror) {
            editor.codemirror.focus();
          } else if (field && field[0]) {
            field[0].focus();
          }
        });
      },
      initPartEditor(part) {
        if (!this.agendaShowDescription) return;
        this.$nextTick(() => {
          const textarea = this.$refs['partDescription_' + part.uid];
          if (textarea && textarea[0] && !this.partEditors[part.uid] && window.initTinyMDE) {
            this.partEditors[part.uid] = window.initTinyMDE(textarea[0], () => {
              part.description = this.partEditors[part.uid].value();
            });
          }
        });
      },
      destroyPartEditor(part) {
        if (this.partEditors[part.uid]) {
          this.partEditors[part.uid]._stopEditorObserver?.();
          this.partEditors[part.uid].toTextArea();
          delete this.partEditors[part.uid];
        }
      },
      initAllPartEditors() {
        // A description that has text shows; an empty one waits behind its link.
        this.eventParts.forEach(part => {
          if (part.description) {
            this.partDescOpen[part.uid] = true;
          }
        });
        if (! this.agendaShowDescription) return;
        // This runs from mounted(), and the form mounts from an inline script, which runs BEFORE
        // the deferred app.js module that defines window.initTinyMDE. So every saved part's
        // description used to be skipped and left as a one-row textarea, while a part added later
        // got the editor: "the agenda is compressed into tiny windows" once it had been saved
        // (support, 2026-11). Wait for the module when it has not run yet.
        if (window.initTinyMDE) {
          this.eventParts.forEach(part => this.initPartEditor(part));
        } else if (document.readyState !== 'complete') {
          // (Was `=== 'loading'` while this ran inline. A module runs once the page is parsed,
          // at 'interactive', still ahead of app.js and of DOMContentLoaded.)
          document.addEventListener('DOMContentLoaded', () => {
            if (this.agendaShowDescription) this.eventParts.forEach(part => this.initPartEditor(part));
          }, { once: true });
        }
      },
      destroyAllPartEditors() {
        this.eventParts.forEach(part => this.destroyPartEditor(part));
      },
      parsePartsFromImage(event) {
        const file = event.target.files[0];
        if (!file) return;
        this.parsingParts = true;
        this.partsImportError = '';
        const formData = new FormData();
        formData.append('parts_image', file);
        formData.append('ai_prompt', this.partsAiPrompt);
        formData.append('save_ai_prompt_default', this.savePartsAiPromptDefault ? '1' : '0');
        formData.append('save_agenda_image', this.saveAgendaImage ? '1' : '0');
        if (EventEditConfig.eventExists) {
        formData.append('event_id', EventEditConfig.encodedEventId);
        }
        formData.append('_token', EventEditConfig.csrfToken);
        fetch(EventEditConfig.parseEventPartsUrl, {
          method: 'POST',
          body: formData,
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => {
          if (r.status === 429) throw new Error(EventEditConfig.t.ai_rate_limit);
          // What the server said, when it said something: every refusal used to read "Request failed".
          if (!r.ok) {
            return r.json().catch(() => ({})).then(body => {
              throw new Error(body.error || body.message || EventEditConfig.t.something_went_wrong);
            });
          }
          return r.json();
        })
        .then(data => {
          this.parsingParts = false;
          event.target.value = '';
          if (data.error) {
            this.partsImportError = data.error;
          } else {
            const parts = data.parts || [];
            if (parts.length > 0) {
              this.parsedPartsPreview = parts;
              this.showPartsPreview = true;
            } else {
              this.partsImportError = this.tabLabels.import_found_nothing;
            }
            if (data.agenda_image_url) {
              this.agendaImageUrl = data.agenda_image_url;
              this.agendaImageFullUrl = data.agenda_image_full_url;
            }
          }
        })
        .catch(err => {
          this.parsingParts = false;
          event.target.value = '';
          this.partsImportError = err.message || EventEditConfig.t.something_went_wrong;
        });
      },
      parsePartsFromText() {
        if (!this.partsText) return;
        this.parsingParts = true;
        this.partsImportError = '';
        const formData = new FormData();
        formData.append('parts_text', this.partsText);
        formData.append('ai_prompt', this.partsAiPrompt);
        formData.append('save_ai_prompt_default', this.savePartsAiPromptDefault ? '1' : '0');
        if (EventEditConfig.eventExists) {
        formData.append('event_id', EventEditConfig.encodedEventId);
        }
        formData.append('_token', EventEditConfig.csrfToken);
        fetch(EventEditConfig.parseEventPartsUrl, {
          method: 'POST',
          body: formData,
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => {
          if (r.status === 429) throw new Error(EventEditConfig.t.ai_rate_limit);
          // What the server said, when it said something: every refusal used to read "Request failed".
          if (!r.ok) {
            return r.json().catch(() => ({})).then(body => {
              throw new Error(body.error || body.message || EventEditConfig.t.something_went_wrong);
            });
          }
          return r.json();
        })
        .then(data => {
          this.parsingParts = false;
          if (data.error) {
            this.partsImportError = data.error;
          } else {
            const parts = data.parts || [];
            if (parts.length > 0) {
              this.parsedPartsPreview = parts;
              this.showPartsPreview = true;
            } else {
              this.partsImportError = this.tabLabels.import_found_nothing;
            }
          }
        })
        .catch(err => {
          this.parsingParts = false;
          this.partsImportError = err.message || EventEditConfig.t.something_went_wrong;
        });
      },
      acceptParsedParts() {
        this.parsedPartsPreview.forEach(part => {
          const added = {
            uid: this.partUidCounter++,
            id: '',
            name: part.name || '',
            description: part.description || '',
            start_time: part.start_time || '',
            end_time: part.end_time || '',
          };
          this.eventParts.push(added);
          // As a part added by hand is: its description gets its editor, and shows when it has text.
          if (added.description) {
            this.partDescOpen[added.uid] = true;
          }
          this.initPartEditor(added);
        });
        this.parsedPartsPreview = [];
        this.showPartsPreview = false;
        this.showPartsTextInput = false;
        this.partsText = '';
        this.partsImportError = '';
      },
      deleteAgendaImage() {
        if (!confirm(EventEditConfig.t.are_you_sure)) return;
        if (EventEditConfig.eventExists) {
        fetch(EventEditConfig.deleteImageUrl + EventEditConfig.deleteAgendaImageQuery, {
          method: 'DELETE',
          headers: {
            'X-CSRF-TOKEN': EventEditConfig.csrfToken,
            'Accept': 'application/json'
          }
        }).then(response => {
          if (response.ok) {
            this.agendaImageUrl = '';
            this.agendaImageFullUrl = '';
          } else {
            alert(EventEditConfig.t.failed_to_delete_image);
          }
        });
        } else {
        this.agendaImageUrl = '';
        this.agendaImageFullUrl = '';
        }
      },
      onChangeVenueType(type) {
        if (type === 'in_person' && !this.isInPerson && !this.roleIsVenue) {
            this.venueType = EventEditConfig.venueTypeForInPerson;
            this.selectedVenue = '';
            this.venueName = '';
            this.venueEmail = '';
            this.venueAddress1 = '';
            this.venueCity = '';
            this.venueState = '';
            this.venuePostalCode = '';
            this.venueWebsite = '';
        }

        this.savePreferences();
      },
      savePreferences() {
        // The two selling flags are no longer written: nothing reads them (see loadPreferences),
        // and leaving a stale ticketsEnabled in localStorage is what a future `?? false` would pick
        // up again. The per-schedule carry-over in EventController::create() owns that decision.
        localStorage.setItem('eventPreferences', JSON.stringify({
          isInPerson: this.isInPerson,
          isOnline: this.isOnline
        }));
      },
      loadPreferences() {
        const preferences = JSON.parse(localStorage.getItem('eventPreferences'));
        // Only the in-person / online toggles. This used to set tickets_enabled, rsvp_enabled and
        // ticketMode too, and doing so was wrong three separate ways:
        //
        //   1. It CLOBBERED the server-side carry-over. EventController::create() reads the
        //      schedule's own last event and seeds both flags from it; this then overwrote them on
        //      every new event, so the fix meant to lift the ticket-type rate never applied past
        //      the first event created in a given browser.
        //   2. `?? false` meant stale localStorage - written before ticketsEnabled existed as a key
        //      - actively turned selling OFF rather than leaving the server value alone. That hit
        //      every tier, not just free.
        //   3. The non-Pro arm hard-forced `tickets_enabled = false`. Do NOT reinstate it: free
        //      schedules still use Tickets mode for $0 rows, and unlimited free registration is a
        //      promise on every tier. The PAID rows are gated in Event::canSellPaidTickets().
        //
        // These two toggles stay because they have no server-side equivalent. The mode does: the
        // carry-over is per SCHEDULE, while localStorage is per BROWSER across every schedule an
        // account manages, so the server value is strictly the better answer.
        if (EventEditConfig.newEventAtSelectedVenue) {
        this.isInPerson = true;
        if (preferences) {
          this.isOnline = preferences.isOnline;
        }
        } else {
        if (preferences) {
          this.isInPerson = preferences.isInPerson;
          this.isOnline = preferences.isOnline;
        }
        }
      },
      addGalleryFromStrip(e) {
        const added = this.galleryStore.addFiles(e.target.files);
        e.target.value = '';
        // Straight to the section, so the uploads are seen happening where they can be arranged.
        if (added) {
          this.openGallerySection();
        }
      },
      // The gallery is a row of Page content: open the tab and the row, and bring it into view.
      openGallerySection() {
        this.activePageTab = 'gallery';
        if (window.showEventSection) {
          window.showEventSection('section-page');
        }
        this.$nextTick(() => {
          // The row's own title, so the gallery is seen under its name (scroll-margin keeps it clear
          // of the portal's top bar).
          const row = document.querySelector('.page-tab[data-tab="gallery"]');
          if (row) {
            row.scrollIntoView({ behavior: 'smooth', block: 'start' });
          }
        });
      },
      publishEvent() {
        this.event.is_draft = false;
        this.event.is_internal = false;
        this.event.is_private = false;
        this.event.event_password = '';
        this.$nextTick(() => {
          window._skipUnsavedWarning = true;
          document.getElementById('edit-form').requestSubmit();
        });
      },
      // The modal component is Alpine; this is the same window event its
      // x-on:open-modal.window listener expects (see role/show-admin.blade.php).
      openUpgrade(name) {
        window.dispatchEvent(new CustomEvent('open-modal', { detail: name }));
      },
      // Same event as openUpgrade(), named for the modals that are not an upgrade prompt.
      openModal(name) {
        window.dispatchEvent(new CustomEvent('open-modal', { detail: name }));
      },
      // Template expressions cannot reach window.alert, so the header's static notices go
      // through here.
      showMessage(message) {
        alert(message);
      },
      // The date and time are checked here rather than by the browser (the inputs are not
      // `required`: the date is a flatpickr), so this does what the native invalid handler
      // below does for a required field - open Details, mark it, focus the field - and says what
      // is missing under the fields instead of in an alert() that is gone once dismissed.
      showDateTimeError(message, field) {
        this.dateTimeError = message;
        this.dateTimeErrorField = field;
        this.markDateTimeFields();

        if (window.showEventSection) window.showEventSection('section-details');
        if (window.highlightEventSectionError) window.highlightEventSectionError('section-details');

        // A required field that is ALSO empty (the name) is focused by the native submit handler,
        // which runs after this one; focusing a date as well would fight it for the caret.
        var form = document.getElementById('edit-form');
        if (form && ! form.checkValidity()) return;

        var id = field === 'start' ? 'start_time' : (field === 'end_date' ? 'event_end_date' : 'event_date');
        var el = document.getElementById(id);
        var target = el && el._flatpickr && el._flatpickr.altInput ? el._flatpickr.altInput : el;
        setTimeout(function () {
          if (target) {
            target.focus();
            target.scrollIntoView({ behavior: 'smooth', block: 'center' });
          }
        }, 100);
      },
      // flatpickr draws its own altInput outside Vue, so the error border is set by hand.
      markDateTimeFields() {
        var pick = function (id) {
          var el = document.getElementById(id);
          if (! el) return null;
          return { input: el._flatpickr && el._flatpickr.altInput ? el._flatpickr.altInput : el, value: el.value };
        };
        var fields = [pick('event_date'), pick('start_time')];
        if (this.isMultiDay) fields.push(pick('event_end_date'));
        var show = !! this.dateTimeError;
        fields.forEach(function (f) {
          if (! f) return;
          var missing = show && ! f.value;
          f.input.classList.toggle('border-red-500', missing);
          f.input.classList.toggle('dark:border-red-400', missing);
          if (missing) {
            f.input.setAttribute('aria-invalid', 'true');
          } else {
            f.input.removeAttribute('aria-invalid');
          }
        });
      },
      // Called as the date and times are filled in, so the message goes once it is answered.
      refreshDateTimeError() {
        if (! this.dateTimeError) return;
        var filled = function (id) { var el = document.getElementById(id); return !! (el && el.value); };
        var done = filled('event_date') && filled('start_time') && (! this.isMultiDay || filled('event_end_date'));
        if (done) {
          this.dateTimeError = '';
          this.dateTimeErrorField = '';
        }
        this.markDateTimeFields();
      },
      validateForm(event) {
        // Already on its way: a second press, or Ctrl+S after the button, sends nothing more.
        if (this.isSaving) {
            event.preventDefault();
            return;
        }
        this.formSubmitAttempted = true;

        // A participant typed into the add form but not added was left out of the save without a
        // word. One with a name is added now, and the save goes a tick later, once its fields are
        // on the page: that covers the button, Ctrl+S and every scripted submit alike. One with
        // no name is shown, with the caret where the name goes.
        if (this.pendingMember) {
          event.preventDefault();
          if (this.memberName.trim() && this.addMember()) {
            this.$nextTick(() => document.getElementById('edit-form').requestSubmit());
          } else {
            this.goToTab('section-participants');
            this.$nextTick(() => {
              var name = document.getElementById('member_name');
              if (name) { name.focus(); }
            });
          }
          return;
        }

        // The same for a sponsor: added if it can be (it has its logo, or is an edit), shown if not.
        if (this.pendingSponsor) {
          event.preventDefault();
          if (this.addOrSaveEventSponsor()) {
            this.$nextTick(() => document.getElementById('edit-form').requestSubmit());
          } else {
            this.sponsorFormOpen = true;
            this.activePageTab = 'sponsors';
            this.goToTab('section-page');
          }
          return;
        }

        // A poll that is not finished would be dropped by the save. Its row opens on it instead.
        if (this.unfinishedPollIndex > -1) {
          event.preventDefault();
          this.pollError = this.tabLabels.engagement.poll_unfinished;
          this.pollMessage = '';
          this.activeEngagementTab = 'polls';
          this.goToTab('section-engagement');
          return;
        }

        var dateVal = document.getElementById('event_date').value;
        var startVal = document.getElementById('start_time').value;
        if (!dateVal || !startVal) {
          event.preventDefault();
          this.showDateTimeError(EventEditConfig.t.date_and_time_required, dateVal ? 'start' : 'date');
          return;
        }

        if (this.isMultiDay) {
          var endDateVal = document.getElementById('event_end_date').value;
          if (!endDateVal) {
            event.preventDefault();
            this.showDateTimeError(EventEditConfig.t.end_date_required, 'end_date');
            return;
          }
        }

        this.dateTimeError = '';
        this.dateTimeErrorField = '';
        this.markDateTimeFields();

        // Check custom fields if tickets are enabled. Not for a team member the preset switch binds:
        // their tab has none of these fields, and the server keeps or replaces the tickets whole.
        if (this.event.tickets_enabled && ! this.presetLocked) {
          const hasInvalidEventFields = Object.values(this.eventCustomFields || {}).some(field => !field.name);
          const hasInvalidTicketFields = this.tickets.some(ticket =>
            Object.values(ticket.custom_fields || {}).some(field => !field.name)
          );
          const hasInvalidTicketTypes = this.tickets.length > 1 && this.tickets.some(ticket => !ticket.type);

          if (hasInvalidEventFields || hasInvalidTicketFields) {
            event.preventDefault();
            this.activeTicketTab = hasInvalidEventFields ? 'checkout' : 'tickets';
            this.goToTab('section-tickets');
            alert(EventEditConfig.t.please_fill_in_custom_field_names);
            return;
          }

          if (hasInvalidTicketTypes) {
            event.preventDefault();
            this.activeTicketTab = 'tickets';
            this.goToTab('section-tickets');
            alert(EventEditConfig.t.please_fill_in_ticket_types);
            return;
          }

          // A configured pass must not save silently broken (mirrors EventRepo::validatePassConfiguration)
          let passError = null;
          for (const t of this.tickets) {
            if (!t.is_pass) continue;
            if (t.pass_usage_type === 'total' && !(t.pass_max_uses > 0)) { passError = EventEditConfig.t.pass_max_uses_required; break; }
            if (t.pass_usage_type !== 'per_occurrence') {
              if (t.pass_scope === 'sub_schedule' && !t.pass_scope_group_id) { passError = EventEditConfig.t.select_sub_schedule; break; }
              if (t.pass_scope === 'specific_events' && (!t.pass_event_ids || t.pass_event_ids.length === 0)) { passError = EventEditConfig.t.pass_no_events_warning; break; }
            }
          }
          if (passError) {
            event.preventDefault();
            this.activeTicketTab = 'tickets';
            this.goToTab('section-tickets');
            alert(passError);
            return;
          }
        }

        // Attendee change notifications (issue #94): if a key detail changed and the event has
        // notifiable registrants, confirm before saving. The chosen answer sets notify_attendees and
        // re-submits (notifyConfirmed short-circuits this branch on the second pass).
        if (!this.notifyConfirmed && this.shouldPromptNotify()) {
          event.preventDefault();
          this.showNotifyModal = true;
          this.$nextTick(() => { if (this.$refs.notifyMessageField) this.$refs.notifyMessageField.focus(); });
          return;
        }

        // Photos still uploading would be missing from the gallery this save commits, so the save
        // waits for them and then goes through the same way it was started. Last, after every
        // other check, so a missing date or a notify question is answered before the wait rather
        // than after it. The Publish and notify paths switch the leave-page warning off before
        // submitting; it comes back on while the uploads finish, and returns to what it was.
        if (this.galleryStore.pendingCount() > 0) {
          event.preventDefault();
          if (!this.galleryWaiting) {
            const skipBefore = window._skipUnsavedWarning;
            window._skipUnsavedWarning = false;
            this.galleryWaiting = true;
            this.galleryStore.whenIdle().then(() => {
              this.galleryWaiting = false;
              // Some photos did not make it: saving now would leave them out without a word.
              if (this.galleryStore.failedCount() > 0) {
                this.galleryStore.reportFailedBeforeSave();
                this.openGallerySection();
                return;
              }
              window._skipUnsavedWarning = skipBefore;
              document.getElementById('edit-form').requestSubmit();
            });
          }
          return;
        }

        // A photo whose upload failed would be left out of the gallery this save commits. The wait
        // above checks for that when it ends; this is the save with nothing left to wait for.
        if (this.galleryStore.failedCount() > 0) {
          event.preventDefault();
          this.galleryStore.reportFailedBeforeSave();
          this.openGallerySection();
          return;
        }

        this.isSaving = true;
        this.isDirty = false;
      },
      normalizeUrl(u) {
        return (u || '').toString().trim().toLowerCase().replace(/\/+$/, '');
      },
      hasKeyChange() {
        // Date/time, non-recurring only (mirrors the server's boot-hook boundary).
        if (!this.isRecurring && this.startsAt !== this.origStartsAt) {
          return true;
        }
        // Duration (end time / multi-day end date) is a date change too; compare numerically so
        // "2.00" vs "2" formatting differences don't register as a change.
        if (!this.isRecurring && parseFloat(this.currentDuration || 0) !== parseFloat(this.origDuration || 0)) {
          return true;
        }
        const venueId = this.selectedVenue ? this.selectedVenue.id : null;
        if (this.isInPerson && venueId !== this.origVenueId) {
          return true;
        }
        if (this.isOnline !== this.origIsOnline) {
          return true;
        }
        if (this.isOnline && this.normalizeUrl(this.event.event_url) !== this.origEventUrl) {
          return true;
        }
        return false;
      },
      shouldPromptNotify() {
        // Either audience is reason to ask. The interest list is deliberately NOT behind
        // scheduleHasEmailSettings: EventChangeNotifier applies that gate to the sales half
        // internally, where it belongs, and applying it here as well is what made the interest
        // half unreachable for every schedule on the platform mailer - which is most of them.
        return this.someoneToNotify()
          && !this.event.is_cancelled
          && !this.event.is_draft
          && this.hasKeyChange();
      },
      someoneToNotify() {
        return (this.registrantCount > 0 && this.scheduleHasEmailSettings)
          || this.interestedCount > 0;
      },
      recentlyNotifiedMinutes() {
        if (!this.attendeesNotifiedAt) return null;
        const mins = Math.floor((Date.now() - new Date(this.attendeesNotifiedAt).getTime()) / 60000);
        return (mins >= 0 && mins < 10) ? mins : null;
      },
      recentlyNotifiedCaption() {
        return EventEditConfig.t.notify_recently_caption.replace(':minutes', this.recentlyNotifiedMinutes());
      },
      confirmNotify(notify) {
        this.notifyAttendees = !!notify;
        this.notifyConfirmed = true;
        this.showNotifyModal = false;
        this.$nextTick(() => {
          window._skipUnsavedWarning = true;
          document.getElementById('edit-form').requestSubmit();
        });
      },
      closeNotifyModal() {
        this.showNotifyModal = false;
      },
      openCancelModal() {
        this.showCancelModal = true;
        this.$nextTick(() => { if (this.$refs.cancelMessageField) this.$refs.cancelMessageField.focus(); });
      },
      closeCancelModal() {
        this.showCancelModal = false;
      },
      cancelWillNotify() {
        return this.someoneToNotify();
      },
      submitCancel() {
        if (this.isSubmittingCancel) return;
        const form = document.getElementById('event-cancel-form');
        if (!form) return;
        this.isSubmittingCancel = true;
        const notify = this.cancelWillNotify() ? 1 : 0;
        const setVal = (n, v) => { const el = form.querySelector('[name="' + n + '"]'); if (el) el.value = v; };
        setVal('notify_attendees', notify);
        setVal('notify_message', this.cancelMessage || '');
        window._skipUnsavedWarning = true;
        form.submit();
      },
      submitRestore() {
        if (this.isSubmittingRestore) return;
        const form = document.getElementById('event-restore-form');
        if (!form) return;
        this.isSubmittingRestore = true;
        window._skipUnsavedWarning = true;
        form.submit();
      },
      openNotifyPreview() {
        const form = document.getElementById('notify-preview-form');
        if (!form) return;
        const set = (n, v) => { const el = form.querySelector('[name="' + n + '"]'); if (el) el.value = v; };
        set('notify_message', this.notifyMessage || '');
        set('name', this.event.name || '');
        set('event_date', document.getElementById('event_date') ? document.getElementById('event_date').value : '');
        set('start_time', document.getElementById('start_time') ? document.getElementById('start_time').value : '');
        set('duration', document.getElementById('duration') ? document.getElementById('duration').value : (this.event.duration || ''));
        set('event_url', this.isOnline ? (this.event.event_url || '') : '');
        set('venue_name', (this.isInPerson && this.selectedVenue) ? (this.selectedVenue.name || '') : '');
        set('venue_id', (this.isInPerson && this.selectedVenue) ? (this.selectedVenue.id || '') : '');
        form.submit();
      },
      notifyBody() {
        return this.notifyAudienceBody(EventEditConfig.t.notify_attendees_body);
      },
      cancelBody() {
        return this.notifyAudienceBody(EventEditConfig.t.cancel_event_body);
      },
      /**
       * Both bodies name ":count registered attendees". With an interest list and no sales that
       * reads "the 0 registered attendees", so the two audiences are named separately and only
       * when they exist.
       */
      notifyAudienceBody(template) {
        const attendees = this.scheduleHasEmailSettings ? this.registrantCount : 0;

        if (attendees > 0 && this.interestedCount > 0) {
          return template.replace(':count', attendees) + ' '
            + EventEditConfig.t.notify_also_interested.replace(':count', this.interestedCount);
        }

        if (attendees === 0 && this.interestedCount > 0) {
          return EventEditConfig.t.notify_interested_only.replace(':count', this.interestedCount);
        }

        return template.replace(':count', attendees);
      },
      changeSummary() {
        const out = [];
        if (!this.isRecurring && (this.startsAt !== this.origStartsAt || parseFloat(this.currentDuration || 0) !== parseFloat(this.origDuration || 0))) {
          out.push(EventEditConfig.t.event_changed_date_label);
        }
        const venueId = this.selectedVenue ? this.selectedVenue.id : null;
        const locationChanged = (this.isInPerson && venueId !== this.origVenueId)
          || (this.isOnline !== this.origIsOnline)
          || (this.isOnline && this.normalizeUrl(this.event.event_url) !== this.origEventUrl);
        if (locationChanged) {
          out.push(EventEditConfig.t.event_changed_location_label);
        }
        return out.join(', ');
      },
      toggleTicketPass(index) {
        const t = this.tickets[index];
        // Passes are Pro. The switch is already disabled below Pro, so this only catches a
        // programmatic call - but turning one ON here would be reset by EventRepo::saveEvent()
        // anyway, and a control that moves and then silently snaps back is worse than one that
        // does not move. Turning an existing pass OFF stays allowed on any plan.
        if (! this.isPro && ! t.is_pass) {
          return;
        }
        t.is_pass = !t.is_pass;
        if (t.is_pass) {
          // Default to a season pass on recurring events, otherwise a cross-event subscription.
          if (!t.pass_usage_type || (t.pass_usage_type === 'per_occurrence' && !this.isRecurring)) {
            t.pass_usage_type = this.isRecurring ? 'per_occurrence' : 'total';
          }
          this.normalizePassScope(t);
        }
      },
      normalizePassScope(ticket) {
        if (ticket.pass_usage_type === 'per_occurrence') {
          ticket.pass_scope = 'this_event';
        } else if (!ticket.pass_scope || ticket.pass_scope === 'this_event') {
          ticket.pass_scope = 'all_events';
        }
      },
      passTypeHelp(type) {
        const map = {
          total: EventEditConfig.t.pass_type_visit_pass_help,
          unlimited: EventEditConfig.t.pass_type_membership_help,
          per_event: EventEditConfig.t.pass_type_festival_help,
          per_occurrence: EventEditConfig.t.pass_type_season_help,
        };
        return map[type] || '';
      },
      passCancelHoursLabel(hours) {
        return EventEditConfig.t.pass_cancel_hours_before.replace(':hours', String(hours));
      },
      getFilteredPassEvents(index) {
        const q = (this.passEventSearch[index] || '').toLowerCase().trim();
        if (!q) return this.passEvents;
        return this.passEvents.filter(e => (e.name || '').toLowerCase().includes(q));
      },
      addTicket() {
        var newIndex = this.tickets.length;
        this.tickets.push({
            uid: this.ticketUidCounter++,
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
        this.ticketOpen[this.tickets[newIndex].uid] = true;
        // Every type has its date pickers, shown or not: its sales dates open in place.
        this.$nextTick(() => {
          this.$nextTick(() => {
            this.initTicketSalesStartDatePicker(newIndex);
            this.initTicketSalesEndDatePicker(newIndex);
          });
        });
      },
      removeTicket(index) {
        // Destroy flatpickr instances before removing
        document.querySelectorAll('.datepicker-ticket-sales-start').forEach(input => {
          if (input._flatpickr) input._flatpickr.destroy();
        });
        document.querySelectorAll('.datepicker-ticket-sales-end').forEach(input => {
          if (input._flatpickr) input._flatpickr.destroy();
        });
        this.tickets.splice(index, 1);
        if (this.tickets.length > 0) {
          this.$nextTick(() => {
            this.initAllTicketSalesStartDatePickers();
            this.initAllTicketSalesEndDatePickers();
          });
        }
      },
      addPromoCode() {
        this.promoCodes.push({
            id: null,
            code: '',
            type: 'percentage',
            value: null,
            max_uses: null,
            times_used: 0,
            expires_at_date: '',
            expires_at_time: '',
            is_active: true,
            ticket_ids: [],
        });
        this.$nextTick(() => {
          this.$nextTick(() => {
            this.initPromoDatePicker(this.promoCodes.length - 1);
          });
        });
      },
      removePromoCode(index) {
        // Destroy flatpickr instances before removing
        document.querySelectorAll('.datepicker-promo-date').forEach(input => {
          if (input._flatpickr) input._flatpickr.destroy();
        });
        this.promoCodes.splice(index, 1);
        if (this.promoCodes.length > 0) {
          this.$nextTick(() => { this.initAllPromoDatePickers(); });
        }
      },
      addAddon() {
        this.addons.push({
          id: null,
          _key: 'new_' + Date.now() + '_' + this.addons.length,
          type: '',
          quantity: null,
          max_per_order: null,
          price: null,
          description: '',
          image_url: null,
          url: '',
          remove_image: false,
        });
      },
      removeAddon(index) {
        this.addons.splice(index, 1);
      },
      addAddonMaxPerOrder(addonIndex) {
        this.addons[addonIndex].max_per_order = 1;
      },
      removeAddonMaxPerOrder(addonIndex) {
        this.addons[addonIndex].max_per_order = null;
      },
      removeAddonImage(aIndex) {
        if (!confirm(EventEditConfig.t.are_you_sure)) return;
        this.addons[aIndex].remove_image = true;
        this.addons[aIndex].image_url = null;
        var ref = this.$refs['addon_image_' + aIndex];
        var fileInput = Array.isArray(ref) ? ref[0] : ref;
        if (fileInput) fileInput.value = '';
      },
      onAddonFileChange(aIndex, event) {
        var file = event.target.files[0];
        if (file) {
          this.addons[aIndex].remove_image = false;

          var reader = new FileReader();
          var self = this;
          reader.onload = (e) => {
            var img = new Image();
            img.onload = () => {
              var maxDim = 1200;
              var w = img.width;
              var h = img.height;
              if (w > maxDim || h > maxDim) {
                if (w > h) {
                  h = Math.round(h * maxDim / w);
                  w = maxDim;
                } else {
                  w = Math.round(w * maxDim / h);
                  h = maxDim;
                }
              }
              var canvas = document.createElement('canvas');
              canvas.width = w;
              canvas.height = h;
              canvas.getContext('2d').drawImage(img, 0, 0, w, h);
              self.addons[aIndex].image_url = canvas.toDataURL('image/jpeg', 0.85);
            };
            img.src = e.target.result;
          };
          reader.readAsDataURL(file);
        }
      },
      copyPromoLink(promoCode) {
        if (!promoCode.code) return;
        if (!this.promoLinkBaseUrl) {
            alert(EventEditConfig.t.save_event_first);
            return;
        }
        const url = this.promoLinkBaseUrl + '?promo=' + encodeURIComponent(promoCode.code.trim().toUpperCase());
        navigator.clipboard.writeText(url);
        promoCode._copied = true;
        setTimeout(() => { promoCode._copied = false; }, 2000);
      },
      initPromoDatePicker(pcIndex) {
        this.$nextTick(() => {
          var inputs = document.querySelectorAll('.datepicker-promo-date');
          var input = null;
          inputs.forEach(function(el) {
            if (el.getAttribute('data-pc-index') == pcIndex) input = el;
          });
          if (!input || input._flatpickr) return;
          var defaultDate = this.promoCodes[pcIndex].expires_at_date || null;
          if (defaultDate) input.removeAttribute('value');
          var fpLocale = window.flatpickrLocales ? window.flatpickrLocales[window.appLocale] : null;
          var localeConfig = fpLocale ? { locale: fpLocale } : {};
          var self = this;
          var f = flatpickr(input, Object.assign({
            allowInput: true,
            enableTime: false,
            altInput: true,
            altFormat: "M j, Y",
            dateFormat: "Y-m-d",
            defaultDate: defaultDate,
            onChange: function(selectedDates, dateStr) {
              self.promoCodes[pcIndex].expires_at_date = dateStr;
            },
          }, localeConfig));
          if (f._input) f._input.onkeydown = () => false;
        });
      },
      initAllPromoDatePickers() {
        for (var i = 0; i < this.promoCodes.length; i++) {
          this.initPromoDatePicker(i);
        }
      },
      initPromoTimePickerOnFocus(event, pcIndex) {
        var inputEl = event.target;
        var dropdownRef = 'promo_time_dropdown_' + pcIndex;
        var dropdownEl = this.$refs[dropdownRef];
        if (Array.isArray(dropdownEl)) dropdownEl = dropdownEl[0];
        if (dropdownEl && !inputEl._timepickerInit) {
          initPartTimePicker(inputEl, dropdownEl);
        }
      },
      onPromoTimeChange(pcIndex, event) {
        var minutes = parseTimeToMinutes(event.target.value);
        if (minutes !== null) {
          var h = Math.floor(minutes / 60);
          var m = minutes % 60;
          this.promoCodes[pcIndex].expires_at_time = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
          event.target.value = formatMinutesToTime(minutes);
        } else {
          this.promoCodes[pcIndex].expires_at_time = '';
          event.target.value = '';
        }
      },
      initTicketSalesStartDatePicker(ticketIndex) {
        this.$nextTick(() => {
          var inputs = document.querySelectorAll('.datepicker-ticket-sales-start');
          var input = null;
          inputs.forEach(function(el) {
            if (el.getAttribute('data-ticket-index') == ticketIndex) input = el;
          });
          if (!input || input._flatpickr) return;
          var defaultDate = this.tickets[ticketIndex].sales_start_at_date || null;
          if (defaultDate) input.removeAttribute('value');
          var fpLocale = window.flatpickrLocales ? window.flatpickrLocales[window.appLocale] : null;
          var localeConfig = fpLocale ? { locale: fpLocale } : {};
          var self = this;
          var f = flatpickr(input, Object.assign({
            allowInput: true,
            enableTime: false,
            altInput: true,
            altFormat: "M j, Y",
            dateFormat: "Y-m-d",
            defaultDate: defaultDate,
            onChange: function(selectedDates, dateStr) {
              self.tickets[ticketIndex].sales_start_at_date = dateStr;
            },
          }, localeConfig));
          if (f._input) f._input.onkeydown = () => false;
        });
      },
      initAllTicketSalesStartDatePickers() {
        for (var i = 0; i < this.tickets.length; i++) {
          this.initTicketSalesStartDatePicker(i);
        }
      },
      initTicketSalesStartTimePickerOnFocus(event, ticketIndex) {
        var inputEl = event.target;
        var dropdownRef = 'ticket_sales_start_time_dropdown_' + ticketIndex;
        var dropdownEl = this.$refs[dropdownRef];
        if (Array.isArray(dropdownEl)) dropdownEl = dropdownEl[0];
        if (dropdownEl && !inputEl._timepickerInit) {
          initPartTimePicker(inputEl, dropdownEl);
        }
      },
      onTicketSalesStartTimeChange(ticketIndex, event) {
        var minutes = parseTimeToMinutes(event.target.value);
        if (minutes !== null) {
          var h = Math.floor(minutes / 60);
          var m = minutes % 60;
          this.tickets[ticketIndex].sales_start_at_time = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
          event.target.value = formatMinutesToTime(minutes);
        } else {
          this.tickets[ticketIndex].sales_start_at_time = '';
          event.target.value = '';
        }
      },
      initTicketSalesEndDatePicker(ticketIndex) {
        this.$nextTick(() => {
          var inputs = document.querySelectorAll('.datepicker-ticket-sales-end');
          var input = null;
          inputs.forEach(function(el) {
            if (el.getAttribute('data-ticket-index') == ticketIndex) input = el;
          });
          if (!input || input._flatpickr) return;
          var defaultDate = this.tickets[ticketIndex].sales_end_at_date || null;
          if (defaultDate) input.removeAttribute('value');
          var fpLocale = window.flatpickrLocales ? window.flatpickrLocales[window.appLocale] : null;
          var localeConfig = fpLocale ? { locale: fpLocale } : {};
          var self = this;
          var f = flatpickr(input, Object.assign({
            allowInput: true,
            enableTime: false,
            altInput: true,
            altFormat: "M j, Y",
            dateFormat: "Y-m-d",
            defaultDate: defaultDate,
            onChange: function(selectedDates, dateStr) {
              self.tickets[ticketIndex].sales_end_at_date = dateStr;
            },
          }, localeConfig));
          if (f._input) f._input.onkeydown = () => false;
        });
      },
      initAllTicketSalesEndDatePickers() {
        for (var i = 0; i < this.tickets.length; i++) {
          this.initTicketSalesEndDatePicker(i);
        }
      },
      initTicketSalesEndTimePickerOnFocus(event, ticketIndex) {
        var inputEl = event.target;
        var dropdownRef = 'ticket_sales_end_time_dropdown_' + ticketIndex;
        var dropdownEl = this.$refs[dropdownRef];
        if (Array.isArray(dropdownEl)) dropdownEl = dropdownEl[0];
        if (dropdownEl && !inputEl._timepickerInit) {
          initPartTimePicker(inputEl, dropdownEl);
        }
      },
      onTicketSalesEndTimeChange(ticketIndex, event) {
        var minutes = parseTimeToMinutes(event.target.value);
        if (minutes !== null) {
          var h = Math.floor(minutes / 60);
          var m = minutes % 60;
          this.tickets[ticketIndex].sales_end_at_time = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
          event.target.value = formatMinutesToTime(minutes);
        } else {
          this.tickets[ticketIndex].sales_end_at_time = '';
          event.target.value = '';
        }
      },
      togglePoll(poll) {
        this.pollSubmitting = true;
        this.pollMessage = '';
        this.pollError = '';

        const url = EventEditConfig.togglePollUrl.replace('POLL_HASH', poll.hash);

        fetch(url, {
          method: 'POST',
          headers: {
            'X-CSRF-TOKEN': EventEditConfig.csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
          },
        })
        .then(response => {
          if (!response.ok) return response.json().then(data => { throw data; });
          return response.json();
        })
        .then(data => {
          poll.is_active = data.is_active;
          this.pollMessage = data.message;
        })
        .catch(err => {
          this.pollError = err.error || err.message || EventEditConfig.t.error;
        })
        .finally(() => {
          this.pollSubmitting = false;
        });
      },
      deletePoll(poll, index) {
        if (!confirm(EventEditConfig.deletePollQuestion)) return;

        this.pollSubmitting = true;
        this.pollMessage = '';
        this.pollError = '';

        const url = EventEditConfig.deletePollUrl.replace('POLL_HASH', poll.hash);

        fetch(url, {
          method: 'DELETE',
          headers: {
            'X-CSRF-TOKEN': EventEditConfig.csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
          },
        })
        .then(response => {
          if (!response.ok) return response.json().then(data => { throw data; });
          return response.json();
        })
        .then(data => {
          this.polls.splice(index, 1);
          this.pollMessage = data.message;
        })
        .catch(err => {
          this.pollError = err.error || err.message || EventEditConfig.t.error;
        })
        .finally(() => {
          this.pollSubmitting = false;
        });
      },
      pollOptionCount(poll, idx) {
        return poll.results[idx] || 0;
      },
      pollOptionPct(poll, idx) {
        const count = poll.results[idx] || 0;
        return poll.votes_count > 0 ? Math.round(count / poll.votes_count * 100) : 0;
      },
      pollBarStyle(poll, idx) {
        const count = poll.results[idx] || 0;
        const pct = poll.votes_count > 0 ? Math.round(count / poll.votes_count * 100) : 0;
        const maxCount = poll.votes_count > 0 ? Math.max(...poll.options.map((_, i) => poll.results[i] || 0)) : 0;
        const width = Math.max(pct, poll.votes_count > 0 ? 2 : 0);
        const color = (count === maxCount && poll.votes_count > 0) ? 'var(--brand-blue)' : '#9ca3af';
        return { width: width + '%', backgroundColor: color };
      },
      approvePollOption(poll, pendingIdx) {
        this.pollSubmitting = true;
        this.pollMessage = '';
        this.pollError = '';

        const url = EventEditConfig.approvePollOptionUrl.replace('POLL_HASH', poll.hash);

        fetch(url, {
          method: 'POST',
          headers: {
            'X-CSRF-TOKEN': EventEditConfig.csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
            'Content-Type': 'application/json',
            'Accept': 'application/json',
          },
          body: JSON.stringify({ option_index: pendingIdx }),
        })
        .then(response => {
          if (!response.ok) return response.json().then(data => { throw data; });
          return response.json();
        })
        .then(data => {
          poll.options = data.options;
          poll.pending_options = data.pending_options;
          this.pollMessage = data.message;
        })
        .catch(err => {
          this.pollError = err.error || err.message || EventEditConfig.t.error;
        })
        .finally(() => {
          this.pollSubmitting = false;
        });
      },
      rejectPollOption(poll, pendingIdx) {
        this.pollSubmitting = true;
        this.pollMessage = '';
        this.pollError = '';

        const url = EventEditConfig.rejectPollOptionUrl.replace('POLL_HASH', poll.hash);

        fetch(url, {
          method: 'POST',
          headers: {
            'X-CSRF-TOKEN': EventEditConfig.csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
            'Content-Type': 'application/json',
            'Accept': 'application/json',
          },
          body: JSON.stringify({ option_index: pendingIdx }),
        })
        .then(response => {
          if (!response.ok) return response.json().then(data => { throw data; });
          return response.json();
        })
        .then(data => {
          poll.pending_options = data.pending_options;
          this.pollMessage = data.message;
        })
        .catch(err => {
          this.pollError = err.error || err.message || EventEditConfig.t.error;
        })
        .finally(() => {
          this.pollSubmitting = false;
        });
      },
      getNextAvailableEventFieldIndex() {
        const usedIndices = Object.values(this.eventCustomFields || {}).map(f => f.index).filter(i => i);
        for (let i = 1; i <= 10; i++) {
          if (!usedIndices.includes(i)) {
            return i;
          }
        }
        return null;
      },
      addEventCustomField() {
        const fieldCount = Object.keys(this.eventCustomFields || {}).length;
        if (fieldCount >= 10) return;
        const fieldKey = 'field' + Date.now();
        const fieldIndex = this.getNextAvailableEventFieldIndex();
        this.eventCustomFields = {
          ...this.eventCustomFields,
          [fieldKey]: { name: '', name_en: '', type: 'string', required: false, index: fieldIndex }
        };
      },
      removeEventCustomField(fieldKey) {
        const newFields = { ...this.eventCustomFields };
        delete newFields[fieldKey];
        this.eventCustomFields = newFields;
      },
      getEventCustomFieldCount() {
        return Object.keys(this.eventCustomFields || {}).length;
      },
      getNextAvailableTicketFieldIndex(ticket) {
        const usedIndices = Object.values(ticket.custom_fields || {}).map(f => f.index).filter(i => i);
        for (let i = 1; i <= 10; i++) {
          if (!usedIndices.includes(i)) {
            return i;
          }
        }
        return null;
      },
      addTicketVolumeDiscount(ticketIndex) {
        const ticket = this.tickets[ticketIndex];
        ticket.volume_discount = {
          min_quantity: 2,
          type: 'percentage',
          value: 10,
        };
      },
      removeTicketVolumeDiscount(ticketIndex) {
        this.tickets[ticketIndex].volume_discount = null;
      },
      addTicketMaxPerOrder(ticketIndex) {
        this.tickets[ticketIndex].max_per_order = 1;
      },
      removeTicketMaxPerOrder(ticketIndex) {
        this.tickets[ticketIndex].max_per_order = null;
      },
      addTicketCustomField(ticketIndex) {
        const ticket = this.tickets[ticketIndex];
        if (!ticket.custom_fields) {
          ticket.custom_fields = {};
        }
        const fieldCount = Object.keys(ticket.custom_fields).length;
        if (fieldCount >= 10) return;
        const fieldKey = 'field' + Date.now();
        const fieldIndex = this.getNextAvailableTicketFieldIndex(ticket);
        ticket.custom_fields = {
          ...ticket.custom_fields,
          [fieldKey]: { name: '', name_en: '', type: 'string', required: false, index: fieldIndex }
        };
      },
      removeTicketCustomField(ticketIndex, fieldKey) {
        const ticket = this.tickets[ticketIndex];
        const newFields = { ...ticket.custom_fields };
        delete newFields[fieldKey];
        ticket.custom_fields = newFields;
      },
      reorderEventCustomFields(container) {
        const items = container.querySelectorAll('[data-event-field-key]');
        const newFields = {};
        items.forEach(item => {
          const key = item.dataset.eventFieldKey;
          if (this.eventCustomFields[key]) {
            newFields[key] = this.eventCustomFields[key];
          }
        });
        this.eventCustomFields = newFields;
      },
      reorderTicketCustomFields(ticketIndex) {
        const container = document.querySelector(`#ticket-${ticketIndex}-custom-fields`);
        if (!container) return;
        const items = container.querySelectorAll('[data-ticket-field-key]');
        const ticket = this.tickets[ticketIndex];
        const newFields = {};
        items.forEach(item => {
          const key = item.dataset.ticketFieldKey;
          if (ticket.custom_fields[key]) {
            newFields[key] = ticket.custom_fields[key];
          }
        });
        ticket.custom_fields = newFields;
      },
      initCustomFieldsSortable() {
        const self = this;
        if (typeof Sortable === 'undefined') return;

        const eventFieldsContainer = document.querySelector('#event-custom-fields-sortable');
        if (eventFieldsContainer && !eventFieldsContainer._sortableInitialized) {
          Sortable.create(eventFieldsContainer, {
            handle: '.custom-field-drag-handle',
            animation: 150,
            ghostClass: 'opacity-50',
            onEnd: () => self.reorderEventCustomFields(eventFieldsContainer),
          });
          eventFieldsContainer._sortableInitialized = true;
        }

        this.tickets.forEach((ticket, index) => {
          const ticketContainer = document.querySelector(`#ticket-${index}-custom-fields`);
          if (ticketContainer && !ticketContainer._sortableInitialized) {
            Sortable.create(ticketContainer, {
              handle: '.custom-field-drag-handle',
              animation: 150,
              ghostClass: 'opacity-50',
              onEnd: () => self.reorderTicketCustomFields(index),
            });
            ticketContainer._sortableInitialized = true;
          }
        });
      },
      getTicketCustomFieldCount(ticketIndex) {
        const ticket = this.tickets[ticketIndex];
        return Object.keys(ticket.custom_fields || {}).length;
      },
      toggleExpireUnpaid() {
        if (! this.event.expire_unpaid_tickets) {
          this.event.expire_unpaid_tickets = 24;
        } else {
          this.event.expire_unpaid_tickets = 0;
        }
      },
      toggleCuratorGroupSelection(curatorId) {
        const groupSelection = document.getElementById(`curator_group_${curatorId}`);
        if (groupSelection) {
          const checkbox = document.getElementById(`curator_${curatorId}`);
          if (checkbox && checkbox.checked) {
            groupSelection.style.display = 'block';
          } else {
            groupSelection.style.display = 'none';
          }
        }
      },
      initializeCuratorGroupSelections() {
        // Show group selection for curators that are already checked
        const curatorCheckboxes = document.querySelectorAll('input[name="curators[]"]');
        curatorCheckboxes.forEach(checkbox => {
          if (checkbox.checked) {
            const curatorId = checkbox.value;
            this.toggleCuratorGroupSelection(curatorId);
          }
        });
      },
      addIncludeDate() {
        this.recurringIncludeDates.push('');
        this.$nextTick(() => {
          this.$nextTick(() => {
            const items = document.querySelectorAll('#recurring-include-dates-items .datepicker-include-date');
            const lastInput = items[items.length - 1];
            if (lastInput && !lastInput._flatpickr) {
              this.initDatePickerOnInput(lastInput, 'include', this.recurringIncludeDates.length - 1);
            }
          });
        });
      },
      removeIncludeDate(index) {
        document.querySelectorAll('#recurring-include-dates-items .datepicker-include-date').forEach(input => {
          if (input._flatpickr) input._flatpickr.destroy();
        });
        this.recurringIncludeDates.splice(index, 1);
        if (this.recurringIncludeDates.length > 0) {
          this.initAllRecurringDatePickers();
        }
      },
      addExcludeDate() {
        this.recurringExcludeDates.push('');
        this.$nextTick(() => {
          this.$nextTick(() => {
            const items = document.querySelectorAll('#recurring-exclude-dates-items .datepicker-exclude-date');
            const lastInput = items[items.length - 1];
            if (lastInput && !lastInput._flatpickr) {
              this.initDatePickerOnInput(lastInput, 'exclude', this.recurringExcludeDates.length - 1);
            }
          });
        });
      },
      removeExcludeDate(index) {
        document.querySelectorAll('#recurring-exclude-dates-items .datepicker-exclude-date').forEach(input => {
          if (input._flatpickr) input._flatpickr.destroy();
        });
        this.recurringExcludeDates.splice(index, 1);
        if (this.recurringExcludeDates.length > 0) {
          this.initAllRecurringDatePickers();
        }
      },
      initDatePickerOnInput(input, type, index) {
        const arr = type === 'include' ? this.recurringIncludeDates : this.recurringExcludeDates;
        const defaultDate = arr[index] || null;

        if (defaultDate) {
          input.removeAttribute('value');
        }

        var f = flatpickr(input, {
          allowInput: true,
          enableTime: false,
          altInput: true,
          altFormat: "M j, Y",
          dateFormat: "Y-m-d",
          defaultDate: defaultDate,
          onChange: (selectedDates, dateStr) => {
            arr[index] = dateStr;
          }
        });

        if (f._input) {
          f._input.onkeydown = () => false;
        }

        if (!defaultDate) {
          f.open();
        }
      },
      initAllRecurringDatePickers() {
        this.$nextTick(() => {
          this.$nextTick(() => {
            document.querySelectorAll('#recurring-include-dates-items .datepicker-include-date').forEach((input, i) => {
              if (!input._flatpickr) {
                this.initDatePickerOnInput(input, 'include', i);
              }
            });
            document.querySelectorAll('#recurring-exclude-dates-items .datepicker-exclude-date').forEach((input, i) => {
              if (!input._flatpickr) {
                this.initDatePickerOnInput(input, 'exclude', i);
              }
            });
          });
        });
      },
      initializeRecurringEndDatePicker() {
        // Use multiple nextTick calls to ensure Vue has fully rendered the v-if element
        this.$nextTick(() => {
          this.$nextTick(() => {
            const endDateInput = document.querySelector('.datepicker-end-date');
            // Make sure element exists and is not already initialized
            if (endDateInput && !endDateInput._flatpickr) {
              // Get the value from Vue model or input's value attribute
              const inputValue = this.event.recurring_end_value || endDateInput.value || null;
              
              // Clear the value attribute - flatpickr will set it via defaultDate
              if (inputValue) {
                endDateInput.removeAttribute('value');
              }
              
              var f = flatpickr(endDateInput, {
                allowInput: true,
                enableTime: false,
                altInput: true,
                altFormat: "M j, Y",
                dateFormat: "Y-m-d",
                defaultDate: inputValue,
                onChange: (selectedDates, dateStr, instance) => {
                  // Update Vue model with the actual value (YYYY-MM-DD format)
                  this.event.recurring_end_value = dateStr;
                }
              });
              
              // https://github.com/flatpickr/flatpickr/issues/892#issuecomment-604387030
              if (f._input) {
                f._input.onkeydown = () => false;
              }
            }
          });
        });
      },
    },
    computed: {
      // The performers' names when this form is a Duplicate (EventFormPage::copiedLineup()) whose
      // name was changed while its lineup was not, and '' otherwise. An organiser who made each
      // week's show from last week's credited one band on five events. Quiet for a residency:
      // a new name that names one of the performers, or the lineup changed in any way.
      copiedLineupNotice() {
        var copied = EventEditConfig.copiedLineup;
        if (!copied || this.copiedLineupKept) return '';
        var own = this.roleEncodedId;
        var members = this.selectedMembers.filter(function (m) { return m && m.id && m.id !== own; });
        var ids = members.map(function (m) { return m.id; });
        if (ids.length !== copied.ids.length || copied.ids.some(function (id) { return ids.indexOf(id) === -1; })) return '';
        var name = (this.eventName || '').trim();
        if (name === '' || name === String(copied.name || '').trim()) return '';
        var lower = name.toLocaleLowerCase();
        if (members.some(function (m) { var n = String(m.name || '').trim().toLocaleLowerCase(); return n !== '' && lower.indexOf(n) !== -1; })) return '';
        return members.map(function (m) { return m.name; }).filter(Boolean).join(', ');
      },
      ticketsNeedPro() {
        return this.cannotSellPaid
          && this.event.tickets_enabled
          && this.tickets.some(ticket => parseFloat(ticket.price) > 0);
      },
      galleryRecurringHint() {
        return this.isRecurring ? this.galleryRecurringText : '';
      },
      recentVenues() {
        return this.recentVenueIds.map((id) => this.venues.find(function (venue) { return venue.id === id; })).filter(Boolean);
      },
      // Saved venues whose name holds what is being typed as a new one.
      venueNameMatches() {
        var typed = (this.venueName || '').trim().toLowerCase();
        if (this.selectedVenue || this.venueType !== 'create_new' || typed.length < 2) {
          return [];
        }
        return this.venues.filter(function (venue) {
          return (venue.name || '').toLowerCase().indexOf(typed) !== -1;
        }).slice(0, 3);
      },
      // Which of the three ticket choices is on, read from the Tickets tab's own mode.
      ticketChoice() {
        if (this.ticketMode === 'tickets' || this.ticketMode === 'rsvp') {
          return this.ticketMode;
        }
        // "Tickets elsewhere" is on because it was saved with something in it or because its tile
        // was pressed, never because of what its fields hold right now: clearing the link to
        // retype it must not make the field disappear.
        return this.externalChosen ? 'external' : null;
      },
      // "Sold: 42/120" beside the tab's title, once anything has sold.
      ticketSoldLine() {
        var self = this;
        if (! this.event.tickets_enabled) { return ''; }
        var sold = this.tickets.reduce(function (n, t) { return n + self.soldCount(t); }, 0);
        if (! sold) { return ''; }
        var capped = ! this.isRecurring && this.tickets.length > 0 && this.tickets.every(function (t) { return parseInt(t.quantity, 10) > 0; });
        var total = this.tickets.reduce(function (n, t) { return n + (parseInt(t.quantity, 10) || 0); }, 0);
        return this.tabLabels.sold + ': ' + sold + (capped ? '/' + total : '');
      },
      // "164 sold" beside the tab's name (the 2026-11 redesign).
      ticketSoldCount() {
        var self = this;
        if (! this.event.tickets_enabled) { return 0; }
        return this.tickets.reduce(function (n, t) { return n + self.soldCount(t); }, 0);
      },
      // "180 tickets · $4,800 if all sell": only when every type has a quantity and a date.
      ticketCapacityLine() {
        // Per date on a recurring event, which is what each type's quantity is.
        if (! this.event.tickets_enabled || ! this.tickets.length) { return ''; }
        var all = this.tickets.every(function (t) { return parseInt(t.quantity, 10) > 0; });
        if (! all) { return ''; }
        var total = 0, money = 0;
        this.tickets.forEach(function (t) {
          var q = parseInt(t.quantity, 10) || 0;
          total += q;
          money += q * (parseFloat(t.price) || 0);
        });
        return this.capacityTemplate.replace(':count', total).replace(':amount', this.ticketMoney(money));
      },
      // One line for each row of the Tickets tab, from what is on screen.
      ticketRows() {
        var e = this.event;
        var names = function (list, key) {
          return list.map(function (item) { return (item[key] || '').trim(); }).filter(Boolean).join(', ');
        };
        var payment;
        if (this.anyTicketPriced && this.paymentWarningIsStripe) {
          // The band above the types says what it costs; the row says only how it stands, in the
          // row's own grey (the 2026-11 design).
          payment = { text: this.tabLabels.stripe_not_connected, empty: false };
        } else if (this.anyTicketPriced && this.paymentWarning) {
          payment = { text: this.paymentWarning, warn: true };
        } else if (this.anyTicketPriced && ! this.paymentLabels[e.payment_method]) {
          // A saved method this page no longer offers: the row used to say only "USD".
          payment = { text: this.tabLabels.choose_payment, warn: true };
        } else {
          payment = { text: [this.paymentLabels[e.payment_method], e.ticket_currency_code].filter(Boolean).join(' \u00b7 '), empty: false };
        }
        // What is on, by each one's own label. A saved event's per-order fields count on any plan:
        // below Pro the row holds their upsell, not their editor, but buyers are still asked them. A
        // new event below Pro (a copy, a template) cannot post them, so its fields do not count.
        var C = this.tabLabels.checkout;
        var asked = [];
        if (e.ask_phone) { asked.push(C.ask_phone); }
        // Donations first: they change what a buyer pays, the rest only what they are asked.
        if (e.donations_enabled && e.tickets_enabled && ! e.rsvp_enabled) { asked.push(C.donations); }
        if ((this.isPro || this.eventExists) && this.eventCustomFields && Object.keys(this.eventCustomFields).length) { asked.push(C.custom_fields); }
        if (this.individualTicketsOn) { asked.push(C.individual_tickets); }
        if (e.tickets_enabled && (e.terms_url || '').trim()) { asked.push(C.terms_url); }
        if ((e.ticket_notes || '').trim()) { asked.push(e.tickets_enabled ? C.ticket_notes : C.registration_notes); }
        // The sales dates first: they are what this row is opened for, and the line is cut at its
        // end. They live on the types; Expire unpaid only where the row shows it.
        var S = this.tabLabels.sales_rules;
        var rules = [];
        if (this.tickets.some(function (ticket) { return ticket.sales_start_at_date || ticket.sales_end_at_date; })) { rules.push(S.sales_dates); }
        if (e.sell_after_start) { rules.push(S.sell_after_start); }
        if (e.show_unavailable_tickets) { rules.push(S.show_unavailable); }
        if (this.hasLimitedPaidTickets && this.showExpireUnpaid) { rules.push(S.expire_unpaid); }
        // A row with nothing in it says "None": naming what could be in it ("Phone number, custom
        // fields, notes") read as though those were on.
        var line = function (list) {
          return list.length ? { text: list.join(', '), empty: false } : { text: this.tabLabels.none, empty: true };
        }.bind(this);
        // The plan the event uses, by its name; a band no ticket prices is said on the row too.
        var plan = this.selectedSeatingPlan;
        var seating = plan
          ? { text: plan.name, empty: false, warn: this.unmappedSeatingBands.length > 0 }
          : { text: this.tabLabels.none, empty: true };
        return {
          seating: seating,
          payment: payment,
          checkout: line(asked),
          sales_rules: line(rules),
          promo_codes: names(this.promoCodes, 'code') ? { text: names(this.promoCodes, 'code'), empty: false } : { text: this.tabLabels.none, empty: true },
          add_ons: names(this.addons, 'type') ? { text: names(this.addons, 'type'), empty: false } : { text: this.tabLabels.none, empty: true },
        };
      },
      // Ticket presets: the one the tab stands on, and what the team's tab says about it.
      presetChosen() {
        var self = this;
        return this.presets.find(function (preset) { return preset.id === self.presetLit; }) || null;
      },
      // The tab's way of signing up is the chosen preset's (TicketPreset::effectiveKind()).
      presetFitsMode() {
        var chosen = this.presetChosen;
        return !! chosen && (chosen.kind === 'none' ? null : chosen.kind) === this.ticketChoice;
      },
      presetsUnusable() {
        return this.presets.filter(function (preset) { return ! preset.usable; });
      },
      presetShowsCustom() {
        return this.eventIsSaved && this.presetSaved === '';
      },
      presetStaleShown() {
        return this.presetStale && ! this.presetFrozen && this.presetSaved !== '' && this.presetLit === this.presetSaved && ! this.presetApply;
      },
      // What the event will have: its own tickets until a preset is pressed.
      presetPicked() {
        var chosen = this.presetChosen;
        if (chosen && (this.presetApply || ! this.eventIsSaved)) {
          return { tickets: chosen.tickets_line, payment: chosen.payment_line };
        }
        return { tickets: this.presetEvent.tickets, payment: this.presetEvent.payment };
      },
      // What a preset decides, as TicketPreset::matches() compares it: a change to any of it by
      // hand means the tab no longer stands on the preset.
      presetFingerprint() {
        var e = this.event;
        return JSON.stringify([this.ticketMode, e.ticket_currency_code || '', e.payment_method || '', e.payment_instructions || '', e.rsvp_limit || '',
          this.tickets.map(function (t) { return [t.type || '', t.price === null || t.price === '' || t.price === undefined ? null : Number(t.price), t.quantity || null]; })]);
      },
      // "Saving replaces this event's tickets with Special's": a preset pressed on a saved event.
      presetReplaces() {
        var chosen = this.presetChosen;
        if (! this.eventIsSaved) {
          return '';
        }
        if (this.presetLocked) {
          return chosen && this.presetApply ? this.presetWords.replaces.split(':preset').join(chosen.label) : '';
        }
        // Pressed, then switched to free registration or Not needed: Save deletes the types, and the
        // bar's own lines say so.
        if (this.ticketMode !== 'tickets') {
          return '';
        }
        var label = chosen && this.presetLit !== this.presetSaved ? chosen.label : (this.presetRebuilt ? this.presetPressed : '');
        return label && this.savedTicketTypes > 0 ? this.presetWords.replaces.split(':preset').join(label) : '';
      },
      // "Also updates the preset Regular" / "Also adds the preset Late night".
      presetSaveNote() {
        if (! this.savePreset.on) {
          return '';
        }
        // No name: the preset the tab stands on, which the save links the event to, else the
        // default (TicketPresets::saveFromEvent()).
        var name = (this.savePreset.name || '').trim()
          || (this.presetChosen || this.presets.find(function (p) { return p.is_default; }) || { label: this.presetWords.usual }).label;
        var exists = this.presets.some(function (preset) { return preset.label.toLowerCase() === name.toLowerCase(); });
        return (exists ? this.presetWords.updates : this.presetWords.adds).split(':preset').join(name);
      },
      anyTicketPriced() {
        return this.tickets.some(function (ticket) { return parseFloat(ticket.price) > 0; })
          // A free ticket with a donation takes money too, so it needs a way to pay as much.
          || (!! this.event.donations_enabled && ! this.event.rsvp_enabled);
      },
      // Donations are paid only through a gateway that charges the whole order online
      // (Event::DONATION_GATEWAYS).
      donationGatewayOk() {
        return EventEditConfig.donationGateways.indexOf(this.event.payment_method) !== -1;
      },
      // The amounts checkout offers when none are typed, for the currency chosen on this page.
      donationPlaceholders() {
        const defaults = EventEditConfig.defaultDonationAmounts;
        return defaults[String(this.event.ticket_currency_code || 'USD').toUpperCase()] || defaults.USD;
      },
      // EventRepo::saveEvent() turns Individual tickets off when any ticket type is a pass.
      hasPassTicket() {
        return !! this.event.tickets_enabled && this.tickets.some(function (ticket) { return !! ticket.is_pass; });
      },
      // Individual tickets is free on free registration and Pro with tickets, as
      // EventRepo::saveEvent() rules: below Pro it cannot be turned on while tickets are on.
      individualTicketsPlanLocked() {
        return ! this.isPro && !! this.event.tickets_enabled;
      },
      // What the switch shows and posts. Under the plan lock only an event that was SAVED selling
      // with it keeps it (a lapsed Pro event), which is what the server keeps; one turned on under
      // free registration is off once tickets are on, and back when they are off again.
      individualTicketsOn() {
        return !! this.event.individual_tickets && ! this.hasPassTicket
          && (! this.individualTicketsPlanLocked || this.savedIndividualTicketsSold);
      },
      // Page content: a line for each of its rows, and the tab's, from what is on screen now.
      pageRows() {
        var L = this.tabLabels;
        var F = this.pageFlags;
        var photos = this.galleryStore.state.images.length;
        var gallery;
        if (F.galleryMode === 'locked') {
          // Locked: the plain state, not an invitation to add photos the plan does not allow.
          gallery = { text: L.none, empty: true };
        } else if (F.galleryMode === 'downgraded' && photos) {
          gallery = { text: L.gallery_hidden, warn: true };
        } else if (photos) {
          gallery = { text: this.galleryStripCount, empty: false };
        } else {
          gallery = { text: L.gallery_prompt, empty: true };
        }

        var sponsorNames = this.eventSponsors.map(function (sponsor) { return (sponsor.name || '').trim(); }).filter(Boolean).join(', ');
        var sponsors;
        var sponsorsPart = '';
        if (! F.sponsorsUnlocked) {
          // Neither schedule's plan has sponsors: a save clears what the event stored, so the row
          // says that, and nothing else when nothing is stored.
          sponsors = this.savedSponsorCount > 0 ? { text: L.saving_removes_sponsors, warn: true } : { text: L.none, empty: true };
        } else if (this.event.sponsor_mode === 'none' || (this.event.sponsor_mode === 'custom' && ! this.eventSponsors.length)) {
          // Chosen, or its own list with nobody in it yet: the event's page shows none.
          sponsors = { text: L.no_sponsors, empty: false };
          sponsorsPart = L.no_sponsors;
        } else if (this.event.sponsor_mode === 'custom') {
          sponsors = { text: sponsorNames || L.sponsors, empty: false };
          sponsorsPart = L.sponsors + ': ' + (sponsorNames || this.eventSponsors.length);
        } else {
          sponsors = { text: L.same_as_schedule, empty: true };
        }

        // The tab: what the rows hold, sponsor names said as sponsors so they do not read as
        // people; a prompt when nothing is chosen; the rows' names when every one is locked.
        var shown = [];
        var locked = [];
        if (F.gallery) { shown.push(L.gallery); if (F.galleryMode === 'locked') { locked.push(L.gallery); } }
        if (F.sponsors) { shown.push(L.sponsors); if (! F.sponsorsUnlocked) { locked.push(L.sponsors); } }
        var parts = [];
        if (F.gallery && F.galleryMode !== 'locked' && photos) { parts.push(this.galleryStripCount); }
        if (F.sponsors && sponsorsPart) { parts.push(sponsorsPart); }
        var tab;
        if (shown.length && locked.length === shown.length) {
          tab = { text: shown.join(', '), empty: true };
        } else if (parts.length) {
          tab = { text: parts.join(' \u00b7 '), empty: false };
        } else {
          tab = { text: F.gallery && F.galleryMode !== 'locked' ? L.gallery_prompt : shown.join(', '), empty: true };
        }

        return { gallery: gallery, sponsors: sponsors, tab: tab };
      },
      // The Translation row's line while it is folded: what was changed under a correction first,
      // then what was corrected, else that it is all automatic.
      translationSummary() {
        if (! this.translation) {
          return { text: '', marked: false, warn: false };
        }
        var L = this.translation.labels, F = this.translation.fields;
        var stale = [], manual = [], any = false;
        Object.keys(F).forEach(function (key) {
          var f = F[key];
          if (f.saved) { any = true; }
          if (! f.manual || f.action === 'auto') { return; }
          (f.stale && f.action !== 'keep' ? stale : manual).push(f.label);
        });
        if (stale.length) {
          return { text: L.changed + ': ' + stale.join(', '), marked: true, warn: true };
        }
        if (manual.length) {
          return { text: L.corrected + ': ' + manual.join(', '), marked: true, warn: false };
        }
        return { text: any ? L.automatic : L.not_yet, marked: false, warn: false };
      },
      // A correction whose original is being changed on this page: Save keeps it as written, and
      // the bar says so, so nobody expects the translation to follow the new text.
      translationStays() {
        if (! this.translation) {
          return '';
        }
        var F = this.translation.fields;
        var even = function (text) { return (text || '').replace(/\r\n?/g, '\n').trim(); };
        var names = Object.keys(F).filter(function (key) {
          var f = F[key];
          return f.manual && ! f.action && typeof f.current === 'string' && even(f.current) !== '' && even(f.current) !== even(f.original);
        }).map(function (key) { return F[key].label; });
        return names.length ? this.translation.labels.stays.replace(':fields', names.join(', ')) : '';
      },
      // The corrections a save gives back to the automatic translation, for the save bar.
      translationResets() {
        if (! this.translation) {
          return '';
        }
        var F = this.translation.fields;
        // Reset pressed, or the box emptied, which Save reads the same way (translationPost()).
        var givenBack = function (key) {
          var f = F[key];
          return f.action === 'auto' || (f.editing && (f.text || '').trim() === '' && (f.manual || f.saved));
        };
        var label = function (key) { return F[key].label; };
        var corrected = Object.keys(F).filter(function (key) { return givenBack(key) && F[key].manual; }).map(label);
        var automatic = Object.keys(F).filter(function (key) { return givenBack(key) && ! F[key].manual; }).map(label);
        var L = this.translation.labels;
        return [
          corrected.length ? L.resets.replace(':fields', corrected.join(', ')) : '',
          automatic.length ? L.retranslates.replace(':fields', automatic.join(', ')) : '',
        ].filter(Boolean).join(' ');
      },
      // One line per tab, from what is on screen now and not from what was saved. Names mean in
      // use; an empty tab asks only where adding is the next step; a warning comes first and turns
      // the line amber; the rest in order of use, as the line is cut at its end.
      tabSummaries() {
        var L = this.tabLabels;
        var self = this;
        var names = function (list, key) {
          return list.map(function (item) { return (item[key] || '').trim(); }).filter(Boolean).join(', ');
        };
        var dot = ' · ';

        // When, then where. A series is said by its weekday and time: the first date alone read as
        // a one-off. The preview's own words when it has them; the date alone when it has not (no
        // schedule time zone, or a multi-day event from midnight), never the prompt over a date.
        var when = '';
        var start = (this.startsAt || '').match(/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/);
        if (start) {
          var startDate = new Date(+start[1], +start[2] - 1, +start[3], +start[4], +start[5]);
          var locale = document.documentElement.lang || undefined;
          try {
            if (this.isRecurring) {
              when = L.recurring + dot + new Intl.DateTimeFormat(locale, { weekday: 'short', hour: 'numeric', minute: '2-digit' }).format(startDate);
            } else {
              when = this.whenLabel || new Intl.DateTimeFormat(locale, { weekday: 'short', month: 'short', day: 'numeric' }).format(startDate);
            }
          } catch (e) {
            when = this.whenLabel;
          }
        }
        // A venue schedule's own events are at that venue: naming it again says nothing.
        var where = [
          this.isInPerson && ! this.roleIsVenue ? (this.venueName || this.venueAddress1 || this.venueCity || '').trim() : '',
          this.isOnline ? L.online : '',
        ].filter(Boolean).join(dot);
        var details = when ? { text: [when, where].filter(Boolean).join(dot), empty: false } : { text: L.when_prompt, empty: true };

        var tickets;
        if (this.presetLocked) {
          // A bound team member's tab: the preset pressed, or what the event has.
          var picked = this.presetChosen;
          tickets = { text: picked && (this.presetApply || ! this.eventIsSaved) ? picked.chip : (picked ? picked.label + dot + this.presetEvent.types : this.presetEvent.types), empty: false };
        } else if (this.presetFitsMode
          && (! this.eventIsSaved || this.presetLit !== this.presetSaved || this.presetRebuilt)
          && ! this.tickets.some(function (t) { return self.soldCount(t) > 0; })) {
          // A preset just pressed (or a new event's default). A saved event keeps saying what it
          // has, which may be older prices than the preset's.
          tickets = { text: this.presetChosen.chip, empty: false };
        } else if (this.event.tickets_enabled) {
          var sold = this.tickets.reduce(function (n, t) { return n + self.soldCount(t); }, 0);
          // "42/120" only where there is one pool to be out of: a recurring event sells each date
          // on its own.
          var capped = ! this.isRecurring && this.tickets.length > 0 && this.tickets.every(function (t) { return parseInt(t.quantity, 10) > 0; });
          var total = this.tickets.reduce(function (n, t) { return n + (parseInt(t.quantity, 10) || 0); }, 0);
          var parts = [];
          if (sold > 0) { parts.push(L.sold + ': ' + sold + (capped ? '/' + total : '')); }
          // Sell tickets chosen on a new type with no price typed yet: "Paid · price not set",
          // not "Free", which is what the empty price would otherwise read as.
          var unpriced = this.tickets.length > 0 && this.tickets.every(function (t) { return ! t.id && (t.price === '' || t.price === null || t.price === undefined); });
          parts.push(unpriced ? L.paid_price_not_set : this.ticketTypesLine);
          tickets = { text: parts.join(dot), empty: false };
        } else if (this.event.rsvp_enabled) {
          tickets = { text: L.free_registration + (this.event.rsvp_limit ? dot + L.limit + ': ' + this.event.rsvp_limit : ''), empty: false };
        } else if ((this.event.registration_url || '').trim()) {
          var link = this.event.registration_url.trim();
          try { link = new URL(link).hostname.replace(/^www\./, ''); } catch (e) {}
          tickets = { text: link, empty: false };
        } else {
          tickets = { text: L.no_tickets, empty: true };
        }

        // A row's warning is the tab's: photos hidden by a lapsed plan, sponsors a save will clear.
        var page = this.pageRows;
        var pageTab = page.gallery.warn ? page.gallery : (page.sponsors.warn ? page.sponsors : page.tab);

        // Who can see it, then the rest. A calendar the event should be in and is not is the one
        // thing here to act on, so it goes first and the line is amber.
        var listingParts = [L.visibility[this.visibility], this.categoryLabel].concat(this.alsoListedOn);
        var listing = this.calendarSummary
          ? { text: [this.calendarSummary].concat(listingParts).filter(Boolean).join(dot), empty: false, warn: true }
          : { text: listingParts.filter(Boolean).join(dot), empty: false };

        return {
          'section-details': details,
          'section-tickets': tickets,
          'section-participants': this.selectedMembers.length
            ? { text: names(this.selectedMembers, 'name'), empty: false, warn: !!this.copiedLineupNotice }
            : { text: L.participants_prompt, empty: true },
          'section-agenda': this.eventParts.length
            ? { text: names(this.eventParts, 'name') || L.parts + ': ' + this.eventParts.length, empty: false }
            : { text: L.agenda_prompt, empty: true },
          'section-page': pageTab,
          'section-listing': listing,
          'section-engagement': this.engagementTab,
        };
      },
      // "General $20, VIP $45", or "$20" for one unnamed type: what TicketPresets::eventTypesLine()
      // says on the server, never the tab's own name.
      ticketTypesLine() {
        var L = this.tabLabels;
        var self = this;
        var currency = this.event.ticket_currency_code || 'USD';
        return this.tickets
          .filter(function (t) { return t.id || (t.type || '').trim() || parseFloat(t.price) > 0; })
          .map(function (t) {
            var price = parseFloat(t.price) > 0 ? self.formatMoney(t.price, currency) : L.free;
            var type = (t.type || '').trim();
            return type ? type + ' ' + price : price;
          })
          .join(', ') || L.free;
      },
      // Engagement: what waits to be reviewed (amber), the polls, then whether fan content and
      // feedback follow the schedule or what the event has on. Carpool is a list of offers here,
      // not a switch, so it is not named.
      engagementTab() {
        var L = this.tabLabels, E = L.engagement, s = this.engagementSettings;
        var dot = ' · ';
        var parts = [];
        if (this.fanContentPending > 0) { parts.push(L.to_review + ': ' + this.fanContentPending); }
        if (this.polls && this.polls.length) { parts.push(L.polls + ': ' + this.polls.length); }
        var inheritedOnly = true;
        if (E.settings_on_plan) {
          var keys = Object.keys(E.names).concat(['feedback_enabled']);
          if (keys.every(function (key) { return s[key] === ''; })) {
            parts.push(L.same_as_schedule);
          } else {
            inheritedOnly = false;
            var inherited = this.engagementInherited;
            var inForce = function (key) { return s[key] === '' ? !! inherited[key] : s[key] === '1'; };
            var on = Object.keys(E.names).filter(inForce).map(function (key) { return E.names[key]; }).join(', ');
            var kinds = [on, inForce('feedback_enabled') ? L.feedback : ''].filter(Boolean);
            parts.push(kinds.length ? kinds.join(dot) : L.all_off);
          }
        }
        if (! parts.length) {
          return { text: L.engagement_prompt, empty: true };
        }
        return {
          text: parts.join(dot),
          // Only the schedule's settings, and nothing of the event's own: said quietly.
          empty: inheritedOnly && ! this.fanContentPending && ! (this.polls && this.polls.length),
          warn: this.fanContentPending > 0,
        };
      },
      // What the save bar says. It answers one question: what will Save do, or what is in its way.
      barStatus() {
        var L = this.tabLabels;
        var self = this;
        var asTabs = function (ids) {
          return ids.filter(function (id) { return L.tabs[id]; }).map(function (id) { return { id: id, label: L.tabs[id] }; });
        };

        if (this.heldNotice) {
          return { kind: 'text', text: L.save_first, strong: true };
        }
        if (this.sectionErrors.length) {
          return { kind: 'tabs', label: L.check, tabs: asTabs(this.sectionErrors) };
        }
        // What saving will remove. Said before anything else that is not an error, and all of it.
        var removes = [];
        // A preset pressed on a saved event says what it replaces, once, in place of the two lines
        // about switching tickets off.
        if (this.presetReplaces) {
          removes.push(this.presetReplaces);
        } else {
          if (this.savedTicketMode === 'tickets' && this.savedTicketTypes > 0 && this.ticketMode !== 'tickets') {
            removes.push(L.saving_removes_tickets);
          }
          if (this.savedTicketMode === 'tickets' && this.savedAddonCount > 0 && this.ticketMode !== 'tickets') {
            removes.push(L.saving_removes_addons);
          }
        }
        if (this.presetSaveNote) {
          removes.push(this.presetSaveNote);
        }
        if (! this.agendaShowTimes && this.eventParts.some(function (part) { return part.start_time || part.end_time; })) {
          removes.push(L.saving_removes_times);
        }
        // A translation corrected by hand that Reset gives back to the automatic one.
        if (this.translationResets) {
          removes.push(this.translationResets);
        }
        if (this.faqRemoves) {
          removes.push(this.faqRemoves);
        }
        // Its own sponsors go when the tiles leave them. They also go on ANY save while neither
        // schedule's plan has sponsors (EventRepo::saveEvent() clears them then, as it always has):
        // that is no change of anybody's, so it is a standing note beside whatever the bar says
        // next, never in its place, or the bar of a downgraded event could not say a save
        // publishes it, nor which tabs are unsaved.
        var standing = '';
        if (this.savedSponsorCount > 0 && ! this.pageFlags.sponsorsUnlocked) {
          standing = L.saving_removes_sponsors;
        } else if (this.savedSponsorCount > 0 && this.event.sponsor_mode !== 'custom') {
          removes.push(L.saving_removes_sponsors);
        }
        // Not a removal: a correction kept while its original changes (translationStays).
        standing = [standing, this.translationStays, this.faqStanding].filter(Boolean).join(' ');
        var withStanding = function (text) { return [text, standing].filter(Boolean).join(' '); };
        if (removes.length) {
          return { kind: 'text', text: withStanding(removes.join(' ')), strong: true };
        }
        if (! this.eventIsSaved) {
          return {
            kind: 'new',
            visibility: L.visibility[this.visibility],
            // The tickets a new event will have, named, so a default preset is never taken unseen.
            // A bound member's tab shows no mode: the tile they pressed is what Save applies.
            tickets: this.presetChosen && (this.presetLocked || this.presetFitsMode) ? this.presetChosen.chip : '',
          };
        }
        if (this.visibility !== this.savedVisibility && (this.visibility === 'public' || this.savedVisibility === 'public')) {
          return { kind: 'text', text: withStanding(this.visibility === 'public' ? L.saving_publishes : L.saving_hides), strong: !! standing };
        }
        var dirty = Object.keys(this.sectionDirty).filter(function (id) { return self.sectionDirty[id]; });
        if (dirty.length) {
          return { kind: 'tabs', label: L.unsaved, tabs: asTabs(dirty), note: standing };
        }
        // Unsaved, with no tab to name (a change made by script, or to something outside the tabs):
        // still never "No unsaved changes".
        if (this.isDirty) {
          return { kind: 'text', text: withStanding(L.unsaved_changes), strong: !! standing };
        }
        if (standing) {
          return { kind: 'text', text: standing, strong: true };
        }
        return { kind: 'text', text: L.no_unsaved, quiet: true };
      },
      saveLabel() {
        if (this.visibility === 'draft' || this.visibility === 'internal') {
          return this.tabLabels.save_draft;
        }
        // The first save of a public event puts it in front of people: the button says so, where
        // only a quiet "Visibility: Public" in the bar did.
        return ! this.eventIsSaved && this.visibility === 'public' ? this.tabLabels.publish : this.tabLabels.save;
      },
      // A chosen venue on one line: its name, street and city, whichever it has.
      pickedVenueLine() {
        // A venue named after its address says the street once, not "street, street, town".
        const seen = new Set();
        return [this.venueName, this.venueAddress1, this.venueCity].filter((part) => {
          const key = (part || '').trim().toLowerCase();
          if (!key || seen.has(key)) return false;
          seen.add(key);
          return true;
        }).join(', ');
      },
      galleryStripCount() {
        const count = this.galleryStore.state.images.length;
        return count === 1 ? this.galleryStripLabels.one : this.galleryStripLabels.many.replace(':count', count);
      },
      galleryFinishingText() {
        return this.galleryFinishingLabel.replace(':count', this.galleryStore.pendingCount());
      },
      /**
       * The bands offered by the plan currently attached to this event.
       *
       * Empty when no plan is selected, which is what hides the per-ticket band select entirely -
       * an event with no seat map should look exactly as it did before this feature existed.
       */
      seatingBands() {
        const id = this.event.seating_plan_id;
        if (!id) return [];
        const plan = (this.seatingPlanOptions || []).find(p => String(p.id) === String(id));
        return plan ? plan.bands : [];
      },

      /** The whole option row for the attached plan, or null. */
      selectedSeatingPlan() {
        const id = this.event.seating_plan_id;
        if (!id) return null;

        return (this.seatingPlanOptions || []).find(p => String(p.id) === String(id)) || null;
      },

      /**
       * Bands of the attached plan that no ticket prices.
       *
       * Those sections exist, hold seats, and are unsellable - the docs call this "the usual reason
       * a freshly attached plan shows fewer seats than expected", and until now the only surface
       * that ever said so was a box-office refusal at the counter.
       */
      unmappedSeatingBands() {
        if (!this.selectedSeatingPlan) return [];

        const priced = new Set((this.tickets || []).filter(t => t.seating_band).map(t => String(t.seating_band)));

        return this.seatingBands.filter(band => !priced.has(String(band)));
      },

      unmappedBandWarning() {
        const plan = this.selectedSeatingPlan;
        const bands = this.unmappedSeatingBands;
        const seats = bands.reduce((n, b) => n + ((plan && plan.bandCounts && plan.bandCounts[b]) || 0), 0);

        return EventEditConfig.t.seating_bands_unmapped
          .replace(':bands', bands.join(', '))
          .replace(':count', String(seats));
      },

      /**
       * Does the payment schedule finish with enough runway before the event?
       *
       * Returns null when there is nothing to judge (no start date yet), true when it fits and
       * false when the last payment would land too late. Mirrors
       * InstallmentService::scheduleFitsBeforeEvent(); the server re-checks regardless, since the
       * API and the importers never see this form.
       */
      installmentSchedulePreview() {
        if (! this.event.installments_enabled || ! this.event.starts_at) return null;

        const count = parseInt(this.event.installment_count) || 0;
        if (count < 2) return null;

        const start = new Date(this.event.starts_at.replace(' ', 'T') + 'Z');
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
        const days = Math.max(7, parseInt(this.event.installment_final_days_before) || 14);
        const deadline = new Date(start.getTime() - days * 86400000);

        return { last: last, deadline: deadline, fits: last <= deadline, start: start, count: count };
      },
      installmentPreviewFits() {
        const p = this.installmentSchedulePreview;
        return p === null ? null : p.fits;
      },
      installmentPreviewText() {
        const p = this.installmentSchedulePreview;
        if (p === null) return '';

        const fmt = (d) => d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });

        if (! p.fits) {
          return EventEditConfig.t.installments_does_not_fit
            .replace(':count', p.count)
            .replace(':last', fmt(p.last))
            .replace(':event', fmt(p.start));
        }

        return EventEditConfig.t.installment_preview
          .replace(':first', EventEditConfig.t.due_today)
          .replace(':count', p.count - 1)
          .replace(':last', fmt(p.last));
      },
      visibility: {
        get() {
          if (this.event.is_internal) return 'internal';
          if (this.event.is_draft) return 'draft';
          if (this.event.is_private) return 'unlisted';
          return 'public';
        },
        set(v) {
          this.event.is_internal = (v === 'internal');
          this.event.is_private = (v === 'unlisted');
          this.event.is_draft = (v === 'draft' || v === 'internal');
          if (v !== 'unlisted') this.event.event_password = '';
        },
      },
      // A new event is ready to publish once it has a name, a date and a start (startsAt is
      // written only when both of the last are there); until then its button is faded.
      newEventIncomplete() {
        return ! this.eventIsSaved && ! ((this.eventName || '').trim() && this.startsAt);
      },
      boostCanEnable() {
        return this.eventName && this.startsAt && new Date(this.startsAt) > new Date();
      },
      boostDynamicReason() {
        if (!this.eventName || !this.startsAt) return EventEditConfig.t.boost_requires_name_and_date;
        if (new Date(this.startsAt) <= new Date()) return EventEditConfig.t.boost_past_event;
        return '';
      },
      filteredMembers() {
        return this.members.filter(member => !this.selectedMembers.some(selected => selected.id === member.id));
      },
      filteredPeople() {
        return this.filteredMembers.filter(member => ! member.is_booking);
      },
      filteredBookings() {
        return this.filteredMembers.filter(member => member.is_booking);
      },
      // The list as the page was drawn, never what is left to pick: picking one would otherwise
      // turn the search box back into a dropdown under the person using it.
      memberPickerIsSearch() {
        return this.members.length > this.memberPickerSearchFrom;
      },
      memberComboMatches() {
        const query = (this.memberComboQuery || '').trim().toLocaleLowerCase();
        const list = this.filteredPeople.concat(this.filteredBookings);
        return query ? list.filter(member => (member.name || '').toLocaleLowerCase().includes(query)) : list;
      },
      memberComboShown() {
        return this.memberComboMatches.slice(0, 50);
      },
      memberComboMore() {
        return Math.max(0, this.memberComboMatches.length - 50);
      },
      memberComboMoreText() {
        const n = this.memberComboMore;
        return EventEditConfig.t.participant_picker_narrow.replace(':count', n.toLocaleString());
      },
      hasLimitedPaidTickets() {
        return this.tickets.some(ticket => ticket.price > 0 && ticket.quantity > 0);
      },
      hasSameTicketQuantities() {
        // Passes don't define seat capacity; judge combined mode on seat tickets only
        // (mirrors Event::hasSameTicketQuantities() on the server).
        const seatTickets = this.tickets.filter(ticket => !ticket.is_pass);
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
      },
      getSameTicketQuantity() {
        if (!this.hasSameTicketQuantities) {
          return null;
        }
        return this.tickets.find(ticket => !ticket.is_pass && ticket.quantity > 0).quantity;
      },
      getTotalTicketQuantity() {
        // Always return the sum of all seat-ticket quantities for display purposes
        return this.tickets.filter(ticket => !ticket.is_pass).reduce((total, ticket) => total + (ticket.quantity || 0), 0);
      },
      getCombinedTotalQuantity() {
        // For combined mode, the total should be the same as the individual quantity
        // since we're treating it as a single pool of tickets
        if (this.hasSameTicketQuantities) {
          return this.getSameTicketQuantity;
        }
        return this.tickets.filter(ticket => !ticket.is_pass).reduce((total, ticket) => total + (ticket.quantity || 0), 0);
      },
      // One line for each row of the Engagement tab: the setting, not a description of the feature,
      // quiet when nothing is on. Waiting fan content is the red count beside the row (and the tab's
      // amber line), so the row does not say it a second time. A row the plan locks says the plain
      // state, never an invitation to what the plan does not allow.
      engagementRows() {
        var L = this.tabLabels, E = L.engagement, s = this.engagementSettings;
        var dot = ' · ';
        // Below Pro an event cannot set its own, so what is in force is the schedule's.
        var inheritedKinds = Object.keys(E.names).filter(function (key) { return this.engagementInherited[key]; }, this).map(function (key) { return E.names[key]; });
        var fan = { text: (inheritedKinds.length ? inheritedKinds.join(', ') : L.all_off) + dot + L.same_as_schedule, empty: ! inheritedKinds.length };
        var feedback = { text: L.off, empty: true };
        if (E.settings_on_plan) {
          // What is in force, then whether that is the schedule's doing: "Same as schedule" alone
          // did not say whether comments were on.
          var inherited = this.engagementInherited;
          var inForce = function (key) { return s[key] === '' ? !! inherited[key] : s[key] === '1'; };
          var kinds = Object.keys(E.names).filter(inForce).map(function (key) { return E.names[key]; });
          var allInherited = Object.keys(E.names).every(function (key) { return s[key] === ''; });
          fan = { text: (kinds.length ? kinds.join(', ') : L.all_off) + (allInherited ? dot + L.same_as_schedule : ''), empty: ! kinds.length };
          var feedbackOn = inForce('feedback_enabled');
          feedback = { text: (feedbackOn ? L.on : L.off) + (s.feedback_enabled === '' ? dot + L.same_as_schedule : ''), empty: ! feedbackOn };
        }
        var polls;
        if (this.polls.length === 1 && (this.polls[0].question || '').trim()) {
          polls = { text: this.polls[0].question, empty: false };
        } else if (this.polls.length) {
          polls = { text: L.polls + ': ' + this.polls.length, empty: false };
        } else {
          polls = { text: E.settings_on_plan ? E.polls_prompt : L.none, empty: true };
        }
        return { polls: polls, fan_content: fan, feedback: feedback };
      },
      // The first poll Save would drop: the server skips one with no question or fewer than two
      // options, and used to do it without a word.
      unfinishedPollIndex() {
        return this.polls.findIndex(function (poll) {
          if (poll.votes_count > 0) { return false; }
          var options = (poll.options || []).filter(function (option) { return (option || '').trim(); });
          return ! (poll.question || '').trim() || options.length < 2;
        });
      },
      // A sponsor typed into the form and not added (or an edit not confirmed): Save would post
      // nothing of it.
      pendingSponsor() {
        return this.event.sponsor_mode === 'custom'
          && !! ((this.sponsorForm.name || '').trim() || (this.sponsorForm.url || '').trim() || this.sponsorLogoFile);
      },
      // Something typed into the add form and not added yet. The form shows for "someone new" and
      // also when there is nobody to pick from, which leaves memberType on its first value.
      pendingMember() {
        return !! (this.showMemberTypeRadio &&
          (this.memberType === 'create_new' || this.filteredMembers.length === 0) &&
          (this.memberName.trim() || this.memberEmail.trim() || this.memberPhone.trim() || this.memberYoutubeUrl.trim()));
      },
    },
    watch: {
      // Growth funnel: the first time this person is shown the paid-ticket paywall. Immediate,
      // so a banner that is already showing on load counts too. Fire-and-forget: the stamp is
      // write-once on the server, and a failed beacon must never get in the way of the form.
      ticketsNeedPro: {
        immediate: true,
        handler(shown) {
          // The banner's save-then-checkout button was pressed and the save refused: once nothing
          // needs the plan any more, the next Save is an ordinary one.
          if (! shown) {
            this.thenSubscribe = false;
          }
          if (! shown || this.paywallSeenSent) {
            return;
          }
          this.paywallSeenSent = true;
          fetch(this.paywallSeenUrl, {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
              'X-CSRF-TOKEN': EventEditConfig.csrfTokenJson,
            },
            body: '{}',
          }).catch(() => {});
        },
      },
      // The note that a preset's method could not be used is about that press: a method picked
      // by hand after it answers it.
      'event.payment_method'() {
        if (! this.presetApplying) {
          this.presetMethodNote = '';
        }
      },
      venueType() {
        this.venueEmail = "";
        this.venuePhone = "";
        this.venueSearchEmail = "";
        this.venueSearchResults = [];
        this.destroyPhoneInput('venue_phone_input');

        this.$nextTick(() => {
            var defaultCountry = EventEditConfig.defaultCountry;
            if (document.getElementById('venue_country_code_tel')) {
                if (typeof window.destroyCountryInput === 'function') {
                    window.destroyCountryInput('venue_country_code');
                }
                var ci = window.initCountryInput('venue_country_code', defaultCountry);
                if (ci) ci.setCountry(defaultCountry);
            }
            this.bindVenueCountryChange();
            this.initPhoneInput('venue_phone_input', (number) => { this.venuePhone = number; });
        });
      },
      memberType() {
        this.memberSearchResults = [];
        this.setFocusBasedOnMemberType();
      },
      memberPhone(newValue) {
        clearTimeout(this._phoneSearchTimeout);
        if (newValue && newValue.length >= 8) {
          this._phoneSearchTimeout = setTimeout(() => {
            this.searchByPhone();
          }, 400);
        }
      },
      venuePhone(newValue) {
        clearTimeout(this._venuePhoneSearchTimeout);
        if (newValue && newValue.length >= 8 && this.venueType === 'create_new') {
          this._venuePhoneSearchTimeout = setTimeout(() => {
            this.searchVenueByPhone();
          }, 400);
        }
      },
      selectedVenue() {
        this.venueName = this.selectedVenue ? this.selectedVenue.name : "";
        this.venueEmail = this.selectedVenue ? this.selectedVenue.email : "";
        this.venuePhone = this.selectedVenue ? (this.selectedVenue.phone || '') : "";
        this.venueAddress1 = this.selectedVenue ? this.selectedVenue.address1 : "";
        this.venueCity = this.selectedVenue ? this.selectedVenue.city : "";
        this.venueState = this.selectedVenue ? this.selectedVenue.state : "";
        this.venuePostalCode = this.selectedVenue ? this.selectedVenue.postal_code : "";
        this.venueCountryCode = this.selectedVenue ? this.selectedVenue.country_code : "";
        this.venueWebsite = this.selectedVenue ? this.selectedVenue.website : "";
        this.venueSearchEmail = "";
        this.venueSearchResults = [];
        this.destroyPhoneInput('venue_phone_input');
        this.$nextTick(() => {
          this.initPhoneInput('venue_phone_input', (number) => { this.venuePhone = number; }, this.venuePhone);
          if (document.getElementById('venue_country_code_tel')) {
            if (typeof window.destroyCountryInput === 'function') {
              window.destroyCountryInput('venue_country_code');
            }
            var ci = window.initCountryInput('venue_country_code', this.venueCountryCode);
            if (ci) ci.setCountry(this.venueCountryCode);
            this.bindVenueCountryChange();
          }
        });
      },
      isInPerson(newValue) {
        this.savePreferences();
        if (newValue) {
          this.$nextTick(() => {
            if (document.getElementById('venue_country_code_tel')) {
              if (typeof window.destroyCountryInput === 'function') {
                window.destroyCountryInput('venue_country_code');
              }
              window.initCountryInput('venue_country_code', this.venueCountryCode);
              this.bindVenueCountryChange();
            }
            this.initPhoneInput('venue_phone_input', (number) => { this.venuePhone = number; }, this.venuePhone);
          });
        } else {
          this.destroyPhoneInput('venue_phone_input');
        }
      },
      isOnline(newValue) {
        if (!newValue) {
          this.clearEventUrl();
        }
        this.savePreferences();
      },
      selectedMembers: {
        handler(newValue, oldValue) {
          if (!this.eventName && newValue.length === 1) {
            this.eventName = newValue[0].name;
          }
          
          // Clean up sendEmailToMembers/sendSmsToMembers for removed members
          if (oldValue && Array.isArray(oldValue)) {
            oldValue.forEach(oldMember => {
              const newMember = newValue.find(m => m.id === oldMember.id);
              if (!newMember) {
                if (oldMember.email && this.sendEmailToMembers[oldMember.email] !== undefined) {
                  delete this.sendEmailToMembers[oldMember.email];
                }
                if (oldMember.phone && this.sendSmsToMembers[oldMember.phone] !== undefined) {
                  delete this.sendSmsToMembers[oldMember.phone];
                }
              }
            });
          }
        },
        deep: true
      },
      presetFingerprint() {
        if (! this.presetApplying && ! this.presetLocked && this.presetArmed) {
          this.presetLit = '';
        }
      },
      ticketMode(newValue) {
        this.event.tickets_enabled = (newValue === 'tickets');
        this.event.rsvp_enabled = (newValue === 'rsvp');
        this.activeTicketTab = 'tickets';
        this.savePreferences();
      },
      'event.recurring_frequency'() {
        updateRecurringFieldVisibility();
      },
      isRecurring(newValue) {
        if (newValue && (this.recurringIncludeDates.length > 0 || this.recurringExcludeDates.length > 0)) {
          this.initAllRecurringDatePickers();
        }
      },
      'event.recurring_end_type'(newValue, oldValue) {
        // Clear the value when switching between types
        if (oldValue && newValue !== oldValue) {
          this.event.recurring_end_value = null;
        }

        if (newValue === 'on_date') {
          this.initializeRecurringEndDatePicker();
        }
      },
      agendaShowDescription(newVal) {
        if (newVal) {
          this.initAllPartEditors();
        } else {
          this.destroyAllPartEditors();
        }
      },
      'event.sponsor_mode'(newVal) {
        if (newVal === 'custom') {
          this.$nextTick(() => this.initEventSponsorSortable());
        }
        if (newVal !== 'custom') {
          this.cancelEditEventSponsor();
        }
      },
    },
    mounted() {
      this.showMemberTypeRadio = this.selectedMembers.length === 0;
      setTimeout(() => {
        this.presetArmed = true;
      }, 800);
      // The two markdown editors (EasyMDE) keep their own text and write it to their field only on
      // submit, but announce each edit with a `change` on the field (resources/js/app.js). Heard on
      // the document, so it does not matter when the editors were made: the model follows, and a
      // hand edit to the instructions puts the lit preset chip out (presetFingerprint).
      document.addEventListener('change', (ev) => {
        var field = ev.target;
        if (! field || (field.id !== 'payment_instructions' && field.id !== 'ticket_notes') || ! field._easyMDE || this.presetApplying) {
          return;
        }
        this.event[field.id] = field._easyMDE.value();
      });
      // The add form's phone field, wired once: its element is always on the page.
      this.$nextTick(() => this.initPhoneInput('member_phone_input', (number) => { this.memberPhone = number; }));
      this.$nextTick(() => updateRecurringFieldVisibility());
      this.$nextTick(() => this.initEventSponsorSortable());

      const isCloned = EventEditConfig.isCloned;

      if (this.event.id) {
        // Existing event - use event data
        this.isInPerson = !!this.event.venue || !!this.selectedVenue;
        this.isOnline = !!this.event.event_url;
        // Neither: show the venue fields, as a new event does. Two unpressed pills said nothing.
        if (! this.isInPerson && ! this.isOnline) {
          this.isInPerson = true;
        }
      } else if (isCloned) {
        // Cloned event - use cloned data, don't load from localStorage
        this.isInPerson = !!this.selectedVenue;
        this.isOnline = !!this.event.event_url;
      } else {
        // New event - load from localStorage
        this.loadPreferences();

        if (!this.isInPerson && !this.isOnline) {
          this.isInPerson = true;
        }
      }

      // Snapshot original key values so we can detect a material change on save (issue #94). Captured
      // after init watchers settle; mirrors the server's comparison (venue by id, url normalized).
      this.$nextTick(() => {
        this.origStartsAt = this.startsAt;
        this.origDuration = this.currentDuration;
        this.origVenueId = this.eventIsSaved ? this.savedVenueId : (this.selectedVenue ? this.selectedVenue.id : null);
        this.origEventUrl = this.normalizeUrl(this.event.event_url);
        this.origIsOnline = this.isOnline;
        this.origIsInPerson = this.isInPerson;
      });

      if (this.refusedEventName !== null) {
        this.eventName = this.refusedEventName;
      } else if (this.event.id) {
        this.eventName = this.event.name;
      } else if (isCloned && this.event.name) {
        // Cloned event - preserve the cloned event name
        this.eventName = this.event.name;
      } else if (this.selectedMembers.length === 1) {
        // New event with single member - use member name
        this.eventName = this.selectedMembers[0].name;
      }

      // Initialize curator group selections
      this.initializeCuratorGroupSelections();

      // Initialize part description editors
      this.$nextTick(() => {
        this.initAllPartEditors();
      });

      // Initialize date pickers after Vite module loads (modules execute before DOMContentLoaded)
      var self = this;
      document.addEventListener('DOMContentLoaded', function() {
        if (self.event.recurring_end_type === 'on_date') {
          self.initializeRecurringEndDatePicker();
        }
        if (self.isRecurring && (self.recurringIncludeDates.length > 0 || self.recurringExcludeDates.length > 0)) {
          self.initAllRecurringDatePickers();
        }
        if (self.promoCodes.length > 0) {
          self.initAllPromoDatePickers();
        }
        self.initAllTicketSalesStartDatePickers();
        self.initAllTicketSalesEndDatePickers();
      });
      
      // Initialize venue phone input if venue section is visible
      if (this.isInPerson) {
        this.$nextTick(() => {
          this.initPhoneInput('venue_phone_input', (number) => { this.venuePhone = number; }, this.venuePhone);
          if (document.getElementById('venue_country_code_tel')) {
            window.initCountryInput('venue_country_code', this.venueCountryCode);
          }
          this.bindVenueCountryChange();
        });
      }

      // Initialize sendEmailToMembers/sendSmsToMembers for existing selectedMembers
      this.selectedMembers.forEach(member => {
        if ((member.id && member.id.toString().startsWith('new_')) || !member.user_id) {
          if (member.email) {
            this.sendEmailToMembers[member.email] = false;
          } else if (member.phone) {
            this.sendSmsToMembers[member.phone] = false;
          }
        }
      });

      // Unsaved changes warning
      var dirtyForm = document.querySelector('form[enctype]');
      if (dirtyForm) {
          // A dropdown, a checkbox and a radio say what was chosen with `change`, and a browser
          // fires `input` first, with room between the two for Vue to redraw. Anything written
          // to the page's data on that `input` is a redraw, and a redraw puts a dropdown back on
          // the value its model still holds: `change` then read "Please select", and no venue,
          // performer, frequency or payment method could be chosen from a list. A checkbox
          // bound to a list (the ticket types a promo code covers, the events a pass covers)
          // was unticked again the same way. So those three are heard on `change` alone. A
          // scripted change event (a WebDriver click on an option) is not preceded by an
          // `input` at all, which is why the browser tests pick with the keyboard.
          dirtyForm.addEventListener('input', (e) => {
            if (this.saysItWithChange(e.target)) {
              return;
            }
            // A search box that only finds something to pick (the participant picker) is not a
            // change; the pick is, and the chosen list's watcher hears it.
            if (this.onlySearches(e.target)) {
              return;
            }
            this.markDirty(e.target);
            this.readPlainFields();
          });
          dirtyForm.addEventListener('change', (e) => { if (this.onlySearches(e.target)) { return; } this.markDirty(e.target); this.readPlainFields(); });
      }
      this.readPlainFields();
      this.moreTabNames = (window.eventFoldedSections || []).filter(function (id) {
        return document.getElementById(id) !== null;
      }).map((id) => this.tabLabels.tabs[id]).filter(Boolean).join(', ');

      // Changes that are not typing: a ticket type removed, a participant added, a venue picked.
      // None of these fires an input event, so until now none of them counted as a change at all
      // and the page could be left without a warning. Armed after the form has finished setting
      // itself up, which also writes to these lists.
      var listTabs = {
        tickets: 'section-tickets', promoCodes: 'section-tickets', addons: 'section-tickets', ticketMode: 'section-tickets',
        eventCustomFields: 'section-tickets', 'event.installments_enabled': 'section-tickets',
        selectedMembers: 'section-participants', eventParts: 'section-agenda', eventSponsors: 'section-page',
        selectedVenue: 'section-details', isInPerson: 'section-details', isOnline: 'section-details', isRecurring: 'section-details',
        visibility: 'section-listing', faqPosted: 'section-details',
      };
      Object.keys(listTabs).forEach((key) => {
        this.$watch(key, () => this.markTabDirty(listTabs[key]), { deep: true });
      });
      setTimeout(() => { this.dirtyArmed = true; }, 400);
      window.addEventListener('beforeunload', (e) => {
          if (this.isDirty && !window._skipUnsavedWarning) { e.preventDefault(); e.returnValue = ''; }
      });

      this.$nextTick(() => this.initCustomFieldsSortable());
    },
    updated() {
      this.$nextTick(() => this.initCustomFieldsSortable());
    }
  });
  app.component('gallery-editor', window.EsGallery.component);
  // The text of a field typed in by hand that is kept in another form than it is shown ("19:45" for
  // "7:45 PM"), so it cannot be a v-model. As :value it could not be typed in at all: every key is
  // an unsaved change, which redraws the form, and a redraw puts a :value back whether or not it
  // changed. This writes only a text that did change, and otherwise leaves the field with the
  // caret in it alone.
  app.directive('typed-text', {
    beforeMount(el, binding) {
      el.value = binding.value;
      el._saysItOnLeaving = true;
    },
    beforeUpdate(el, binding) {
      if (binding.value === binding.oldValue && document.activeElement === el) {
        return;
      }
      if (el.value !== binding.value) {
        el.value = binding.value;
      }
    },
  });
  const vueInstance = app.mount('#app');

  // Store reference for section navigation
  window.vueApp = vueInstance;

  // Initialize EasyMDE on .html-editor textareas inside #app. app.js's own
  // DOMContentLoaded handler skips these because Vue's template compile would
  // clobber the EasyMDE wrapper; defer to DOMContentLoaded so the deferred
  // app.js module has loaded and window.initHtmlEditors is defined.
  document.addEventListener('DOMContentLoaded', () => {
    if (typeof window.initHtmlEditors === 'function') {
      window.initHtmlEditors();
    }
  });

  // --- Migrated inline event handlers ---

  // Delete event form confirmation (line 828 originally)
  var deleteForm = document.getElementById('event-delete-form');
  if (deleteForm) {
    deleteForm.addEventListener('submit', function(e) {
      if (!confirm(EventEditConfig.t.are_you_sure)) {
        e.preventDefault();
      }
    });
  }

  // Copy event URL button (line 1013 originally)
  var copyUrlBtn = document.getElementById('copy-event-url-btn');
  if (copyUrlBtn) {
    copyUrlBtn.addEventListener('click', function() {
      copyEventUrl(this);
    });
  }

  // Edit/Cancel slug buttons
  var editSlugBtn = document.getElementById('edit-slug-btn');
  if (editSlugBtn) {
    editSlugBtn.addEventListener('click', function() {
      toggleEventSlugEdit();
    });
  }
  var cancelSlugBtn = document.getElementById('cancel-slug-btn');
  if (cancelSlugBtn) {
    cancelSlugBtn.addEventListener('click', function() {
      toggleEventSlugEdit();
    });
  }

  // Flyer image file input change (line 1105 originally)
  var flyerImageInput = document.getElementById('flyer_image');
  if (flyerImageInput) {
    flyerImageInput.addEventListener('change', function() {
      previewImage(this);
    });
  }

  // Choose file button for flyer (line 1107 originally)
  var flyerChooseBtn = document.getElementById('flyer-choose-btn');
  if (flyerChooseBtn) {
    flyerChooseBtn.addEventListener('click', function() {
      var fi = document.getElementById('flyer_image');
      fi.value = null;
      fi.click();
    });
  }

  // Clear flyer preview button (line 1123 originally)
  var clearFlyerPreviewBtn = document.getElementById('clear-flyer-preview-btn');
  if (clearFlyerPreviewBtn) {
    clearFlyerPreviewBtn.addEventListener('click', function() {
      clearFileInput('flyer_image');
    });
  }

  // Delete existing flyer button (line 1130 originally)
  var deleteFlyerBtn = document.getElementById('delete-flyer-btn');
  if (deleteFlyerBtn) {
    deleteFlyerBtn.addEventListener('click', function() {
      deleteFlyer(this.dataset.url, this.dataset.hash, this.dataset.token, this.parentElement);
    });
  }

  // Schedule type radio buttons (lines 1635, 1641 originally)
  var oneTimeRadio = document.getElementById('one_time');
  if (oneTimeRadio) {
    oneTimeRadio.addEventListener('change', function() {
      onChangeDateType();
    });
  }
  var recurringRadio = document.getElementById('recurring');
  if (recurringRadio) {
    recurringRadio.addEventListener('change', function() {
      onChangeDateType();
    });
  }

  // Unsync from Google Calendar button (line 2523 originally)
  var unsyncBtn = document.getElementById('unsync-event-btn');
  if (unsyncBtn) {
    unsyncBtn.addEventListener('click', function() {
      unsyncEvent(this.dataset.subdomain, parseInt(this.dataset.eventId));
    });
  }

  // Sync to Google Calendar button (line 2533 originally)
  var syncBtn = document.getElementById('sync-event-btn');
  if (syncBtn) {
    syncBtn.addEventListener('click', function() {
      syncEvent(this.dataset.subdomain, parseInt(this.dataset.eventId));
    });
  }

  // Unsync from Outlook Calendar button
  var microsoftUnsyncBtn = document.getElementById('microsoft-unsync-event-btn');
  if (microsoftUnsyncBtn) {
    microsoftUnsyncBtn.addEventListener('click', function() {
      microsoftUnsyncEvent(this.dataset.subdomain, parseInt(this.dataset.eventId));
    });
  }

  // Sync to Outlook Calendar button
  var microsoftSyncBtn = document.getElementById('microsoft-sync-event-btn');
  if (microsoftSyncBtn) {
    microsoftSyncBtn.addEventListener('click', function() {
      microsoftSyncEvent(this.dataset.subdomain, parseInt(this.dataset.eventId));
    });
  }

  // The four calendar buttons (sync and remove, for Google and for Outlook) are one request each,
  // made at once and not with the save. While it runs its button is off, so a second press does
  // not send a second request; and what went wrong is said in the calendar's own row, where four
  // alert() boxes used to say it (one of them the raw "HTTP 500: ..." text).
  function calendarAction(button, url, method, statusId, errorId, confirmText) {
    if (confirmText && ! confirm(confirmText)) {
      return;
    }
    const status = document.getElementById(statusId);
    const error = document.getElementById(errorId);
    const failed = function (message) {
      if (status) { status.classList.add('hidden'); }
      if (button) { button.disabled = false; }
      if (error) {
        error.textContent = message || EventEditConfig.t.something_went_wrong;
        error.classList.remove('hidden');
      }
    };
    if (button) { button.disabled = true; }
    if (error) { error.classList.add('hidden'); }
    if (status) { status.classList.remove('hidden'); }

    fetch(url, {
      method: method,
      headers: {
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
        'Content-Type': 'application/json',
        'Accept': 'application/json',
      },
    })
    .then(response => response.json().catch(() => ({})).then(data => ({ ok: response.ok, data: data })))
    .then(result => {
      if (! result.ok || result.data.error) {
        failed(result.data.error);
        return;
      }
      // Back on the calendars at the end of Listing, not at the top of the tab: the old address
      // of the Calendar sync tab brings that block into view.
      history.replaceState(null, '', '#section-calendar-sync');
      location.reload();
    })
    .catch(() => failed());
  }

  function microsoftSyncEvent(subdomain, eventId) {
    calendarAction(document.getElementById('microsoft-sync-event-btn'), `${EventEditConfig.microsoftSyncEventUrl}/${subdomain}/${eventId}`, 'POST',
      `microsoft-sync-status-${eventId}`, `microsoft-sync-error-${eventId}`);
  }

  function microsoftUnsyncEvent(subdomain, eventId) {
    calendarAction(document.getElementById('microsoft-unsync-event-btn'), `${EventEditConfig.microsoftUnsyncEventUrl}/${subdomain}/${eventId}`, 'DELETE',
      `microsoft-sync-status-${eventId}`, `microsoft-sync-error-${eventId}`, EventEditConfig.t.confirm_remove_microsoft_calendar);
  }

  function syncEvent(subdomain, eventId) {
    calendarAction(document.getElementById('sync-event-btn'), `${EventEditConfig.googleSyncEventUrl}/${subdomain}/${eventId}`, 'POST',
      `sync-status-${eventId}`, `sync-error-${eventId}`);
  }

  function unsyncEvent(subdomain, eventId) {
    calendarAction(document.getElementById('unsync-event-btn'), `${EventEditConfig.googleUnsyncEventUrl}/${subdomain}/${eventId}`, 'DELETE',
      `sync-status-${eventId}`, `sync-error-${eventId}`, EventEditConfig.t.confirm_remove_google_calendar);
  }

// Actions that reload the page wait while the form has unsaved changes. Capture phase, so this
// runs before the button's own handler and before a data-confirm prompt asks about an action that
// is not going to happen. Deleting the event is let through: it discards the form anyway.
document.addEventListener('click', function (e) {
    var app = window.vueApp;
    if (! app || ! app.isDirty || ! e.target.closest) {
        return;
    }
    var button = e.target.closest('button[form], #sync-event-btn, #unsync-event-btn, #microsoft-sync-event-btn, #microsoft-unsync-event-btn');
    if (! button || ['edit-form', 'event-delete-form'].indexOf(button.getAttribute('form')) !== -1) {
        return;
    }
    e.preventDefault();
    e.stopImmediatePropagation();
    app.holdAction();
}, true);

// A flyer dropped on Basics or pasted from the clipboard goes into the same file input the
// Choose File button fills, so everything after that (preview, size warning, upload) is unchanged.
// An event that has a saved flyer keeps it until it is removed, as before.
(function () {
    function imageIn(list) {
        return Array.prototype.find.call(list || [], function (file) {
            return file && ['image/png', 'image/jpeg'].indexOf(file.type) !== -1;
        });
    }
    function takeFlyer(file) {
        var input = document.getElementById('flyer_image');
        if (! input || ! file || document.getElementById('flyer_image_existing') || typeof DataTransfer === 'undefined') {
            return false;
        }
        var transfer = new DataTransfer();
        transfer.items.add(file);
        input.files = transfer.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
        return true;
    }
    function hasFiles(e) {
        return e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') !== -1;
    }
    document.addEventListener('DOMContentLoaded', function () {
        var basics = document.getElementById('event-basics');
        if (! basics) {
            return;
        }
        basics.addEventListener('dragover', function (e) {
            if (hasFiles(e)) {
                e.preventDefault();
                basics.classList.add('is-dropping');
            }
        });
        basics.addEventListener('dragleave', function (e) {
            if (! basics.contains(e.relatedTarget)) {
                basics.classList.remove('is-dropping');
            }
        });
        basics.addEventListener('drop', function (e) {
            basics.classList.remove('is-dropping');
            if (hasFiles(e)) {
                e.preventDefault();
                takeFlyer(imageIn(e.dataTransfer.files));
            }
        });
    });
    document.addEventListener('paste', function (e) {
        var details = document.getElementById('section-details');
        var file = e.clipboardData ? imageIn(e.clipboardData.files) : null;
        // Only while the Event tab is the one on screen, and the one being worked in: a pasted image
        // anywhere else is not a flyer (on a first event, with Tickets open under the Event card).
        if (! file || ! details || details.offsetParent === null) {
            return;
        }
        var aimed = e.target && e.target.closest ? e.target.closest('#section-details') : null;
        if (! aimed && window.currentEventSection && window.currentEventSection !== 'section-details') {
            return;
        }
        if (takeFlyer(file)) {
            e.preventDefault();
        }
    });
    window.takeEventFlyer = takeFlyer;
})();

// Ctrl+S / Cmd+S saves, through the same submit the Save button makes.
document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && ! e.altKey && (e.key === 's' || e.key === 'S')) {
        var form = document.getElementById('edit-form');
        if (form && form.requestSubmit) {
            e.preventDefault();
            // A key held down repeats, and a save already on its way must not be sent again: on a
            // new event that made two events.
            if (e.repeat || (window.vueApp && window.vueApp.isSaving)) {
                return;
            }
            // A time being typed (v-typed-text) is heard when its field is left, and this leaves none.
            var field = document.activeElement;
            if (field && field._saysItOnLeaving) {
                field.dispatchEvent(new Event('change', { bubbles: true }));
                Vue.nextTick(function () { form.requestSubmit(); });
                return;
            }
            form.requestSubmit();
        }
    }
});

// A page the browser brings back whole (Back, after a save) is the page as it was left: still
// "saving", so Save was disabled and Ctrl+S did nothing until a reload, and with the warning about
// unsaved changes still switched off.
window.addEventListener('pageshow', function (e) {
    if (e.persisted && window.vueApp) {
        window.vueApp.isSaving = false;
        window._skipUnsavedWarning = false;
    }
});

// Section navigation functionality
document.addEventListener('DOMContentLoaded', function() {
    const sectionLinks = document.querySelectorAll('.section-nav-link');
    const sections = document.querySelectorAll('.section-content');

    // Save the initial hash before anti-scroll logic strips it. What an old address wants brought
    // into view waits on window for the load-time scroll guard, which would otherwise undo it.
    const initialTarget = window.resolveEventSectionHash(window.location.hash, window.location.search);
    const initialHash = initialTarget.section;
    window.eventLoadFocus = initialTarget.focus || '';

    // Prevent browser from scrolling to hash on page load
    if (window.location.hash) {
        // Temporarily remove hash to prevent auto-scroll
        const hash = window.location.hash;
        history.replaceState(null, null, ' ');
        window.scrollTo(0, 0);
        // Restore hash without scrolling
        setTimeout(function() {
            if (history.pushState) {
                history.replaceState(null, null, hash);
            }
            window.scrollTo(0, 0);
        }, 0);
    }
    
    const mobileHeaders = document.querySelectorAll('.mobile-section-header');

    // Track current section for navigation blocking
    let currentSectionId = null;

    // Function to sync mobile accordion headers
    function syncMobileHeaders(sectionId) {
        mobileHeaders.forEach(header => {
            if (header.getAttribute('data-section') === sectionId) {
                header.classList.add('active');
            } else {
                header.classList.remove('active');
            }
        });
    }

    // Function to show a specific section and hide others
    function showSection(sectionId, preventScroll = false) {
        // Leaving Participants with its add form open used to block the move (a shake of the Done
        // button and nothing said) or throw away what was typed. It does neither: the form stays as
        // it is, and Save adds a participant that has a name (validateForm).

        // Track current section
        currentSectionId = sectionId;
        // Read by the paste handler: on a first event every section stands in one column, so
        // "is the Event card on screen" cannot say which section the person is working in.
        window.currentEventSection = sectionId;

        // A section folded behind "More options" on a first event opens the fold when anything
        // navigates to it (a #hash, an invalid field), or its header would stay hidden while its
        // content shows.
        if (window.vueApp && ! window.vueApp.showMoreSections
            && window.eventFoldedSections.includes(sectionId)) {
            window.vueApp.showMoreSections = true;
        }

        sections.forEach(section => {
            if (section.id === sectionId) {
                section.style.display = 'block';
            } else {
                section.style.display = 'none';
            }
        });

        // Update active link
        sectionLinks.forEach(link => {
            if (link.getAttribute('data-section') === sectionId) {
                link.classList.add('nav-active');
            } else {
                link.classList.remove('nav-active');
            }
        });

        // Sync mobile accordion headers
        syncMobileHeaders(sectionId);

        // Update URL hash
        if (history.replaceState) {
            history.replaceState(null, null, '#' + sectionId);
        } else {
            window.location.hash = sectionId;
        }

        // Prevent scroll if requested
        if (preventScroll) {
            window.scrollTo(0, 0);
        }
    }

    // Reset to first tab if the section is already active
    // Pressing the tab you are already on. Its rows are left as they are: this used to press the
    // first [data-tab] in the section, which was the first of a strip of inner tabs when there were
    // strips, and became "open the Payment row" once they were rows.
    function alreadyOn(sectionId) {
        const section = document.getElementById(sectionId);
        return !! (section && section.style.display === 'block');
    }

    // Handle navigation link clicks
    sectionLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            const sectionId = this.getAttribute('data-section');
            if (!alreadyOn(sectionId)) {
                showSection(sectionId);
            }
        });
    });

    // A first event's stacked layout keeps the Event section open, so a row pressed again folds
    // its own section back rather than doing nothing.
    const firstStack = !! document.querySelector('.event-first-stack');

    // Handle mobile accordion header clicks
    mobileHeaders.forEach(header => {
        header.addEventListener('click', function() {
            const sectionId = this.getAttribute('data-section');
            if (!alreadyOn(sectionId)) {
                showSection(sectionId);
            } else if (firstStack && sectionId !== 'section-details') {
                const section = document.getElementById(sectionId);
                if (section) section.style.display = 'none';
                currentSectionId = 'section-details';
                syncMobileHeaders('section-details');
                if (history.replaceState) history.replaceState(null, null, '#section-details');
            }
        });
    });

    // Check if we're on a large screen
    function isLargeScreen() {
        return window.matchMedia('(min-width: 1024px)').matches;
    }

    // Initialize: show section based on hash or first section
    function initializeSections() {
        // Use saved initialHash since anti-scroll logic may have stripped it
        var errorTabs = (window.vueApp && window.vueApp.sectionErrors) || [];
        errorTabs.forEach(function (id) {
            if (document.getElementById(id)) { highlightSectionError(id); }
        });
        if (initialHash && document.getElementById(initialHash)) {
            showSection(initialHash, true); // Prevent scroll on initial load
        } else if (errorTabs.length && document.getElementById(errorTabs[0])) {
            // A refused save: open the first tab that has something wrong on it. Until now the
            // form came back on its first tab whatever the errors were about.
            showSection(errorTabs[0], true);
        } else {
            // Show first section
            const firstSection = sections[0];
            if (firstSection) {
                showSection(firstSection.id, true); // Prevent scroll on initial load
            }
        }
    }

    // Handle hash changes
    window.addEventListener('hashchange', function() {
        const target = window.resolveEventSectionHash(window.location.hash, window.location.search);
        if (target.section && document.getElementById(target.section)) {
            var alias = window.eventSectionAliases[window.location.hash.replace('#', '')] || [];
            if (alias[1] && window.vueApp) {
                window.vueApp.activeEngagementTab = target.engagementTab;
            }
            if (alias[2] && window.vueApp) {
                window.vueApp.activePageTab = target.pageTab;
            }
            showSection(target.section);
            if (target.focus) {
                window.eventFocusTarget(target.focus);
            }
        }
    });
    
    // Initialize on page load
    initializeSections();

    // For validateForm() in the Vue app, which runs outside this closure.
    window.showEventSection = showSection;

    // Mark a tab as holding an error, on the sidebar and on a phone.
    //
    // Declared here and not inside the block below: initializeSections() calls it, and runs before
    // that block does. A function declared in a block does not exist outside it until the block has
    // run, so a page coming back from a refused save threw "highlightSectionError is not a
    // function" there, before it had opened the tab the save was refused on.
    function highlightSectionError(sectionId) {
        if (!sectionId) return;

        const sectionLink = document.querySelector(`.section-nav-link[data-section="${sectionId}"]`);
        if (sectionLink) {
            sectionLink.classList.add('validation-error');
        }
        const mobileHeader = document.querySelector(`.mobile-section-header[data-section="${sectionId}"]`);
        if (mobileHeader) {
            mobileHeader.classList.add('validation-error');
        }
    }
    window.highlightEventSectionError = highlightSectionError;

    // Form validation error handling
    const form = document.getElementById('edit-form');
    if (form) {

        // Function to clear section error highlight by section ID
        function clearSectionErrorById(sectionId) {
            if (!sectionId) return;

            const sectionLink = document.querySelector(`.section-nav-link[data-section="${sectionId}"]`);
            if (sectionLink) {
                sectionLink.classList.remove('validation-error');
            }
            const mobileHeader = document.querySelector(`.mobile-section-header[data-section="${sectionId}"]`);
            if (mobileHeader) {
                mobileHeader.classList.remove('validation-error');
            }
        }

        // Highlight sections with server-side validation errors
        document.querySelectorAll('.section-content').forEach(section => {
            const hasErrors = section.querySelectorAll('ul.text-red-600, ul.text-red-400').length > 0;
            if (hasErrors) {
                highlightSectionError(section.id);

                // A red nav link inside the folded "More options" group is invisible, so open the
                // fold rather than leave the error unreachable after a refused first-event save.
                if (window.vueApp && ! window.vueApp.showMoreSections
                    && window.eventFoldedSections.includes(section.id)) {
                    window.vueApp.showMoreSections = true;
                }
            }
        });

        // Handle invalid event on ANY required field (including custom fields)
        form.addEventListener('invalid', function(e) {
            const field = e.target;
            const sectionContent = field.closest('.section-content');
            if (sectionContent) {
                highlightSectionError(sectionContent.id);
            }
        }, true); // Use capture phase since invalid doesn't bubble

        // A first event's form says once that Save was pressed, whatever happens next: a field the
        // browser refuses fires `invalid` and no `submit`, so both are heard. keepalive lets the
        // request outlive the page a successful save navigates away from.
        if (EventEditConfig.firstEventTriedUrl) {
            let firstEventTriedSent = false;
            const reportFirstEventTried = () => {
                if (firstEventTriedSent) return;
                firstEventTriedSent = true;
                fetch(EventEditConfig.firstEventTriedUrl, {
                    method: 'POST',
                    keepalive: true,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': EventEditConfig.csrfTokenJson,
                    },
                    body: '{}',
                }).catch(() => {});
            };
            form.addEventListener('submit', reportFirstEventTried, true);
            form.addEventListener('invalid', reportFirstEventTried, true);
        }

        // Form submit handler - check validity before submission
        form.addEventListener('submit', function(e) {
            if (!form.checkValidity()) {
                e.preventDefault();
                e.stopPropagation();

                if (window.vueApp) {
                    window.vueApp.isSaving = false;
                }

                // Find first invalid field across ALL form elements
                let firstInvalidField = null;
                let firstInvalidSection = null;
                const allFields = form.querySelectorAll('input, select, textarea');

                for (const field of allFields) {
                    if (!field.checkValidity()) {
                        if (!firstInvalidField) {
                            firstInvalidField = field;
                            const sectionContent = field.closest('.section-content');
                            firstInvalidSection = sectionContent ? sectionContent.id : null;
                        }
                    }
                }

                if (firstInvalidField && firstInvalidSection) {
                    if (window.vueApp && window.vueApp.revealField) {
                        window.vueApp.revealField(firstInvalidField);
                        // validateForm() ran first and cleared this, expecting the page to leave.
                        window.vueApp.isDirty = true;
                    }
                    showSection(firstInvalidSection);
                    highlightSectionError(firstInvalidSection);

                    setTimeout(() => {
                        firstInvalidField.focus();
                        firstInvalidField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        firstInvalidField.reportValidity();
                    }, 100);
                }
            }
        });

        // Clear error state when any required field becomes valid
        const allRequiredFields = form.querySelectorAll('[required]');
        allRequiredFields.forEach(field => {
            const handler = function() {
                if (this.checkValidity()) {
                    const sectionContent = this.closest('.section-content');
                    if (sectionContent) {
                        const sectionFields = sectionContent.querySelectorAll('[required]');
                        const allValid = Array.from(sectionFields).every(f => f.checkValidity());
                        if (allValid) {
                            clearSectionErrorById(sectionContent.id);
                        }
                    }
                }
            };
            field.addEventListener('input', handler);
            field.addEventListener('change', handler);
        });
    }
    
});

window.scrollTo(0, 0);
var isNewEvent = EventEditConfig.isNewEvent;
// Not while the import band asks its question above the form: focus there would start a keyboard
// or a screen reader past it.
if (isNewEvent && ! document.querySelector('.import-options')) {
    var nameField = document.getElementById('event_name');
    if (nameField) {
        nameField.focus({ preventScroll: true });
    }
}

function deleteFlyer(url, hash, token, element) {
    if (!confirm(EventEditConfig.t.are_you_sure)) {
        return;
    }

    var aiInput = document.getElementById('ai_flyer_image');
    if (aiInput) {
        var img = document.getElementById('flyer_preview');
        if (img && img.dataset.originalSrc) {
            img.src = img.dataset.originalSrc;
            img.setAttribute('data-lightbox-src', img.dataset.originalLightboxSrc || img.dataset.originalSrc);
            delete img.dataset.originalSrc;
            delete img.dataset.originalLightboxSrc;
        } else {
            element.remove();
            var chooseSection = document.getElementById('flyer_image_choose');
            if (chooseSection) chooseSection.style.display = '';
        }
        aiInput.remove();
        return;
    }

    if (!hash) {
        element.remove();
        var aiInput = document.getElementById('ai_flyer_image');
        if (aiInput) aiInput.remove();
        var cloneInput = document.getElementById('clone_flyer_image');
        if (cloneInput) cloneInput.remove();
        var chooseSection = document.getElementById('flyer_image_choose');
        if (chooseSection) chooseSection.style.display = '';
        return;
    }

    fetch(url + '?hash=' + hash + '&image_type=flyer', {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': token,
            'Accept': 'application/json'
        }
    }).then(response => {
        if (response.ok) {
            element.remove();
            var chooseSection = document.getElementById('flyer_image_choose');
            if (chooseSection) chooseSection.style.display = '';
        } else {
            alert(EventEditConfig.t.failed_to_delete_image);
        }
    });
}

// The AI details modal's three callbacks (the page prints the modal only where AI details is on).
if (EventEditConfig.ai) {
window.getEventDetailsExtraData = function() {
    var descTextarea = document.getElementById('description');
    var descValue = descTextarea && descTextarea._easyMDE ? descTextarea._easyMDE.value() : (descTextarea ? descTextarea.value : '');
    var startsAt = document.getElementById('starts_at');
    var duration = document.getElementById('duration');
    var categoryId = document.getElementById('category_id');
    return {
        name: document.getElementById('event_name').value,
        short_description: document.getElementById('short_description').value,
        schedule_name: EventEditConfig.ai.scheduleName,
        schedule_type: EventEditConfig.ai.scheduleType,
        description: descValue,
        event_id: EventEditConfig.ai.eventHash,
        starts_at: startsAt ? startsAt.value : '',
        duration: duration ? duration.value : '',
        category_id: categoryId ? categoryId.value : '',
        venue_name: document.querySelector('input[name="venue_name"]')?.value || '',
        venue_address1: document.querySelector('input[name="venue_address1"]')?.value || '',
        venue_city: document.querySelector('input[name="venue_city"]')?.value || ''
    };
};

window.getEventDetailsCurrentValues = function() {
    var values = [];
    var categorySelect = document.getElementById('category_id');
    if (categorySelect && categorySelect.value) values.push('category_id');
    var shortDesc = document.getElementById('short_description');
    if (shortDesc && shortDesc.value.trim()) values.push('short_description');
    var descTextarea = document.getElementById('description');
    var descValue = descTextarea && descTextarea._easyMDE ? descTextarea._easyMDE.value() : (descTextarea ? descTextarea.value : '');
    if (descValue.trim()) values.push('description');
    var flyerExisting = document.getElementById('flyer_image_existing');
    var flyerFileInput = document.getElementById('flyer_image');
    if (flyerExisting || (flyerFileInput && flyerFileInput.files && flyerFileInput.files.length > 0)) values.push('flyer_image');
    return values;
};

window.handleAiEventDetailsResults = function(data) {
    if (data.category_id) {
        var select = document.getElementById('category_id');
        select.value = data.category_id;
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }
    if (data.short_description) {
        var el = document.getElementById('short_description');
        el.value = data.short_description;
        el.dispatchEvent(new Event('input', { bubbles: true }));
    }
    if (data.description) {
        var textarea = document.getElementById('description');
        if (textarea._easyMDE) {
            textarea._easyMDE.value(data.description);
        } else {
            textarea.value = data.description;
        }
    }
    if (data.flyer_image_url) {
        var existingDiv = document.getElementById('flyer_image_existing');
        if (existingDiv) {
            var img = document.getElementById('flyer_preview');
            if (img) {
                if (!img.dataset.originalSrc) {
                    img.dataset.originalSrc = img.src;
                    img.dataset.originalLightboxSrc = img.getAttribute('data-lightbox-src') || '';
                }
                img.src = data.flyer_image_url;
                img.setAttribute('data-lightbox-src', data.flyer_image_url);
            }
        } else {
            var container = document.createElement('div');
            container.id = 'flyer_image_existing';
            container.className = 'relative inline-block mt-4 pt-1';

            var img = document.createElement('img');
            img.src = data.flyer_image_url;
            img.alt = EventEditConfig.ai.flyerImageAlt;
            img.style.maxHeight = '120px';
            img.className = 'rounded-lg border border-gray-200 dark:border-gray-600';
            img.id = 'flyer_preview';
            container.appendChild(img);

            var deleteBtn = document.createElement('button');
            deleteBtn.type = 'button';
            deleteBtn.id = 'delete-flyer-btn';
            deleteBtn.dataset.url = data.delete_url;
            deleteBtn.dataset.hash = EventEditConfig.ai.eventHash;
            deleteBtn.dataset.token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            deleteBtn.style.cssText = 'width: 20px; height: 20px; min-width: 20px; min-height: 20px;';
            deleteBtn.className = 'absolute -top-2 -right-2 bg-red-500 hover:bg-red-600 text-white rounded-full flex items-center justify-center';
            deleteBtn.innerHTML = '<svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>';
            deleteBtn.addEventListener('click', function() {
                deleteFlyer(this.dataset.url, this.dataset.hash, this.dataset.token, this.parentElement);
            });
            container.appendChild(deleteBtn);

            var flyerSection = document.getElementById('flyer_image_choose');
            if (flyerSection) {
                flyerSection.parentNode.insertBefore(container, flyerSection.nextSibling);
            }
        }
        var chooseDiv = document.getElementById('flyer_image_choose');
        if (chooseDiv) chooseDiv.style.display = 'none';

        if (data.flyer_image_filename) {
            var existingInput = document.getElementById('ai_flyer_image');
            if (existingInput) existingInput.remove();
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ai_flyer_image';
            input.id = 'ai_flyer_image';
            input.value = data.flyer_image_filename;
            document.getElementById('edit-form').appendChild(input);
        }
    }
};
}
