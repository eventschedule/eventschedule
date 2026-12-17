// The schedule form's Custom fields row (Customize > Custom fields in role/edit.blade.php, drawn on a plan
// with custom fields): a field added takes the next key and the lowest free number ({custom_1} to
// {custom_10}), up to ten; a field removed gives its number back; the type shows and hides the options,
// the pattern and the filter box; the notes under a field follow its switches; a pattern is picked from
// the presets and tried on a sample; "More options" folds a field's rarely used parts; a field dragged
// into a new place is numbered; and Engagement > Requests points here. The form's one click, input and
// change handler (role-edit.js) calls these by the controls' data-action.
//
// What it starts from is App\View\Schedules\CustomFieldsEditor's (`customFieldsSetup` in the island).
// init() is called where this code stood in the entry, at the top level while the module runs (before
// DOMContentLoaded), and initSortable() from the form's DOMContentLoaded handler; nothing runs when the
// module is loaded. window.addEventCustomField and window.updateEventFieldFilterState are set by the
// entry (the Dusk tests call them).

var setup = null;
let eventCustomFieldCounter;
// Track used indices for stable custom field variables
let usedEventFieldIndices;
let aiPromptExamples;
let aiPromptEgPrefix;
let eventFieldRegexPresets;
let eventFieldRegexMatchText;
let eventFieldRegexNoMatchText;
let eventFieldRegexInvalidText;
let eventFieldFilterableTypes;

export function init(config) {
    setup = config;
    eventCustomFieldCounter = setup.eventCustomFieldCounter;
    usedEventFieldIndices = setup.usedEventFieldIndices;
    aiPromptExamples = setup.aiPromptExamples;
    aiPromptEgPrefix = setup.t.eg;
    eventFieldRegexPresets = setup.eventFieldRegexPresets;
    eventFieldRegexMatchText = setup.t.field_regex_matches;
    eventFieldRegexNoMatchText = setup.t.field_regex_does_not_match;
    eventFieldRegexInvalidText = setup.t.field_regex_invalid;
    eventFieldFilterableTypes = setup.eventFieldFilterableTypes;

    document.querySelectorAll('.ai-prompt-textarea').forEach(function(textarea) {
        if (!textarea.placeholder) {
            textarea.placeholder = getRandomAiPromptPlaceholder();
        }
    });

    document.querySelectorAll('.event-custom-field-item').forEach(updateEventFieldFilterState);
}

function getRandomAiPromptPlaceholder() {
    const usedPlaceholders = [];
    document.querySelectorAll('.ai-prompt-textarea').forEach(function(textarea) {
        if (textarea.placeholder) {
            usedPlaceholders.push(textarea.placeholder);
        }
    });
    const available = aiPromptExamples.filter(function(example) {
        return !usedPlaceholders.some(function(used) { return used.includes(example); });
    });
    const pool = available.length > 0 ? available : aiPromptExamples;
    const picked = pool[Math.floor(Math.random() * pool.length)];
    return aiPromptEgPrefix + ' ' + picked;
}

function getNextAvailableFieldIndex() {
    for (let i = 1; i <= 10; i++) {
        if (!usedEventFieldIndices.includes(i)) {
            return i;
        }
    }
    return null;
}

