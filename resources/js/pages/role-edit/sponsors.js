// The schedule form's Sponsors row (Page content > Sponsors in role/edit.blade.php, drawn on Pro): the
// form opens from its link (and from a sponsor's Edit) and closes once it has done its work; a sponsor
// needs a logo, and one added is drawn as a card and posted as four fields of its own
// (new_sponsor_logos/names/urls/tiers[N]); a stored sponsor is edited in the same form, and a new logo
// makes it a new upload; the stored list (existing_sponsors) follows every edit, removal and drag; the
// strip's background follows its select; the list stops at the limit and warns before too many uploads
// wait for one save. The form's one click, input and change handler (role-edit.js) calls the exported
// functions by the controls' data-action.
//
// What it starts from is App\View\Schedules\SponsorsEditor's (`sponsorsSetup` in the island). init() is
// called where this code stood in the entry, at the top level while the module runs (before
// DOMContentLoaded); initForm(byId) from the summaries' DOMContentLoaded handler, and initSortable() and
// initLogoPreview() from the form's, each where its code stood; nothing runs when the module is loaded.

import { escapeHtml } from './html.js';

var setup = null;
var sponsorFileCounter = 0;
var editingSponsorItem = null;
var MAX_SPONSORS;
// PHP's max_file_uploads defaults to 20, and every unsaved sponsor adds one file input to the
// same POST. Warn well before that so uploads can't be silently dropped.
var MAX_PENDING_SPONSOR_UPLOADS = 15;

export function init(config) {
    setup = config;
    MAX_SPONSORS = setup.maxSponsors;
}

function updateSponsorHiddenInput() {
    var items = document.querySelectorAll('#sponsors-list .sponsor-item');
    var sponsors = [];
    items.forEach(function(item) {
        if (item.dataset.newIdx !== undefined) return;
        var data = JSON.parse(item.dataset.sponsor);
        sponsors.push(data);
    });
    var input = document.getElementById('existing_sponsors_input');
    if (input) input.value = JSON.stringify(sponsors);
    updateSponsorLimitVisibility();
}

export function updateSponsorBackground() {
    var mode = document.getElementById('sponsor_background_mode');
    var hidden = document.getElementById('sponsor_background_color');
    if (!mode || !hidden) return;

    var colorInput = document.getElementById('sponsor_background_color_input');
    var wrapper = document.getElementById('sponsor_background_color_wrapper');
    var isCustom = mode.value === 'custom';

    if (wrapper) wrapper.classList.toggle('hidden', !isCustom);

    if (isCustom) {
        hidden.value = colorInput ? colorInput.value : '';
    } else if (mode.value === 'transparent') {
        hidden.value = 'transparent';
    } else {
        hidden.value = '';
    }
}

function updateSponsorLimitVisibility() {
    var count = document.querySelectorAll('#sponsors-list .sponsor-item').length;
    var pending = document.querySelectorAll('#sponsors-list .sponsor-item[data-new-idx]').length;
    var limitMsg = document.getElementById('sponsor-limit-message');
    var pendingMsg = document.getElementById('sponsor-pending-uploads-message');
    var addForm = document.getElementById('add-sponsor-form');
    if (limitMsg) limitMsg.classList.toggle('hidden', count < MAX_SPONSORS);
    if (pendingMsg) pendingMsg.classList.toggle('hidden', pending < MAX_PENDING_SPONSOR_UPLOADS);
    // The add form doubles as the edit form, so it has to stay open while a row is being
    // edited - otherwise the pencil button silently does nothing once the list is at the cap.
    if (addForm) addForm.classList.toggle('hidden', count >= MAX_SPONSORS && !editingSponsorItem);
}

function previewSponsorLogo(input) {
    var preview = document.getElementById('sponsor_logo_preview');
    if (!input || !input.files || !input.files[0]) {
        if (preview) { preview.style.display = 'none'; preview.src = '#'; }
        return;
    }
    var reader = new FileReader();
    reader.onloadend = function() {
        preview.src = reader.result;
        preview.style.display = 'block';
    };
    reader.readAsDataURL(input.files[0]);
}

