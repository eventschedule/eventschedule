// The event form's times (event/edit): how a time is read and written, the list a time field
// opens, and the directive that keeps what is being typed into one. The form's own script
// (resources/js/pages/event-edit.js) and its Agenda (EventAgenda.vue) share them; they moved
// here as they stood (docs/REFACTOR_PLAN.md, F1 stage B).
const EventEditConfig = window.EventEditConfig;

// --- Global time helper functions (used by main event and parts) ---
var use24hr = EventEditConfig.use24hr;

export function parseTimeToMinutes(timeStr) {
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
export var TIME_STEP_MINUTES = 15;

export function formatMinutesToTime(minutes) {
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
export function initPartTimePicker(inputEl, dropdownEl) {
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

// How a stored time ("19:45") reads on the form: in the schedule's 12 or 24 hour clock.
export function formatPartTime(time) {
  if (!time) return '';
  var minutes = parseTimeToMinutes(time);
  if (minutes === null) return time;
  return formatMinutesToTime(minutes);
}

// The text of a field typed in by hand that is kept in another form than it is shown ("19:45" for
// "7:45 PM"), so it cannot be a v-model. As :value it could not be typed in at all: every key is
// an unsaved change, which redraws the form, and a redraw puts a :value back whether or not it
// changed. This writes only a text that did change, and otherwise leaves the field with the
// caret in it alone.
export const typedText = {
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
};
