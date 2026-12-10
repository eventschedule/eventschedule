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

// The shared helpers the page printed in its head slot, ahead of the form: the font list, the
// pictures' previews and checks, the backgrounds, the address check and the style preview's
// updatePreview(), and the DOMContentLoaded handler that seeds the style fields.
        var allFonts = RoleEditConfig.allFonts;

        var languageSubsetMap = {
            'he': 'hebrew',
            'ar': 'arabic',
            'ru': 'cyrillic'
        };

        function filterFontsByLanguage(langCode) {
            var requiredSubset = languageSubsetMap[langCode];
            if (!requiredSubset) {
                return allFonts;
            }
            return allFonts.filter(function(font) {
                return font.subsets && font.subsets.indexOf(requiredSubset) !== -1;
            });
        }

        function updateFontOptions() {
            var langCode = esVal(document.getElementById('language_code'));
            var filteredFonts = filterFontsByLanguage(langCode);
            var select = document.getElementById('font_family');
            var currentValue = select.value;

            select.innerHTML = '';
            filteredFonts.forEach(function(font) {
                var option = document.createElement('option');
                option.value = font.value;
                option.textContent = font.label;
                if (font.value === currentValue) {
                    option.selected = true;
                }
                select.appendChild(option);
            });

            // If current font is not compatible, select the first available font. Said as a
            // change once the page has finished setting itself up (the Style tab's pickers and the
            // save bar both hear it); while it is setting up, it is not one.
            if (select.value !== currentValue) {
                select.selectedIndex = 0;
                if (window.FormKit && window.FormKit.isArmed()) {
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
        }

        
        
        document.addEventListener('DOMContentLoaded', () => {
            esSetVal(document.getElementById('background'), RoleEditConfig.scriptBackground);
            esSetVal(document.getElementById('background_colors'), RoleEditConfig.scriptBackgroundColors);

            // If stored background_colors doesn't match any preset option, select "Custom"
            var bgColors = document.getElementById('background_colors');
            var storedBgColors = RoleEditConfig.scriptBackgroundColors;
            if (storedBgColors && esVal(bgColors) !== storedBgColors) {
                esSetVal(bgColors, '');
                // Pre-populate custom color inputs from stored values
                var storedColors = storedBgColors.split(', ');
                if (storedColors.length >= 1) esSetVal(document.getElementById('custom_color1'), storedColors[0]);
                if (storedColors.length >= 2) esSetVal(document.getElementById('custom_color2'), storedColors[1]);
            }

            esSetVal(document.getElementById('font_family'), RoleEditConfig.scriptFontFamily);
            esSetVal(document.getElementById('language_code'), RoleEditConfig.scriptLanguageCode);
            esSetVal(document.getElementById('timezone'), RoleEditConfig.scriptTimezone);

            updateFontOptions();

            onChangeBackground();
            onChangeAuroraPalette();
            onChangeCountry();
            toggleCustomImageInput();
            toggleCustomHeaderInput();
            toggleHeaderImageForStyle();
            // Last: the fields are seeded now, so whoever draws from them reads what the page shows.
            updatePreview();
            
            // Handle accept_requests checkbox
            const acceptRequestsCheckbox = document.querySelector('input[name="accept_requests"][type="checkbox"]');
            const requireAccountSection = document.getElementById('require_account_section');
            const requireApprovalSection = document.getElementById('require_approval_section');
            const requestTermsSection = document.getElementById('request_terms_section');

            if (acceptRequestsCheckbox && requireAccountSection) {
                requireAccountSection.style.display = acceptRequestsCheckbox.checked ? 'block' : 'none';
                acceptRequestsCheckbox.addEventListener('change', function() {
                    requireAccountSection.style.display = this.checked ? 'block' : 'none';
                });
            }

            if (acceptRequestsCheckbox && requireApprovalSection) {
                requireApprovalSection.style.display = acceptRequestsCheckbox.checked ? 'block' : 'none';
                acceptRequestsCheckbox.addEventListener('change', function() {
                    requireApprovalSection.style.display = this.checked ? 'block' : 'none';
                });
            }

            if (acceptRequestsCheckbox && requestTermsSection) {
                requestTermsSection.style.display = acceptRequestsCheckbox.checked ? 'block' : 'none';
                acceptRequestsCheckbox.addEventListener('change', function() {
                    requestTermsSection.style.display = this.checked ? 'block' : 'none';
                });
            }

            const eventRequestFormSection = document.getElementById('event_request_form_section');
            const requireAccountCheckbox = document.querySelector('input[name="require_account"][type="checkbox"]');
            if (acceptRequestsCheckbox && eventRequestFormSection) {
                function toggleEventRequestForm() {
                    const show = acceptRequestsCheckbox.checked && !(requireAccountCheckbox && requireAccountCheckbox.checked);
                    eventRequestFormSection.style.display = show ? 'block' : 'none';
                }
                toggleEventRequestForm();
                acceptRequestsCheckbox.addEventListener('change', toggleEventRequestForm);
                if (requireAccountCheckbox) {
                    requireAccountCheckbox.addEventListener('change', toggleEventRequestForm);
                }
            }

            // The nested "required" row only makes sense while the phone field is asked for at all.
            // Its own listener, not toggleBookingFormSection() below: that one governs the whole
            // section and is bound to accept_requests / require_account / the form radios.
            const bookingAskPhone = document.getElementById('booking_ask_phone');
            const bookingRequirePhoneRow = document.getElementById('booking-require-phone-row');
            if (bookingAskPhone && bookingRequirePhoneRow) {
                bookingAskPhone.addEventListener('change', function () {
                    bookingRequirePhoneRow.classList.toggle('hidden', !bookingAskPhone.checked);
                });
            }

            // The booking form options only matter while guests get the booking form: always on a
            // talent, otherwise with Require Account off and Booking Form picked (RoleController::request()).
            // Hidden, the section still posts its values, so they are saved back unchanged.
            const bookingFormSection = document.getElementById('booking_form_section');
            if (acceptRequestsCheckbox && bookingFormSection) {
                // With Require Account off the booking form is in use on either choice: picked, or
                // behind "Fill in the details yourself" under the AI box (BookingForm::bookingFormOpens()).
                function toggleBookingFormSection() {
                    const usesBookingForm = bookingFormSection.dataset.alwaysBooking === '1'
                        || !(requireAccountCheckbox && requireAccountCheckbox.checked);
                    bookingFormSection.style.display = acceptRequestsCheckbox.checked && usesBookingForm ? 'block' : 'none';
                }
                toggleBookingFormSection();
                acceptRequestsCheckbox.addEventListener('change', toggleBookingFormSection);
                if (requireAccountCheckbox) {
                    requireAccountCheckbox.addEventListener('change', toggleBookingFormSection);
                }
                document.querySelectorAll('input[name="event_request_form"]').forEach(function (radio) {
                    radio.addEventListener('change', toggleBookingFormSection);
                });
            }

            const requireApprovalCheckbox = document.querySelector('input[name="require_approval"][type="checkbox"]');
            const approvedSubdomainsSection = document.getElementById('approved_subdomains_section');

            if (acceptRequestsCheckbox && requireApprovalCheckbox && approvedSubdomainsSection) {
                function toggleApprovedSubdomains() {
                    approvedSubdomainsSection.style.display = (acceptRequestsCheckbox.checked && requireApprovalCheckbox.checked) ? 'block' : 'none';
                }
                toggleApprovedSubdomains();
                acceptRequestsCheckbox.addEventListener('change', toggleApprovedSubdomains);
                requireApprovalCheckbox.addEventListener('change', toggleApprovedSubdomains);
            }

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

        });

        function clearRoleFileInput(inputId, previewId, filenameId) {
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

        function clearHeaderFileInput() {
            const input = document.getElementById('header_image_url');
            input.value = '';
            document.getElementById('header_image_url_filename').textContent = '';
            document.getElementById('header_image_url_preview_clear').style.display = 'none';
            // The picture itself goes too: left as it was, the preview went on showing it.
            document.getElementById('header_image_url_preview').setAttribute('src', '#');
            forgetAiPicture('header_image_url');
            updatePreview();
        }

        function previewImage(input, previewId) {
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
                        warningMessage += RoleEditConfig.t.image_size_warning_u;
                    }

                    if (width !== height && previewId == 'profile_image_preview') {
                        if (warningMessage) warningMessage += " ";
                        warningMessage += RoleEditConfig.t.image_not_square_u;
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

        function onChangeCountry() {
            var ci = window.getCountryInput('country_code');
            if (ci) {
                var selected = ci.getSelectedCountryData();
                esSetVal(document.getElementById('country_code'), selected.iso2);
            }
        }

        // The Background row shows the pane of the type chosen.
        function onChangeBackground() {
            var checked = document.querySelector('input[name="background"]:checked');
            var background = checked ? checked.value : '';

            ['aurora', 'image', 'gradient', 'solid'].forEach(function (type) {
                var pane = document.getElementById('style_background_' + type);
                if (pane) {
                    pane.style.display = type === background ? '' : 'none';
                }
            });
        }

        // Aurora's own three colours are asked for only on Custom.
        function onChangeAuroraPalette() {
            var select = document.getElementById('aurora_palette');
            var custom = document.getElementById('aurora_custom_colors');
            if (select && custom) {
                custom.hidden = select.value !== 'custom';
            }
        }

        // "Try Aurora", beside the built-in pictures and under a picture too small for a wide
        // window: chooses the type, as pressing its pill would. Nothing is saved until Save.
        function tryAurora() {
            var pill = document.getElementById('background_type_aurora');
            if (pill && ! pill.checked) {
                pill.checked = true;
                pill.dispatchEvent(new Event('input', { bubbles: true }));
                pill.dispatchEvent(new Event('change', { bubbles: true }));
            }
            onChangeBackground();
            if (pill) {
                pill.focus();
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
                lines.push(RoleEditConfig.t.background_too_narrow_u.replace(':width', width));
            }
            if (width && height && height > width) {
                lines.push(RoleEditConfig.t.background_portrait_u);
            }
            note.querySelector('[data-resolution-text]').textContent = lines.join(' ');
            note.hidden = lines.length === 0;
        }

        // The Header Image choices that name no picture (Role::HEADER_IMAGE_KEYWORDS): anything
        // else that is not blank is a built-in header, with a thumbnail of its own.
        // A declaration with the list inside it, so it can be called from anywhere in this
        // script, whatever has run by then.
        function isBuiltInHeader(value) {
            return !! value && RoleEditConfig.headerImageKeywords.indexOf(value) === -1;
        }

        // The Style tab's preview and pickers are drawn by its islands (resources/js/style-studio.js),
        // which read the fields when they hear this. The name is the one a dozen places in this
        // page already call whenever a field of the tab has changed; the HTML it used to build by
        // joining strings, the schedule's name and the picture addresses among them, is gone.
        function updatePreview() {
            document.dispatchEvent(new CustomEvent('style:sync'));
        }

        // The two colours of a gradient of the owner's own are asked only while "Custom" is the
        // gradient chosen.
        function toggleCustomColors() {
            var colors = document.getElementById('background_colors');
            var custom = document.getElementById('custom_colors');
            if (colors && custom) {
                custom.style.display = colors.value === '' ? '' : 'none';
            }
        }

        // The logo's tile and the words beside it: a picture just chosen stands in front of the
        // stored one, Change is what the chooser says once there is a picture, and the tile shows
        // its own mark only while there is none.
        function syncLogo() {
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

        document.addEventListener('style:sync', function () {
            toggleCustomColors();
            syncLogo();
        });

        
        function onValidateClick() {
            var answer = document.getElementById('address_response');
            if (answer) {
                answer.textContent = RoleEditConfig.t.searching_u + '...';
            }
            esShow(answer);
            esHide(document.getElementById('accept_button'));
            var ci = window.getCountryInput('country_code');
            var country = ci ? ci.getSelectedCountryData() : null;
            esPost(RoleEditConfig.validateAddressUrl, {
                _token: RoleEditConfig.csrfToken,
                address1: esVal(document.getElementById('address1')),
                city: esVal(document.getElementById('city')),
                state: esVal(document.getElementById('state')),
                postal_code: esVal(document.getElementById('postal_code')),
                country_code: country ? country.iso2 : '',
            }, function(response) {
                var answer = document.getElementById('address_response');
                if (response) {
                    var address = response['data']['formatted_address'];
                    if (answer && address !== undefined) {
                        answer.textContent = address;
                    }
                    esShow(document.getElementById('accept_button'));
                    if (answer) {
                        answer.esValidatedAddress = response['data'];
                    }
                } else if (answer) {
                    answer.textContent = RoleEditConfig.t.address_not_found_u;
                }
            }, function(xhr, status, error) {
                var answer = document.getElementById('address_response');
                if (answer) {
                    answer.textContent = RoleEditConfig.t.an_error_occurred_u;
                }
            });
        }

        function viewMap() {
            var address = [
                esVal(document.getElementById('address1')),
                esVal(document.getElementById('city')),
                esVal(document.getElementById('state')),
                esVal(document.getElementById('postal_code')),
                (window.getCountryInput('country_code') ? window.getCountryInput('country_code').getSelectedCountryData().name : '')
            ].filter(Boolean).join(', ');

            if (address) {
                var url = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(address);
                window.open(url, '_blank');
            } else {
                // Said under the address, where the answer goes, and not in a dialog.
                var note = document.getElementById('address_note');
                if (note) {
                    note.textContent = RoleEditConfig.t.please_enter_address_u;
                }
                var street = document.getElementById('address1');
                if (street) {
                    street.focus();
                }
            }
        }

        function acceptAddress(event) {
            event.preventDefault();
            var answer = document.getElementById('address_response');
            var validatedAddress = answer ? answer.esValidatedAddress : undefined;
            if (validatedAddress) {
                esSetVal(document.getElementById('address1'), validatedAddress['address1']);
                esSetVal(document.getElementById('city'), validatedAddress['city']);
                esSetVal(document.getElementById('state'), validatedAddress['state']);
                esSetVal(document.getElementById('postal_code'), validatedAddress['postal_code']);

                // Hide the address response and accept button after accepting
                esHide(answer);
                esHide(document.getElementById('accept_button'));
            }
        }

        // A picture of the owner's own is chosen, changed and removed from the wall above these
        // (StylePictureWall.vue). The blocks themselves are what an owner sees only if the islands
        // never start, so they are still shown and hidden by the field's value.
        function toggleCustomImageInput() {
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

        function toggleCustomHeaderInput() {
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

        // The header image belongs to the Banner style only. With another style chosen its
        // pictures give way to one line that says so; the chosen value is kept and still posted.
        function toggleHeaderImageForStyle() {
            const styleRadio = document.querySelector('input[name="header_style"]:checked');
            const style = styleRadio ? (styleRadio.value || 'banner') : 'banner';
            const group = document.getElementById('style_header_image');
            const note = document.getElementById('style_header_image_note');
            if (group) {
                group.style.display = (style === 'banner') ? '' : 'none';
            }
            if (note) {
                note.hidden = style === 'banner';
            }
        }


// Called by name from the page by the browser tests (SharedScriptsJourneyTest): kept on window (L4).
window.onValidateClick = onValidateClick;
window.viewMap = viewMap;

// The scripts that stood in the form's body, in the page's order.

// The translation switch (Details): turning it off asks first, and the target never offers the
// language the schedule is written in.
                        document.addEventListener('DOMContentLoaded', function () {
                            var toggle = document.getElementById('translation_enabled');
                            var wrapper = document.getElementById('translation-language-wrapper');
                            var authored = document.getElementById('language_code');
                            var target = document.getElementById('translation_language_code');
                            if (!toggle || !wrapper || !target) return;

                            // A choice that is no longer offered (the language it is written in)
                            // goes back to the suggestion, else to "Choose a language": never to
                            // the first language in the list.
                            function ensureValidTarget() {
                                var sel = target.options[target.selectedIndex];
                                if (!sel || sel.disabled) {
                                    var suggested = target.dataset.suggested
                                        ? Array.from(target.options).find(function (o) { return o.value === target.dataset.suggested && !o.disabled; })
                                        : null;
                                    target.value = suggested ? suggested.value : '';
                                    target.dispatchEvent(new Event('change', { bubbles: true }));
                                }
                            }

                            // Turning translation off sets the target back to the authored language,
                            // which discards every stored translation for this schedule (including
                            // hand-written custom field / label overrides). Confirm before losing them.
                            var disableWarning = RoleEditConfig.t.translation_disable_warning_u;
                            var wasEnabled = toggle.checked;

                            toggle.addEventListener('change', function () {
                                if (wasEnabled && !this.checked && !window.confirm(disableWarning)) {
                                    this.checked = true;

                                    return;
                                }
                                wrapper.classList.toggle('hidden', !this.checked);
                                if (this.checked) ensureValidTarget();
                            });

                            // The target picker must never offer the authored language (can't translate X->X).
                            if (authored) {
                                authored.addEventListener('change', function () {
                                    var val = this.value;
                                    Array.from(target.options).forEach(function (o) {
                                        var isAuthored = (o.value === val);
                                        o.hidden = isAuthored;
                                        o.disabled = isAuthored;
                                    });
                                    ensureValidTarget();
                                });
                            }
                        });

// The glossary row (Details): add and remove terms, and what Save will translate again.
                        document.addEventListener('DOMContentLoaded', function () {
                            var row = document.querySelector('button[data-row-group="details"][data-tab="glossary"]');
                            var pane = document.getElementById('details-tab-glossary');
                            var list = document.getElementById('glossary-items');
                            var add = document.getElementById('add-glossary-term');
                            var template = document.getElementById('glossary-row-template');
                            var toggle = document.getElementById('translation_enabled');
                            if (! row || ! pane || ! list || ! add || ! template) return;

                            // The second box names the language "Translate into" shows, before Save too.
                            var picker = document.getElementById('translation_language_code');
                            function languageChanged() {
                                var option = picker && picker.options[picker.selectedIndex];
                                var name = option && option.value ? option.textContent.trim() : '';
                                if (! name) {
                                    return;
                                }
                                var head = document.querySelector('[data-glossary-language]');
                                if (head) {
                                    head.textContent = name;
                                }
                                var label = (list.dataset.label || '').replace('__LANGUAGE__', name);
                                document.querySelectorAll('#glossary-items [name$="[translation]"], #glossary-row-template').forEach(function (node) {
                                    (node.content ? node.content.querySelectorAll('[data-glossary-field="translation"]') : [node]).forEach(function (input) {
                                        input.setAttribute('aria-label', label);
                                    });
                                });
                            }
                            if (picker) {
                                picker.addEventListener('change', languageChanged);
                            }

                            // The hint under the translation switch opens this row.
                            var hint = document.querySelector('[data-open-glossary]');
                            if (hint) {
                                hint.addEventListener('click', function (event) {
                                    event.preventDefault();
                                    if (window.FormKit && window.FormKit.openFromHash) {
                                        window.FormKit.openFromHash('#details-tab-glossary');
                                    }
                                    row.scrollIntoView({ block: 'start', behavior: 'smooth' });
                                });
                            }

                            // Only while the schedule offers a second language. Heard after the
                            // switch's own listener above, which may put it back on.
                            if (toggle) {
                                toggle.addEventListener('change', function () {
                                    row.hidden = ! toggle.checked;
                                    if (! toggle.checked) {
                                        pane.hidden = true;
                                        row.setAttribute('aria-expanded', 'false');
                                    }
                                });
                            }

                            function rows() {
                                return Array.prototype.slice.call(list.querySelectorAll('[data-list-row]'));
                            }
                            function state() {
                                return JSON.stringify(rows().map(function (item) {
                                    return Array.prototype.slice.call(item.querySelectorAll('input')).map(function (input) { return input.value.trim(); });
                                }).filter(function (pair) { return pair[0] !== ''; }));
                            }
                            function syncAdd() {
                                add.hidden = rows().length >= Number(add.dataset.max || 100);
                            }

                            // Save says what it will do: what uses a changed term is translated again.
                            var saved = state();
                            var says = RoleEditConfig.t.glossary_says_retranslate_u;
                            function tell() {
                                document.dispatchEvent(new CustomEvent('formkit:says', { detail: { key: 'glossary', text: state() === saved ? '' : says } }));
                            }

                            var next = Number(list.dataset.glossaryNext || 0);
                            add.addEventListener('click', function () {
                                var item = template.content.firstElementChild.cloneNode(true);
                                item.querySelectorAll('[data-glossary-field]').forEach(function (input) {
                                    input.name = 'glossary[' + next + '][' + input.dataset.glossaryField + ']';
                                });
                                next++;
                                list.appendChild(item);
                                item.querySelector('input').focus();
                                syncAdd();
                            });
                            list.addEventListener('click', function (event) {
                                var remove = event.target.closest('[data-action="remove-glossary-term"]');
                                if (remove) {
                                    remove.closest('[data-list-row]').remove();
                                    syncAdd();
                                    tell();
                                }
                            });
                            list.addEventListener('input', tell);
                            syncAdd();
                        });

// Merge venue: the preview asked before the merge (the page prints it for an unclaimed venue with
// candidates).
if (RoleEditConfig.mergeVenueOn) {
                (function() {
                    var form = document.getElementById('merge-venue-form');
                    var button = document.getElementById('merge-venue-button');
                    var select = document.getElementById('merge_target_subdomain');
                    if (!form || !button || !select) return;

                    button.addEventListener('click', function() {
                        var targetSubdomain = select.value;
                        if (!targetSubdomain) {
                            alert(RoleEditConfig.t.please_select);
                            return;
                        }

                        var previewUrl = RoleEditConfig.mergePreviewUrl + encodeURIComponent(targetSubdomain);
                        fetch(previewUrl, {
                            headers: { 'Accept': 'application/json' },
                        })
                        .then(function(res) { return res.json().then(function(body) { return { ok: res.ok, body: body }; }); })
                        .then(function(result) {
                            if (!result.ok) {
                                alert(result.body.error || RoleEditConfig.t.an_error_occurred);
                                return;
                            }
                            var msg = RoleEditConfig.t.confirm_merge_venue
                                .replace(':count', result.body.event_count)
                                .replace(':source', result.body.source_name)
                                .replace(':target', result.body.target_name);
                            if (result.body.overlap_count > 0) {
                                msg += '\n\n' + RoleEditConfig.t.merge_overlap_warning
                                    .replace(':count', result.body.overlap_count);
                            }
                            if (confirm(msg)) {
                                form.submit();
                            }
                        })
                        .catch(function() {
                            alert(RoleEditConfig.t.an_error_occurred);
                        });
                    });
                })();
}

// Gift cards (Tickets): the amounts list and the purchase link's Copy (printed on a saved schedule).
if (RoleEditConfig.roleExists) {
                    document.addEventListener('DOMContentLoaded', function () {
                        var addButton = document.getElementById('add-gift-card-amount');
                        var container = document.getElementById('gift-card-amounts-items');
                        if (addButton && container) {
                            addButton.addEventListener('click', function () {
                                var row = document.createElement('div');
                                row.className = 'flex items-center gap-2';
                                row.setAttribute('data-gift-card-amount-row', '');
                                row.innerHTML = '<input type="number" name="gift_card_amounts[]" min="0.01" step="0.01" class="block w-40 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">'
                                    + '<button type="button" data-remove-gift-card-amount class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 text-lg leading-none">&times;</button>';
                                container.appendChild(row);
                                row.querySelector('input').focus();
                            });
                            container.addEventListener('click', function (e) {
                                var removeButton = e.target.closest('[data-remove-gift-card-amount]');
                                if (removeButton) {
                                    removeButton.closest('[data-gift-card-amount-row]').remove();
                                }
                            });
                        }

                        var copyButton = document.getElementById('copy-gift-card-url');
                        var urlInput = document.getElementById('gift-card-purchase-url');
                        if (copyButton && urlInput) {
                            copyButton.addEventListener('click', function () {
                                var done = function () {
                                    var original = copyButton.textContent;
                                    copyButton.textContent = RoleEditConfig.t.copied;
                                    setTimeout(function () { copyButton.textContent = original; }, 2000);
                                };
                                if (navigator.clipboard && navigator.clipboard.writeText) {
                                    navigator.clipboard.writeText(urlInput.value).then(done).catch(function () {});
                                } else {
                                    urlInput.select();
                                    try { document.execCommand('copy'); done(); } catch (err) {}
                                }
                            });
                        }
                    });
}

// Push notifications on this device (printed where OneSignal is set up).
if (RoleEditConfig.pushOn) {
                        (function () {
                            var statusEl = document.getElementById('push-status');
                            var enableBtn = document.getElementById('push-enable-btn');
                            var testBtn = document.getElementById('push-test-btn');
                            var resultEl = document.getElementById('push-result');
                            if (!statusEl || !enableBtn || !window.esPush) return;

                            var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                            var T = {
                                enabled: RoleEditConfig.t.push_enabled_device_u,
                                notEnabled: RoleEditConfig.t.push_not_enabled_u,
                                blocked: RoleEditConfig.t.push_blocked_u,
                                enable: RoleEditConfig.t.push_enable_device_u,
                                testSent: RoleEditConfig.t.push_test_sent_u,
                                testFailed: RoleEditConfig.t.push_test_failed_u,
                            };

                            function render(status) {
                                statusEl.classList.remove('text-green-600', 'dark:text-green-400', 'text-amber-600', 'dark:text-amber-400', 'text-gray-500', 'dark:text-gray-400');
                                if (status === 'enabled') {
                                    statusEl.textContent = T.enabled;
                                    statusEl.classList.add('text-green-600', 'dark:text-green-400');
                                    enableBtn.classList.add('hidden');
                                    testBtn.classList.remove('hidden');
                                } else if (status === 'blocked') {
                                    statusEl.textContent = T.blocked;
                                    statusEl.classList.add('text-amber-600', 'dark:text-amber-400');
                                    enableBtn.classList.add('hidden');
                                    testBtn.classList.add('hidden');
                                } else {
                                    statusEl.textContent = T.notEnabled;
                                    statusEl.classList.add('text-gray-500', 'dark:text-gray-400');
                                    enableBtn.classList.remove('hidden');
                                    testBtn.classList.add('hidden');
                                }
                            }

                            function post(url) {
                                return fetch(url, {
                                    method: 'POST',
                                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                                });
                            }

                            window.esPush.status().then(render);

                            enableBtn.addEventListener('click', function () {
                                enableBtn.disabled = true;
                                window.esPush.enable().then(function (status) {
                                    enableBtn.disabled = false;
                                    if (status === 'enabled') {
                                        post(RoleEditConfig.pushSubscribeUrl);
                                    }
                                    render(status);
                                });
                            });

                            testBtn.addEventListener('click', function () {
                                testBtn.disabled = true;
                                resultEl.classList.add('hidden');
                                post(RoleEditConfig.pushTestUrl).then(function (r) {
                                    testBtn.disabled = false;
                                    resultEl.classList.remove('hidden');
                                    if (r.ok) {
                                        resultEl.className = 'mt-2 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg text-sm text-green-800 dark:text-green-200';
                                        resultEl.textContent = T.testSent;
                                    } else {
                                        resultEl.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                                        resultEl.textContent = T.testFailed;
                                    }
                                }).catch(function () {
                                    testBtn.disabled = false;
                                    resultEl.classList.remove('hidden');
                                    resultEl.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                                    resultEl.textContent = T.testFailed;
                                });
                            });
                        })();
}

// A team member's own Google calendar sync (printed to a member with a Google account connected).
if (RoleEditConfig.memberGoogleSyncOn) {
                                document.addEventListener('DOMContentLoaded', function() {
                                    var memberCalendarSelect = document.getElementById('member-calendar-select');
                                    var memberCalendarId = RoleEditConfig.userCalendarId;

                                    // Load calendars for member select
                                    fetch(RoleEditConfig.memberGoogleCalendarsUrl)
                                        .then(function(response) { return response.json(); })
                                        .then(function(data) {
                                            memberCalendarSelect.innerHTML = RoleEditConfig.noSyncOption;
                                            if (data.calendars && Array.isArray(data.calendars)) {
                                                data.calendars.forEach(function(cal) {
                                                    var option = document.createElement('option');
                                                    option.value = cal.id;
                                                    option.textContent = cal.summary + (cal.primary ? ' ' + RoleEditConfig.t.main_calendar_suffix_u : '');
                                                    if (cal.id === memberCalendarId) {
                                                        option.selected = true;
                                                    }
                                                    memberCalendarSelect.appendChild(option);
                                                });
                                            }
                                        })
                                        .catch(function() {
                                            memberCalendarSelect.innerHTML = RoleEditConfig.errorLoadingCalendarsOption;
                                        });

                                    // Save member sync
                                    document.getElementById('save-member-sync-btn').addEventListener('click', function() {
                                        var calendarId = memberCalendarSelect.value;
                                        var statusEl = document.getElementById('member-sync-status');

                                        fetch(RoleEditConfig.memberSyncUrl, {
                                            method: 'POST',
                                            headers: {
                                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                                                'Content-Type': 'application/json',
                                            },
                                            body: JSON.stringify({ google_calendar_id: calendarId }),
                                        })
                                        .then(function(response) { return response.json(); })
                                        .then(function(data) {
                                            statusEl.textContent = data.message || data.error;
                                            statusEl.classList.remove('hidden');
                                            statusEl.classList.toggle('text-green-600', !data.error);
                                            statusEl.classList.toggle('dark:text-green-400', !data.error);
                                            statusEl.classList.toggle('text-red-600', !!data.error);
                                            statusEl.classList.toggle('dark:text-red-400', !!data.error);
                                            setTimeout(function() { statusEl.classList.add('hidden'); }, 3000);
                                        })
                                        .catch(function() {
                                            statusEl.textContent = RoleEditConfig.t.sync_error;
                                            statusEl.classList.remove('hidden');
                                            statusEl.classList.add('text-red-600', 'dark:text-red-400');
                                            setTimeout(function() { statusEl.classList.add('hidden'); }, 3000);
                                        });
                                    });
                                });
}

// Addresses that named a tab or row of this form before its tabs were rearranged (the page
// printed this right after the save bar's script).

(function () {
    var moved = {
        'section-gallery': 'page-tab-gallery',
        'section-links': 'page-tab-videos',
        'section-gift-cards': 'tickets-tab-gift-cards',
        'settings-tab-tickets': 'tickets-tab-presets',
        'section-auto-import': 'integration-tab-auto-import',
        'engagement-tab-sponsors': 'page-tab-sponsors',
        'engagement-tab-map': 'page-tab-map',
        'engagement-tab-accommodation': 'page-tab-accommodation',
    };
    function rewrite() {
        var id = (window.location.hash || '').replace(/^#/, '');
        if (! Object.prototype.hasOwnProperty.call(moved, id) || ! window.history.replaceState) {
            return false;
        }
        window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search + '#' + moved[id]);

        return true;
    }
    rewrite();
    // Added before the form's own hashchange listener, so that one reads the new address.
    window.addEventListener('hashchange', function () {
        if (rewrite()) {
            window.dispatchEvent(new PopStateEvent('popstate'));
        }
    });
})();

// The Gallery section's editor, an island of its own inside the form (the page prints it on a
// saved schedule whose plan does not lock the gallery).
if (RoleEditConfig.galleryOn) {
(function () {
    var mountEl = document.getElementById('gallery-editor-app');
    var form = document.getElementById('edit-form');

    if (! mountEl || ! form || ! window.EsGallery) {
        return;
    }

    var store = window.EsGallery.createStore({
        uploadUrl: RoleEditConfig.uploadUrl,
        fanPhotosUrl: null,
        target: 'schedule',
        eventHash: null,
        draftToken: RoleEditConfig.draftToken,
        csrf: RoleEditConfig.csrf,
        max: RoleEditConfig.max,
        maxBytes: RoleEditConfig.maxBytes,
        initialImages: RoleEditConfig.initialImages,
        knownIds: RoleEditConfig.knownIds,
        onChange: function () {
            if (window._markFormDirty) { window._markFormDirty(); }
            window.FormKit.markDirty('section-page');
            // The editor fires no input event, so its row's line is drawn again here: on the next
            // tick, because this runs inside the store's own change and the tiles are redrawn after.
            if (window.FormKit.refresh) { Vue.nextTick(function () { window.FormKit.refresh(); }); }
        },
    });

    Vue.createApp({
        data: function () {
            return { galleryStore: store, galleryUnsavedLabel: RoleEditConfig.t.gallery_unsaved_schedule };
        },
    }).component('gallery-editor', window.EsGallery.component).mount(mountEl);
    // From here the tiles on the page are the count, none included (the row's line reads it).
    mountEl.dataset.mounted = '1';

    // Photos still uploading would be missing from what this save commits, so the save waits for
    // them. In the capture phase, so it runs before the form's other submit listeners - the one
    // that clears the leave-page warning and the one that turns every button into "Saving...".
    var waiting = false;
    var finishing = RoleEditConfig.t.gallery_finishing;
    form.addEventListener('submit', function (e) {
        if (store.pendingCount() === 0) {
            return;
        }

        e.preventDefault();
        e.stopImmediatePropagation();

        if (waiting) {
            return;
        }

        waiting = true;
        // The save bar's button is Vue's: it is told, never rewritten.
        document.dispatchEvent(new CustomEvent('formkit:saving', { detail: { saving: true, waiting: finishing.replace(':count', store.pendingCount()) } }));

        store.whenIdle().then(function () {
            waiting = false;
            document.dispatchEvent(new CustomEvent('formkit:saving', { detail: { saving: false } }));

            // Some photos did not make it: saving now would leave them out without a word.
            if (store.failedCount() > 0) {
                store.reportFailedBeforeSave();
                var row = document.querySelector('button[aria-controls="page-tab-gallery"]');
                window.FormKit.showSection('section-page');
                window.FormKit.openRow('page', 'gallery');
                if (row) { row.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
                return;
            }

            form.requestSubmit();
        });
    }, true);
})();
}

// The form's main script. It ran where it stood, after the form and the gallery editor; here it
// runs after every inline script and before app.js.
var isNewSchedule = RoleEditConfig.isNewSchedule;

// Scroll guard: force page to stay at top during all initialization.
var _scrollGuard = function() { window.scrollTo(0, 0); };
window.addEventListener('scroll', _scrollGuard);

// Toggle feedback delay dropdown and test button visibility
var feedbackToggle = document.querySelector('input[name="feedback_enabled"][type="checkbox"]');
var feedbackDelayWrapper = document.getElementById('feedback-delay-wrapper');
var feedbackTestWrapper = document.getElementById('feedback-test-wrapper');
var feedbackPublicWrapper = document.getElementById('feedback-public-wrapper');
var feedbackDisabled = RoleEditConfig.feedbackDisabled;
if (feedbackToggle && feedbackDelayWrapper) {
    feedbackToggle.addEventListener('change', function() {
        feedbackDelayWrapper.style.display = (this.checked && !feedbackDisabled) ? '' : 'none';
        if (feedbackTestWrapper) feedbackTestWrapper.style.display = (this.checked && !feedbackDisabled) ? '' : 'none';
        if (feedbackPublicWrapper) feedbackPublicWrapper.style.display = (this.checked && !feedbackDisabled) ? '' : 'none';
    });
}

// Toggle banner message fields visibility
var bannerToggle = document.querySelector('input[name="banner_enabled"][type="checkbox"]');
var bannerMessageWrapper = document.getElementById('banner-message-wrapper');
if (bannerToggle && bannerMessageWrapper) {
    bannerToggle.addEventListener('change', function() {
        bannerMessageWrapper.style.display = this.checked ? '' : 'none';
    });
}

// Feedback delay hint
var feedbackDelaySelect = document.getElementById('feedback_delay_hours');
var feedbackDelayHint = document.getElementById('feedback-delay-hint');
if (feedbackDelaySelect && feedbackDelayHint) {
    function updateFeedbackHint() {
        var hours = parseInt(feedbackDelaySelect.value);
        var exampleEnd = new Date();
        exampleEnd.setHours(20, 0, 0, 0);
        var sendAt = new Date(exampleEnd.getTime() + hours * 3600000);
        var timeStr = sendAt.toLocaleTimeString([], {hour: 'numeric', minute: '2-digit'});
        var dayNote = sendAt.getDate() !== exampleEnd.getDate() ? (' (+' + Math.ceil(hours / 24) + 'd)') : '';
        feedbackDelayHint.textContent = RoleEditConfig.feedbackDelayHint.replace('__TIME__', timeStr + dayNote);
    }
    updateFeedbackHint();
    feedbackDelaySelect.addEventListener('change', updateFeedbackHint);
}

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

// The Style tab's rows. Branding is always on the page; Header (advanced), Background, Events
// (animation) and Custom CSS open in place.
function showStyleTab(tabName) {
    if (tabName === 'animation' || tabName === 'background' || tabName === 'advanced' || tabName === 'css') {
        window.FormKit.openRow('style', tabName);
    } else {
        window.FormKit.closeRows('style');
    }
}

// A new sub-schedule row. Its key counts up and is never reused: the list's length was used, so
// adding two, removing the first and adding a third gave the third the second one's key, and one
// of the two was lost on save.
//
// It starts past the rows the page was drawn with: after a refused save the new rows come back
// from old() under the keys they were posted with (new_0, new_1 ...), and starting from zero
// again gave the next one a key that was already on the page.
var newGroupIndex = null;
function addGroupField() {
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
            <div class="sched-sub-line ${RoleEditConfig.subscheduleLineClass}">
                <input name="groups[new_${idx}][name]" type="text" class="${field}" aria-label="${RoleEditConfig.nameHtml}" placeholder="${RoleEditConfig.nameHtml}">
                ${RoleEditConfig.subscheduleSecondName ? `                <input name="groups[new_${idx}][name_en]" type="text" class="${field}" aria-label="${RoleEditConfig.secondNameLabelHtml}" placeholder="${RoleEditConfig.secondNameLabelHtml}">
                ` : ``}                <div class="vue-color-picker" title="${RoleEditConfig.colorHtml}" data-props='${JSON.stringify({
                    name: "groups[new_" + idx + "][color]",
                    initialColor: "",
                    colors: ["#EF4444","#F97316","#EAB308","#84CC16","#22C55E","#14B8A6","#06B6D4","#0EA5E9","#3B82F6","#6366F1","#A855F7","#EC4899","#F43F5E","#6B7280"],
                    clearLabel: RoleEditConfig.t.clear,
                    label: RoleEditConfig.t.color,
                    align: "end",
                })}'></div>
            </div>
        </div>
        <button type="button" data-action="remove-list-row" class="event-icon-btn is-remove" title="${RoleEditConfig.removeHtml}" aria-label="${RoleEditConfig.removeHtml}">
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

function copyFeedUrl(inputId, button) {
    const url = document.getElementById(inputId).value;
    navigator.clipboard.writeText(url).then(() => {
        const originalHTML = button.innerHTML;
        button.innerHTML = `
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4 text-green-500">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
            </svg>
        `;
        setTimeout(() => {
            button.innerHTML = originalHTML;
        }, 2000);
    }).catch(() => {});
}

// CSP-safe delegation for the feed-url copy buttons (replaces inline onclick).
document.addEventListener('click', function (e) {
    if (! e.target.closest) return;
    var feedBtn = e.target.closest('.js-copy-feed-url');
    if (feedBtn) copyFeedUrl(feedBtn.getAttribute('data-feed'), feedBtn);
}, true);

function copyHostname(button) {
    const hostname = RoleEditConfig.appHostname;
    navigator.clipboard.writeText(hostname).then(() => {
        const originalHTML = button.innerHTML;
        button.innerHTML = `
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4 text-green-500">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
            </svg>
        `;
        setTimeout(() => {
            button.innerHTML = originalHTML;
        }, 2000);
    }).catch(() => {});
}

function copyRoleUrl(button) {
    const url = RoleEditConfig.scheduleUrl;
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

/**
 * The custom domain editor: which parts show for the mode chosen, the domain typed and the main
 * address picked. The subdomain field shows unless the domain is served directly as the main
 * address, because an owner who makes the subdomain main must be able to see and fix it.
 */
function syncDomainEditor() {
    const editor = document.getElementById('subdomain-edit');
    if (! editor) {
        return;
    }

    const checked = editor.querySelector('[data-domain-mode]:checked');
    const mode = checked ? checked.value : (document.getElementById('custom_domain_mode').value || 'subdomain');
    const domainInput = document.getElementById('custom_domain');
    const domain = domainInput ? domainInput.value.trim() : '';
    const mainChoice = editor.querySelector('[data-main-address]:checked');
    const subdomainIsMain = mode === 'direct' && mainChoice && mainChoice.value === 'subdomain';

    document.getElementById('custom_domain_mode').value = mode === 'subdomain' ? '' : mode;

    const shown = {
        custom: mode === 'redirect' || mode === 'direct',
        typed: domain !== '',
        direct: mode === 'direct',
        'subdomain-field': mode !== 'direct' || subdomainIsMain,
    };
    editor.querySelectorAll('[data-domain-part]').forEach(function (part) {
        part.hidden = ! shown[part.dataset.domainPart];
    });

    const subdomainInput = document.getElementById('new_subdomain');
    if (subdomainInput) {
        subdomainInput.required = shown['subdomain-field'];
    }

    const typed = editor.querySelector('[data-domain-typed]');
    if (typed) {
        typed.textContent = domain.replace(/^https?:\/\//, '').replace(/\/$/, '');
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const editor = document.getElementById('subdomain-edit');
    if (! editor) {
        return;
    }

    editor.addEventListener('change', function (e) {
        // Choosing the subdomain mode drops the domain, as it always has.
        if (e.target.matches('[data-domain-mode]') && e.target.value === 'subdomain') {
            const domainInput = document.getElementById('custom_domain');
            if (domainInput) {
                domainInput.value = '';
            }
        }
        syncDomainEditor();
    });
    editor.addEventListener('input', function (e) {
        if (e.target.id === 'custom_domain') {
            syncDomainEditor();
        }
    });
    syncDomainEditor();
});

function toggleSubdomainEdit() {
    const urlDisplay = document.getElementById('url-display');
    const subdomainEdit = document.getElementById('subdomain-edit');
    
    if (urlDisplay.classList.contains('hidden')) {
        urlDisplay.classList.remove('hidden');
        subdomainEdit.classList.add('hidden');
    } else {
        urlDisplay.classList.add('hidden');
        subdomainEdit.classList.remove('hidden');
        document.getElementById('new_subdomain').focus();
    }
}

function copyGroupUrl(button, url) {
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

function toggleGroupSlugEdit(groupId) {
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
        importNote.textContent = RoleEditConfig.t.please_enter_urls_or_cities_u;
        return;
    }
    
    // Show loading state
    const originalText = button.textContent;
    button.textContent = RoleEditConfig.t.testing_u + '...';
    button.disabled = true;
    
    // Only test import if we have a subdomain (existing role)
    if (RoleEditConfig.roleExists) {
    // Make AJAX request to run console command
    fetch(RoleEditConfig.testImportUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': RoleEditConfig.csrfToken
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
        showImportOutput('', RoleEditConfig.t.import_test_error + ': ' + error.message, false);
    })
    .finally(() => {
        button.textContent = originalText;
        button.disabled = false;
    });
    } else {
    // For new roles, just show a message
    alert(RoleEditConfig.t.save_role_first_to_test_import_u);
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
                            ${RoleEditConfig.importTestResultsHtml}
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
                            <h4 class="text-sm font-medium text-gray-900 dark:text-gray-100 mb-2">${RoleEditConfig.consoleOutputHtml}:</h4>
                            <div class="bg-gray-100 dark:bg-gray-700 rounded p-3 max-h-96 overflow-y-auto">
                                <pre class="text-xs text-gray-800 dark:text-gray-200 whitespace-pre-wrap">${escapeHtml(output)}</pre>
                            </div>
                        </div>
                    ` : ''}
                    
                    <div class="flex justify-end">
                        <button data-action="close-import-output" class="px-4 py-2 bg-gray-300 dark:bg-gray-600 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-400 dark:hover:bg-gray-500">
                            ${RoleEditConfig.closeHtml}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Add modal to page
    document.body.insertAdjacentHTML('beforeend', modalHtml);
}

function closeImportOutput() {
    const modal = document.getElementById('import-output-modal');
    if (modal) {
        modal.remove();
    }
}

function addImportUrlField() {
    const container = document.getElementById('import-url-items');
    const idx = container.children.length + '_' + Date.now();
    const div = document.createElement('div');
    div.className = 'mb-4 p-4 border border-gray-200 dark:border-gray-700 rounded-lg';
    div.innerHTML = `
        <div class="mb-4">
            <label for="import_url_new_${idx}" class="block font-medium text-sm text-gray-700 dark:text-gray-300">${RoleEditConfig.urlHtml}</label>
            <input name="import_urls[new_${idx}]" type="url" id="import_url_new_${idx}" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" />
        </div>
        <div class="flex gap-4 items-center">
            <button type="button" class="text-red-600 hover:text-red-800 dark:text-red-400 text-sm" data-action="remove-parent-item">
                ${RoleEditConfig.removeHtml}
            </button>
        </div>
    `;
    container.appendChild(div);
}

function addApprovedSubdomainField() {
    const container = document.getElementById('approved-subdomains-items');
    const div = document.createElement('div');
    div.className = 'mb-2 relative';
    div.innerHTML = `
        <div class="flex items-center">
            <input type="text" data-subdomain-search placeholder="${RoleEditConfig.searchSchedulesAutocompleteHtml}" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" autocomplete="off" />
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
    const currentSubdomain = RoleEditConfig.currentSubdomain;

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
            const url = RoleEditConfig.searchSubdomainsUrl + '?q=' + encodeURIComponent(q) + '&claimed=1' + excludeParams;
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

function escapeHtml(str) {
    if (!str) return '';
    var div = document.createElement('div');
    div.appendChild(document.createTextNode(str));
    return div.innerHTML;
}

// Event sources: the talent/venue schedules this curator pulls events from. Same shape as the
// approved-subdomains picker above, plus an optional sub-schedule per row.
function addSourceScheduleField(subdomain, name) {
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
            <input type="text" data-source-search placeholder="${RoleEditConfig.searchSchedulesAutocompleteHtml}" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" autocomplete="off" />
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
    const currentSubdomain = RoleEditConfig.currentSubdomain;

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
            const url = RoleEditConfig.searchSubdomainsUrl + '?q=' + encodeURIComponent(q) + '&types=talent,venue' + excludeParams;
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

function addImportCityField() {
    const container = document.getElementById('import-city-items');
    const idx = container.children.length + '_' + Date.now();
    const div = document.createElement('div');
    div.className = 'mb-4 p-4 border border-gray-200 dark:border-gray-700 rounded-lg';
    div.innerHTML = `
        <div class="mb-4">
            <label for="import_city_new_${idx}" class="block font-medium text-sm text-gray-700 dark:text-gray-300">${RoleEditConfig.cityHtml}</label>
            <input name="import_cities[new_${idx}]" type="text" id="import_city_new_${idx}" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" placeholder="${RoleEditConfig.placeholderCityHtml}" />
        </div>
        <div class="flex gap-4 items-center">
            <button type="button" class="text-red-600 hover:text-red-800 dark:text-red-400 text-sm" data-action="remove-parent-item">
                ${RoleEditConfig.removeHtml}
            </button>
        </div>
    `;
    container.appendChild(div);
}

// Google Calendar integration functions
document.addEventListener('DOMContentLoaded', function() {
    // Only load Google calendars if the Google Calendar section is present
    const googleCalendarSelect = document.getElementById('google-calendar-select');
    if (googleCalendarSelect) {
        loadGoogleCalendars();
    }

    // Only load Outlook calendars if the Outlook Calendar section is present
    const microsoftCalendarSelect = document.getElementById('microsoft-calendar-select');
    if (microsoftCalendarSelect) {
        loadMicrosoftCalendars();
    }

    var forceGoogleResyncBtn = document.getElementById('force-google-resync-btn');
    if (forceGoogleResyncBtn) {
        var savedCalendarId = RoleEditConfig.userCalendarId;
        var calendarSelect = document.getElementById('google-calendar-select');
        var saveFirstTooltip = RoleEditConfig.t.google_force_resync_save_first_u;

        function updateResyncButtonState() {
            if (! calendarSelect) {
                return;
            }
            var dirty = calendarSelect.value !== savedCalendarId;
            forceGoogleResyncBtn.disabled = dirty;
            forceGoogleResyncBtn.title = dirty ? saveFirstTooltip : '';
            forceGoogleResyncBtn.classList.toggle('opacity-50', dirty);
            forceGoogleResyncBtn.classList.toggle('cursor-not-allowed', dirty);
        }

        if (calendarSelect) {
            // Disable until loadGoogleCalendars() finishes populating; the dropdown's
            // transient "" value would otherwise look dirty against the saved id.
            forceGoogleResyncBtn.disabled = true;
            calendarSelect.addEventListener('change', updateResyncButtonState);
            window.addEventListener('google-calendars-loaded', updateResyncButtonState);
        }

        forceGoogleResyncBtn.addEventListener('click', function() {
            if (! confirm(RoleEditConfig.t.google_force_resync_confirm_u)) {
                return;
            }
            var statusEl = document.getElementById('force-google-resync-status');
            forceGoogleResyncBtn.disabled = true;
            if (statusEl) {
                statusEl.classList.remove('hidden', 'text-green-600', 'dark:text-green-400', 'text-red-600', 'dark:text-red-400');
                statusEl.classList.add('text-gray-600', 'dark:text-gray-400');
                statusEl.textContent = RoleEditConfig.t.syncing_u;
                statusEl.classList.remove('hidden');
            }
            var fallbackErrorMsg = RoleEditConfig.t.sync_error_u;
            var fetchUrl = RoleEditConfig.forceSyncToGoogleUrl;
            var httpStatus = 0;
            fetch(fetchUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                },
                body: '{}',
                credentials: 'same-origin',
            })
                .then(function(response) {
                    httpStatus = response.status;
                    return response.text().then(function(text) {
                        var data = null;
                        try { data = text ? JSON.parse(text) : null; } catch (e) { /* not JSON */ }
                        return { ok: response.ok, status: response.status, data: data, text: text };
                    });
                })
                .then(function(res) {
                    if (! statusEl) {
                        return;
                    }
                    statusEl.classList.remove('hidden', 'text-gray-600', 'dark:text-gray-400');
                    if (res.ok && res.data && ! res.data.error) {
                        statusEl.textContent = res.data.message || '';
                        statusEl.classList.add('text-green-600', 'dark:text-green-400');
                    } else {
                        var msg;
                        if (res.data && res.data.error) {
                            msg = res.data.error;
                        } else if (res.data && res.data.message) {
                            // Laravel middleware (CSRF 419, throttle 429, auth, etc.)
                            msg = res.data.message;
                        } else {
                            msg = fallbackErrorMsg;
                        }
                        msg += ' (HTTP ' + res.status + ')';
                        statusEl.textContent = msg;
                        statusEl.classList.add('text-red-600', 'dark:text-red-400');
                        console.error('Force resync failed', {
                            url: fetchUrl,
                            status: res.status,
                            ok: res.ok,
                            responseBody: (res.text || '').slice(0, 500),
                        });
                    }
                })
                .catch(function(err) {
                    if (statusEl) {
                        statusEl.classList.remove('hidden', 'text-gray-600', 'dark:text-gray-400', 'text-green-600', 'dark:text-green-400');
                        statusEl.textContent = fallbackErrorMsg + ' (network: ' + (err && err.message ? err.message : 'unknown') + ')';
                        statusEl.classList.add('text-red-600', 'dark:text-red-400');
                    }
                    console.error('Force resync network error', { url: fetchUrl, status: httpStatus, error: err });
                })
                .finally(function() {
                    forceGoogleResyncBtn.disabled = false;
                });
        });
    }
});

function loadGoogleCalendars() {
    const select = document.getElementById('google-calendar-select');
    if (!select) {
        console.warn('Google Calendar select element not found');
        return;
    }
    // A refresh keeps what was chosen on the page and not saved yet.
    const keep = select.value;

    fetch(RoleEditConfig.googleCalendarsUrl)
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            return response.json();
        })
        .then(data => {
            select.innerHTML = '<option value="">' + RoleEditConfig.t.select_a_calendar_u + '</option>';
            
            if (data.calendars && Array.isArray(data.calendars)) {
                data.calendars.forEach(calendar => {
                    const option = document.createElement('option');
                    option.value = calendar.id;
                    option.textContent = calendar.summary + (calendar.primary ? ' ' + RoleEditConfig.t.main_calendar_suffix_u : '');
                    option.dataset.primary = calendar.primary ? '1' : '0';
                    if (calendar.id === (keep || RoleEditConfig.userCalendarId)) {
                        option.selected = true;
                    }
                    select.appendChild(option);
                });
            } else {
                select.innerHTML = '<option value="">' + RoleEditConfig.t.no_calendars_available_u + '</option>';
            }
            window.dispatchEvent(new CustomEvent('google-calendars-loaded'));
            // A calendar chosen on the page and gone after a refresh: the select moved, so say so.
            if (keep && select.value !== keep) {
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
            window.dispatchEvent(new CustomEvent('calendar-list-loaded', { detail: { provider: 'google' } }));
        })
        .catch(error => {
            console.error('Error loading calendars:', error);
            let errorMessage = RoleEditConfig.t.error_loading_calendars_u;
            
            if (error.message.includes('401')) {
                errorMessage = RoleEditConfig.t.google_calendar_not_connected_u;
            } else if (error.message.includes('403')) {
                errorMessage = RoleEditConfig.t.access_denied_calendar_u;
            }
            
            select.innerHTML = '<option value="">' + errorMessage + '</option>';
        });
}

function loadMicrosoftCalendars() {
    const select = document.getElementById('microsoft-calendar-select');
    if (!select) {
        return;
    }
    // A refresh keeps what was chosen on the page and not saved yet.
    const keep = select.value;

    fetch(RoleEditConfig.microsoftCalendarsUrl)
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            return response.json();
        })
        .then(data => {
            select.innerHTML = '<option value="">' + RoleEditConfig.t.select_a_calendar_u + '</option>';

            if (data.calendars && Array.isArray(data.calendars)) {
                data.calendars.forEach(calendar => {
                    const option = document.createElement('option');
                    option.value = calendar.id;
                    option.textContent = calendar.summary + (calendar.primary ? ' ' + RoleEditConfig.t.main_calendar_suffix_u : '');
                    option.dataset.primary = calendar.primary ? '1' : '0';
                    if (calendar.id === (keep || RoleEditConfig.userMicrosoftCalendarId)) {
                        option.selected = true;
                    }
                    select.appendChild(option);
                });
            } else {
                select.innerHTML = '<option value="">' + RoleEditConfig.t.no_calendars_available_u + '</option>';
            }
            window.dispatchEvent(new CustomEvent('microsoft-calendars-loaded'));
            // A calendar chosen on the page and gone after a refresh: the select moved, so say so.
            if (keep && select.value !== keep) {
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
            window.dispatchEvent(new CustomEvent('calendar-list-loaded', { detail: { provider: 'microsoft' } }));
        })
        .catch(error => {
            let errorMessage = RoleEditConfig.t.error_loading_calendars_u;

            if (error.message.includes('401')) {
                errorMessage = RoleEditConfig.t.microsoft_calendar_not_connected_u;
            } else if (error.message.includes('403')) {
                errorMessage = RoleEditConfig.t.access_denied_microsoft_calendar_u;
            }

            select.innerHTML = '<option value="">' + errorMessage + '</option>';
        });
}



function syncEvents() {
    const selectedDirection = document.querySelector('input[name="sync_direction"]:checked');
    const syncEventsButton = document.getElementById('sync-events-button');
    
    // Check if button is disabled
    if (syncEventsButton && syncEventsButton.disabled) {
        showSyncMessage('Please select a sync direction other than "No Sync" to enable syncing', 'error');
        return;
    }
    
    if (!selectedDirection || !selectedDirection.value) {
        showSyncMessage('Please select a sync direction first', 'error');
        return;
    }

    showSyncStatus();
    
    // Use the unified sync endpoint
    const selectedDeleteAction = document.querySelector('input[name="calendar_delete_action"]:checked');
    const requestBody = {
        sync_direction: selectedDirection.value
    };
    if (selectedDeleteAction) {
        requestBody.delete_action = selectedDeleteAction.value;
    }

    fetch(RoleEditConfig.googleSyncUrl, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            'Content-Type': 'application/json',
        },
        body: JSON.stringify(requestBody),
    })
    .then(response => {
        if (!response.ok) throw new Error('Request failed');
        return response.json();
    })
    .then(data => {
        hideSyncStatus();
        if (data.error) {
            showSyncMessage('Error: ' + data.error, 'error');
        } else {
            showSyncMessage(data.message);
        }
    })
    .catch(error => {
        hideSyncStatus();
        showSyncMessage('Error: ' + error.message, 'error');
    });
}

function showSyncStatus() {
    document.getElementById('sync-status').classList.remove('hidden');
    document.getElementById('sync-results').classList.add('hidden');
}

function hideSyncStatus() {
    document.getElementById('sync-status').classList.add('hidden');
}

function showSyncMessage(message, type = 'success') {
    const resultsDiv = document.getElementById('sync-results');
    const messageDiv = document.getElementById('sync-message');
    
    if (!resultsDiv || !messageDiv) {
        console.error('Sync results elements not found');
        return;
    }
    
    messageDiv.textContent = message;
    
    // Get the inner div that contains the styling classes
    const innerDiv = resultsDiv.querySelector('div');
    const textDiv = innerDiv.querySelector('div');
    
    if (!innerDiv || !textDiv) {
        console.error('Sync results inner elements not found');
        return;
    }
    
    if (type === 'error') {
        // Remove green classes and add red classes
        innerDiv.className = 'p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg';
        textDiv.className = 'text-sm text-red-800 dark:text-red-200';
    } else {
        // Remove red classes and add green classes
        innerDiv.className = 'p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg';
        textDiv.className = 'text-sm text-green-800 dark:text-green-200';
    }
    
    resultsDiv.classList.remove('hidden');
}

// Add event listeners for sync direction changes
document.addEventListener('DOMContentLoaded', function() {
    // Add event listeners for sync direction radio buttons
    const syncDirectionRadios = document.querySelectorAll('input[name="sync_direction"]');
    const syncEventsButton = document.getElementById('sync-events-button');
    
    syncDirectionRadios.forEach(radio => {
        radio.addEventListener('change', function() {
            // Enable/disable sync events button based on selection
            if (syncEventsButton) {
                syncEventsButton.disabled = !this.value || this.value === '';
            }
        });
    });
    
    // Set initial state of sync events button
    const selectedDirection = document.querySelector('input[name="sync_direction"]:checked');
    if (syncEventsButton && selectedDirection) {
        syncEventsButton.disabled = !selectedDirection.value || selectedDirection.value === '';
    }
});

// Calendar deletion policy: keep the Google + Outlook copies in sync, toggle the warning, and show
// each group only when that provider syncs inbound (direction 'from' or 'both').
document.addEventListener('DOMContentLoaded', function() {
    function applyDeleteAction(value) {
        document.querySelectorAll('input[name="calendar_delete_action"]').forEach(function(r) {
            r.checked = (r.value === value);
        });
        document.querySelectorAll('[data-delete-action-warning]').forEach(function(w) {
            w.classList.toggle('hidden', value !== 'delete');
        });
    }

    document.querySelectorAll('input[name="calendar_delete_action"]').forEach(function(r) {
        r.addEventListener('change', function() { applyDeleteAction(this.value); });
    });

    function toggleDeleteGroup(groupId, directionName) {
        var group = document.getElementById(groupId);
        if (!group) return;
        var checked = document.querySelector('input[name="' + directionName + '"]:checked');
        var dir = checked ? checked.value : '';
        group.classList.toggle('hidden', !(dir === 'from' || dir === 'both'));
    }

    document.querySelectorAll('input[name="sync_direction"]').forEach(function(r) {
        r.addEventListener('change', function() { toggleDeleteGroup('google-delete-action-group', 'sync_direction'); });
    });
    document.querySelectorAll('input[name="microsoft_sync_direction"]').forEach(function(r) {
        r.addEventListener('change', function() { toggleDeleteGroup('microsoft-delete-action-group', 'microsoft_sync_direction'); });
    });

    toggleDeleteGroup('google-delete-action-group', 'sync_direction');
    toggleDeleteGroup('microsoft-delete-action-group', 'microsoft_sync_direction');
});

// Test email functionality
document.addEventListener('DOMContentLoaded', function() {
    const sendTestEmailBtn = document.getElementById('send-test-email-btn');
    const testEmailResult = document.getElementById('test-email-result');
    
    const testEmailUrl = RoleEditConfig.testEmailUrl;
    
    if (sendTestEmailBtn && testEmailResult && testEmailUrl) {
        sendTestEmailBtn.addEventListener('click', function() {
            const fromAddressInput = document.getElementById('email_settings_from_address');
            const email = fromAddressInput ? fromAddressInput.value.trim() : '';
            
            if (!email) {
                testEmailResult.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                testEmailResult.textContent = RoleEditConfig.t.please_enter_from_address_u;
                testEmailResult.classList.remove('hidden');
                return;
            }
            
            // Validate email format
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email)) {
                testEmailResult.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                testEmailResult.textContent = RoleEditConfig.t.invalid_email_address_u;
                testEmailResult.classList.remove('hidden');
                return;
            }
            
            const emailSettings = {
                host: document.getElementById('email_settings_host')?.value.trim() || '',
                port: document.getElementById('email_settings_port')?.value.trim() || '',
                encryption: document.getElementById('email_settings_encryption')?.value.trim() || '',
                username: document.getElementById('email_settings_username')?.value.trim() || '',
                password: document.getElementById('email_settings_password')?.value.trim() || '',
                from_address: email,
                from_name: document.getElementById('email_settings_from_name')?.value.trim() || ''
            };
            
            // Remove empty values
            Object.keys(emailSettings).forEach(key => {
                if (emailSettings[key] === '') {
                    delete emailSettings[key];
                }
            });
            
            // Disable button and show loading
            sendTestEmailBtn.disabled = true;
            sendTestEmailBtn.textContent = RoleEditConfig.t.sending_u + '...';
            testEmailResult.classList.add('hidden');
            
            // Send AJAX request
            fetch(testEmailUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': RoleEditConfig.csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    email: email,
                    email_settings: emailSettings
                })
            })
            .then(response => response.json())
            .then(data => {
                sendTestEmailBtn.disabled = false;
                sendTestEmailBtn.textContent = RoleEditConfig.t.send_test_email_u;
                
                if (data.success) {
                    testEmailResult.className = 'mt-2 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg text-sm text-green-800 dark:text-green-200';
                    testEmailResult.textContent = data.message || RoleEditConfig.t.test_email_sent_u;
                } else {
                    testEmailResult.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                    testEmailResult.textContent = data.error || RoleEditConfig.t.failed_to_send_test_email_u;
                    if (data.details) {
                        testEmailResult.textContent += '\n\n' + data.details;
                        testEmailResult.style.whiteSpace = 'pre-wrap';
                    }
                }
                testEmailResult.classList.remove('hidden');
            })
            .catch(error => {
                sendTestEmailBtn.disabled = false;
                sendTestEmailBtn.textContent = RoleEditConfig.t.send_test_email_u;
                testEmailResult.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                testEmailResult.textContent = RoleEditConfig.t.failed_to_send_test_email_u;
                testEmailResult.classList.remove('hidden');
                console.error('Error:', error);
            });
        });
    }
});