function buildSponsorCardHTML(name, tierBadge, urlDisplay, logoSrc) {
    return '<div class="drag-handle cursor-grab text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 flex-shrink-0"><svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path d="M7 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/></svg></div>' +
        '<div class="flex-shrink-0 bg-white dark:bg-gray-700 rounded border border-gray-200 dark:border-gray-600 flex items-center justify-center overflow-hidden" style="width: 120px; height: 80px;">' + (logoSrc ? '<img src="' + logoSrc + '" class="max-w-full max-h-full object-contain" />' : '') + '</div>' +
        '<div class="flex-1 min-w-0"><div class="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">' + escapeHtml(name) + '</div>' + tierBadge + urlDisplay + '</div>' +
        '<button type="button" data-action="edit-sponsor" class="flex-shrink-0 text-gray-400 hover:text-[var(--brand-blue)] transition-colors"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg></button>' +
        '<button type="button" data-action="remove-sponsor" class="flex-shrink-0 text-gray-400 hover:text-red-500 dark:hover:text-red-400 transition-colors"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg></button>';
}

function buildTierBadge(tier) {
    if (tier === 'gold') return '<span class="inline-block text-xs px-1.5 py-0.5 rounded bg-yellow-100 dark:bg-yellow-900/30 text-yellow-800 dark:text-yellow-300">' + setup.t.gold + '</span>';
    if (tier === 'silver') return '<span class="inline-block text-xs px-1.5 py-0.5 rounded bg-gray-200 dark:bg-gray-600 text-gray-700 dark:text-gray-300">' + setup.t.silver + '</span>';
    if (tier === 'bronze') return '<span class="inline-block text-xs px-1.5 py-0.5 rounded bg-orange-100 dark:bg-orange-900/30 text-orange-800 dark:text-orange-300">' + setup.t.bronze + '</span>';
    return '';
}