export function addEventCustomField() {
    const container = document.getElementById('event-custom-fields-container');
    const currentCount = container.querySelectorAll('.event-custom-field-item').length;

    if (currentCount >= 10) {
        return;
    }

    const fieldKey = 'new_' + eventCustomFieldCounter;
    eventCustomFieldCounter++;

    // Assign next available index
    const fieldIndex = getNextAvailableFieldIndex();
    if (fieldIndex) {
        usedEventFieldIndices.push(fieldIndex);
    }

    const fieldHtml = `
        <div class="mb-4 p-4 border border-gray-200 dark:border-gray-700 rounded-lg event-custom-field-item flex items-start gap-3" data-field-key="${fieldKey}" data-field-index="${fieldIndex || ''}">
            <div class="custom-field-drag-handle cursor-grab text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 flex-shrink-0 mt-1">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M7 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/>
                </svg>
            </div>
            <div class="flex-1 min-w-0">
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">${setup.fieldNameRaw}</label>
                    <input type="text" name="event_custom_fields[${fieldKey}][name]"
                        dir="auto" autocomplete="off"
                        class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" required />
                </div>
                <div>
                    <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">${setup.fieldTypeRaw}</label>
                    <select name="event_custom_fields[${fieldKey}][type]"
                        data-action="toggle-field-options"
                        class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                        <option value="string">${setup.typeStringRaw}</option>
                        <option value="multiline_string">${setup.typeMultilineStringRaw}</option>
                        <option value="switch">${setup.typeSwitchRaw}</option>
                        <option value="date">${setup.typeDateRaw}</option>
                        <option value="dropdown">${setup.typeDropdownRaw}</option>
                        <option value="multiselect">${setup.typeMultiselectRaw}</option>
                    </select>
                </div>
            </div>
            ${setup.customFieldSecondName ? `            <div class="mt-3 sched-field-more" hidden>
                <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">${setup.secondNameLabelHtml}</label>
                <input type="text" name="event_custom_fields[${fieldKey}][name_en]"
                        dir="auto" autocomplete="off"
                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                    placeholder="${setup.autoTranslatedPlaceholderRaw}" />
            </div>
            ` : ``}            <div class="mt-3 event-field-options-container" style="display: none;">
                <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">${setup.fieldOptionsRaw}</label>
                <input type="text" name="event_custom_fields[${fieldKey}][options]"
                        dir="auto" autocomplete="off"
                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                    placeholder="${setup.optionsPlaceholderRaw}" />
            </div>
            
            <div class="sched-field-more" hidden>
            <div class="mt-3 event-field-regex-container" style="">
                <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">${setup.fieldRegexRaw}</label>
                <div class="mt-1 grid grid-cols-1 sm:grid-cols-2 gap-2">
                    
                    <select data-action="custom-field-regex-preset"
                        class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm">
                        <option value="">${setup.fieldRegexPresetRaw}</option>
                    </select>
                    <input type="text" name="event_custom_fields[${fieldKey}][regex]"
                        dir="auto" autocomplete="off"
                        data-action="custom-field-regex-input"
                        class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm font-mono text-sm event-field-regex-input"
                        placeholder="${setup.fieldRegexPlaceholderRaw}" />
                </div>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">${setup.fieldRegexHelpRaw}</p>
                <div class="mt-2 flex items-center gap-2">
                    <input type="text"
                        data-action="custom-field-regex-test"
                        dir="auto" autocomplete="off"
                        class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm event-field-regex-test"
                        placeholder="${setup.fieldRegexTestRaw}" />
                    <span class="event-field-regex-result text-xs whitespace-nowrap" aria-live="polite"></span>
                </div>
                <div class="mt-2">
                    <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">${setup.fieldRegexHintRaw}</label>
                    <input type="text" name="event_custom_fields[${fieldKey}][regex_hint]"
                        dir="auto" autocomplete="off"
                        class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                        placeholder="${setup.fieldRegexHintPlaceholderRaw}" />
                </div>
            </div>
            <div class="mt-3">
                <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">${setup.aiPromptCustomFieldRaw}</label>
                <textarea name="event_custom_fields[${fieldKey}][ai_prompt]"
                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm ai-prompt-textarea"
                    rows="2"
                    maxlength="500"></textarea>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">${setup.aiPromptCustomFieldHelpRaw}</p>
            </div>
            </div>
            <div class="mt-3 flex items-center justify-between gap-4">
                <div class="flex flex-col gap-y-2">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <div class="flex items-center">
                        <input type="checkbox" name="event_custom_fields[${fieldKey}][required]"
                            id="event_field_required_${fieldKey}"
                            value="1"
                            class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                        <label for="event_field_required_${fieldKey}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">${setup.fieldRequiredRaw}</label>
                    </div>
                    <div class="flex items-center" title="${setup.fieldPrivateHelpRaw}">
                        <input type="checkbox" name="event_custom_fields[${fieldKey}][private]"
                            id="event_field_private_${fieldKey}"
                            data-action="custom-field-private-toggle"
                            value="1"
                            class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                        <label for="event_field_private_${fieldKey}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">${setup.fieldPrivateRaw}</label>
                    </div>
                    <div class="flex items-center" title="${setup.fieldShowOnRequestHelpRaw}">
                        
                        <input type="hidden" name="event_custom_fields[${fieldKey}][show_on_request]" value="0">
                        <input type="checkbox" name="event_custom_fields[${fieldKey}][show_on_request]"
                            id="event_field_show_on_request_${fieldKey}"
                            value="1"
                            checked
                            data-action="custom-field-on-request-toggle"
                            class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                        <label for="event_field_show_on_request_${fieldKey}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">${setup.fieldShowOnRequestRaw}</label>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <div class="flex items-center event-field-on-event-container transition-opacity duration-200" title="${setup.fieldShowOnEventHelpHtml}">
                        <input type="checkbox" name="event_custom_fields[${fieldKey}][show_on_event]"
                            id="event_field_show_on_event_${fieldKey}"
                            data-action="custom-field-on-event-toggle"
                            value="1"
                            class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded event-field-on-event-input">
                        <label for="event_field_show_on_event_${fieldKey}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">${setup.fieldShowOnEventHtml}</label>
                    </div>
                    
                    <div class="flex items-center event-field-filter-container transition-opacity duration-200">
                        <input type="hidden" name="event_custom_fields[${fieldKey}][filter]" value="0">
                        <input type="checkbox" name="event_custom_fields[${fieldKey}][filter]"
                            id="event_field_filter_${fieldKey}"
                            data-action="custom-field-filter-toggle"
                            value="1"
                            class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded event-field-filter-input">
                        <label for="event_field_filter_${fieldKey}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">${setup.fieldShowAsFilterHtml}</label>
                    </div>
                    <input type="hidden" name="event_custom_fields[${fieldKey}][index]" value="${fieldIndex || ''}">
                    ${fieldIndex ? `<span class="text-xs text-gray-400 dark:text-gray-500 font-mono">→ {custom_${fieldIndex}}</span>` : ''}
                </div>
                </div>
                <span class="flex flex-shrink-0 items-center gap-4">
                <button type="button" data-action="toggle-field-more" class="event-link" aria-expanded="false">${setup.moreOptionsRaw}</button>
                <button type="button" data-action="remove-custom-field" class="event-link is-danger">
                    ${setup.removeRaw}
                </button>
                </span>
            </div>
            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400 event-field-filter-help" style="display: none;"
                data-help="${setup.fieldShowAsFilterHelpHtml}"
                data-switch-note="${setup.fieldShowOnEventSwitchNoteHtml}"
                data-request-note="${setup.fieldRequestAnswerPublicNoteHtml}"
                data-private-note="${setup.fieldFilterPrivateNoteHtml}"></p>
            </div>
        </div>
    `;

    container.insertAdjacentHTML('beforeend', fieldHtml);
    const newItem = container.querySelector('.event-custom-field-item:last-child');
    const newTextarea = newItem ? newItem.querySelector('.ai-prompt-textarea') : null;
    if (newTextarea) {
        newTextarea.placeholder = getRandomAiPromptPlaceholder();
    }
    const newPresetSelect = newItem ? newItem.querySelector('[data-action="custom-field-regex-preset"]') : null;
    if (newPresetSelect) {
        Object.keys(eventFieldRegexPresets).forEach(function (label) {
            const option = document.createElement('option');
            option.value = eventFieldRegexPresets[label];
            option.textContent = label;
            newPresetSelect.appendChild(option);
        });
    }
    updateEventFieldFilterState(newItem);
    // Show all drag handles when there are 2+ fields
    const fieldItems = container.querySelectorAll('.event-custom-field-item');
    if (fieldItems.length > 1) {
        container.querySelectorAll('.custom-field-drag-handle').forEach(h => h.classList.remove('hidden'));
    }
    updateEventCustomFieldButton();
}

