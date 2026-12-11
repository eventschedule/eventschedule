// The settings page's profile card script (resources/views/profile/partials/
// update-profile-information-form.blade.php: the picture picked, shown and checked before saving, a
// saved picture deleted, the phone number's code, and what the Localization and Appearance rows
// say), moved out of the page's inline <script> into the Vite build (lane I, the inline script
// budget: the stage-A recipe of docs/REFACTOR_PLAN.md F1, a verbatim relocation). Plain DOM.
//
// What the server wrote into the old inline code (the saved phone number, the page's token, two
// addresses and nine sentences) is ONE nonce'd data island printed where the script was,
// window.ProfileCardConfig, read where it was read. The small script after it (the accessibility
// widget's row) stays in the page.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed and registers its DOMContentLoaded
// listener, still before the event, but now AFTER the settings page's own (profile/edit), which it
// used to precede. Nothing here depends on that order: its click and change listeners are on the
// document and nothing ahead of them stops an event there; the two rows' summaries are registered
// here and drawn by its own FormKit.refresh(), and FormKit arms on window load, after both; the
// settings page reads none of what this sets up. Its names were the listener's own.

const ProfileCardConfig = window.ProfileCardConfig;

document.addEventListener('DOMContentLoaded', function() {
    // The warning about a picked image (too large, not square) is the page's amber panel.
    function setImageWarning(text) {
        var panel = document.getElementById('profile_image_size_warning');
        if (! panel) {
            return;
        }
        panel.querySelector('[data-notice-text]').textContent = text || '';
        panel.hidden = ! text;
    }

    function previewImage(input, previewId) {
        var preview = document.getElementById(previewId);
        var clearBtn = document.getElementById(previewId + '_clear');

        if (!input || !input.files || !input.files[0]) {
            if (preview) preview.src = '';
            if (clearBtn) clearBtn.style.display = 'none';
            setImageWarning('');
            return;
        }

        var file = input.files[0];
        var reader = new FileReader();

        reader.onloadend = function () {
            if (!reader.result) return;

            // Show preview immediately
            preview.src = reader.result;
            preview.style.display = '';
            if (clearBtn) clearBtn.style.display = 'inline-block';

            // Check dimensions/size asynchronously (for warnings only)
            var img = new Image();
            img.onload = function() {
                var width = this.width;
                var height = this.height;
                var fileSize = file.size / 1024 / 1024;
                var warningMessage = '';

                if (fileSize > 2.5) {
                    warningMessage += ProfileCardConfig.t.imageSizeWarning;
                }

                if (width !== height) {
                    if (warningMessage) warningMessage += ' ';
                    warningMessage += ProfileCardConfig.t.imageNotSquare;
                }

                setImageWarning(warningMessage);
            };
            img.src = reader.result;
        };

        reader.readAsDataURL(file);
    }

    function clearProfileFileInput(inputId, previewId, filenameId) {
        var input = document.getElementById(inputId);
        if (input) input.value = '';
        var preview = document.getElementById(previewId);
        var clearBtn = document.getElementById(previewId + '_clear');
        var filenameSpan = document.getElementById(filenameId);
        if (preview) {
            preview.src = '';
            preview.style.display = 'none';
        }
        if (clearBtn) clearBtn.style.display = 'none';
        if (filenameSpan) filenameSpan.textContent = '';
        setImageWarning('');
    }

    function deleteProfileImage(url, token, element) {
        if (!confirm(ProfileCardConfig.t.areYouSure)) {
            return;
        }

        fetch(url, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': token,
                'Accept': 'application/json'
            }
        }).then(function(response) {
            if (response.ok) {
                if (element) {
                    var showTarget = element.dataset.showOnDelete;
                    element.remove();
                    if (showTarget) {
                        var target = document.getElementById(showTarget);
                        if (target) target.style.display = '';
                    }
                } else {
                    location.reload();
                }
            } else {
                showImageError();
            }
        }).catch(showImageError);
    }

    function showImageError() {
        var error = document.getElementById('profile_image_error');
        if (error) {
            error.textContent = ProfileCardConfig.t.failedToDeleteImage;
            error.hidden = false;
        }
    }

    // Delegated click handler
    document.addEventListener('click', function(e) {
        // Trigger file input buttons
        var triggerBtn = e.target.closest('[data-trigger-file-input]');
        if (triggerBtn) {
            var fileInput = document.getElementById(triggerBtn.dataset.triggerFileInput);
            if (fileInput) {
                fileInput.value = null;
                fileInput.click();
            }
            return;
        }

        // Clear file input buttons
        var clearBtn = e.target.closest('[data-clear-file-input]');
        if (clearBtn) {
            clearProfileFileInput(clearBtn.dataset.clearFileInput, clearBtn.dataset.clearPreview, clearBtn.dataset.clearFilename);
            return;
        }

        // Delete image buttons
        var deleteBtn = e.target.closest('[data-delete-image-url]');
        if (deleteBtn) {
            deleteProfileImage(deleteBtn.dataset.deleteImageUrl, deleteBtn.dataset.deleteImageToken, deleteBtn.parentElement);
            return;
        }
    });

    // Phone verification
    var sendCodeBtn = document.getElementById('phone-send-code-btn');
    var verifyCodeBtn = document.getElementById('phone-verify-code-btn');

    if (sendCodeBtn) {
        var sendCodeLabel = ProfileCardConfig.t.clickToVerifyPhone;
        var showPhoneMessage = function(text, good) {
            var msgEl = document.getElementById('phone-verify-message');
            msgEl.textContent = text;
            msgEl.className = good ? 'mt-2 event-status is-on' : 'mt-2 text-sm text-red-600 dark:text-red-400';
            msgEl.style.display = '';
        };

        sendCodeBtn.addEventListener('click', function() {
            // The code goes to the number that is SAVED. With a different one typed in the field
            // the server refused, and its answer read "code invalid" before any code was sent.
            var savedPhone = ProfileCardConfig.savedPhone;
            var typedPhone = document.getElementById('phone_hidden') ? document.getElementById('phone_hidden').value : savedPhone;
            if (typedPhone && typedPhone !== savedPhone) {
                showPhoneMessage(ProfileCardConfig.t.savePhoneFirst, false);
                return;
            }

            sendCodeBtn.disabled = true;
            sendCodeBtn.textContent = '...';

            fetch(ProfileCardConfig.sendCodeUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': ProfileCardConfig.csrf,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ phone: document.getElementById('phone_hidden').value })
            }).then(function(r) { return r.json(); }).then(function(data) {
                if (data.success) {
                    document.getElementById('phone-code-input').style.display = '';
                    sendCodeBtn.style.display = 'none';
                    showPhoneMessage(data.message, true);
                    var codeField = document.getElementById('phone-verification-code');
                    if (codeField) {
                        codeField.focus();
                    }
                } else {
                    showPhoneMessage(data.message, false);
                    sendCodeBtn.disabled = false;
                    sendCodeBtn.textContent = sendCodeLabel;
                }
            }).catch(function() {
                // A request that never got an answer said nothing at all.
                showPhoneMessage(ProfileCardConfig.t.anErrorOccurred, false);
                sendCodeBtn.disabled = false;
                sendCodeBtn.textContent = sendCodeLabel;
            });
        });
    }

    if (verifyCodeBtn) {
        verifyCodeBtn.addEventListener('click', function() {
            var code = document.getElementById('phone-verification-code').value;
            verifyCodeBtn.disabled = true;

            fetch(ProfileCardConfig.verifyCodeUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': ProfileCardConfig.csrf,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ code: code })
            }).then(function(r) { return r.json(); }).then(function(data) {
                var msgEl = document.getElementById('phone-verify-message');
                if (data.success) {
                    msgEl.textContent = data.message;
                    msgEl.className = 'mt-2 event-status is-on';
                    msgEl.style.display = '';
                    document.getElementById('phone-code-input').style.display = 'none';
                    document.getElementById('phone-verify-ui').style.display = 'none';
                    var section = document.getElementById('phone-verify-section');
                    if (section) {
                        var p = document.createElement('p');
                        p.className = 'event-status is-on';
                        p.textContent = data.message;
                        section.innerHTML = '';
                        section.appendChild(p);
                    }
                } else {
                    msgEl.textContent = data.message;
                    msgEl.className = 'mt-2 text-sm text-red-600 dark:text-red-400';
                    msgEl.style.display = '';
                    verifyCodeBtn.disabled = false;
                }
            }).catch(function() {
                verifyCodeBtn.disabled = false;
            });
        });
    }

    // File input change handler (delegated)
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
    });

    // The rows under the fields. Localization says what the form holds as it is edited; Appearance
    // reads the picker, whose choice lives in this browser and is not part of the form.
    FormKit.summary('profile:localization', function() {
        return FormKit.join([
            FormKit.chosen('#language_code'),
            FormKit.value('#timezone').split('/').pop().replace(/_/g, ' '),
            FormKit.on('use_24_hour_time') ? ProfileCardConfig.t.hour24 : ProfileCardConfig.t.hour12
        ]);
    });
    FormKit.summary('profile:appearance', function() {
        var pane = document.getElementById('profile-tab-appearance');
        var labels = [];
        pane.querySelectorAll('.js-theme-mode-btn[aria-checked="true"] .tp-label, .js-theme-variant-btn[aria-checked="true"] .tp-label').forEach(function(label) {
            labels.push(label.textContent.trim());
        });
        return FormKit.join(labels);
    });
    FormKit.refresh();
    document.getElementById('profile-tab-appearance').addEventListener('click', function() {
        setTimeout(FormKit.refresh, 0);
    });
});
