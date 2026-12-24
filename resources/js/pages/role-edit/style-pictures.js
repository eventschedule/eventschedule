// The pictures of the schedule form's Style tab (role/edit.blade.php): the logo, the header and the background. A file
// just chosen is drawn in its place, measured and warned about, and can be taken back before Save; a stored one is
// deleted at once, after the page's question; each field's choice says which blocks are asked for with it; and the
// logo wall's order follows its list as it is dragged.
//
// The owner presses the picture walls above these blocks (StylePictureWall.vue), which call clearRoleFileInput() and
// clearHeaderFileInput() by name on window: the entry puts them there. The form's one click, input and change
// handler (role-edit.js) calls the rest. What it starts from is App\View\Schedules\StylePicturesEditor's
// (`stylePicturesSetup` in the island). init() is called at the top of the entry, and initLogoWallOrder() where its
// code stood, in the handler that wires the form; nothing runs when the module is loaded.

import { updatePreview } from './style-preview.js';

var setup = null;

export function init(config) {
    setup = config;
}

export function clearRoleFileInput(inputId, previewId, filenameId) {
    const input = document.getElementById(inputId);
    input.value = '';
    const preview = document.getElementById(previewId);
    const clearBtn = document.getElementById(previewId + '_clear');
    const filenameSpan = document.getElementById(filenameId);
    if (preview) {
        preview.src = '';
        preview.style.display = 'none';
    }
    if (clearBtn) {
        clearBtn.style.display = 'none';
    }
    if (filenameSpan) {
        filenameSpan.textContent = '';
    }
    forgetAiPicture(inputId);
    // What was said about the picture goes with it.
    if (inputId === 'background_image_url') {
        const refused = document.getElementById('background_image_size_warning');
        if (refused) {
            refused.textContent = '';
            refused.style.display = 'none';
        }
        measureBackgroundPicture();
    }
    updatePreview();
}

// A picture the AI generator made rides in a hidden field of its own, not in the file
// field. Removing the picture takes that field away too: left behind, the picture that
// had just been removed was saved all the same.
function forgetAiPicture(inputId) {
    const made = document.getElementById({ profile_image: 'ai_profile_image', header_image_url: 'ai_header_image', background_image_url: 'ai_background_image' }[inputId] || '');
    if (made) {
        made.remove();
    }
}

export function clearHeaderFileInput() {
    const input = document.getElementById('header_image_url');
    input.value = '';
    document.getElementById('header_image_url_filename').textContent = '';
    document.getElementById('header_image_url_preview_clear').style.display = 'none';
    // The picture itself goes too: left as it was, the preview went on showing it.
    document.getElementById('header_image_url_preview').setAttribute('src', '#');
    forgetAiPicture('header_image_url');
    updatePreview();
}

export function previewImage(input, previewId) {
    const preview = document.getElementById(previewId);
    const clearBtn = document.getElementById(previewId + '_clear');
    const warningElement = document.getElementById(previewId.split('_')[0] + '_image_size_warning');

    if (!input || !input.files || !input.files[0]) {
        if (preview) {
            preview.src = '';
        }
        if (clearBtn) {
            clearBtn.style.display = 'none';
        } else if (preview) {
            preview.style.display = 'none';
        }
        if (warningElement) {
            warningElement.textContent = '';
            warningElement.style.display = 'none';
        }
        updatePreview();
        return;
    }

    const file = input.files[0];
    const reader = new FileReader();

    reader.onloadend = function () {
        if (!reader.result) return;

        // Show preview immediately
        preview.src = reader.result;
        preview.style.display = '';
        if (clearBtn) {
            clearBtn.style.display = 'inline-block';
        }
        updatePreview();

        // Check dimensions/size asynchronously (for warnings only)
        const img = new Image();
        img.onload = function() {
            const width = this.width;
            const height = this.height;
            const fileSize = file.size / 1024 / 1024; // in MB
            let warningMessage = '';

            if (fileSize > 2.5) {
                warningMessage += setup.t.image_size_warning_u;
            }

            if (width !== height && previewId == 'profile_image_preview') {
                if (warningMessage) warningMessage += " ";
                warningMessage += setup.t.image_not_square_u;
            }

            if (previewId == 'background_image_preview') {
                checkBackgroundResolution(width, height);
            }

            if (warningElement) {
                if (warningMessage) {
                    warningElement.textContent = warningMessage;
                    warningElement.style.display = 'block';
                } else {
                    warningElement.textContent = '';
                    warningElement.style.display = 'none';
                }
            }
        };
        img.src = reader.result;
    }

    if (file) {
        reader.readAsDataURL(file);
    } else {
        preview.src = '';
        preview.style.display = 'none';
        if (warningElement) {
            warningElement.textContent = '';
            warningElement.style.display = 'none';
        }
        updatePreview();
    }
}