export function removeEventCustomField(button) {
    const fieldItem = button.closest('.event-custom-field-item');
    if (fieldItem) {
        // Free up the index when removing a field
        const fieldIndex = parseInt(fieldItem.dataset.fieldIndex);
        if (fieldIndex) {
            usedEventFieldIndices = usedEventFieldIndices.filter(i => i !== fieldIndex);
        }
        fieldItem.remove();
        // Hide drag handles when only 1 field remains
        const container = document.getElementById('event-custom-fields-container');
        if (container.querySelectorAll('.event-custom-field-item').length <= 1) {
            container.querySelectorAll('.custom-field-drag-handle').forEach(h => h.classList.add('hidden'));
        }
        updateEventCustomFieldButton();
    }
}

export function toggleEventFieldOptions(selectElement) {
    const fieldItem = selectElement.closest('.event-custom-field-item');
    const optionsContainer = fieldItem.querySelector('.event-field-options-container');
    if (selectElement.value === 'dropdown' || selectElement.value === 'multiselect') {
        optionsContainer.style.display = 'block';
    } else {
        optionsContainer.style.display = 'none';
    }

    // A validation pattern only applies to free text - the other widgets constrain themselves.
    const regexContainer = fieldItem.querySelector('.event-field-regex-container');
    if (regexContainer) {
        const acceptsRegex = selectElement.value === 'string' || selectElement.value === 'multiline_string';
        regexContainer.style.display = acceptsRegex ? 'block' : 'none';
    }

    updateEventFieldFilterState(fieldItem);
}

