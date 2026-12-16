// The schedule form's Categories row (Customize > Categories in role/edit.blade.php): "+ Add category"
// draws a blank row at the end and focuses it; removing a category that events use asks first; "Reset
// to defaults" asks, then draws the install's twelve again (with their events, so the question still
// asks). The row's own buttons are wired here, not by the form's click handler.
//
// What it starts from is App\View\Schedules\CategoriesEditor's: the rows are the server's, and
// `categoriesSetup` in the island holds what a row drawn here is made with. init() is called from the
// form's DOMContentLoaded handler, where this code stood; nothing runs when the module is loaded.

var setup = null;

export function init(config) {
    setup = config;
    var categoriesList = document.getElementById('event-categories-container');
    if (categoriesList) {
        var showNameEnField = setup.showNameEnField;
        var secondNameLabel = escapeHtml(setup.categorySecondNameLabel);

        // formKey must be a unique string per row; all sub-fields share it so PHP groups them
        // into one outer entry. Empty `[]` brackets would scatter sub-keys into separate entries.
        function buildCategoryRowHtml(id, name, eventsCount, isCustom, formKey) {
            var colorPickerProps = JSON.stringify({
                name: "event_categories[" + formKey + "][color]",
                initialColor: "",
                colors: ["#EF4444","#F97316","#EAB308","#84CC16","#22C55E","#14B8A6","#06B6D4","#0EA5E9","#3B82F6","#6366F1","#A855F7","#EC4899","#F43F5E","#6B7280"],
                clearLabel: setup.t.clear,
                label: setup.t.color,
                align: "end",
            });
            var fieldClass = 'block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] dark:focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] dark:focus:ring-[var(--brand-blue)] rounded-lg shadow-sm';
            var nameEnBlock = showNameEnField
                ? `<input type="text" name="event_categories[${formKey}][name_en]" maxlength="80" class="${fieldClass}" aria-label="${secondNameLabel}" placeholder="${secondNameLabel}">`
                : '';
            return `
                <div class="event-list-row event-category-item" data-list-row data-category-id="${id}" data-is-custom="${isCustom ? '1' : '0'}">
                    <input type="hidden" name="event_categories[${formKey}][id]" value="${id}" class="event-category-id">
                    <div class="min-w-0 flex-1">
                        <div class="sched-sub-line ${showNameEnField ? '' : 'no-second'}">
                            <input type="text" name="event_categories[${formKey}][name]" value="${escapeHtml(name)}" maxlength="80" class="${fieldClass} event-category-name" data-events-count="${eventsCount}" aria-label="${setup.nameHtml}" placeholder="${setup.nameHtml}">
                            ${nameEnBlock}
                            <div class="vue-color-picker" title="${setup.colorHtml}" data-props='${colorPickerProps.replace(/'/g, "&#39;")}'></div>
                        </div>
                    </div>
                    <button type="button" data-action="remove-event-category" class="event-icon-btn is-remove" title="${setup.removeHtml}" aria-label="${setup.removeHtml}">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>`;
        }

        function mountPickersUnder(rootEl) {
            if (typeof window.mountColorPicker !== 'function' || !rootEl) return;
            rootEl.querySelectorAll('.vue-color-picker').forEach(window.mountColorPicker);
        }

        // Add category button — inserts a blank row at the bottom and focuses its name input.
        var addCategoryBtn = document.getElementById('add-event-category-btn');
        if (addCategoryBtn) {
            addCategoryBtn.addEventListener('click', function() {
                var nextId = parseInt(categoriesList.dataset.nextId || '100');
                categoriesList.dataset.nextId = String(nextId + 1);
                categoriesList.insertAdjacentHTML('beforeend', buildCategoryRowHtml(nextId, '', 0, true, 'new_' + nextId));
                var newRow = categoriesList.lastElementChild;
                mountPickersUnder(newRow);
                newRow.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                var nameInput = newRow.querySelector('.event-category-name');
                if (nameInput) nameInput.focus();
            });
        }

        // Delegated click handler for remove (preserves the in-use confirmation gate).
        categoriesList.addEventListener('click', function(e) {
            var btn = e.target.closest('button');
            if (!btn) return;
            var item = btn.closest('.event-category-item');
            if (!item) return;
            if (btn.dataset.action === 'remove-event-category') {
                var input = item.querySelector('.event-category-name');
                var count = input ? parseInt(input.dataset.eventsCount || '0') : 0;
                var name = input ? input.value : '';
                if (count > 0) {
                    // Replace :count first — count is numeric so it can't contain :name; doing :name first
                    // would clobber the :count placeholder if the user-typed name happens to contain ":count".
                    var msg = setup.t.remove_category_in_use_confirm
                        .replace(':count', count)
                        .replace(':name', name);
                    if (!confirm(msg)) return;
                }
                item.remove();
            }
        });

        // Reset to defaults — rebuild the 12 default rows in alphabetical order (server-pre-sorted).
        var resetBtn = document.getElementById('reset-event-categories-btn');
        if (resetBtn) {
            resetBtn.addEventListener('click', function() {
                if (!confirm(setup.t.reset_categories_confirm)) return;
                var defaults = [];
                try {
                    defaults = JSON.parse(categoriesList.dataset.defaultCategories || '[]');
                } catch (err) {
                    defaults = [];
                }
                categoriesList.querySelectorAll('.event-category-item').forEach(function(el) { el.remove(); });
                // Note: do NOT reset dataset.nextId to 100 — the server-allocated value already accounts
                // for any historical events.category_id, so resetting it backward could allow a future
                // Add to allocate an id that collides with orphaned historical events.
                defaults.forEach(function(d) {
                    categoriesList.insertAdjacentHTML('beforeend', buildCategoryRowHtml(d.id, d.name, d.events_count || 0, false, 'd_' + d.id));
                    mountPickersUnder(categoriesList.lastElementChild);
                });
                categoriesList.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        }

        function escapeHtml(s) {
            return String(s).replace(/[&<>"']/g, function(c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }
    }
}