// Test feedback email functionality
document.addEventListener('DOMContentLoaded', function() {
    const sendTestFeedbackBtn = document.getElementById('send-test-feedback-btn');
    const testFeedbackResult = document.getElementById('test-feedback-result');

    const testFeedbackUrl = RoleEditConfig.testFeedbackUrl;

    if (sendTestFeedbackBtn && testFeedbackResult && testFeedbackUrl) {
        sendTestFeedbackBtn.addEventListener('click', function() {
            if (!confirm(RoleEditConfig.feedbackTestConfirm)) {
                return;
            }

            sendTestFeedbackBtn.disabled = true;
            sendTestFeedbackBtn.style.opacity = '0.5';
            testFeedbackResult.classList.add('hidden');

            fetch(testFeedbackUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': RoleEditConfig.csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => response.json().then(data => ({ok: response.ok, data})))
            .then(({ok, data}) => {
                sendTestFeedbackBtn.disabled = false;
                sendTestFeedbackBtn.style.opacity = '';

                if (ok && data.success) {
                    testFeedbackResult.className = 'mt-2 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg text-sm text-green-800 dark:text-green-200';
                    testFeedbackResult.textContent = data.message;
                } else {
                    testFeedbackResult.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                    testFeedbackResult.textContent = data.error || RoleEditConfig.t.test_email_failed;
                    if (data.details) {
                        testFeedbackResult.textContent += '\n\n' + data.details;
                        testFeedbackResult.style.whiteSpace = 'pre-wrap';
                    }
                }
                testFeedbackResult.classList.remove('hidden');
            })
            .catch(error => {
                sendTestFeedbackBtn.disabled = false;
                sendTestFeedbackBtn.style.opacity = '';
                testFeedbackResult.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                testFeedbackResult.textContent = RoleEditConfig.t.test_email_failed;
                testFeedbackResult.classList.remove('hidden');
            });
        });
    }
});

// Section navigation functionality
document.addEventListener('DOMContentLoaded', function() {
    const sectionLinks = document.querySelectorAll('.section-nav-link');
    const sections = document.querySelectorAll('.section-content');
    const mobileHeaders = document.querySelectorAll('.mobile-section-header');

    // Function to sync mobile accordion headers
    function syncMobileHeaders(sectionId) {
        mobileHeaders.forEach(header => {
            if (header.getAttribute('data-section') === sectionId) {
                header.classList.add('active');
            } else {
                header.classList.remove('active');
            }
        });
    }

    // Function to show a specific section and hide others
    function showSection(sectionId, preventScroll = false) {
        sections.forEach(section => {
            if (section.id === sectionId) {
                section.style.display = 'block';
            } else {
                section.style.display = 'none';
            }
        });

        // Update active link
        sectionLinks.forEach(link => {
            if (link.getAttribute('data-section') === sectionId) {
                link.classList.add('nav-active');
            } else {
                link.classList.remove('nav-active');
            }
        });

        // Sync mobile accordion headers
        syncMobileHeaders(sectionId);

        // Update URL hash
        if (history.replaceState) {
            history.replaceState(null, null, '#' + sectionId);
        } else {
            window.location.hash = sectionId;
        }

        // Prevent scroll if requested
        if (preventScroll) {
            window.scrollTo(0, 0);
        }
    }

    // Handle navigation link clicks. Pressing the tab you are on leaves its rows as they are:
    // it used to press the first inner tab, which threw away the place you were in.
    sectionLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            showSection(this.getAttribute('data-section'));
        });
    });

    // Handle mobile accordion header clicks
    mobileHeaders.forEach(header => {
        header.addEventListener('click', function() {
            showSection(this.getAttribute('data-section'));
        });
    });

    // Check if we're on a large screen
    function isLargeScreen() {
        return window.matchMedia('(min-width: 1024px)').matches;
    }

    window.FormKit.showSection = function(sectionId) {
        showSection(sectionId);
    };

    // Which tab opens. A refused save comes back with no hash, and used to open Details whatever
    // the message was about: the tab (and the row) holding the first message wins. Then the
    // link's own hash, which may name a tab, a row or a field inside one. Then the first tab.
    function initializeSections() {
        // Opening a tab or a row writes its id into the address, so what the link asked for is
        // kept first, for the email row below (a refused save opens a tab too).
        window.__formLandingHash = window.location.hash;
        const errorTabs = window.FormKit.errorSections();
        if (errorTabs.length) {
            window.FormKit.routeErrors();
            // The address editor is folded away until Edit is pressed, and a refused address has
            // its message inside it.
            const addressEditor = document.getElementById('subdomain-edit');
            if (addressEditor && addressEditor.classList.contains('hidden') && addressEditor.querySelector('ul.text-red-600, ul.text-red-400')) {
                toggleSubdomainEdit();
            }
            document.dispatchEvent(new CustomEvent('formkit:errors', { detail: { sections: errorTabs } }));
            window.scrollTo(0, 0);
            return;
        }
        if (! window.FormKit.openFromHash(window.location.hash)) {
            const firstSection = sections[0];
            if (firstSection) {
                showSection(firstSection.id, true);
            }
        }
        window.scrollTo(0, 0);
    }

    // Handle hash changes
    window.addEventListener('hashchange', function() {
        window.FormKit.openFromHash(window.location.hash);
    });

    // Initialize on page load
    initializeSections();

    // Form validation error handling
    const form = document.getElementById('edit-form');
    if (form) {
        // Function to highlight section navigation link
        function highlightSectionError(sectionId) {
            if (!sectionId) return;

            const sectionLink = document.querySelector(`.section-nav-link[data-section="${sectionId}"]`);
            if (sectionLink) {
                sectionLink.classList.add('validation-error');
            }
            const mobileHeader = document.querySelector(`.mobile-section-header[data-section="${sectionId}"]`);
            if (mobileHeader) {
                mobileHeader.classList.add('validation-error');
            }
        }

        // Function to clear section error highlight by section ID
        function clearSectionErrorById(sectionId) {
            if (!sectionId) return;

            const sectionLink = document.querySelector(`.section-nav-link[data-section="${sectionId}"]`);
            if (sectionLink) {
                sectionLink.classList.remove('validation-error');
            }
            const mobileHeader = document.querySelector(`.mobile-section-header[data-section="${sectionId}"]`);
            if (mobileHeader) {
                mobileHeader.classList.remove('validation-error');
            }
        }

        // Highlight sections with server-side validation errors
        document.querySelectorAll('.section-content').forEach(section => {
            const hasErrors = section.querySelectorAll('ul.text-red-600, ul.text-red-400').length > 0;
            if (hasErrors) {
                highlightSectionError(section.id);
            }
        });

        // Handle invalid event on ANY required field (including custom fields)
        form.addEventListener('invalid', function(e) {
            const field = e.target;
            const sectionContent = field.closest('.section-content');
            if (sectionContent) {
                highlightSectionError(sectionContent.id);
            }
        }, true); // Use capture phase since invalid doesn't bubble

        // Form submit handler - check validity before submission.
        //
        // Only the fields of the form's own tabs are checked. The form also wraps things that are
        // not fields of it (the Add Link dialog's address box, the box a sponsor's link is typed
        // in before it is added): a leftover value there used to fail the check with nothing to
        // show, so Save did nothing and said nothing. A control with no name is never sent, so it
        // is never checked.
        // And a field in a closed row, behind the address editor or in a block that is folded
        // away (the gift card settings while gift cards are off) cannot take focus or show its
        // message, which had the same result: whatever holds it is opened first (FormKit.reveal).
        form.addEventListener('submit', function(e) {
            const invalidFields = Array.from(form.querySelectorAll('input, select, textarea')).filter(function(field) {
                return field.name && field.closest('.section-content') && ! field.disabled && ! field.checkValidity();
            });

            if (invalidFields.length) {
                e.preventDefault();
                e.stopPropagation();

                const firstInvalidField = invalidFields[0];
                const invalidTabs = [];
                invalidFields.forEach(function(field) {
                    const tabId = field.closest('.section-content').id;
                    if (! invalidTabs.includes(tabId)) {
                        invalidTabs.push(tabId);
                        highlightSectionError(tabId);
                    }
                });
                document.dispatchEvent(new CustomEvent('formkit:errors', { detail: { sections: invalidTabs } }));

                window.FormKit.reveal(firstInvalidField);
                const addressEditor = firstInvalidField.closest('#subdomain-edit');
                if (addressEditor && addressEditor.classList.contains('hidden')) {
                    toggleSubdomainEdit();
                }

                setTimeout(() => {
                    firstInvalidField.focus();
                    firstInvalidField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    firstInvalidField.reportValidity();
                }, 100);
            } else {
                document.dispatchEvent(new CustomEvent('formkit:errors', { detail: { sections: [] } }));
                document.dispatchEvent(new CustomEvent('formkit:saving', { detail: { saving: true } }));
            }
        });

        // Clear error state when any required field becomes valid
        const allRequiredFields = form.querySelectorAll('[required]');
        allRequiredFields.forEach(field => {
            const handler = function() {
                if (this.checkValidity()) {
                    const sectionContent = this.closest('.section-content');
                    if (sectionContent) {
                        const sectionFields = sectionContent.querySelectorAll('[required]');
                        const allValid = Array.from(sectionFields).every(f => f.checkValidity());
                        if (allValid) {
                            clearSectionErrorById(sectionContent.id);
                        }
                    }
                }
            };
            field.addEventListener('input', handler);
            field.addEventListener('change', handler);
        });
    }
});

