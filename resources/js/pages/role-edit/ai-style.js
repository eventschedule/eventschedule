// What the AI style dialog (components/ai-generate-modal, printed by role/edit.blade.php) asks of the schedule form and hands
// to it: the look it starts from, which of its parts the owner has already chosen, and the colour, the font and the
// pictures it came back with. The dialog calls all three by name on window, so init() puts them there; the entry
// calls it only where the page prints the dialog (`ai` in the island). Nothing runs when the module is loaded.

import { updatePreview } from './style-preview.js';
import { showStyleTab } from './style.js';

export function init() {
    window.getStyleExtraData = function() {
        return {
            accent_color: document.getElementById('accent_color') ? document.getElementById('accent_color').value : '',
            font_family: document.getElementById('font_family') ? document.getElementById('font_family').value : '',
            name: document.getElementById('name').value,
            type: document.querySelector('input[name="type"]') ? document.querySelector('input[name="type"]').value : (document.querySelector('select[name="type"]') ? document.querySelector('select[name="type"]').value : ''),
            short_description: document.getElementById('short_description') ? document.getElementById('short_description').value : '',
        };
    };

    window.getStyleCurrentValues = function() {
        var values = [];
        var accentColor = document.getElementById('accent_color');
        if (accentColor && accentColor.value.toLowerCase() !== '#007bff') values.push('accent_color');
        var fontFamily = document.getElementById('font_family');
        if (fontFamily && fontFamily.value !== 'Roboto') values.push('font');
        var profileExisting = document.getElementById('profile_image_existing');
        var profileFileInput = document.getElementById('profile_image');
        if (profileExisting || (profileFileInput && profileFileInput.files && profileFileInput.files.length > 0)) values.push('profile_image');
        var headerExisting = document.getElementById('delete_header_image_button');
        var headerFileInput = document.getElementById('header_image_url');
        if ((headerExisting && headerExisting.style.display !== 'none') || (headerFileInput && headerFileInput.files && headerFileInput.files.length > 0)) values.push('header_image');
        var bgExisting = document.getElementById('background_image_existing');
        var bgFileInput = document.getElementById('background_image_url');
        if (bgExisting || (bgFileInput && bgFileInput.files && bgFileInput.files.length > 0)) values.push('background_image');
        return values;
    };

    window.handleAiStyleResults = function(data) {
        // Apply accent color
        if (data.accent_color) {
            var accentInput = document.getElementById('accent_color');
            if (accentInput) {
                accentInput.value = data.accent_color;
                accentInput.dispatchEvent(new Event('input', { bubbles: true }));
                accentInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        // Apply font
        if (data.font_family) {
            var fontSelect = document.getElementById('font_family');
            if (fontSelect) {
                fontSelect.value = data.font_family;
                fontSelect.dispatchEvent(new Event('input', { bubbles: true }));
                fontSelect.dispatchEvent(new Event('change', { bubbles: true }));
                var fontAction = fontSelect.getAttribute('data-action');
                if (fontAction) {
                    fontSelect.dispatchEvent(new CustomEvent('action', { detail: fontAction, bubbles: true }));
                }
            }
        }

        // Apply profile image
        if (data.profile_image_url && data.profile_image_filename) {
            var existingAiProfile = document.getElementById('ai_profile_image');
            if (existingAiProfile) existingAiProfile.remove();
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ai_profile_image';
            input.id = 'ai_profile_image';
            input.value = data.profile_image_filename;
            document.getElementById('edit-form').appendChild(input);

            // Shown as a picture that was just chosen: syncLogo() (on style:sync, below) puts it in
            // the tile in front of the stored one, with its own Remove.
            var previewClear = document.getElementById('profile_image_preview_clear');
            var previewImg = document.getElementById('profile_image_preview');
            if (previewImg && previewClear) {
                previewImg.src = data.profile_image_url;
                previewClear.style.display = 'inline-block';
            }
        }

        // Apply header image
        if (data.header_image_url && data.header_image_filename) {
            var existingAiHeader = document.getElementById('ai_header_image');
            if (existingAiHeader) existingAiHeader.remove();
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ai_header_image';
            input.id = 'ai_header_image';
            input.value = data.header_image_filename;
            document.getElementById('edit-form').appendChild(input);

            var headerPreviewClear = document.getElementById('header_image_url_preview_clear');
            var headerPreviewImg = document.getElementById('header_image_url_preview');
            if (headerPreviewImg && headerPreviewClear) {
                headerPreviewImg.src = data.header_image_url;
                headerPreviewClear.style.display = '';
            }
            var headerSelect = document.getElementById('header_image');
            if (headerSelect) {
                headerSelect.value = '';
                headerSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
            var customHeaderInput = document.getElementById('custom_header_input');
            if (customHeaderInput) customHeaderInput.style.display = '';
        }

        // Apply background image
        if (data.background_image_url && data.background_image_filename) {
            var existingAiBg = document.getElementById('ai_background_image');
            if (existingAiBg) existingAiBg.remove();
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ai_background_image';
            input.id = 'ai_background_image';
            input.value = data.background_image_filename;
            document.getElementById('edit-form').appendChild(input);

            var bgPreviewClear = document.getElementById('background_image_preview_clear');
            var bgPreviewImg = document.getElementById('background_image_preview');
            if (bgPreviewImg && bgPreviewClear) {
                bgPreviewImg.src = data.background_image_url;
                bgPreviewClear.style.display = '';
            }
            var bgRadio = document.getElementById('background_type_image');
            if (bgRadio) {
                bgRadio.checked = true;
                bgRadio.dispatchEvent(new Event('change', { bubbles: true }));
            }
            var bgSelect = document.getElementById('background_image');
            if (bgSelect) {
                bgSelect.value = '';
                bgSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
            var customImageInput = document.getElementById('custom_image_input');
            if (customImageInput) customImageInput.style.display = '';
        }

        // Branding is always on the page: close whichever row was open so the result is in view.
        showStyleTab('branding');

        // A picture arrives in a hidden field, with no event from any field: the tab is marked
        // unsaved by hand, and whoever draws from the fields reads them again.
        if (data.profile_image_filename || data.header_image_filename || data.background_image_filename) {
            window.FormKit.markDirty('section-style');
            if (window._markFormDirty) window._markFormDirty();
        }
        updatePreview();
        window.FormKit.refresh();
    };
}
