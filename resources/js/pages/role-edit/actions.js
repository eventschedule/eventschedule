// What a press, a letter or a choice on the schedule form (role/edit.blade.php) does when its element says so by
// name (data-action, data-trigger-file-input and the rest): one handler for each kind, on the document, so a row
// added to the page answers like the ones it came with. What is done is each part's own module's.

import { addGroupField, copyGroupUrl, toggleGroupSlugEdit } from './sub-schedules.js';
import { addCustomLabel, removeCustomLabel } from './custom-labels.js';
import { copyHostname, copyRoleUrl, toggleSubdomainEdit } from './schedule-url.js';
import { closeImportOutput, addImportUrlField, addApprovedSubdomainField, addSourceScheduleField, addImportCityField } from './import-lists.js';
import { showCopied } from './copied.js';
import { updatePreview } from './style-preview.js';
import { clearRoleFileInput, clearHeaderFileInput, previewImage, toggleCustomImageInput, toggleCustomHeaderInput, deleteRoleImage } from './style-pictures.js';
import { updateFontOptions, onChangeBackground, onChangeAuroraPalette, tryAurora, toggleHeaderImageForStyle } from './style.js';
import { updateSponsorBackground, editSponsor, cancelEditSponsor, addSponsor, removeSponsor } from './sponsors.js';
import { toggleFieldMore, addEventCustomField, removeEventCustomField, toggleEventFieldOptions, updateEventFieldFilterState, updateEventFieldRegexResult, gotoCustomFieldsTab, applyEventFieldRegexPreset } from './custom-fields.js';

