// The schedule form's script (resources/views/role/edit.blade.php), moved out of the page's inline
// <script> blocks into the Vite build (docs/REFACTOR_PLAN.md, F2a stage A: a verbatim relocation).
//
// Every value the server wrote into the old inline code is in ONE nonce'd data island in the page,
// window.RoleEditConfig, printed just above the form's main script; each place that held an
// interpolation reads it from there. A block the page printed only under a Blade @if runs here
// only when the island says so.
//
// Load order is part of the behaviour. This module is listed ahead of resources/js/app.js and
// ahead of public/js/searchable-select.js (layouts/app reads `page_vite_entries` off the request,
// which role/edit sets), so it runs after every inline script and before those two, as close as a
// module can come to where the inline code ran.
//
// This form is NOT a Vue app: it is server-rendered and wired by element id, and what moved here
// stays plain DOM script (CLAUDE.md, "The three tabbed forms share one kit"). A module is strict
// mode and its top-level names are its own: anything another script or a browser test reads by
// name is put on window explicitly.

const RoleEditConfig = window.RoleEditConfig;

// The AI style modal's three callbacks (the page prints the modal only where AI is on).
if (RoleEditConfig.ai) {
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

// The AI details modal's three callbacks (printed under the same test).
if (RoleEditConfig.ai) {
window.getScheduleDetailsExtraData = function() {
    var descTextarea = document.getElementById('description');
    var descValue = descTextarea && descTextarea._easyMDE ? descTextarea._easyMDE.value() : (descTextarea ? descTextarea.value : '');
    return {
        name: document.getElementById('name').value,
        short_description: document.getElementById('short_description').value,
        type: document.querySelector('input[name="type"]') ? document.querySelector('input[name="type"]').value : (document.querySelector('select[name="type"]') ? document.querySelector('select[name="type"]').value : ''),
        description: descValue
    };
};

window.getScheduleDetailsCurrentValues = function() {
    var values = [];
    var shortDesc = document.getElementById('short_description');
    if (shortDesc && shortDesc.value.trim()) values.push('short_description');
    var descTextarea = document.getElementById('description');
    var descValue = descTextarea && descTextarea._easyMDE ? descTextarea._easyMDE.value() : (descTextarea ? descTextarea.value : '');
    if (descValue.trim()) values.push('description');
    return values;
};

window.handleAiScheduleDetailsResults = function(data) {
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
};
}