// An uploaded background too small to cover a wide window sharply: at least 1920 pixels
// wide is asked for (a 2.5MB file, as WebP, holds far more), and a picture that stands up
// is cut down to a band on a wide screen. Said for the file just chosen and for the stored
// one, from the picture's own size.
function checkBackgroundResolution(width, height) {
    var note = document.getElementById('background_image_resolution_note');
    if (! note) {
        return;
    }
    var lines = [];
    if (width && width < 1920) {
        lines.push(setup.t.background_too_narrow_u.replace(':width', width));
    }
    if (width && height && height > width) {
        lines.push(setup.t.background_portrait_u);
    }
    note.querySelector('[data-resolution-text]').textContent = lines.join(' ');
    note.hidden = lines.length === 0;
}

// The logo's tile and the words beside it: a picture just chosen stands in front of the
// stored one, Change is what the chooser says once there is a picture, and the tile shows
// its own mark only while there is none.
export function syncLogo() {
    var tile = document.getElementById('profile_image_tile');
    if (! tile) {
        return;
    }
    var chosen = document.getElementById('profile_image_preview');
    var pending = document.getElementById('profile_image_preview_clear');
    var stored = document.getElementById('profile_image_stored');
    var storedActions = document.getElementById('profile_image_existing');
    var source = chosen ? chosen.getAttribute('src') : '';
    var isPending = !! (pending && pending.style.display !== 'none' && source && source !== '#');
    if (chosen) {
        chosen.style.display = isPending ? '' : 'none';
    }
    if (stored) {
        stored.style.display = isPending ? 'none' : '';
    }
    if (storedActions) {
        storedActions.style.display = isPending ? 'none' : '';
    }
    var has = isPending || !! stored;
    tile.classList.toggle('is-empty', ! has);
    var change = document.getElementById('profile_image_change');
    if (change) {
        change.textContent = has ? change.dataset.change : change.dataset.choose;
    }
}

// A picture of the owner's own is chosen, changed and removed from the wall above these
// (StylePictureWall.vue). The blocks themselves are what an owner sees only if the islands
// never start, so they are still shown and hidden by the field's value.
export function toggleCustomImageInput() {
    const select = document.getElementById('background_image');
    const customInput = document.getElementById('custom_image_input');
    const existingImg = document.getElementById('background_image_existing');
    const isCustom = select.value === '';

    if (existingImg) {
        existingImg.style.display = isCustom ? '' : 'none';
    }

    const hasExistingImage = existingImg && existingImg.style.display !== 'none';
    customInput.style.display = (isCustom && !hasExistingImage) ? 'block' : 'none';

    // The note on the built-in pictures, beside them only.
    const builtInNote = document.getElementById('background_builtin_note');
    if (builtInNote) {
        builtInNote.hidden = isCustom;
    }

    measureBackgroundPicture();
}