// Final scroll guarantee on window load
window.addEventListener('load', function() {
    window.scrollTo(0, 0);
    requestAnimationFrame(function() {
        if (isNewSchedule) {
            var nameField = document.getElementById('name');
            if (nameField) {
                nameField.focus({ preventScroll: true });
            }
        }
        window.scrollTo(0, 0);
        setTimeout(function() {
            window.removeEventListener('scroll', _scrollGuard);

            // A deep link to one setting (see the settings-tab initializer): now that the page
            // may scroll, bring it into view.
            var focusTarget = window.__settingsFocusId ? document.getElementById(window.__settingsFocusId) : null;
            if (focusTarget) {
                focusTarget.scrollIntoView({ block: 'center' });
                focusTarget.focus({ preventScroll: true });
            }
        }, 300);
    });
});

// The rows inside the tabs (partials/form-kit-script opens and closes them).
document.addEventListener('DOMContentLoaded', function() {
    // The tab strips these rows replaced remembered which tab was open, per browser and not per
    // schedule, and the Help link read the same keys. Rows start closed; the keys go.
    ['detailsActiveTab', 'linksActiveTab', 'customizeActiveTab', 'settingsActiveTab', 'engagementActiveTab', 'integrationActiveTab', 'styleActiveTab'].forEach(function(key) {
        try { localStorage.removeItem(key); } catch (e) {}
    });

    // A link can ask for a row of Settings: the "Listed on the network" badge on the schedule
    // page opens Advanced this way.
    const settingsParams = new URLSearchParams(window.location.search);
    const requestedSettingsTab = settingsParams.get('settings_tab');
    if (requestedSettingsTab && document.getElementById('settings-tab-' + requestedSettingsTab)) {
        window.FormKit.openRow('settings', requestedSettingsTab);
    }

    // Links written while Integrations was a strip of tabs, some of them in mail already sent:
    // Email was the tab that opened by itself, and "?tab=email" was added to some and never read.
    // Such a link, or one that arrives while the email settings are failing, opens the Email row.
    // The address as the link gave it: a row opened on load (an old Auto import link) has already
    // put its tab's id there, and is not to be taken over by the Email row.
    const emailFailing = RoleEditConfig.emailFailing;
    const landingHash = window.__formLandingHash !== undefined ? window.__formLandingHash : window.location.hash;
    if (landingHash === '#section-integrations' && (settingsParams.get('tab') === 'email' || emailFailing)) {
        window.FormKit.openRow('integration', 'email');
    }

    // ...and a field to land on. Allow-listed rather than any id from the URL. Only recorded
    // here: the page holds its scroll at the top until shortly after load (_scrollGuard), so
    // the load handler scrolls to it once that guard is gone.
    // ...or a row of Integrations: the mail about a calendar sync links to its row, and a
    // fragment does not survive the sign-in page on the way.
    const requestedIntegration = ({ outlook: 'microsoft' })[settingsParams.get('integration_tab')] || settingsParams.get('integration_tab');
    if (requestedIntegration && /^[a-z]+$/.test(requestedIntegration) && document.getElementById('integration-tab-' + requestedIntegration)) {
        window.FormKit.openFromHash('#integration-tab-' + requestedIntegration);
    }

    const settingsFocus = settingsParams.get('focus');
    // links-tab-social_links: the setup guide and the dashboard ask for social accounts there, and
    // on a phone Page content opens far below the fold.
    if (['federation_enabled', 'links-tab-social_links'].includes(settingsFocus)) {
        window.__settingsFocusId = settingsFocus;
    }

    // A link inside the form to another tab or row: shown, opened, and brought into view, because
    // showSection() never scrolls and on a phone the reader was left far below the tab it opened.
    // A row is scrolled to; a tab to its header on a phone and to the top of the page otherwise.
    function jumpTo(id) {
        var target = document.getElementById(id);
        if (! target || ! window.FormKit.openFromHash('#' + id)) {
            return false;
        }
        var section = target.classList.contains('section-content') ? target : target.closest('.section-content');
        var header = section ? document.querySelector('.mobile-section-header[data-section="' + section.id + '"]') : null;
        var row = target.classList.contains('event-subrow-body')
            ? document.querySelector('button[data-row-group][aria-controls="' + id + '"]')
            : null;
        var anchor = row || (header && header.offsetParent !== null ? header : null);
        if (anchor) {
            anchor.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } else {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
        // The address changed by replaceState, which the Help link does not hear: told, so it
        // follows to the row the link opened.
        window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search + '#' + id);
        window.dispatchEvent(new PopStateEvent('popstate'));

        return true;
    }
    document.addEventListener('click', function(e) {
        // ...and the setup guide's "Add your accounts", which on this page points into it.
        var link = e.target.closest ? e.target.closest('[data-form-jump], .js-email-settings-link, a[href="#links-tab-social_links"]') : null;
        // A click with a modifier, or not the main button, opens the address the browser's way.
        if (! link || e.metaKey || e.ctrlKey || e.shiftKey || e.button) {
            return;
        }
        e.preventDefault();
        // "Email settings" links from other tabs: the Integrations tab, with its Email row open.
        if (link.classList.contains('js-email-settings-link')) {
            if (! jumpTo('integration-tab-email')) {
                window.FormKit.showSection('section-integrations');
            }

            return;
        }
        jumpTo(link.getAttribute('data-form-jump') || 'links-tab-social_links');
    });

    // Mailing list and Notifications each say how the other's switch stands: turning off the
    // sign-up panel takes it off the pages and does not stop the emails to the people already on the list.
    function syncListNotes() {
        [['mailing-list-note', 'announce_new_events'], ['announce-list-note', 'show_subscribe_panel']].forEach(function(pair) {
            var note = document.getElementById(pair[0]);
            var text = note ? note.querySelector('[data-note-text]') : null;
            if (text) {
                text.textContent = window.FormKit.on(pair[1]) ? note.dataset.on : note.dataset.off;
            }
        });
    }
    document.addEventListener('change', function(e) {
        if (e.target && (e.target.name === 'announce_new_events' || e.target.name === 'show_subscribe_panel')) {
            syncListNotes();
        }
    });
    // Once at load as well: a browser that restores a form on reload ticks a switch silently.
    syncListNotes();
});