export function editSponsor(btn) {
    var item = btn.closest('.sponsor-item');
    if (!item) return;

    // Reset any previous edit state
    resetSponsorEditState();

    var sponsorData = JSON.parse(item.dataset.sponsor);
    editingSponsorItem = item;

    // Populate form fields
    var nameInput = document.getElementById('new_sponsor_name_input');
    var urlInput = document.getElementById('new_sponsor_url_input');
    var tierInput = document.getElementById('new_sponsor_tier_input');
    var fileInput = document.getElementById('new_sponsor_logo_input');

    if (nameInput) nameInput.value = sponsorData.name || '';
    if (urlInput) urlInput.value = sponsorData.url || '';
    if (tierInput) tierInput.value = sponsorData.tier || '';
    if (fileInput) fileInput.value = '';

    // Highlight the card being edited
    item.classList.add('ring-2', 'ring-[var(--brand-blue)]');

    // Reveal the shared add/edit form, which is hidden while the list is at the cap
    updateSponsorLimitVisibility();

    // Switch button to Save mode
    var actionText = document.getElementById('sponsor-action-text');
    var actionIcon = document.getElementById('sponsor-action-icon');
    if (actionText) actionText.textContent = setup.t.save;
    if (actionIcon) actionIcon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />';

    // Show cancel button
    var cancelBtn = document.getElementById('cancel-edit-sponsor-btn');
    if (cancelBtn) cancelBtn.classList.remove('hidden');

    // Scroll form into view
    var form = document.getElementById('add-sponsor-form');
    if (form) form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function resetSponsorEditState() {
    if (editingSponsorItem) {
        editingSponsorItem.classList.remove('ring-2', 'ring-[var(--brand-blue)]');
    }
    editingSponsorItem = null;

    // Clear form
    var nameInput = document.getElementById('new_sponsor_name_input');
    var urlInput = document.getElementById('new_sponsor_url_input');
    var tierInput = document.getElementById('new_sponsor_tier_input');
    var fileInput = document.getElementById('new_sponsor_logo_input');
    if (nameInput) nameInput.value = '';
    if (urlInput) urlInput.value = '';
    if (tierInput) tierInput.value = '';
    if (fileInput) fileInput.value = '';
    var logoPreview = document.getElementById('sponsor_logo_preview');
    if (logoPreview) { logoPreview.style.display = 'none'; logoPreview.src = '#'; }

    // Restore Add mode
    var actionText = document.getElementById('sponsor-action-text');
    var actionIcon = document.getElementById('sponsor-action-icon');
    if (actionText) actionText.textContent = setup.t.add_sponsor;
    if (actionIcon) actionIcon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />';

    // Hide cancel button
    var cancelBtn = document.getElementById('cancel-edit-sponsor-btn');
    if (cancelBtn) cancelBtn.classList.add('hidden');

    // Hide the form again if the list is at the cap
    updateSponsorLimitVisibility();
}

export function cancelEditSponsor() {
    resetSponsorEditState();
}

export function addSponsor() {
    var nameInput = document.getElementById('new_sponsor_name_input');
    var urlInput = document.getElementById('new_sponsor_url_input');
    var tierInput = document.getElementById('new_sponsor_tier_input');
    var fileInput = document.getElementById('new_sponsor_logo_input');

    var name = nameInput ? nameInput.value.trim() : '';
    var url = urlInput ? urlInput.value.trim() : '';
    var tier = tierInput ? tierInput.value : '';
    var hasNewFile = fileInput && fileInput.files.length > 0;

    // If editing an existing sponsor
    if (editingSponsorItem) {
        var item = editingSponsorItem;
        var tierBadge = buildTierBadge(tier);
        var urlDisplay = url ? '<div class="text-xs text-gray-500 dark:text-gray-400 truncate">' + escapeHtml(url) + '</div>' : '';

        if (item.dataset.newIdx !== undefined) {
            // Editing a new (unsaved) sponsor: update hidden inputs
            var idx = item.dataset.newIdx;
            var container = document.getElementById('new-sponsor-inputs-container');
            var nameHidden = container.querySelector('[name="new_sponsor_names[' + idx + ']"]');
            var urlHidden = container.querySelector('[name="new_sponsor_urls[' + idx + ']"]');
            var tierHidden = container.querySelector('[name="new_sponsor_tiers[' + idx + ']"]');
            if (nameHidden) nameHidden.value = name;
            if (urlHidden) urlHidden.value = url;
            if (tierHidden) tierHidden.value = tier;

            if (hasNewFile) {
                var dt = new DataTransfer();
                dt.items.add(fileInput.files[0]);
                var fileHidden = container.querySelector('[name="new_sponsor_logos[' + idx + ']"]');
                if (fileHidden) fileHidden.files = dt.files;
            }

            // Update card display
            var oldSponsorData = JSON.parse(item.dataset.sponsor);
            item.dataset.sponsor = JSON.stringify({name: name, logo: oldSponsorData.logo, url: url || null, tier: tier});

            if (hasNewFile) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    item.dataset.logoUrl = e.target.result;
                    item.innerHTML = buildSponsorCardHTML(name, tierBadge, urlDisplay, e.target.result);
                    resetSponsorEditState();
                };
                reader.readAsDataURL(fileInput.files[0]);
            } else {
                var logoSrc = item.dataset.logoUrl || '';
                item.innerHTML = buildSponsorCardHTML(name, tierBadge, urlDisplay, logoSrc);
                resetSponsorEditState();
            }
        } else {
            // Editing an existing (saved) sponsor
            if (hasNewFile) {
                // Convert to "new" sponsor with hidden file inputs
                var oldSponsorData = JSON.parse(item.dataset.sponsor);
                var idx = sponsorFileCounter++;
                var container = document.getElementById('new-sponsor-inputs-container');

                var dt = new DataTransfer();
                dt.items.add(fileInput.files[0]);

                var fileHidden = document.createElement('input');
                fileHidden.type = 'file';
                fileHidden.name = 'new_sponsor_logos[' + idx + ']';
                fileHidden.style.display = 'none';
                fileHidden.files = dt.files;
                container.appendChild(fileHidden);

                var nameHidden = document.createElement('input');
                nameHidden.type = 'hidden';
                nameHidden.name = 'new_sponsor_names[' + idx + ']';
                nameHidden.value = name;
                container.appendChild(nameHidden);

                var urlHidden = document.createElement('input');
                urlHidden.type = 'hidden';
                urlHidden.name = 'new_sponsor_urls[' + idx + ']';
                urlHidden.value = url;
                container.appendChild(urlHidden);

                var tierHidden = document.createElement('input');
                tierHidden.type = 'hidden';
                tierHidden.name = 'new_sponsor_tiers[' + idx + ']';
                tierHidden.value = tier;
                container.appendChild(tierHidden);

                item.dataset.newIdx = idx;
                item.dataset.sponsor = JSON.stringify({name: name, logo: '', url: url || null, tier: tier});

                var reader = new FileReader();
                reader.onload = function(e) {
                    item.dataset.logoUrl = e.target.result;
                    item.innerHTML = buildSponsorCardHTML(name, tierBadge, urlDisplay, e.target.result);
                    resetSponsorEditState();
                    updateSponsorHiddenInput();
                };
                reader.readAsDataURL(fileInput.files[0]);
            } else {
                // No new logo: just update data-sponsor JSON
                var oldSponsorData = JSON.parse(item.dataset.sponsor);
                item.dataset.sponsor = JSON.stringify({name: name, logo: oldSponsorData.logo, url: url || null, tier: tier});
                var logoSrc = item.dataset.logoUrl || '';
                item.innerHTML = buildSponsorCardHTML(name, tierBadge, urlDisplay, logoSrc);
                resetSponsorEditState();
                updateSponsorHiddenInput();
            }
        }
        return;
    }

    // Adding a new sponsor. Pressing Add with no logo chosen, or with the list full, used to do
    // nothing at all: it says why, beside the button.
    var sponsorNote = document.getElementById('sponsor-form-note');
    if (sponsorNote) {
        sponsorNote.textContent = '';
    }
    if (!fileInput || !hasNewFile) {
        if (sponsorNote) {
            sponsorNote.textContent = setup.t.sponsor_needs_logo_u;
        }
        return;
    }

    var file = fileInput.files[0];

    var count = document.querySelectorAll('#sponsors-list .sponsor-item').length;
    if (count >= MAX_SPONSORS) {
        if (sponsorNote) {
            sponsorNote.textContent = setup.maxSponsorsReached;
        }
        return;
    }

    var idx = sponsorFileCounter++;

    // Create hidden file inputs for form submission
    var container = document.getElementById('new-sponsor-inputs-container');
    var dt = new DataTransfer();
    dt.items.add(file);

    var fileHidden = document.createElement('input');
    fileHidden.type = 'file';
    fileHidden.name = 'new_sponsor_logos[' + idx + ']';
    fileHidden.style.display = 'none';
    fileHidden.files = dt.files;
    container.appendChild(fileHidden);

    var nameHidden = document.createElement('input');
    nameHidden.type = 'hidden';
    nameHidden.name = 'new_sponsor_names[' + idx + ']';
    nameHidden.value = name;
    container.appendChild(nameHidden);

    var urlHidden = document.createElement('input');
    urlHidden.type = 'hidden';
    urlHidden.name = 'new_sponsor_urls[' + idx + ']';
    urlHidden.value = url;
    container.appendChild(urlHidden);

    var tierHidden = document.createElement('input');
    tierHidden.type = 'hidden';
    tierHidden.name = 'new_sponsor_tiers[' + idx + ']';
    tierHidden.value = tier;
    container.appendChild(tierHidden);

    // Create preview card
    var reader = new FileReader();
    reader.onload = function(e) {
        var tierBadge = buildTierBadge(tier);
        var urlDisplay = url ? '<div class="text-xs text-gray-500 dark:text-gray-400 truncate">' + escapeHtml(url) + '</div>' : '';

        var div = document.createElement('div');
        div.className = 'sponsor-item flex items-center gap-3 p-3 bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg';
        div.dataset.sponsor = JSON.stringify({name: name, logo: '', url: url || null, tier: tier});
        div.dataset.newIdx = idx;
        div.dataset.logoUrl = e.target.result;
        div.innerHTML = buildSponsorCardHTML(name, tierBadge, urlDisplay, e.target.result);

        document.getElementById('sponsors-list').appendChild(div);
        updateSponsorLimitVisibility();
    };
    reader.readAsDataURL(file);

    // Reset form inputs
    if (nameInput) nameInput.value = '';
    if (urlInput) urlInput.value = '';
    if (tierInput) tierInput.value = '';
    fileInput.value = '';
}