// The resolution note is said about a picture the owner has just chosen from their own
// files and not saved yet: when it can still be swapped for a larger one. Not about the
// stored one, every visit, nor about one the AI generator made (it draws at 16:9, under
// 1920 wide), which the owner did not pick a size for. Measured where it is drawn; a
// picture still on its way is measured when it arrives.
function measureBackgroundPicture() {
    const select = document.getElementById('background_image');
    const input = document.getElementById('background_image_url');
    const chosen = input && input.files && input.files.length > 0 && ! document.getElementById('ai_background_image');
    const pending = chosen ? document.getElementById('background_image_preview') : null;
    const picture = select && select.value === '' && pending && pending.getAttribute('src') ? pending : null;

    if (! picture) {
        checkBackgroundResolution(0, 0);
        return;
    }
    const measure = function () {
        checkBackgroundResolution(picture.naturalWidth, picture.naturalHeight);
    };
    if (picture.complete && picture.naturalWidth) {
        measure();
    } else {
        // Asked again on arrival: by then another picture may be the one in use.
        picture.addEventListener('load', measureBackgroundPicture, { once: true });
    }
}

export function toggleCustomHeaderInput() {
    const select = document.getElementById('header_image');
    const customInput = document.getElementById('custom_header_input');
    const deleteBtn = document.getElementById('delete_header_image_button');
    const headerValue = select.value;
    const isCustom = headerValue === '';

    // Show/hide existing custom image with delete button
    if (deleteBtn) {
        deleteBtn.style.display = isCustom ? '' : 'none';
    }

    const hasExistingCustomImage = deleteBtn && deleteBtn.style.display !== 'none';
    customInput.style.display = (isCustom && !hasExistingCustomImage) ? 'block' : 'none';

    // Show/hide the logo wall settings (help text, empty warning, order list)
    const logoSettings = document.getElementById('logo_wall_settings');
    if (logoSettings) {
        logoSettings.style.display = headerValue === 'logos' ? '' : 'none';
    }
}

export function deleteRoleImage(url, token, element, storedId) {
    if (!confirm(setup.t.are_you_sure_u)) {
        return;
    }

    fetch(url, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': token,
            'Accept': 'application/json'
        }
    }).then(response => {
        if (response.ok) {
            if (element) {
                var showTarget = element.dataset.showOnDelete;
                element.remove();
                if (showTarget) {
                    var target = document.getElementById(showTarget);
                    if (target) target.style.display = '';
                }
                // The stored picture drawn somewhere else (the logo's tile) goes with it.
                var stored = storedId ? document.getElementById(storedId) : null;
                if (stored) stored.remove();
                if (typeof toggleCustomHeaderInput === 'function') toggleCustomHeaderInput();
                if (typeof toggleCustomImageInput === 'function') toggleCustomImageInput();
                // Whoever draws from the fields is told: the preview went on showing a picture
                // that had just been deleted. The fields are read again first, because a picture
                // wall then asks what was read whether a picture of the owner's own is left.
                if (typeof updatePreview === 'function') updatePreview();
                document.dispatchEvent(new CustomEvent('style:image-removed'));
            } else {
                location.reload();
            }
        } else {
            alert(setup.t.failed_to_delete_image);
        }
    });
}

export function initLogoWallOrder() {
    var logoWallList = document.getElementById('logo-wall-list');
    if (logoWallList && typeof Sortable !== 'undefined') {
        Sortable.create(logoWallList, {
            handle: '.drag-handle',
            animation: 150,
            ghostClass: 'opacity-50',
            onEnd: function() {
                var ids = Array.from(logoWallList.querySelectorAll('[data-role-id]'))
                    .map(function(el) { return el.dataset.roleId; });
                document.getElementById('logo_wall_order_input').value = JSON.stringify(ids);
                // The preview reads the order from the list itself.
                updatePreview();
                // A drag fires no input event: the tab is marked by hand, or the bar said
                // "unsaved changes" without naming Style.
                window.FormKit.markDirty('section-style');
                if (window._markFormDirty) window._markFormDirty();
                window.FormKit.refresh();
            }
        });
    }
}