// "Show as filter": offered for the filterable types only, and until the owner clicks it, it
// follows the type's default (Role::customFieldFilterDefault) - dropdowns and multiselects on,
// text off. A private field is never a filter, so the box is dimmed, but NOT disabled: a disabled
// checkbox does not post, the hidden 0 would win, and the saved choice would be lost.
export function updateEventFieldFilterState(fieldItem) {
    if (!fieldItem) return;

    const typeSelect = fieldItem.querySelector('select[data-action="toggle-field-options"]');
    const container = fieldItem.querySelector('.event-field-filter-container');
    const checkbox = fieldItem.querySelector('.event-field-filter-input');
    const privateBox = fieldItem.querySelector('[data-action="custom-field-private-toggle"]');
    const help = fieldItem.querySelector('.event-field-filter-help');
    if (!typeSelect || !container || !checkbox) return;

    const type = typeSelect.value;
    const filterable = eventFieldFilterableTypes.includes(type);
    container.style.display = filterable ? '' : 'none';

    if (checkbox.dataset.touched !== '1') {
        checkbox.checked = type === 'dropdown' || type === 'multiselect';
    }

    const isPrivate = !!(privateBox && privateBox.checked);
    container.classList.toggle('opacity-50', isPrivate);

    // "On event page" is every type's, and a private field is never there either.
    const onEventBox = fieldItem.querySelector('.event-field-on-event-input');
    const onEventContainer = fieldItem.querySelector('.event-field-on-event-container');
    if (onEventContainer) onEventContainer.classList.toggle('opacity-50', isPrivate);
    const onEvent = !!(onEventBox && onEventBox.checked);

    if (help) {
        const notes = [];
        if (isPrivate) {
            // Said for every private field, whatever its type: both boxes beside it are dimmed,
            // and until 2026-10 a private switch or date was dimmed with nothing to say why.
            notes.push(help.dataset.privateNote || '');
        } else {
            if (filterable && checkbox.checked && type === 'string') {
                // Only free text needs the advice: the option lists are consistent by construction.
                notes.push(help.dataset.help || '');
            }
            if (onEvent && type === 'switch') {
                // Or an owner ticks it, opens an event where the switch is off, and sees nothing.
                notes.push(help.dataset.switchNote || '');
            }
            // Free text that a stranger types on the request form and that the event page then
            // prints: accepting the request is what publishes it, and this is where that is
            // decided. A choice from the owner's own list, a date or a Yes/No needs no warning.
            const onRequestBox = fieldItem.querySelector('[data-action="custom-field-on-request-toggle"]');
            if (onEvent && onRequestBox && onRequestBox.checked && (type === 'string' || type === 'multiline_string')) {
                notes.push(help.dataset.requestNote || '');
            }
        }
        const text = notes.filter(Boolean).join(' ');
        help.textContent = text;
        help.style.display = text ? '' : 'none';
    }
}

