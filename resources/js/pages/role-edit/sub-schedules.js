// The schedule form's Sub-schedules row (Customize > Sub-schedules in role/edit.blade.php): a row
// added by "+ Add sub-schedule", a stored row's address copied, and its slug edited in place. The
// form's one click handler (role-edit.js) calls these by the row's data-action; the browser tests
// call addGroupField() through window, which the entry keeps.
//
// What a new row is drawn with is App\View\Schedules\SubSchedulesEditor's (`subSchedulesSetup` in
// the island): the words are already HTML-escaped, as the page printed them into the row's markup.
// Nothing here runs when the module is loaded: init() is called where this code stood in the
// entry, and the three functions only when a row's button is pressed.

var setup = null;

export function init(config) {
    setup = config;
}

// A new sub-schedule row. Its key counts up and is never reused: the list's length was used, so
// adding two, removing the first and adding a third gave the third the second one's key, and one
// of the two was lost on save.
//
// It starts past the rows the page was drawn with: after a refused save the new rows come back
// from old() under the keys they were posted with (new_0, new_1 ...), and starting from zero
// again gave the next one a key that was already on the page.
var newGroupIndex = null;
export function addGroupField() {
    const container = document.getElementById('group-items');
    if (newGroupIndex === null) {
        newGroupIndex = 0;
        container.querySelectorAll('input[name^="groups[new_"]').forEach(function(input) {
            const match = input.name.match(/^groups\[new_(\d+)\]/);
            if (match) {
                newGroupIndex = Math.max(newGroupIndex, parseInt(match[1], 10) + 1);
            }
        });
    }
    const idx = newGroupIndex++;
    const div = document.createElement('div');
    div.className = 'event-list-row';
    div.setAttribute('data-list-row', '');
    const field = 'block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] dark:focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] dark:focus:ring-[var(--brand-blue)] rounded-lg shadow-sm';
    div.innerHTML = `
        <div class="min-w-0 flex-1">
            <div class="sched-sub-line ${setup.subscheduleLineClass}">
                <input name="groups[new_${idx}][name]" type="text" class="${field}" aria-label="${setup.nameHtml}" placeholder="${setup.nameHtml}">
                ${setup.subscheduleSecondName ? `                <input name="groups[new_${idx}][name_en]" type="text" class="${field}" aria-label="${setup.secondNameLabelHtml}" placeholder="${setup.secondNameLabelHtml}">
                ` : ``}                <div class="vue-color-picker" title="${setup.colorHtml}" data-props='${JSON.stringify({
                    name: "groups[new_" + idx + "][color]",
                    initialColor: "",
                    colors: ["#EF4444","#F97316","#EAB308","#84CC16","#22C55E","#14B8A6","#06B6D4","#0EA5E9","#3B82F6","#6366F1","#A855F7","#EC4899","#F43F5E","#6B7280"],
                    clearLabel: setup.t.clear,
                    label: setup.t.color,
                    align: "end",
                })}'></div>
            </div>
        </div>
        <button type="button" data-action="remove-list-row" class="event-icon-btn is-remove" title="${setup.removeHtml}" aria-label="${setup.removeHtml}">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
        </button>
    `;
    container.appendChild(div);
    if (window.mountColorPicker) {
        div.querySelectorAll('.vue-color-picker').forEach(window.mountColorPicker);
    }
    const name = div.querySelector('input');
    if (name) {
        name.focus();
    }
}

export function copyGroupUrl(button, url) {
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

export function toggleGroupSlugEdit(groupId) {
    const urlDisplay = document.getElementById(`group-url-display-${groupId}`);
    const slugEdit = document.getElementById(`group-slug-edit-${groupId}`);
    const cancelButton = document.getElementById(`cancel-button-${groupId}`);
    const editButton = document.getElementById(`edit-button-${groupId}`);
    
    if (urlDisplay.classList.contains('hidden')) {
        urlDisplay.classList.remove('hidden');
        slugEdit.classList.add('hidden');
        if (cancelButton) {
            cancelButton.classList.add('hidden');
        }
        if (editButton) {
            editButton.classList.remove('hidden');
        }
    } else {
        urlDisplay.classList.add('hidden');
        slugEdit.classList.remove('hidden');
        if (cancelButton) {
            cancelButton.classList.remove('hidden');
        }
        if (editButton) {
            editButton.classList.add('hidden');
        }
        const slugInput = document.getElementById(`group_slug_${groupId}`);
        if (slugInput) {
            slugInput.focus();
        }
    }
}
