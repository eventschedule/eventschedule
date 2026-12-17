// The schedule form's lists of other schedules and of places to import from (role/edit.blade.php):
// a curator's event sources (their own tab: a row with its sub-schedule list, a schedule found by
// typing and picked from the list, a suggested schedule added by its chip), the approved schedules
// under Engagement > Requests (the same picker, asking for claimed schedules), the import addresses
// and cities under Integrations > Auto import with their Test button and its results dialog, and the
// AI import form's fields under Settings > New events, whose "Required" shows only beside a field
// that is on. The form's one click handler calls the add functions and closeImportOutput() by the
// buttons' data-action.
//
// What it starts from is App\View\Schedules\ImportListsEditor's (`importSetup` in the island).
// Nothing here runs when the module is loaded.

import { escapeHtml } from './html.js';

var setup = null;

// Called by the entry where this code stood (at the top level, before the page has loaded): the AI
// import fields' switches.
export function init(config) {
    setup = config;

    // Toggle "Required" label visibility for import fields
    document.querySelectorAll('.import-field-toggle').forEach(function(toggle) {
        var field = toggle.dataset.field;
        var label = document.getElementById('required_label_' + field);
        if (!label) return;
        label.style.display = toggle.checked ? '' : 'none';
        toggle.addEventListener('change', function() {
            label.style.display = this.checked ? '' : 'none';
            if (!this.checked) {
                var cb = label.querySelector('input[type=checkbox]');
                if (cb) cb.checked = false;
            }
        });
    });
}

// Called by the request settings' DOMContentLoaded handler where this code stood: the pickers of the
// rows drawn by the server, and the click elsewhere that closes their lists.
export function initSchedulePickers() {
    document.querySelectorAll('[data-subdomain-search]').forEach(function(el) {
        setupSubdomainAutocomplete(el);
    });

    document.querySelectorAll('[data-source-search]').forEach(function(el) {
        setupSourceAutocomplete(el);
    });

    document.addEventListener('click', function(e) {
        document.querySelectorAll('[data-subdomain-dropdown], [data-source-dropdown]').forEach(function(dropdown) {
            if (!dropdown.parentElement.contains(e.target)) {
                dropdown.classList.add('hidden');
                dropdown.innerHTML = '';
            }
        });
    });
}

// Called by the form's main DOMContentLoaded handler where this code stood.
export function initTestImportButton() {
    // Test import button
    var testImportBtn = document.getElementById('test-import-btn');
    if (testImportBtn) {
        testImportBtn.addEventListener('click', function() { testImport(this); });
    }
}

function testImport() {
    // Collect URLs from the new structure
    const urlInputs = document.querySelectorAll('input[name^="import_urls["]');
    const urls = Array.from(urlInputs).map(input => input.value.trim()).filter(url => url);
    
    // Collect cities from the new structure
    const cityInputs = document.querySelectorAll('input[name^="import_cities["]');
    const cities = Array.from(cityInputs).map(input => input.value.trim()).filter(city => city);
    
    // The button itself, not window.event's target: that only worked where the browser keeps one.
    const button = document.getElementById('test-import-btn');
    let importNote = document.getElementById('test-import-note');
    if (! importNote) {
        importNote = document.createElement('p');
        importNote.id = 'test-import-note';
        importNote.className = 'sched-inline-error';
        importNote.setAttribute('role', 'alert');
        button.insertAdjacentElement('afterend', importNote);
    }
    importNote.textContent = '';
    if (urls.length === 0 && cities.length === 0) {
        // Said beside the button, not in a dialog.
        importNote.textContent = setup.t.please_enter_urls_or_cities_u;
        return;
    }
    
    // Show loading state
    const originalText = button.textContent;
    button.textContent = setup.t.testing_u + '...';
    button.disabled = true;
    
    // Only test import if we have a subdomain (existing role)
    if (setup.roleExists) {
    // Make AJAX request to run console command
    fetch(setup.testImportUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': setup.csrfToken
        },
        body: JSON.stringify({
            urls: urls,
            cities: cities
        })
    })
    .then(response => {
        if (!response.ok) throw new Error('Request failed');
        return response.json();
    })
    .then(data => {
        if (data.success) {
            // Create a modal to show the detailed output
            showImportOutput(data.output, data.message);
        } else {
            // Show error output in modal
            showImportOutput(data.output || '', data.message, false);
        }
    })
    .catch(error => {
        showImportOutput('', setup.t.import_test_error + ': ' + error.message, false);
    })
    .finally(() => {
        button.textContent = originalText;
        button.disabled = false;
    });
    } else {
    // For new roles, just show a message
    alert(setup.t.save_role_first_to_test_import_u);
    button.textContent = originalText;
    button.disabled = false;
    }
}