export function removeSponsor(btn) {
    var item = btn.closest('.sponsor-item');
    if (!item) return;

    // If removing the item being edited, reset edit state first
    if (editingSponsorItem === item) {
        resetSponsorEditState();
    }

    // If it's a new (not yet saved) sponsor, remove its hidden file inputs
    if (item.dataset.newIdx !== undefined) {
        var idx = item.dataset.newIdx;
        var container = document.getElementById('new-sponsor-inputs-container');
        container.querySelectorAll('[name="new_sponsor_logos[' + idx + ']"], [name="new_sponsor_names[' + idx + ']"], [name="new_sponsor_urls[' + idx + ']"], [name="new_sponsor_tiers[' + idx + ']"]').forEach(function(el) {
            el.remove();
        });
    }

    item.remove();
    updateSponsorHiddenInput();
}

// Sponsors: an empty list says so, the form opens from its link (and from a sponsor's Edit)
// and closes once it has done its work, and the background shows once there is a sponsor.
export function initForm(byId) {
    var sponsorShell = byId('sponsor-form-shell');
    var sponsorOpen = byId('sponsor-form-open');
    var sponsorList = byId('sponsors-list');
    function showSponsorForm(open) {
        if (! sponsorShell) {
            return;
        }
        sponsorShell.hidden = ! open;
        syncSponsors();
    }
    function syncSponsors() {
        var count = sponsorList ? sponsorList.querySelectorAll('.sponsor-item').length : 0;
        var empty = byId('sponsors-empty');
        var background = byId('sponsor-background-controls');
        if (empty) {
            empty.hidden = count > 0;
        }
        if (background) {
            background.hidden = count === 0;
        }
        if (sponsorOpen && sponsorShell) {
            // Not offered while the form is open, or while the list is full.
            sponsorOpen.hidden = ! sponsorShell.hidden || count >= MAX_SPONSORS;
        }
    }
    var sponsorClose = byId('sponsor-form-close');
    if (sponsorClose) {
        sponsorClose.addEventListener('click', function() {
            // Cancel means what was typed is not wanted: the form closes empty.
            if (typeof resetSponsorEditState === 'function') {
                resetSponsorEditState();
            }
            showSponsorForm(false);
        });
    }
    if (sponsorOpen) {
        sponsorOpen.addEventListener('click', function() {
            showSponsorForm(true);
            var sponsorName = byId('new_sponsor_name_input');
            if (sponsorName) {
                sponsorName.focus();
            }
        });
    }
    if (sponsorList) {
        new MutationObserver(function() {
            showSponsorForm(false);
        }).observe(sponsorList, { childList: true });
        sponsorList.addEventListener('click', function(event) {
            if (event.target.closest('[data-action="edit-sponsor"]')) {
                showSponsorForm(true);
            }
        });
        document.addEventListener('click', function(event) {
            if (! event.target.closest) {
                return;
            }
            if (event.target.closest('[data-action="cancel-edit-sponsor"]')) {
                showSponsorForm(false);
            }
            // Add, or Save on a sponsor being edited: closed once the page's own handler has
            // run, unless it left a reason not to (no logo chosen).
            if (event.target.closest('[data-action="add-sponsor"]')) {
                setTimeout(function() {
                    var note = byId('sponsor-form-note');
                    if (! note || ! note.textContent) {
                        showSponsorForm(false);
                    }
                }, 0);
            }
        });
        syncSponsors();
    }
}

// --- Initialize SortableJS for sponsor logos ---
export function initSortable() {
    var sponsorsList = document.getElementById('sponsors-list');
    if (sponsorsList && typeof Sortable !== 'undefined') {
        Sortable.create(sponsorsList, {
            handle: '.drag-handle',
            animation: 150,
            ghostClass: 'opacity-50',
            onEnd: function() {
                updateSponsorHiddenInput();
            }
        });
    }
}

// --- Sponsor logo preview ---
export function initLogoPreview() {
    var sponsorLogoInput = document.getElementById('new_sponsor_logo_input');
    if (sponsorLogoInput) {
        sponsorLogoInput.addEventListener('change', function() {
            previewSponsorLogo(this);
        });
    }
}