// The new shell: what each tab and row holds, said in one line; which tabs have unsaved changes;
// and what Save will remove. partials/form-kit-script does the drawing, this says what is true.
document.addEventListener('DOMContentLoaded', function() {
    var kit = window.FormKit;
    var form = document.getElementById('edit-form');
    if (! kit || ! form) {
        return;
    }
    var words = RoleEditConfig.summaryWords;

    function all(selector, root) {
        return Array.prototype.slice.call((root || document).querySelectorAll(selector));
    }
    function values(selector, root) {
        return all(selector, root).map(function(input) { return String(input.value || '').trim(); }).filter(Boolean);
    }
    // The labels of the switches that are on, inside one pane.
    function onLabels(root) {
        return all('input[type="checkbox"]:checked', root).map(function(input) {
            var label = input.id ? root.querySelector('label[for="' + input.id + '"]') : null;
            return label ? label.textContent.trim() : '';
        }).filter(Boolean);
    }
    function radioLabel(name) {
        var input = document.querySelector('input[type="radio"][name="' + name + '"]:checked');
        var label = input ? (input.closest('label') || (input.id ? document.querySelector('label[for="' + input.id + '"]') : null)) : null;
        var words = label ? (label.querySelector('.font-medium, .font-semibold') || label) : null;
        return words ? words.textContent.trim().split('\n')[0].trim() : '';
    }
    // The names in one of the hidden link lists (a video's title, a link's site).
    function jsonNames(name) {
        try {
            return (JSON.parse(kit.value('input[name="' + name + '"]') || '[]') || []).map(function(item) {
                return String((item && (item.name || item.url)) || '').trim();
            }).filter(Boolean);
        } catch (e) {
            return [];
        }
    }
    function list(items, emptyText) {
        return items.length ? items.join(', ') : { text: emptyText === undefined ? words.none : emptyText, empty: true };
    }
    function byId(id) {
        return document.getElementById(id);
    }
    // Details. Not the name: that is the page's title, just above. Where the schedule's times are
    // (a wrong zone shifts every event, so it comes first) and its language; a live announcement
    // instead, since that is on every page a visitor opens and easy to forget.
    function announcementText() {
        return kit.value('#banner_message').split('\n')[0]
            .replace(/!?\[([^\]]*)\]\([^)]*\)/g, '$1')
            .replace(/[*_`~#>]+/g, '')
            .trim();
    }
    kit.summary('section-details', function() {
        if (words.banner_is_pro && kit.on('banner_enabled')) {
            return words.announcement + ': ' + (announcementText() || words.on);
        }
        // "America/Argentina/Buenos_Aires" says Buenos Aires.
        var zone = kit.value('#timezone').split('/').pop().replace(/_/g, ' ');
        // Both languages, as the Language and time row says them ("English + Português (Portugal)").
        var translated = kit.on('translation_enabled') ? kit.chosen('#translation_language_code') : '';
        return kit.join([zone, kit.chosen('#language_code') + (translated ? ' + ' + translated : '')]);
    });
    // In the words the settings page uses ("12-hour"), the zone by its city as the tab says it,
    // and the first day of the week only when it is not the usual Sunday.
    kit.summary('details:localization', function() {
        var translated = kit.on('translation_enabled') ? kit.chosen('#translation_language_code') : '';
        var weekStart = kit.value('#first_day_of_week') && kit.value('#first_day_of_week') !== '0' ? words.week_starts.replace(':day', kit.chosen('#first_day_of_week')) : '';
        return kit.join([
            kit.chosen('#language_code') + (translated ? ' + ' + translated : ''),
            kit.value('#timezone').split('/').pop().replace(/_/g, ' '),
            kit.on('use_24_hour_time') ? words.hours_24 : words.hours_12,
            weekStart,
        ]);
    });
    // The glossary's terms, by name (a count would need a plural in every language).
    kit.summary('details:glossary', function() {
        return list(values('#glossary-items input[name$="[term]"]'));
    });
    // The message's first line as it reads, without its Markdown; off (or not on Pro, where the
    // page does not show it) says so.
    kit.summary('details:announcement', function() {
        if (! words.banner_is_pro || ! kit.on('banner_enabled')) {
            return { text: words.off, empty: true };
        }
        var message = announcementText();
        return message ? message.slice(0, 80) : words.on;
    });
    kit.summary('details:contact', function() {
        var phone = byId('role_phone') ? String(byId('role_phone').value || '').trim() : '';
        return kit.join([kit.value('#email'), phone, kit.value('#website').replace(/^https?:\/\//, '')]) || { text: words.none, empty: true };
    });

    // Address
    // Written the way an address is, with a comma; without one, the map and the guest page have
    // nothing to place the venue by, so it asks.
    kit.summary('section-address', function() {
        var parts = [kit.value('#address1'), kit.value('#city')].filter(Boolean);
        return parts.length ? parts.join(', ') : { text: words.prompt_address, empty: true };
    });

    // Style. A part that is "none" is left out, so a row never reads "Banner · None". The chip
    // beside two of the lines (the picture, the gradient) is asked of the tab's islands, which
    // know the addresses; without them the line is words alone.
    function styleChip(kind) {
        return window.StyleStudio && window.StyleStudio[kind] ? window.StyleStudio[kind]() : '';
    }
    function backgroundSummary() {
        var type = kit.radio('background');
        var text = radioLabel('background');
        if (type === 'aurora') {
            text = kit.join([text, kit.chosen('#aurora_palette'), kit.on('aurora_motion') ? '' : words.aurora_still]);
        } else if (type === 'gradient') {
            text = kit.join([text, kit.chosen('#background_colors')]);
        } else if (type === 'image') {
            text = kit.join([text, kit.chosen('#background_image')]);
        } else {
            text = kit.join([text, kit.value('#background_color').toUpperCase()]);
        }
        return { text: text, chip: styleChip('backgroundChip') };
    }
    // The background first, named as one ("Image" alone said nothing): it is most of what a
    // visitor sees. Then the header and the font only where they are not the defaults (Banner,
    // Roboto); at 1280 the line holds some 25 characters.
    kit.summary('section-style', function() {
        var background = radioLabel('background');
        return kit.join([
            background ? words.background + ': ' + background : '',
            kit.radio('header_style') && kit.radio('header_style') !== 'banner' ? radioLabel('header_style') : '',
            kit.value('#font_family') && kit.value('#font_family') !== 'Roboto' ? kit.chosen('#font_family') : '',
        ]);
    });
    kit.summary('style:advanced', function() {
        if (kit.radio('header_style') !== 'banner') {
            return { text: radioLabel('header_style'), chip: '' };
        }
        return {
            text: kit.join([radioLabel('header_style'), kit.value('#header_image') === 'none' ? '' : kit.chosen('#header_image')]),
            chip: styleChip('headerChip'),
        };
    });
    kit.summary('style:background', backgroundSummary);
    // The animation is named under Calendar too: it plays on a phone, and whenever a visitor
    // switches to the list.
    kit.summary('style:animation', function() {
        return kit.join([radioLabel('event_layout'), kit.on('hide_past_events') ? words.past_events_hidden : '', kit.on('show_next_event') ? '' : words.next_event_hidden, kit.radio('list_animation') === 'none' ? '' : radioLabel('list_animation')]);
    });
    kit.summary('style:css', function() {
        var css = document.querySelector('#custom_css, #custom_css_stored');
        var first = css ? String(css.value || '').trim().split('\n')[0].trim().slice(0, 60) : '';
        return first ? { text: first } : { text: words.none, empty: true };
    });
    // The islands start after this script has run; once they have, the lines are drawn again so
    // the chips are there.
    document.addEventListener('style:ready', function() { kit.refresh(); });

    // Page content. Names where there are names; the photos are counted with the plural the
    // event form uses ("12 photos").
    function galleryCount() {
        var editor = byId('gallery-editor-app');
        var tiles = all('#gallery-editor-app .es-gallery-tile').length;
        return editor && editor.dataset.mounted ? tiles : (tiles || words.gallery_count);
    }
    kit.summary('page:videos', function() {
        // By name, at most three: a count would need a plural in every language, and a phone
        // shows a row's whole line.
        var names = jsonNames('youtube_links');
        if (! names.length) {
            return { text: words.none, empty: true };
        }
        return names.slice(0, 3).join(', ') + (names.length > 3 ? ', …' : '');
    });
    kit.summary('page:gallery', function() {
        // Locked: the plain state, not an invitation to add photos the plan does not allow.
        if (! byId('gallery-editor-app')) {
            return { text: words.none, empty: true };
        }
        var count = galleryCount();
        // Photos kept from a lapsed plan are not on the page: that is what to say.
        if (words.gallery_mode === 'downgraded' && count) {
            return { text: words.gallery_hidden, warn: true };
        }
        if (! count) {
            return { text: words.gallery_prompt, empty: true };
        }
        return count === 1 ? words.gallery_one : words.gallery_many.replace(':count', count);
    });
    // The tab names what the public page shows, in the order of its rows, and nothing it merely
    // could: the list of everything the tab holds read exactly like a list of what was on.
    kit.summary('section-page', function() {
        var photos = byId('gallery-editor-app') ? galleryCount() : 0;
        // Photos kept from a lapsed plan are not on the page; that is the thing to say.
        if (words.gallery_mode === 'downgraded' && photos) {
            return { text: words.gallery_hidden, warn: true };
        }
        var shown = [
            jsonNames('social_links').length ? words.social_links : '',
            jsonNames('youtube_links').length ? words.videos : '',
            photos ? words.gallery : '',
            // Stored sponsors stay on the page on any plan, so they are named on any plan.
            sponsorCount() && sponsorsShown() ? words.sponsors : '',
            byId('page-tab-map') && kit.on('show_venues_map') ? words.venue_map : '',
            byId('page-tab-accommodation') && kit.on('stay22_enabled') ? words.accommodation : '',
        ].filter(Boolean);
        return shown.length ? shown.join(', ') : { text: words.nothing_added, empty: true };
    });

    // Customize
    function subscheduleNames() {
        return values('#group-items input[name$="[name]"]');
    }
    function fieldNames() {
        return values('#event-custom-fields-container input[name$="[name]"]');
    }
    function categoryNames() {
        return values('#event-categories-container input[name$="[name]"]');
    }
    function labelValues() {
        return values('#custom-labels-list input[name$="[value]"]');
    }
    kit.summary('customize:subschedules', function() { return list(subscheduleNames()); });
    kit.summary('customize:custom-fields', function() { return list(fieldNames()); });
    // The twelve a schedule starts with, untouched, are said as that: listed, they filled four lines
    // of a phone with names nobody chose.
    var defaultCategoryNames = (function() {
        var box = byId('event-categories-container');
        try {
            return JSON.parse((box && box.dataset.defaultCategories) || '[]').map(function(category) { return String(category.name); }).sort();
        } catch (e) {
            return [];
        }
    })();
    function categoriesUntouched(names) {
        var sorted = names.slice().sort();
        return defaultCategoryNames.length > 0 && sorted.length === defaultCategoryNames.length
            && sorted.every(function(name, index) { return name === defaultCategoryNames[index]; });
    }
    kit.summary('customize:categories', function() {
        var names = categoryNames();
        return categoriesUntouched(names)
            ? RoleEditConfig.defaultCategoriesSummary.replace('__N__', names.length)
            : list(names);
    });
    kit.summary('customize:custom-labels', function() { return list(labelValues()); });
    // What has been made the schedule's own, counted ("Sub-schedules: 2", no plural needed); the
    // rows name them. Names here mixed with row names read as one list. The categories a schedule
    // starts with are not a change.
    kit.summary('section-subschedules', function() {
        var categories = categoryNames();
        // Null is "not changed"; every default category removed is a change, and counts as 0.
        var counted = [
            [words.subschedules, subscheduleNames().length || null],
            [words.custom_fields, fieldNames().length || null],
            [words.categories, ! byId('event-categories-container') || categoriesUntouched(categories) ? null : categories.length],
            [words.custom_labels, labelValues().length || null],
        ].filter(function(pair) { return pair[1] !== null; }).map(function(pair) { return pair[0] + ': ' + pair[1]; });
        return counted.length ? kit.join(counted) : { text: words.defaults, empty: true };
    });

    // Settings
    // What the tab holds, not the address again: that is under the page's title. The one setting
    // here that changes what happens is what a new event starts as, so it is said when it is not
    // the usual Public.
    kit.summary('section-settings', function() {
        var visibility = kit.value('#default_event_visibility');
        if (visibility && visibility !== 'public') {
            return words.new_events + ': ' + kit.chosen('#default_event_visibility');
        }
        return { text: words.settings_holds, empty: true };
    });
    // What is on, each only where its control is on the page; the network only when the schedule
    // is listed on it ("Not listed" and "Not decided yet" are its off states).
    kit.summary('settings:advanced', function() {
        var on = [
            kit.on('show_accessibility_widget') ? words.accessibility_widget : '',
            kit.on('promotions_opt_out') ? words.promotions_hidden : '',
            kit.value('#federation_enabled') === '1' ? words.on_network : '',
        ].filter(Boolean);
        return on.length ? on.join(', ') : { text: words.all_off, empty: true };
    });
    // What a new event starts as: its visibility, its category when it has one, and that it is
    // given no performers when that switch is off.
    kit.summary('settings:events', function() {
        var category = kit.value('#default_category_id') ? kit.chosen('#default_category_id') : '';
        var performersOff = byId('add_performers') && ! kit.on('add_performers') ? words.performers_off : '';
        return kit.join([kit.chosen('#default_event_visibility'), category, performersOff]);
    });

    // Tickets
    // The presets by name, the default marked, as the island draws them; the server's words until
    // it has (TicketPresetsEditor.vue mounts on the list).
    function presetNames() {
        var host = byId('ticket-preset-items');
        if (! host) {
            return [];
        }
        if (! host.dataset.mounted) {
            return host.dataset.summary ? [host.dataset.summary] : [];
        }
        return Array.prototype.map.call(host.querySelectorAll(':scope > [data-list-row]'), function(row) {
            var named = row.querySelector('[data-row-name]');
            var name = named ? named.textContent.replace(/\s+/g, ' ').trim() : '';
            return name && row.querySelector('.event-chip') ? name + ' (' + words.preset_default + ')' : name;
        }).filter(Boolean);
    }
    kit.summary('tickets:presets', function() {
        var host = byId('ticket-preset-items');
        if (! host) {
            return '';
        }
        var names = presetNames();
        if (! names.length) {
            return { text: words.none, empty: true };
        }
        if (! host.dataset.mounted) {
            return names[0];
        }
        // The owner's toggle as it stands; anyone else has no toggle, and reads what is saved.
        var team = byId('ticket_presets_team');
        var teamOn = team ? team.checked : host.dataset.teamOn === '1';
        return names.join(', ') + (teamOn ? ' · ' + words.preset_team : '');
    });
    // MoneyUtils::format() in the browser, as the event form has it: the currency's decimals, a
    // ',' between thousands, a whole amount without '.00', the symbol in front or the code after.
    function formatMoney(amount, currency) {
        var rules = words.money;
        var code = String(currency || 'USD').toUpperCase();
        var decimals = rules.zero_decimal.indexOf(code) === -1 ? 2 : 0;
        var parts = (parseFloat(amount) || 0).toFixed(decimals).split('.');
        var number = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (parts[1] && parts[1] !== '00' ? '.' + parts[1] : '');
        return rules.symbols[code] ? rules.symbols[code] + number : number + ' ' + (rules.codes[code] || code);
    }
    // The amounts in the currency chosen for them: "25, 50" did not say whose money.
    kit.summary('tickets:gift-cards', function() {
        if (! kit.on('gift_cards_enabled')) {
            return { text: words.off, empty: true };
        }
        var currency = kit.value('#gift_card_currency_code');
        var amounts = values('input[name="gift_card_amounts[]"]').map(function(amount) { return formatMoney(amount, currency); });
        return kit.join([words.on, amounts.join(', ')]);
    });
    // The presets by name alone (the row marks the default and the team switch), then gift cards
    // after a dot, so a feature is not read as one more preset. Nothing: a quiet state, since a
    // schedule that never sells is not asked to.
    function presetPlainNames() {
        var host = byId('ticket-preset-items');
        if (! host) {
            return [];
        }
        if (! host.dataset.mounted) {
            return host.dataset.names ? [host.dataset.names] : [];
        }
        return Array.prototype.map.call(host.querySelectorAll(':scope > [data-list-row] [data-row-name]'), function(named) {
            return named.textContent.replace(/\s+/g, ' ').trim();
        }).filter(Boolean);
    }
    kit.summary('section-tickets', function() {
        var names = presetPlainNames();
        // Reminders are left out: on a paying schedule they are on by default, so naming them would
        // take every tab's quiet "Not set up" away. Their row says what they do.
        var held = kit.join([names.join(', '), kit.on('gift_cards_enabled') ? words.gift_cards : '']);
        return held || { text: words.not_set_up, empty: true };
    });
    // On and when ("1 day before"), or Off: the select's own label says the when.
    kit.summary('tickets:reminders', function() {
        if (! kit.on('ticket_reminders_enabled')) {
            return { text: words.off, empty: true };
        }
        var select = byId('ticket_reminders_hours');
        return select && select.selectedIndex >= 0 ? select.options[select.selectedIndex].text : words.reminders;
    });
    // Whether the calendar entries carry text of the schedule's own, then the two feeds, which a
    // saved schedule always has. Its field names read as a list of things switched on.
    kit.summary('integration:advanced', function() {
        var custom = kit.value('#calendar_description_template') !== '';
        return {
            text: kit.join([custom ? words.custom_text : words.default_text, byId('ical_feed_url') ? 'iCal, RSS' : '']),
            empty: ! custom,
        };
    });
    // The shared address's switches repeat the owner's names, so each name is said once.
    kit.summary('settings:notifications', function() {
        var pane = byId('settings-tab-notifications');
        if (! pane) {
            return '';
        }
        var boxes = all('input[type="checkbox"]', pane);
        if (boxes.length && boxes.every(function(box) { return box.checked; })) {
            return words.all_on;
        }
        var names = onLabels(pane).filter(function(name, index, names) { return names.indexOf(name) === index; });
        return names.length ? names.join(', ') : { text: words.all_off, empty: true };
    });

    // Engagement
    function fanContent() {
        return [
            kit.on('fan_comments_enabled') ? words.comments : '',
            kit.on('fan_photos_enabled') ? words.photos : '',
            kit.on('fan_videos_enabled') ? words.videos_label : '',
        ].filter(Boolean);
    }
    // The list is drawn only on a plan that can edit it; a schedule whose plan lapsed still has
    // its stored sponsors on its pages, so the row counts those.
    function sponsorCount() {
        return byId('sponsors-list') ? all('#sponsors-list .sponsor-item').length : RoleEditConfig.storedSponsorCount;
    }
    // Off dims the list and says so beside the switch: the sponsors are kept, only not shown.
    function sponsorsShown() {
        var toggle = document.querySelector('input[type="checkbox"][name="show_sponsors"]');

        return ! toggle || toggle.checked;
    }
    function syncSponsorsShown() {
        var note = byId('sponsors-hidden-note');
        var list = byId('sponsors-list');

        if (note) { note.hidden = sponsorsShown(); }
        if (list) { list.classList.toggle('opacity-50', ! sponsorsShown()); }
    }
    document.addEventListener('change', function (e) {
        if (e.target && e.target.name === 'show_sponsors') { syncSponsorsShown(); }
    });
    syncSponsorsShown();

    // "Open the map on arrival" and the list of venues are about a map that is switched on.
    function syncVenueMapRows() {
        var on = kit.on('show_venues_map');
        ['venues-map-open-row', 'venue-map-venues'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) { el.hidden = ! on; }
        });
    }
    document.addEventListener('change', function(e) {
        if (e.target && e.target.name === 'show_venues_map') { syncVenueMapRows(); }
    });
    // Once at load too: a browser that restores a form on reload ticks the switch without
    // saying so, and "Open the map on arrival" stayed hidden under a switch that was on.
    syncVenueMapRows();
    // A row of one switch says On or Off, the words beside the tab's "All off".
    kit.summary('engagement:requests', function() {
        if (! kit.on('accept_requests')) {
            return { text: words.off, empty: true };
        }
        return kit.join([words.on, kit.on('require_approval') ? words.approval_required : '']);
    });
    kit.summary('engagement:fan_content', function() {
        var kinds = fanContent();
        return kinds.length ? kinds.join(', ') : { text: words.all_off, empty: true };
    });
    kit.summary('engagement:feedback', function() {
        if (! kit.on('feedback_enabled')) {
            return { text: words.off, empty: true };
        }
        return kit.join([words.on, kit.chosen('#feedback_delay_hours')]);
    });
    kit.summary('engagement:carpool', function() {
        return kit.on('carpool_enabled') ? words.on : { text: words.off, empty: true };
    });
    // By name, from each card's own data (a name is optional, and a card added on the page has no
    // name element); a list with no names is counted. A plan without the editor shows the stored
    // sponsors on the page, so they are counted from the server's number.
    kit.summary('page:sponsors', function() {
        var count = sponsorCount();
        if (! count) {
            return { text: words.none, empty: true };
        }
        var names = all('#sponsors-list .sponsor-item').map(function(item) {
            try {
                return String(JSON.parse(item.dataset.sponsor || '{}').name || '').trim();
            } catch (e) {
                return '';
            }
        }).filter(Boolean);
        var said = names.length ? names.join(', ') : words.sponsors + ': ' + count;
        return sponsorsShown() ? said : kit.join([said, words.sponsors_hidden]);
    });
    kit.summary('page:map', function() {
        if (! kit.on('show_venues_map')) {
            return { text: words.off, empty: true };
        }
        return kit.on('venues_map_open') ? kit.join([words.on, words.venue_map_starts_open]) : words.on;
    });
    kit.summary('page:accommodation', function() {
        return kit.on('stay22_enabled') ? words.on : { text: words.off, empty: true };
    });
    // The two places a visitor leaves an address, by short names (the switches' labels are in
    // Title Case and long).
    kit.summary('engagement:mailing-list', function() {
        var on = [
            kit.on('show_subscribe_panel') ? words.signup_panel : '',
            kit.on('show_event_interest') ? words.notify_card : '',
        ].filter(Boolean);
        return on.length ? on.join(', ') : { text: words.all_off, empty: true };
    });
    kit.summary('section-engagement', function() {
        var on = [
            kit.on('accept_requests') ? words.requests : '',
            kit.on('show_subscribe_panel') || kit.on('show_event_interest') ? words.mailing_list : '',
            fanContent().length ? words.fan_content : '',
            kit.on('feedback_enabled') ? words.feedback : '',
            kit.on('carpool_enabled') ? words.carpool : '',
        ].filter(Boolean);
        return on.length ? on.join(', ') : { text: words.all_off, empty: true };
    });

    // Sources, auto import. Pulling events in is a curator's main job, so an empty list asks.
    kit.summary('section-sources', function() {
        var names = values('#source-schedule-items input[type="text"]');
        return names.length ? names.join(', ') : { text: words.prompt_sources, empty: true };
    });
    function autoImports() {
        // By prefix: a row added on the page is named import_urls[new_0], not import_urls[].
        var urls = values('input[name^="import_urls["]').map(function(url) { return url.replace(/^https?:\/\//, ''); });
        return urls.concat(values('input[name^="import_cities["]'));
    }
    kit.summary('integration:auto-import', function() {
        return autoImports().join(', ') || { text: words.none, empty: true };
    });

    // Integrations
    // Which way events go, with the schedule named, since the row's title is the calendar:
    // "To Google Calendar" beside "Google Calendar" said it twice. Read from the radios where they
    // are on the page (the owner with a connected account, and CalDAV for everyone); elsewhere the
    // saved direction, which the server leaves empty for an owner whose account is not connected.
    function syncing(name, calendar, saved) {
        var radios = document.querySelector('input[type="radio"][name="' + name + '"]');
        var direction = radios ? kit.radio(name) : saved;
        if (direction === 'to') {
            return words.sync_to.replace(':calendar', calendar);
        }
        if (direction === 'from') {
            return words.sync_from.replace(':calendar', calendar);
        }
        if (direction === 'both') {
            return words.sync_both;
        }
        return { text: radios ? words.sync_off : words.not_connected, empty: true };
    }
    // The address buyers see the mail come from; with no server of the schedule's own, mail still
    // goes out, from the default sender.
    kit.summary('integration:email', function() {
        if (words.email_failing) {
            return { text: words.email_failing, warn: true };
        }
        return kit.value('input[name="email_settings[from_address]"]') || kit.value('input[name="email_settings[host]"]')
            || { text: words.default_sender, empty: true };
    });
    kit.summary('integration:google', function() {
        return syncing('sync_direction', 'Google', words.google_direction);
    });
    kit.summary('integration:microsoft', function() {
        return syncing('microsoft_sync_direction', 'Outlook', words.microsoft_direction);
    });
    kit.summary('integration:caldav', function() {
        return words.caldav_connected ? syncing('caldav_sync_direction', 'CalDAV', '') : { text: words.not_connected, empty: true };
    });
    kit.summary('section-integrations', function() {
        var on = [
            ! words.email_failing && kit.value('input[name="email_settings[host]"]') ? words.email : '',
            words.google_connected ? 'Google' : '',
            words.microsoft_connected ? 'Outlook' : '',
            words.caldav_connected ? 'CalDAV' : '',
            byId('integration-tab-auto-import') && autoImports().length ? words.auto_import : '',
            words.has_feeds ? words.feeds : '',
        ].filter(Boolean);
        if (words.email_failing) {
            return { text: words.email_failing, warn: true };
        }
        // The account's Integrations tab says it the same way.
        return on.length ? on.join(', ') : { text: words.none_connected, empty: true };
    });

    // Gift cards: what a gift card needs is shown once the switch is on.
    var giftSwitch = document.querySelector('input[type="checkbox"][name="gift_cards_enabled"]');
    var giftDetails = byId('gift-card-details');
    if (giftSwitch && giftDetails) {
        giftSwitch.addEventListener('change', function() {
            giftDetails.hidden = ! giftSwitch.checked;
        });
    }

    // Sponsors: an empty list says so, the form opens from its link (and from a sponsor's Edit)
    // and closes once it has done its work, and the background shows once there is a sponsor.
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

    kit.refresh();
    // The Style tab's pickers are islands laid over fields that are out of sight while they run
    // (class st-js on the tab). If the islands have not started a few seconds after the page
    // has loaded (a build that failed, a blocked script), the fields come back: the tab is then
    // today's dropdowns, and still saves.
    window.addEventListener('load', function() {
        setTimeout(function() {
            var styleTab = document.getElementById('section-style');
            if (styleTab && ! window.StyleStudio) {
                styleTab.classList.remove('st-js');
            }
        }, 5000);
    });
    // Not the controls that belong to another form and only sit inside this one's markup (the
    // merge target): choosing one is not a change to the schedule.
    kit.track(form, { ignore: '[form]:not([form="edit-form"])' });

    // The lists whose rows are added, removed and dragged by buttons, which fire no input event.
    // Each is watched: a change marks its tab, and a row that was there when the page loaded and
    // is gone now is something Save will remove, which the bar says before it happens.
    var lists = [
        ['section-subschedules', '#group-items'],
        ['section-subschedules', '#event-custom-fields-container'],
        ['section-subschedules', '#event-categories-container'],
        ['section-subschedules', '#custom-labels-list'],
        ['section-page', '#sponsors-list'],
        ['section-engagement', '#approved-subdomains-items'],
        ['section-sources', '#source-schedule-items'],
        ['section-details', '#glossary-items'],
        ['section-tickets', '#gift-card-amounts-items'],
        ['section-tickets', '#ticket-preset-items'],
        ['section-integrations', '#import-url-items'],
        ['section-integrations', '#import-city-items'],
        ['section-page', '#links-tab-youtube_videos'],
        ['section-page', '#links-tab-social_links'],
    ].map(function(entry) {
        var element = document.querySelector(entry[1]);
        return element ? { section: entry[0], element: element, saved: [] } : null;
    }).filter(Boolean);

    // By name where the row had one when the page loaded ("Main stage"), by its tab where it
    // did not.
    function removals() {
        var sections = [];
        var items = [];
        lists.forEach(function(entry) {
            entry.saved.forEach(function(saved) {
                if (saved.row.isConnected) {
                    return;
                }
                if (! sections.includes(entry.section)) {
                    sections.push(entry.section);
                }
                items.push({ section: entry.section, name: saved.name });
            });
        });
        document.dispatchEvent(new CustomEvent('formkit:removes', { detail: { sections: sections, items: items } }));
    }

    function rowName(row) {
        var named = row.querySelector('[data-row-name], input[type="text"], input[type="url"], input[type="number"]');
        var text = named ? (named.value !== undefined && named.value !== '' ? named.value : named.textContent) : '';
        return String(text || '').replace(/\s+/g, ' ').trim().slice(0, 60);
    }

    window.addEventListener('load', function() {
        // After the page's own setup (pickers mounting, lists being drawn), which is not a change.
        setTimeout(function() {
            lists.forEach(function(entry) {
                var watch = function() {
                    // The two link lists are redrawn whole on every change, so a redraw is not a removal.
                    var linkList = entry.element.classList.contains('links-tab-content');
                    entry.saved = linkList ? [] : Array.prototype.slice.call(entry.element.children).map(function(row) {
                        return { row: row, name: rowName(row) };
                    });
                    new MutationObserver(function() {
                        kit.markDirty(entry.section);
                        if (window._markFormDirty) { window._markFormDirty(); }
                        kit.refresh();
                        removals();
                    }).observe(entry.element, { childList: true, subtree: linkList });
                };
                // A list a Vue island draws (data-island, Tickets > Ticket presets) is counted once
                // it has drawn its rows: drawn late, they read as a change nobody made, and a row
                // removed later was never in the snapshot to be announced.
                if (entry.element.hasAttribute('data-island') && ! entry.element.dataset.mounted) {
                    entry.element.addEventListener('island:mounted', watch, { once: true });
                } else {
                    watch();
                }
            });
            kit.arm();
        }, 600);
    });

    // The note under the address: emptied before either address button does its work.
    document.addEventListener('click', function(event) {
        var note = byId('address_note');
        if (note && event.target.closest && event.target.closest('#view_map_button, #validate_button, #accept_button')) {
            note.textContent = '';
        }
    }, true);

    // The public address under the title.
    var copyLink = byId('copy-schedule-link-btn');
    if (copyLink) {
        copyLink.addEventListener('click', function() {
            var label = copyLink.textContent;
            navigator.clipboard.writeText(copyLink.getAttribute('data-copy-text')).then(function() {
                copyLink.textContent = copyLink.getAttribute('data-copied');
                setTimeout(function() { copyLink.textContent = label; }, 2000);
            }).catch(function() {});
        });
    }
});

// CalDAV integration functions
document.addEventListener('DOMContentLoaded', function() {
    const caldavTestBtn = document.getElementById('caldav-test-btn');
    const caldavConnectBtn = document.getElementById('caldav-connect-btn');
    const caldavDisconnectBtn = document.getElementById('caldav-disconnect-btn');
    const caldavTestResult = document.getElementById('caldav-test-result');
    const caldavCalendarContainer = document.getElementById('caldav-calendar-select-container');
    const caldavSyncDirectionContainer = document.getElementById('caldav-sync-direction-container');
    const caldavConnectContainer = document.getElementById('caldav-connect-container');
    const caldavCalendarSelect = document.getElementById('caldav_calendar_url');

    const caldavSubdomain = RoleEditConfig.caldavSubdomain;

    // Test Connection
    if (caldavTestBtn) {
        caldavTestBtn.addEventListener('click', function() {
            const serverUrl = document.getElementById('caldav_server_url').value.trim();
            const username = document.getElementById('caldav_username').value.trim();
            const password = document.getElementById('caldav_password').value.trim();

            if (!serverUrl || !username || !password) {
                showCaldavResult(RoleEditConfig.t.fill_all_fields_u, 'error');
                return;
            }

            if (!serverUrl.startsWith('https://')) {
                showCaldavResult(RoleEditConfig.t.caldav_https_required_u, 'error');
                return;
            }

            caldavTestBtn.disabled = true;
            caldavTestBtn.textContent = RoleEditConfig.t.testing_u;

            fetch(RoleEditConfig.caldavTestConnectionUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    server_url: serverUrl,
                    username: username,
                    password: password
                }),
            })
            .then(response => {
                if (!response.ok) throw new Error('Request failed');
                return response.json();
            })
            .then(data => {
                caldavTestBtn.disabled = false;
                caldavTestBtn.textContent = RoleEditConfig.t.test_connection_u;

                if (data.success) {
                    showCaldavResult(RoleEditConfig.t.connection_successful_u, 'success');
                    // Discover calendars
                    discoverCaldavCalendars(serverUrl, username, password);
                } else {
                    showCaldavResult(data.message || RoleEditConfig.t.connection_failed_u, 'error');
                }
            })
            .catch(error => {
                caldavTestBtn.disabled = false;
                caldavTestBtn.textContent = RoleEditConfig.t.test_connection_u;
                showCaldavResult(RoleEditConfig.t.connection_failed_u + ': ' + error.message, 'error');
            });
        });
    }

    // Discover Calendars
    function discoverCaldavCalendars(serverUrl, username, password) {
        fetch(RoleEditConfig.caldavDiscoverCalendarsUrl, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                server_url: serverUrl,
                username: username,
                password: password
            }),
        })
        .then(response => {
            if (!response.ok) throw new Error('Request failed');
            return response.json();
        })
        .then(data => {
            if (data.success && data.calendars && data.calendars.length > 0) {
                // Populate calendar select
                caldavCalendarSelect.innerHTML = '<option value="">' + RoleEditConfig.t.select_a_calendar_u + '</option>';
                data.calendars.forEach(calendar => {
                    const option = document.createElement('option');
                    option.value = calendar.url;
                    option.textContent = calendar.name;
                    caldavCalendarSelect.appendChild(option);
                });

                // Show calendar selection and sync direction
                caldavCalendarContainer.classList.remove('hidden');
                caldavSyncDirectionContainer.classList.remove('hidden');
                caldavConnectContainer.classList.remove('hidden');
            } else {
                showCaldavResult(RoleEditConfig.t.no_calendars_found_u, 'error');
            }
        })
        .catch(error => {
            showCaldavResult(RoleEditConfig.t.error_discovering_calendars_u + ': ' + error.message, 'error');
        });
    }

    // Connect
    if (caldavConnectBtn) {
        caldavConnectBtn.addEventListener('click', function() {
            if (!caldavSubdomain) {
                showCaldavResult(RoleEditConfig.t.save_schedule_first_u, 'error');
                return;
            }

            const serverUrl = document.getElementById('caldav_server_url').value.trim();
            const username = document.getElementById('caldav_username').value.trim();
            const password = document.getElementById('caldav_password').value.trim();
            const calendarUrl = caldavCalendarSelect.value;
            const syncDirection = document.querySelector('input[name="caldav_sync_direction_new"]:checked')?.value || 'to';

            if (!calendarUrl) {
                showCaldavResult(RoleEditConfig.t.select_a_calendar_u, 'error');
                return;
            }

            caldavConnectBtn.disabled = true;
            caldavConnectBtn.textContent = RoleEditConfig.t.connecting_u;

            fetch(RoleEditConfig.caldavSettingsUrl + caldavSubdomain, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    server_url: serverUrl,
                    username: username,
                    password: password,
                    calendar_url: calendarUrl,
                    sync_direction: syncDirection
                }),
            })
            .then(response => {
                if (!response.ok) throw new Error('Request failed');
                return response.json();
            })
            .then(data => {
                caldavConnectBtn.disabled = false;
                caldavConnectBtn.textContent = RoleEditConfig.t.connect_u;

                if (data.success) {
                    showCaldavResult(data.message || RoleEditConfig.t.caldav_settings_saved_u, 'success');
                    // Reload page to show connected state
                    setTimeout(() => window.location.reload(), 1500);
                } else {
                    showCaldavResult(data.message || RoleEditConfig.t.failed_to_save_settings_u, 'error');
                }
            })
            .catch(error => {
                caldavConnectBtn.disabled = false;
                caldavConnectBtn.textContent = RoleEditConfig.t.connect_u;
                showCaldavResult(RoleEditConfig.t.failed_to_save_settings_u + ': ' + error.message, 'error');
            });
        });
    }

    // Handle sync direction changes when already connected
    const caldavSyncDirectionRadios = document.querySelectorAll('input[name="caldav_sync_direction"]');
    if (caldavSyncDirectionRadios.length > 0 && caldavSubdomain) {
        caldavSyncDirectionRadios.forEach(function(radio) {
            radio.addEventListener('change', function() {
                const syncDirection = this.value;

                fetch(RoleEditConfig.caldavSyncDirectionUrl + caldavSubdomain, {
                    method: 'PATCH',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        sync_direction: syncDirection
                    }),
                })
                .then(response => {
                    if (!response.ok) throw new Error('Request failed');
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        // Show brief success feedback
                        showCaldavResult(data.message || RoleEditConfig.t.sync_direction_updated_u, 'success');
                        setTimeout(() => {
                            if (caldavTestResult) {
                                caldavTestResult.classList.add('hidden');
                            }
                        }, 2000);
                    } else {
                        showCaldavResult(data.message || RoleEditConfig.t.failed_to_save_settings_u, 'error');
                    }
                })
                .catch(error => {
                    showCaldavResult(RoleEditConfig.t.failed_to_save_settings_u + ': ' + error.message, 'error');
                });
            });
        });
    }

    // Disconnect
    if (caldavDisconnectBtn) {
        caldavDisconnectBtn.addEventListener('click', function() {
            if (!caldavSubdomain) return;

            if (!confirm(RoleEditConfig.t.confirm_disconnect_caldav_u)) {
                return;
            }

            caldavDisconnectBtn.disabled = true;
            caldavDisconnectBtn.textContent = RoleEditConfig.t.disconnecting_u;

            fetch(RoleEditConfig.caldavDisconnectUrl + caldavSubdomain, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                },
            })
            .then(response => {
                if (!response.ok) throw new Error('Request failed');
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    // Reload page to show disconnected state
                    window.location.reload();
                } else {
                    caldavDisconnectBtn.disabled = false;
                    caldavDisconnectBtn.textContent = RoleEditConfig.t.disconnect_u;
                    alert(data.message || RoleEditConfig.t.failed_to_disconnect_u);
                }
            })
            .catch(error => {
                caldavDisconnectBtn.disabled = false;
                caldavDisconnectBtn.textContent = RoleEditConfig.t.disconnect_u;
                alert(RoleEditConfig.t.failed_to_disconnect_u + ': ' + error.message);
            });
        });
    }

    function showCaldavResult(message, type = 'success') {
        if (!caldavTestResult) return;

        if (type === 'error') {
            caldavTestResult.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
        } else {
            caldavTestResult.className = 'mt-2 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg text-sm text-green-800 dark:text-green-200';
        }
        caldavTestResult.textContent = message;
        caldavTestResult.classList.remove('hidden');
    }
});

// Event Custom Fields Management
let eventCustomFieldCounter = RoleEditConfig.eventCustomFieldCounter;
// Track used indices for stable custom field variables
let usedEventFieldIndices = RoleEditConfig.usedEventFieldIndices;
const aiPromptExamples = RoleEditConfig.aiPromptExamples;
const aiPromptEgPrefix = RoleEditConfig.t.eg;
const eventFieldRegexPresets = RoleEditConfig.eventFieldRegexPresets;
const eventFieldRegexMatchText = RoleEditConfig.t.field_regex_matches;
const eventFieldRegexNoMatchText = RoleEditConfig.t.field_regex_does_not_match;
const eventFieldRegexInvalidText = RoleEditConfig.t.field_regex_invalid;

function getRandomAiPromptPlaceholder() {
    const usedPlaceholders = [];
    document.querySelectorAll('.ai-prompt-textarea').forEach(function(textarea) {
        if (textarea.placeholder) {
            usedPlaceholders.push(textarea.placeholder);
        }
    });
    const available = aiPromptExamples.filter(function(example) {
        return !usedPlaceholders.some(function(used) { return used.includes(example); });
    });
    const pool = available.length > 0 ? available : aiPromptExamples;
    const picked = pool[Math.floor(Math.random() * pool.length)];
    return aiPromptEgPrefix + ' ' + picked;
}

document.querySelectorAll('.ai-prompt-textarea').forEach(function(textarea) {
    if (!textarea.placeholder) {
        textarea.placeholder = getRandomAiPromptPlaceholder();
    }
});

function getNextAvailableFieldIndex() {
    for (let i = 1; i <= 10; i++) {
        if (!usedEventFieldIndices.includes(i)) {
            return i;
        }
    }
    return null;
}

function addEventCustomField() {
    const container = document.getElementById('event-custom-fields-container');
    const currentCount = container.querySelectorAll('.event-custom-field-item').length;

    if (currentCount >= 10) {
        return;
    }

    const fieldKey = 'new_' + eventCustomFieldCounter;
    eventCustomFieldCounter++;

    // Assign next available index
    const fieldIndex = getNextAvailableFieldIndex();
    if (fieldIndex) {
        usedEventFieldIndices.push(fieldIndex);
    }

    const fieldHtml = `
        <div class="mb-4 p-4 border border-gray-200 dark:border-gray-700 rounded-lg event-custom-field-item flex items-start gap-3" data-field-key="${fieldKey}" data-field-index="${fieldIndex || ''}">
            <div class="custom-field-drag-handle cursor-grab text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 flex-shrink-0 mt-1">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M7 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/>
                </svg>
            </div>
            <div class="flex-1 min-w-0">
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">${RoleEditConfig.fieldNameRaw}</label>
                    <input type="text" name="event_custom_fields[${fieldKey}][name]"
                        dir="auto" autocomplete="off"
                        class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" required />
                </div>
                <div>
                    <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">${RoleEditConfig.fieldTypeRaw}</label>
                    <select name="event_custom_fields[${fieldKey}][type]"
                        data-action="toggle-field-options"
                        class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                        <option value="string">${RoleEditConfig.typeStringRaw}</option>
                        <option value="multiline_string">${RoleEditConfig.typeMultilineStringRaw}</option>
                        <option value="switch">${RoleEditConfig.typeSwitchRaw}</option>
                        <option value="date">${RoleEditConfig.typeDateRaw}</option>
                        <option value="dropdown">${RoleEditConfig.typeDropdownRaw}</option>
                        <option value="multiselect">${RoleEditConfig.typeMultiselectRaw}</option>
                    </select>
                </div>
            </div>
            ${RoleEditConfig.customFieldSecondName ? `            <div class="mt-3 sched-field-more" hidden>
                <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">${RoleEditConfig.secondNameLabelHtml}</label>
                <input type="text" name="event_custom_fields[${fieldKey}][name_en]"
                        dir="auto" autocomplete="off"
                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                    placeholder="${RoleEditConfig.autoTranslatedPlaceholderRaw}" />
            </div>
            ` : ``}            <div class="mt-3 event-field-options-container" style="display: none;">
                <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">${RoleEditConfig.fieldOptionsRaw}</label>
                <input type="text" name="event_custom_fields[${fieldKey}][options]"
                        dir="auto" autocomplete="off"
                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                    placeholder="${RoleEditConfig.optionsPlaceholderRaw}" />
            </div>
            
            <div class="sched-field-more" hidden>
            <div class="mt-3 event-field-regex-container" style="">
                <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">${RoleEditConfig.fieldRegexRaw}</label>
                <div class="mt-1 grid grid-cols-1 sm:grid-cols-2 gap-2">
                    
                    <select data-action="custom-field-regex-preset"
                        class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm">
                        <option value="">${RoleEditConfig.fieldRegexPresetRaw}</option>
                    </select>
                    <input type="text" name="event_custom_fields[${fieldKey}][regex]"
                        dir="auto" autocomplete="off"
                        data-action="custom-field-regex-input"
                        class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm font-mono text-sm event-field-regex-input"
                        placeholder="${RoleEditConfig.fieldRegexPlaceholderRaw}" />
                </div>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">${RoleEditConfig.fieldRegexHelpRaw}</p>
                <div class="mt-2 flex items-center gap-2">
                    <input type="text"
                        data-action="custom-field-regex-test"
                        dir="auto" autocomplete="off"
                        class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm event-field-regex-test"
                        placeholder="${RoleEditConfig.fieldRegexTestRaw}" />
                    <span class="event-field-regex-result text-xs whitespace-nowrap" aria-live="polite"></span>
                </div>
                <div class="mt-2">
                    <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">${RoleEditConfig.fieldRegexHintRaw}</label>
                    <input type="text" name="event_custom_fields[${fieldKey}][regex_hint]"
                        dir="auto" autocomplete="off"
                        class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                        placeholder="${RoleEditConfig.fieldRegexHintPlaceholderRaw}" />
                </div>
            </div>
            <div class="mt-3">
                <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">${RoleEditConfig.aiPromptCustomFieldRaw}</label>
                <textarea name="event_custom_fields[${fieldKey}][ai_prompt]"
                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm ai-prompt-textarea"
                    rows="2"
                    maxlength="500"></textarea>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">${RoleEditConfig.aiPromptCustomFieldHelpRaw}</p>
            </div>
            </div>
            <div class="mt-3 flex items-center justify-between gap-4">
                <div class="flex flex-col gap-y-2">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <div class="flex items-center">
                        <input type="checkbox" name="event_custom_fields[${fieldKey}][required]"
                            id="event_field_required_${fieldKey}"
                            value="1"
                            class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                        <label for="event_field_required_${fieldKey}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">${RoleEditConfig.fieldRequiredRaw}</label>
                    </div>
                    <div class="flex items-center" title="${RoleEditConfig.fieldPrivateHelpRaw}">
                        <input type="checkbox" name="event_custom_fields[${fieldKey}][private]"
                            id="event_field_private_${fieldKey}"
                            data-action="custom-field-private-toggle"
                            value="1"
                            class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                        <label for="event_field_private_${fieldKey}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">${RoleEditConfig.fieldPrivateRaw}</label>
                    </div>
                    <div class="flex items-center" title="${RoleEditConfig.fieldShowOnRequestHelpRaw}">
                        
                        <input type="hidden" name="event_custom_fields[${fieldKey}][show_on_request]" value="0">
                        <input type="checkbox" name="event_custom_fields[${fieldKey}][show_on_request]"
                            id="event_field_show_on_request_${fieldKey}"
                            value="1"
                            checked
                            data-action="custom-field-on-request-toggle"
                            class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                        <label for="event_field_show_on_request_${fieldKey}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">${RoleEditConfig.fieldShowOnRequestRaw}</label>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <div class="flex items-center event-field-on-event-container transition-opacity duration-200" title="${RoleEditConfig.fieldShowOnEventHelpHtml}">
                        <input type="checkbox" name="event_custom_fields[${fieldKey}][show_on_event]"
                            id="event_field_show_on_event_${fieldKey}"
                            data-action="custom-field-on-event-toggle"
                            value="1"
                            class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded event-field-on-event-input">
                        <label for="event_field_show_on_event_${fieldKey}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">${RoleEditConfig.fieldShowOnEventHtml}</label>
                    </div>
                    
                    <div class="flex items-center event-field-filter-container transition-opacity duration-200">
                        <input type="hidden" name="event_custom_fields[${fieldKey}][filter]" value="0">
                        <input type="checkbox" name="event_custom_fields[${fieldKey}][filter]"
                            id="event_field_filter_${fieldKey}"
                            data-action="custom-field-filter-toggle"
                            value="1"
                            class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded event-field-filter-input">
                        <label for="event_field_filter_${fieldKey}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">${RoleEditConfig.fieldShowAsFilterHtml}</label>
                    </div>
                    <input type="hidden" name="event_custom_fields[${fieldKey}][index]" value="${fieldIndex || ''}">
                    ${fieldIndex ? `<span class="text-xs text-gray-400 dark:text-gray-500 font-mono">→ {custom_${fieldIndex}}</span>` : ''}
                </div>
                </div>
                <span class="flex flex-shrink-0 items-center gap-4">
                <button type="button" data-action="toggle-field-more" class="event-link" aria-expanded="false">${RoleEditConfig.moreOptionsRaw}</button>
                <button type="button" data-action="remove-custom-field" class="event-link is-danger">
                    ${RoleEditConfig.removeRaw}
                </button>
                </span>
            </div>
            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400 event-field-filter-help" style="display: none;"
                data-help="${RoleEditConfig.fieldShowAsFilterHelpHtml}"
                data-switch-note="${RoleEditConfig.fieldShowOnEventSwitchNoteHtml}"
                data-request-note="${RoleEditConfig.fieldRequestAnswerPublicNoteHtml}"
                data-private-note="${RoleEditConfig.fieldFilterPrivateNoteHtml}"></p>
            </div>
        </div>
    `;

    container.insertAdjacentHTML('beforeend', fieldHtml);
    const newItem = container.querySelector('.event-custom-field-item:last-child');
    const newTextarea = newItem ? newItem.querySelector('.ai-prompt-textarea') : null;
    if (newTextarea) {
        newTextarea.placeholder = getRandomAiPromptPlaceholder();
    }
    const newPresetSelect = newItem ? newItem.querySelector('[data-action="custom-field-regex-preset"]') : null;
    if (newPresetSelect) {
        Object.keys(eventFieldRegexPresets).forEach(function (label) {
            const option = document.createElement('option');
            option.value = eventFieldRegexPresets[label];
            option.textContent = label;
            newPresetSelect.appendChild(option);
        });
    }
    updateEventFieldFilterState(newItem);
    // Show all drag handles when there are 2+ fields
    const fieldItems = container.querySelectorAll('.event-custom-field-item');
    if (fieldItems.length > 1) {
        container.querySelectorAll('.custom-field-drag-handle').forEach(h => h.classList.remove('hidden'));
    }
    updateEventCustomFieldButton();
}

function removeEventCustomField(button) {
    const fieldItem = button.closest('.event-custom-field-item');
    if (fieldItem) {
        // Free up the index when removing a field
        const fieldIndex = parseInt(fieldItem.dataset.fieldIndex);
        if (fieldIndex) {
            usedEventFieldIndices = usedEventFieldIndices.filter(i => i !== fieldIndex);
        }
        fieldItem.remove();
        // Hide drag handles when only 1 field remains
        const container = document.getElementById('event-custom-fields-container');
        if (container.querySelectorAll('.event-custom-field-item').length <= 1) {
            container.querySelectorAll('.custom-field-drag-handle').forEach(h => h.classList.add('hidden'));
        }
        updateEventCustomFieldButton();
    }
}

function toggleEventFieldOptions(selectElement) {
    const fieldItem = selectElement.closest('.event-custom-field-item');
    const optionsContainer = fieldItem.querySelector('.event-field-options-container');
    if (selectElement.value === 'dropdown' || selectElement.value === 'multiselect') {
        optionsContainer.style.display = 'block';
    } else {
        optionsContainer.style.display = 'none';
    }

    // A validation pattern only applies to free text - the other widgets constrain themselves.
    const regexContainer = fieldItem.querySelector('.event-field-regex-container');
    if (regexContainer) {
        const acceptsRegex = selectElement.value === 'string' || selectElement.value === 'multiline_string';
        regexContainer.style.display = acceptsRegex ? 'block' : 'none';
    }

    updateEventFieldFilterState(fieldItem);
}

// "Show as filter": offered for the filterable types only, and until the owner clicks it, it
// follows the type's default (Role::customFieldFilterDefault) - dropdowns and multiselects on,
// text off. A private field is never a filter, so the box is dimmed, but NOT disabled: a disabled
// checkbox does not post, the hidden 0 would win, and the saved choice would be lost.
const eventFieldFilterableTypes = RoleEditConfig.eventFieldFilterableTypes;
function updateEventFieldFilterState(fieldItem) {
    if (!fieldItem) return;

    const typeSelect = fieldItem.querySelector('select[data-action="toggle-field-options"]');
    const container = fieldItem.querySelector('.event-field-filter-container');
    const checkbox = fieldItem.querySelector('.event-field-filter-input');
    const privateBox = fieldItem.querySelector('[data-action="custom-field-private-toggle"]');
    const help = fieldItem.querySelector('.event-field-filter-help');
    if (!typeSelect || !container || !checkbox) return;

    const type = typeSelect.value;
    const filterable = eventFieldFilterableTypes.includes(type);
    container.style.display = filterable ? '' : 'none';

    if (checkbox.dataset.touched !== '1') {
        checkbox.checked = type === 'dropdown' || type === 'multiselect';
    }

    const isPrivate = !!(privateBox && privateBox.checked);
    container.classList.toggle('opacity-50', isPrivate);

    // "On event page" is every type's, and a private field is never there either.
    const onEventBox = fieldItem.querySelector('.event-field-on-event-input');
    const onEventContainer = fieldItem.querySelector('.event-field-on-event-container');
    if (onEventContainer) onEventContainer.classList.toggle('opacity-50', isPrivate);
    const onEvent = !!(onEventBox && onEventBox.checked);

    if (help) {
        const notes = [];
        if (isPrivate) {
            // Said for every private field, whatever its type: both boxes beside it are dimmed,
            // and until 2026-10 a private switch or date was dimmed with nothing to say why.
            notes.push(help.dataset.privateNote || '');
        } else {
            if (filterable && checkbox.checked && type === 'string') {
                // Only free text needs the advice: the option lists are consistent by construction.
                notes.push(help.dataset.help || '');
            }
            if (onEvent && type === 'switch') {
                // Or an owner ticks it, opens an event where the switch is off, and sees nothing.
                notes.push(help.dataset.switchNote || '');
            }
            // Free text that a stranger types on the request form and that the event page then
            // prints: accepting the request is what publishes it, and this is where that is
            // decided. A choice from the owner's own list, a date or a Yes/No needs no warning.
            const onRequestBox = fieldItem.querySelector('[data-action="custom-field-on-request-toggle"]');
            if (onEvent && onRequestBox && onRequestBox.checked && (type === 'string' || type === 'multiline_string')) {
                notes.push(help.dataset.requestNote || '');
            }
        }
        const text = notes.filter(Boolean).join(' ');
        help.textContent = text;
        help.style.display = text ? '' : 'none';
    }
}

document.querySelectorAll('.event-custom-field-item').forEach(updateEventFieldFilterState);

// Live pattern tester: the owner types a sample value and sees immediately whether their pattern
// accepts it. Anchored the same way the server anchors it, so the two agree.
function updateEventFieldRegexResult(fieldItem) {
    if (!fieldItem) return;

    const patternInput = fieldItem.querySelector('.event-field-regex-input');
    const testInput = fieldItem.querySelector('.event-field-regex-test');
    const result = fieldItem.querySelector('.event-field-regex-result');
    if (!patternInput || !testInput || !result) return;

    const pattern = patternInput.value.trim();
    result.className = 'event-field-regex-result text-xs whitespace-nowrap';

    if (!pattern) {
        result.textContent = '';
        return;
    }

    let regex;
    try {
        regex = new RegExp('^(?:' + pattern + ')$', 'u');
    } catch (e) {
        result.textContent = eventFieldRegexInvalidText;
        result.classList.add('text-red-600', 'dark:text-red-400');
        return;
    }

    if (!testInput.value) {
        result.textContent = '';
        return;
    }

    if (regex.test(testInput.value)) {
        result.textContent = '✓ ' + eventFieldRegexMatchText;
        result.classList.add('text-green-600', 'dark:text-green-400');
    } else {
        result.textContent = '✗ ' + eventFieldRegexNoMatchText;
        result.classList.add('text-red-600', 'dark:text-red-400');
    }
}

// Jump from Engagement > Requests to where the request-form questions are actually defined.
function gotoCustomFieldsTab() {
    window.FormKit.showSection('section-subschedules');
    window.FormKit.openRow('customize', 'custom-fields');

    const container = document.getElementById('event-custom-fields-container');
    if (container) {
        container.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

function applyEventFieldRegexPreset(selectElement) {
    const fieldItem = selectElement.closest('.event-custom-field-item');
    if (!fieldItem || !selectElement.value) return;

    const patternInput = fieldItem.querySelector('.event-field-regex-input');
    if (patternInput) {
        patternInput.value = selectElement.value;
        updateEventFieldRegexResult(fieldItem);
    }
}

function updateEventCustomFieldButton() {
    const container = document.getElementById('event-custom-fields-container');
    const currentCount = container.querySelectorAll('.event-custom-field-item').length;
    const addButton = document.getElementById('add-event-custom-field-btn');
    if (currentCount >= 10) {
        addButton.classList.add('hidden');
    } else {
        addButton.classList.remove('hidden');
    }
}

if (RoleEditConfig.customLabelsOn) {
var customLabelDefaults = RoleEditConfig.customLabelDefaults;
var showEnField = RoleEditConfig.showEnField;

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

function addCustomLabel() {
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
                    aria-label="${RoleEditConfig.secondNameLabelHtml}" placeholder="${RoleEditConfig.autoTranslatedPlaceholderRaw}" maxlength="200" />`;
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
        <button type="button" data-action="remove-custom-label" class="event-icon-btn is-remove" title="${RoleEditConfig.removeRaw}" aria-label="${RoleEditConfig.removeRaw}">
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

function removeCustomLabel(btn) {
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

function deleteRoleImage(url, token, element, storedId) {
    if (!confirm(RoleEditConfig.t.are_you_sure_u)) {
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
            alert(RoleEditConfig.t.failed_to_delete_image);
        }
    });
}

// ============================================================
// Sponsor logo management
// ============================================================
var sponsorFileCounter = 0;
var editingSponsorItem = null;
var MAX_SPONSORS = RoleEditConfig.maxSponsors;
// PHP's max_file_uploads defaults to 20, and every unsaved sponsor adds one file input to the
// same POST. Warn well before that so uploads can't be silently dropped.
var MAX_PENDING_SPONSOR_UPLOADS = 15;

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

function updateSponsorBackground() {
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
    if (tier === 'gold') return '<span class="inline-block text-xs px-1.5 py-0.5 rounded bg-yellow-100 dark:bg-yellow-900/30 text-yellow-800 dark:text-yellow-300">' + RoleEditConfig.t.gold + '</span>';
    if (tier === 'silver') return '<span class="inline-block text-xs px-1.5 py-0.5 rounded bg-gray-200 dark:bg-gray-600 text-gray-700 dark:text-gray-300">' + RoleEditConfig.t.silver + '</span>';
    if (tier === 'bronze') return '<span class="inline-block text-xs px-1.5 py-0.5 rounded bg-orange-100 dark:bg-orange-900/30 text-orange-800 dark:text-orange-300">' + RoleEditConfig.t.bronze + '</span>';
    return '';
}

function editSponsor(btn) {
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
    if (actionText) actionText.textContent = RoleEditConfig.t.save;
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
    if (actionText) actionText.textContent = RoleEditConfig.t.add_sponsor;
    if (actionIcon) actionIcon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />';

    // Hide cancel button
    var cancelBtn = document.getElementById('cancel-edit-sponsor-btn');
    if (cancelBtn) cancelBtn.classList.add('hidden');

    // Hide the form again if the list is at the cap
    updateSponsorLimitVisibility();
}

function cancelEditSponsor() {
    resetSponsorEditState();
}

function addSponsor() {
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
            sponsorNote.textContent = RoleEditConfig.t.sponsor_needs_logo_u;
        }
        return;
    }

    var file = fileInput.files[0];

    var count = document.querySelectorAll('#sponsors-list .sponsor-item').length;
    if (count >= MAX_SPONSORS) {
        if (sponsorNote) {
            sponsorNote.textContent = RoleEditConfig.maxSponsorsReached;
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

function removeSponsor(btn) {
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

// ============================================================
// Event delegation and addEventListener bindings
// (replaces all inline event handlers)
// ============================================================
document.addEventListener('DOMContentLoaded', function() {

    // --- Initialize SortableJS for custom fields ---
    var customFieldsList = document.getElementById('event-custom-fields-container');
    if (customFieldsList && typeof Sortable !== 'undefined') {
        Sortable.create(customFieldsList, {
            handle: '.custom-field-drag-handle',
            animation: 150,
            ghostClass: 'opacity-50',
            onEnd: function() {
                // Update hidden index inputs to reflect new DOM order
                var items = customFieldsList.querySelectorAll('.event-custom-field-item');
                var usedIndices = [];
                items.forEach(function(item) {
                    var idx = parseInt(item.dataset.fieldIndex);
                    if (idx) usedIndices.push(idx);
                });
                var nextIdx = 1;
                items.forEach(function(item) {
                    var existingIdx = parseInt(item.dataset.fieldIndex);
                    if (!existingIdx) {
                        // Assign next available index for new fields
                        while (usedIndices.indexOf(nextIdx) !== -1) nextIdx++;
                        item.dataset.fieldIndex = nextIdx;
                        var input = item.querySelector('input[name$="[index]"]');
                        if (input) input.value = nextIdx;
                        usedIndices.push(nextIdx);
                    }
                });
            },
        });
    }

    // --- Categories editor: blank-row Add, in-use confirm Remove, Reset to defaults ---
    // Sort happens only server-side on save; we never reorder while editing.
    var categoriesList = document.getElementById('event-categories-container');
    if (categoriesList) {
        var showNameEnField = RoleEditConfig.showNameEnField;
        var secondNameLabel = escapeHtml(RoleEditConfig.categorySecondNameLabel);

        // formKey must be a unique string per row; all sub-fields share it so PHP groups them
        // into one outer entry. Empty `[]` brackets would scatter sub-keys into separate entries.
        function buildCategoryRowHtml(id, name, eventsCount, isCustom, formKey) {
            var colorPickerProps = JSON.stringify({
                name: "event_categories[" + formKey + "][color]",
                initialColor: "",
                colors: ["#EF4444","#F97316","#EAB308","#84CC16","#22C55E","#14B8A6","#06B6D4","#0EA5E9","#3B82F6","#6366F1","#A855F7","#EC4899","#F43F5E","#6B7280"],
                clearLabel: RoleEditConfig.t.clear,
                label: RoleEditConfig.t.color,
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
                            <input type="text" name="event_categories[${formKey}][name]" value="${escapeHtml(name)}" maxlength="80" class="${fieldClass} event-category-name" data-events-count="${eventsCount}" aria-label="${RoleEditConfig.nameHtml}" placeholder="${RoleEditConfig.nameHtml}">
                            ${nameEnBlock}
                            <div class="vue-color-picker" title="${RoleEditConfig.colorHtml}" data-props='${colorPickerProps.replace(/'/g, "&#39;")}'></div>
                        </div>
                    </div>
                    <button type="button" data-action="remove-event-category" class="event-icon-btn is-remove" title="${RoleEditConfig.removeHtml}" aria-label="${RoleEditConfig.removeHtml}">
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
                    var msg = RoleEditConfig.t.remove_category_in_use_confirm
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
                if (!confirm(RoleEditConfig.t.reset_categories_confirm)) return;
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

    // --- Initialize SortableJS for sponsor logos ---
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

    // --- Initialize SortableJS for the logo wall order list ---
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

    // --- Sponsor logo preview ---
    var sponsorLogoInput = document.getElementById('new_sponsor_logo_input');
    if (sponsorLogoInput) {
        sponsorLogoInput.addEventListener('change', function() {
            previewSponsorLogo(this);
        });
    }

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
                    var originalHTML = btn.innerHTML;
                    btn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5 text-green-500"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>';
                    setTimeout(function() { btn.innerHTML = originalHTML; }, 1500);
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
                // A custom field's rarely used parts: shown and hidden together.
                var fieldCard = btn.closest('.event-custom-field-item');
                var showMore = btn.getAttribute('aria-expanded') !== 'true';
                btn.setAttribute('aria-expanded', showMore ? 'true' : 'false');
                fieldCard.querySelectorAll('.sched-field-more').forEach(function(part) {
                    part.hidden = ! showMore;
                });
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

    // --- Specific element listeners ---

    // View map button
    var viewMapBtn = document.getElementById('view_map_button');
    if (viewMapBtn) {
        viewMapBtn.addEventListener('click', function() { viewMap(); });
    }

    // Validate address button
    var validateBtn = document.getElementById('validate_button');
    if (validateBtn) {
        validateBtn.addEventListener('click', function() { onValidateClick(); });
    }

    // Accept address button
    var acceptBtn = document.getElementById('accept_button');
    if (acceptBtn) {
        acceptBtn.addEventListener('click', function(e) { acceptAddress(e); });
    }

    // Test import button
    var testImportBtn = document.getElementById('test-import-btn');
    if (testImportBtn) {
        testImportBtn.addEventListener('click', function() { testImport(this); });
    }

    // Default category: show/hide "Update all events" button
    if (RoleEditConfig.roleHasSubdomain) {
    (function() {
        var select = document.getElementById('default_category_id');
        var btn = document.getElementById('update-all-categories-btn');
        var resultSpan = document.getElementById('update-all-categories-result');
        if (!select || !btn) return;

        var originalValue = select.value;

        select.addEventListener('change', function() {
            if (this.value && this.value !== originalValue) {
                btn.style.display = '';
            } else {
                btn.style.display = 'none';
            }
            resultSpan.style.display = 'none';
        });

        btn.addEventListener('click', function() {
            var categoryId = select.value;
            if (!categoryId) return;

            btn.disabled = true;
            var originalText = btn.textContent;
            btn.textContent = '...';
            resultSpan.style.display = 'none';

            fetch(RoleEditConfig.updateAllCategoriesUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': RoleEditConfig.csrfToken
                },
                body: JSON.stringify({ category_id: categoryId })
            })
            .then(function(response) { return response.json(); })
            .then(function(data) {
                resultSpan.textContent = data.message;
                resultSpan.className = data.success ? 'ml-2 text-sm text-green-600 dark:text-green-400' : 'ml-2 text-sm text-red-600 dark:text-red-400';
                resultSpan.style.display = '';
                if (data.success) {
                    originalValue = categoryId;
                    btn.style.display = 'none';
                }
            })
            .catch(function(error) {
                resultSpan.textContent = error.message;
                resultSpan.className = 'ml-2 text-sm text-red-600 dark:text-red-400';
                resultSpan.style.display = '';
            })
            .finally(function() {
                btn.disabled = false;
                btn.textContent = originalText;
            });
        });
    })();
    }

    if (RoleEditConfig.roleHasSubdomain) {
    // Slug pattern: show/hide "Update all slugs" button
    (function() {
        var input = document.getElementById('slug_pattern');
        var btn = document.getElementById('update-all-slugs-btn');
        var resultSpan = document.getElementById('update-all-slugs-result');
        if (!input || !btn) return;

        var originalValue = input.value;

        input.addEventListener('input', function() {
            if (this.value !== originalValue) {
                btn.style.display = '';
            } else {
                btn.style.display = 'none';
            }
            resultSpan.style.display = 'none';
        });

        btn.addEventListener('click', function() {
            var pattern = input.value;

            btn.disabled = true;
            var originalText = btn.textContent;
            btn.textContent = '...';
            resultSpan.style.display = 'none';

            fetch(RoleEditConfig.updateAllSlugsUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': RoleEditConfig.csrfToken
                },
                body: JSON.stringify({ slug_pattern: pattern })
            })
            .then(function(response) { return response.json(); })
            .then(function(data) {
                resultSpan.textContent = data.message;
                resultSpan.className = data.success ? 'ml-2 text-sm text-green-600 dark:text-green-400' : 'ml-2 text-sm text-red-600 dark:text-red-400';
                resultSpan.style.display = '';
                if (data.success) {
                    originalValue = pattern;
                    btn.style.display = 'none';
                }
            })
            .catch(function(error) {
                resultSpan.textContent = error.message;
                resultSpan.className = 'ml-2 text-sm text-red-600 dark:text-red-400';
                resultSpan.style.display = '';
            })
            .finally(function() {
                btn.disabled = false;
                btn.textContent = originalText;
            });
        });
    })();
    }

    // Sync events button
    var syncEventsBtn = document.getElementById('sync-events-button');
    if (syncEventsBtn) {
        syncEventsBtn.addEventListener('click', function() { syncEvents(); });
    }

    // Re-render preview when dark mode changes
    new MutationObserver(function(mutations) {
        mutations.forEach(function(mutation) {
            if (mutation.attributeName === 'class') {
                updatePreview();
            }
        });
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });

    // Role phone verification
    var roleSendCodeBtn = document.getElementById('role-phone-send-code-btn');
    var roleVerifyCodeBtn = document.getElementById('role-phone-verify-code-btn');

    if (roleSendCodeBtn) {
        roleSendCodeBtn.addEventListener('click', function() {
            roleSendCodeBtn.disabled = true;
            roleSendCodeBtn.textContent = '...';

            fetch(RoleEditConfig.phoneSendCodeUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': RoleEditConfig.csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                }
            }).then(function(r) { return r.json(); }).then(function(data) {
                var msgEl = document.getElementById('role-phone-verify-message');
                if (data.success) {
                    document.getElementById('role-phone-code-input').style.display = '';
                    roleSendCodeBtn.style.display = 'none';
                    msgEl.textContent = data.message;
                    msgEl.className = 'mt-2 text-sm text-green-600 dark:text-green-400';
                    msgEl.style.display = '';
                } else {
                    msgEl.textContent = data.message;
                    msgEl.className = 'mt-2 text-sm text-red-600 dark:text-red-400';
                    msgEl.style.display = '';
                    roleSendCodeBtn.disabled = false;
                    roleSendCodeBtn.textContent = RoleEditConfig.t.verify_u;
                }
            }).catch(function() {
                roleSendCodeBtn.disabled = false;
                roleSendCodeBtn.textContent = RoleEditConfig.t.verify_u;
            });
        });
    }

    if (roleVerifyCodeBtn) {
        roleVerifyCodeBtn.addEventListener('click', function() {
            var code = document.getElementById('role-phone-verification-code').value;
            roleVerifyCodeBtn.disabled = true;

            fetch(RoleEditConfig.phoneVerifyCodeUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': RoleEditConfig.csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ code: code })
            }).then(function(r) { return r.json(); }).then(function(data) {
                var msgEl = document.getElementById('role-phone-verify-message');
                if (data.success) {
                    msgEl.textContent = data.message;
                    msgEl.className = 'mt-2 text-sm text-green-600 dark:text-green-400';
                    msgEl.style.display = '';
                    document.getElementById('role-phone-code-input').style.display = 'none';
                    var section = document.getElementById('role-phone-verify-section');
                    if (section) {
                        var p = document.createElement('p');
                        p.className = 'text-sm mt-2 text-green-600 dark:text-green-400';
                        p.textContent = data.message;
                        section.innerHTML = '';
                        section.appendChild(p);
                    }
                } else {
                    msgEl.textContent = data.message;
                    msgEl.className = 'mt-2 text-sm text-red-600 dark:text-red-400';
                    msgEl.style.display = '';
                    roleVerifyCodeBtn.disabled = false;
                }
            }).catch(function() {
                roleVerifyCodeBtn.disabled = false;
            });
        });
    }

    // --- Social links and Videos (Page content) ---
    var addLinkModal = document.getElementById('add_link_modal');
    if (addLinkModal) {
        // Link data state (parsed from hidden inputs)
        var linkData = {
            youtube_links: JSON.parse(document.getElementById('youtube_links_data').value || '[]'),
            social_links: JSON.parse(document.getElementById('social_links_data').value || '[]'),
            payment_links: JSON.parse(document.getElementById('payment_links_data').value || '[]')
        };
        var currentLinkType = '';
        // Short links hang off this, never the address a home schedule shows at the root.
        var guestUrl = RoleEditConfig.schedulePathBase;

        // Helper: update hidden input and trigger unsaved changes warning
        function updateLinkInput(linkType) {
            var input = document.getElementById(linkType + '_data');
            input.value = JSON.stringify(linkData[linkType]);
            if (window._markFormDirty) window._markFormDirty();
            if (linkType === 'social_links') refreshSocialAsk();
        }

        // The four networks' buttons under the social links: one for each network the schedule has
        // no account on, and the line saying why only while it has none of them. Which network a
        // row (or the saved website) is an account on is the server's answer
        // (UrlUtils::askedAccountPlatform()), carried on the row, so the buttons follow the same
        // rule as the setup guide's step.
        function refreshSocialAsk() {
            var ask = document.querySelector('[data-social-ask]');
            if (!ask) return;
            var have = {};
            if (ask.dataset.websitePlatform) have[ask.dataset.websitePlatform] = true;
            document.querySelectorAll('#links-tab-social_links li[data-asked-platform]').forEach(function(li) {
                if (li.dataset.askedPlatform) have[li.dataset.askedPlatform] = true;
            });
            var missing = 0;
            ask.querySelectorAll('.social-ask-button').forEach(function(btn) {
                var shown = !have[btn.dataset.platform];
                btn.hidden = !shown;
                if (shown) missing++;
            });
            var why = ask.querySelector('.social-ask-why');
            if (why) why.hidden = Object.keys(have).length > 0;
            ask.hidden = missing === 0;
        }

        // What the dialog holds when a network's button opened it: its address, typed in ahead of
        // the owner's username. Empty for "+ Add link" and for the videos.
        var linkPrefill = '';
        var defaultLinkTitle = RoleEditConfig.t.add_link;

        // The address to look up from what was typed in a dialog a network's button opened. The
        // owner may type only a username ("band", "@band", "the.band": Instagram and Facebook
        // names often carry a dot), after the address the button typed in or in a cleared box,
        // or paste a whole link, with or without its https://.
        function addressFromPrefill(value) {
            if (!linkPrefill) return value;
            var host = linkPrefill.replace(/^https?:\/\/(www\.)?/, '').split('/')[0];
            var rest = (value.indexOf(linkPrefill) === 0 ? value.slice(linkPrefill.length) : value).trim();
            // A whole link, pasted after the button's address or in its place.
            var pasted = rest.match(/(https?:\/\/\S+)$/i);
            if (pasted) return pasted[1];
            // An address without its scheme: the network's own ("instagram.com/band") or another
            // of its hosts ("twitter.com/band", "fb.com/band").
            if (/^(www\.)?([a-z0-9-]+\.)+[a-z]{2,}\/\S/i.test(rest) || rest.toLowerCase().replace(/^www\./, '') === host) {
                return 'https://' + rest;
            }
            // LinkedIn's own kind of page typed after the company address ("in/jane-doe"): the
            // address is that page, not a company called "in".
            if (host === 'linkedin.com' && /^\/?(in|company|school|showcase)\/[^\s\/]/i.test(rest)) {
                return 'https://www.linkedin.com/' + rest.replace(/^\//, '');
            }
            // A username.
            if (/^@?[^\s\/:?#]+$/.test(rest)) return linkPrefill + rest.replace(/^@/, '');
            return value;
        }

        // Helper: get tab content div from link type
        function getTabDiv(linkType) {
            var tabKey = linkType === 'youtube_links' ? 'youtube_videos' : linkType;
            return document.getElementById('links-tab-' + tabKey);
        }

        // Helper: toggle list/empty-state visibility
        function toggleEmptyState(linkType) {
            var tab = getTabDiv(linkType);
            var ul = tab.querySelector('.link-list');
            var empty = tab.querySelector('.link-empty-state');
            var hasItems = linkData[linkType].filter(function(l) { return !!l; }).length > 0;
            ul.style.display = hasItems ? '' : 'none';
            empty.style.display = hasItems ? 'none' : '';
        }

        // Helper: create a generic link icon SVG element
        function createLinkIcon() {
            var div = document.createElement('div');
            div.innerHTML = '<svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244" /></svg>';
            return div.firstChild;
        }

        // Helper: create an <li> for a YouTube link
        function createYoutubeLi(link) {
            var li = document.createElement('li');
            li.className = 'p-4 bg-white dark:bg-gray-800';
            li.setAttribute('data-link-url', link.url);

            var row = document.createElement('div');
            row.className = 'flex items-start gap-4';

            var iconWrap = document.createElement('div');
            iconWrap.className = 'flex-shrink-0 text-gray-500 dark:text-gray-400 pt-1';
            iconWrap.appendChild(createLinkIcon());

            var content = document.createElement('div');
            content.className = 'flex-1 min-w-0';
            var a = document.createElement('a');
            a.href = link.url;
            a.target = '_blank';
            a.className = 'block';
            var h4 = document.createElement('h4');
            h4.className = 'text-sm font-semibold break-words line-clamp-2 text-gray-900 dark:text-gray-100';
            h4.textContent = link.name || link.url;
            a.appendChild(h4);
            if (link.thumbnail_url) {
                var img = document.createElement('img');
                img.src = link.thumbnail_url;
                img.className = 'mt-2 rounded';
                a.appendChild(img);
            }
            content.appendChild(a);

            var removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn-remove-link flex-shrink-0 text-red-600 hover:text-red-800 dark:text-red-400 text-sm';
            removeBtn.setAttribute('data-link-type', 'youtube_links');
            removeBtn.setAttribute('data-link-url', link.url);
            removeBtn.textContent = RoleEditConfig.t.remove;

            row.appendChild(iconWrap);
            row.appendChild(content);
            row.appendChild(removeBtn);
            li.appendChild(row);
            return li;
        }

        // Helper: create an <li> for a social/payment link
        function createTextLinkLi(link, linkType) {
            var li = document.createElement('li');
            li.className = 'p-4 bg-white dark:bg-gray-800';
            li.setAttribute('data-link-url', link.url);

            var row = document.createElement('div');
            row.className = 'flex items-center gap-4';

            var iconWrap = document.createElement('div');
            iconWrap.className = 'flex-shrink-0 text-gray-500 dark:text-gray-400';
            iconWrap.appendChild(createLinkIcon());

            var content = document.createElement('div');
            content.className = 'flex-1 min-w-0';
            var a = document.createElement('a');
            a.href = link.url;
            a.target = '_blank';
            a.className = 'block';
            var h4 = document.createElement('h4');
            h4.className = 'text-sm font-semibold text-gray-900 dark:text-gray-100';
            h4.textContent = link.brand || link.url;
            a.appendChild(h4);
            var p = document.createElement('p');
            p.className = 'text-sm text-gray-500 dark:text-gray-400 truncate';
            p.textContent = link.clean_url || link.url;
            a.appendChild(p);
            content.appendChild(a);

            if (linkType === 'social_links') {
                var hiddenNote = document.createElement('p');
                hiddenNote.className = 'link-hidden-note text-xs text-gray-500 dark:text-gray-400 mt-1';
                hiddenNote.textContent = RoleEditConfig.t.link_hidden_from_page;
                hiddenNote.hidden = true;
                content.appendChild(hiddenNote);
            }

            // Short-link row, matching the Blade markup above so the shared handlers and
            // renderSlugRow() work on a link added without a page reload.
            var platform = link.platform || '';
            if (linkType === 'social_links') {
                li.setAttribute('data-asked-platform', link.asked_platform || '');
            }
            if (linkType === 'social_links' && guestUrl) {
                var host = guestUrl.replace(/^https?:\/\//, '');
                // auto_slug is the server's own answer for this URL, computed against everything
                // already taken on the schedule - the same call Role::shortLinkSlugs() makes - so a
                // row added here reads exactly like one rendered by Blade.
                var liveSlug = link.auto_slug || '';
                var suggestion = liveSlug || link.suggested_slug || '';

                li.setAttribute('data-link-custom', '');
                li.setAttribute('data-link-auto', liveSlug);
                li.setAttribute('data-link-platform', platform);
                li.setAttribute('data-link-suggestion', suggestion);

                var display = document.createElement('div');
                display.className = 'link-slug-display flex flex-wrap items-center gap-1.5 mt-1';
                if (!suggestion) display.style.display = 'none';

                var slugText = document.createElement('p');
                slugText.className = 'link-slug-url text-xs truncate ' + (liveSlug
                    ? 'text-gray-400 dark:text-gray-500'
                    : 'text-gray-300 dark:text-gray-600 italic');
                slugText.setAttribute('dir', 'ltr');
                slugText.textContent = host + '/' + suggestion;
                display.appendChild(slugText);

                var copyBtn = document.createElement('button');
                copyBtn.type = 'button';
                copyBtn.className = 'link-slug-copy flex-shrink-0 text-gray-400 dark:text-gray-500 hover:text-[var(--brand-blue)] transition-colors';
                copyBtn.setAttribute('data-url', guestUrl + '/' + liveSlug);
                copyBtn.setAttribute('data-action', 'copy-vanity-url');
                copyBtn.title = RoleEditConfig.t.copy;
                copyBtn.innerHTML = '<svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0013.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 01-.75.75H9.75a.75.75 0 01-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 01-2.25 2.25H6.75A2.25 2.25 0 014.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 011.927-.184" /></svg>';
                if (!liveSlug) copyBtn.style.display = 'none';
                display.appendChild(copyBtn);

                var toggleBtn = document.createElement('button');
                toggleBtn.type = 'button';
                toggleBtn.className = 'btn-edit-link-slug link-slug-toggle flex-shrink-0 text-xs text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] transition-colors';
                toggleBtn.textContent = liveSlug ? RoleEditConfig.t.edit : RoleEditConfig.t.add;
                display.appendChild(toggleBtn);

                var clicks = document.createElement('span');
                clicks.className = 'link-slug-clicks text-xs text-gray-400 dark:text-gray-500';
                clicks.style.display = 'none';
                display.appendChild(clicks);

                content.appendChild(display);

                var editor = document.createElement('div');
                editor.className = 'link-slug-editor mt-2';
                editor.style.display = 'none';
                var editorRow = document.createElement('div');
                editorRow.className = 'flex flex-wrap items-center gap-2';
                // Address group is LTR; the buttons stay in page direction.
                var urlGroup = document.createElement('div');
                urlGroup.className = 'flex items-center gap-1 min-w-0';
                urlGroup.setAttribute('dir', 'ltr');
                var prefix = document.createElement('span');
                prefix.className = 'text-xs text-gray-500 dark:text-gray-400 truncate';
                prefix.textContent = host + '/';
                urlGroup.appendChild(prefix);
                editorRow.appendChild(urlGroup);
                var slugInput = document.createElement('input');
                slugInput.type = 'text';
                slugInput.className = 'link-slug-input w-32 flex-shrink-0 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100 text-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]';
                slugInput.maxLength = RoleEditConfig.linkSlugMax;
                slugInput.placeholder = suggestion;
                slugInput.spellcheck = false;
                slugInput.setAttribute('autocapitalize', 'off');
                urlGroup.appendChild(slugInput);
                var cancelBtn = document.createElement('button');
                cancelBtn.type = 'button';
                cancelBtn.className = 'btn-cancel-link-slug flex-shrink-0 text-xs text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200';
                cancelBtn.textContent = RoleEditConfig.t.cancel;
                editorRow.appendChild(cancelBtn);
                var saveSlugBtn = document.createElement('button');
                saveSlugBtn.type = 'button';
                saveSlugBtn.className = 'btn-save-link-slug flex-shrink-0 text-xs font-semibold text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)]';
                saveSlugBtn.textContent = RoleEditConfig.t.save;
                editorRow.appendChild(saveSlugBtn);
                editor.appendChild(editorRow);
                var help = document.createElement('p');
                help.className = 'link-slug-help text-xs text-gray-500 dark:text-gray-400 mt-1';
                help.textContent = RoleEditConfig.t.short_link_help;
                editor.appendChild(help);
                var errorEl = document.createElement('p');
                errorEl.className = 'link-slug-error text-xs text-red-600 dark:text-red-400 mt-1';
                errorEl.style.display = 'none';
                editor.appendChild(errorEl);
                content.appendChild(editor);
            }

            var removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn-remove-link flex-shrink-0 text-red-600 hover:text-red-800 dark:text-red-400 text-sm';
            removeBtn.setAttribute('data-link-type', linkType);
            removeBtn.setAttribute('data-link-url', link.url);
            removeBtn.textContent = RoleEditConfig.t.remove;

            row.appendChild(iconWrap);
            row.appendChild(content);
            if (linkType === 'social_links') {
                li.setAttribute('data-link-hidden', '');
                var actions = document.createElement('div');
                actions.className = 'flex flex-shrink-0 flex-wrap items-center justify-end gap-x-4 gap-y-1';
                var shownBtn = document.createElement('button');
                shownBtn.type = 'button';
                shownBtn.className = 'btn-toggle-link-shown text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] transition-colors';
                shownBtn.textContent = RoleEditConfig.t.link_hide_from_page;
                removeBtn.classList.remove('flex-shrink-0');
                actions.appendChild(shownBtn);
                actions.appendChild(removeBtn);
                row.appendChild(actions);
            } else {
                row.appendChild(removeBtn);
            }
            li.appendChild(row);
            return li;
        }

        // Open modal
        document.querySelectorAll('.btn-show-add-link').forEach(function(btn) {
            btn.addEventListener('click', function() {
                currentLinkType = this.getAttribute('data-link-type');
                document.getElementById('link_type').value = currentLinkType;
                // A network's button types its address in and names the dialog after it; every
                // other opening starts empty under the dialog's own name.
                linkPrefill = this.getAttribute('data-prefill') || '';
                document.getElementById('add-link-modal-title').textContent = this.getAttribute('data-title') || defaultLinkTitle;
                document.getElementById('link').value = linkPrefill;
                document.getElementById('link-error').style.display = 'none';
                addLinkModal.style.display = '';
                addLinkModal.classList.remove('hidden');
                var linkInput = document.getElementById('link');
                if (linkInput) {
                    linkInput.focus();
                    // After the address, where the username goes.
                    try { linkInput.setSelectionRange(linkPrefill.length, linkPrefill.length); } catch (e) {}
                }
            });
        });

        // Close modal
        document.querySelectorAll('.btn-hide-add-link').forEach(function(btn) {
            btn.addEventListener('click', function() {
                addLinkModal.style.display = 'none';
                addLinkModal.classList.add('hidden');
            });
        });

        // Submit modal on Enter key
        document.getElementById('link').addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                document.getElementById('btn-save-link').click();
            }
        });

        // Save link (fetch preview, append to list)
        var saveLinkBtn = document.getElementById('btn-save-link');
        saveLinkBtn.addEventListener('click', function() {
            var linkInput = document.getElementById('link');
            var linkUrl = linkInput.value.trim();
            var errorEl = document.getElementById('link-error');
            errorEl.style.display = 'none';

            if (!linkUrl) {
                errorEl.textContent = RoleEditConfig.t.field_required;
                errorEl.style.display = '';
                return;
            }

            linkUrl = addressFromPrefill(linkUrl);

            // Opened from a network's button and nothing that names an account: the network's
            // own address however it was written ("@", "instagram.com", "HTTPS://WWW.INSTAGRAM.COM/").
            var bare = function(address) {
                return address.toLowerCase().replace(/^https?:\/\//, '').replace(/^www\./, '').replace(/\/+$/, '');
            };
            if (linkPrefill && (bare(linkUrl) === bare(linkPrefill) || bare(linkUrl) === bare(linkPrefill).split('/')[0])) {
                errorEl.textContent = RoleEditConfig.t.social_link_handle_required;
                errorEl.style.display = '';
                return;
            }
            // "instagram.com/band", as people copy addresses, is an address.
            if (!/^[a-z][a-z0-9+.-]*:/i.test(linkUrl) && /^[^\s\/]+\.[a-z]{2,}(\/|$)/i.test(linkUrl)) {
                linkUrl = 'https://' + linkUrl;
            }

            // Loading state
            var origText = saveLinkBtn.textContent;
            saveLinkBtn.disabled = true;
            // The link is looked up here, and kept only by the form's own Save.
            saveLinkBtn.textContent = RoleEditConfig.t.checking;

            fetch(RoleEditConfig.previewLinkUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': RoleEditConfig.csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ url: linkUrl })
            })
            .then(function(r) {
                if (!r.ok) return r.json().then(function(d) { throw d; });
                return r.json();
            })
            .then(function(link) {
                // Add to data array
                linkData[currentLinkType].push({
                    name: link.name,
                    url: link.url,
                    thumbnail_url: link.thumbnail_url
                });
                linkPrefill = '';

                // Append to DOM
                var tab = getTabDiv(currentLinkType);
                var ul = tab.querySelector('.link-list');
                var li;
                if (currentLinkType === 'youtube_links') {
                    li = createYoutubeLi(link);
                } else {
                    li = createTextLinkLi(link, currentLinkType);
                }
                ul.appendChild(li);

                // Update state
                updateLinkInput(currentLinkType);
                toggleEmptyState(currentLinkType);

                // Close modal
                addLinkModal.style.display = 'none';
                addLinkModal.classList.add('hidden');
                linkInput.value = '';
            })
            .catch(function(err) {
                errorEl.textContent = (err && err.error) ? err.error :
                    ((err && err.errors && err.errors.url) ? err.errors.url[0] : RoleEditConfig.t.error_occurred);
                errorEl.style.display = '';
            })
            .finally(function() {
                saveLinkBtn.disabled = false;
                saveLinkBtn.textContent = origText;
            });
        });

        // --- Short-link slug editing (social links only) ---
        // Reserved names and sub-schedule slugs are re-checked server-side; this is the immediate
        // feedback, because social_links is one hidden JSON input with nowhere to render a
        // per-field error.
        var reservedSlugs = RoleEditConfig.reservedSlugs;
        var platformSlugs = RoleEditConfig.platformSlugs;
        var groupSlugs = RoleEditConfig.groupSlugs;

        function slugRowParts(li) {
            return {
                display: li.querySelector('.link-slug-display'),
                editor: li.querySelector('.link-slug-editor'),
                input: li.querySelector('.link-slug-input'),
                error: li.querySelector('.link-slug-error'),
                url: li.querySelector('.link-slug-url'),
                copy: li.querySelector('.link-slug-copy'),
                toggle: li.querySelector('.link-slug-toggle')
            };
        }

        // Mirrors UrlUtils::normalizeLinkSlug for the Latin case. Anything it cannot handle
        // (Hebrew, CJK) is left for the server, which romanizes rather than dropping it.
        function normalizeSlug(value) {
            return (value || '').toString().trim().toLowerCase()
                .replace(/[^a-z0-9-]+/g, '-')
                .replace(/-+/g, '-')
                .substring(0, RoleEditConfig.linkSlugMax)
                .replace(/^-+|-+$/g, '');
        }

        function slugConflict(slug, ownUrl, ownPlatform) {
            if (!slug) return RoleEditConfig.shortLinkInvalid;

            if (slug !== ownPlatform && (platformSlugs.indexOf(slug) !== -1 || slug === 'website')) {
                return RoleEditConfig.shortLinkReserved.replace(':slug', slug);
            }
            if (reservedSlugs.indexOf(slug) !== -1) {
                return RoleEditConfig.shortLinkReserved.replace(':slug', slug);
            }
            if (groupSlugs.indexOf(slug) !== -1) {
                return RoleEditConfig.shortLinkTaken.replace(':slug', slug);
            }
            // A sibling link already holding this slug. Compare on the stored custom slug only:
            // a platform-derived one is handled by the platform check above.
            var clash = linkData.social_links.some(function (l) {
                return l && l.url !== ownUrl && normalizeSlug(l.slug || '') === slug;
            });
            if (clash) {
                return RoleEditConfig.shortLinkTaken.replace(':slug', slug);
            }
            return '';
        }

        document.querySelectorAll('.links-tab-content').forEach(function(tab) {
            tab.addEventListener('click', function(e) {
                var li = e.target.closest('li[data-link-url]');
                if (!li) return;
                var parts = slugRowParts(li);

                if (e.target.closest('.btn-edit-link-slug')) {
                    if (parts.input) {
                        // Prefilled with the SUGGESTION only once the owner opts in, never
                        // rendered as a value on the row itself: an always-populated field would
                        // be claimed by the next unrelated save of the schedule.
                        if (!parts.input.value) parts.input.value = li.dataset.linkSuggestion || '';
                        parts.display.style.display = 'none';
                        parts.editor.style.display = '';
                        parts.input.focus();
                        parts.input.select();
                    }
                    return;
                }

                if (e.target.closest('.btn-cancel-link-slug')) {
                    parts.input.value = li.dataset.linkCustom || '';
                    parts.error.style.display = 'none';
                    parts.editor.style.display = 'none';
                    parts.display.style.display = '';
                    return;
                }

                if (e.target.closest('.btn-save-link-slug')) {
                    var raw = parts.input.value.trim();
                    var slug = normalizeSlug(raw);
                    var linkUrl = li.dataset.linkUrl;

                    // Cleared on purpose: drop the custom slug and fall back to the free one
                    // (the platform name, or the brand for a domain we do not recognise).
                    if (raw === '') {
                        linkData.social_links.forEach(function (l) {
                            if (l && l.url === linkUrl) delete l.slug;
                        });
                        li.dataset.linkCustom = '';
                    } else {
                        // Only ASCII can be normalized faithfully here. Anything else (Hebrew, CJK)
                        // is passed through for the server to romanize via ICU, which also means
                        // its collision check is the server's - tested in
                        // SocialShortLinkValidationTest. Testing for ASCII rather than for "letters
                        // and spaces" matters: "My Shop!" is perfectly normalizable, and treating
                        // its "!" as non-Latin stored the raw string as the slug.
                        var isAscii = /^[\x20-\x7E]+$/.test(raw);
                        var message = isAscii ? slugConflict(slug, linkUrl, li.dataset.linkPlatform || '') : '';
                        if (message) {
                            parts.error.textContent = message;
                            parts.error.style.display = '';
                            return;
                        }
                        var value = isAscii ? slug : raw;
                        linkData.social_links.forEach(function (l) {
                            if (l && l.url === linkUrl) l.slug = value;
                        });
                        li.dataset.linkCustom = value;
                    }

                    parts.error.style.display = 'none';
                    updateLinkInput('social_links');
                    renderSlugRow(li);
                    parts.editor.style.display = 'none';
                    parts.display.style.display = '';
                }
            });
        });

        function renderSlugRow(li) {
            var parts = slugRowParts(li);
            // Clearing the field does not clear the short link: the row falls back to the slug
            // its domain gives it for free, which is what the server will render on the next load.
            var slug = li.dataset.linkCustom || li.dataset.linkAuto || '';
            var shown = slug || li.dataset.linkSuggestion || '';
            var host = guestUrl.replace(/^https?:\/\//, '');

            if (!shown) { parts.display.style.display = 'none'; return; }

            parts.display.style.display = '';
            parts.url.textContent = host + '/' + shown;
            parts.url.className = 'link-slug-url text-xs truncate ' + (slug
                ? 'text-gray-400 dark:text-gray-500'
                : 'text-gray-300 dark:text-gray-600 italic');
            // No copy button until the slug is live: the suggestion does not resolve yet.
            parts.copy.style.display = slug ? '' : 'none';
            parts.copy.dataset.url = guestUrl + '/' + slug;
            parts.toggle.textContent = slug ? RoleEditConfig.t.edit : RoleEditConfig.t.add;
        }

        // Hide a social link from the page, or show it again. The link keeps its short link and
        // its clicks either way (Role::isShownSocialLink()); only `hidden: true` is stored.
        document.querySelectorAll('.links-tab-content').forEach(function(tab) {
            tab.addEventListener('click', function(e) {
                var btn = e.target.closest('.btn-toggle-link-shown');
                if (!btn) return;

                var li = btn.closest('li');
                if (!li) return;
                var hide = li.dataset.linkHidden !== '1';
                var linkUrl = li.dataset.linkUrl;

                linkData.social_links.forEach(function (l) {
                    if (!l || l.url !== linkUrl) return;
                    if (hide) l.hidden = true; else delete l.hidden;
                });

                li.dataset.linkHidden = hide ? '1' : '';
                btn.textContent = hide ? RoleEditConfig.t.link_show_on_page : RoleEditConfig.t.link_hide_from_page;
                var note = li.querySelector('.link-hidden-note');
                if (note) note.hidden = !hide;

                updateLinkInput('social_links');
            });
        });

        // Remove link (event delegation for both Blade-rendered and JS-appended items)
        document.querySelectorAll('.links-tab-content').forEach(function(tab) {
            tab.addEventListener('click', function(e) {
                var btn = e.target.closest('.btn-remove-link');
                if (!btn) return;

                var linkType = btn.getAttribute('data-link-type');
                var linkUrl = btn.getAttribute('data-link-url');

                // Remove from data array
                linkData[linkType] = linkData[linkType].filter(function(l) {
                    return l && l.url !== linkUrl;
                });

                // Remove from DOM
                var li = btn.closest('li');
                if (li) li.remove();

                // Update state
                updateLinkInput(linkType);
                toggleEmptyState(linkType);
            });
        });
    }

});


// Names other code reads off the window (L4): they were globals of the inline script. The head
// script's DOMContentLoaded handler sets up the two autocompletes, the calendar publish switch's
// script (role/partials/calendar-publish-script) reloads a provider's calendar list, and the
// browser tests call addGroupField(), toggleSubdomainEdit() and addEventCustomField() and wait on
// updateEventFieldFilterState.
window.setupSubdomainAutocomplete = setupSubdomainAutocomplete;
window.setupSourceAutocomplete = setupSourceAutocomplete;
window.loadGoogleCalendars = loadGoogleCalendars;
window.loadMicrosoftCalendars = loadMicrosoftCalendars;
window.addGroupField = addGroupField;
window.updateEventFieldFilterState = updateEventFieldFilterState;
window.toggleSubdomainEdit = toggleSubdomainEdit;
window.addEventCustomField = addEventCustomField;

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
