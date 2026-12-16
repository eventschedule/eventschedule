// The schedule form's Custom labels row (Customize > Custom labels in role/edit.blade.php): a word
// picked from the list wakes Add; Add puts the word's row in its place in the alphabet and takes it
// off the list; a row removed puts its word back on the list in its place. The form's one click
// handler (role-edit.js) calls addCustomLabel() and removeCustomLabel() by the buttons' data-action.
//
// What it starts from is App\View\Schedules\CustomLabelsEditor's (`customLabelsSetup` in the
// island, printed on a plan with custom labels only). Nothing here runs when the module is loaded.

var setup = null;
var customLabelDefaults;
var showEnField;

// Called by the entry only on a plan with custom labels, where the row is drawn.
export function init(config) {
    setup = config;
    customLabelDefaults = setup.customLabelDefaults;
    showEnField = setup.showEnField;

    // Enable/disable Add button based on select value
    document.getElementById('custom-label-select').addEventListener('change', function() {
        var btn = document.querySelector('[data-action="add-custom-label"]');
        if (this.value) {
            btn.disabled = false;
            btn.classList.remove('opacity-50', 'cursor-not-allowed');
        } else {
            btn.disabled = true;
            btn.classList.add('opacity-50', 'cursor-not-allowed');
        }
    });
}

export function addCustomLabel() {
    var select = document.getElementById('custom-label-select');
    var key = select.value;
    if (!key) return;

    // Check for duplicates
    if (document.querySelector('.custom-label-item[data-label-key="' + key + '"]')) return;

    var displayName = customLabelDefaults[key] || key;

    var labelField = 'block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm';
    var enFieldHtml = '';
    if (showEnField) {
        enFieldHtml = `<input type="text" name="custom_labels[${key}][value_en]" class="${labelField}"
                    aria-label="${setup.secondNameLabelHtml}" placeholder="${setup.autoTranslatedPlaceholderRaw}" maxlength="200" />`;
    }

    var newItem = document.createElement('div');
    newItem.className = 'event-list-row custom-label-item';
    newItem.setAttribute('data-list-row', '');
    newItem.dataset.labelKey = key;
    newItem.innerHTML = `
        <span class="sched-label-name" data-row-name>${displayName}</span>
        <div class="sched-label-fields ${showEnField ? 'has-second' : ''}">
            <input type="text" name="custom_labels[${key}][value]" class="${labelField}"
                aria-label="${displayName}" placeholder="${displayName}" maxlength="200" />
            ${enFieldHtml}
        </div>
        <button type="button" data-action="remove-custom-label" class="event-icon-btn is-remove" title="${setup.removeRaw}" aria-label="${setup.removeRaw}">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
        </button>
    `;

    // Insert in alphabetical order
    var list = document.getElementById('custom-labels-list');
    var items = list.querySelectorAll('.custom-label-item');
    var inserted = false;
    for (var i = 0; i < items.length; i++) {
        var itemName = items[i].querySelector('span').textContent.trim();
        if (displayName.localeCompare(itemName) < 0) {
            list.insertBefore(newItem, items[i]);
            inserted = true;
            break;
        }
    }
    if (!inserted) {
        list.appendChild(newItem);
    }
    var newValue = newItem.querySelector('input');
    if (newValue) {
        newValue.focus();
    }

    // Remove option from select
    var option = select.querySelector('option[value="' + key + '"]');
    if (option) option.remove();
    select.value = '';

    // Disable Add button
    var btn = document.querySelector('[data-action="add-custom-label"]');
    btn.disabled = true;
    btn.classList.add('opacity-50', 'cursor-not-allowed');
}

export function removeCustomLabel(btn) {
    var item = btn.closest('.custom-label-item');
    if (!item) return;

    var key = item.dataset.labelKey;
    var displayName = customLabelDefaults[key] || key;

    // Restore option to select in sorted position
    var select = document.getElementById('custom-label-select');
    var option = document.createElement('option');
    option.value = key;
    option.textContent = displayName;

    var options = select.querySelectorAll('option');
    var inserted = false;
    for (var i = 1; i < options.length; i++) { // skip first placeholder option
        if (displayName.localeCompare(options[i].textContent) < 0) {
            select.insertBefore(option, options[i]);
            inserted = true;
            break;
        }
    }
    if (!inserted) {
        select.appendChild(option);
    }

    item.remove();
}