// Live pattern tester: the owner types a sample value and sees immediately whether their pattern
// accepts it. Anchored the same way the server anchors it, so the two agree.
export function updateEventFieldRegexResult(fieldItem) {
    if (!fieldItem) return;

    const patternInput = fieldItem.querySelector('.event-field-regex-input');
    const testInput = fieldItem.querySelector('.event-field-regex-test');
    const result = fieldItem.querySelector('.event-field-regex-result');
    if (!patternInput || !testInput || !result) return;

    const pattern = patternInput.value.trim();
    result.className = 'event-field-regex-result text-xs whitespace-nowrap';

    if (!pattern) {
        result.textContent = '';
        return;
    }

    let regex;
    try {
        regex = new RegExp('^(?:' + pattern + ')$', 'u');
    } catch (e) {
        result.textContent = eventFieldRegexInvalidText;
        result.classList.add('text-red-600', 'dark:text-red-400');
        return;
    }

    if (!testInput.value) {
        result.textContent = '';
        return;
    }

    if (regex.test(testInput.value)) {
        result.textContent = '✓ ' + eventFieldRegexMatchText;
        result.classList.add('text-green-600', 'dark:text-green-400');
    } else {
        result.textContent = '✗ ' + eventFieldRegexNoMatchText;
        result.classList.add('text-red-600', 'dark:text-red-400');
    }
}

// Jump from Engagement > Requests to where the request-form questions are actually defined.
export function gotoCustomFieldsTab() {
    window.FormKit.showSection('section-subschedules');
    window.FormKit.openRow('customize', 'custom-fields');

    const container = document.getElementById('event-custom-fields-container');
    if (container) {
        container.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

export function applyEventFieldRegexPreset(selectElement) {
    const fieldItem = selectElement.closest('.event-custom-field-item');
    if (!fieldItem || !selectElement.value) return;

    const patternInput = fieldItem.querySelector('.event-field-regex-input');
    if (patternInput) {
        patternInput.value = selectElement.value;
        updateEventFieldRegexResult(fieldItem);
    }
}

function updateEventCustomFieldButton() {
    const container = document.getElementById('event-custom-fields-container');
    const currentCount = container.querySelectorAll('.event-custom-field-item').length;
    const addButton = document.getElementById('add-event-custom-field-btn');
    if (currentCount >= 10) {
        addButton.classList.add('hidden');
    } else {
        addButton.classList.remove('hidden');
    }
}

// Sortable: a field dropped in a new place that has no number (one saved before fields were numbered)
// takes the lowest free one.
export function initSortable() {
    var customFieldsList = document.getElementById('event-custom-fields-container');
    if (customFieldsList && typeof Sortable !== 'undefined') {
        Sortable.create(customFieldsList, {
            handle: '.custom-field-drag-handle',
            animation: 150,
            ghostClass: 'opacity-50',
            onEnd: function() {
                // Update hidden index inputs to reflect new DOM order
                var items = customFieldsList.querySelectorAll('.event-custom-field-item');
                var usedIndices = [];
                items.forEach(function(item) {
                    var idx = parseInt(item.dataset.fieldIndex);
                    if (idx) usedIndices.push(idx);
                });
                var nextIdx = 1;
                items.forEach(function(item) {
                    var existingIdx = parseInt(item.dataset.fieldIndex);
                    if (!existingIdx) {
                        // Assign next available index for new fields
                        while (usedIndices.indexOf(nextIdx) !== -1) nextIdx++;
                        item.dataset.fieldIndex = nextIdx;
                        var input = item.querySelector('input[name$="[index]"]');
                        if (input) input.value = nextIdx;
                        usedIndices.push(nextIdx);
                        // Held, so the next field added does not take the same number.
                        usedEventFieldIndices.push(nextIdx);
                    }
                });
            },
        });
    }
}

// A custom field's rarely used parts: shown and hidden together.
export function toggleFieldMore(btn) {
    var fieldCard = btn.closest('.event-custom-field-item');
    var showMore = btn.getAttribute('aria-expanded') !== 'true';
    btn.setAttribute('aria-expanded', showMore ? 'true' : 'false');
    fieldCard.querySelectorAll('.sched-field-more').forEach(function(part) {
        part.hidden = ! showMore;
    });
}