function showImportOutput(output, message, isSuccess = true) {
    // Create modal HTML
    const modalHtml = `
        <div id="import-output-modal" class="fixed inset-0 bg-gray-600/50 overflow-y-auto h-full w-full z-50">
            <div class="relative top-20 mx-auto p-5 border w-11/12 md:w-3/4 lg:w-1/2 shadow-lg rounded-lg bg-white dark:bg-gray-800">
                <div class="mt-3">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                            ${setup.importTestResultsHtml}
                        </h3>
                    </div>
                    
                    <div class="mb-4">
                        <div class="flex items-center mb-2">
                            <div class="w-3 h-3 rounded-full ${isSuccess ? 'bg-green-500' : 'bg-red-500'} me-2"></div>
                            <span class="font-medium ${isSuccess ? 'text-green-700 dark:text-green-400' : 'text-red-700 dark:text-red-400'}">
                                ${message}
                            </span>
                        </div>
                    </div>
                    
                    ${output ? `
                        <div class="mb-4">
                            <h4 class="text-sm font-medium text-gray-900 dark:text-gray-100 mb-2">${setup.consoleOutputHtml}:</h4>
                            <div class="bg-gray-100 dark:bg-gray-700 rounded p-3 max-h-96 overflow-y-auto">
                                <pre class="text-xs text-gray-800 dark:text-gray-200 whitespace-pre-wrap">${escapeHtml(output)}</pre>
                            </div>
                        </div>
                    ` : ''}
                    
                    <div class="flex justify-end">
                        <button data-action="close-import-output" class="px-4 py-2 bg-gray-300 dark:bg-gray-600 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-400 dark:hover:bg-gray-500">
                            ${setup.closeHtml}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Add modal to page
    document.body.insertAdjacentHTML('beforeend', modalHtml);
}

export function closeImportOutput() {
    const modal = document.getElementById('import-output-modal');
    if (modal) {
        modal.remove();
    }
}

export function addImportUrlField() {
    const container = document.getElementById('import-url-items');
    const idx = container.children.length + '_' + Date.now();
    const div = document.createElement('div');
    div.className = 'mb-4 p-4 border border-gray-200 dark:border-gray-700 rounded-lg';
    div.innerHTML = `
        <div class="mb-4">
            <label for="import_url_new_${idx}" class="block font-medium text-sm text-gray-700 dark:text-gray-300">${setup.urlHtml}</label>
            <input name="import_urls[new_${idx}]" type="url" id="import_url_new_${idx}" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" />
        </div>
        <div class="flex gap-4 items-center">
            <button type="button" class="text-red-600 hover:text-red-800 dark:text-red-400 text-sm" data-action="remove-parent-item">
                ${setup.removeHtml}
            </button>
        </div>
    `;
    container.appendChild(div);
}

export function addApprovedSubdomainField() {
    const container = document.getElementById('approved-subdomains-items');
    const div = document.createElement('div');
    div.className = 'mb-2 relative';
    div.innerHTML = `
        <div class="flex items-center">
            <input type="text" data-subdomain-search placeholder="${setup.searchSchedulesAutocompleteHtml}" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" autocomplete="off" />
            <button type="button" data-action="remove-parent-item"
                class="ml-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 text-lg leading-none">&times;</button>
        </div>
        <input type="hidden" name="approved_subdomains[]" value="" />
        <div data-subdomain-dropdown class="hidden absolute left-0 right-0 mt-1 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl shadow-lg max-h-60 overflow-y-auto z-50"></div>
    `;
    container.appendChild(div);
    const searchInput = div.querySelector('[data-subdomain-search]');
    setupSubdomainAutocomplete(searchInput);
    searchInput.focus();
}

function setupSubdomainAutocomplete(inputEl) {
    if (!inputEl) return;
    const wrapper = inputEl.closest('.relative');
    const hiddenInput = wrapper.querySelector('input[name="approved_subdomains[]"]');
    const dropdown = wrapper.querySelector('[data-subdomain-dropdown]');
    let debounceTimer = null;
    const currentSubdomain = setup.currentSubdomain;

    inputEl.addEventListener('input', function() {
        const q = this.value.trim();
        clearTimeout(debounceTimer);

        if (q.length < 2) {
            dropdown.classList.add('hidden');
            dropdown.innerHTML = '';
            return;
        }

        debounceTimer = setTimeout(function() {
            const selectedSubdomains = [currentSubdomain];
            document.querySelectorAll('#approved-subdomains-items input[name="approved_subdomains[]"]').forEach(function(h) {
                if (h !== hiddenInput && h.value) {
                    selectedSubdomains.push(h.value);
                }
            });
            var excludeParams = '';
            selectedSubdomains.forEach(function(s) {
                excludeParams += '&exclude[]=' + encodeURIComponent(s);
            });
            const url = setup.searchSubdomainsUrl + '?q=' + encodeURIComponent(q) + '&claimed=1' + excludeParams;
            fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function(res) { return res.json(); })
            .then(function(results) {
                dropdown.innerHTML = '';
                if (results.length === 0) {
                    dropdown.classList.add('hidden');
                    return;
                }
                results.forEach(function(item) {
                    const row = document.createElement('div');
                    row.className = 'px-3 py-2 cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-700';
                    const nameText = item.name || item.subdomain;
                    const cityText = item.city ? ' <span class="text-xs text-gray-400">' + escapeHtml(item.city) + '</span>' : '';
                    row.innerHTML = '<div class="font-medium text-sm text-gray-900 dark:text-gray-100">' + escapeHtml(nameText) + cityText + '</div>'
                        + '<div class="text-xs text-gray-500 dark:text-gray-400">' + escapeHtml(item.subdomain) + '.eventschedule.com</div>';
                    row.addEventListener('click', function() {
                        hiddenInput.value = item.subdomain;
                        inputEl.value = nameText + ' (' + item.subdomain + ')';
                        inputEl.readOnly = true;
                        inputEl.classList.add('bg-gray-50', 'dark:bg-gray-800');
                        dropdown.classList.add('hidden');
                        dropdown.innerHTML = '';
                    });
                    dropdown.appendChild(row);
                });
                dropdown.classList.remove('hidden');
            });
        }, 300);
    });
}

// Event sources: the talent/venue schedules this curator pulls events from. Same shape as the
// approved-subdomains picker above, plus an optional sub-schedule per row.
export function addSourceScheduleField(subdomain, name) {
    const container = document.getElementById('source-schedule-items');
    if (!container) return;

    const groups = JSON.parse(container.dataset.groups || '{}');
    const div = document.createElement('div');
    div.className = 'mb-4 relative';
    div.setAttribute('data-source-row', '');

    let groupField = '<input type="hidden" name="source_groups[]" value="" />';
    if (Object.keys(groups).length) {
        let options = '<option value="">' + escapeHtml(container.dataset.groupNone) + '</option>';
        Object.keys(groups).forEach(function(hash) {
            options += '<option value="' + escapeHtml(hash) + '">' + escapeHtml(groups[hash]) + '</option>';
        });
        groupField = '<select name="source_groups[]" class="mt-2 block w-full text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">' + options + '</select>';
    }

    const picked = !!subdomain;
    div.innerHTML = `
        <div class="flex items-center">
            <input type="text" data-source-search placeholder="${setup.searchSchedulesAutocompleteHtml}" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" autocomplete="off" />
            <button type="button" data-action="remove-parent-item"
                class="ml-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 text-lg leading-none">&times;</button>
        </div>
        <input type="hidden" name="source_schedules[]" value="" />
        ${groupField}
        <div data-source-dropdown class="hidden absolute left-0 right-0 mt-1 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl shadow-lg max-h-60 overflow-y-auto z-50"></div>
    `;
    container.appendChild(div);

    const searchInput = div.querySelector('[data-source-search]');
    setupSourceAutocomplete(searchInput);

    if (picked) {
        // Suggested-source chip: fill it in as though it had been picked from the dropdown.
        div.querySelector('input[name="source_schedules[]"]').value = subdomain;
        searchInput.value = (name || subdomain) + ' (' + subdomain + ')';
        searchInput.readOnly = true;
        searchInput.classList.add('bg-gray-50', 'dark:bg-gray-800');
    } else {
        searchInput.focus();
    }
}

function setupSourceAutocomplete(inputEl) {
    if (!inputEl) return;
    const wrapper = inputEl.closest('[data-source-row]') || inputEl.closest('.relative');
    const hiddenInput = wrapper.querySelector('input[name="source_schedules[]"]');
    const dropdown = wrapper.querySelector('[data-source-dropdown]');
    let debounceTimer = null;
    const currentSubdomain = setup.currentSubdomain;

    inputEl.addEventListener('input', function() {
        const q = this.value.trim();
        clearTimeout(debounceTimer);

        if (q.length < 2) {
            dropdown.classList.add('hidden');
            dropdown.innerHTML = '';
            return;
        }

        debounceTimer = setTimeout(function() {
            const selected = [currentSubdomain];
            document.querySelectorAll('#source-schedule-items input[name="source_schedules[]"]').forEach(function(h) {
                if (h !== hiddenInput && h.value) {
                    selected.push(h.value);
                }
            });
            var excludeParams = '';
            selected.forEach(function(s) {
                excludeParams += '&exclude[]=' + encodeURIComponent(s);
            });
            // Only talent and venue schedules can be a source; a curator pulling from a
            // curator would chain aggregations.
            const url = setup.searchSubdomainsUrl + '?q=' + encodeURIComponent(q) + '&types=talent,venue' + excludeParams;
            fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function(res) { return res.json(); })
            .then(function(results) {
                dropdown.innerHTML = '';
                if (results.length === 0) {
                    dropdown.classList.add('hidden');
                    return;
                }
                results.forEach(function(item) {
                    const row = document.createElement('div');
                    row.className = 'px-3 py-2 cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-700';
                    const nameText = item.name || item.subdomain;
                    const cityText = item.city ? ' <span class="text-xs text-gray-400">' + escapeHtml(item.city) + '</span>' : '';
                    row.innerHTML = '<div class="font-medium text-sm text-gray-900 dark:text-gray-100" dir="auto">' + escapeHtml(nameText) + cityText + '</div>'
                        + '<div class="text-xs text-gray-500 dark:text-gray-400">' + escapeHtml(item.subdomain) + '</div>';
                    row.addEventListener('click', function() {
                        hiddenInput.value = item.subdomain;
                        inputEl.value = nameText + ' (' + item.subdomain + ')';
                        inputEl.readOnly = true;
                        inputEl.classList.add('bg-gray-50', 'dark:bg-gray-800');
                        dropdown.classList.add('hidden');
                        dropdown.innerHTML = '';
                    });
                    dropdown.appendChild(row);
                });
                dropdown.classList.remove('hidden');
            });
        }, 300);
    });
}

export function addImportCityField() {
    const container = document.getElementById('import-city-items');
    const idx = container.children.length + '_' + Date.now();
    const div = document.createElement('div');
    div.className = 'mb-4 p-4 border border-gray-200 dark:border-gray-700 rounded-lg';
    div.innerHTML = `
        <div class="mb-4">
            <label for="import_city_new_${idx}" class="block font-medium text-sm text-gray-700 dark:text-gray-300">${setup.cityHtml}</label>
            <input name="import_cities[new_${idx}]" type="text" id="import_city_new_${idx}" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" placeholder="${setup.placeholderCityHtml}" />
        </div>
        <div class="flex gap-4 items-center">
            <button type="button" class="text-red-600 hover:text-red-800 dark:text-red-400 text-sm" data-action="remove-parent-item">
                ${setup.removeHtml}
            </button>
        </div>
    `;
    container.appendChild(div);
}