export function init() {
    // --- Delegated click handler on document ---
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('[data-action]');
        if (!btn) {
            // Check for trigger file input buttons
            var triggerBtn = e.target.closest('[data-trigger-file-input]');
            if (triggerBtn) {
                var fileInput = document.getElementById(triggerBtn.dataset.triggerFileInput);
                if (fileInput) {
                    // The field is not emptied first: Change is offered while a picture is
                    // waiting, and a chooser that was cancelled must leave that picture alone.
                    fileInput.click();
                }
                return;
            }

            // Check for clear file input buttons
            var clearBtn = e.target.closest('[data-clear-file-input]');
            if (clearBtn) {
                clearRoleFileInput(clearBtn.dataset.clearFileInput, clearBtn.dataset.clearPreview, clearBtn.dataset.clearFilename);
                return;
            }

            // Check for delete image buttons
            var deleteBtn = e.target.closest('[data-delete-image-url]');
            if (deleteBtn) {
                deleteRoleImage(deleteBtn.dataset.deleteImageUrl, deleteBtn.dataset.deleteImageToken, deleteBtn.parentElement, deleteBtn.dataset.deleteImageStored);
                return;
            }

            // Check for clear header file button
            if (e.target.closest('#clear-header-file-btn')) {
                clearHeaderFileInput();
                return;
            }

            return;
        }

        var action = btn.dataset.action;

        switch (action) {
            case 'copy-role-url':
                copyRoleUrl(btn);
                break;
            case 'copy-hostname':
                copyHostname(btn);
                break;
            case 'copy-group-url':
                copyGroupUrl(btn, btn.dataset.copyUrl);
                break;
            case 'copy-vanity-url':
                navigator.clipboard.writeText(btn.dataset.url).then(function() {
                    showCopied(btn, function() {
                        btn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5 text-green-500"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>';
                    }, 1500);
                }).catch(function() {});
                break;
            case 'toggle-subdomain-edit':
                toggleSubdomainEdit();
                break;
            case 'open-modal':
                // components/modal listens for this on window.
                window.dispatchEvent(new CustomEvent('open-modal', { detail: btn.dataset.modal }));
                break;
            case 'toggle-group-slug':
                toggleGroupSlugEdit(btn.dataset.groupId);
                break;
            case 'remove-parent-item':
                btn.parentElement.parentElement.remove();
                break;
            case 'remove-list-row':
                btn.closest('[data-list-row]').remove();
                break;
            case 'toggle-field-more':
                toggleFieldMore(btn);
                break;
            case 'add-group-field':
                addGroupField();
                break;
            case 'add-import-url':
                addImportUrlField();
                break;
            case 'add-approved-subdomain':
                addApprovedSubdomainField();
                break;
            case 'add-source-schedule':
                addSourceScheduleField();
                break;
            case 'add-suggested-source':
                addSourceScheduleField(btn.dataset.subdomain, btn.dataset.name);
                btn.remove();
                break;
            case 'add-import-city':
                addImportCityField();
                break;
            case 'goto-custom-fields':
                gotoCustomFieldsTab();
                break;
            case 'add-custom-field':
                addEventCustomField();
                break;
            case 'remove-custom-field':
                removeEventCustomField(btn);
                break;
            case 'close-import-output':
                closeImportOutput();
                break;
            case 'add-sponsor':
                addSponsor();
                break;
            case 'remove-sponsor':
                removeSponsor(btn);
                break;
            case 'edit-sponsor':
                editSponsor(btn);
                break;
            case 'cancel-edit-sponsor':
                cancelEditSponsor();
                break;
            case 'add-custom-label':
                addCustomLabel();
                break;
            case 'remove-custom-label':
                removeCustomLabel(btn);
                break;
        }
    });

    // --- Delegated input handler for data-action elements ---
    document.addEventListener('input', function(e) {
        var el = e.target.closest('[data-action]');
        if (!el) return;

        var action = el.dataset.action;

        switch (action) {
            case 'update-preview-on-input':
                updatePreview();
                break;
            case 'custom-field-regex-input':
            case 'custom-field-regex-test':
                updateEventFieldRegexResult(el.closest('.event-custom-field-item'));
                break;
            case 'header-image-input':
                toggleCustomHeaderInput();
                updatePreview();
                break;
            case 'background-image-input':
                toggleCustomImageInput();
                updatePreview();
                break;
            case 'background-colors-input':
                updatePreview();
                break;
            case 'aurora-palette-input':
                onChangeAuroraPalette();
                updatePreview();
                break;
            case 'rotation-input':
                updatePreview();
                document.getElementById('rotation_value').textContent = el.value + '\u00B0';
                break;
            case 'subdomain-sanitize':
                el.value = el.value.toLowerCase().replace(/[^a-z0-9-]/g, '');
                break;
            case 'sponsor-background-change':
                updateSponsorBackground();
                break;
        }
    });

    // "Try Aurora", beside the background pictures.
    document.addEventListener('click', function(e) {
        var el = e.target.closest('[data-action="try-aurora"]');
        if (el) {
            e.preventDefault();
            tryAurora();
            updatePreview();
        }
    });

    // --- Delegated change handler for data-action elements ---
    document.addEventListener('change', function(e) {
        var el = e.target.closest('[data-action]');
        if (!el) return;

        var action = el.dataset.action;

        switch (action) {
            case 'background-type-change':
                onChangeBackground();
                updatePreview();
                break;
            case 'font-family-change':
                updatePreview();
                break;
            case 'header-style-change':
                toggleHeaderImageForStyle();
                updatePreview();
                break;
            case 'sponsor-background-change':
                updateSponsorBackground();
                break;
            case 'toggle-field-options':
                toggleEventFieldOptions(el);
                break;
            case 'custom-field-filter-toggle':
                el.dataset.touched = '1';
                updateEventFieldFilterState(el.closest('.event-custom-field-item'));
                break;
            case 'custom-field-private-toggle':
            case 'custom-field-on-event-toggle':
            case 'custom-field-on-request-toggle':
                updateEventFieldFilterState(el.closest('.event-custom-field-item'));
                break;
            case 'custom-field-regex-preset':
                applyEventFieldRegexPreset(el);
                break;
            case 'header-image-input':
                toggleCustomHeaderInput();
                updatePreview();
                break;
            case 'background-image-input':
                toggleCustomImageInput();
                updatePreview();
                break;
            case 'background-colors-input':
                updatePreview();
                break;
            case 'aurora-palette-input':
                onChangeAuroraPalette();
                updatePreview();
                break;
            case 'language-change':
                updateFontOptions();
                updatePreview();
                break;
        }
    });

    // --- File input change handlers (delegated) ---
    document.addEventListener('change', function(e) {
        var el = e.target.closest('[data-file-trigger]');
        if (!el) return;

        var filenameTarget = el.dataset.filenameTarget;
        if (filenameTarget) {
            var filenameEl = document.getElementById(filenameTarget);
            if (filenameEl) {
                filenameEl.textContent = el.files[0] ? el.files[0].name : '';
            }
        }

        var previewTarget = el.dataset.previewTarget;
        if (previewTarget) {
            previewImage(el, previewTarget);
        }

        if (el.dataset.updatePreview === 'true') {
            updatePreview();
        }
    });
}
