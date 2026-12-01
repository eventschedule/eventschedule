<x-app-admin-layout>

    @php
        // Computed up top: the head-slot script below needs it (logo wall preview)
        // and it renders again in the Style > Advanced section further down.
        $logoWallRoles = (new \App\View\Schedules\ScheduleLook($role))->logoWallRoles();

        // The schedule's own photo gallery (partials/gallery-section), on an existing schedule only:
        // a new one is never on a paid plan, so the section would be nothing but an upsell during
        // sign-up. Modes as on the event form.
        if ($role->exists) {
            $galleryState = \App\Utils\GalleryUtils::editorState($role, null, auth()->user());
            $galleryMode = is_demo_mode() ? 'readonly' : ($role->isPro() ? 'edit' : (count($galleryState['images']) ? 'downgraded' : 'locked'));
        }

        // The form's script is a Vite module that must run ahead of resources/js/app.js; layouts/app
        // lists it before that entry (resources/js/pages/role-edit.js).
        request()->attributes->set('page_vite_entries', ['resources/js/pages/role-edit.js']);
    @endphp

    @vite([
    'resources/js/color-picker.js',
    'resources/js/list-animation-picker.js',
    'resources/js/style-studio.js',
    ])

    <!-- Step Indicator for Add Event Flow -->
    @if(session('pending_request'))
        <div class="my-6">
            {{-- 3, not 2: this view served /new/{type} when "2" was written, and no longer does
                 - RoleController::create() renders role/create now. The one flow that reaches this
                 page with the indicator showing (session('pending_request')) already has its
                 schedule, so the step in front of them is the event. --}}
            <x-step-indicator :currentStep="3" />
        </div>
    @endif

    <x-slot name="head">

        {{-- Aurora, as the guest pages draw it, for the Style tab's preview. --}}
        @include('partials.aurora-styles')

        <style {!! nonce_attr() !!}>
        /* "Event list wording" (Style, Events): the schedule's next events as the list's phone
           cards would say them, small, in the portal's own tokens. */
        .lw-preview { margin-top: 0.875rem; }
        .lw-preview-label { margin: 0 0 0.375rem; font-size: 0.8125rem; font-weight: 600; color: rgb(var(--ap-ink-3)); }
        .lw-cards { display: grid; gap: 0.5rem; max-width: 26rem; margin: 0; padding: 0; list-style: none; }
        .lw-card { display: grid; grid-template-columns: minmax(0, 1fr) 6.5rem; overflow: hidden; min-height: 6rem; border: 1px solid rgb(var(--ap-border)); border-radius: 0.75rem; background: rgb(var(--ap-surface)); }
        .lw-card.is-bare { grid-template-columns: minmax(0, 1fr); }
        .lw-text { display: flex; flex-direction: column; gap: 0.125rem; min-width: 0; padding: 0.625rem 0.75rem; }
        .lw-time { font-size: 0.75rem; font-weight: 700; color: rgb(var(--ap-ink-3)); }
        .lw-name { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 3; font-size: 0.9375rem; line-height: 1.25; color: rgb(var(--ap-ink)); overflow-wrap: anywhere; text-wrap: balance; }
        .lw-line { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; font-size: 0.8125rem; line-height: 1.3; color: rgb(var(--ap-ink-2)); text-wrap: pretty; }
        .lw-where { color: rgb(var(--ap-ink-3)); }
        .lw-img { width: 100%; height: 100%; object-fit: cover; }
        .lw-cards .gk-w-b { font-weight: 700; }
        .lw-cards .gk-w-i { font-style: italic; }
        .lw-cards .gk-w-s { text-decoration: line-through; }
        .lw-preview-note { margin: 0.5rem 0 0; font-size: 0.8125rem; color: rgb(var(--ap-ink-3)); }

        /* Hide all sections except the first one by default */
        .section-content {
            display: none;
        }
        .section-content:first-of-type {
            display: block;
        }

        /* Social links and Videos (Page content). "Add" stays with its own list: under a tall empty
           state it sat nearer the next list's name than anything of its own. */
        .links-tab-content .link-empty-state .event-empty {
            margin: 0;
        }
        .links-tab-content .btn-show-add-link {
            margin-top: 0.75rem;
        }
        /* The always-open block above Page content's rows. */
        #page-tab-general {
            margin-bottom: 1.5rem;
        }
        /* The four networks' buttons under the social links: quiet pills, one per network the list
           has no account on. While they show, they say what the empty list would. */
        #page-tab-general:has(.social-ask-why:not([hidden])) .link-empty-state {
            display: none;
        }
        .social-ask {
            margin-top: 1rem;
        }
        .social-ask[hidden],
        .social-ask [hidden] {
            display: none;
        }
        .social-ask-why {
            margin: 0 0 0.625rem;
            font-size: 0.875rem;
            line-height: 1.4;
            color: rgb(var(--ap-ink-2));
        }
        .social-ask-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        .social-ask-button {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            min-height: 2.25rem;
            margin: 0;
            padding-block: 0.375rem;
            padding-inline: 0.625rem 0.875rem;
            border-radius: 9999px;
            font-size: 0.875rem;
            font-weight: 500;
            color: rgb(var(--ap-ink));
            background: rgb(var(--ap-surface-hover));
            border: 1px solid rgb(var(--ap-border));
            transition: all 200ms;
        }
        .social-ask-button:hover {
            background: rgb(var(--ap-surface-active));
            border-color: rgb(var(--ap-border-strong));
        }
        .social-ask-button:focus-visible {
            outline: 2px solid var(--brand-blue);
            outline-offset: 2px;
        }
        .social-ask-plus {
            width: 0.875rem;
            height: 0.875rem;
            color: rgb(var(--ap-ink-3));
        }
        .social-ask-icon {
            width: 1rem;
            height: 1rem;
        }
        /* A link inside the form scrolls to a row or a tab's header: below the portal's sticky top
           bar (4rem, layouts/app-admin), not under it. */
        .event-subrow,
        .event-subrow-body,
        .mobile-section-header {
            scroll-margin-top: 5rem;
        }

        {{-- The Style tab: its grid, its preview and its pickers (plain CSS on the --ap-* tokens). --}}
        @include('role.partials.style-studio-styles')

        /* A sub-schedule on one line: name, second name where there is one, colour. */
        .sched-sub-line {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            align-items: center;
            gap: 0.5rem;
        }
        /* With no second name the colour fits beside the name on a phone too. */
        .sched-sub-line.no-second {
            grid-template-columns: minmax(0, 1fr) auto;
        }
        @media (min-width: 640px) {
            .sched-sub-line {
                grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr) auto;
            }
            .sched-sub-line.no-second {
                grid-template-columns: minmax(0, 1fr) auto;
            }
        }
        .sched-sub-url {
            display: flex;
            align-items: center;
            gap: 0.625rem;
            min-width: 0;
            margin-top: 0.375rem;
            font-size: 0.8125rem;
        }
        .sched-sub-url.hidden {
            display: none;
        }
        .sched-sub-link {
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            color: rgb(var(--ap-ink-3));
        }
        .sched-sub-link:hover {
            color: var(--brand-blue);
            text-decoration: underline;
        }
        /* A custom label on one line: the word it replaces, then what it says instead. */
        .sched-label-name {
            flex: none;
            width: 9rem;
            padding-top: 0.8125rem;
            overflow-wrap: anywhere;
            font-size: 0.875rem;
            font-weight: 500;
            color: rgb(var(--ap-ink-2));
        }
        .sched-label-fields {
            display: grid;
            flex: 1;
            grid-template-columns: minmax(0, 1fr);
            gap: 0.5rem;
            min-width: 0;
        }
        @media (min-width: 640px) {
            .sched-label-fields.has-second {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 639px) {
            .custom-label-item {
                flex-wrap: wrap;
            }
            .sched-label-name {
                width: calc(100% - 2.5rem);
                padding-top: 0;
            }
            .sched-label-fields {
                order: 3;
                flex-basis: 100%;
            }
        }
        /* The two boxes' names over the glossary, from a tablet up, lined up with the boxes
           (the remove button's 1.75rem and the row's gap at the end). */
        .glossary-heads {
            display: none;
        }
        @media (min-width: 640px) {
            .glossary-heads {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 0.5rem;
                margin-inline-end: calc(1.75rem + 0.75rem);
                padding-bottom: 0.375rem;
                font-size: 0.75rem;
                font-weight: 500;
                color: rgb(var(--ap-ink-3));
            }
        }
        /* A glossary term on a phone: its two boxes one under the other, the remove button still
           at the end of the line it removes. */
        @media (max-width: 639px) {
            .glossary-item .sched-label-fields {
                order: 0;
                flex-basis: auto;
            }
            /* The translation belongs to the term above it, not a second term. */
            .glossary-item .sched-label-fields > :nth-child(2) {
                margin-inline-start: 1rem;
                width: calc(100% - 1rem);
            }
        }
        /* One Cancel at a time on the sponsor form: the edit's own, when a sponsor is being edited. */
        #cancel-edit-sponsor-btn:not(.hidden) ~ #sponsor-form-close {
            display: none;
        }
        /* Something a button could not do, said beside it. */
        .sched-inline-error {
            margin-top: 0.5rem;
            font-size: 0.8125rem;
            color: #dc2626;
        }
        .dark .sched-inline-error {
            color: #f87171;
        }
        .sched-inline-error:empty {
            display: none;
        }
        #group-items:empty,
        .sched-list:empty {
            border-top: 0;
        }
        /* The same for a list holding only the whitespace its loop left behind, which :empty
           does not match: its rule showed as a second line under an empty row. */
        .sched-list:not(:has(> *)) {
            border-top: 0;
        }
        /* The setup guide keeps a ring in the bottom corner, which is where Save now lives. It
           rides above a page's own bottom bar by this much (SetupGuide.vue, --sg-bar). */
        @media (min-width: 1024px) {
            :root {
                --sg-bar: 4.75rem;
            }
        }
        /* The remove button sits level with the name it removes, not with the top of the row. */
        #group-items .event-icon-btn.is-remove,
        .sched-list .event-icon-btn.is-remove {
            margin-top: 0.8125rem;
        }

        </style>

        <script {!! nonce_attr() !!}>
        var allFonts = @json($fonts);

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

        {{-- Saved values are written as JSON from a bare variable, never inside a quoted string:
             Blade's escaping leaves a backslash alone, and one at the end of a value ended the
             string it was printed in. --}}
        @php
            $scriptValue = fn ($value) => is_scalar($value) ? (string) $value : '';
            $scriptBackground = $scriptValue(old('background', $role->background));
            $scriptBackgroundColors = $scriptValue(old('background_colors', $role->background_colors));
            $scriptFontFamily = $scriptValue(old('font_family', $role->font_family));
            $scriptLanguageCode = $scriptValue(old('language_code', $role->language_code));
        @endphp
        {{-- Written the way .val() wrote them: no event is fired (resources/js/style/state.js counts on
             that), and #background is no element (the backgrounds are radios), so that line has
             always written nothing. --}}
        document.addEventListener('DOMContentLoaded', () => {
            esSetVal(document.getElementById('background'), @json($scriptBackground));
            esSetVal(document.getElementById('background_colors'), @json($scriptBackgroundColors));

            // If stored background_colors doesn't match any preset option, select "Custom"
            var bgColors = document.getElementById('background_colors');
            var storedBgColors = @json($scriptBackgroundColors);
            if (storedBgColors && esVal(bgColors) !== storedBgColors) {
                esSetVal(bgColors, '');
                // Pre-populate custom color inputs from stored values
                var storedColors = storedBgColors.split(', ');
                if (storedColors.length >= 1) esSetVal(document.getElementById('custom_color1'), storedColors[0]);
                if (storedColors.length >= 2) esSetVal(document.getElementById('custom_color2'), storedColors[1]);
            }

            esSetVal(document.getElementById('font_family'), @json($scriptFontFamily));
            esSetVal(document.getElementById('language_code'), @json($scriptLanguageCode));
            esSetVal(document.getElementById('timezone'), @json(\App\Utils\TimezoneUtils::canonicalize(old('timezone', $role->timezone)) ?? old('timezone', $role->timezone)));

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
                const bookingRadio = document.querySelector('input[name="event_request_form"][value="booking"]');
                function toggleBookingFormSection() {
                    const usesBookingForm = bookingFormSection.dataset.alwaysBooking === '1'
                        || (!(requireAccountCheckbox && requireAccountCheckbox.checked) && !!(bookingRadio && bookingRadio.checked));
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
                        warningMessage += @json(__('messages.image_size_warning'), JSON_UNESCAPED_UNICODE);
                    }

                    if (width !== height && previewId == 'profile_image_preview') {
                        if (warningMessage) warningMessage += " ";
                        warningMessage += @json(__('messages.image_not_square'), JSON_UNESCAPED_UNICODE);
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
                lines.push(@json(__('messages.background_too_narrow'), JSON_UNESCAPED_UNICODE).replace(':width', width));
            }
            if (width && height && height > width) {
                lines.push(@json(__('messages.background_portrait'), JSON_UNESCAPED_UNICODE));
            }
            note.querySelector('[data-resolution-text]').textContent = lines.join(' ');
            note.hidden = lines.length === 0;
        }

        // The Header Image choices that name no picture (Role::HEADER_IMAGE_KEYWORDS): anything
        // else that is not blank is a built-in header, with a thumbnail of its own.
        // A declaration with the list inside it, so it can be called from anywhere in this
        // script, whatever has run by then.
        function isBuiltInHeader(value) {
            return !! value && @json(\App\Models\Role::HEADER_IMAGE_KEYWORDS).indexOf(value) === -1;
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

        {{-- The answer line keeps what Validate found on the element itself (esValidatedAddress),
             where Accept reads it. A text of undefined is left unwritten, as .text(undefined)
             was a read. --}}
        function onValidateClick() {
            var answer = document.getElementById('address_response');
            if (answer) {
                answer.textContent = @json(__('messages.searching'), JSON_UNESCAPED_UNICODE) + '...';
            }
            esShow(answer);
            esHide(document.getElementById('accept_button'));
            var ci = window.getCountryInput('country_code');
            var country = ci ? ci.getSelectedCountryData() : null;
            esPost('{{ route('validate_address') }}', {
                _token: '{{ csrf_token() }}',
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
                    answer.textContent = @json(__('messages.address_not_found'), JSON_UNESCAPED_UNICODE);
                }
            }, function(xhr, status, error) {
                var answer = document.getElementById('address_response');
                if (answer) {
                    answer.textContent = @json(__('messages.an_error_occurred'), JSON_UNESCAPED_UNICODE);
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
                    note.textContent = @json(__('messages.please_enter_address'), JSON_UNESCAPED_UNICODE);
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

        </script>

    </x-slot>

    @php
        // The address the schedule hands out: its domain only when that is the main address, and
        // never one that is still pending or failed.
        $scheduleUrl = $role->getGuestUrl(true);
        // What its short links and sub-schedules hang off. The same address, except for a selfhost
        // install's home schedule (App\Support\HomeSchedule): its page is at the site's root,
        // and everything under it stays under its path.
        $schedulePathBase = $role->exists ? (new \App\Services\Schedules\ScheduleUrls($role))->guestPathBase(true) : '';
        // Split by hand: parse_url() mangles a non-ASCII host on macOS.
        $scheduleLinkText = $scheduleUrl ? \App\Services\Links\WebAddresses::clean($scheduleUrl) : '';
        $scheduleLinkSlash = strpos($scheduleLinkText, '/');
        // An address with no path (a subdomain on hosted, a custom domain) is all host, and the kit
        // hides the host on a phone: there the whole address is the part to keep.
        $scheduleLinkHost = $scheduleLinkSlash === false ? '' : substr($scheduleLinkText, 0, $scheduleLinkSlash);
        $scheduleLinkPath = $scheduleLinkSlash === false ? $scheduleLinkText : substr($scheduleLinkText, $scheduleLinkSlash);

        // The tabs by name, for the save bar: "Unsaved: Details · Style".
        $shellTabs = [
            'section-details' => __('messages.details'),
            'section-address' => __('messages.venue_address'),
            'section-merge' => __('messages.merge_venue'),
            'section-style' => __('messages.schedule_style'),
            'section-page' => __('messages.page_content'),
            'section-subschedules' => __('messages.customize'),
            'section-engagement' => __('messages.engagement'),
            'section-tickets' => __('messages.tickets'),
            'section-settings' => __('messages.schedule_settings'),
            'section-sources' => __('messages.event_sources'),
            'section-integrations' => __('messages.integrations'),
        ];

        // A tab's line is the page's words around somebody's names: on a Hebrew or Arabic page it
        // runs right to left even when it starts with a Latin name ("Google, Outlook", "Stripe: ...").
        $summaryDir = is_rtl() ? 'rtl' : 'auto';

        // The words the tabs' and rows' one-line summaries are made of (see the page script).
        $summaryWords = [
            'aurora_still' => __('messages.aurora_still'),
            'none' => __('messages.none'),
            'comments' => __('messages.fan_comments_enabled'),
            'photos' => __('messages.fan_photos_enabled'),
            'videos_label' => __('messages.fan_videos_enabled'),
            'requests' => __('messages.requests'),
            'fan_content' => __('messages.fan_content'),
            'feedback' => __('messages.feedback'),
            'carpool' => __('messages.carpool'),
            'sponsors' => __('messages.sponsors'),
            'sponsors_hidden' => __('messages.sponsors_hidden'),
            'venue_map' => __('messages.venue_map'),
            'venue_map_starts_open' => __('messages.venue_map_starts_open'),
            'custom_css' => __('messages.custom_css'),
            'email' => __('messages.email'),
            'not_connected' => __('messages.settings_not_connected'),
            'gallery_prompt' => __('messages.gallery_add_first'),
            // Not the address: it is under the page's title, and the line holds some 25 characters.
            'settings_holds' => implode(', ', [__('messages.settings_group_new_events'), __('messages.notifications')]),
            'new_events' => __('messages.settings_group_new_events'),
            // An empty tab: a prompt where adding is the next step, a quiet state everywhere else.
            'prompt_address' => __('messages.summary_prompt_address'),
            'prompt_sources' => __('messages.summary_prompt_sources'),
            'nothing_added' => __('messages.summary_nothing_added'),
            'all_off' => __('messages.summary_all_off'),
            'defaults' => __('messages.summary_defaults'),
            'not_set_up' => __('messages.summary_not_set_up'),
            'none_connected' => __('messages.settings_none_connected'),
            'announcement' => __('messages.summary_announcement'),
            'background' => __('messages.background'),
            'subschedules' => __('messages.subschedules'),
            'custom_fields' => __('messages.custom_fields'),
            'categories' => __('messages.categories'),
            'custom_labels' => __('messages.custom_labels'),
            'feeds' => __('messages.feeds'),
            'has_feeds' => $role->exists && $role->subdomain && \App\Models\EventFeed::namesFor($role) !== [],
            'gallery_mode' => $galleryMode,
            'gallery_hidden' => __('messages.gallery_hidden_title'),
            // A row's line: one switch is On or Off, several are named or "All on" / "All off".
            'on' => __('messages.summary_on'),
            'off' => __('messages.summary_off'),
            'all_on' => __('messages.summary_all_on'),
            'week_starts' => __('messages.summary_week_starts', ['day' => ':day']),
            'hours_12' => __('messages.settings_12_hour'),
            'hours_24' => __('messages.settings_24_hour'),
            'past_events_hidden' => __('messages.summary_past_events_hidden'),
            'next_event_hidden' => __('messages.summary_next_event_hidden'),
            'approval_required' => __('messages.summary_approval_required'),
            'signup_panel' => __('messages.summary_signup_panel'),
            'notify_card' => __('messages.summary_notify_card'),
            'accessibility_widget' => __('messages.summary_accessibility_widget'),
            'promotions_hidden' => __('messages.summary_promotions_hidden'),
            'on_network' => __('messages.summary_on_network'),
            'default_sender' => __('messages.summary_default_sender'),
            'custom_text' => __('messages.summary_custom_text'),
            'default_text' => __('messages.summary_default_text'),
            'sync_to' => __('messages.sync_summary_to', ['calendar' => ':calendar']),
            'sync_from' => __('messages.sync_summary_from', ['calendar' => ':calendar']),
            'sync_both' => __('messages.sync_summary_both'),
            'sync_off' => __('messages.sync_summary_off'),
            'gallery_one' => trans_choice('messages.gallery_photo_count', 1, ['count' => 1]),
            'gallery_many' => trans_choice('messages.gallery_photo_count', 2, ['count' => ':count']),
            'money' => \App\Utils\MoneyUtils::displayRules(),
            // The saved direction, for a member who has no radios to read. Empty for an owner
            // whose account is not connected: the row offers to connect it, and says so.
            'google_direction' => auth()->id() === $role->user_id && ! auth()->user()?->google_token ? '' : (string) $role->sync_direction,
            'microsoft_direction' => auth()->id() === $role->user_id && ! auth()->user()?->microsoft_token ? '' : (string) $role->microsoft_sync_direction,
            // Page content and Tickets are said by what is in them, in the order of their rows.
            'social_links' => __('messages.social_links'),
            'videos' => __('messages.videos'),
            'gallery' => __('messages.gallery'),
            'accommodation' => __('messages.accommodation'),
            'ticket_presets' => __('messages.ticket_presets'),
            'gift_cards' => __('messages.tickets_row_gift_cards'),
            'reminders' => __('messages.ticket_reminders'),
            'mailing_list' => __('messages.engagement_row_mailing_list'),
            'auto_import' => __('messages.auto_import_settings'),
            'banner_is_pro' => $role->isPro(),
            'preset_default' => __('messages.ticket_preset_default'),
            'preset_team' => __('messages.ticket_presets_team_summary'),
            'gallery_count' => count($galleryState['images'] ?? []),
            'email_failing' => (new \App\Services\Schedules\ScheduleMailServer($role))->isEmailSettingsFailureActive() ? __('messages.email_settings_failed_warning_title') : '',
            // "Connected" is said of a schedule that syncs, not of an account that could.
            'google_connected' => (bool) $role->sync_direction,
            'microsoft_connected' => (bool) $role->microsoft_sync_direction,
            'caldav_connected' => (new \App\Services\Schedules\ScheduleCalendars($role))->hasCalDAVSettings(),
        ];
    @endphp

    {{-- The page's title with the schedule's public address under it, as on the event form. Cancel
         lives in the save bar, beside Save. --}}
    <div class="min-w-0 pb-6">
        {{-- Which schedule this is, where the page only said "Edit Schedule": there are usually
             several in the menu beside it. --}}
        <p class="event-eyebrow">{{ $title }}</p>
        <h2 class="page-title">
            {{ $role->name }}
        </h2>
        @if ($scheduleUrl)
        <div class="event-url-strip">
            <span class="event-url-text" dir="ltr">@if ($scheduleLinkHost !== '')<span class="event-url-host">{{ $scheduleLinkHost }}</span>@endif<span class="event-url-path">{{ $scheduleLinkPath }}</span></span>
            <button type="button" class="event-link" id="copy-schedule-link-btn" data-setup-share="link" data-copy-text="{{ $scheduleUrl }}" data-copied="{{ __('messages.copied') }}">{{ __('messages.copy') }}</button>
            <a href="{{ $scheduleUrl }}" target="_blank" rel="noopener" class="event-link">{{ __('messages.view') }}</a>
        </div>
        @endif
    </div>


    @if (! $role->isClaimed() && isset($mergeCandidates) && $mergeCandidates->count() > 0)
    {{-- The merge section's form, kept outside #edit-form (see that section) and placed before it so
         the section's inline script finds it while the page is still parsing. --}}
    <form id="merge-venue-form" action="{{ route('role.merge', ['subdomain' => $role->subdomain]) }}" method="POST">
        @csrf
    </form>
    @endif

    @if ($role->exists && $role->notification_email && ! $role->notification_email_verified_at)
    {{-- The shared notification address's resend button, outside #edit-form because forms cannot
         nest; the button in the Notifications tab points here with form="". --}}
    <form id="notification-email-resend-form" action="{{ route('role.notification_email.resend', ['subdomain' => $role->subdomain]) }}" method="POST">
        @csrf
    </form>
    @endif

    <form method="post"
        action="{{ $role->exists ? route('role.update', ['subdomain' => $role->subdomain]) : route('role.store') }}"
        enctype="multipart/form-data"
        novalidate
        id="edit-form">

        @csrf
        @if($role->exists)
        @method('put')
        @endif

        <div class="py-5">
            <div class="mx-auto lg:grid lg:grid-cols-12 lg:gap-6">
                <!-- Sidebar Navigation (hidden on small screens, visible on lg+) -->
                <div class="hidden lg:block lg:col-span-3">
                    <div class="sticky top-6">
                        <nav class="space-y-1">
                            <a href="#section-details" class="section-nav-link" data-section="section-details">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                </svg>
                                <span class="section-nav-text">
                                    <span>{{ __('messages.details') }}</span>
                                    <span class="section-nav-summary" data-summary="section-details"><bdi dir="{{ $summaryDir }}"></bdi></span>
                                </span>
                                <span class="section-nav-dot" data-dirty-dot="section-details" hidden></span>
                            </a>
                            {{-- Second for a curator: pulling events in from other schedules is the curator's main
                                 job, and this sat ninth. --}}
                            @if ($role->exists && $role->isCurator())
                            <a href="#section-sources" class="section-nav-link" data-section="section-sources">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 3.75H6.912a2.25 2.25 0 0 0-2.15 1.588L2.35 13.177a2.25 2.25 0 0 0-.1.661V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18v-4.162c0-.224-.034-.447-.1-.661L19.24 5.338a2.25 2.25 0 0 0-2.15-1.588H15M2.25 13.5h3.86a2.25 2.25 0 0 1 2.012 1.244l.256.512a2.25 2.25 0 0 0 2.013 1.244h3.218a2.25 2.25 0 0 0 2.013-1.244l.256-.512a2.25 2.25 0 0 1 2.013-1.244h3.859M12 3v8.25m0 0-3-3m3 3 3-3" />
                                </svg>
                                <span class="section-nav-text">
                                    <span>{{ __('messages.event_sources') }}</span>
                                    <span class="section-nav-summary" data-summary="section-sources"><bdi dir="{{ $summaryDir }}"></bdi></span>
                                </span>
                                <span class="section-nav-dot" data-dirty-dot="section-sources" hidden></span>
                            </a>
                            @endif
                            @if ($role->isVenue())
                            <a href="#section-address" class="section-nav-link" data-section="section-address">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
                                </svg>
                                <span class="section-nav-text">
                                    <span>{{ __('messages.venue_address') }}</span>
                                    <span class="section-nav-summary" data-summary="section-address"><bdi dir="{{ $summaryDir }}"></bdi></span>
                                </span>
                                <span class="section-nav-dot" data-dirty-dot="section-address" hidden></span>
                            </a>
                            @endif
                            @if ($role->isVenue() && ! $role->isClaimed() && isset($mergeCandidates) && $mergeCandidates->count() > 0)
                            {{-- This section had a header on a phone and no link here, so on a desktop it
                                 could only be reached by typing its address. --}}
                            <a href="#section-merge" class="section-nav-link" data-section="section-merge">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                                </svg>
                                <span class="section-nav-text">
                                    <span>{{ __('messages.merge_venue') }}</span>
                                    <span class="section-nav-summary" data-summary="section-merge"><bdi dir="{{ $summaryDir }}"></bdi></span>
                                </span>
                                <span class="section-nav-dot" data-dirty-dot="section-merge" hidden></span>
                            </a>
                            @endif
                            <a href="#section-style" class="section-nav-link" data-section="section-style">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.53 16.122a3 3 0 00-5.78 1.128 3 3 0 005.78-1.128zm0 0a15.998 15.998 0 003.388-1.62m-5.043-.025a15.994 15.994 0 011.622-3.395m3.42 3.42a15.995 15.995 0 004.764-4.648l3.876-5.814a1.151 1.151 0 00-1.597-1.597L14.146 6.32a15.996 15.996 0 00-4.649 4.763m3.42 3.42a6.776 6.776 0 00-3.42-3.42" />
                                </svg>
                                <span class="section-nav-text">
                                    <span>{{ __('messages.schedule_style') }}</span>
                                    <span class="section-nav-summary" data-summary="section-style"><bdi dir="{{ $summaryDir }}"></bdi></span>
                                </span>
                                <span class="section-nav-dot" data-dirty-dot="section-style" hidden></span>
                            </a>
                            @if ($role->exists)
                            <a href="#section-page" class="section-nav-link" data-section="section-page">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 7.125C2.25 6.504 2.754 6 3.375 6h6c.621 0 1.125.504 1.125 1.125v3.75c0 .621-.504 1.125-1.125 1.125h-6a1.125 1.125 0 01-1.125-1.125v-3.75zM14.25 8.625c0-.621.504-1.125 1.125-1.125h5.25c.621 0 1.125.504 1.125 1.125v8.25c0 .621-.504 1.125-1.125 1.125h-5.25a1.125 1.125 0 01-1.125-1.125v-8.25zM3.75 16.125c0-.621.504-1.125 1.125-1.125h5.25c.621 0 1.125.504 1.125 1.125v2.25c0 .621-.504 1.125-1.125 1.125h-5.25a1.125 1.125 0 01-1.125-1.125v-2.25z" />
                                </svg>
                                <span class="section-nav-text">
                                    <span>{{ __('messages.page_content') }}</span>
                                    <span class="section-nav-summary" data-summary="section-page"><bdi dir="{{ $summaryDir }}"></bdi></span>
                                </span>
                                <span class="section-nav-dot" data-dirty-dot="section-page" hidden></span>
                            </a>
                            @endif
                            <a href="#section-subschedules" class="section-nav-link" data-section="section-subschedules">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />
                                </svg>
                                <span class="section-nav-text">
                                    <span>{{ __('messages.customize') }}</span>
                                    <span class="section-nav-summary" data-summary="section-subschedules"><bdi dir="{{ $summaryDir }}"></bdi></span>
                                </span>
                                <span class="section-nav-dot" data-dirty-dot="section-subschedules" hidden></span>
                            </a>
                            <a href="#section-engagement" class="section-nav-link" data-section="section-engagement">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                                </svg>
                                <span class="section-nav-text">
                                    <span>{{ __('messages.engagement') }}</span>
                                    <span class="section-nav-summary" data-summary="section-engagement"><bdi dir="{{ $summaryDir }}"></bdi></span>
                                </span>
                                <span class="section-nav-dot" data-dirty-dot="section-engagement" hidden></span>
                            </a>
                            @if ($role->exists)
                            <a href="#section-tickets" class="section-nav-link" data-section="section-tickets">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 010 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 010-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375z" />
                                </svg>
                                <span class="section-nav-text">
                                    <span>{{ __('messages.tickets') }}</span>
                                    <span class="section-nav-summary" data-summary="section-tickets"><bdi dir="{{ $summaryDir }}"></bdi></span>
                                </span>
                                <span class="section-nav-dot" data-dirty-dot="section-tickets" hidden></span>
                            </a>
                            @endif
                            <a href="#section-settings" class="section-nav-link" data-section="section-settings">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <span class="section-nav-text">
                                    <span>{{ __('messages.schedule_settings') }}</span>
                                    <span class="section-nav-summary" data-summary="section-settings"><bdi dir="{{ $summaryDir }}"></bdi></span>
                                </span>
                                <span class="section-nav-dot" data-dirty-dot="section-settings" hidden></span>
                            </a>
                            <a href="#section-integrations" class="section-nav-link" data-section="section-integrations">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.25 6.087c0-.355.186-.676.401-.959.221-.29.349-.634.349-1.003 0-1.036-1.007-1.875-2.25-1.875s-2.25.84-2.25 1.875c0 .369.128.713.349 1.003.215.283.401.604.401.959v0a.64.64 0 0 1-.657.643 48.39 48.39 0 0 1-4.163-.3c.186 1.613.293 3.25.315 4.907a.656.656 0 0 1-.658.663v0c-.355 0-.676-.186-.959-.401a1.647 1.647 0 0 0-1.003-.349c-1.036 0-1.875 1.007-1.875 2.25s.84 2.25 1.875 2.25c.369 0 .713-.128 1.003-.349.283-.215.604-.401.959-.401v0c.31 0 .555.26.532.57a48.039 48.039 0 0 1-.642 5.056c1.518.19 3.058.309 4.616.354a.64.64 0 0 0 .657-.643v0c0-.355-.186-.676-.401-.959a1.647 1.647 0 0 1-.349-1.003c0-1.035 1.008-1.875 2.25-1.875 1.243 0 2.25.84 2.25 1.875 0 .369-.128.713-.349 1.003-.215.283-.4.604-.4.959v0c0 .333.277.599.61.58a48.1 48.1 0 0 0 5.427-.63 48.05 48.05 0 0 0 .582-4.717.532.532 0 0 0-.533-.57v0c-.355 0-.676.186-.959.401-.29.221-.634.349-1.003.349-1.035 0-1.875-1.007-1.875-2.25s.84-2.25 1.875-2.25c.37 0 .713.128 1.003.349.283.215.604.401.959.401v0a.656.656 0 0 0 .658-.663 48.422 48.422 0 0 0-.37-5.36c-1.886.342-3.81.574-5.766.689a.578.578 0 0 1-.61-.58v0Z" />
                                </svg>
                                <span class="section-nav-text">
                                    <span>{{ __('messages.integrations') }}</span>
                                    <span class="section-nav-summary" data-summary="section-integrations"><bdi dir="{{ $summaryDir }}"></bdi></span>
                                </span>
                                <span class="section-nav-dot" data-dirty-dot="section-integrations" hidden></span>
                            </a>
                        </nav>
                    </div>
                </div>

                <!-- Main Content Area -->
                <div class="lg:col-span-9 space-y-6 lg:space-y-0">
                <button type="button" class="mobile-section-header" data-section="section-details">
                    <span class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                        </svg>
                        <span class="section-nav-text">
                            <span>{{ __('messages.details') }}</span>
                            <span class="section-nav-summary" data-summary="section-details"><bdi dir="{{ $summaryDir }}"></bdi></span>
                        </span>
                        <span class="section-nav-dot" data-dirty-dot="section-details" hidden></span>
                    </span>
                    <svg class="w-5 h-5 text-gray-400 transition-transform duration-200 accordion-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>
                <div id="section-details" class="section-content">
                    <div class="form-kit-col">

                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-6 flex items-center gap-2">
                            <span class="section-heading-name inline-flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                </svg>
                                {{ __('messages.details') }}
                            </span>
                            @if ((config('services.google.gemini_key') || config('services.openai.api_key')) && !is_demo_mode())
                                @if ($role->isEnterprise())
                                    {{-- The 2026-11 redesign: a pill that says what it does, no icon. --}}
                                    <button type="button" data-modal-open="ai-schedule-details"
                                        class="ml-auto form-kit-ai"
                                        title="{{ __('messages.ai_details_generator') }}">
                                        {{ __('messages.write_with_ai') }}
                                    </button>
                                @elseif (config('app.hosted'))
                                    <button type="button" data-modal-open="upgrade-ai-details"
                                        class="ml-auto form-kit-ai is-locked"
                                        title="{{ __('messages.ai_details_generator') }}">
                                        {{ __('messages.write_with_ai') }}
                                    </button>
                                @endif
                            @endif
                        </h2>

                        @if(! $role->exists)
                        <input type="hidden" name="type" value="{{ $role->type }}"/>
                        @endif


                        <!-- Tab Content: General -->
                        <div id="details-tab-general" class="details-tab-content">

                        <div class="mb-6">
                            <x-input-label for="name" :value="__('messages.schedule_name')" />
                            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full"
                                :value="old('name', $role->name)" required data-action="update-preview-on-input" />
                            <x-input-error class="mt-2" :messages="$errors->get('name')" />
                        </div>

                        @if ($role->name_en)
                        <div class="mb-6">
                            <x-input-label for="name_en" :value="__('messages.name') . ' (' . $role->translationLanguageName() . ')'" />
                            <x-text-input id="name_en" name="name_en" type="text" class="mt-1 block w-full"
                                :value="old('name_en', $role->name_en)" />
                            <x-input-error class="mt-2" :messages="$errors->get('name_en')" />
                        </div>
                        @endif

                        <div class="mb-6">
                            <x-input-label for="short_description" :value="__('messages.short_description')" optional />
                            <x-text-input id="short_description" name="short_description" type="text" class="mt-1 block w-full"
                                :value="old('short_description', $role->short_description)" maxlength="200" />
                            <p class="event-hint mt-1">{{ __('messages.schedule_short_description_help', ['style' => __('messages.header_style_banner')]) }}</p>
                            <x-input-error class="mt-2" :messages="$errors->get('short_description')" />
                        </div>

                        @if ($role->short_description_en)
                        <div class="mb-6">
                            <x-input-label for="short_description_en" :value="__('messages.short_description') . ' (' . $role->translationLanguageName() . ')'" />
                            <x-text-input id="short_description_en" name="short_description_en" type="text" class="mt-1 block w-full"
                                :value="old('short_description_en', $role->short_description_en)" maxlength="200" />
                            <x-input-error class="mt-2" :messages="$errors->get('short_description_en')" />
                        </div>
                        @endif

                        <div class="mb-6">
                            {{-- The label and its line on one side, the editor's Write / Preview on the
                                 other (placed by attachEditorChrome in resources/js/editor-helpers.js). --}}
                            <div class="es-editor-head">
                                <div>
                                    <x-input-label for="description" :value="__('messages.description')" optional />
                                    <p class="event-hint">{{ __('messages.schedule_description_help') }}</p>
                                </div>
                                <div data-editor-modes="description"></div>
                            </div>
                            <textarea id="description" name="description" data-content-dir="{{ content_dir($role) }}"
                                class="html-editor mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">{{ old('description', $role->description) }}</textarea>
                            <x-input-error class="mt-2" :messages="$errors->get('description')" />
                        </div>


                        </div>

                        <div class="event-subrows">
                        <!-- Tab Content: Localization -->
                        <x-form-row group="details" tab="localization" :title="__('messages.language_and_time')" class="details-tab" />
                        <div id="details-tab-localization" class="event-subrow-body details-tab-content" hidden>

                        <div class="mb-6 {{ is_demo_mode() ? 'opacity-50 pointer-events-none' : '' }}">
                            <x-input-label for="language_code" :value="__('messages.language') " />
                            <select name="language_code" id="language_code" required {{ is_demo_mode() ? 'disabled' : '' }}
                                data-action="language-change"
                                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                @foreach(config('app.supported_languages') as $key => $value)
                                <option value="{{ $key }}" {{ $role->language_code == $key ? 'SELECTED' : '' }}>
                                    {{ __('messages.' . $value) }}
                                </option>
                                @endforeach
                            </select>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-2">{{ __('messages.language_help') }}</p>
                            <x-input-error class="mt-2" :messages="$errors->get('language_code')" />
                        </div>

                        <div class="mb-6 {{ is_demo_mode() ? 'opacity-50 pointer-events-none' : '' }}">
                            <x-toggle name="translation_enabled"
                                label="{{ __('messages.offer_translation') }}"
                                help="{{ __('messages.offer_translation_help') }}"
                                checked="{{ old('translation_enabled', $role->translation_language_code && $role->translation_language_code !== $role->language_code) }}"
                                :disabled="is_demo_mode()" />

                            <div id="translation-language-wrapper" class="mt-4 {{ old('translation_enabled', $role->translation_language_code && $role->translation_language_code !== $role->language_code) ? '' : 'hidden' }}">
                                <x-input-label for="translation_language_code" :value="__('messages.translate_into')" />
                                {{-- By name, as the reader's language sorts them, and starting on the
                                     schedule's country's language (App\Utils\TranslationTargets), not
                                     on the first code in the list. --}}
                                @php
                                    $suggestedTarget = \App\Utils\TranslationTargets::suggest($role);
                                    $chosenTarget = old('translation_language_code', $suggestedTarget);
                                @endphp
                                <select name="translation_language_code" id="translation_language_code" {{ is_demo_mode() ? 'disabled' : '' }}
                                    data-suggested="{{ $suggestedTarget }}"
                                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                    <option value="" disabled {{ $chosenTarget ? '' : 'selected' }}>{{ __('messages.choose_a_language') }}</option>
                                    @foreach(\App\Utils\TranslationTargets::options() as $key => $name)
                                    <option value="{{ $key }}" {{ $chosenTarget === $key ? 'selected' : '' }} {{ $key === $role->language_code ? 'hidden disabled' : '' }}>
                                        {{ $name }}
                                    </option>
                                    @endforeach
                                </select>
                                <x-input-error class="mt-2" :messages="$errors->get('translation_language_code')" />

                                <p class="mt-2 text-xs">
                                    <x-link href="{{ marketing_url('/docs/creating-schedules#details-translation') }}" target="_blank">{{ __('messages.learn_more') }}</x-link>
                                </p>

                                {{-- Where the glossary is, for whoever looks for it here. --}}
                                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                    {{ __('messages.glossary_hint') }}
                                    <x-link href="#details-tab-glossary" data-open-glossary>{{ __('messages.translation_glossary') }}</x-link>
                                </p>

                                {{-- How translation works, not a warning: the kit's information notice. --}}
                                <x-page-notice tone="info" class="mt-3">{{ __('messages.translation_language_notice') }}</x-page-notice>
                            </div>
                        </div>

                        <script {!! nonce_attr() !!}>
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
                            var disableWarning = @json(__('messages.translation_disable_warning'), JSON_UNESCAPED_UNICODE);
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
                        </script>

                        <div class="mb-6 {{ is_demo_mode() ? 'opacity-50 pointer-events-none' : '' }}">
                            <x-input-label for="timezone" :value="__('messages.timezone')" />
                            <select name="timezone" id="timezone" required {{ is_demo_mode() ? 'disabled' : '' }} data-searchable
                                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                <x-timezone-options :selected="old('timezone', $role->timezone)" />
                            </select>
                            <x-input-error class="mt-2" :messages="$errors->get('timezone')" />
                        </div>

                        <div class="mb-6">
                            <x-toggle name="use_24_hour_time" label="{{ __('messages.use_24_hour_time_format') }}"
                                checked="{{ old('use_24_hour_time', $role->use_24_hour_time) }}" />
                            <x-input-error class="mt-2" :messages="$errors->get('use_24_hour_time')" />
                        </div>

                            <div class="mb-6">
                                <x-input-label for="first_day_of_week" :value="__('messages.first_day_of_week')" />
                                <select name="first_day_of_week" id="first_day_of_week"
                                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                    @foreach ([0 => 'sunday', 1 => 'monday', 2 => 'tuesday', 3 => 'wednesday', 4 => 'thursday', 5 => 'friday', 6 => 'saturday'] as $value => $dayName)
                                    <option value="{{ $value }}" {{ old('first_day_of_week', $role->first_day_of_week ?? 0) == $value ? 'selected' : '' }}>
                                        {{ __('messages.' . $dayName) }}
                                    </option>
                                    @endforeach
                                </select>
                                <x-input-error class="mt-2" :messages="$errors->get('first_day_of_week')" />
                            </div>

                        </div>

                        <!-- Tab Content: Translation glossary -->
                        {{-- Names automatic translation keeps as written, and words with a fixed
                             translation (App\Services\TranslationGlossary). Shown only while the
                             schedule offers a second language; hidden, not removed, so the list is
                             still posted and switching translation off and on loses nothing. --}}
                        @php
                            $glossaryTranslationOn = (bool) old('translation_enabled', $role->translation_language_code && $role->translation_language_code !== $role->language_code);
                            $glossaryRows = old('glossary_submitted') ? array_values((array) old('glossary', [])) : \App\Services\TranslationGlossary::entries($role);
                            // The terms this page shows, so a save removes only those: one added
                            // from another tab meanwhile stays. Carried through a refused save.
                            $glossarySeen = old('glossary_seen_submitted') ? array_values((array) old('glossary_seen', [])) : array_column(\App\Services\TranslationGlossary::entries($role), 'term');
                            // An empty list starts with one empty row, so the first term is typed
                            // straight away. Posted empty, it is dropped (TranslationGlossary::save()).
                            if (! $glossaryRows) {
                                $glossaryRows = [['term' => '', 'translation' => null]];
                            }
                            // The language the second box is in: the one "Translate into" shows.
                            $glossaryTargetCode = old('translation_language_code', \App\Utils\TranslationTargets::suggest($role));
                            $glossaryTarget = \App\Utils\TranslationTargets::options()[$glossaryTargetCode] ?? __('messages.translate_into');
                        @endphp
                        <x-form-row group="details" tab="glossary" :title="__('messages.translation_glossary')" class="details-tab" :hidden="! $glossaryTranslationOn"
                            :summary="collect($glossaryRows)->pluck('term')->filter()->implode(', ') ?: __('messages.none')" :muted="! collect($glossaryRows)->pluck('term')->filter()->count()" />
                        <div id="details-tab-glossary" class="event-subrow-body details-tab-content" hidden>
                            <input type="hidden" name="glossary_submitted" value="1">
                            <input type="hidden" name="glossary_seen_submitted" value="1">
                            @foreach ($glossarySeen as $glossarySeenTerm)
                            <input type="hidden" name="glossary_seen[]" value="{{ $glossarySeenTerm }}">
                            @endforeach
                            <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">{{ __('messages.glossary_help') }}</p>

                            {{-- Which box is which, from a tablet up; on a phone the boxes stack and
                                 the placeholders say it. --}}
                            <div class="glossary-heads" aria-hidden="true">
                                <span>{{ __('messages.glossary_term') }}</span>
                                {{-- The language alone: "Translation (Portuguese (Brazil))" doubled its brackets.
                                     Follows "Translate into" before it is saved (the script below). --}}
                                <span data-glossary-language>{{ $glossaryTarget }}</span>
                            </div>
                            <div id="glossary-items" class="event-list sched-list" data-glossary-next="{{ count($glossaryRows) }}"
                                data-label="{{ __('messages.glossary_translation_into', ['language' => '__LANGUAGE__']) }}">
                                @foreach ($glossaryRows as $glossaryIndex => $glossaryRow)
                                <div class="event-list-row glossary-item" data-list-row>
                                    <div class="sched-label-fields has-second">
                                        <x-text-input type="text" name="glossary[{{ $glossaryIndex }}][term]" value="{{ $glossaryRow['term'] ?? '' }}"
                                            class="block w-full" maxlength="{{ \App\Services\TranslationGlossary::MAX_LENGTH }}"
                                            aria-label="{{ __('messages.glossary_term') }}" placeholder="{{ __('messages.glossary_term') }}" />
                                        <x-text-input type="text" name="glossary[{{ $glossaryIndex }}][translation]" value="{{ $glossaryRow['translation'] ?? '' }}"
                                            class="block w-full" maxlength="{{ \App\Services\TranslationGlossary::MAX_LENGTH }}"
                                            aria-label="{{ __('messages.glossary_translation_into', ['language' => $glossaryTarget]) }}" placeholder="{{ __('messages.glossary_keep_as_written') }}" />
                                    </div>
                                    <button type="button" data-action="remove-glossary-term" class="event-icon-btn is-remove" title="{{ __('messages.remove') }}" aria-label="{{ __('messages.remove') }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                                    </button>
                                </div>
                                @endforeach
                            </div>
                            <template id="glossary-row-template">
                                <div class="event-list-row glossary-item" data-list-row>
                                    <div class="sched-label-fields has-second">
                                        <input type="text" data-glossary-field="term" maxlength="{{ \App\Services\TranslationGlossary::MAX_LENGTH }}"
                                            aria-label="{{ __('messages.glossary_term') }}" placeholder="{{ __('messages.glossary_term') }}"
                                            dir="auto" autocomplete="off" class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                        <input type="text" data-glossary-field="translation" maxlength="{{ \App\Services\TranslationGlossary::MAX_LENGTH }}"
                                            aria-label="{{ __('messages.glossary_translation_into', ['language' => $glossaryTarget]) }}" placeholder="{{ __('messages.glossary_keep_as_written') }}"
                                            dir="auto" autocomplete="off" class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                    </div>
                                    <button type="button" data-action="remove-glossary-term" class="event-icon-btn is-remove" title="{{ __('messages.remove') }}" aria-label="{{ __('messages.remove') }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                                    </button>
                                </div>
                            </template>
                            <button type="button" id="add-glossary-term" class="mt-3 text-sm font-medium text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)]"
                                data-max="{{ \App\Services\TranslationGlossary::MAX_ENTRIES }}">
                                + {{ __('messages.glossary_add_term') }}
                            </button>
                            <x-input-error class="mt-2" :messages="$errors->get('glossary')" />
                            <x-input-error class="mt-2" :messages="$errors->get('glossary.*')" />
                        </div>
                        <script {!! nonce_attr() !!}>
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
                            var says = @json(__('messages.glossary_says_retranslate'), JSON_UNESCAPED_UNICODE);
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
                        </script>
                        <!-- End Tab Content: Translation glossary -->

                        <!-- Tab Content: Contact Info -->
                        <x-form-row group="details" tab="contact" :title="__('messages.contact_info')" class="details-tab" />
                        <div id="details-tab-contact" class="event-subrow-body details-tab-content" hidden>

                        <div class="mb-6">
                            <x-input-label for="email" :value="__('messages.email')" />
                            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full"
                                :value="old('email', $role->exists ? $role->email : $user->email)" required />
                            <x-input-error class="mt-2" :messages="$errors->get('email')" />
                        </div>

                        <div class="mb-6">
                            <x-toggle name="show_email" label="{{ __('messages.show_email_address') }}"
                                checked="{{ old('show_email', $role->show_email) }}" />
                            <x-input-error class="mt-2" :messages="$errors->get('show_email')" />
                        </div>

                        <div class="mb-6">
                            <x-input-label for="phone" :value="__('messages.phone_number')" optional />
                            <x-phone-input name="phone" id="role_phone" :value="old('phone', $role->phone)" :country="$role->country_code ?? 'us'" />
                            <x-input-error class="mt-2" :messages="$errors->get('phone')" />

                            @if (config('app.hosted') && $role->exists && $role->phone && !$role->phone_verified_at)
                            <div id="role-phone-verify-section">
                                <p class="text-sm mt-2 text-gray-800 dark:text-gray-200">
                                    {{ __('messages.your_phone_is_unverified') }}
                                </p>

                                @if (\App\Services\SmsService::isConfigured())
                                <div id="role-phone-verify-ui" class="mt-2">
                                    <x-secondary-button type="button" id="role-phone-send-code-btn">{{ __('messages.verify') }}</x-secondary-button>
                                    <p id="role-phone-sms-consent" class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('messages.sms_verify_consent', ['app' => config('app.name')]) }}</p>

                                    <div id="role-phone-code-input" style="display: none;" class="mt-2 flex items-center gap-2">
                                        <input type="text" id="role-phone-verification-code" maxlength="6" placeholder="000000"
                                            class="w-28 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-center tracking-widest" />
                                        <x-secondary-button type="button" id="role-phone-verify-code-btn">
                                            {{ __('messages.verify') }}
                                        </x-secondary-button>
                                    </div>

                                    <p id="role-phone-verify-message" class="mt-2 text-sm" style="display: none;"></p>
                                </div>
                                @endif
                            </div>
                            @endif
                        </div>

                        @if (old('phone', $role->phone))
                        <div class="mb-6">
                            <x-toggle name="show_phone" label="{{ __('messages.show_phone_number') }}"
                                checked="{{ old('show_phone', $role->show_phone) }}" />
                            <x-input-error class="mt-2" :messages="$errors->get('show_phone')" />
                        </div>
                        @endif

                        <div class="mb-6">
                            <x-input-label for="website" :value="__('messages.website')" optional />
                            <x-text-input id="website" name="website" type="url" class="mt-1 block w-full"
                                :value="old('website', $role->website)" />
                            <x-input-error class="mt-2" :messages="$errors->get('website')" />
                            {{-- Website and the social links are one strip of icons on the page, and Website is
                                 where an owner looks for them first. The link ends the sentence: x-link ends
                                 with a line break, which put a space before a period after it. --}}
                            @if ($role->exists)
                            @php [$linksHintBefore, $linksHintAfter] = array_pad(explode('__TAB__', __('messages.contact_links_hint', ['tab' => '__TAB__']), 2), 2, ''); @endphp
                            <p class="event-hint mt-2">{{ $linksHintBefore }}<x-link href="#section-page" data-form-jump="section-page">{{ __('messages.page_content') }}</x-link>{{ $linksHintAfter }}</p>
                            @endif
                        </div>

                        @if ($role->isCurator())
                        <div class="mb-6">
                            <x-input-label for="city" :value="__('messages.city')" optional />
                            <x-text-input id="city" name="city" type="text" class="mt-1 block w-full"
                                :value="old('city', $role->city)" autocomplete="off" />
                            <x-input-error class="mt-2" :messages="$errors->get('city')" />
                        </div>
                        @endif

                        @if ($role->isCurator() || $role->isTalent())
                        <div class="mb-6">
                            <x-input-label for="country_code" :value="__('messages.country')" />
                            <x-country-input id="country_code" name="country_code" :value="old('country_code', $role->country_code)" />
                            <x-input-error class="mt-2" :messages="$errors->get('country_code')" />
                        </div>
                        @endif

                        </div>

                        <!-- Tab Content: Announcement bar -->
                        {{-- Last of the rows: it is a Pro feature, and on Free the first tab used to open on
                             a disabled switch. A Pro owner reads the message in the row's line. --}}
                        <x-form-row group="details" tab="announcement" :title="__('messages.announcement_bar')" class="details-tab" :locked="$role->isPro() ? null : 'pro'" />
                        <div id="details-tab-announcement" class="event-subrow-body details-tab-content" hidden>
                        @php $bannerDisabled = ! $role->isPro(); @endphp

                        @if ($bannerDisabled)
                            <div class="mb-6 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3">
                                <p class="text-sm text-amber-800 dark:text-amber-200 flex items-start gap-2">
                                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                    <span>{{ __('messages.banner_pro_only') }}</span>
                                </p>
                            </div>
                        @endif

                        <div class="mb-6">
                            <x-toggle name="banner_enabled"
                                label="{{ __('messages.show_announcement_bar') }}"
                                checked="{{ old('banner_enabled', $role->banner_enabled) }}"
                                help="{{ __('messages.banner_enabled_help') }}"
                                :disabled="$bannerDisabled" />
                        </div>

                        <div class="mb-6" id="banner-message-wrapper" style="{{ old('banner_enabled', $role->banner_enabled) && ! $bannerDisabled ? '' : 'display: none;' }}">
                            <x-input-label for="banner_message" :value="__('messages.banner_message')" />
                            <textarea id="banner_message" name="banner_message"
                                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                                rows="3" dir="auto" maxlength="500"
                                placeholder="{{ __('messages.enter_banner_message') }}">{{ old('banner_message', $role->banner_message) }}</textarea>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-2">{{ __('messages.banner_message_hint') }}</p>
                            <x-input-error class="mt-2" :messages="$errors->get('banner_message')" />

                            @if ($role->banner_message_en)
                            <div class="mt-4">
                                <x-input-label for="banner_message_en" :value="__('messages.banner_message') . ' (' . $role->translationLanguageName() . ')'" />
                                <textarea id="banner_message_en" name="banner_message_en"
                                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                                    rows="3" dir="auto" maxlength="500">{{ old('banner_message_en', $role->banner_message_en) }}</textarea>
                                <x-input-error class="mt-2" :messages="$errors->get('banner_message_en')" />
                            </div>
                            @endif

                            <div class="mt-4">
                                <x-toggle name="banner_on_event_pages"
                                    label="{{ __('messages.banner_on_event_pages') }}"
                                    checked="{{ old('banner_on_event_pages', $role->banner_on_event_pages) }}"
                                    help="{{ __('messages.banner_on_event_pages_help') }}"
                                    :disabled="$bannerDisabled" />
                            </div>
                        </div>
                        </div>
                        <!-- End Tab Content: Announcement bar -->
                        </div>
                    </div>
                </div>

                @if ($role->exists && $role->isCurator())
                @php
                    $sourceRows = old('source_schedules') !== null
                        ? collect(old('source_schedules'))->map(fn ($subdomain, $i) => [
                            'subdomain' => $subdomain,
                            'group_id' => old('source_groups')[$i] ?? '',
                        ])->filter(fn ($row) => filled($row['subdomain']))->values()->all()
                        : ($sourceSchedules ?? collect())->map(fn ($source) => [
                            'subdomain' => $source->sourceRole->subdomain,
                            'group_id' => $source->group_id ? \App\Utils\UrlUtils::encodeId($source->group_id) : '',
                        ])->all();
                    $sourceNames = ($sourceSchedules ?? collect())->mapWithKeys(fn ($s) => [$s->sourceRole->subdomain => $s->sourceRole->name])->all();
                    $curatorGroupOptions = $role->groups->mapWithKeys(fn ($g) => [\App\Utils\UrlUtils::encodeId($g->id) => $g->name])->all();
                @endphp
                <button type="button" class="mobile-section-header" data-section="section-sources">
                    <span class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 3.75H6.912a2.25 2.25 0 0 0-2.15 1.588L2.35 13.177a2.25 2.25 0 0 0-.1.661V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18v-4.162c0-.224-.034-.447-.1-.661L19.24 5.338a2.25 2.25 0 0 0-2.15-1.588H15M2.25 13.5h3.86a2.25 2.25 0 0 1 2.012 1.244l.256.512a2.25 2.25 0 0 0 2.013 1.244h3.218a2.25 2.25 0 0 0 2.013-1.244l.256-.512a2.25 2.25 0 0 1 2.013-1.244h3.859M12 3v8.25m0 0-3-3m3 3 3-3" />
                        </svg>
                        <span class="section-nav-text">
                            <span>{{ __('messages.event_sources') }}</span>
                            <span class="section-nav-summary" data-summary="section-sources"><bdi dir="{{ $summaryDir }}"></bdi></span>
                        </span>
                        <span class="section-nav-dot" data-dirty-dot="section-sources" hidden></span>
                    </span>
                    <svg class="w-5 h-5 text-gray-400 transition-transform duration-200 accordion-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>
                <div id="section-sources" class="section-content lg:mt-0">
                    <div class="form-kit-col">
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-2 flex items-center gap-2">
                            <span class="section-heading-name inline-flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 3.75H6.912a2.25 2.25 0 0 0-2.15 1.588L2.35 13.177a2.25 2.25 0 0 0-.1.661V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18v-4.162c0-.224-.034-.447-.1-.661L19.24 5.338a2.25 2.25 0 0 0-2.15-1.588H15M2.25 13.5h3.86a2.25 2.25 0 0 1 2.012 1.244l.256.512a2.25 2.25 0 0 0 2.013 1.244h3.218a2.25 2.25 0 0 0 2.013-1.244l.256-.512a2.25 2.25 0 0 1 2.013-1.244h3.859M12 3v8.25m0 0-3-3m3 3 3-3" />
                                </svg>
                                {{ __('messages.event_sources') }}
                            </span>
                        </h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">{{ __('messages.event_sources_help') }}</p>

                        <div class="mb-6">
                            <div id="source-schedule-items"
                                 data-groups="{{ json_encode($curatorGroupOptions) }}"
                                 data-group-none="{{ __('messages.none') }}">
                                @foreach($sourceRows as $row)
                                    {{-- mb-4, not mb-2: the count line below sits mt-1 off its own
                                         select, so the gap BETWEEN rows has to be clearly larger or
                                         the count reads as a label on the next source. --}}
                                    <div class="mb-4 relative" data-source-row>
                                        <div class="flex items-center">
                                            <input type="text" data-source-search
                                                   value="{{ isset($sourceNames[$row['subdomain']]) ? $sourceNames[$row['subdomain']] . ' (' . $row['subdomain'] . ')' : $row['subdomain'] }}"
                                                   placeholder="{{ __('messages.search_schedules_autocomplete') }}"
                                                   class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm bg-gray-50 dark:bg-gray-800"
                                                   readonly autocomplete="off" />
                                            <button type="button" data-action="remove-parent-item" title="{{ __('messages.remove') }}" aria-label="{{ __('messages.remove') }}"
                                                    class="ms-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 text-lg leading-none">&times;</button>
                                        </div>
                                        <input type="hidden" name="source_schedules[]" value="{{ $row['subdomain'] }}" />
                                        @if (count($curatorGroupOptions))
                                        <select name="source_groups[]" aria-label="{{ __('messages.subschedule') }}" title="{{ __('messages.subschedule') }}"
                                                class="mt-2 block w-full text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                            <option value="">{{ __('messages.none') }}</option>
                                            @foreach($curatorGroupOptions as $groupHash => $groupName)
                                            <option value="{{ $groupHash }}" {{ $row['group_id'] === $groupHash ? 'selected' : '' }}>{{ $groupName }}</option>
                                            @endforeach
                                        </select>
                                        @else
                                        <input type="hidden" name="source_groups[]" value="" />
                                        @endif
                                        @php $sourceCount = ($sourceEventCounts ?? [])[$row['subdomain']] ?? null; @endphp
                                        @if ($sourceCount !== null)
                                        {{-- Saved sources only. A source already saved still shows its count when
                                             the rows are rebuilt from old() after a failed save, since the map is
                                             keyed by subdomain; only a genuinely new row falls through to null,
                                             where "0" would read as a failure rather than as "not saved yet". --}}
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            {{ trans_choice('messages.source_events_on_calendar', $sourceCount, ['count' => number_format($sourceCount)]) }}
                                        </p>
                                        @endif
                                        <div data-source-dropdown class="hidden absolute left-0 right-0 mt-1 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl shadow-lg max-h-60 overflow-y-auto z-50"></div>
                                    </div>
                                @endforeach
                            </div>
                            {{-- Always submitted, so clearing the list to empty is distinguishable from a
                                 save that never rendered this section. --}}
                            <input type="hidden" name="source_schedules_submitted" value="1" />
                            <button type="button" data-action="add-source-schedule" class="event-link">
                                + {{ __('messages.add_source_schedule') }}
                            </button>
                            <x-input-error class="mt-2" :messages="$errors->get('source_schedules')" />
                        </div>

                        @if (isset($suggestedSources) && $suggestedSources->count())
                        <div class="mb-6">
                            <x-input-label :value="__('messages.suggested_sources')" />
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400 mb-3">{{ __('messages.suggested_sources_help') }}</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach($suggestedSources as $suggestion)
                                <button type="button" data-action="add-suggested-source"
                                        data-subdomain="{{ $suggestion->subdomain }}"
                                        data-name="{{ $suggestion->name }}"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 text-sm rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-all duration-200">
                                    + <span dir="auto">{{ $suggestion->name }}</span>
                                </button>
                                @endforeach
                            </div>
                        </div>
                        @endif
                    </div>
                </div>
                @endif

                @if ($role->isVenue())
                <button type="button" class="mobile-section-header" data-section="section-address">
                    <span class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
                        </svg>
                        <span class="section-nav-text">
                            <span>{{ __('messages.venue_address') }}</span>
                            <span class="section-nav-summary" data-summary="section-address"><bdi dir="{{ $summaryDir }}"></bdi></span>
                        </span>
                        <span class="section-nav-dot" data-dirty-dot="section-address" hidden></span>
                    </span>
                    <svg class="w-5 h-5 text-gray-400 transition-transform duration-200 accordion-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>
                <div id="section-address" class="section-content lg:mt-0">
                    <div class="form-kit-col">

                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-6 flex items-center gap-2">
                            <span class="section-heading-name inline-flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
                                </svg>
                                {{ __('messages.venue_address') }}
                            </span>
                        </h2>

                        <p class="event-hint mb-4">{{ __('messages.address_is_public') }}</p>

                        <div class="mb-6">
                            <x-input-label for="address1" :value="__('messages.street_address')" />
                            <x-text-input id="address1" name="address1" type="text" class="mt-1 block w-full"
                                :value="old('address1', $role->address1)" autocomplete="off" required />
                            <x-input-error class="mt-2" :messages="$errors->get('address1')" />
                        </div>

                        <div class="event-grid2 mb-6">
                            <div>
                                <x-input-label for="city" :value="__('messages.city')" />
                                <x-text-input id="city" name="city" type="text" class="mt-1 block w-full"
                                    :value="old('city', $role->city)" autocomplete="off" />
                                <x-input-error class="mt-2" :messages="$errors->get('city')" />
                            </div>
                            <div>
                                <x-input-label for="state" :value="__('messages.state_province')" optional />
                                <x-text-input id="state" name="state" type="text" class="mt-1 block w-full"
                                    :value="old('state', $role->state)" autocomplete="off" />
                                <x-input-error class="mt-2" :messages="$errors->get('state')" />
                            </div>
                        </div>

                        <div class="event-grid2 mb-6">
                            <div>
                                <x-input-label for="postal_code" :value="__('messages.postal_code')" optional />
                                <x-text-input id="postal_code" name="postal_code" type="text" class="mt-1 block w-full"
                                    :value="old('postal_code', $role->postal_code)" autocomplete="off" />
                                <x-input-error class="mt-2" :messages="$errors->get('postal_code')" />
                            </div>
                            <div>
                                <x-input-label for="country_code" :value="__('messages.country')" />
                                <x-country-input id="country_code" name="country_code" :value="old('country_code', $role->country_code)" />
                                <x-input-error class="mt-2" :messages="$errors->get('country_code')" />
                            </div>
                        </div>


                        <div class="mb-6">
                            <div class="flex items-center space-x-4">
                                <x-secondary-button id="view_map_button">{{ __('messages.view_map') }}</x-secondary-button>
                                @if (config('services.google.backend'))
                                <x-secondary-button id="validate_button">{{ __('messages.validate_address') }}</x-secondary-button>
                                <x-secondary-button id="accept_button" class="hidden">{{ __('messages.accept') }}</x-secondary-button>
                                @endif
                            </div>
                        </div>

                        <div id="address_response" class="mb-6 hidden text-gray-900 dark:text-gray-100"></div>
                        {{-- What "View map" could not do, said here and not in a dialog. Emptied by the
                             next press of either button (see the page script). --}}
                        <p id="address_note" class="sched-inline-error" role="alert"></p>

                    </div>
                </div>

                @if (! $role->isClaimed() && isset($mergeCandidates) && $mergeCandidates->count() > 0)
                <button type="button" class="mobile-section-header" data-section="section-merge">
                    <span class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                        </svg>
                        <span class="section-nav-text">
                            <span>{{ __('messages.merge_venue') }}</span>
                            <span class="section-nav-summary" data-summary="section-merge"><bdi dir="{{ $summaryDir }}"></bdi></span>
                        </span>
                        <span class="section-nav-dot" data-dirty-dot="section-merge" hidden></span>
                    </span>
                    <svg class="w-5 h-5 text-gray-400 transition-transform duration-200 accordion-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>
                <div id="section-merge" class="section-content lg:mt-0">
                    <div class="form-kit-col">

                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-2 flex items-center gap-2">
                            <span class="section-heading-name inline-flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                                </svg>
                                {{ __('messages.merge_venue') }}
                            </span>
                        </h2>
                        <p class="text-sm text-gray-600 dark:text-gray-400 mb-6">{{ __('messages.merge_venue_help') }}</p>

                        @if ($mergeSuggestion)
                        <div class="mb-6 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3 flex items-start gap-3">
                            <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                            </svg>
                            <div class="text-sm text-gray-800 dark:text-gray-200">
                                {!! str_replace(':name', '<strong>'.e($mergeSuggestion->getDisplayName(false)).'</strong>', __('messages.possible_duplicate_venue')) !!}
                            </div>
                        </div>
                        @endif

                        {{-- The <form> itself sits above #edit-form. Nested inside it, the browser dropped
                             its start tag and its end tag closed #edit-form early, so every field after
                             this section fell out of the schedule's save and the merge button had no
                             form to submit. These controls reach it through form="merge-venue-form". --}}
                        <div>
                            <div class="mb-6">
                                <x-input-label for="merge_target_subdomain" :value="__('messages.merge_into')" />
                                <select id="merge_target_subdomain"
                                        name="target_subdomain"
                                        form="merge-venue-form"
                                        data-searchable
                                        class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                    <option value="">{{ __('messages.please_select') }}</option>
                                    @foreach ($mergeCandidates as $candidate)
                                    <option value="{{ $candidate->subdomain }}" {{ $mergeSuggestion && $mergeSuggestion->id === $candidate->id ? 'selected' : '' }}>
                                        {{ $candidate->name }}@if ($candidate->city && $candidate->city !== $candidate->name), {{ $candidate->city }}@endif
                                    </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <x-danger-button id="merge-venue-button" type="button" form="merge-venue-form">{{ __('messages.merge_venue') }}</x-danger-button>
                            </div>
                        </div>
                    </div>
                </div>

                <script {!! nonce_attr() !!}>
                (function() {
                    var form = document.getElementById('merge-venue-form');
                    var button = document.getElementById('merge-venue-button');
                    var select = document.getElementById('merge_target_subdomain');
                    if (!form || !button || !select) return;

                    button.addEventListener('click', function() {
                        var targetSubdomain = select.value;
                        if (!targetSubdomain) {
                            alert(@json(__('messages.please_select')));
                            return;
                        }

                        var previewUrl = '{{ route('role.merge_preview', ['subdomain' => $role->subdomain]) }}?target_subdomain=' + encodeURIComponent(targetSubdomain);
                        fetch(previewUrl, {
                            headers: { 'Accept': 'application/json' },
                        })
                        .then(function(res) { return res.json().then(function(body) { return { ok: res.ok, body: body }; }); })
                        .then(function(result) {
                            if (!result.ok) {
                                alert(result.body.error || @json(__('messages.an_error_occurred')));
                                return;
                            }
                            var msg = @json(__('messages.confirm_merge_venue'))
                                .replace(':count', result.body.event_count)
                                .replace(':source', result.body.source_name)
                                .replace(':target', result.body.target_name);
                            if (result.body.overlap_count > 0) {
                                msg += '\n\n' + @json(__('messages.merge_overlap_warning'))
                                    .replace(':count', result.body.overlap_count);
                            }
                            if (confirm(msg)) {
                                form.submit();
                            }
                        })
                        .catch(function() {
                            alert(@json(__('messages.an_error_occurred')));
                        });
                    });
                })();
                </script>
                @endif
                @endif

                <button type="button" class="mobile-section-header" data-section="section-style">
                    <span class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.53 16.122a3 3 0 00-5.78 1.128 3 3 0 005.78-1.128zm0 0a15.998 15.998 0 003.388-1.62m-5.043-.025a15.994 15.994 0 011.622-3.395m3.42 3.42a15.995 15.995 0 004.764-4.648l3.876-5.814a1.151 1.151 0 00-1.597-1.597L14.146 6.32a15.996 15.996 0 00-4.649 4.763m3.42 3.42a6.776 6.776 0 00-3.42-3.42" />
                        </svg>
                        <span class="section-nav-text">
                            <span>{{ __('messages.schedule_style') }}</span>
                            <span class="section-nav-summary" data-summary="section-style"><bdi dir="{{ $summaryDir }}"></bdi></span>
                        </span>
                        <span class="section-nav-dot" data-dirty-dot="section-style" hidden></span>
                    </span>
                    <svg class="w-5 h-5 text-gray-400 transition-transform duration-200 accordion-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>
                @php
                    // What the Style tab's islands are told. Built here, not inside a directive:
                    // a multi-line array argument does not compile.
                    // The public page's own words, in each language, because the preview speaks the
                    // schedule's language (the one picked on Details), not the admin's.
                    $styleFollowWords = [];
                    $stylePageWords = [];
                    foreach (array_keys(config('app.supported_languages')) as $styleLanguage) {
                        $styleFollowWords[$styleLanguage] = __('messages.follow', [], $styleLanguage);
                        $stylePageWords[$styleLanguage] = [
                            'share' => __('messages.share', [], $styleLanguage),
                            'details' => __('messages.details', [], $styleLanguage),
                            'upcoming' => __('messages.upcoming_events', [], $styleLanguage),
                            'list' => __('messages.list', [], $styleLanguage),
                            'calendar' => __('messages.calendar', [], $styleLanguage),
                        ];
                    }
                    $styleLabels = [
                        'preview' => __('messages.preview'),
                        'light' => __('messages.theme_light'),
                        'dark' => __('messages.theme_dark'),
                        'viewSchedule' => __('messages.view_schedule'),
                        'notSaved' => __('messages.list_animation_unsaved'),
                        'search' => __('messages.search'),
                        'noResults' => __('messages.no_results_found'),
                        'showAll' => __('messages.show_all'),
                        'showLess' => __('messages.show_less'),
                        'change' => __('messages.change'),
                        'remove' => __('messages.remove'),
                        'chooseFile' => __('messages.choose_file'),
                        'uploadImage' => __('messages.upload_image'),
                        'custom' => __('messages.custom'),
                        'color' => __('messages.color'),
                    ];
                    $styleProps = fn (array $props) => json_encode($props, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
                    // Ten colours to start an accent from, and ten quiet grounds for a plain background.
                    $styleAccentPresets = ['#EF4444', '#F97316', '#EAB308', '#22C55E', '#14B8A6', '#0EA5E9', '#4E81FA', '#A855F7', '#EC4899', '#111827'];
                    $styleGroundPresets = ['#FFFFFF', '#F3F4F6', '#E7E5E4', '#FDF6E3', '#FCE7F3', '#DBEAFE', '#DCFCE7', '#374151', '#111827', '#000000'];
                    // The picture choices a refused save had made come back, as every other choice
                    // on this tab does: these two were read from the stored schedule alone.
                    // A posted "Custom" is an empty value, which comes back as null: so whether it was
                    // posted at all is asked of the flashed input itself, not of old()'s answer.
                    $styleOld = session()->getOldInput();
                    $styleScalar = fn ($value) => is_scalar($value) ? (string) $value : '';
                    $effectiveHeaderImage = array_key_exists('header_image', $styleOld) ? $styleScalar($styleOld['header_image']) : (string) $role->header_image;
                    $headerImageIsNone = $effectiveHeaderImage === 'none' || ($effectiveHeaderImage === '' && ! $role->header_image_url);
                    $effectiveBackgroundImage = array_key_exists('background_image', $styleOld) ? $styleScalar($styleOld['background_image']) : (string) $role->background_image;
                    // Aurora (App\Utils\Aurora): what the stored schedule draws, and what a refused
                    // save had chosen. A schedule with no stored seed shows the one its id gives it,
                    // so the arrangement on the page and in the preview is the same one.
                    $auroraNow = \App\Utils\Aurora::for($role);
                    $auroraSetting = $role->auroraSetting;
                    $auroraPalette = $styleScalar(old('aurora_palette', $auroraSetting->palette ?: 'accent'));
                    $auroraSeed = $styleScalar(old('aurora_seed', (string) $auroraNow->seed));
                    $auroraOwn = \App\Utils\Aurora::colorList($auroraSetting->palette === 'custom' ? $auroraSetting->colors : null);
                    $auroraCustom = [
                        $styleScalar(old('aurora_color1', $auroraOwn[0] ?? '#14b8a6')),
                        $styleScalar(old('aurora_color2', $auroraOwn[1] ?? '#0ea5e9')),
                        $styleScalar(old('aurora_color3', $auroraOwn[2] ?? '#a855f7')),
                    ];
                    $auroraMotion = old('aurora_submitted') ? (bool) old('aurora_motion') : (bool) $auroraSetting->motion;
                    $auroraPaletteChoices = array_merge(
                        ['accent' => __('messages.aurora_from_accent'), 'header' => __('messages.aurora_match_header')],
                        collect(\App\Utils\Aurora::PALETTES)->mapWithKeys(fn ($palette, $key) => [$key => __('messages.aurora_palette_'.$key)])->all(),
                        ['custom' => __('messages.custom')],
                    );
                    $auroraData = $styleProps([
                        'palettes' => \App\Utils\Aurora::PALETTES,
                        'compositions' => \App\Utils\Aurora::COMPOSITIONS,
                        // The header picture's colours as the server reads them (the CDN will not
                        // let the page's canvas read an upload), so Match header previews true.
                        'headerColors' => $role->exists ? (\App\Utils\Aurora::cachedHeaderColors($role) ?? []) : [],
                    ]);
                @endphp
                {{-- The pickers of this tab (the font list, the gradients, the two walls of pictures,
                     the hex fields, the preview) are small Vue islands on EMPTY elements
                     (resources/js/style-studio.js). Each is a view of a field that stays in this
                     markup and carries the value: it sets the field and dispatches input and change,
                     and never when it starts. What is marked st-native is out of sight while the
                     islands run (the st-js class, which this page's script takes off again if they
                     never start). Styles: role/partials/style-studio-styles. --}}
                <div id="section-style" class="section-content lg:mt-0 st-js"
                    data-font-base="{{ asset('vendor/fonts') }}"
                    data-header-thumbs="{{ asset('images/headers/thumbs') }}"
                    data-background-thumbs="{{ asset('images/backgrounds/thumbs') }}"
                    data-aurora="{{ $auroraData }}">
                    <div>

                    <div class="st-wrap">

                    <h2 class="st-head text-lg font-semibold text-gray-900 dark:text-gray-100 mb-6 flex items-center gap-2">
                        <span class="section-heading-name inline-flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.53 16.122a3 3 0 00-5.78 1.128 3 3 0 005.78-1.128zm0 0a15.998 15.998 0 003.388-1.62m-5.043-.025a15.994 15.994 0 011.622-3.395m3.42 3.42a15.995 15.995 0 004.764-4.648l3.876-5.814a1.151 1.151 0 00-1.597-1.597L14.146 6.32a15.996 15.996 0 00-4.649 4.763m3.42 3.42a6.776 6.776 0 00-3.42-3.42" />
                            </svg>
                            {{ __('messages.schedule_style') }}
                        </span>
                        @if ((config('services.google.gemini_key') || config('services.openai.api_key')) && !is_demo_mode())
                            @if ($role->isEnterprise())
                                <button type="button" data-modal-open="ai-style-generator"
                                    class="ml-auto form-kit-ai st-ai-pill"
                                    title="{{ __('messages.ai_style_generator') }}">
                                    {{ __('messages.style_with_ai') }}
                                </button>
                            @elseif (config('app.hosted'))
                                <button type="button" data-modal-open="upgrade-ai-style"
                                    class="ml-auto form-kit-ai is-locked st-ai-pill"
                                    title="{{ __('messages.ai_style_generator') }}">
                                    {{ __('messages.style_with_ai') }}
                                </button>
                            @endif
                        @endif
                    </h2>
                    {{-- A mark at the foot of the heading: once it has gone under the top bar, the
                         preview is holding its place (style-studio.js, class is-stuck). --}}
                    <span class="st-mark" aria-hidden="true"></span>

                    <!-- Preview: beside the fields from 1280px, a strip under the heading below that -->
                    <div class="st-side">
                        <div class="vue-style-preview" data-props="{{ $styleProps([
                            'events' => $listAnimationPreviewEvents ?? [],
                            'followWords' => $styleFollowWords,
                            'pageWords' => $stylePageWords,
                            'guestUrl' => $role->exists ? $role->getGuestUrl() : '',
                            'labels' => $styleLabels,
                        ]) }}"></div>
                    </div>

                    <div class="st-main">

                    <!-- Branding: always on the page -->
                    <div id="style-content-branding">
                            <div class="mb-6">
                                <x-input-label :value="__('messages.profile_image')" />
                                <input id="profile_image" name="profile_image" type="file" class="hidden"
                                    accept="image/png, image/jpeg" data-file-trigger="profile_image" data-filename-target="profile_image_filename" data-preview-target="profile_image_preview" />
                                {{-- The tile and the words beside it. Change is offered while a picture
                                     is stored: it used to take deleting the stored one first. The three
                                     ids are the ones the page's script, the AI generator and the browser
                                     tests go by: _choose (the chooser), _preview_clear (a picture that
                                     was just chosen) and _existing (the stored one). --}}
                                <div class="st-logo">
                                    <button type="button" class="st-logo-tile" id="profile_image_tile" data-trigger-file-input="profile_image" aria-label="{{ __('messages.choose_file') }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />
                                        </svg>
                                        @if ($role->profile_image_url)
                                        <img id="profile_image_stored" src="{{ $role->profile_image_url }}" alt="" />
                                        @endif
                                        <img id="profile_image_preview" src="#" alt="" style="display: none;" />
                                    </button>
                                    <div class="st-logo-actions">
                                        <div id="profile_image_choose">
                                            <button type="button" class="event-link" id="profile_image_change" data-trigger-file-input="profile_image"
                                                data-choose="{{ __('messages.choose_file') }}" data-change="{{ __('messages.change') }}">{{ $role->profile_image_url ? __('messages.change') : __('messages.choose_file') }}</button>
                                        </div>
                                        <div id="profile_image_preview_clear" style="display: none;">
                                            <button type="button" class="event-link is-danger" data-clear-file-input="profile_image" data-clear-preview="profile_image_preview" data-clear-filename="profile_image_filename">{{ __('messages.remove') }}</button>
                                        </div>
                                        @if ($role->profile_image_url)
                                        <div id="profile_image_existing">
                                            <button type="button" class="event-link is-danger"
                                                data-delete-image-url="{{ route('role.delete_image', ['subdomain' => $role->subdomain, 'image_type' => 'profile']) }}"
                                                data-delete-image-token="{{ csrf_token() }}"
                                                data-delete-image-stored="profile_image_stored">{{ __('messages.remove') }}</button>
                                        </div>
                                        @endif
                                        <span id="profile_image_filename" class="st-logo-name"></span>
                                        <span class="st-logo-hint">{{ __('messages.square_images_work_best') }}</span>
                                    </div>
                                </div>
                                <x-input-error class="mt-2" :messages="$errors->get('profile_image')" />
                                <p id="profile_image_size_warning" class="mt-2 text-sm text-red-600 dark:text-red-400" style="display: none;">
                                    {{ __('messages.image_size_warning') }}
                                </p>
                            </div>

                            <div class="mb-6">
                                <x-input-label for="accent_color" :value="__('messages.accent_color')" />
                                <div class="st-color">
                                    <x-text-input id="accent_color" name="accent_color" type="color" class="st-well"
                                        :value="old('accent_color', $role->accent_color)" data-action="update-preview-on-input" />
                                    <div class="vue-style-color" data-props="{{ $styleProps(['field' => 'accent_color', 'label' => __('messages.accent_color'), 'presets' => $styleAccentPresets]) }}"></div>
                                </div>
                                <x-input-error class="mt-2" :messages="$errors->get('accent_color')" />
                            </div>

                            <div class="mb-6">
                                <x-input-label for="font_family" :value="__('messages.font')" />
                                <select id="font_family" name="font_family" data-action="font-family-change"
                                    class="st-native mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                    @foreach($fonts as $font)
                                    <option value="{{ $font->value }}"
                                        {{ $role->font_family == $font->value ? 'SELECTED' : '' }}>
                                        {{ $font->label }}</option>
                                    @endforeach
                                </select>
                                <div class="vue-style-font" data-props="{{ $styleProps(['field' => 'font_family', 'labels' => $styleLabels]) }}"></div>
                                <x-input-error class="mt-2" :messages="$errors->get('font_family')" />
                            </div>
                    </div>

                    <div class="event-subrows">
                    {{-- The rows follow the page from top to bottom: its header, the ground behind
                         it, the events on it, then CSS of the owner's own. Their ids are the ones
                         Help, the setup guide and links from other pages name. --}}

                    <!-- Header -->
                    <x-form-row group="style" tab="advanced" :title="__('messages.style_row_header')" pane="style-content-advanced" class="style-tab-button" id="style-tab-advanced" chip />
                    <div id="style-content-advanced" class="event-subrow-body" hidden>
                            <!-- Header Style -->
                            <div class="mb-6">
                                <x-input-label :value="__('messages.header_style')" />
                                @php $currentHeaderStyle = old('header_style', (new \App\View\Schedules\ScheduleLook($role))->headerStyle()); @endphp
                                <div class="mt-2 event-pills flex-wrap">
                                    @foreach(['banner', 'compact'] as $hs)
                                    <label class="event-pill" for="header_style_{{ $hs }}">
                                        <input type="radio"
                                            id="header_style_{{ $hs }}"
                                            name="header_style"
                                            value="{{ $hs }}"
                                            data-action="header-style-change"
                                            {{ $currentHeaderStyle === $hs ? 'checked' : '' }}
                                            class="sr-only">
                                        <span>{{ __('messages.header_style_' . $hs) }}</span>
                                    </label>
                                    @endforeach
                                </div>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ __('messages.header_style_help') }}</p>
                                <x-input-error class="mt-2" :messages="$errors->get('header_style')" />
                            </div>

                            {{-- The header image belongs to the Banner style. With Compact chosen its
                                 pictures give way to one line that says so; the choice is kept. --}}
                            <div class="mb-6" id="style_header_image">
                                <x-input-label for="header_image" :value="__('messages.header_image')" />
                                <select id="header_image" name="header_image"
                                    class="st-native mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                                    data-action="header-image-input">
                                    <option value="none" {{ $headerImageIsNone ? 'SELECTED' : '' }}>
                                        {{ __('messages.none') }}</option>
                                    <option value="gradient" {{ $effectiveHeaderImage === 'gradient' ? 'SELECTED' : '' }}>
                                        {{ __('messages.header_image_gradient') }}</option>
                                    <option value="logos" {{ $effectiveHeaderImage === 'logos' ? 'SELECTED' : '' }}>
                                        {{ $role->isVenue() ? __('messages.header_image_logos_talent') : __('messages.header_image_logos_venue') }}</option>
                                    @foreach($headers as $header => $name)
                                    <option value="{{ $header }}"
                                        {{ ! $headerImageIsNone && (string) $effectiveHeaderImage === (string) $header ? 'SELECTED' : '' }}>
                                        {{ $name }}</option>
                                    @endforeach
                                </select>
                                <div class="vue-style-wall" data-props="{{ $styleProps([
                                    'field' => 'header_image',
                                    'kind' => 'header',
                                    'label' => __('messages.header_image'),
                                    'labels' => $styleLabels,
                                ]) }}"></div>

                                <div id="logo_wall_settings" style="display:none;">
                                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                                        {{ $role->isVenue() ? __('messages.header_image_logos_help_venue') : __('messages.header_image_logos_help') }}
                                    </p>
                                    @if ($logoWallRoles->isEmpty())
                                    <div class="mt-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3 flex items-start gap-2">
                                        <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                        </svg>
                                        <div class="text-sm text-gray-800 dark:text-gray-200">
                                            {{ $role->isVenue() ? __('messages.logo_wall_empty_warning_venue') : __('messages.logo_wall_empty_warning') }}
                                        </div>
                                    </div>
                                    @else
                                    <div class="mt-3">
                                        <x-input-label :value="__('messages.logo_wall_order')" />
                                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ __('messages.logo_wall_order_help') }}</p>
                                        <input type="hidden" name="logo_wall_order" id="logo_wall_order_input" value="" />
                                        <ul id="logo-wall-list" class="mt-2 space-y-1">
                                            @foreach ($logoWallRoles as $wallRole)
                                            <li class="flex items-center gap-3 p-2 rounded-lg bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700"
                                                data-role-id="{{ \App\Utils\UrlUtils::encodeId($wallRole->id) }}">
                                                <span class="drag-handle cursor-grab text-gray-400 dark:text-gray-500 flex-shrink-0">
                                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                                                        <path d="M7 2a2 2 0 1 1 .001 3.999A2 2 0 0 1 7 2zm0 6a2 2 0 1 1 .001 3.999A2 2 0 0 1 7 8zm0 6a2 2 0 1 1 .001 3.999A2 2 0 0 1 7 14zm6-12a2 2 0 1 1 .001 3.999A2 2 0 0 1 13 2zm0 6a2 2 0 1 1 .001 3.999A2 2 0 0 1 13 8zm0 6a2 2 0 1 1 .001 3.999A2 2 0 0 1 13 14z"/>
                                                    </svg>
                                                </span>
                                                <img src="{{ $wallRole->profile_image_url }}" alt="" class="w-8 h-8 rounded object-contain bg-white flex-shrink-0" />
                                                <span class="text-sm text-gray-900 dark:text-gray-100 truncate">{{ $wallRole->translatedName() }}</span>
                                            </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                    @endif
                                </div>

                                {{-- A picture of the owner's own. The wall above presses these: its
                                     Upload tile opens the chooser, and Change and Remove under the
                                     choices do the rest. What is here is shown only if the islands
                                     never start. --}}
                                <div class="st-native">
                                <div id="custom_header_input" style="display:none" class="mt-4">
                                    <input id="header_image_url" name="header_image_url" type="file" class="hidden"
                                        accept="image/png, image/jpeg, image/webp, image/gif" data-file-trigger="header_image_url" data-filename-target="header_image_url_filename" data-preview-target="header_image_url_preview" />
                                    <div class="mt-1 flex items-center gap-3">
                                        <button type="button" data-trigger-file-input="header_image_url" class="event-link">{{ __('messages.choose_file') }}</button>
                                        <span id="header_image_url_filename" class="text-sm text-gray-500 dark:text-gray-400"></span>
                                    </div>
                                    <div id="header_image_url_preview_clear" class="pt-3" style="display: none;">
                                        <img id="header_image_url_preview" src="#" alt="" style="max-height:120px;" class="rounded-lg border border-gray-200 dark:border-gray-600" />
                                        <button type="button" id="clear-header-file-btn" class="event-link is-danger">{{ __('messages.remove') }}</button>
                                    </div>
                                </div>

                                @if ($role->header_image_url)
                                <div id="delete_header_image_button" class="mt-4 pt-1" style="display: {{ $effectiveHeaderImage ? 'none' : 'block' }};">
                                    <img src="{{ $role->header_image_url }}" alt="" style="max-height:120px" class="rounded-lg border border-gray-200 dark:border-gray-600" />
                                    <button type="button" class="event-link is-danger"
                                        data-delete-image-url="{{ route('role.delete_image', ['subdomain' => $role->subdomain, 'image_type' => 'header']) }}"
                                        data-delete-image-token="{{ csrf_token() }}">{{ __('messages.remove') }}</button>
                                </div>
                                @endif
                                </div>

                                <x-input-error class="mt-2" :messages="$errors->get('header_image_url')" />
                                <p id="header_image_size_warning" class="mt-2 text-sm text-red-600 dark:text-red-400" style="display: none;">
                                    {{ __('messages.image_size_warning') }}
                                </p>
                            </div>
                            <div class="mb-6" id="style_header_image_note" hidden>
                                <span class="st-label">{{ __('messages.header_image') }}</span>
                                <p class="st-note">{{ __('messages.header_image_banner_only') }}</p>
                            </div>
                    </div>

                    <!-- Background -->
                    <x-form-row group="style" tab="background" :title="__('messages.background')" pane="style-content-background" class="style-tab-button" id="style-tab-background" chip />
                    <div id="style-content-background" class="event-subrow-body" hidden>

                            {{-- How the guest pages are drawn: Automatic follows the background's
                                 brightness (GuestTheme::pageMode()); a palette is the portal's own
                                 (GuestTheme::PALETTES), its swatch drawn from the same colours. --}}
                            @php
                                $pageMode = old('page_mode', $role->guestPageSetting->page_mode ?? 'auto');
                                $pageModeGroups = [
                                    null => ['auto'],
                                    __('messages.page_style_light') => ['sand', 'mist', 'paper'],
                                    __('messages.page_style_dark') => ['espresso', 'midnight', 'carbon'],
                                ];
                            @endphp
                            <fieldset class="mb-6">
                                <legend class="block font-medium text-sm text-gray-700 dark:text-gray-300">{{ __('messages.page_style') }}</legend>
                                @foreach ($pageModeGroups as $groupName => $modes)
                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    @if ($groupName)<span class="text-sm text-gray-500 dark:text-gray-400" style="min-inline-size: 3rem; padding-inline-end: .25rem">{{ $groupName }}</span>@endif
                                    <div class="event-pills flex-wrap">
                                    @foreach ($modes as $modeKey)
                                    <label class="event-pill" for="page_mode_{{ $modeKey }}">
                                        <input type="radio" id="page_mode_{{ $modeKey }}" name="page_mode" value="{{ $modeKey }}" {{ $pageMode === $modeKey ? 'checked' : '' }} class="sr-only">
                                        <span class="inline-flex items-center gap-2">
                                            @if ($modeKey !== 'auto')
                                            @php [, $swGround, $swCard, , $swInk] = \App\Utils\GuestTheme::PALETTES[$modeKey]; @endphp
                                            <i aria-hidden="true" class="inline-block h-4 w-4 rounded-full" style="background: linear-gradient(135deg, {{ $swGround }} 50%, {{ $swCard }} 50%); box-shadow: inset 0 0 0 1px {{ $swInk }}33;"></i>
                                            @endif
                                            {{ $modeKey === 'auto' ? __('messages.automatic') : __('messages.variant_'.$modeKey) }}
                                        </span>
                                    </label>
                                    @endforeach
                                    </div>
                                </div>
                                @endforeach
                                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.page_style_help') }}</p>
                                <x-input-error class="mt-2" :messages="$errors->get('page_mode')" />
                            </fieldset>

                            <div class="mb-6">
                                <x-input-label :value="__('messages.background_type')" />
                                {{-- old(): a refused save used to come back on the stored type. --}}
                                <div class="mt-2 event-pills flex-wrap">
                                    @foreach(\App\Models\Role::BACKGROUNDS as $background)
                                    <label class="event-pill" for="background_type_{{ $background }}">
                                        <input type="radio"
                                            id="background_type_{{ $background }}"
                                            name="background"
                                            value="{{ $background }}"
                                            {{ old('background', $role->background) == $background ? 'checked' : '' }}
                                            class="sr-only"
                                            data-action="background-type-change">
                                        <span>{{ __('messages.' . $background) }}</span>
                                    </label>
                                    @endforeach
                                </div>
                                <x-input-error class="mt-2" :messages="$errors->get('background')" />
                            </div>

                            {{-- Says that this save's form drew the Background row, so Aurora's
                                 settings are saved from it (absent means "leave them"): outside
                                 the panes, so they are kept whichever type is chosen. --}}
                            <input type="hidden" name="aurora_submitted" value="1">

                            <div class="mb-6" id="style_background_aurora" style="display:none">
                                <x-input-label for="aurora_palette" :value="__('messages.palette')" />
                                <select id="aurora_palette" name="aurora_palette" data-action="aurora-palette-input"
                                    class="st-native mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                    @foreach ($auroraPaletteChoices as $paletteKey => $paletteName)
                                    <option value="{{ $paletteKey }}" {{ $auroraPalette === $paletteKey ? 'selected' : '' }}>{{ $paletteName }}</option>
                                    @endforeach
                                </select>
                                <input type="hidden" id="aurora_seed" name="aurora_seed" value="{{ $auroraSeed }}">
                                <div class="vue-style-aurora" data-props="{{ $styleProps([
                                    'palettes' => collect($auroraPaletteChoices)->map(fn ($name, $key) => ['key' => $key, 'name' => $name])->values()->all(),
                                    'labels' => [
                                        'palette' => __('messages.palette'),
                                        'shuffle' => __('messages.aurora_shuffle'),
                                        'back' => __('messages.back'),
                                        'shuffled' => __('messages.aurora_shuffled'),
                                        'backDone' => __('messages.aurora_previous'),
                                    ],
                                ]) }}"></div>
                                <x-input-error class="mt-2" :messages="array_merge($errors->get('aurora_palette'), $errors->get('aurora_seed'))" />

                                {{-- The owner's own three colours, for Custom. The hidden attribute, so
                                     FormKit.reveal() can show a refused one. --}}
                                <div id="aurora_custom_colors" class="mt-4" @if ($auroraPalette !== 'custom') hidden @endif>
                                    <div class="st-custom">
                                        @foreach ([1, 2, 3] as $auroraIndex)
                                        <div class="st-color">
                                            <x-input-label for="aurora_color{{ $auroraIndex }}" :value="__('messages.color').' '.$auroraIndex" class="sr-only" />
                                            <x-text-input id="aurora_color{{ $auroraIndex }}" name="aurora_color{{ $auroraIndex }}" type="color" class="st-well"
                                                :value="$auroraCustom[$auroraIndex - 1]" data-action="update-preview-on-input" />
                                            <div class="vue-style-color" data-props="{{ $styleProps(['field' => 'aurora_color'.$auroraIndex, 'label' => __('messages.color').' '.$auroraIndex]) }}"></div>
                                        </div>
                                        @endforeach
                                    </div>
                                    <x-input-error class="mt-2" :messages="array_merge($errors->get('aurora_color1'), $errors->get('aurora_color2'), $errors->get('aurora_color3'))" />
                                </div>

                                <div class="mt-5">
                                    <x-toggle name="aurora_motion" :checked="$auroraMotion"
                                        label="{{ __('messages.aurora_slow_drift') }}"
                                        help="{{ __('messages.aurora_slow_drift_help') }}" />
                                </div>
                                <p class="st-note mt-4">{{ __('messages.aurora_follows_mode') }}</p>
                                @if ($role->exists && (new \App\View\Schedules\ScheduleLook($role))->customCssStylesPageBackground())
                                <p class="st-note mt-2">{{ __('messages.aurora_custom_css_note') }}</p>
                                @endif
                            </div>

                            <div class="mb-6" id="style_background_solid" style="display:none">
                                <x-input-label for="background_color" :value="__('messages.background_color')" />
                                <div class="st-color">
                                    <x-text-input id="background_color" name="background_color" type="color" class="st-well"
                                        :value="old('background_color', $role->background_color)" data-action="update-preview-on-input" />
                                    <div class="vue-style-color" data-props="{{ $styleProps(['field' => 'background_color', 'label' => __('messages.background_color'), 'presets' => $styleGroundPresets]) }}"></div>
                                </div>
                                <x-input-error class="mt-2" :messages="$errors->get('background_color')" />
                            </div>

                            <div class="mb-6" id="style_background_image" style="display:none">
                                <x-input-label for="background_image" :value="__('messages.image')" />
                                <select id="background_image" name="background_image"
                                    class="st-native mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                                    data-action="background-image-input">
                                    @foreach($backgrounds as $background => $name)
                                    <option value="{{ $background }}"
                                        {{ (string) $effectiveBackgroundImage === (string) $background ? 'SELECTED' : '' }}>
                                        {{ $name }}</option>
                                    @endforeach
                                </select>
                                <div class="vue-style-wall" data-props="{{ $styleProps([
                                    'field' => 'background_image',
                                    'kind' => 'background',
                                    'label' => __('messages.image'),
                                    'labels' => $styleLabels,
                                ]) }}"></div>

                                {{-- The built-in pictures are 928 pixels wide and stand up, so a wide
                                     window enlarges them: said beside them, with the way to a
                                     background that is sharp at any size. Checks nothing until Save. --}}
                                <div id="background_builtin_note" class="st-advice bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3" @if (! $effectiveBackgroundImage) hidden @endif>
                                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
                                    <p class="text-sm text-amber-800 dark:text-amber-200">
                                        {{ __('messages.aurora_builtin_note') }}
                                        <button type="button" class="event-link" data-action="try-aurora">{{ __('messages.aurora_try') }}</button>
                                    </p>
                                </div>

                                {{-- As under the header's wall: pressed by the wall, shown only if the
                                     islands never start. --}}
                                <div class="st-native">
                                <div id="custom_image_input" style="display:none" class="mt-4">
                                    <input id="background_image_url" name="background_image_url" type="file" class="hidden"
                                        accept="image/png, image/jpeg, image/webp, image/gif" data-file-trigger="background_image_url" data-filename-target="background_image_url_filename" data-preview-target="background_image_preview" />
                                    <div class="mt-1 flex items-center gap-3">
                                        <button type="button" data-trigger-file-input="background_image_url" class="event-link">{{ __('messages.choose_file') }}</button>
                                        <span id="background_image_url_filename" class="text-sm text-gray-500 dark:text-gray-400"></span>
                                    </div>
                                    <div id="background_image_preview_clear" class="pt-3" style="display: none;">
                                        <img id="background_image_preview" src="" alt="" style="max-height:120px;" class="rounded-lg border border-gray-200 dark:border-gray-600" />
                                        <button type="button" class="event-link is-danger" data-clear-file-input="background_image_url" data-clear-preview="background_image_preview" data-clear-filename="background_image_url_filename">{{ __('messages.remove') }}</button>
                                    </div>
                                </div>

                                @if ($role->background_image_url)
                                <div id="background_image_existing" class="mt-4 pt-1">
                                    <img src="{{ $role->background_image_url }}" alt="" style="max-height:120px" class="rounded-lg border border-gray-200 dark:border-gray-600" />
                                    <button type="button" class="event-link is-danger"
                                        data-delete-image-url="{{ route('role.delete_image', ['subdomain' => $role->subdomain, 'image_type' => 'background']) }}"
                                        data-delete-image-token="{{ csrf_token() }}">{{ __('messages.remove') }}</button>
                                </div>
                                @endif
                                </div>

                                {{-- A refused upload has somewhere to say so: this field had no line for it. --}}
                                <x-input-error class="mt-2" :messages="$errors->get('background_image_url')" />
                                {{-- A refusal, not a warning: the server turns away a file over 2.5MB. --}}
                                <p id="background_image_size_warning" role="alert" class="mt-2 text-sm text-red-700 dark:text-red-300 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 rounded-lg p-3" style="display: none;">
                                    {{ __('messages.image_size_warning') }}
                                </p>
                                {{-- An upload too narrow (or too tall) to cover a wide window sharply.
                                     Filled in by checkBackgroundResolution() from the picture's own
                                     size, for a file just chosen and for the stored one. --}}
                                <div id="background_image_resolution_note" class="st-advice bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3" hidden>
                                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
                                    <p class="text-sm text-amber-800 dark:text-amber-200">
                                        <span data-resolution-text></span>
                                        <button type="button" class="event-link" data-action="try-aurora">{{ __('messages.aurora_try') }}</button>
                                    </p>
                                </div>
                            </div>

                            <div id="style_background_gradient" style="display:none">
                                <div class="mb-6">
                                    <x-input-label for="background_colors" :value="__('messages.colors')" />
                                    <select id="background_colors" name="background_colors" data-action="background-colors-input"
                                        class="st-native mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                        @foreach($gradients as $gradient => $name)
                                        <option value="{{ $gradient }}"
                                            {{ $role->background_colors == $gradient || (! array_key_exists($role->background_colors, $gradients) && ! $gradient) ? 'SELECTED' : '' }}>
                                            {{ $name }}</option>
                                        @endforeach
                                    </select>
                                    <div class="vue-style-gradient" data-props="{{ $styleProps([
                                        'field' => 'background_colors',
                                        'label' => __('messages.colors'),
                                        'labels' => $styleLabels,
                                        'credit' => __('messages.gradients_from', ['name' => 'uiGradients']),
                                        'creditUrl' => 'https://uigradients.com',
                                    ]) }}"></div>
                                    <x-input-error class="mt-2" :messages="$errors->get('background_colors')" />

                                    <div id="custom_colors" style="display:none" class="mt-4">
                                        <div class="st-custom">
                                            <div class="st-color">
                                                <x-input-label for="custom_color1" :value="__('messages.color').' 1'" class="sr-only" />
                                                <x-text-input id="custom_color1" name="custom_color1" type="color" class="st-well"
                                                    :value="old('custom_color1', $role->background_colors ? explode(', ', $role->background_colors)[0] : '')"
                                                    data-action="update-preview-on-input" />
                                                <div class="vue-style-color" data-props="{{ $styleProps(['field' => 'custom_color1', 'label' => __('messages.color').' 1']) }}"></div>
                                            </div>
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                                stroke-width="1.5" stroke="currentColor"
                                                class="st-arrow rtl:-scale-x-100" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                                            </svg>
                                            <div class="st-color">
                                                <x-input-label for="custom_color2" :value="__('messages.color').' 2'" class="sr-only" />
                                                <x-text-input id="custom_color2" name="custom_color2" type="color" class="st-well"
                                                    :value="old('custom_color2', $role->background_colors ? (explode(', ', $role->background_colors)[1] ?? '') : '')"
                                                    data-action="update-preview-on-input" />
                                                <div class="vue-style-color" data-props="{{ $styleProps(['field' => 'custom_color2', 'label' => __('messages.color').' 2']) }}"></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-6">
                                    <x-input-label for="background_rotation" :value="__('messages.rotation')" />
                                    <div class="flex items-center gap-3 mt-1">
                                        <input id="background_rotation" name="background_rotation" type="range"
                                            class="w-full h-2 bg-gray-200 rounded-lg appearance-none cursor-pointer dark:bg-gray-700"
                                            data-action="rotation-input"
                                            value="{{ old('background_rotation', $role->background_rotation ?? 0) }}" min="0" max="360" />
                                        <span id="rotation_value" class="text-sm text-gray-600 dark:text-gray-400 w-12 text-end">{{ old('background_rotation', $role->background_rotation ?? 0) }}°</span>
                                    </div>
                                    <x-input-error class="mt-2" :messages="$errors->get('background_rotation')" />
                                </div>
                            </div>
                    </div>

                    <!-- Events: the default layout, and how the cards arrive -->
                    <x-form-row group="style" tab="animation" :title="__('messages.events')" pane="style-content-animation" class="style-tab-button" id="style-tab-animation" />
                    <div id="style-content-animation" class="event-subrow-body" hidden>
                            <div class="mb-6">
                                <x-input-label :value="__('messages.default_layout')" />
                                <div class="mt-2 event-pills flex-wrap">
                                    @foreach(['calendar', 'list'] as $layout)
                                    <label class="event-pill" for="event_layout_{{ $layout }}">
                                        <input type="radio"
                                            id="event_layout_{{ $layout }}"
                                            name="event_layout"
                                            value="{{ $layout }}"
                                            {{-- eventLayout(), not the raw column: it normalises the dead
                                                 'grid' enum value so a legacy row still shows a selection.
                                                 old(): a refused save used to come back on the stored one. --}}
                                            {{ old('event_layout', (new \App\View\Schedules\ScheduleLook($role))->eventLayout()) == $layout ? 'checked' : '' }}
                                            class="sr-only">
                                        <span>{{ __('messages.' . $layout) }}</span>
                                    </label>
                                    @endforeach
                                </div>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ __('messages.default_layout_help') }}</p>
                                <x-input-error class="mt-2" :messages="$errors->get('event_layout')" />
                            </div>

                            <div class="mb-6">
                                <x-toggle name="hide_past_events"
                                    label="{{ __('messages.hide_past_events') }}"
                                    checked="{{ old('hide_past_events', $role->hide_past_events) }}"
                                    help="{{ __('messages.hide_past_events_help') }}" />
                                <x-input-error class="mt-2" :messages="$errors->get('hide_past_events')" />
                            </div>

                            {{-- Stored in guest_page_settings, not on roles (GuestPageSetting). --}}
                            <div class="mb-6">
                                <x-toggle name="show_next_event"
                                    label="{{ __('messages.show_next_event') }}"
                                    checked="{{ old('show_next_event', $role->guestPageSetting->show_next_event) }}"
                                    help="{{ __('messages.show_next_event_help') }}" />
                                <x-input-error class="mt-2" :messages="$errors->get('show_next_event')" />
                            </div>

                            {{-- How large each event's picture is in the list (GuestPageSetting::LIST_IMAGE_SIZES,
                                 the stage's .gk-img-m / .gk-img-l). Stored in guest_page_settings. --}}
                            @php $listImageSize = old('list_image_size', $role->guestPageSetting->list_image_size ?? 'small'); @endphp
                            <fieldset class="mb-6">
                                <legend class="block font-medium text-sm text-gray-700 dark:text-gray-300">{{ __('messages.list_image_size') }}</legend>
                                <div class="event-pills flex-wrap mt-2">
                                    @foreach (\App\Models\GuestPageSetting::LIST_IMAGE_SIZES as $sizeKey)
                                    <label class="event-pill" for="list_image_size_{{ $sizeKey }}">
                                        <input type="radio" id="list_image_size_{{ $sizeKey }}" name="list_image_size" value="{{ $sizeKey }}" {{ $listImageSize === $sizeKey ? 'checked' : '' }} class="sr-only">
                                        <span>{{ __('messages.list_image_'.$sizeKey) }}</span>
                                    </label>
                                    @endforeach
                                </div>
                                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.list_image_size_help') }}</p>
                                <x-input-error class="mt-2" :messages="$errors->get('list_image_size')" />
                            </fieldset>

                        {{-- Event animation: how event cards arrive as visitors scroll the schedule
                             (resources/css/list-reveal.css). The radios are plain Blade so the form
                             posts without JS; the island above them plays the chosen design on the
                             owner's own events, and keeps the preview link and notes in step. --}}
                        @php
                            $listAnimationIcons = [
                                'none' => 'M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636',
                                'rise' => 'M4.5 10.5L12 3m0 0l7.5 7.5M12 3v18',
                                'focus' => 'M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178zM15 12a3 3 0 11-6 0 3 3 0 016 0z',
                                'slide' => 'M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3',
                                'deal' => 'M6 6.878V6a2.25 2.25 0 012.25-2.25h7.5A2.25 2.25 0 0118 6v.878m-12 0c.235-.083.487-.128.75-.128h10.5c.263 0 .515.045.75.128m-12 0A2.25 2.25 0 004.5 9v.878m13.5-3A2.25 2.25 0 0119.5 9v.878m0 0a2.246 2.246 0 00-.75-.128H5.25c-.263 0-.515.045-.75.128m15 0A2.25 2.25 0 0121 12v6a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 18v-6c0-.98.626-1.813 1.5-2.122',
                                'shine' => 'M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z',
                                'curtain' => 'M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z',
                            ];
                            $listAnimationSelected = old('list_animation', (new \App\View\Schedules\ScheduleLook($role))->listAnimation());
                            $listAnimationDesigns = collect(\App\Models\Role::LIST_ANIMATIONS)
                                ->reject(fn ($v) => $v === 'none')
                                ->mapWithKeys(fn ($v) => [$v => [
                                    'name' => __('messages.list_animation_'.$v),
                                    'desc' => __('messages.list_animation_'.$v.'_desc'),
                                ]])->all();
                            $listAnimationGuestUrl = $role->exists ? $role->getGuestUrl() : '';
                        @endphp
                        <fieldset class="mb-6">
                            <legend class="flex items-center gap-2 font-medium text-sm text-gray-700 dark:text-gray-300">
                                {{ __('messages.list_animation') }}
                            </legend>
                            <p class="mt-1 mb-3 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.list_animation_help') }}</p>

                            <div class="vue-list-animation-picker mb-4" data-props="{{ json_encode([
                                'saved' => (new \App\View\Schedules\ScheduleLook($role))->listAnimation(),
                                'accentColor' => $role->accent_color ?: '#4E81FA',
                                'rtl' => in_array($role->language_code, ['ar', 'he'], true),
                                'guestUrl' => $listAnimationGuestUrl,
                                'layout' => (new \App\View\Schedules\ScheduleLook($role))->eventLayout(),
                                'events' => $listAnimationPreviewEvents ?? [],
                                'designs' => $listAnimationDesigns,
                                'labels' => [
                                    'pick' => __('messages.list_animation_pick'),
                                    'replay' => __('messages.list_animation_replay'),
                                    'deviceOff' => __('messages.list_animation_device_off'),
                                    'calendarNote' => __('messages.list_animation_calendar_note'),
                                    'useList' => __('messages.list_animation_use_list'),
                                    'nowList' => __('messages.list_animation_now_list'),
                                ],
                            ], JSON_INVALID_UTF8_SUBSTITUTE) }}"></div>

                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
                                @foreach (\App\Models\Role::LIST_ANIMATIONS as $listAnimationValue)
                                    <div class="relative {{ $listAnimationValue === 'none' ? 'col-span-2 sm:col-span-3' : '' }}">
                                        <input type="radio"
                                            id="list_animation_{{ $listAnimationValue }}"
                                            name="list_animation"
                                            value="{{ $listAnimationValue }}"
                                            @checked($listAnimationSelected === $listAnimationValue)
                                            class="peer sr-only">
                                        <label for="list_animation_{{ $listAnimationValue }}"
                                            class="ap-card rounded-xl flex h-full min-h-[3.5rem] items-center gap-3 p-3 text-start cursor-pointer transition-all duration-200 hover:shadow-md peer-checked:ring-2 peer-checked:ring-[var(--brand-blue)] peer-focus-visible:ring-2 peer-focus-visible:ring-[var(--brand-blue)] peer-focus-visible:ring-offset-2 dark:peer-focus-visible:ring-offset-gray-800">
                                            <svg class="w-5 h-5 flex-shrink-0 text-gray-500 dark:text-gray-400 {{ $listAnimationValue === 'slide' ? 'rtl:-scale-x-100' : '' }}" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $listAnimationIcons[$listAnimationValue] }}" />
                                            </svg>
                                            <span class="min-w-0 pe-5">
                                                <span class="block text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('messages.list_animation_'.$listAnimationValue) }}</span>
                                                <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $listAnimationValue === 'none' ? __('messages.list_animation_none_desc') : __('messages.list_animation_'.$listAnimationValue.'_mood') }}</span>
                                            </span>
                                        </label>
                                        <svg class="pointer-events-none absolute top-2 end-2 w-4 h-4 text-[var(--brand-blue)] opacity-0 peer-checked:opacity-100 transition-opacity duration-200" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                        </svg>
                                    </div>
                                @endforeach
                            </div>
                            <x-input-error class="mt-2" :messages="$errors->get('list_animation')" />

                            @if ($listAnimationGuestUrl)
                                <p id="list-animation-preview" class="mt-3 text-sm" {{ $listAnimationSelected === 'none' ? 'hidden' : '' }}>
                                    <x-link id="list-animation-preview-link" href="{{ $listAnimationGuestUrl }}?layout=list&list_animation={{ $listAnimationSelected }}" target="_blank">{{ __('messages.list_animation_preview') }}</x-link>
                                    <span id="list-animation-unsaved" class="ms-2 text-xs text-gray-500 dark:text-gray-400" hidden>{{ __('messages.list_animation_unsaved') }}</span>
                                </p>
                            @endif
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('messages.list_animation_device_motion') }}</p>
                        </fieldset>

                            {{-- How each event on the schedule's list is worded (App\Utils\ListWording): the
                                 list's own cards, the wording of the Events graphic caption (what the owner
                                 posts to WhatsApp), or a wording of the list's own with the same {variables}.
                                 Stored in graphic_settings, because roles is at its row limit, and written only
                                 from a save that carries list_wording_submitted. The preview under it is the
                                 schedule's next three events as the list would draw them; nothing of it is
                                 public until Save. --}}
                            @php
                                $listWordingMode = old('list_wording', \App\Utils\ListWording::mode($role));
                                $listWordingTemplate = old('list_template', ($role->graphic_settings ?? [])['list_template'] ?? '');
                                // A schedule read in two languages: the owner's words cannot be translated, so
                                // a visitor reading the other one keeps the usual cards.
                                $listWordingTwoLanguages = ($role->language_code ?: 'en') !== ($role->translation_language_code ?: 'en');
                            @endphp
                            <div class="mt-6 mb-6" id="list-wording" data-preview="{{ $role->exists ? route('event.graphic_list_preview', ['subdomain' => $role->subdomain]) : '' }}" data-caption="{{ (($role->graphic_settings ?? [])['text_template'] ?? '') ?: \App\Utils\EventTextGenerator::getDefaultTemplate() }}">
                                <input type="hidden" name="list_wording_submitted" value="1">
                                <x-input-label for="list_wording" :value="__('messages.list_wording_label')" />
                                <select name="list_wording" id="list_wording"
                                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                    @foreach (\App\Utils\ListWording::MODES as $mode)
                                    <option value="{{ $mode }}" {{ $listWordingMode === $mode ? 'selected' : '' }}>{{ __('messages.list_wording_'.$mode) }}</option>
                                    @endforeach
                                </select>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.list_wording_help') }}</p>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400" data-list-wording-when="caption" @if ($listWordingMode !== 'caption') hidden @endif>
                                    {{ __('messages.list_wording_caption_help') }}
                                    @if ($role->exists)
                                    <x-link href="{{ route('event.generate_graphic', ['subdomain' => $role->subdomain]) }}#graphic-pane-caption">{{ __('messages.list_wording_edit_caption') }}</x-link>
                                    @endif
                                </p>
                                <div class="mt-3" data-list-wording-when="custom" @if ($listWordingMode !== 'custom') hidden @endif>
                                    <x-input-label for="list_template" :value="__('messages.list_wording_template')" />
                                    <textarea id="list_template" name="list_template" rows="5" maxlength="2000" dir="ltr" spellcheck="false"
                                        class="mt-1 block w-full font-mono text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                                        placeholder="*{event_name}*&#10;{short_description}&#10;📍 {venue}">{{ $listWordingTemplate }}</textarea>
                                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.list_wording_template_help') }} <x-link href="{{ marketing_url('/docs/event-graphics#variables') }}" target="_blank">{{ __('messages.graphic_all_variables') }}</x-link></p>
                                    <x-input-error class="mt-2" :messages="$errors->get('list_template')" />
                                </div>
                                <x-input-error class="mt-2" :messages="$errors->get('list_wording')" />
                                @if ($listWordingTwoLanguages)
                                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400" data-list-wording-when="caption custom" @if ($listWordingMode === 'standard') hidden @endif>{{ __('messages.list_wording_language', ['language' => __('messages.'.(config('app.supported_languages')[\App\Utils\ListWording::language($role)] ?? 'english'))]) }}</p>
                                @endif
                                <div class="lw-preview" data-list-wording-preview hidden>
                                    <p class="lw-preview-label">{{ __('messages.list_wording_preview') }}</p>
                                    <ul class="lw-cards"></ul>
                                    <p class="lw-preview-note" data-note-no-name hidden>{{ __('messages.list_wording_no_name') }}</p>
                                </div>
                            </div>
                            <script {!! nonce_attr() !!}>
                            {{-- Plain DOM, as the rest of this form is: the choice shows its own fields, and the
                                 preview asks the server for the next three cards in the wording being chosen
                                 (GraphicController::listWordingPreview()). Everything it draws is text. --}}
                            (function () {
                                var root = document.getElementById('list-wording');
                                if (! root) { return; }
                                var select = document.getElementById('list_wording');
                                var text = document.getElementById('list_template');
                                var box = root.querySelector('[data-list-wording-preview]');
                                var cards = box.querySelector('.lw-cards');
                                var noName = box.querySelector('[data-note-no-name]');
                                var url = root.dataset.preview;
                                var timer = null;
                                var turn = 0;
                                var make = function (tag, cls, words) {
                                    var node = document.createElement(tag);
                                    if (cls) { node.className = cls; }
                                    if (words != null) { node.textContent = words; }
                                    return node;
                                };
                                var parts = function (target, list) {
                                    list.forEach(function (part) {
                                        var node = make(part.k === 'lit' ? 'span' : 'bdi', part.c || '', part.v);
                                        if (part.l) { node.dir = 'ltr'; }
                                        if (part.d) { node.setAttribute('aria-hidden', 'true'); }
                                        target.appendChild(node);
                                    });
                                };
                                var draw = function (list) {
                                    var missing = false;
                                    cards.textContent = '';
                                    list.forEach(function (card) {
                                        var item = make('li', 'lw-card');
                                        var body = make('div', 'lw-text');
                                        var time = make('span', 'lw-time');
                                        var clock = make('bdi', null, card.time);
                                        clock.dir = 'ltr';
                                        time.appendChild(clock);
                                        body.appendChild(time);
                                        if (card.wording) {
                                            var name = make('strong', 'lw-name');
                                            name.dir = card.wording.dir;
                                            parts(name, card.wording.name);
                                            body.appendChild(name);
                                            card.wording.body.forEach(function (line) {
                                                var row = make('span', 'lw-line');
                                                row.dir = card.wording.dir;
                                                parts(row, line.p);
                                                body.appendChild(row);
                                            });
                                        } else {
                                            missing = true;
                                            var plain = make('strong', 'lw-name', card.name);
                                            plain.dir = card.dir;
                                            body.appendChild(plain);
                                            if (card.about) { body.appendChild(make('span', 'lw-line', card.about)); }
                                            if (card.where) { body.appendChild(make('span', 'lw-line lw-where', card.where)); }
                                        }
                                        item.appendChild(body);
                                        if (card.image) {
                                            var img = make('img', 'lw-img');
                                            img.src = card.image;
                                            img.alt = '';
                                            img.loading = 'lazy';
                                            item.appendChild(img);
                                        } else {
                                            item.classList.add('is-bare');
                                        }
                                        cards.appendChild(item);
                                    });
                                    noName.hidden = ! missing;
                                };
                                var load = function () {
                                    var mode = select.value;
                                    var mine = ++turn;
                                    var query = new URLSearchParams({ mode: mode, template: mode === 'custom' ? text.value : '' });
                                    fetch(url + '?' + query.toString(), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                                        .then(function (response) { return response.ok ? response.json() : null; })
                                        .then(function (body) {
                                            if (mine !== turn) { return; }
                                            if (! body || ! body.cards || ! body.cards.length) { box.hidden = true; return; }
                                            draw(body.cards);
                                            box.hidden = false;
                                        })
                                        .catch(function () { if (mine === turn) { box.hidden = true; } });
                                };
                                var show = function () {
                                    var mode = select.value;
                                    root.querySelectorAll('[data-list-wording-when]').forEach(function (node) {
                                        node.hidden = node.getAttribute('data-list-wording-when').split(' ').indexOf(mode) === -1;
                                    });
                                    // A wording of the list's own starts from the caption's, not from nothing.
                                    if (mode === 'custom' && ! text.value.trim()) {
                                        text.value = root.dataset.caption || '';
                                        text.dispatchEvent(new Event('input', { bubbles: true }));
                                    }
                                    clearTimeout(timer);
                                    turn++;
                                    if (mode === 'standard' || ! url) { box.hidden = true; return; }
                                    timer = setTimeout(load, 300);
                                };
                                select.addEventListener('change', show);
                                text.addEventListener('input', function () {
                                    if (select.value !== 'custom') { return; }
                                    clearTimeout(timer);
                                    timer = setTimeout(load, 450);
                                });
                                if (select.value !== 'standard') { show(); }
                            })();
                            </script>
                    </div>

                    <!-- Custom CSS -->
                    <x-form-row group="style" tab="css" :title="__('messages.custom_css')" pane="style-content-css" class="style-tab-button" id="style-tab-css" :locked="$role->isPro() ? null : 'pro'" />
                    <div id="style-content-css" class="event-subrow-body" hidden>
                            <div class="mb-6 {{ is_demo_mode() ? 'opacity-50 pointer-events-none' : '' }}">
                                <x-input-label for="custom_css" :value="__('messages.custom_css')" class="sr-only" />
                                @if ($role->isPro())
                                <textarea id="custom_css" name="custom_css" {{ is_demo_mode() ? 'disabled' : '' }}
                                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm font-mono text-sm"
                                    rows="6">{{ old('custom_css', $role->custom_css) }}</textarea>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ __('messages.custom_css_help') }}</p>
                                <x-link href="{{ marketing_url('/docs/schedule-styling#hiding-sections') }}" target="_blank" class="text-xs">
                                    {{ __('messages.custom_css_sections_link') }}
                                </x-link>
                                <x-input-error class="mt-2" :messages="$errors->get('custom_css')" />
                                @elseif ($role->custom_css)
                                <textarea disabled id="custom_css_stored"
                                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-lg shadow-sm font-mono text-sm opacity-60"
                                    rows="6">{{ $role->custom_css }}</textarea>
                                <p class="mt-1 text-sm text-amber-600 dark:text-amber-400">{{ __('messages.custom_css_grandfathered') }}</p>
                                @else
                                <textarea disabled
                                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-lg shadow-sm font-mono text-sm opacity-60"
                                    rows="3" placeholder="/* CSS */"></textarea>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ __('messages.custom_css_enterprise_only') }}
                                    @if (config('app.hosted'))
                                    - <button type="button" x-data x-on:click.prevent="$dispatch('open-modal', 'upgrade-custom-css')"
                                        class="text-[var(--brand-blue)] hover:underline font-medium">{{ __('messages.upgrade_to_pro_plan') }}</button>
                                    @endif
                                </p>
                                @endif
                                @if (is_demo_mode())
                                <div class="mt-2 p-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg">
                                    <p class="text-sm text-amber-800 dark:text-amber-200 flex items-start gap-2">
                                        <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                        </svg>
                                        <span>{{ __('messages.demo_mode_settings_disabled') }}</span>
                                    </p>
                                </div>
                                @endif
                            </div>
                    </div>
                    </div>


                    </div>

                    </div>

                    </div>
                </div>


                @if ($role->exists)
                <button type="button" class="mobile-section-header" data-section="section-page">
                    <span class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 7.125C2.25 6.504 2.754 6 3.375 6h6c.621 0 1.125.504 1.125 1.125v3.75c0 .621-.504 1.125-1.125 1.125h-6a1.125 1.125 0 01-1.125-1.125v-3.75zM14.25 8.625c0-.621.504-1.125 1.125-1.125h5.25c.621 0 1.125.504 1.125 1.125v8.25c0 .621-.504 1.125-1.125 1.125h-5.25a1.125 1.125 0 01-1.125-1.125v-8.25zM3.75 16.125c0-.621.504-1.125 1.125-1.125h5.25c.621 0 1.125.504 1.125 1.125v2.25c0 .621-.504 1.125-1.125 1.125h-5.25a1.125 1.125 0 01-1.125-1.125v-2.25z" />
                        </svg>
                        <span class="section-nav-text">
                            <span>{{ __('messages.page_content') }}</span>
                            <span class="section-nav-summary" data-summary="section-page"><bdi dir="{{ $summaryDir }}"></bdi></span>
                        </span>
                        <span class="section-nav-dot" data-dirty-dot="section-page" hidden></span>
                    </span>
                    <svg class="w-5 h-5 text-gray-400 transition-transform duration-200 accordion-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>
                <div id="section-page" class="section-content lg:mt-0">
                    <div class="form-kit-col">
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-6 flex items-center gap-2">
                            <span class="section-heading-name inline-flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 7.125C2.25 6.504 2.754 6 3.375 6h6c.621 0 1.125.504 1.125 1.125v3.75c0 .621-.504 1.125-1.125 1.125h-6a1.125 1.125 0 01-1.125-1.125v-3.75zM14.25 8.625c0-.621.504-1.125 1.125-1.125h5.25c.621 0 1.125.504 1.125 1.125v8.25c0 .621-.504 1.125-1.125 1.125h-5.25a1.125 1.125 0 01-1.125-1.125v-8.25zM3.75 16.125c0-.621.504-1.125 1.125-1.125h5.25c.621 0 1.125.504 1.125 1.125v2.25c0 .621-.504 1.125-1.125 1.125h-5.25a1.125 1.125 0 01-1.125-1.125v-2.25z" />
                                </svg>
                                {{ __('messages.page_content') }}
                            </span>
                        </h2>

                        {{-- What the public page shows besides its events. Social links are part of a
                             schedule's first week, so they are never behind a row. --}}
                        <div id="page-tab-general" class="page-tab-content">
                        <p class="event-group-label">{{ __('messages.social_links') }}</p>
                        <div id="links-tab-social_links" class="links-tab-content">
                            <ul role="list" class="link-list divide-y divide-gray-200 dark:divide-gray-700 border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden"
                                {!! (!$role->social_links || $role->social_links == '[]') ? 'style="display:none"' : '' !!}>
                                @if ($role->social_links && $role->social_links != '[]')
                                @php
                                    // The live short link for every row, decided once for the whole
                                    // set so the AP cannot disagree with what viewGuest resolves.
                                    $socialLinkSlugs = $role->shortLinkSlugs();
                                    // Everything already spoken for, so the numbered placeholder the
                                    // editor offers cannot fail the validation it is checked against.
                                    $socialTakenSlugs = array_merge(
                                        $role->groups->pluck('slug')->filter()->map(fn ($s) => strtolower($s))->all(),
                                        \App\Services\Links\ShortLinks::reservedPathSlugs(),
                                        array_filter($socialLinkSlugs),
                                    );
                                    $socialHostPrefix = preg_replace('/^https?:\/\//', '', $schedulePathBase);
                                @endphp
                                @foreach($role->decodeLinks('social_links') as $link)
                                @php
                                    $linkPlatform = \App\Services\Links\SocialPlatforms::detectPlatform($link->url);
                                    // The address this row answers to right now: what the owner typed,
                                    // else what the domain gives it for free.
                                    $linkSlug = $socialLinkSlugs[$loop->index] ?? '';
                                    $linkCustom = \App\Services\Links\ShortLinks::normalizeLinkSlug($link->slug ?? null);
                                    // What it would fall back to if the owner cleared the custom slug.
                                    // Its own two names come out of the taken set first - they are
                                    // exactly what is being given up.
                                    $linkAuto = \App\Services\Links\ShortLinks::shortLinkSlugs(
                                        [['url' => $link->url]],
                                        array_values(array_diff($socialTakenSlugs, array_filter([$linkSlug, $linkCustom]))),
                                    )[0] ?? '';
                                    $linkSuggestion = $linkSlug !== '' ? $linkSlug : \App\Services\Links\ShortLinks::suggestLinkSlug($link->url, $socialTakenSlugs);
                                    // Keyed the way recordSocialClick() writes it, so a link with both
                                    // /facebook and a custom /fb reports one total, not a split one.
                                    $linkClickKey = $linkPlatform !== 'website' ? $linkPlatform : $linkSlug;
                                    $linkClicks = $linkClickKey !== '' ? ($socialClickTotals[$linkClickKey] ?? 0) : 0;
                                @endphp
                                <li class="p-4 bg-white dark:bg-gray-800" data-link-url="{{ $link->url }}"
                                    data-link-custom="{{ $linkCustom }}"
                                    data-link-auto="{{ $linkAuto }}"
                                    data-link-platform="{{ $linkPlatform }}"
                                    data-asked-platform="{{ \App\Services\Links\SocialPlatforms::askedAccountPlatform($link->url) }}"
                                    data-link-suggestion="{{ $linkSuggestion }}"
                                    data-link-clicks="{{ $linkClicks }}">
                                    <div class="flex items-center gap-4">
                                        <div class="flex-shrink-0 text-gray-500 dark:text-gray-400">
                                            <x-url-icon class="w-5 h-5" color="currentColor">
                                                {{ \App\Services\Links\WebAddresses::clean($link->url) }}
                                            </x-url-icon>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <a href="{{ $link->url }}" target="_blank" rel="noopener noreferrer" class="block">
                                                <h4 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ \App\Services\Links\SocialPlatforms::getBrand($link->url) }}</h4>
                                                <p class="text-sm text-gray-500 dark:text-gray-400 truncate">{{ \App\Services\Links\WebAddresses::clean($link->url) }}</p>
                                            </a>
                                            {{-- Short link. Nearly every link has a live one - typed,
                                                 or given free by its domain - shown with copy and edit.
                                                 A row only falls back to a greyed SUGGESTION when its
                                                 own name is already taken by a sub-schedule, a route or
                                                 another link; that one is stored only on Add. --}}
                                            <div class="link-slug-display flex flex-wrap items-center gap-1.5 mt-1" @if ($linkSuggestion === '') style="display:none" @endif>
                                                <p class="link-slug-url text-xs truncate {{ $linkSlug !== '' ? 'text-gray-400 dark:text-gray-500' : 'text-gray-300 dark:text-gray-600 italic' }}" dir="ltr">{{ $socialHostPrefix }}/{{ $linkSlug !== '' ? $linkSlug : $linkSuggestion }}</p>
                                                {{-- Copy only when the slug is live: copying a suggestion
                                                     would hand the owner a URL that does not resolve. --}}
                                                <button type="button" data-action="copy-vanity-url" class="link-slug-copy flex-shrink-0 text-gray-400 dark:text-gray-500 hover:text-[var(--brand-blue)] transition-colors" data-url="{{ $schedulePathBase }}/{{ $linkSlug }}" title="{{ __('messages.copy') }}" @if ($linkSlug === '') style="display:none" @endif>
                                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0013.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 01-.75.75H9.75a.75.75 0 01-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 01-2.25 2.25H6.75A2.25 2.25 0 014.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 011.927-.184" /></svg>
                                                </button>
                                                <button type="button" class="btn-edit-link-slug link-slug-toggle flex-shrink-0 text-xs text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] transition-colors">{{ $linkSlug !== '' ? __('messages.edit') : __('messages.add') }}</button>
                                                <span class="link-slug-clicks text-xs text-gray-400 dark:text-gray-500" @if ($linkClicks < 1) style="display:none" @endif>{{ trans_choice('messages.short_link_clicks', $linkClicks, ['count' => number_format($linkClicks)]) }}</span>
                                            </div>

                                            {{-- dir="ltr" is load-bearing: a URL is left-to-right text, and
                                                 on a Hebrew schedule the host prefix and the typed slug
                                                 otherwise swap and the address reads backwards. --}}
                                            <div class="link-slug-editor mt-2" style="display:none">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    {{-- Only the ADDRESS is forced left-to-right. The buttons stay in
                                                         page direction so the forward action keeps its usual side. --}}
                                                    <div class="flex items-center gap-1 min-w-0" dir="ltr">
                                                        <span class="text-xs text-gray-500 dark:text-gray-400 truncate">{{ $socialHostPrefix }}/</span>
                                                        <input type="text" class="link-slug-input w-32 flex-shrink-0 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100 text-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]"
                                                            maxlength="{{ \App\Services\Links\ShortLinks::LINK_SLUG_MAX }}" value="{{ $linkCustom }}" placeholder="{{ $linkSuggestion }}" spellcheck="false" autocapitalize="off" />
                                                    </div>
                                                    <button type="button" class="btn-cancel-link-slug flex-shrink-0 text-xs text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200">{{ __('messages.cancel') }}</button>
                                                    <button type="button" class="btn-save-link-slug flex-shrink-0 text-xs font-semibold text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)]">{{ __('messages.save') }}</button>
                                                </div>
                                                <p class="link-slug-help text-xs text-gray-500 dark:text-gray-400 mt-1">{{ __('messages.short_link_help') }}</p>
                                                <p class="link-slug-error text-xs text-red-600 dark:text-red-400 mt-1" style="display:none"></p>
                                                @if ($linkClicks > 0 && $linkSlug !== '')
                                                <div class="mt-2 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3 flex items-start gap-2">
                                                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
                                                    <p class="text-xs text-amber-800 dark:text-amber-200">{{ __('messages.short_link_change_warning', ['count' => number_format($linkClicks)]) }}</p>
                                                </div>
                                                @endif
                                            </div>
                                        </div>
                                        <button type="button"
                                            class="btn-remove-link flex-shrink-0 text-red-600 hover:text-red-800 dark:text-red-400 text-sm"
                                            data-link-type="social_links" data-link-url="{{ $link->url }}">
                                            {{ __('messages.remove') }}
                                        </button>
                                    </div>
                                </li>
                                @endforeach
                                @endif
                            </ul>
                            <div class="link-empty-state"
                                {!! ($role->social_links && $role->social_links != '[]') ? 'style="display:none"' : '' !!}>
                                <p class="event-empty">{{ __('messages.no_social_links') }}</p>
                            </div>
                            <button type="button"
                                class="btn-show-add-link text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)]"
                                data-link-type="social_links">
                                + {{ __('messages.add_link') }}
                            </button>
                            {{-- Backstop only. social_links is one hidden JSON input, so a server
                                 rejection has nowhere else to render; the editor reports collisions
                                 inline as the owner types. --}}
                            <x-input-error class="mt-2" :messages="$errors->get('social_links')" />
                        </div>
                        {{-- The four networks Event Schedule tags people on, one button each for the
                             ones this list has no account on: each opens the Add Link dialog with
                             the network's address typed in, so the owner types only a username.
                             All four are drawn and hidden by script (refreshSocialAsk()), since the
                             dialog's listeners are bound once at load. Outside the list above, whose
                             changes the form counts as edits. The line above them says why, and only
                             while none of the four is there. A saved website that is one of them
                             counts, as it does for the setup guide (Role::askedPlatforms()). --}}
                        @php
                            $socialAskWebsite = \App\Services\Links\SocialPlatforms::askedAccountPlatform(is_string($role->website) ? $role->website : null);
                            $socialAskHave = collect($role->decodeLinks('social_links'))
                                ->map(fn ($link) => \App\Services\Links\SocialPlatforms::askedAccountPlatform($link->url))
                                ->push($socialAskWebsite)
                                ->filter()->flip()->all();
                        @endphp
                        <div class="social-ask" data-social-ask data-website-platform="{{ $socialAskWebsite }}" {!! count($socialAskHave) === count(\App\Services\Links\SocialPlatforms::ASKED_PLATFORMS) ? 'hidden' : '' !!}>
                            <p class="social-ask-why" {!! $socialAskHave ? 'hidden' : '' !!}>{{ __(config('app.is_nexus') ? 'messages.social_links_ask_tag' : 'messages.social_links_ask_follow') }}</p>
                            <div class="social-ask-buttons">
                                @foreach (\App\Services\Links\SocialPlatforms::ASKED_PLATFORMS as $askPlatform => $askPrefill)
                                    @php
                                        $askBrand = \App\Services\Links\SocialPlatforms::getPlatformBrandName($askPlatform);
                                    @endphp
                                    <button type="button"
                                        class="btn-show-add-link social-ask-button"
                                        data-link-type="social_links"
                                        data-platform="{{ $askPlatform }}"
                                        data-prefill="{{ $askPrefill }}"
                                        data-title="{{ __('messages.add_social_platform', ['platform' => $askBrand]) }}"
                                        aria-label="{{ __('messages.add_social_platform', ['platform' => $askBrand]) }}"
                                        {!! isset($socialAskHave[$askPlatform]) ? 'hidden' : '' !!}>
                                        <svg class="social-ask-plus" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M10 4.5v11M4.5 10h11" /></svg>
                                        <x-url-icon class="social-ask-icon" color="currentColor">{{ $askPrefill }}</x-url-icon>
                                        <span>{{ $askBrand }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                        </div>

                        <div class="event-subrows">
                        <!-- Tab Content: Videos -->
                        <x-form-row group="page" tab="videos" :title="__('messages.videos')" class="page-tab" />
                        <div id="page-tab-videos" class="event-subrow-body page-tab-content" hidden>
                        <div id="links-tab-youtube_videos" class="links-tab-content">
                            <ul role="list" class="link-list divide-y divide-gray-200 dark:divide-gray-700 border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden"
                                {!! (!$role->youtube_links || $role->youtube_links == '[]') ? 'style="display:none"' : '' !!}>
                                @if ($role->youtube_links && $role->youtube_links != '[]')
                                @foreach($role->decodeLinks('youtube_links') as $link)
                                <li class="p-4 bg-white dark:bg-gray-800" data-link-url="{{ $link->url }}">
                                    <div class="flex items-start gap-4">
                                        <div class="flex-shrink-0 text-gray-500 dark:text-gray-400 pt-1">
                                            <x-url-icon class="w-5 h-5" color="currentColor">
                                                {{ \App\Services\Links\WebAddresses::clean($link->url) }}
                                            </x-url-icon>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <x-link href="{{ $link->url }}" target="_blank" hideIcon class="block">
                                                <h4 class="text-sm font-semibold break-words line-clamp-2 text-gray-900 dark:text-gray-100">{{ $link->name ?? '' }}</h4>
                                                <img src="{{ $link->thumbnail_url ?? '' }}" class="mt-2 rounded"/>
                                            </x-link>
                                        </div>
                                        <button type="button"
                                            class="btn-remove-link flex-shrink-0 text-red-600 hover:text-red-800 dark:text-red-400 text-sm"
                                            data-link-type="youtube_links" data-link-url="{{ $link->url }}">
                                            {{ __('messages.remove') }}
                                        </button>
                                    </div>
                                </li>
                                @endforeach
                                @endif
                            </ul>
                            <div class="link-empty-state"
                                {!! ($role->youtube_links && $role->youtube_links != '[]') ? 'style="display:none"' : '' !!}>
                                <p class="event-empty">{{ __('messages.no_youtube_videos') }}</p>
                            </div>
                            <button type="button"
                                class="btn-show-add-link text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)]"
                                data-link-type="youtube_links">
                                + {{ __('messages.add_video') }}
                            </button>
                        </div>
                            @if (! $role->isTalent())
                            <div class="mt-6">
                                <x-toggle name="hide_videos"
                                    label="{{ __('messages.hide_videos') }}"
                                    checked="{{ old('hide_videos', $role->hide_videos) }}"
                                    help="{{ __('messages.hide_videos_help') }}" />
                                <x-input-error class="mt-2" :messages="$errors->get('hide_videos')" />
                            </div>
                            @endif
                        </div>
                        <!-- End Tab Content: Videos -->

                        <!-- Tab Content: Gallery -->
                        <x-form-row group="page" tab="gallery" :title="__('messages.gallery')" class="page-tab" :locked="$galleryMode === 'locked' ? 'pro' : null" />
                        <div id="page-tab-gallery" class="event-subrow-body page-tab-content" hidden>
                    @include('partials.gallery-section', [
                        'galleryContext' => 'schedule',
                        'galleryMode' => $galleryMode,
                        'galleryRole' => $role,
                        'galleryCanUpgrade' => (bool) config('app.hosted'),
                        'galleryImageCount' => count($galleryState['images']),
                        'galleryInRow' => true,
                    ])
                        </div>
                        <!-- End Tab Content: Gallery -->

                        <!-- Tab Content: Sponsors -->
                        <x-form-row group="page" tab="sponsors" :title="__('messages.sponsors')" :locked="$role->isPro() ? null : 'pro'" class="page-tab" />
                        <div id="page-tab-sponsors" class="event-subrow-body page-tab-content" hidden>
                        {{-- Above the plan branch on purpose: a guest page prints stored sponsors on any
                             plan, so a schedule whose plan lapsed must still be able to hide them, and to
                             show them again. Drawn once there is a sponsor to hide. --}}
                        @php $storedSponsorCount = count(json_decode($role->sponsor_logos ?? '[]', true) ?: []); @endphp
                        @if ($storedSponsorCount)
                            <div class="mb-6">
                                <x-toggle name="show_sponsors"
                                    label="{{ __('messages.show_sponsors') }}"
                                    checked="{{ old('show_sponsors', $role->show_sponsors !== false) }}"
                                    help="{{ __('messages.show_sponsors_help') }}" />
                                <x-input-error class="mt-2" :messages="$errors->get('show_sponsors')" />
                                <p id="sponsors-hidden-note" class="mt-3 ms-14 text-sm font-medium text-gray-700 dark:text-gray-300" hidden>{{ __('messages.sponsors_hidden_notice') }}</p>
                            </div>
                        @endif
                        @if ($role->isPro())
                            <p class="text-xs text-gray-500 dark:text-gray-400 mb-4">{{ __('messages.sponsor_logos_help') }}</p>

                            <input type="hidden" name="existing_sponsors" id="existing_sponsors_input" value="{{ $role->sponsor_logos ?? '[]' }}" />

                            @php
                                $existingSponsors = json_decode($role->sponsor_logos ?? '[]', true) ?: [];
                                $maxSponsors = config('app.max_sponsors');
                                $sponsorBackground = old('sponsor_background_color', $role->sponsor_background_color);
                                if ($sponsorBackground === 'transparent') {
                                    $sponsorBackgroundMode = 'transparent';
                                } elseif (preg_match('/^#[0-9a-fA-F]{6}$/', (string) $sponsorBackground)) {
                                    $sponsorBackgroundMode = 'custom';
                                } else {
                                    $sponsorBackgroundMode = 'default';
                                }
                            @endphp

                            {{-- The strip's background matters once there is a sponsor to put on it. --}}
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-6" id="sponsor-background-controls" @if (! count($existingSponsors)) hidden @endif>
                                <div>
                                    <x-input-label for="sponsor_background_mode" :value="__('messages.sponsor_background')" />
                                    <select id="sponsor_background_mode" data-action="sponsor-background-change"
                                        class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm">
                                        <option value="default" @selected($sponsorBackgroundMode === 'default')>{{ __('messages.sponsor_background_default') }}</option>
                                        <option value="transparent" @selected($sponsorBackgroundMode === 'transparent')>{{ __('messages.sponsor_background_transparent') }}</option>
                                        <option value="custom" @selected($sponsorBackgroundMode === 'custom')>{{ __('messages.sponsor_background_custom') }}</option>
                                    </select>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('messages.sponsor_background_help') }}</p>
                                </div>
                                <div id="sponsor_background_color_wrapper" class="{{ $sponsorBackgroundMode === 'custom' ? '' : 'hidden' }}">
                                    <x-input-label for="sponsor_background_color_input" :value="__('messages.color')" />
                                    <x-text-input id="sponsor_background_color_input" type="color" class="mt-1 block w-1/2"
                                        :value="$sponsorBackgroundMode === 'custom' ? $sponsorBackground : '#ffffff'"
                                        data-action="sponsor-background-change" />
                                </div>
                            </div>

                            <input type="hidden" name="sponsor_background_color" id="sponsor_background_color" value="{{ $sponsorBackgroundMode === 'default' ? '' : $sponsorBackground }}" />
                            <x-input-error class="mb-4" :messages="$errors->get('sponsor_background_color')" />

                            <p class="event-empty" id="sponsors-empty" @if (count($existingSponsors)) hidden @endif>{{ __('messages.no_sponsors') }}</p>
                            <div id="sponsors-list" class="space-y-3 mb-6">
                                @foreach ($existingSponsors as $index => $sponsor)
                                @php
                                    $logoUrl = '';
                                    if (!empty($sponsor['logo'])) {
                                        if (str_starts_with($sponsor['logo'], 'demo_')) {
                                            $logoUrl = url('/images/demo/' . $sponsor['logo']);
                                        } elseif (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
                                            $logoUrl = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/' . $sponsor['logo'];
                                        } elseif (in_array(config('filesystems.default'), ['local', 'public'])) {
                                            $logoUrl = url('/storage/' . $sponsor['logo']);
                                        } else {
                                            $logoUrl = $sponsor['logo'];
                                        }
                                    }
                                @endphp
                                <div class="sponsor-item flex items-center gap-3 p-3 bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg" data-sponsor='@json($sponsor)' data-logo-url="{{ $logoUrl }}">
                                    <div class="drag-handle cursor-grab text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 flex-shrink-0">
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                            <path d="M7 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/>
                                        </svg>
                                    </div>
                                    <div class="flex-shrink-0 bg-white dark:bg-gray-700 rounded border border-gray-200 dark:border-gray-600 flex items-center justify-center overflow-hidden" style="width: 120px; height: 80px;">
                                        @if ($logoUrl)
                                            <img src="{{ $logoUrl }}" alt="{{ $sponsor['name'] ?? '' }}" class="max-w-full max-h-full object-contain" />
                                        @endif
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <div class="text-sm font-medium text-gray-900 dark:text-gray-100 truncate" data-row-name>{{ $sponsor['name'] ?? '' }}</div>
                                        @if (!empty($sponsor['tier']))
                                            <span class="inline-block text-xs px-1.5 py-0.5 rounded
                                                {{ $sponsor['tier'] === 'gold' ? 'bg-yellow-100 dark:bg-yellow-900/30 text-yellow-800 dark:text-yellow-300' : '' }}
                                                {{ $sponsor['tier'] === 'silver' ? 'bg-gray-200 dark:bg-gray-600 text-gray-700 dark:text-gray-300' : '' }}
                                                {{ $sponsor['tier'] === 'bronze' ? 'bg-orange-100 dark:bg-orange-900/30 text-orange-800 dark:text-orange-300' : '' }}
                                            ">{{ __('messages.' . $sponsor['tier']) }}</span>
                                        @endif
                                        @if (!empty($sponsor['url']))
                                            <div class="text-xs text-gray-500 dark:text-gray-400 truncate">{{ $sponsor['url'] }}</div>
                                        @endif
                                    </div>
                                    <button type="button" data-action="edit-sponsor" class="flex-shrink-0 text-gray-400 hover:text-[var(--brand-blue)] transition-colors">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                        </svg>
                                    </button>
                                    <button type="button" data-action="remove-sponsor" class="flex-shrink-0 text-gray-400 hover:text-red-500 dark:hover:text-red-400 transition-colors">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                    </button>
                                </div>
                                @endforeach
                            </div>

                            <div id="sponsor-limit-message" class="mb-4 {{ count($existingSponsors) >= $maxSponsors ? '' : 'hidden' }}">
                                <div class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3">
                                    <p class="text-sm text-amber-800 dark:text-amber-200 flex items-start gap-2">
                                        <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                        </svg>
                                        <span>{{ __('messages.max_sponsors_reached', ['count' => $maxSponsors]) }}</span>
                                    </p>
                                </div>
                            </div>

                            <div id="sponsor-pending-uploads-message" class="mb-4 hidden">
                                <div class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3">
                                    <p class="text-sm text-amber-800 dark:text-amber-200 flex items-start gap-2">
                                        <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                        </svg>
                                        <span>{{ __('messages.save_sponsors_before_adding_more') }}</span>
                                    </p>
                                </div>
                            </div>

                            {{-- The form is behind its link: always open, it read as a sponsor half filled in.
                                 #add-sponsor-form keeps its own hidden class, which the page script uses for
                                 "the list is full". --}}
                            <button type="button" class="event-link" id="sponsor-form-open">+ {{ __('messages.add_sponsor') }}</button>
                            <div id="sponsor-form-shell" hidden>
                            <div id="add-sponsor-form" class="{{ count($existingSponsors) >= $maxSponsors ? 'hidden' : '' }}">
                                <div class="p-4 bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg border-dashed">
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                                        <div>
                                            <x-input-label for="new_sponsor_name_input" :value="__('messages.sponsor_name')" />
                                            <input type="text" id="new_sponsor_name_input" maxlength="100"
                                                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm" />
                                        </div>
                                        <div>
                                            <x-input-label for="new_sponsor_url_input" :value="__('messages.sponsor_url')" optional />
                                            <input type="url" id="new_sponsor_url_input" maxlength="500"
                                                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm" />
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                                        <div>
                                            <x-input-label :value="__('messages.sponsor_tier')" />
                                            <select id="new_sponsor_tier_input"
                                                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm">
                                                <option value="">—</option>
                                                <option value="gold">{{ __('messages.gold') }}</option>
                                                <option value="silver">{{ __('messages.silver') }}</option>
                                                <option value="bronze">{{ __('messages.bronze') }}</option>
                                            </select>
                                        </div>
                                        <div>
                                            <x-input-label id="sponsor-logo-label" :value="__('messages.logo')" />
                                            <input type="file" id="new_sponsor_logo_input" accept="image/*"
                                                class="mt-1 block w-full text-sm text-gray-500 dark:text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-[var(--brand-button-bg)] file:text-white hover:file:bg-[var(--brand-button-bg-hover)]"
                                                />
                                            <img id="sponsor_logo_preview" src="#" alt="Logo Preview" style="max-height:120px; display:none;" class="mt-2 rounded-lg border border-gray-200 dark:border-gray-600 cursor-pointer" data-lightbox-src />
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <x-secondary-button type="button" data-action="add-sponsor" id="sponsor-action-btn">
                                            <svg id="sponsor-action-icon" class="w-4 h-4 me-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                            </svg>
                                            <span id="sponsor-action-text">{{ __('messages.add_sponsor') }}</span>
                                        </x-secondary-button>
                                        <button type="button" data-action="cancel-edit-sponsor" id="cancel-edit-sponsor-btn"
                                            class="hidden inline-flex items-center px-3 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 bg-gray-200 dark:bg-gray-700 rounded-lg hover:bg-gray-300 dark:hover:bg-gray-600 transition-colors">
                                            {{ __('messages.cancel') }}
                                        </button>
                                        {{-- Closes the form when it was opened to add: the button above is for an edit. --}}
                                        <button type="button" id="sponsor-form-close" class="event-link event-link-quiet">{{ __('messages.cancel') }}</button>
                                    </div>
                                    {{-- Why Add did nothing (no logo chosen, or the list is full). --}}
                                    <p id="sponsor-form-note" class="sched-inline-error" role="alert"></p>
                                </div>
                            </div>

                            </div>

                            <div id="new-sponsor-inputs-container"></div>
                        @else
                            <x-upgrade-prompt tier="pro" :learnMoreUrl="marketing_url('/docs/creating-schedules#sponsors')" :subdomain="$role->subdomain">
                                <x-slot:icon>
                                    <svg class="h-7 w-7 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.41a2.25 2.25 0 013.182 0l2.909 2.91M3.75 21h16.5A2.25 2.25 0 0022.5 18.75V5.25A2.25 2.25 0 0020.25 3H3.75A2.25 2.25 0 001.5 5.25v13.5A2.25 2.25 0 003.75 21z" />
                                    </svg>
                                </x-slot:icon>
                                {{ __('messages.upgrade_sponsor_logos') }}
                            </x-upgrade-prompt>
                        @endif
                        </div>
                        <!-- End Tab Content: Sponsors -->

                        <!-- Tab Content: Venue map -->
                        {{-- A map of the schedule's venues on its guest page (App\Services\VenueMap). Not for
                             a venue schedule, which is one place, nor on an install with no address search
                             (services.map.geocoder_url), nor before the schedule exists. Free on every plan.
                             The two switches are not columns of the schedule: RoleController::update()
                             hands them to VenueMap::saveSettings(). --}}
                        @if ($role->exists && \App\Services\VenueMap::offeredTo($role))
                        @php
                            $venueMapStored = \App\Services\VenueMap::enabledFor($role);
                            $venueMapOn = (bool) old('show_venues_map', $venueMapStored);
                            $venueMapStatus = $venueMapStored ? \App\Services\VenueMap::status($role, auth()->user()) : null;
                        @endphp
                        <x-form-row group="page" tab="map" :title="__('messages.venue_map')" class="page-tab" />
                        <div id="page-tab-map" class="event-subrow-body page-tab-content" hidden>

                        <div class="mb-6">
                            <x-toggle name="show_venues_map"
                                label="{{ __('messages.show_venues_map') }}"
                                checked="{{ $venueMapOn }}"
                                help="{{ __('messages.show_venues_map_help') }}" />
                            <x-input-error class="mt-2" :messages="$errors->get('show_venues_map')" />
                        </div>

                        {{-- A map that starts open is for visitors who have allowed cookies. On an install
                             that fetches street images and asks nobody (cookie_banner_required(), the
                             predicate behind the banner itself) nobody can, so the switch would do
                             nothing and is not drawn. --}}
                        @if (! (map_tiles() && ! cookie_banner_required()))
                        <div class="mb-6" id="venues-map-open-row" @if (! $venueMapOn) hidden @endif>
                            <x-toggle name="venues_map_open"
                                label="{{ __('messages.venues_map_open') }}"
                                checked="{{ old('venues_map_open', \App\Services\VenueMap::startsOpen($role)) }}"
                                help="{{ map_tiles() ? __('messages.venues_map_open_help') : __('messages.venues_map_open_help_plain') }}" />
                            <x-input-error class="mt-2" :messages="$errors->get('venues_map_open')" />
                        </div>
                        @endif

                        {{-- Every venue the map would hold, where each stands and what can be done about it
                             (resources/js/components/VenueMapEditor.vue): take one off the map, move a
                             pin, place one by hand. Drawn once the map is switched on and saved: before
                             that nothing has been asked. An island with an EMPTY host: a venue's name
                             inside a Vue mount would be compiled as a template, and this form is not a
                             Vue app. Its changes are saved at once and are no part of this form's Save. --}}
                        @if ($venueMapStatus)
                        @php
                            $venueMapTiles = map_tiles();
                            $venueMapEditor = [
                                'venues' => $venueMapStatus['venues'],
                                'placedNow' => (int) $venueMapStatus['placed'],
                                'markUrl' => route('role.venue_map.mark', ['subdomain' => $role->subdomain, 'venue' => '__VENUE__']),
                                'csrf' => csrf_token(),
                                'tiles' => $venueMapTiles ? ['url' => $venueMapTiles['url']] : null,
                                'credit' => (string) config('services.map.attribution'),
                                'creditUrl' => preg_match('~^https?://~i', (string) config('services.map.attribution_url')) ? config('services.map.attribution_url') : null,
                                'assets' => [
                                    'leaflet' => asset('vendor/leaflet/leaflet.js').'?v=1.9.4',
                                    'leafletCss' => asset('vendor/leaflet/leaflet.css').'?v=1.9.4',
                                    // The pin's own picture, named outright (see leaflet-loader.js).
                                    'images' => asset('vendor/leaflet/images').'/',
                                ],
                                'rtl' => is_rtl(),
                                't' => [
                                    'venues' => __('messages.venues'),
                                    'none' => __('messages.venue_map_no_venues'),
                                    'help' => __('messages.venue_map_venues_help'),
                                    'streets_note' => __('messages.venue_map_editor_streets', ['provider' => $venueMapTiles['name'] ?? '']),
                                    'state_placed' => __('messages.venue_map_placed'),
                                    'state_approximate' => __('messages.venue_map_approx'),
                                    'state_waiting' => __('messages.venue_map_waiting'),
                                    'state_no_address' => __('messages.venue_map_no_address'),
                                    'state_not_found' => __('messages.venue_map_address_not_found'),
                                    'state_no_country' => __('messages.venue_map_no_country'),
                                    'needs_two' => __('messages.venue_map_needs_two_here'),
                                    'pin_centre' => __('messages.venue_map_pin_centre'),
                                    'expired' => __('messages.venue_map_session_expired'),
                                    'state_hidden' => __('messages.venue_map_off_the_map'),
                                    'state_by_hand' => __('messages.venue_map_by_hand'),
                                    'fix_no_address' => __('messages.venue_map_fix_no_address'),
                                    'fix_no_country' => __('messages.venue_map_fix_no_country'),
                                    'fix_not_found' => __('messages.venue_map_fix_not_found'),
                                    'owner_only' => __('messages.venue_map_owner_only'),
                                    'in_its_events' => __('messages.venue_map_in_its_events'),
                                    'or_place' => __('messages.venue_map_or_place'),
                                    'take_off' => __('messages.venue_map_take_off'),
                                    'put_back' => __('messages.venue_map_put_back'),
                                    'move' => __('messages.venue_map_move_pin'),
                                    'place' => __('messages.venue_map_place_by_hand'),
                                    'edit_venue' => __('messages.venue_map_edit_venue'),
                                    'saved' => __('messages.saved'),
                                    'failed' => __('messages.venue_map_not_saved'),
                                    'where' => __('messages.venue_map_where'),
                                    'drag' => __('messages.venue_map_drag'),
                                    'use_found' => __('messages.venue_map_use_found'),
                                    'save_position' => __('messages.venue_map_save_position'),
                                    'cancel' => __('messages.cancel'),
                                    'map_failed' => __('messages.venue_map_failed'),
                                ],
                            ];
                            // Bare flags, spelled out, as for the guest map: "<" never reaches the block.
                            $venueMapEditorJson = json_encode($venueMapEditor, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                        @endphp
                        <div id="venue-map-venues" class="mb-6" @if (! $venueMapOn) hidden @endif>
                            <div id="es-venue-map-editor" data-venue-map-editor></div>
                            <script type="application/json" id="es-venue-map-editor-json" {!! nonce_attr() !!}>{!! $venueMapEditorJson !!}</script>
                        </div>
                        @endif

                        </div>
                        @endif
                        <!-- End Tab Content: Venue map -->

                        <!-- Tab Content: Accommodation -->
                        @if (\App\Services\Stay22Service::isEnabled())
                        <x-form-row group="page" tab="accommodation" :title="__('messages.accommodation')" class="page-tab" />
                        <div id="page-tab-accommodation" class="event-subrow-body page-tab-content" hidden>

                        <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">{{ __('messages.stay22_help') }}</p>

                        <div class="mb-6">
                            <x-toggle name="stay22_enabled"
                                label="{{ __('messages.stay22_enabled') }}"
                                checked="{{ old('stay22_enabled', $role->stay22_enabled) }}"
                                help="{{ __('messages.stay22_enabled_help', ['operator' => marketing_domain()]) }}" />
                            <x-input-error class="mt-2" :messages="$errors->get('stay22_enabled')" />
                        </div>

                        <div class="mb-6">
                            <x-input-label for="stay22_aid" :value="__('messages.stay22_aid')" optional />
                            <x-text-input id="stay22_aid" name="stay22_aid" type="text"
                                class="mt-1 block w-full font-mono text-sm"
                                :value="old('stay22_aid', $role->stay22_aid)"
                                placeholder="{{ __('messages.stay22_aid_placeholder') }}" />
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                {{ __('messages.stay22_aid_help', ['operator' => marketing_domain()]) }}
                            </p>
                            <x-input-error class="mt-2" :messages="$errors->get('stay22_aid')" />

                            {{-- Restates the consequence as a present-tense fact about THIS schedule
                                 once the map is actually live. The toggle's own help text carries the
                                 same disclosure, because an owner may never scroll this far. --}}
                            @if ($role->stay22_enabled && ! \App\Services\Stay22Service::hasOwnAid($role) && \App\Services\Stay22Service::operatorAid())
                            <div class="mt-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3">
                                <p class="text-sm text-amber-800 dark:text-amber-200 flex items-start gap-2">
                                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                    <span>{{ __('messages.stay22_no_own_aid_warning', ['operator' => marketing_domain()]) }}</span>
                                </p>
                            </div>
                            @endif
                        </div>

                        </div>
                        @endif
                        <!-- End Tab Content: Accommodation -->
                        </div>

                        {{-- Payment Links (hidden) --}}
                        {{-- <div id="links-tab-payment_links" class="links-tab-content hidden">
                            <ul role="list" class="link-list divide-y divide-gray-200 dark:divide-gray-700 border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden"
                                {!! (!$role->payment_links || $role->payment_links == '[]') ? 'style="display:none"' : '' !!}>
                                @if ($role->payment_links && $role->payment_links != '[]')
                                @foreach(json_decode($role->payment_links) as $link)
                                @if ($link)
                                <li class="p-4 bg-white dark:bg-gray-800" data-link-url="{{ $link->url }}">
                                    <div class="flex items-center gap-4">
                                        <div class="flex-shrink-0 text-gray-500 dark:text-gray-400">
                                            <x-url-icon class="w-5 h-5" color="currentColor">
                                                {{ \App\Services\Links\WebAddresses::clean($link->url) }}
                                            </x-url-icon>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <a href="{{ $link->url }}" target="_blank" rel="noopener noreferrer" class="block">
                                                <h4 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ \App\Services\Links\SocialPlatforms::getBrand($link->url) }}</h4>
                                                <p class="text-sm text-gray-500 dark:text-gray-400 truncate">{{ \App\Services\Links\WebAddresses::clean($link->url) }}</p>
                                            </a>
                                        </div>
                                        <button type="button"
                                            class="btn-remove-link flex-shrink-0 text-red-600 hover:text-red-800 dark:text-red-400 text-sm"
                                            data-link-type="payment_links" data-link-url="{{ $link->url }}">
                                            {{ __('messages.remove') }}
                                        </button>
                                    </div>
                                </li>
                                @endif
                                @endforeach
                                @endif
                            </ul>
                            <div class="link-empty-state text-center py-8"
                                {!! ($role->payment_links && $role->payment_links != '[]') ? 'style="display:none"' : '' !!}>
                                <svg class="mx-auto h-12 w-12 text-gray-400 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.no_payment_links') }}</p>
                            </div>
                            <button type="button"
                                class="btn-show-add-link text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] mt-4"
                                data-link-type="payment_links">
                                + {{ __('messages.add_link') }}
                            </button>
                        </div> --}}

                        {{-- old() matters now that social_links can fail validation: without it a
                             bounce-back would silently discard every unsaved link edit. --}}
                        <input type="hidden" name="youtube_links" id="youtube_links_data"
                            value="{{ old('youtube_links', $role->youtube_links ?? '[]') }}">
                        <input type="hidden" name="social_links" id="social_links_data"
                            value="{{ old('social_links', $role->social_links ?? '[]') }}">
                        <input type="hidden" name="payment_links" id="payment_links_data"
                            value="{{ old('payment_links', $role->payment_links ?? '[]') }}">

                    </div>
                </div>

                {{-- Add Link Modal --}}
                <div id="add_link_modal" class="hidden relative z-50" aria-labelledby="add-link-modal-title" role="dialog" aria-modal="true">
                    <div class="fixed inset-0 bg-gray-500/75 dark:bg-gray-900/75 transition-opacity" aria-hidden="true"></div>
                    <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
                        <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
                                <input type="hidden" id="link_type" />
                                <div class="relative transform overflow-hidden rounded-lg bg-white dark:bg-gray-800 px-4 pb-4 pt-5 text-start shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-lg sm:p-6">
                                    <div>
                                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-green-100 dark:bg-green-900/30">
                                            <svg class="h-6 w-6 text-green-600 dark:text-green-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244" />
                                            </svg>
                                        </div>
                                        <div class="mt-3 text-center sm:mt-5">
                                            <h3 class="text-base font-semibold leading-6 text-gray-900 dark:text-gray-100" id="add-link-modal-title">
                                                {{ __('messages.add_link') }}</h3>
                                            <div class="mt-2">
                                                {{-- An address: left to right in every language, and nothing
                                                     a phone's keyboard should capitalise or correct. --}}
                                                <x-text-input id="link" type="url" class="mt-1 block w-full" dir="ltr" autocapitalize="off" autocorrect="off" spellcheck="false" autofocus />
                                                <p id="link-error" class="mt-2 text-sm text-red-600 dark:text-red-400" style="display:none"></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mt-5 sm:mt-6 sm:grid sm:grid-flow-row-dense sm:grid-cols-2 sm:gap-3">
                                        {{-- "Add", not "Save": the link joins the list, and the form's own Save
                                             is what keeps it. --}}
                                        <x-brand-button type="button" id="btn-save-link" class="w-full sm:col-start-2">{{ __('messages.add') }}</x-brand-button>
                                        <button type="button"
                                            class="btn-hide-add-link mt-3 inline-flex w-full items-center justify-center rounded-lg bg-gray-200 dark:bg-gray-700 px-5 py-3 text-base font-semibold text-gray-900 dark:text-gray-100 shadow-sm ring-1 ring-inset ring-gray-300 dark:ring-gray-600 hover:bg-gray-300 dark:hover:bg-gray-600 transition-colors sm:col-start-1 sm:mt-0"
                                            >{{ __('messages.cancel') }}</button>
                                    </div>
                                </div>
                        </div>
                    </div>
                </div>
                @endif

                <button type="button" class="mobile-section-header" data-section="section-subschedules">
                    <span class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />
                        </svg>
                        <span class="section-nav-text">
                            <span>{{ __('messages.customize') }}</span>
                            <span class="section-nav-summary" data-summary="section-subschedules"><bdi dir="{{ $summaryDir }}"></bdi></span>
                        </span>
                        <span class="section-nav-dot" data-dirty-dot="section-subschedules" hidden></span>
                    </span>
                    <svg class="w-5 h-5 text-gray-400 transition-transform duration-200 accordion-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>
                <div id="section-subschedules" class="section-content lg:mt-0">
                    <div class="form-kit-col">

                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-6 flex items-center gap-2">
                            <span class="section-heading-name inline-flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />
                                </svg>
                                {{ __('messages.customize') }}
                            </span>
                        </h2>


                        <div class="event-subrows">
                        <!-- Tab Content: Sub-schedules -->
                        <x-form-row group="customize" tab="subschedules" :title="__('messages.subschedules')" class="customize-tab" />
                        <div id="customize-tab-subschedules" class="event-subrow-body customize-tab-content" hidden>

                        <p class="mb-4 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.subschedules_help_parts') }}</p>
                        <div class="mb-6">
                            {{-- Says the list was on the page: without it a save deletes no sub-schedule
                                 (RoleController::update), so a save that never showed them cannot. --}}
                            <input type="hidden" name="groups_submitted" value="1">
                            <div id="groups-list">
                                @php $groups = $role->groups ?? []; @endphp
                                {{-- One line for each: its name, its colour, and under them its own address.
                                     A row is a direct child of #group-items (the browser tests and the
                                     script that watches the list for removals both count on that). --}}
                                @php
                                    $subscheduleSecondName = $role->language_code !== 'en' || app()->getLocale() !== 'en';
                                    // What the second field of a row holds: the name in the language the
                                    // schedule is translated into. It was labelled "English name" whatever
                                    // that language was.
                                    $secondNameLabel = __('messages.name').' ('.$role->translationLanguageName().')';
                                @endphp
                                <div id="group-items" class="event-list">
                                    @foreach(old('groups', $groups) as $i => $group)
                                        @php
                                            $groupKey = is_object($group) ? $group->id : $i;
                                            $groupSlug = is_object($group) ? $group->slug : ($group['slug'] ?? '');
                                        @endphp
                                        <div class="event-list-row" data-list-row>
                                            <div class="min-w-0 flex-1">
                                                <div class="sched-sub-line {{ $subscheduleSecondName ? '' : 'no-second' }}">
                                                    <x-text-input name="groups[{{ $groupKey }}][name]" type="text" class="block w-full" :value="is_object($group) ? $group->name : $group['name'] ?? ''"
                                                        aria-label="{{ __('messages.name') }}" placeholder="{{ __('messages.name') }}" />
                                                    @if ($subscheduleSecondName)
                                                    <x-text-input name="groups[{{ $groupKey }}][name_en]" type="text" class="block w-full" :value="is_object($group) ? $group->name_en : $group['name_en'] ?? ''"
                                                        aria-label="{{ $secondNameLabel }}" placeholder="{{ $secondNameLabel }}" />
                                                    @endif
                                                    <div class="vue-color-picker" title="{{ __('messages.color') }}" data-props="{{ json_encode([
                                                        'name' => 'groups[' . $groupKey . '][color]',
                                                        'initialColor' => is_object($group) ? $group->color : ($group['color'] ?? ''),
                                                        'colors' => ['#EF4444','#F97316','#EAB308','#84CC16','#22C55E','#14B8A6','#06B6D4','#0EA5E9','#3B82F6','#6366F1','#A855F7','#EC4899','#F43F5E','#6B7280'],
                                                        'clearLabel' => __('messages.clear'),
                                                        'label' => __('messages.color'),
                                                        'align' => 'end',
                                                    ]) }}"></div>
                                                </div>
                                                @if ($groupSlug)
                                                <div class="sched-sub-url" id="group-url-display-{{ $groupKey }}">
                                                    <a href="{{ $schedulePathBase }}/{{ $groupSlug }}" target="_blank" rel="noopener" class="sched-sub-link" dir="ltr">{{ \App\Services\Links\WebAddresses::clean($schedulePathBase) }}/{{ $groupSlug }}</a>
                                                    <button type="button" data-action="copy-group-url" data-copy-url="{{ $schedulePathBase }}/{{ $groupSlug }}" class="event-icon-btn" title="{{ __('messages.copy') }}" aria-label="{{ __('messages.copy') }}">
                                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0013.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 01-.75.75H9a.75.75 0 01-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 01-2.25 2.25H6.75A2.25 2.25 0 014.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 011.927-.184" />
                                                        </svg>
                                                    </button>
                                                    <button type="button" data-action="toggle-group-slug" data-group-id="{{ $groupKey }}" id="edit-button-{{ $groupKey }}" class="event-link" title="{{ __('messages.edit') }}: {{ __('messages.slug') }}">{{ __('messages.edit') }}</button>
                                                </div>
                                                <div class="sched-sub-url hidden" id="group-slug-edit-{{ $groupKey }}">
                                                    <span class="event-slug-prefix" dir="ltr">{{ \App\Services\Links\WebAddresses::clean($schedulePathBase) }}/</span>
                                                    <x-text-input id="group_slug_{{ $groupKey }}" name="groups[{{ $groupKey }}][slug]" type="text" class="block w-full" :value="$groupSlug" aria-label="{{ __('messages.slug') }}" />
                                                    <button type="button" data-action="toggle-group-slug" data-group-id="{{ $groupKey }}" id="cancel-button-{{ $groupKey }}" class="event-link hidden">{{ __('messages.cancel') }}</button>
                                                </div>
                                                @endif
                                            </div>
                                            <button type="button" data-action="remove-list-row" class="event-icon-btn is-remove" title="{{ __('messages.remove') }}" aria-label="{{ __('messages.remove') }}">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                                <button type="button" data-action="add-group-field" class="event-link mt-3">
                                    + {{ __('messages.add_subschedule') }}
                                </button>
                            </div>
                            <x-input-error class="mt-2" :messages="$errors->get('groups')" />
                        </div>

                        </div>
                        <!-- End Tab Content: Sub-schedules -->

                        <!-- Tab Content: Custom Fields -->
                        <x-form-row group="customize" tab="custom-fields" :title="__('messages.custom_fields')" :locked="$role->isPro() ? null : 'pro'" class="customize-tab" />
                        <div id="customize-tab-custom-fields" class="event-subrow-body customize-tab-content" hidden>
                        @if ($role->isPro())
                        <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
                            {{ __('messages.event_custom_fields_help') }}
                            {{ __('messages.event_custom_fields_request_help') }}
                            {{ __('messages.event_custom_fields_event_page_help') }}
                        </p>

                        <input type="hidden" name="event_custom_fields_submitted" value="1">
                        <div id="event-custom-fields-container">
                            @php
                                $eventCustomFields = $role->event_custom_fields ?? [];
                                $fieldIndex = 0;
                                $customFieldRegexPresets = \App\Utils\CustomFieldUtils::regexPresets();
                            @endphp
                            @foreach($eventCustomFields as $fieldKey => $field)
                            <div class="mb-4 p-4 border border-gray-200 dark:border-gray-700 rounded-lg event-custom-field-item flex items-start gap-3" data-field-key="{{ $fieldKey }}" data-field-index="{{ $field['index'] ?? '' }}">
                                <div class="custom-field-drag-handle cursor-grab text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 flex-shrink-0 mt-1 {{ count($eventCustomFields) > 1 ? '' : 'hidden' }}">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                        <path d="M7 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/>
                                    </svg>
                                </div>
                                <div class="flex-1 min-w-0">
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <x-input-label :value="__('messages.field_name')" class="text-sm" />
                                        <x-text-input type="text" name="event_custom_fields[{{ $fieldKey }}][name]"
                                            value="{{ $field['name'] ?? '' }}"
                                            class="mt-1 block w-full" required />
                                    </div>
                                    <div>
                                        <x-input-label :value="__('messages.field_type')" class="text-sm" />
                                        <select name="event_custom_fields[{{ $fieldKey }}][type]"
                                            data-action="toggle-field-options"
                                            class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                            <option value="string" {{ ($field['type'] ?? 'string') === 'string' ? 'selected' : '' }}>{{ __('messages.type_string') }}</option>
                                            <option value="multiline_string" {{ ($field['type'] ?? '') === 'multiline_string' ? 'selected' : '' }}>{{ __('messages.type_multiline_string') }}</option>
                                            <option value="switch" {{ ($field['type'] ?? '') === 'switch' ? 'selected' : '' }}>{{ __('messages.type_switch') }}</option>
                                            <option value="date" {{ ($field['type'] ?? '') === 'date' ? 'selected' : '' }}>{{ __('messages.type_date') }}</option>
                                            <option value="dropdown" {{ ($field['type'] ?? '') === 'dropdown' ? 'selected' : '' }}>{{ __('messages.type_dropdown') }}</option>
                                            <option value="multiselect" {{ ($field['type'] ?? '') === 'multiselect' ? 'selected' : '' }}>{{ __('messages.type_multiselect') }}</option>
                                        </select>
                                    </div>
                                </div>
                                {{-- sched-field-more: the parts of a field that are rarely touched (its name in the
                                     second language, the pattern its answer must match, the note for the AI
                                     import) fold behind "More options", so a saved field is two lines. --}}
                                @if($role->language_code !== 'en')
                                <div class="mt-3 sched-field-more" hidden>
                                    <x-input-label :value="$secondNameLabel" class="text-sm" />
                                    <x-text-input type="text" name="event_custom_fields[{{ $fieldKey }}][name_en]"
                                        value="{{ $field['name_en'] ?? '' }}"
                                        class="mt-1 block w-full"
                                        :placeholder="__('messages.auto_translated_placeholder')" />
                                </div>
                                @endif
                                <div class="mt-3 event-field-options-container" style="{{ in_array($field['type'] ?? '', ['dropdown', 'multiselect']) ? '' : 'display: none;' }}">
                                    <x-input-label :value="__('messages.field_options')" class="text-sm" />
                                    <x-text-input type="text" name="event_custom_fields[{{ $fieldKey }}][options]"
                                        value="{{ $field['options'] ?? '' }}"
                                        class="mt-1 block w-full"
                                        :placeholder="__('messages.options_placeholder')" />
                                </div>
                                <div class="sched-field-more" hidden>
                                <div class="mt-3 event-field-regex-container" style="{{ in_array($field['type'] ?? 'string', ['string', 'multiline_string']) ? '' : 'display: none;' }}">
                                    <x-input-label :value="__('messages.field_regex')" class="text-sm" />
                                    <div class="mt-1 grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <select data-action="custom-field-regex-preset"
                                            class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm">
                                            <option value="">{{ __('messages.field_regex_preset') }}</option>
                                            @foreach ($customFieldRegexPresets as $presetLabel => $presetPattern)
                                            <option value="{{ $presetPattern }}" {{ ($field['regex'] ?? '') === $presetPattern ? 'selected' : '' }}>{{ $presetLabel }}</option>
                                            @endforeach
                                        </select>
                                        <x-text-input type="text" name="event_custom_fields[{{ $fieldKey }}][regex]"
                                            value="{{ $field['regex'] ?? '' }}"
                                            data-action="custom-field-regex-input"
                                            class="block w-full font-mono text-sm event-field-regex-input"
                                            :placeholder="__('messages.field_regex_placeholder')" />
                                    </div>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('messages.field_regex_help') }}</p>
                                    <div class="mt-2 flex items-center gap-2">
                                        <x-text-input type="text"
                                            data-action="custom-field-regex-test"
                                            class="block w-full text-sm event-field-regex-test"
                                            :placeholder="__('messages.field_regex_test')" />
                                        <span class="event-field-regex-result text-xs whitespace-nowrap" aria-live="polite"></span>
                                    </div>
                                    <div class="mt-2">
                                        <x-input-label :value="__('messages.field_regex_hint')" class="text-sm" />
                                        <x-text-input type="text" name="event_custom_fields[{{ $fieldKey }}][regex_hint]"
                                            value="{{ $field['regex_hint'] ?? '' }}"
                                            class="mt-1 block w-full"
                                            :placeholder="__('messages.field_regex_hint_placeholder')" />
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <x-input-label :value="__('messages.ai_prompt_custom_field')" class="text-sm" />
                                    <textarea name="event_custom_fields[{{ $fieldKey }}][ai_prompt]"
                                        class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm ai-prompt-textarea"
                                        rows="2"
                                        maxlength="500">{{ $field['ai_prompt'] ?? '' }}</textarea>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('messages.ai_prompt_custom_field_help') }}</p>
                                </div>
                                </div>
                                <div class="mt-3 flex items-center justify-between gap-4">
                                    {{-- Two lines on purpose: how the field is asked, then where a visitor
                                         meets it. As one wrapping row the break fell wherever a language's
                                         labels put it, and in English "Show as filter" ended up alone under
                                         the box that dims with it. --}}
                                    <div class="flex flex-col gap-y-2">
                                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                                        <div class="flex items-center">
                                            <input type="checkbox" name="event_custom_fields[{{ $fieldKey }}][required]"
                                                id="event_field_required_{{ $fieldKey }}"
                                                value="1"
                                                {{ !empty($field['required']) ? 'checked' : '' }}
                                                class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                                            <label for="event_field_required_{{ $fieldKey }}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">{{ __('messages.field_required') }}</label>
                                        </div>
                                        <div class="flex items-center" title="{{ __('messages.field_private_help') }}">
                                            <input type="checkbox" name="event_custom_fields[{{ $fieldKey }}][private]"
                                                id="event_field_private_{{ $fieldKey }}"
                                                data-action="custom-field-private-toggle"
                                                value="1"
                                                {{ !empty($field['private']) ? 'checked' : '' }}
                                                class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                                            <label for="event_field_private_{{ $fieldKey }}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">{{ __('messages.field_private') }}</label>
                                        </div>
                                        <div class="flex items-center" title="{{ __('messages.field_show_on_request_help') }}">
                                            {{-- Paired hidden 0: this checkbox defaults to on, so an unchecked box has to post
                                                 something the controller can tell apart from an older field that has no flag. --}}
                                            <input type="hidden" name="event_custom_fields[{{ $fieldKey }}][show_on_request]" value="0">
                                            <input type="checkbox" name="event_custom_fields[{{ $fieldKey }}][show_on_request]"
                                                id="event_field_show_on_request_{{ $fieldKey }}"
                                                value="1"
                                                {{ ($field['show_on_request'] ?? true) ? 'checked' : '' }}
                                                data-action="custom-field-on-request-toggle"
                                                class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                                            <label for="event_field_show_on_request_{{ $fieldKey }}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">{{ __('messages.field_show_on_request') }}</label>
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                                        {{-- Off unless ticked, so no hidden twin: an absent flag and an unticked box
                                             mean the same thing (ScheduleCustomFields::isEventCustomFieldOnEventPage()). Dimmed, not
                                             disabled, while the field is private, as the filter box beside it is. --}}
                                        <div class="flex items-center event-field-on-event-container transition-opacity duration-200" title="{{ __('messages.field_show_on_event_help') }}">
                                            <input type="checkbox" name="event_custom_fields[{{ $fieldKey }}][show_on_event]"
                                                id="event_field_show_on_event_{{ $fieldKey }}"
                                                data-action="custom-field-on-event-toggle"
                                                value="1"
                                                {{ !empty($field['show_on_event']) ? 'checked' : '' }}
                                                class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded event-field-on-event-input">
                                            <label for="event_field_show_on_event_{{ $fieldKey }}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">{{ __('messages.field_show_on_event') }}</label>
                                        </div>
                                        @php
                                            $fieldTypeForFilter = $field['type'] ?? 'string';
                                        @endphp
                                        {{-- Paired hidden 0, like show_on_request: the default depends on the type,
                                             so an unchecked box has to post something the controller can tell apart
                                             from an older field with no flag. data-touched marks a saved choice that
                                             DIFFERS from the type's default, which updateEventFieldFilterState() then
                                             never overrides on a type change. Not "has a saved flag": every save
                                             stores one, so that would freeze every field after its first save. --}}
                                        <div class="flex items-center event-field-filter-container transition-opacity duration-200" style="{{ in_array($fieldTypeForFilter, \App\Models\Role::FILTERABLE_CUSTOM_FIELD_TYPES, true) ? '' : 'display: none;' }}">
                                            <input type="hidden" name="event_custom_fields[{{ $fieldKey }}][filter]" value="0">
                                            <input type="checkbox" name="event_custom_fields[{{ $fieldKey }}][filter]"
                                                id="event_field_filter_{{ $fieldKey }}"
                                                data-action="custom-field-filter-toggle"
                                                @if (array_key_exists('filter', $field) && (bool) $field['filter'] !== \App\Services\Schedules\ScheduleCustomFields::customFieldFilterDefault($fieldTypeForFilter)) data-touched="1" @endif
                                                value="1"
                                                {{ ($field['filter'] ?? \App\Services\Schedules\ScheduleCustomFields::customFieldFilterDefault($fieldTypeForFilter)) ? 'checked' : '' }}
                                                class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded event-field-filter-input">
                                            <label for="event_field_filter_{{ $fieldKey }}" class="ms-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">{{ __('messages.field_show_as_filter') }}</label>
                                        </div>
                                        <input type="hidden" name="event_custom_fields[{{ $fieldKey }}][index]" value="{{ $field['index'] ?? '' }}">
                                        @if(!empty($field['index']))
                                        <span class="text-xs text-gray-400 dark:text-gray-500 font-mono">→ {custom_{{ $field['index'] }}}</span>
                                        @endif
                                    </div>
                                    </div>
                                    <span class="flex flex-shrink-0 items-center gap-4">
                                    <button type="button" data-action="toggle-field-more" class="event-link" aria-expanded="false">{{ __('messages.more_options') }}</button>
                                    <button type="button" data-action="remove-custom-field" class="event-link is-danger">
                                        {{ __('messages.remove') }}
                                    </button>
                                    </span>
                                </div>
                                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400 event-field-filter-help" style="display: none;"
                                    data-help="{{ __('messages.field_show_as_filter_help') }}"
                                    data-switch-note="{{ __('messages.field_show_on_event_switch_note') }}"
                                    data-request-note="{{ __('messages.field_request_answer_public_note') }}"
                                    data-private-note="{{ __('messages.field_filter_private_note') }}"></p>
                                </div>
                            </div>
                            @endforeach
                        </div>

                        <button type="button" data-action="add-custom-field" id="add-event-custom-field-btn" class="text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] {{ count($eventCustomFields) >= 10 ? 'hidden' : '' }}">
                            + {{ __('messages.add_field') }}
                        </button>

                        <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                            {{ __('messages.event_custom_fields_graphic_help') }}
                        </p>
                        @else
                        <x-upgrade-prompt tier="pro" :learnMoreUrl="marketing_url('/features/custom-fields')" :subdomain="$role->subdomain">
                            <x-slot:icon>
                                <svg class="h-7 w-7 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zM3.75 12h.007v.008H3.75V12zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm-.375 5.25h.007v.008H3.75v-.008zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />
                                </svg>
                            </x-slot:icon>
                            {{ __('messages.custom_fields_pro_only') }}
                        </x-upgrade-prompt>
                        @endif
                        </div>
                        <!-- End Tab Content: Custom Fields -->

                        <!-- Tab Content: Categories -->
                        <x-form-row group="customize" tab="categories" :title="__('messages.categories')" class="customize-tab" />
                        <div id="customize-tab-categories" class="event-subrow-body customize-tab-content" hidden>
                            <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
                                {{ __('messages.categories_help') }}
                            </p>

                            <input type="hidden" name="event_categories_submitted" value="1">

                            @php
                                $effectiveCategories = (new \App\Services\Schedules\ScheduleCategories($role))->getEventCategories();
                                $systemDefaults = config('app.event_categories', []);
                                if (empty($effectiveCategories)) {
                                    // Pre-fill from system defaults so first save materialises them as editable rows.
                                    foreach ($systemDefaults as $id => $englishName) {
                                        $key = str_replace(' & ', '_&_', strtolower($englishName));
                                        $key = str_replace(' ', '_', $key);
                                        $effectiveCategories[] = [
                                            'id' => $id,
                                            'name' => __("messages.{$key}"),
                                            'is_custom' => false,
                                            'color' => null,
                                        ];
                                    }
                                }
                                usort($effectiveCategories, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

                                // 12 system defaults (alphabetised, with localised names) for the JS Reset handler.
                                // events_count preserves the in-use confirmation gate after Reset rebuilds the row.
                                $defaultCategoriesForReset = [];
                                foreach ($systemDefaults as $id => $englishName) {
                                    $key = str_replace(' & ', '_&_', strtolower($englishName));
                                    $key = str_replace(' ', '_', $key);
                                    $defaultCategoriesForReset[] = [
                                        'id' => $id,
                                        'name' => __("messages.{$key}"),
                                        'events_count' => ($event_category_counts ?? [])[$id] ?? 0,
                                    ];
                                }
                                usort($defaultCategoriesForReset, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
                            @endphp

                            {{-- One line for each, as the sub-schedules are: its name, the name in the second
                                 language where there is one, its colour. A row is a direct child of the
                                 container and keeps the classes the page script and the browser test find it
                                 by (event-category-item, event-category-name, event-category-id). --}}
                            <div id="event-categories-container" class="event-list sched-list"
                                 data-next-id="{{ (new \App\Services\Schedules\ScheduleCategories($role))->nextCustomCategoryId() }}"
                                 data-default-categories="{{ json_encode($defaultCategoriesForReset, JSON_UNESCAPED_UNICODE) }}">
                                @foreach($effectiveCategories as $i => $cat)
                                @php
                                    $isCustom = $cat['id'] >= 100;
                                    $systemName = $systemDefaults[$cat['id']] ?? null;
                                    $renamed = ! $isCustom && $systemName && $cat['name'] !== $systemName;
                                @endphp
                                {{-- Keep data-action="remove-event-category" (not the generic remove-parent-item) so the in-use confirmation dialog still runs via data-events-count. --}}
                                <div class="event-list-row event-category-item" data-list-row data-category-id="{{ $cat['id'] }}" data-is-custom="{{ $isCustom ? '1' : '0' }}">
                                    <input type="hidden" name="event_categories[{{ $i }}][id]" value="{{ $cat['id'] }}" class="event-category-id">
                                    <div class="min-w-0 flex-1">
                                        <div class="sched-sub-line {{ $subscheduleSecondName ? '' : 'no-second' }}">
                                            <x-text-input
                                                type="text"
                                                name="event_categories[{{ $i }}][name]"
                                                value="{{ $cat['name'] }}"
                                                maxlength="80"
                                                class="block w-full event-category-name"
                                                data-events-count="{{ ($event_category_counts ?? [])[$cat['id']] ?? 0 }}"
                                                aria-label="{{ __('messages.name') }}" placeholder="{{ __('messages.name') }}"
                                            />
                                            @if ($subscheduleSecondName)
                                            <x-text-input
                                                type="text"
                                                name="event_categories[{{ $i }}][name_en]"
                                                :value="$cat['name_en'] ?? ''"
                                                maxlength="80"
                                                class="block w-full"
                                                aria-label="{{ $secondNameLabel }}" placeholder="{{ $secondNameLabel }}"
                                            />
                                            @endif
                                            <div class="vue-color-picker" title="{{ __('messages.color') }}" data-props="{{ json_encode([
                                                'name' => 'event_categories[' . $i . '][color]',
                                                'initialColor' => $cat['color'] ?? '',
                                                'colors' => ['#EF4444','#F97316','#EAB308','#84CC16','#22C55E','#14B8A6','#06B6D4','#0EA5E9','#3B82F6','#6366F1','#A855F7','#EC4899','#F43F5E','#6B7280'],
                                                'clearLabel' => __('messages.clear'),
                                                'label' => __('messages.color'),
                                                'align' => 'end',
                                            ]) }}"></div>
                                        </div>
                                        @if($renamed)
                                        <p class="mt-1 text-xs text-gray-400 dark:text-gray-500 font-mono">{{ __('messages.was_named', ['name' => $systemName]) }}</p>
                                        @endif
                                    </div>
                                    <button type="button" data-action="remove-event-category" class="event-icon-btn is-remove" title="{{ __('messages.remove') }}" aria-label="{{ __('messages.remove') }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                                    </button>
                                </div>
                                @endforeach
                            </div>

                            <div class="mt-4 flex items-center justify-between">
                                <button type="button" id="add-event-category-btn" class="event-link">
                                    + {{ __('messages.add_category') }}
                                </button>
                                <button type="button" id="reset-event-categories-btn" class="event-link event-link-quiet">
                                    {{ __('messages.reset_to_defaults') }}
                                </button>
                            </div>
                        </div>
                        <!-- End Tab Content: Categories -->

                        <!-- Tab Content: Custom Labels -->
                        <x-form-row group="customize" tab="custom-labels" :title="__('messages.custom_labels')" :locked="$role->isPro() ? null : 'pro'" class="customize-tab" />
                        <div id="customize-tab-custom-labels" class="event-subrow-body customize-tab-content" hidden>
                        @if ($role->isPro())
                        <input type="hidden" name="custom_labels_submitted" value="1">
                        <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
                            {{ __('messages.custom_labels_help') }}
                            {{ __('messages.custom_labels_example', ['label' => __('messages.buy_tickets')]) }}
                        </p>

                        <div class="flex gap-2 mb-6">
                            <select id="custom-label-select" data-searchable class="flex-1 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                <option value="">{{ __('messages.select_label_to_customize') }}</option>
                                @php
                                    $existingLabelKeys = array_keys($role->custom_labels ?? []);
                                    $availableLabels = collect(\App\View\Schedules\ScheduleLook::getCustomizableLabels())
                                        ->filter(fn($v, $k) => !in_array($k, $existingLabelKeys))
                                        ->mapWithKeys(fn($v, $k) => [$k => $k === 'lineup' ? \App\Utils\ScheduleTypeLabel::lineup() : __('messages.' . $k)])
                                        ->sort(SORT_LOCALE_STRING);
                                @endphp
                                @foreach($availableLabels as $labelKey => $labelTranslated)
                                    <option value="{{ $labelKey }}">{{ $labelTranslated }}</option>
                                @endforeach
                            </select>
                            <x-secondary-button type="button" data-action="add-custom-label" disabled class="opacity-50 cursor-not-allowed flex-shrink-0">
                                {{ __('messages.add') }}
                            </x-secondary-button>
                        </div>

                        {{-- One line for each: which word it replaces, then what it says instead. The first
                             span of a row is the word's own name: the page script sorts and restores
                             options by it. --}}
                        <div id="custom-labels-list" class="event-list sched-list">
                            {{-- A word's name as the add list above names it: "lineup" is ScheduleTypeLabel's, so an
                                 operator's own word for the performers is kept here too. --}}
                            @php
                                $labelName = fn ($k) => $k === 'lineup' ? \App\Utils\ScheduleTypeLabel::lineup() : __('messages.' . $k);
                            @endphp
                            @foreach(collect($role->custom_labels ?? [])->sortBy(fn($v, $k) => $labelName($k), SORT_LOCALE_STRING) as $labelKey => $labelData)
                            <div class="event-list-row custom-label-item" data-list-row data-label-key="{{ $labelKey }}">
                                <span class="sched-label-name" data-row-name>{{ $labelName($labelKey) }}</span>
                                <div class="sched-label-fields {{ $role->language_code !== 'en' ? 'has-second' : '' }}">
                                    <x-text-input type="text" name="custom_labels[{{ $labelKey }}][value]"
                                        value="{{ $labelData['value'] ?? '' }}"
                                        class="block w-full"
                                        aria-label="{{ $labelName($labelKey) }}"
                                        placeholder="{{ $labelName($labelKey) }}"
                                        maxlength="200" />
                                    @if($role->language_code !== 'en')
                                    <x-text-input type="text" name="custom_labels[{{ $labelKey }}][value_en]"
                                        value="{{ $labelData['value_en'] ?? '' }}"
                                        class="block w-full"
                                        aria-label="{{ $secondNameLabel }}"
                                        :placeholder="__('messages.auto_translated_placeholder')"
                                        maxlength="200" />
                                    @endif
                                </div>
                                <button type="button" data-action="remove-custom-label" class="event-icon-btn is-remove" title="{{ __('messages.remove') }}" aria-label="{{ __('messages.remove') }}">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                                </button>
                            </div>
                            @endforeach
                        </div>
                        @else
                        <x-upgrade-prompt tier="pro" :learnMoreUrl="marketing_url('/features/custom-labels')" :subdomain="$role->subdomain">
                            <x-slot:icon>
                                <svg class="h-7 w-7 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M6 6h.008v.008H6V6z" />
                                </svg>
                            </x-slot:icon>
                            {{ __('messages.custom_labels_pro_only') }}
                        </x-upgrade-prompt>
                        @endif
                        </div>
                        </div>
                        <!-- End Tab Content: Custom Labels -->

                    </div>
                </div>

                <button type="button" class="mobile-section-header" data-section="section-engagement">
                    <span class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                        </svg>
                        <span class="section-nav-text">
                            <span>{{ __('messages.engagement') }}</span>
                            <span class="section-nav-summary" data-summary="section-engagement"><bdi dir="{{ $summaryDir }}"></bdi></span>
                        </span>
                        <span class="section-nav-dot" data-dirty-dot="section-engagement" hidden></span>
                    </span>
                    <svg class="w-5 h-5 text-gray-400 transition-transform duration-200 accordion-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>
                <div id="section-engagement" class="section-content lg:mt-0">
                    <div class="form-kit-col">
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-6 flex items-center gap-2">
                            <span class="section-heading-name inline-flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                                </svg>
                                {{ __('messages.engagement') }}
                            </span>
                        </h2>

                        @php $showRequestsTab = $role->isCurator() || $role->isVenue() || $role->isTalent(); @endphp


                        <div class="event-subrows">
                        <!-- Tab Content: Requests -->
                        @if ($showRequestsTab)
                        <x-form-row group="engagement" tab="requests" :title="__('messages.requests')" class="engagement-tab" />
                        <div id="engagement-tab-requests" class="event-subrow-body engagement-tab-content" hidden>

                        <div class="mb-6">
                            <x-toggle name="accept_requests"
                                label="{{ __('messages.accept_requests') }}"
                                checked="{{ old('accept_requests', $role->accept_requests) }}"
                                help="{{ __($role->isTalent() ? 'messages.accept_requests_help_talent' : 'messages.accept_requests_help') }}" />
                            <x-input-error class="mt-2" :messages="$errors->get('accept_requests')" />
                        </div>
                        @if (! $role->isTalent())
                        <div class="mb-6" id="require_account_section">
                            <x-toggle name="require_account"
                                label="{{ __('messages.require_account') }}"
                                checked="{{ old('require_account', $role->exists ? $role->require_account : ($role->require_account ?? $role->isCurator())) }}"
                                help="{{ __('messages.require_account_help') }}" />
                            <x-input-error class="mt-2" :messages="$errors->get('require_account')" />
                        </div>
                        <div class="mb-6" id="event_request_form_section">
                            <x-input-label :value="__('messages.event_request_form')" />
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 mb-3">{{ __('messages.event_request_form_help') }}</p>
                            <div class="space-y-2">
                                <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-200 dark:border-gray-700 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors duration-200">
                                    <input type="radio" name="event_request_form" value="import"
                                        {{ old('event_request_form', $role->event_request_form ?? 'import') === 'import' ? 'checked' : '' }}
                                        class="mt-0.5 h-4 w-4 border-gray-300" style="accent-color: var(--brand-blue)">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ __('messages.ai_import') }}</div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.ai_import_description') }}</div>
                                    </div>
                                </label>
                                <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-200 dark:border-gray-700 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors duration-200">
                                    <input type="radio" name="event_request_form" value="booking"
                                        {{ old('event_request_form', $role->event_request_form ?? 'import') === 'booking' ? 'checked' : '' }}
                                        class="mt-0.5 h-4 w-4 border-gray-300" style="accent-color: var(--brand-blue)">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ __('messages.booking_form') }}</div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.booking_form_description') }}</div>
                                    </div>
                                </label>
                            </div>
                        </div>
                        @endif
                        {{-- Booking form options, saved by ScheduleFormFields::applyBookingFormConfig(). Rendered for
                             every type, since a talent always uses the booking form; the script at the top of
                             the page shows it only while the booking form is the one guests get. --}}
                        @php
                            $bookingFormOptions = (new \App\Services\Schedules\BookingForm($role))->bookingFormConfig();
                            $bookingFieldLabels = [
                                'event_name' => __('messages.event_name'),
                                'date_time' => __('messages.date_and_time'),
                                'description' => __('messages.description'),
                                'location' => __('messages.location'),
                            ];
                            // A venue is its own location, so that requirement never applies there.
                            if ($role->isVenue()) {
                                unset($bookingFieldLabels['location']);
                            }
                            // `phone` is requirable but deliberately absent from this list: every row
                            // here is a field that is always on the form, so the checkbox answers one
                            // question. Phone answers two (ask at all, then require), so it gets its
                            // own nested block below instead.
                        @endphp
                        <div class="mb-6" id="booking_form_section" data-always-booking="{{ $role->isTalent() ? '1' : '0' }}">
                            <input type="hidden" name="booking_form_submitted" value="1">
                            <x-input-label :value="__('messages.booking_form_required_fields')" />
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 mb-3">{{ __('messages.booking_form_required_fields_help') }}</p>
                            <div class="space-y-2 mb-6">
                                @foreach ($bookingFieldLabels as $bookingFieldKey => $bookingFieldLabel)
                                <label class="flex items-center cursor-pointer">
                                    <input type="hidden" name="booking_required_fields[{{ $bookingFieldKey }}]" value="0">
                                    <input type="checkbox" id="booking_required_{{ $bookingFieldKey }}" name="booking_required_fields[{{ $bookingFieldKey }}]" value="1"
                                        {{ old('booking_required_fields.'.$bookingFieldKey, $bookingFormOptions['required_fields'][$bookingFieldKey]) ? 'checked' : '' }}
                                        class="rounded border-gray-300 dark:border-gray-700 text-[var(--brand-blue)] shadow-sm focus:ring-[var(--brand-blue)] dark:bg-gray-900" />
                                    <span class="ms-2 text-sm text-gray-700 dark:text-gray-300">{{ $bookingFieldLabel }}</span>
                                </label>
                                @endforeach
                            </div>
                            <x-toggle name="booking_allow_online"
                                label="{{ __('messages.booking_allow_online') }}"
                                checked="{{ old('booking_allow_online', $bookingFormOptions['allow_online']) }}"
                                help="{{ __('messages.booking_allow_online_help') }}" />

                            {{-- The phone field, in the same shape as the appointment editor's
                                 (role/partials/appointment-editor.blade.php) and the ticket-buyer
                                 phone on the event form: ask first, then require. --}}
                            <div class="mt-6">
                                <x-toggle name="booking_ask_phone"
                                    label="{{ __('messages.ask_for_phone_number') }}"
                                    checked="{{ old('booking_ask_phone', $bookingFormOptions['ask_phone']) }}"
                                    help="{{ __('messages.booking_ask_phone_help') }}" />
                                {{-- Nested: "required" only means anything while the field is asked
                                     for at all, and BookingForm::bookingFormRequires() normalises the
                                     stored value the same way. Hiding the row does not lose it: a
                                     hidden checked box still posts, and applyBookingFormConfig()
                                     only falls back to the stored value on an ABSENT key. --}}
                                <div id="booking-require-phone-row" class="ms-14 mt-2 {{ old('booking_ask_phone', $bookingFormOptions['ask_phone']) ? '' : 'hidden' }}">
                                    <x-toggle name="booking_required_fields[phone]" id="booking_required_phone"
                                        label="{{ __('messages.field_required') }}"
                                        checked="{{ old('booking_required_fields.phone', $bookingFormOptions['required_fields']['phone']) }}" />
                                </div>
                            </div>
                        </div>
                        @if (! $role->isTalent())
                        <div class="mb-6" id="require_approval_section">
                            <x-toggle name="require_approval"
                                label="{{ __('messages.require_approval') }}"
                                checked="{{ old('require_approval', $role->exists ? $role->require_approval : true) }}"
                                help="{{ __('messages.require_approval_help') }}" />
                            <x-input-error class="mt-2" :messages="$errors->get('require_approval')" />
                        </div>
                        <div class="mb-6" id="approved_subdomains_section">
                            {{-- Same sentinel as event_categories_submitted, and for the same
                                 reason: the list below is hidden entirely on a talent schedule, so
                                 without this the controller could not tell "the operator emptied
                                 the list" from "this form never showed it" and every talent save
                                 silently nulled the column. That matters now because claiming a
                                 page pre-approves the schedules already listing the act, and a
                                 talent's first settings save would have thrown that away. --}}
                            <input type="hidden" name="approved_subdomains_submitted" value="1">
                            <x-input-label :value="__('messages.approved_schedules')" />
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 mb-3">{{ __('messages.approved_schedules_help') }}</p>
                            <div id="approved-subdomains-items">
                                @foreach(old('approved_subdomains', $role->approved_subdomains ?? []) as $i => $subdomain)
                                    <div class="mb-2 relative">
                                        <div class="flex items-center">
                                            <input type="text" data-subdomain-search value="{{ isset($approvedSubdomainNames[$subdomain]) ? $approvedSubdomainNames[$subdomain] . ' (' . $subdomain . ')' : $subdomain }}" placeholder="{{ __('messages.search_schedules_autocomplete') }}" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm bg-gray-50 dark:bg-gray-800" readonly autocomplete="off" />
                                            <button type="button" data-action="remove-parent-item"
                                                class="ml-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 text-lg leading-none">&times;</button>
                                        </div>
                                        <input type="hidden" name="approved_subdomains[]" value="{{ $subdomain }}" />
                                        <div data-subdomain-dropdown class="hidden absolute left-0 right-0 mt-1 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl shadow-lg max-h-60 overflow-y-auto z-50"></div>
                                    </div>
                                @endforeach
                            </div>
                            <button type="button" data-action="add-approved-subdomain" class="text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)]">
                                + {{ __('messages.add_schedule') }}
                            </button>
                        </div>
                        @endif
                        <div class="mb-6" id="request_terms_section">
                            <x-input-label for="request_terms" :value="__('messages.request_terms')" optional />
                            <textarea id="request_terms" name="request_terms"
                                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                                rows="4"
                                dir="auto"
                                placeholder="{{ __('messages.enter_request_terms') }}">{{ old('request_terms', $role->request_terms) }}</textarea>
                            <x-input-error class="mt-2" :messages="$errors->get('request_terms')" />
                        </div>

                        {{-- The questions themselves live in Customize > Custom Fields, which is not
                             where someone looking for "extra questions on my request form" looks. --}}
                        <div class="mb-6">
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                {{ __('messages.request_custom_fields_pointer') }}
                                <button type="button" data-action="goto-custom-fields" class="text-[var(--brand-blue)] hover:underline">
                                    {{ __('messages.custom_fields') }}
                                </button>
                            </p>
                        </div>

                        </div>
                        @endif
                        <!-- End Tab Content: Requests -->

                        <!-- Tab Content: Mailing list -->
                        {{-- The two ways a visitor leaves an address with this schedule, and a line saying whether
                             the people who did are emailed about new events (Settings, Notifications), because
                             switching the panel off only takes it off the pages and does not stop those emails. --}}
                        <x-form-row group="engagement" tab="mailing-list" :title="__('messages.engagement_row_mailing_list')" class="engagement-tab" />
                        <div id="engagement-tab-mailing-list" class="event-subrow-body engagement-tab-content" hidden>
                            {{-- The two guest-page email sign-up surfaces. Free on every plan: turning a
                                 capture surface off is a choice about the page, not a paid feature.
                                 The panel defaults on and the "Notify me" card defaults off;
                                 RoleController::create() sets the panel's default so this create page
                                 paints it. The card follows the switch of the schedule that CREATED
                                 an event, wherever the event is listed. --}}
                            <div class="mb-6">
                                <x-toggle name="show_subscribe_panel"
                                    label="{{ __('messages.show_subscribe_panel') }}"
                                    checked="{{ old('show_subscribe_panel', $role->show_subscribe_panel) }}"
                                    help="{{ __('messages.show_subscribe_panel_help') }}" />
                                <x-input-error class="mt-2" :messages="$errors->get('show_subscribe_panel')" />
                            </div>

                            <div class="mb-6">
                                <x-toggle name="show_event_interest"
                                    label="{{ __('messages.show_event_interest') }}"
                                    checked="{{ old('show_event_interest', $role->show_event_interest) }}"
                                    help="{{ __('messages.show_event_interest_help') }}" />
                                <x-input-error class="mt-2" :messages="$errors->get('show_event_interest')" />
                            </div>
                        <p class="event-hint" id="mailing-list-note" data-on="{{ __('messages.mailing_list_note_on') }}" data-off="{{ __('messages.mailing_list_note_off') }}">
                            <span data-note-text>{{ old('announce_new_events', $role->announce_new_events) ? __('messages.mailing_list_note_on') : __('messages.mailing_list_note_off') }}</span>
                            <x-link href="#settings-tab-notifications" data-form-jump="settings-tab-notifications">{{ __('messages.mailing_list_note_link') }}</x-link>
                        </p>
                        </div>
                        <!-- End Tab Content: Mailing list -->

                        <!-- Tab Content: Fan Content -->
                        <x-form-row group="engagement" tab="fan_content" :title="__('messages.fan_content')" class="engagement-tab" />
                        <div id="engagement-tab-fan_content" class="event-subrow-body engagement-tab-content" hidden>
                            <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">{{ __('messages.fan_content_help') }}</p>
                            <div class="mb-4">
                                <x-toggle name="fan_comments_enabled"
                                    label="{{ __('messages.fan_comments_enabled') }}"
                                    checked="{{ old('fan_comments_enabled', $role->fan_comments_enabled) }}" />
                            </div>
                            <div class="mb-4">
                                <x-toggle name="fan_photos_enabled"
                                    label="{{ __('messages.fan_photos_enabled') }}"
                                    checked="{{ old('fan_photos_enabled', $role->fan_photos_enabled) }}" />
                            </div>
                            <div class="mb-4">
                                <x-toggle name="fan_videos_enabled"
                                    label="{{ __('messages.fan_videos_enabled') }}"
                                    checked="{{ old('fan_videos_enabled', $role->fan_videos_enabled) }}" />
                            </div>
                            <div class="mb-4 pt-4 border-t border-gray-200 dark:border-gray-700">
                                <x-toggle name="fan_content_require_account"
                                    label="{{ __('messages.fan_content_require_account') }}"
                                    checked="{{ old('fan_content_require_account', $role->fan_content_require_account) }}"
                                    help="{{ __('messages.fan_content_require_account_help') }}" />
                            </div>
                        </div>
                        <!-- End Tab Content: Fan Content -->

                        <!-- Tab Content: Feedback -->
                        <x-form-row group="engagement" tab="feedback" :title="__('messages.feedback')" :locked="$role->isPro() ? null : 'pro'" class="engagement-tab" />
                        <div id="engagement-tab-feedback" class="event-subrow-body engagement-tab-content" hidden>

                        @php $emailDisabled = config('app.hosted') && ! $role->hasEmailSettings(); @endphp

                        @if (! $role->isPro())
                            <div class="mb-6 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3">
                                <p class="text-sm text-amber-800 dark:text-amber-200 flex items-start gap-2">
                                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                    <span>{{ __('messages.feedback_pro_only') }}</span>
                                </p>
                            </div>
                        @endif

                        @if ($emailDisabled)
                            <div class="mb-6 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3">
                                <p class="text-sm text-amber-800 dark:text-amber-200 flex items-start gap-2">
                                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                    <span>
                                        {{ __('messages.notification_requires_email_settings') }}
                                        <a href="#section-integrations" class="js-email-settings-link text-[var(--brand-blue)] hover:underline font-medium">{{ __('messages.configure_email_settings') }}</a>
                                    </span>
                                </p>
                            </div>
                        @endif

                        @php $feedbackDisabled = $emailDisabled || ! $role->isPro(); @endphp

                        <div class="mb-6">
                            <x-toggle name="feedback_enabled"
                                label="{{ __('messages.feedback_enabled') }}"
                                checked="{{ old('feedback_enabled', $role->feedback_enabled) }}"
                                help="{{ __('messages.feedback_enabled_help') }}"
                                :disabled="$feedbackDisabled" />
                        </div>

                        <div class="mb-6" id="feedback-delay-wrapper" style="{{ $role->feedback_enabled && ! $feedbackDisabled ? '' : 'display: none;' }}">
                            <x-input-label for="feedback_delay_hours" value="{{ __('messages.feedback_delay') }}" />
                            <select id="feedback_delay_hours" name="feedback_delay_hours" class="mt-1 block w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]" {{ $feedbackDisabled ? 'disabled' : '' }}>
                                @foreach ([1, 2, 6, 12, 24, 48] as $hours)
                                <option value="{{ $hours }}" {{ old('feedback_delay_hours', $role->feedback_delay_hours ?? 24) == $hours ? 'selected' : '' }}>
                                    {{ $hours }} {{ __('messages.feedback_hours') }}
                                </option>
                                @endforeach
                            </select>
                            <p id="feedback-delay-hint" class="mt-2 text-sm text-gray-500 dark:text-gray-400"></p>
                        </div>

                        <div class="mb-6" id="feedback-public-wrapper" style="{{ $role->feedback_enabled && ! $feedbackDisabled ? '' : 'display: none;' }}">
                            <x-toggle name="feedback_public"
                                label="{{ __('messages.feedback_public') }}"
                                checked="{{ old('feedback_public', $role->feedback_public) }}"
                                help="{{ __('messages.feedback_public_help') }}"
                                :disabled="$feedbackDisabled" />
                        </div>

                        <div class="mb-6" id="feedback-test-wrapper" style="{{ $role->feedback_enabled && ! $feedbackDisabled ? '' : 'display: none;' }}">
                            <button type="button" id="send-test-feedback-btn" class="inline-flex items-center px-3 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 shadow-sm transition-all duration-200">
                                <svg class="w-4 h-4 me-2 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                                {{ __('messages.feedback_send_test') }}
                            </button>
                            <div id="test-feedback-result" class="mt-2 hidden"></div>
                        </div>

                        </div>
                        <!-- End Tab Content: Feedback -->

                        <!-- Tab Content: Carpool -->
                        <x-form-row group="engagement" tab="carpool" :title="__('messages.carpool')" :locked="$role->isPro() ? null : 'pro'" class="engagement-tab" />
                        <div id="engagement-tab-carpool" class="event-subrow-body engagement-tab-content" hidden>

                        @if (! $role->isPro())
                            <div class="mb-6 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3">
                                <p class="text-sm text-amber-800 dark:text-amber-200 flex items-start gap-2">
                                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                    <span>{{ __('messages.carpool_pro_only') }}</span>
                                </p>
                            </div>
                        @endif

                        <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">{{ __('messages.carpool_help') }}</p>
                        <div class="mb-6">
                            <x-toggle name="carpool_enabled"
                                label="{{ __('messages.carpool_enabled') }}"
                                checked="{{ old('carpool_enabled', $role->carpool_enabled) }}"
                                help="{{ __('messages.carpool_enabled_help') }}"
                                :disabled="! $role->isPro()" />
                        </div>

                        </div>
                        <!-- End Tab Content: Carpool -->
                        </div>
                    </div>
                </div>


                @if ($role->exists)
                <button type="button" class="mobile-section-header" data-section="section-tickets">
                    <span class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 010 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 010-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375z" />
                        </svg>
                        <span class="section-nav-text">
                            <span>{{ __('messages.tickets') }}</span>
                            <span class="section-nav-summary" data-summary="section-tickets"><bdi dir="{{ $summaryDir }}"></bdi></span>
                        </span>
                        <span class="section-nav-dot" data-dirty-dot="section-tickets" hidden></span>
                    </span>
                    <svg class="w-5 h-5 text-gray-400 transition-transform duration-200 accordion-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>
                <div id="section-tickets" class="section-content lg:mt-0">
                    <div class="form-kit-col">
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-2 flex items-center gap-2">
                            <span class="section-heading-name inline-flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 010 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 010-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375z" />
                                </svg>
                                {{ __('messages.tickets') }}
                            </span>
                        </h2>
                        <p class="form-kit-lead mb-6">{{ __('messages.tickets_tab_lead') }}</p>

                        <div class="event-subrows">
                        @if ($role->exists)
                        {{-- Ticket presets (issue #130): the ticket setups an event's Tickets tab starts from,
                             one the default for new events, and the owner's switch that has the rest of
                             the team pick one instead of typing prices. The list is a Vue island mounted
                             ON #ticket-preset-items (resources/js/components/TicketPresetsEditor.vue), so
                             its rows are direct children of the element the list watcher below observes;
                             every value reaches it through the JSON blob, never as markup. A schedule not
                             yet saved has no events to start, so the row waits for one. --}}
                        @php
                            $presetEditor = \App\Services\TicketPresets::scheduleEditorState($role, auth()->user());
                            $presetEditorJson = json_encode($presetEditor, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                            $presetTeamOn = \App\Services\TicketPresets::teamUsesPresets($role);
                            $presetSummary = collect($presetEditor['presets'])->map(fn ($p) => ($p['name'] !== '' ? $p['name'] : ($p['label'] ?? '')).(! empty($p['is_default']) ? ' ('.__('messages.ticket_preset_default').')' : ''))->implode(', ');
                            if ($presetSummary !== '' && $presetTeamOn) {
                                $presetSummary .= ' · '.__('messages.ticket_presets_team_summary');
                            }
                            // The tab's line: the names alone (the row marks the default and the team switch).
                            $presetPlainNames = collect($presetEditor['presets'])->map(fn ($p) => $p['name'] !== '' ? $p['name'] : ($p['label'] ?? ''))->filter()->implode(', ');
                        @endphp
                        <x-form-row group="tickets" tab="presets" :title="__('messages.ticket_presets')" :summary="$presetSummary !== '' ? $presetSummary : __('messages.none')" :muted="$presetSummary === ''" class="tickets-tab" />
                        <div id="tickets-tab-presets" class="event-subrow-body tickets-tab-content" hidden>
                            <p class="mb-4 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.ticket_presets_help') }}</p>
                            {{-- ticket_presets_submitted is drawn by the island itself (see TicketPresetsEditor.vue). --}}
                            <p id="ticket-presets-empty" class="py-3 text-sm text-gray-500 dark:text-gray-400" @if ($presetEditor['presets']) hidden @endif>{{ __('messages.ticket_presets_empty') }}</p>
                            <div id="ticket-preset-items" class="event-list" data-island data-summary="{{ $presetSummary }}" data-names="{{ $presetPlainNames }}" data-team-on="{{ $presetTeamOn ? 1 : 0 }}"></div>
                            <script type="application/json" id="ticket-preset-items-json" {!! nonce_attr() !!}>{!! $presetEditorJson !!}</script>
                            <x-input-error class="mt-2" :messages="$errors->get('ticket_presets.*')" />
                            @if ($presetEditor['canEdit'])
                            <button type="button" data-action="add-ticket-preset" class="event-link mt-3" disabled>+ {{ __('messages.ticket_preset_add') }}</button>
                            @endif

                            @if ($presetEditor['switchOffered'])
                            <div class="preset-switch">
                                <x-toggle name="ticket_presets_team" id="ticket_presets_team"
                                    :checked="(bool) old('ticket_presets_team', $presetTeamOn)"
                                    label="{{ __('messages.ticket_presets_team') }}"
                                    help="{{ __('messages.ticket_presets_team_help') }}" />
                                <p id="ticket-presets-team-blocker" class="text-xs text-gray-500 dark:text-gray-400 mt-1 ms-14" hidden></p>
                                <x-input-error class="mt-2 ms-14" :messages="$errors->get('ticket_presets_team')" />
                            </div>
                            @elseif ($presetTeamOn)
                            <div class="mt-4 mb-4 preset-note">
                                <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" /></svg>
                                <span v-pre>{{ __('messages.ticket_presets_locked_note', ['owner' => \App\Services\TicketPresets::ownerName($role)]) }}</span>
                            </div>
                            @endif
                        </div>
                        <!-- End Tab Content: Ticket presets -->
                        @endif

                        <!-- Tab Content: Gift cards -->
                        <x-form-row group="tickets" tab="gift-cards" :title="__('messages.tickets_row_gift_cards')" class="tickets-tab" :locked="$role->isPro() ? null : 'pro'" />
                        <div id="tickets-tab-gift-cards" class="event-subrow-body tickets-tab-content" hidden>
                        @if ($role->isPro())
                        <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">{{ __('messages.gift_cards_settings_help') }}</p>

                        @php $giftCardOwner = $role->user; @endphp

                        @if (config('app.hosted') && ! $role->hasEmailSettings())
                        <div class="mb-6 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3">
                            <div class="flex items-start gap-2">
                                <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                </svg>
                                <div class="text-sm text-amber-800 dark:text-amber-400">
                                    {{ __('messages.gift_cards_email_required') }}
                                    <a href="#integration-tab-email" class="js-email-settings-link underline font-medium">{{ __('messages.email_settings') }}</a>
                                </div>
                            </div>
                        </div>
                        @endif

                        <div class="mb-6">
                            <x-toggle name="gift_cards_enabled"
                                label="{{ __('messages.enable_gift_cards') }}"
                                checked="{{ old('gift_cards_enabled', $role->gift_cards_enabled) }}"
                                help="{{ __('messages.enable_gift_cards_help') }}" />
                            <x-input-error class="mt-2" :messages="$errors->get('gift_cards_enabled')" />
                        </div>

                        {{-- Everything a gift card needs, shown once the switch is on: four live-looking
                             settings used to sit under "Disabled". Hidden, not removed, so they are
                             still posted and nothing stored is lost by switching off and on. --}}
                        <div id="gift-card-details" @if (! old('gift_cards_enabled', $role->gift_cards_enabled)) hidden @endif>
                        <div class="mb-6">
                            <x-input-label :value="__('messages.gift_card_amounts')" />
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 mb-3">{{ __('messages.gift_card_amounts_help') }}</p>
                            {{-- Says the list was on the page, so taking off the last amount is saved. --}}
                            <input type="hidden" name="gift_card_amounts_submitted" value="1">
                            <div id="gift-card-amounts-items" class="space-y-2">
                                @foreach (old('gift_card_amounts', $role->gift_card_amounts ?? []) as $amount)
                                <div class="flex items-center gap-2" data-gift-card-amount-row>
                                    <input type="number" name="gift_card_amounts[]" value="{{ $amount }}" min="0.01" step="0.01"
                                        class="block w-40 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                    <button type="button" data-remove-gift-card-amount
                                        class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 text-lg leading-none">&times;</button>
                                </div>
                                @endforeach
                            </div>
                            <button type="button" id="add-gift-card-amount" class="mt-2 text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)]">
                                + {{ __('messages.add_amount') }}
                            </button>
                            <x-input-error class="mt-2" :messages="$errors->get('gift_card_amounts')" />
                            <x-input-error class="mt-2" :messages="$errors->get('gift_card_amounts.*')" />
                        </div>

                        <div class="mb-6">
                            <x-input-label for="gift_card_currency_code" :value="__('messages.currency')" />
                            @php
                                $giftCardCurrencies = json_decode(file_get_contents(base_path('storage/currencies.json')));
                                $giftCardCurrencyDefault = old('gift_card_currency_code', $role->gift_card_currency_code
                                    ?: ($role->ownEvents()->whereNotNull('ticket_currency_code')->orderByDesc('events.id')->value('ticket_currency_code') ?: platform_currency()));
                            @endphp
                            <select id="gift_card_currency_code" name="gift_card_currency_code"
                                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                @foreach ($giftCardCurrencies as $currency)
                                @if ($loop->index == 2)
                                <option disabled>──────────</option>
                                @endif
                                <option value="{{ $currency->value }}" {{ $giftCardCurrencyDefault == $currency->value ? 'selected' : '' }}>
                                    {{ $currency->value }} - {{ $currency->label }}
                                </option>
                                @endforeach
                            </select>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ __('messages.gift_card_currency_help') }}</p>
                            <x-input-error class="mt-2" :messages="$errors->get('gift_card_currency_code')" />
                        </div>

                        <div class="mb-6">
                            <x-input-label for="gift_card_valid_days" :value="__('messages.gift_card_valid_days')" />
                            <input type="number" id="gift_card_valid_days" name="gift_card_valid_days" min="1" max="3650"
                                value="{{ old('gift_card_valid_days', $role->gift_card_valid_days) }}" placeholder="365"
                                class="mt-1 block w-40 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ __('messages.gift_card_valid_days_help') }}</p>
                            <x-input-error class="mt-2" :messages="$errors->get('gift_card_valid_days')" />
                        </div>

                        <div class="mb-6">
                            <x-input-label :value="__('messages.payment_method')" />
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 mb-3">{{ __('messages.gift_card_payment_method_help') }}</p>
                            @php $giftCardMethod = old('gift_card_payment_method', $role->gift_card_payment_method ?: 'cash'); @endphp
                            <div class="space-y-2">
                                <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-200 dark:border-gray-700 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors duration-200">
                                    <input type="radio" name="gift_card_payment_method" value="cash" {{ $giftCardMethod === 'cash' ? 'checked' : '' }}
                                        class="mt-0.5 h-4 w-4 border-gray-300" style="accent-color: var(--brand-blue)">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ __('messages.cash') }}</div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.gift_card_cash_help') }}</div>
                                    </div>
                                </label>
                                @if ($giftCardOwner && $giftCardOwner->canAcceptStripePayments())
                                <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-200 dark:border-gray-700 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors duration-200">
                                    <input type="radio" name="gift_card_payment_method" value="stripe" {{ $giftCardMethod === 'stripe' ? 'checked' : '' }}
                                        class="mt-0.5 h-4 w-4 border-gray-300" style="accent-color: var(--brand-blue)">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900 dark:text-gray-100">Stripe{{ $giftCardOwner->stripe_completed_at && $giftCardOwner->stripe_company_name ? ' - '.$giftCardOwner->stripe_company_name : '' }}</div>
                                    </div>
                                </label>
                                @endif
                                @if ($giftCardOwner && $giftCardOwner->invoiceninja_api_key)
                                <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-200 dark:border-gray-700 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors duration-200">
                                    <input type="radio" name="gift_card_payment_method" value="invoiceninja" {{ $giftCardMethod === 'invoiceninja' ? 'checked' : '' }}
                                        class="mt-0.5 h-4 w-4 border-gray-300" style="accent-color: var(--brand-blue)">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900 dark:text-gray-100">Invoice Ninja{{ $giftCardOwner->invoiceninja_company_name ? ' - '.$giftCardOwner->invoiceninja_company_name : '' }}</div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.gift_card_invoiceninja_help') }}</div>
                                    </div>
                                </label>
                                @endif
                                @if ($giftCardOwner && $giftCardOwner->payment_url)
                                <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-200 dark:border-gray-700 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors duration-200">
                                    <input type="radio" name="gift_card_payment_method" value="payment_url" {{ $giftCardMethod === 'payment_url' ? 'checked' : '' }}
                                        class="mt-0.5 h-4 w-4 border-gray-300" style="accent-color: var(--brand-blue)">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ __('messages.payment_url') }} - {{ $giftCardOwner->paymentUrlHost() }}</div>
                                    </div>
                                </label>
                                @endif
                            </div>
                            <div class="text-xs pt-1">
                                <x-link href="{{ route('profile.edit') }}#section-payment-methods" target="_blank">
                                    {{ __('messages.manage_payment_methods') }}
                                </x-link>
                            </div>
                            <x-input-error class="mt-2" :messages="$errors->get('gift_card_payment_method')" />
                        </div>

                        @if ((new \App\Services\Schedules\ScheduleSelling($role))->canSellGiftCards())
                        <div class="mb-6">
                            <x-input-label :value="__('messages.gift_card_share_link')" />
                            <div class="mt-1 flex items-center gap-2">
                                <input type="text" readonly id="gift-card-purchase-url"
                                    value="{{ route('gift_card.purchase', ['subdomain' => $role->subdomain]) }}"
                                    class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-lg shadow-sm text-sm bg-gray-50 dark:bg-gray-800">
                                <button type="button" id="copy-gift-card-url"
                                    class="shrink-0 rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-all duration-200">
                                    {{ __('messages.copy') }}
                                </button>
                            </div>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ __('messages.gift_card_share_link_help') }}</p>
                        </div>
                        @endif
                        </div>

                        @else
                        <x-upgrade-prompt tier="pro" :learnMoreUrl="marketing_url('/docs/gift-cards')" :subdomain="$role->subdomain">
                            <x-slot:icon>
                                <svg class="h-7 w-7 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 11.25v8.25a1.5 1.5 0 0 1-1.5 1.5H5.25a1.5 1.5 0 0 1-1.5-1.5v-8.25M12 4.875A2.625 2.625 0 1 0 9.375 7.5H12m0-2.625V7.5m0-2.625A2.625 2.625 0 1 1 14.625 7.5H12m0 0V21m-8.625-9.75h18c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125h-18c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                                </svg>
                            </x-slot:icon>
                            {{ __('messages.upgrade_gift_cards') }}
                        </x-upgrade-prompt>
                        @endif
                        </div>
                        <!-- End Tab Content: Gift cards -->

                        {{-- Ticket reminders (ticket_reminder_settings, app:send-ticket-reminders): every plan, a day
                             before, and on or off as Role::optionalMailOnByDefault() says while the owner has
                             chosen nothing. Inside the saved-schedule branch, because the preview draws its next
                             event. ticket_reminders_shown tells the save what the switch showed, so a save that
                             leaves it alone keeps following the default. --}}
                        @php
                            $reminderSetting = $role->ticketReminderSetting;
                            $reminderShown = (bool) old('ticket_reminders_shown', $role->ticketRemindersOn());
                            $reminderOn = (bool) old('ticket_reminders_enabled', $reminderShown);
                            $reminderDefaultOff = is_null($reminderSetting->enabled) && ! $role->optionalMailOnByDefault();
                            $reminderHours = (int) old('ticket_reminders_hours', $reminderSetting->hours_before);
                            $reminderOptions = [
                                3 => __('messages.ticket_reminders_3_hours'),
                                24 => __('messages.ticket_reminders_1_day'),
                                48 => __('messages.ticket_reminders_2_days'),
                                72 => __('messages.ticket_reminders_3_days'),
                            ];
                        @endphp
                        <x-form-row group="tickets" tab="reminders" :title="__('messages.ticket_reminders')" :summary="$reminderOn ? ($reminderOptions[$reminderHours] ?? __('messages.ticket_reminders')) : __('messages.summary_off')" :muted="! $reminderOn" class="tickets-tab" />
                        <div id="tickets-tab-reminders" class="event-subrow-body tickets-tab-content" hidden>
                            <input type="hidden" name="ticket_reminders_shown" value="{{ $reminderShown ? 1 : 0 }}">
                            <x-toggle name="ticket_reminders_enabled" id="ticket_reminders_enabled"
                                :checked="$reminderOn"
                                label="{{ __('messages.ticket_reminders_toggle') }}"
                                help="{{ __('messages.ticket_reminders_help') }}" />
                            @if ($reminderDefaultOff)
                            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.ticket_reminders_default_off') }}</p>
                            @endif
                            <x-input-error class="mt-2" :messages="$errors->get('ticket_reminders_enabled')" />

                            <div class="mt-5 max-w-xs">
                                <x-input-label for="ticket_reminders_hours" :value="__('messages.ticket_reminders_send')" />
                                <select id="ticket_reminders_hours" name="ticket_reminders_hours" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                    @foreach ($reminderOptions as $hours => $label)
                                    <option value="{{ $hours }}" @selected($reminderHours === $hours)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <x-input-error class="mt-2" :messages="$errors->get('ticket_reminders_hours')" />
                            </div>
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('messages.ticket_reminders_night') }}</p>

                            <p class="mt-4 text-sm">
                                <x-link href="{{ route('role.ticket_reminder_preview', ['subdomain' => $role->subdomain]) }}" target="_blank">{{ __('messages.ticket_reminders_preview') }}</x-link>
                            </p>
                        </div>
                        <!-- End Tab Content: Reminders -->
                        </div>
                    </div>
                </div>
                <script {!! nonce_attr() !!}>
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
                                    copyButton.textContent = @json(__('messages.copied'));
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
                </script>
                @endif

                <button type="button" class="mobile-section-header" data-section="section-settings">
                    <span class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span class="section-nav-text">
                            <span>{{ __('messages.schedule_settings') }}</span>
                            <span class="section-nav-summary" data-summary="section-settings"><bdi dir="{{ $summaryDir }}"></bdi></span>
                        </span>
                        <span class="section-nav-dot" data-dirty-dot="section-settings" hidden></span>
                    </span>
                    <svg class="w-5 h-5 text-gray-400 transition-transform duration-200 accordion-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>
                <div id="section-settings" class="section-content lg:mt-0">
                    <div class="form-kit-col">

                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-6 flex items-center gap-2">
                            <span class="section-heading-name inline-flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                {{ __('messages.schedule_settings') }}
                            </span>
                        </h2>

                        @if (is_demo_mode())
                        <div class="mb-4 p-3 bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-700 rounded text-yellow-800 dark:text-yellow-200 text-sm">
                            {{ __('messages.demo_mode_settings_disabled') }}
                        </div>
                        @endif


                        <!-- Tab Content: General -->
                        <div id="settings-tab-general" class="settings-tab-content">

                        @if ($role->exists)
                        <div class="mb-6" id="url-display">
                            <x-input-label :value="__('messages.schedule_url')" />
                            <p class="text-sm text-gray-500 flex items-center gap-2 mt-1">
                                <x-link href="{{ $scheduleUrl }}" target="_blank" class="min-w-0 break-all" dir="ltr">
                                    {{ \App\Services\Links\WebAddresses::clean($scheduleUrl) }}
                                </x-link>
                                <button type="button" data-action="copy-role-url" data-setup-share="link" class="event-icon-btn flex-shrink-0" title="{{ __('messages.copy_url') }}">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19,21H8V7H19M19,5H8A2,2 0 0,0 6,7V21A2,2 0 0,0 8,23H19A2,2 0 0,0 21,21V7A2,2 0 0,0 19,5M16,1H4A2,2 0 0,0 2,3V17H4V3H16V1Z" />
                                    </svg>
                                </button>
                                @if ($role->custom_domain && $role->custom_domain_mode === 'direct' && $role->custom_domain_status && $role->custom_domain_status !== 'active')
                                    @if ($role->custom_domain_status === 'pending')
                                        <span class="flex-shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400">
                                            <svg class="w-3 h-3 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                                            {{ __('messages.domain_pending') }}
                                        </span>
                                    @elseif ($role->custom_domain_status === 'failed')
                                        <span class="flex-shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400">
                                            <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
                                            {{ __('messages.domain_failed') }}
                                        </span>
                                    @endif
                                @endif
                                {{-- Not in demo mode: the editor below is not rendered there, and the button
                                     used to throw on a missing element. --}}
                                @if (! is_demo_mode())
                                <button type="button" data-action="toggle-subdomain-edit" class="event-link flex-shrink-0">{{ __('messages.edit') }}</button>
                                @endif
                            </p>
                            {{-- The address above is what Copy, View and the QR code hand out; when the
                                 owner made the subdomain the main address, the domain still works. --}}
                            @if ((new \App\Services\Schedules\ScheduleUrls($role))->servesOnCustomDomain() && ! (new \App\Services\Schedules\ScheduleUrls($role))->mainAddressIsCustomDomain())
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('messages.custom_domain_also_at') }} <bdi dir="ltr">{{ \App\Services\Links\WebAddresses::clean($role->custom_domain) }}</bdi></p>
                            @endif
                        </div>
                        @if (!is_demo_mode())
                        {{-- Plain script, not Alpine or Vue: the schedule form is server-rendered and wired by
                             element id (see partials/form-kit-script), and a Vue mount here would compile
                             the block as a template. syncDomainEditor() shows each part for the mode, the
                             domain typed and the main address chosen ([data-domain-part]). --}}
                        @php
                            $domainMode = old('custom_domain_mode', $role->custom_domain_mode) ?: 'subdomain';
                        @endphp
                        <div class="hidden" id="subdomain-edit">
                            <input type="hidden" name="custom_domain_mode" id="custom_domain_mode" value="{{ $domainMode === 'subdomain' ? '' : $domainMode }}">

                            {{-- Mode radios (hosted only) --}}
                            @if (config('app.hosted'))
                            <div class="mb-6">
                                <x-input-label :value="__('messages.custom_domain_mode')" />
                                <div class="mt-2 space-y-2">
                                    {{-- Subdomain (always enabled) --}}
                                    <label class="flex items-start gap-3 cursor-pointer">
                                        <input type="radio" name="custom_domain_mode_choice" value="subdomain" data-domain-mode {{ $domainMode === 'subdomain' ? 'checked' : '' }}
                                            class="mt-1 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                                        <div>
                                            <span class="text-sm font-medium text-gray-900 dark:text-white">{{ __('messages.custom_domain_mode_subdomain') }}</span>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.custom_domain_mode_subdomain_desc') }}</p>
                                        </div>
                                    </label>
                                    {{-- Redirect (Enterprise-gated) --}}
                                    <label class="flex items-start gap-3{{ $role->isEnterprise() ? ' cursor-pointer' : '' }}">
                                        <input type="radio" name="custom_domain_mode_choice" value="redirect" data-domain-mode {{ $domainMode === 'redirect' ? 'checked' : '' }}
                                            class="mt-1 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]"
                                            {{ !$role->isEnterprise() ? 'disabled' : '' }}>
                                        <div>
                                            <span class="text-sm font-medium text-gray-900 dark:text-white{{ !$role->isEnterprise() ? ' opacity-50' : '' }}">{{ __('messages.custom_domain_mode_redirect') }}</span>
                                            <p class="text-xs text-gray-500 dark:text-gray-400{{ !$role->isEnterprise() ? ' opacity-50' : '' }}">{{ __('messages.custom_domain_mode_redirect_desc') }}</p>
                                            @if (!$role->isEnterprise())
                                            <div class="text-xs pt-1">
                                                <button type="button" data-action="open-modal" data-modal="upgrade-custom-domain"
                                                    class="text-[var(--brand-blue)] hover:underline font-medium">
                                                    {{ __('messages.upgrade_enterprise_custom_domain') }}
                                                </button>
                                            </div>
                                            @endif
                                        </div>
                                    </label>
                                    {{-- Direct (Enterprise-gated, DO config required) --}}
                                    @if (config('services.digitalocean.app_hostname'))
                                    <label class="flex items-start gap-3{{ $role->isEnterprise() ? ' cursor-pointer' : '' }}">
                                        <input type="radio" name="custom_domain_mode_choice" value="direct" data-domain-mode {{ $domainMode === 'direct' ? 'checked' : '' }}
                                            class="mt-1 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]"
                                            {{ !$role->isEnterprise() ? 'disabled' : '' }}>
                                        <div>
                                            <span class="text-sm font-medium text-gray-900 dark:text-white{{ !$role->isEnterprise() ? ' opacity-50' : '' }}">{{ __('messages.custom_domain_mode_direct') }}</span>
                                            <p class="text-xs text-gray-500 dark:text-gray-400{{ !$role->isEnterprise() ? ' opacity-50' : '' }}">{{ __('messages.custom_domain_mode_direct_desc') }}</p>
                                            @if (!$role->isEnterprise())
                                            <div class="text-xs pt-1">
                                                <button type="button" data-action="open-modal" data-modal="upgrade-custom-domain"
                                                    class="text-[var(--brand-blue)] hover:underline font-medium">
                                                    {{ __('messages.upgrade_enterprise_custom_domain') }}
                                                </button>
                                            </div>
                                            @endif
                                        </div>
                                    </label>
                                    @endif
                                </div>
                            </div>
                            @endif

                            {{-- Custom domain (shown for redirect/direct modes) --}}
                            <div class="mb-6" data-domain-part="custom" hidden>
                                <x-input-label for="custom_domain" :value="__('messages.custom_domain')" />
                                @if ($role->isEnterprise())
                                <x-text-input id="custom_domain" name="custom_domain" type="url" class="mt-1 block w-full"
                                    placeholder="https://events.example.com"
                                    :value="old('custom_domain', $role->custom_domain)" />
                                <x-input-error class="mt-2" :messages="$errors->get('custom_domain')" />

                                {{-- CNAME instructions and status --}}
                                <div class="mt-3" data-domain-part="typed" hidden>
                                    <div data-domain-part="direct" hidden class="mt-3">
                                        @if (config('services.digitalocean.app_hostname'))
                                        <div class="rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 p-4">

                                            <p class="text-sm font-medium text-gray-900 dark:text-white mb-2">{{ __('messages.custom_domain_cname_instructions', ['hostname' => config('services.digitalocean.app_hostname')]) }}</p>
                                            <ol class="text-xs text-gray-600 dark:text-gray-400 space-y-1 list-decimal list-inside mb-3">
                                                <li>{{ __('messages.cname_step_1') }}</li>
                                                <li>{{ __('messages.cname_step_2') }}</li>
                                                <li>{{ __('messages.cname_step_3') }}</li>
                                                <li>{{ __('messages.cname_step_4') }}</li>
                                            </ol>
                                            <div class="flex items-center gap-2">
                                                <code class="text-xs bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-600 rounded px-2 py-1 font-mono select-all text-gray-900 dark:text-gray-100">{{ config('services.digitalocean.app_hostname') }}</code>
                                                <button type="button" data-action="copy-hostname" class="text-gray-500 hover:text-gray-700 dark:hover:text-gray-300" title="{{ __('messages.copy') }}">
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19,21H8V7H19M19,5H8A2,2 0 0,0 6,7V21A2,2 0 0,0 8,23H19A2,2 0 0,0 21,21V7A2,2 0 0,0 19,5M16,1H4A2,2 0 0,0 2,3V17H4V3H16V1Z" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </div>
                                        @endif

                                        {{-- Status badge --}}
                                        @if ($role->custom_domain_mode === 'direct' && $role->custom_domain_status)
                                        <div class="mt-3">
                                            @if ($role->custom_domain_status === 'active')
                                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400">
                                                    <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                                                    {{ __('messages.domain_active') }}
                                                </span>
                                            @elseif ($role->custom_domain_status === 'pending')
                                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400">
                                                    <svg class="w-3 h-3 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                                                    {{ __('messages.domain_pending') }}
                                                </span>
                                            @elseif ($role->custom_domain_status === 'failed')
                                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400">
                                                    <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
                                                    {{ __('messages.domain_failed') }}
                                                </span>
                                            @endif
                                        </div>
                                        @endif

                                        {{-- Which address is the main one: what search engines, mail and every
                                             link the app hands out name (ScheduleUrls::mainAddressIsCustomDomain()).
                                             Both keep serving the pages. --}}
                                        @php
                                            $mainAddress = old('custom_domain_main_address', \App\Models\CustomDomainSetting::mainAddressOf($role));
                                        @endphp
                                        <fieldset class="mt-5">
                                            <input type="hidden" name="custom_domain_main_address_submitted" value="1">
                                            <legend class="block font-medium text-sm text-gray-700 dark:text-gray-300">{{ __('messages.custom_domain_main_address') }}</legend>
                                            <div class="mt-2 space-y-2">
                                                <label class="flex items-start gap-3 cursor-pointer min-w-0">
                                                    <input type="radio" name="custom_domain_main_address" value="custom" data-main-address {{ $mainAddress !== 'subdomain' ? 'checked' : '' }}
                                                        class="mt-1 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                                                    <div class="min-w-0">
                                                        <bdi dir="ltr" class="block text-sm font-medium text-gray-900 dark:text-white break-all" data-domain-typed>{{ \App\Services\Links\WebAddresses::clean(old('custom_domain', $role->custom_domain)) }}</bdi>
                                                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.custom_domain_main_address_custom_desc') }}</p>
                                                    </div>
                                                </label>
                                                <label class="flex items-start gap-3 cursor-pointer min-w-0">
                                                    <input type="radio" name="custom_domain_main_address" value="subdomain" data-main-address {{ $mainAddress === 'subdomain' ? 'checked' : '' }}
                                                        class="mt-1 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                                                    <div class="min-w-0">
                                                        <bdi dir="ltr" class="block text-sm font-medium text-gray-900 dark:text-white break-all">{{ \App\Services\Links\WebAddresses::clean(route('role.view_guest', ['subdomain' => $role->subdomain])) }}</bdi>
                                                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.custom_domain_main_address_subdomain_desc') }}</p>
                                                    </div>
                                                </label>
                                            </div>
                                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('messages.custom_domain_main_address_help') }}</p>
                                            <x-input-error class="mt-2" :messages="$errors->get('custom_domain_main_address')" />
                                        </fieldset>
                                    </div>
                                </div>
                                @endif
                            </div>

                            {{-- Subdomain/Path field --}}
                            <div class="mb-6" data-domain-part="subdomain-field">
                                <x-input-label for="new_subdomain" :value="config('app.hosted') ? __('messages.subdomain') : __('messages.path')" />
                                <x-text-input id="new_subdomain" name="new_subdomain" type="text" class="mt-1 block w-full"
                                    :value="old('new_subdomain', $role->subdomain)" required minlength="4" maxlength="50"
                                    pattern="[a-z0-9\-]+" data-action="subdomain-sanitize" />
                                <x-input-error class="mt-2" :messages="$errors->get('new_subdomain')" />
                            </div>

                            <div data-domain-part="custom" hidden class="mb-3">
                                <p class="text-sm text-gray-500 dark:text-gray-400">
                                    <x-link href="{{ marketing_url('/docs/creating-schedules#custom-domain') }}" target="_blank" class="text-sm">
                                        {{ __('messages.custom_domain_setup_guide') }}
                                    </x-link>
                                </p>
                            </div>

                            <x-secondary-button type="button" data-action="toggle-subdomain-edit" class="mt-3 mb-6">
                                {{ __('messages.cancel') }}
                            </x-secondary-button>
                        </div>
                        @endif
                        @endif


                        </div>
                        <!-- End Tab Content: General -->

                        <div class="event-subrows">
                        <!-- Tab Content: New events -->
                        {{-- What every new event starts with: who can see it, its address, its category, the
                             curators it is offered to, and (hosted) what the AI import asks for. --}}
                        <x-form-row group="settings" tab="events" :title="__('messages.settings_group_new_events')" class="settings-tab" />
                        <div id="settings-tab-events" class="event-subrow-body settings-tab-content" hidden>
                            <div class="mb-6">
                                <x-input-label for="default_event_visibility" :value="__('messages.default_event_visibility')" />
                                @php $currentDefaultVisibility = old('default_event_visibility', $role->default_event_visibility ?: 'public'); @endphp
                                <select name="default_event_visibility" id="default_event_visibility"
                                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                    <option value="public" {{ $currentDefaultVisibility === 'public' ? 'selected' : '' }}>{{ __('messages.public') }}</option>
                                    <option value="draft" {{ $currentDefaultVisibility === 'draft' ? 'selected' : '' }}>{{ __('messages.draft') }}</option>
                                    {{-- Enterprise-only options; still rendered when already the stored value so a
                                         downgraded schedule's default round-trips instead of silently flipping to public. --}}
                                    @if ($role->isEnterprise() || $currentDefaultVisibility === 'internal')
                                    <option value="internal" {{ $currentDefaultVisibility === 'internal' ? 'selected' : '' }}>{{ __('messages.internal') }}</option>
                                    @endif
                                    @if ($role->isEnterprise() || $currentDefaultVisibility === 'unlisted')
                                    <option value="unlisted" {{ $currentDefaultVisibility === 'unlisted' ? 'selected' : '' }}>{{ __('messages.unlisted') }}</option>
                                    @endif
                                </select>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.default_event_visibility_help') }}</p>
                                @if (! $role->isEnterprise())
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('messages.upgrade_enterprise_privacy') }}</p>
                                @endif
                                <x-input-error class="mt-2" :messages="$errors->get('default_event_visibility')" />
                            </div>

                            <div class="mb-6">
                                <x-input-label for="slug_pattern" :value="__('messages.slug_pattern')" />
                                <x-text-input id="slug_pattern" name="slug_pattern" type="text" class="mt-1 block w-full"
                                    :value="old('slug_pattern', $role->slug_pattern)"
                                    placeholder="{event_name}" />
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.slug_pattern_help') }}</p>

                                <div class="mt-4 flex items-start justify-between">
                                    <x-link href="{{ marketing_url('/docs/creating-schedules#url-pattern-variables') }}" target="_blank" class="text-sm">
                                        {{ __('messages.show_available_variables') }}
                                    </x-link>
                                    <div class="flex items-center gap-2">
                                        <span id="update-all-slugs-result" style="display: none;" class="text-sm text-green-600 dark:text-green-400"></span>
                                        <button type="button" id="update-all-slugs-btn" style="display: none;"
                                            class="inline-flex items-center px-4 py-2 bg-gray-800 dark:bg-gray-200 border border-transparent rounded-lg font-semibold text-xs text-white dark:text-gray-800 uppercase tracking-widest hover:bg-gray-700 dark:hover:bg-white transition ease-in-out duration-150">
                                            {{ __('messages.update_all_events_slugs') }}
                                        </button>
                                    </div>
                                </div>
                                <x-input-error class="mt-2" :messages="$errors->get('slug_pattern')" />
                            </div>

                            <div class="mb-6">
                                <x-input-label for="default_category_id" :value="__('messages.default_category')" />
                                @php
                                    $effectiveDefaultCategories = get_translated_categories($role);
                                    $savedDefaultId = old('default_category_id', $role->default_category_id);
                                    $defaultIsOrphaned = $savedDefaultId && ! isset($effectiveDefaultCategories[$savedDefaultId]);
                                @endphp
                                <select name="default_category_id" id="default_category_id"
                                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                    <option value="">{{ __('messages.none') }}</option>
                                    @foreach($effectiveDefaultCategories as $id => $label)
                                        <option value="{{ $id }}" {{ $savedDefaultId == $id ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                    @if($defaultIsOrphaned)
                                        @php
                                            $orphanName = (new \App\Services\Schedules\ScheduleCategories($role))->getCategoryName((int) $savedDefaultId) ?? '';
                                        @endphp
                                        <option value="{{ $savedDefaultId }}" selected disabled>{{ $orphanName }} ({{ __('messages.removed') }})</option>
                                    @endif
                                </select>
                                @if($defaultIsOrphaned)
                                <div class="mt-2 flex items-start gap-2 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3">
                                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4a2 2 0 00-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                                    <p class="text-sm text-amber-800 dark:text-amber-200">{{ __('messages.default_category_disabled_warning') }}</p>
                                </div>
                                @endif
                                <div class="mt-4 flex items-start justify-end">
                                    @if ($role->exists && $role->subdomain)
                                    <div class="flex items-center gap-2">
                                        <span id="update-all-categories-result" style="display: none;" class="text-sm text-green-600 dark:text-green-400"></span>
                                        <button type="button" id="update-all-categories-btn" style="display: none;"
                                            class="inline-flex items-center px-4 py-2 bg-gray-800 dark:bg-gray-200 border border-transparent rounded-lg font-semibold text-xs text-white dark:text-gray-800 uppercase tracking-widest hover:bg-gray-700 dark:hover:bg-white transition ease-in-out duration-150">
                                            {{ __('messages.update_all_events_category') }}
                                        </button>
                                    </div>
                                    @endif
                                </div>
                                <x-input-error class="mt-2" :messages="$errors->get('default_category_id')" />
                            </div>

                        @if (isset($availableCurators) && $availableCurators->count() > 0 && !$role->isCurator())
                            <div class="mb-6">
                                <x-input-label :value="__('messages.default_curator_schedules')" />
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400 mb-3">{{ __('messages.default_curator_schedules_help') }}</p>
                                @php $selectedCuratorIds = old('default_curator_ids', $role->default_curator_ids ?? []); @endphp
                                <input type="hidden" name="default_curator_ids[]" value="">
                                @foreach ($availableCurators as $curator)
                                <label class="flex items-center mb-2">
                                    <input type="checkbox" name="default_curator_ids[]" value="{{ $curator->id }}"
                                        {{ in_array($curator->id, $selectedCuratorIds ?: []) ? 'checked' : '' }}
                                        class="rounded border-gray-300 dark:border-gray-700 text-[var(--brand-blue)] shadow-sm focus:ring-[var(--brand-blue)] dark:bg-gray-900" />
                                    <span class="ms-2 text-sm text-gray-700 dark:text-gray-300">{{ $curator->name }}</span>
                                </label>
                                @endforeach
                            </div>
                        @endif


                        @if (config('app.hosted') || config('app.is_testing'))
                        <p class="event-group-label mt-8">{{ __('messages.ai_import') }}</p>
                        <div class="mb-6" id="import_form_fields_section">
                            <x-input-label :value="__('messages.import_form_fields')" />
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400 mb-3">{{ __('messages.import_form_fields_help') }}</p>
                            @php
                                $importFields = $role->import_config['fields'] ?? [];
                                $requiredFields = $role->import_config['required_fields'] ?? [];
                                $fieldItems = [
                                    'short_description' => __('messages.short_description'),
                                    'description' => __('messages.description'),
                                    'ticket_price' => __('messages.price'),
                                    'coupon_code' => __('messages.coupon_code'),
                                    'registration_url' => __('messages.registration_url'),
                                    'category_id' => __('messages.category'),
                                ];
                                if (($role->groups ?? collect())->count() > 0) {
                                    $fieldItems['group_id'] = __('messages.subschedules');
                                }
                            @endphp
                            <div class="space-y-3">
                                @foreach ($fieldItems as $fieldKey => $fieldLabel)
                                @php
                                    $isChecked = old('import_fields.' . $fieldKey, $importFields[$fieldKey] ?? false);
                                    $isRequired = old('required_fields.' . $fieldKey, $requiredFields[$fieldKey] ?? false);
                                @endphp
                                <div class="flex items-center gap-3">
                                    <label class="relative w-11 h-6 cursor-pointer flex-shrink-0">
                                        <input type="hidden" name="import_fields[{{ $fieldKey }}]" value="0">
                                        <input type="checkbox" id="import_field_{{ $fieldKey }}" name="import_fields[{{ $fieldKey }}]" value="1"
                                            {{ $isChecked ? 'checked' : '' }}
                                            class="sr-only peer import-field-toggle" data-field="{{ $fieldKey }}">
                                        <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] transition-colors"></div>
                                        <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
                                    </label>
                                    <label for="import_field_{{ $fieldKey }}" class="text-sm font-medium text-gray-700 dark:text-gray-300 w-36 cursor-pointer">{{ $fieldLabel }}</label>
                                    <label id="required_label_{{ $fieldKey }}" class="text-xs text-gray-500 dark:text-gray-400 flex items-center gap-1 cursor-pointer" style="{{ $isChecked ? '' : 'display: none;' }}">
                                        <input type="hidden" name="required_fields[{{ $fieldKey }}]" value="0">
                                        <input type="checkbox" name="required_fields[{{ $fieldKey }}]" value="1"
                                            {{ $isRequired ? 'checked' : '' }}
                                            class="h-3.5 w-3.5 rounded border-gray-300 dark:border-gray-600 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                                        {{ __('messages.required') }}
                                    </label>
                                </div>
                                @endforeach
                            </div>
                        </div>
                        @endif
                        </div>
                        <!-- End Tab Content: New events -->

                        <!-- Tab Content: Notifications -->
                        <x-form-row group="settings" tab="notifications" :title="__('messages.notifications')" class="settings-tab" />
                        <div id="settings-tab-notifications" class="event-subrow-body settings-tab-content" hidden>

                        <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">{{ __('messages.notification_settings_help') }}</p>

                        @if (\App\Services\OneSignalService::isConfigured())
                        <div class="mb-6 ap-card rounded-xl p-4" id="push-settings-section">
                            <div class="flex items-start gap-3">
                                <svg class="w-5 h-5 text-[var(--brand-blue)] flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                                </svg>
                                <div class="flex-1">
                                    <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('messages.push_notifications') }}</h3>
                                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ __('messages.push_notifications_help') }}</p>
                                    <p id="push-status" class="text-sm font-medium mt-2"></p>
                                    <div class="mt-3 flex flex-wrap items-center gap-3">
                                        <button type="button" id="push-enable-btn"
                                            class="inline-flex items-center justify-center px-4 py-3 text-base font-semibold rounded-lg border border-gray-300 dark:border-gray-700 text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-900 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] transition-all duration-200">
                                            {{ __('messages.push_enable_device') }}
                                        </button>
                                        <button type="button" id="push-test-btn"
                                            class="inline-flex items-center justify-center px-4 py-3 text-base font-semibold rounded-lg border border-gray-300 dark:border-gray-700 text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-900 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] transition-all duration-200 hidden">
                                            {{ __('messages.push_send_test') }}
                                        </button>
                                    </div>
                                    <div id="push-result" class="mt-2 hidden"></div>
                                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-3">{{ __('messages.push_disclosure') }}</p>
                                </div>
                            </div>
                        </div>
                        <script {!! nonce_attr() !!}>
                        (function () {
                            var statusEl = document.getElementById('push-status');
                            var enableBtn = document.getElementById('push-enable-btn');
                            var testBtn = document.getElementById('push-test-btn');
                            var resultEl = document.getElementById('push-result');
                            if (!statusEl || !enableBtn || !window.esPush) return;

                            var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                            var T = {
                                enabled: @json(__('messages.push_enabled_device'), JSON_UNESCAPED_UNICODE),
                                notEnabled: @json(__('messages.push_not_enabled'), JSON_UNESCAPED_UNICODE),
                                blocked: @json(__('messages.push_blocked'), JSON_UNESCAPED_UNICODE),
                                enable: @json(__('messages.push_enable_device'), JSON_UNESCAPED_UNICODE),
                                testSent: @json(__('messages.push_test_sent'), JSON_UNESCAPED_UNICODE),
                                testFailed: @json(__('messages.push_test_failed'), JSON_UNESCAPED_UNICODE),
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
                                        post('{{ route('push.subscribe') }}');
                                    }
                                    render(status);
                                });
                            });

                            testBtn.addEventListener('click', function () {
                                testBtn.disabled = true;
                                resultEl.classList.add('hidden');
                                post('{{ route('push.test') }}').then(function (r) {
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
                        </script>
                        <hr class="my-6 border-gray-200 dark:border-gray-700">
                        @endif

                        {{-- Three groups, by who the email goes to. The warning about email settings sits with the
                             switches it greys out, where it used to interrupt the list half way down. --}}
                        @php
                            $emailDisabled = config('app.hosted') && ! $role->hasEmailSettings();
                            // Sale and feedback alerts push before they look for a mail transport, so
                            // where push can reach this schedule (configured, and on Pro) those two
                            // toggles still do something without email settings.
                            $notifyPushEnabled = \App\Services\OneSignalService::isEnabled($role);
                        @endphp

                        <p class="event-group-label">{{ __('messages.notify_group_you') }}</p>
                        <div class="mb-6" id="notification_new_request_section">
                            <x-toggle name="notification_new_request"
                                label="{{ __('messages.notify_new_request') }}"
                                checked="{{ old('notification_new_request', $notificationSettings['new_request'] ?? false) }}"
                                help="{{ __('messages.notify_new_request_help') }}" />
                        </div>

                        <div class="mb-6">
                            <x-toggle name="notification_new_fan_content"
                                label="{{ __('messages.notify_new_fan_content') }}"
                                checked="{{ old('notification_new_fan_content', $notificationSettings['new_fan_content'] ?? false) }}"
                                help="{{ __('messages.notify_new_fan_content_help') }}" />
                        </div>

                        @if ($emailDisabled)
                            <div class="mb-6 p-4 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg">
                                <p class="text-sm text-amber-800 dark:text-amber-200 flex items-start gap-2">
                                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                    <span>
                                        {{ __('messages.notification_requires_email_settings') }}
                                        <a href="#section-integrations" class="js-email-settings-link text-[var(--brand-blue)] hover:underline font-medium">{{ __('messages.configure_email_settings') }}</a>
                                    </span>
                                </p>
                            </div>
                        @endif

                        <div class="mb-6">
                            <x-toggle name="notification_new_sale"
                                label="{{ __('messages.notify_new_sale') }}"
                                checked="{{ old('notification_new_sale', $notificationSettings['new_sale'] ?? false) }}"
                                help="{{ __('messages.notify_new_sale_help') }}"
                                :disabled="$emailDisabled && ! $notifyPushEnabled" />
                        </div>

                        <div class="mb-6">
                            <x-toggle name="notification_new_feedback"
                                label="{{ __('messages.notify_new_feedback') }}"
                                checked="{{ old('notification_new_feedback', $notificationSettings['new_feedback'] ?? false) }}"
                                help="{{ __('messages.notify_new_feedback_help') }}"
                                :disabled="$emailDisabled && ! $notifyPushEnabled" />
                        </div>

                        <div class="mb-6">
                            <x-toggle name="notification_new_poll_option"
                                label="{{ __('messages.notify_new_poll_option') }}"
                                checked="{{ old('notification_new_poll_option', $notificationSettings['new_poll_option'] ?? false) }}"
                                help="{{ __('messages.notify_new_poll_option_help') }}"
                                :disabled="$emailDisabled" />
                        </div>

                        {{-- Defaults ON, unlike the others. A failed installment is money that did
                             not arrive; an organizer who never opened this page still needs to
                             hear about it. Routine upcoming-payment notices are aggregated into one
                             daily digest, so this cannot flood them. Never greyed out: the digest
                             falls back to the platform mailer when the schedule has no email settings
                             of its own (ChargeInstallments::sendDigest). --}}
                        <div class="mb-6">
                            <x-toggle name="notification_installment_due"
                                label="{{ __('messages.notification_installment_due') }}"
                                checked="{{ old('notification_installment_due', $notificationSettings['installment_due'] ?? true) }}"
                                help="{{ __('messages.notification_installment_due_help') }}" />
                        </div>

                        {{-- Defaults ON. What a feed needs somebody for (FeedNotifier): drafts
                             waiting, a decision, a feed that stopped being read. Shown where the
                             schedule can have feeds. --}}
                        @if ($role->exists && \App\Models\EventFeed::allowedFor($role))
                        <div class="mb-6">
                            <x-toggle name="notification_feed"
                                label="{{ __('messages.notify_feed') }}"
                                checked="{{ old('notification_feed', $notificationSettings['feed'] ?? true) }}"
                                help="{{ __('messages.notify_feed_help') }}" />
                        </div>
                        @endif

                        {{-- Defaults ON. One email a week for all of your schedules, sent only in a
                             week with something to report (app:send-owner-digests). The owner is
                             the only one who receives it. Not on the create form: store() reads no
                             notification settings, so unticking it there would be ignored. --}}
                        @if ($role->exists && $role->user_id === auth()->id())
                        <div class="mb-6">
                            <x-toggle name="notification_weekly_digest"
                                label="{{ __('messages.notify_weekly_digest') }}"
                                checked="{{ old('notification_weekly_digest', $notificationSettings['weekly_digest'] ?? true) }}"
                                help="{{ __('messages.notify_weekly_digest_help') }}" />
                        </div>
                        @endif

                        {{-- Outbound, not inbound: every other toggle in this section decides
                             what reaches the OWNER. This one decides whether the schedule's
                             confirmed audience gets the email the subscribe panel promised them.
                             Default on, because the guest opted in, not the owner. --}}
                        <p class="event-group-label mt-8">{{ __('messages.notify_group_followers') }}</p>
                        <div class="mb-6">
                            <x-toggle name="announce_new_events"
                                label="{{ __('messages.announce_new_events') }}"
                                checked="{{ old('announce_new_events', $role->announce_new_events) }}"
                                help="{{ __('messages.announce_new_events_help') }}" />
                            <p class="event-hint ms-14 mt-2" id="announce-list-note" data-on="{{ __('messages.announce_list_panel_on') }}" data-off="{{ __('messages.announce_list_panel_off') }}">
                                <span data-note-text>{{ old('show_subscribe_panel', $role->show_subscribe_panel) ? __('messages.announce_list_panel_on') : __('messages.announce_list_panel_off') }}</span>
                                <x-link href="#engagement-tab-mailing-list" data-form-jump="engagement-tab-mailing-list">{{ __('messages.announce_list_link') }}</x-link>
                            </p>
                        </div>

                        @if ($role->exists)
                        {{-- The shared notification address (issue #124): one for the whole schedule,
                             unlike every toggle above, which is the signed-in person's own. A copy,
                             never a redirect, and nothing reaches it until it is confirmed from the
                             mailbox itself. See NotificationEmailService. --}}
                        <p class="event-group-label mt-8">{{ __('messages.notify_group_shared') }}</p>

                        <div class="mb-6 ap-card rounded-xl p-4" id="notification-email-section">
                            <div class="flex items-start gap-3">
                                <svg class="w-5 h-5 text-[var(--brand-blue)] flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                                <div class="flex-1 min-w-0">
                                    <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('messages.notification_email') }}</h3>
                                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ __('messages.notification_email_help') }}</p>

                                    <div class="mt-4">
                                        <x-input-label for="notification_email" :value="__('messages.email')" />
                                        <x-text-input id="notification_email" name="notification_email" type="email" class="mt-1 block w-full"
                                            :value="old('notification_email', $role->notification_email)" autocomplete="off" />
                                        <x-input-error class="mt-2" :messages="$errors->get('notification_email')" />
                                    </div>

                                    @if ($role->notification_email)
                                        @if ($role->notification_email_verified_at)
                                            <p class="mt-3 inline-flex items-center gap-1.5 text-sm font-medium text-green-700 dark:text-green-400">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                </svg>
                                                {{ __('messages.notification_email_verified') }}
                                            </p>
                                        @else
                                            <div class="mt-3 p-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg">
                                                <div class="flex items-start gap-2">
                                                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                                    </svg>
                                                    <div class="flex-1 min-w-0">
                                                        <p class="text-sm font-medium text-amber-800 dark:text-amber-200">{{ __('messages.notification_email_pending') }}</p>
                                                        <p class="text-sm text-amber-800 dark:text-amber-200 mt-1 break-words" v-pre>{{ __('messages.notification_email_pending_help', ['email' => $role->notification_email, 'days' => \App\Services\NotificationEmailService::VERIFY_TTL_DAYS]) }}</p>
                                                        @if (\App\Services\NotificationEmailService::canSend())
                                                        <x-secondary-button type="submit" form="notification-email-resend-form" class="mt-3">
                                                            {{ __('messages.notification_email_resend') }}
                                                        </x-secondary-button>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        @endif
                                    @endif

                                    @if (! \App\Services\NotificationEmailService::canSend())
                                        <div class="mt-3 p-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg">
                                            <p class="text-sm text-amber-800 dark:text-amber-200 flex items-start gap-2">
                                                <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                                </svg>
                                                <span>{{ __('messages.notification_email_no_mailer') }}</span>
                                            </p>
                                        </div>
                                    @endif

                                    <h4 class="mt-6 mb-4 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('messages.notification_email_receives') }}</h4>

                                    <div class="mb-6">
                                        <x-toggle name="notification_email_new_request"
                                            label="{{ __('messages.notify_new_request') }}"
                                            checked="{{ old('notification_email_new_request', $notificationEmailSettings['new_request']) }}"
                                            help="{{ __('messages.notify_new_request_help') }}" />
                                    </div>

                                    <div class="mb-6">
                                        <x-toggle name="notification_email_new_sale"
                                            label="{{ __('messages.notify_new_sale') }}"
                                            checked="{{ old('notification_email_new_sale', $notificationEmailSettings['new_sale']) }}"
                                            help="{{ __('messages.notify_new_sale_help') }}"
                                            :disabled="$emailDisabled" />
                                    </div>

                                    <div class="mb-6">
                                        <x-toggle name="notification_email_new_feedback"
                                            label="{{ __('messages.notify_new_feedback') }}"
                                            checked="{{ old('notification_email_new_feedback', $notificationEmailSettings['new_feedback']) }}"
                                            help="{{ __('messages.notify_new_feedback_help') }}"
                                            :disabled="$emailDisabled" />
                                    </div>

                                    <div class="mb-6">
                                        <x-toggle name="notification_email_new_poll_option"
                                            label="{{ __('messages.notify_new_poll_option') }}"
                                            checked="{{ old('notification_email_new_poll_option', $notificationEmailSettings['new_poll_option']) }}"
                                            help="{{ __('messages.notify_new_poll_option_help') }}"
                                            :disabled="$emailDisabled" />
                                    </div>

                                    <div>
                                        <x-toggle name="notification_email_installment_due"
                                            label="{{ __('messages.notification_installment_due') }}"
                                            checked="{{ old('notification_email_installment_due', $notificationEmailSettings['installment_due']) }}"
                                            help="{{ __('messages.notification_installment_due_help') }}" />
                                    </div>

                                    @if (\App\Models\EventFeed::allowedFor($role))
                                    <div>
                                        <x-toggle name="notification_email_feed"
                                            label="{{ __('messages.notify_feed') }}"
                                            checked="{{ old('notification_email_feed', $notificationEmailSettings['feed']) }}"
                                            help="{{ __('messages.notify_feed_help') }}" />
                                    </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                        @endif

                        </div>
                        <!-- End Tab Content: Notifications -->

                        <!-- Tab Content: Advanced -->
                        <x-form-row group="settings" tab="advanced" :title="__('messages.advanced')" class="settings-tab" />
                        <div id="settings-tab-advanced" class="event-subrow-body settings-tab-content" hidden>
                            <div class="mb-6">
                                <x-toggle name="show_accessibility_widget"
                                    label="{{ __('messages.show_accessibility_widget') }}"
                                    checked="{{ old('show_accessibility_widget', $role->show_accessibility_widget) }}"
                                    help="{{ __('messages.show_accessibility_widget_help') }}" />
                                <x-input-error class="mt-2" :messages="$errors->get('show_accessibility_widget')" />
                            </div>

                            {{-- Free rather than Pro-gated on purpose: forcing a schedule to
                                 carry a competitor's promotion with no way out is exactly the
                                 abuse this feature has to avoid, and opting out only removes
                                 that schedule's own inventory.
                                 Shown when EITHER half is on: the toggle now suppresses AdSense
                                 too, so gating it on the promotions network alone left an
                                 AdSense-only instance with ads and no way to decline them. --}}
                            @if (\App\Services\PromotionService::isEnabled() || \App\Services\AdsService::adSenseConfigured())
                            <div class="mb-6">
                                <x-toggle name="promotions_opt_out"
                                    label="{{ __('messages.promotions_opt_out') }}"
                                    checked="{{ old('promotions_opt_out', $role->promotions_opt_out) }}"
                                    help="{{ __('messages.promotions_opt_out_help') }}" />
                                <x-input-error class="mt-2" :messages="$errors->get('promotions_opt_out')" />
                            </div>
                            @endif

                            {{-- Only rendered once the operator has switched the network
                                 on for the whole install. Without that gate a SaaS
                                 operator's customers could opt into a network the
                                 operator never joined. --}}
                            @if (! config('app.is_nexus') && \App\Models\Setting::get('federation_enabled'))
                            @php
                                $federationChoice = old('federation_enabled', $role->federation_enabled);
                                $federationChoice = $federationChoice === null || $federationChoice === '' ? '' : ($federationChoice ? '1' : '0');
                            @endphp
                            <div class="mb-6">
                                {{-- A select rather than the usual x-toggle because the column is
                                     genuinely tri-state: null means the owner has never answered and
                                     does NOT suppress anything, while false is an explicit opt-out
                                     that vetoes the whole event (see FederationService). A toggle
                                     posts its hidden "0" companion whether or not the owner touched
                                     it, so saving an unrelated setting silently turned "never asked"
                                     into a veto that withdrew co-listed schedules' events. --}}
                                <x-input-label for="federation_enabled" :value="__('messages.federation_schedule_toggle')" />
                                <select name="federation_enabled" id="federation_enabled"
                                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                    <option value="" {{ $federationChoice === '' ? 'SELECTED' : '' }}>{{ __('messages.federation_schedule_choice_undecided') }}</option>
                                    <option value="1" {{ $federationChoice === '1' ? 'SELECTED' : '' }}>{{ __('messages.federation_schedule_choice_listed') }}</option>
                                    <option value="0" {{ $federationChoice === '0' ? 'SELECTED' : '' }}>{{ __('messages.federation_schedule_choice_hidden') }}</option>
                                </select>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-2">{{ __('messages.federation_schedule_help') }}</p>
                                <x-input-error class="mt-2" :messages="$errors->get('federation_enabled')" />
                            </div>
                            @endif
                        </div>
                        <!-- End Tab Content: Advanced -->
                        </div>

                    </div>
                </div>

                <button type="button" class="mobile-section-header" data-section="section-integrations">
                    <span class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.25 6.087c0-.355.186-.676.401-.959.221-.29.349-.634.349-1.003 0-1.036-1.007-1.875-2.25-1.875s-2.25.84-2.25 1.875c0 .369.128.713.349 1.003.215.283.401.604.401.959v0a.64.64 0 0 1-.657.643 48.39 48.39 0 0 1-4.163-.3c.186 1.613.293 3.25.315 4.907a.656.656 0 0 1-.658.663v0c-.355 0-.676-.186-.959-.401a1.647 1.647 0 0 0-1.003-.349c-1.036 0-1.875 1.007-1.875 2.25s.84 2.25 1.875 2.25c.369 0 .713-.128 1.003-.349.283-.215.604-.401.959-.401v0c.31 0 .555.26.532.57a48.039 48.039 0 0 1-.642 5.056c1.518.19 3.058.309 4.616.354a.64.64 0 0 0 .657-.643v0c0-.355-.186-.676-.401-.959a1.647 1.647 0 0 1-.349-1.003c0-1.035 1.008-1.875 2.25-1.875 1.243 0 2.25.84 2.25 1.875 0 .369-.128.713-.349 1.003-.215.283-.4.604-.4.959v0c0 .333.277.599.61.58a48.1 48.1 0 0 0 5.427-.63 48.05 48.05 0 0 0 .582-4.717.532.532 0 0 0-.533-.57v0c-.355 0-.676.186-.959.401-.29.221-.634.349-1.003.349-1.035 0-1.875-1.007-1.875-2.25s.84-2.25 1.875-2.25c.37 0 .713.128 1.003.349.283.215.604.401.959.401v0a.656.656 0 0 0 .658-.663 48.422 48.422 0 0 0-.37-5.36c-1.886.342-3.81.574-5.766.689a.578.578 0 0 1-.61-.58v0Z" />
                        </svg>
                        <span class="section-nav-text">
                            <span>{{ __('messages.integrations') }}</span>
                            <span class="section-nav-summary" data-summary="section-integrations"><bdi dir="{{ $summaryDir }}"></bdi></span>
                        </span>
                        <span class="section-nav-dot" data-dirty-dot="section-integrations" hidden></span>
                    </span>
                    <svg class="w-5 h-5 text-gray-400 transition-transform duration-200 accordion-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>
                <div id="section-integrations" class="section-content lg:mt-0">
                    <div class="form-kit-col">

                        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-6 flex items-center gap-2">
                            <span class="section-heading-name inline-flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.25 6.087c0-.355.186-.676.401-.959.221-.29.349-.634.349-1.003 0-1.036-1.007-1.875-2.25-1.875s-2.25.84-2.25 1.875c0 .369.128.713.349 1.003.215.283.401.604.401.959v0a.64.64 0 0 1-.657.643 48.39 48.39 0 0 1-4.163-.3c.186 1.613.293 3.25.315 4.907a.656.656 0 0 1-.658.663v0c-.355 0-.676-.186-.959-.401a1.647 1.647 0 0 0-1.003-.349c-1.036 0-1.875 1.007-1.875 2.25s.84 2.25 1.875 2.25c.369 0 .713-.128 1.003-.349.283-.215.604-.401.959-.401v0c.31 0 .555.26.532.57a48.039 48.039 0 0 1-.642 5.056c1.518.19 3.058.309 4.616.354a.64.64 0 0 0 .657-.643v0c0-.355-.186-.676-.401-.959a1.647 1.647 0 0 1-.349-1.003c0-1.035 1.008-1.875 2.25-1.875 1.243 0 2.25.84 2.25 1.875 0 .369-.128.713-.349 1.003-.215.283-.4.604-.4.959v0c0 .333.277.599.61.58a48.1 48.1 0 0 0 5.427-.63 48.05 48.05 0 0 0 .582-4.717.532.532 0 0 0-.533-.57v0c-.355 0-.676.186-.959.401-.29.221-.634.349-1.003.349-1.035 0-1.875-1.007-1.875-2.25s.84-2.25 1.875-2.25c.37 0 .713.128 1.003.349.283.215.604.401.959.401v0a.656.656 0 0 0 .658-.663 48.422 48.422 0 0 0-.37-5.36c-1.886.342-3.81.574-5.766.689a.578.578 0 0 1-.61-.58v0Z" />
                                </svg>
                                {{ __('messages.integrations') }}
                            </span>
                        </h2>

                        @if (is_demo_mode())
                        <div class="mb-4 p-3 bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-700 rounded text-yellow-800 dark:text-yellow-200 text-sm">
                            {{ __('messages.demo_mode_settings_disabled') }}
                        </div>
                        @endif

                        <div>


                        <div class="event-subrows">
                        @if (config('app.hosted'))
                        <!-- Tab Content: Email Settings -->
                        <x-form-row group="integration" tab="email" :title="__('messages.email_settings')" class="integration-tab" />
                        <div id="integration-tab-email" class="event-subrow-body integration-tab-content" hidden>
                            <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">{{ __('messages.email_settings_help') }}</p>

                            @if ((new \App\Services\Schedules\ScheduleMailServer($role))->isEmailSettingsFailureActive())
                            <div class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3 mb-4 flex items-start gap-3">
                                <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                </svg>
                                <div class="text-sm text-amber-800 dark:text-amber-200">
                                    <p class="font-semibold mb-1">{{ __('messages.email_settings_failed_warning_title') }}</p>
                                    <p class="mb-2">
                                        {{ __('messages.email_settings_failed_warning_body', [
                                            'date' => $role->email_settings_failed_at->isoFormat('LLL'),
                                            'relative' => $role->email_settings_failed_at->diffForHumans(),
                                            'retry_at' => $role->email_settings_failed_at->copy()->addDay()->isoFormat('LLL'),
                                        ]) }}
                                    </p>
                                    <p class="mb-2">{{ __('messages.email_settings_failed_warning_hint') }}</p>
                                    @if ($role->email_settings_failed_message)
                                    <details>
                                        <summary class="cursor-pointer underline">{{ __('messages.email_settings_failed_warning_show_error') }}</summary>
                                        <pre class="mt-2 text-xs whitespace-pre-wrap break-words bg-amber-100/50 dark:bg-amber-900/30 p-2 rounded">{{ $role->email_settings_failed_message }}</pre>
                                    </details>
                                    @endif
                                </div>
                            </div>
                            @endif

                            @if (is_demo_mode())
                            <div class="mb-4 p-3 bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-700 rounded text-yellow-800 dark:text-yellow-200 text-sm">
                                {{ __('messages.demo_mode_settings_disabled') }}
                            </div>
                            @endif

                            <div class="{{ is_demo_mode() ? 'opacity-50 pointer-events-none' : '' }}">

                            @php
                                $emailSettings = $role->getEmailSettings();
                            @endphp

                            <div class="mb-6">
                                <x-input-label for="email_settings_host" :value="__('messages.smtp_host')" />
                                <x-text-input id="email_settings_host" name="email_settings[host]" type="text" class="mt-1 block w-full"
                                    :value="old('email_settings.host', $emailSettings['host'] ?? '')" />
                                <x-input-error class="mt-2" :messages="$errors->get('email_settings.host')" />
                            </div>

                            <div class="event-grid2 mb-6">
                                <div>
                                    <x-input-label for="email_settings_port" :value="__('messages.smtp_port')" />
                                    <x-text-input id="email_settings_port" name="email_settings[port]" type="number" class="mt-1 block w-full"
                                        :value="old('email_settings.port', $emailSettings['port'] ?? '')" />
                                    <x-input-error class="mt-2" :messages="$errors->get('email_settings.port')" />
                                </div>
                                <div>
                                    <x-input-label for="email_settings_encryption" :value="__('messages.encryption')" />
                                    <select id="email_settings_encryption" name="email_settings[encryption]" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                        <option value="">{{ __('messages.none') }}</option>
                                        <option value="tls" {{ old('email_settings.encryption', $emailSettings['encryption'] ?? '') == 'tls' ? 'selected' : '' }}>TLS</option>
                                        <option value="ssl" {{ old('email_settings.encryption', $emailSettings['encryption'] ?? '') == 'ssl' ? 'selected' : '' }}>SSL</option>
                                    </select>
                                    <x-input-error class="mt-2" :messages="$errors->get('email_settings.encryption')" />
                                </div>
                            </div>

                            <div class="event-grid2 mb-6">
                                <div>
                                    <x-input-label for="email_settings_username" :value="__('messages.smtp_username')" />
                                    <x-text-input id="email_settings_username" name="email_settings[username]" type="text" class="mt-1 block w-full"
                                        :value="old('email_settings.username', $emailSettings['username'] ?? '')" autocomplete="off" />
                                    <x-input-error class="mt-2" :messages="$errors->get('email_settings.username')" />
                                </div>
                                <div>
                                    <x-input-label for="email_settings_password" :value="__('messages.smtp_password')" />
                                    <x-password-input id="email_settings_password" name="email_settings[password]" class="mt-1 block w-full"
                                        :value="old('email_settings.password', !empty($emailSettings['password']) ? '••••••••••' : '')"
                                        autocomplete="new-password" />
                                    <x-input-error class="mt-2" :messages="$errors->get('email_settings.password')" />
                                </div>
                            </div>

                            <div class="event-grid2 mb-6">
                                <div>
                                    <x-input-label for="email_settings_from_address" :value="__('messages.from_address')" />
                                    <x-text-input id="email_settings_from_address" name="email_settings[from_address]" type="email" class="mt-1 block w-full"
                                        :value="old('email_settings.from_address', $emailSettings['from_address'] ?? '')" />
                                    <x-input-error class="mt-2" :messages="$errors->get('email_settings.from_address')" />
                                </div>
                                <div>
                                    <x-input-label for="email_settings_from_name" :value="__('messages.from_name')" />
                                    <x-text-input id="email_settings_from_name" name="email_settings[from_name]" type="text" class="mt-1 block w-full"
                                        :value="old('email_settings.from_name', $emailSettings['from_name'] ?? '')" />
                                    <x-input-error class="mt-2" :messages="$errors->get('email_settings.from_name')" />
                                </div>
                            </div>

                            @if ($role->exists && $role->subdomain)
                            <div class="mb-6">
                                <x-secondary-button type="button" id="send-test-email-btn">
                                    {{ __('messages.send_test_email') }}
                                </x-secondary-button>
                                <div id="test-email-result" class="mt-2 hidden"></div>
                            </div>
                            @endif

                            </div>
                        </div>
                        @endif

                        <!-- Tab Content: Google Calendar -->
                        <x-form-row group="integration" tab="google" :title="'Google Calendar'" class="integration-tab" />
                        <div id="integration-tab-google" class="event-subrow-body integration-tab-content" hidden>
                            <p class="text-sm text-gray-600 dark:text-gray-400 mb-6">
                                {{ __('messages.sync_events_between_schedules') }}
                            </p>

                            {{-- Owner only, like the Outlook tab below. The calendar id lives on the OWNER's
                                 pivot and the standing sync runs with the owner's token, but this select is
                                 filled from the VIEWER's Google account: an editor choosing here stored an id
                                 the owner's token cannot read. --}}
                            @if (auth()->id() === $role->user_id && auth()->user()->google_token)
                            {{-- Marker so a save that did not render this tab cannot clear the stored calendar --}}
                            <input type="hidden" name="google_integration_submitted" value="1">
                            <div class="space-y-6 {{ is_demo_mode() ? 'opacity-50 pointer-events-none' : '' }}">
                                <!-- Calendar Selection -->
                                <div>
                                    <x-input-label for="google-calendar-select" :value="__('messages.select_google_calendar')" />
                                    <select id="google-calendar-select" name="google_calendar_id" data-searchable class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                        <option value="">{{ __('messages.loading_calendars') }}</option>
                                    </select>
                                    <div class="mt-2 flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3 dark:border-amber-700 dark:bg-amber-900/20" data-main-calendar-panel="google" hidden>
                                        <svg class="h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                        </svg>
                                        <div class="text-sm text-amber-800 dark:text-amber-200">
                                            <p>{{ __('messages.google_main_calendar_warning') }}</p>
                                            <p class="mt-1"><x-link href="https://support.google.com/calendar/answer/37095" target="_blank">{{ __('messages.how_to_make_a_calendar') }}</x-link></p>
                                        </div>
                                    </div>
                                    <div class="mt-2">
                                        <button type="button" class="text-sm font-medium text-[var(--brand-blue)] hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)] rounded" data-calendar-refresh="google">{{ __('messages.refresh_calendar_list') }}</button>
                                    </div>
                                    <x-input-error class="mt-2" :messages="$errors->get('google_calendar_id')" />
                                </div>

                                <!-- Sync Direction Selection -->
                                @php
                                    // A connection made from the import page can read the calendar and
                                    // nothing else, so the two choices that write to it are off until
                                    // the person allows it at Google.
                                    $googleReadOnly = ! auth()->user()->googleCanWrite();
                                @endphp
                                <div>
                                    <x-input-label :value="__('messages.sync_direction')" />
                                    @if ($googleReadOnly)
                                    <div class="mt-2 flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3 dark:border-amber-700 dark:bg-amber-900/20">
                                        <svg class="h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                        </svg>
                                        <div class="text-sm text-amber-800 dark:text-amber-200">
                                            <p>{{ __('messages.google_needs_edit_access') }}</p>
                                            <p class="mt-1">
                                                <x-link :href="route('google.calendar.redirect', ['from' => 'settings', 'subdomain' => $role->subdomain])">{{ __('messages.google_allow_edit_access') }}</x-link>
                                            </p>
                                        </div>
                                    </div>
                                    @endif
                                    <div class="mt-2 space-y-2">
                                        <label class="flex items-center {{ $googleReadOnly ? 'opacity-50' : '' }}">
                                            <input type="radio"
                                                   name="sync_direction"
                                                   value="to"
                                                   @disabled($googleReadOnly)
                                                   {{ ! $googleReadOnly && $role->sync_direction === 'to' ? 'checked' : '' }}
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.to_google_calendar') }}</div>
                                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.to_google_calendar_description') }}</div>
                                            </div>
                                        </label>
                                        <label class="flex items-center">
                                            <input type="radio"
                                                   name="sync_direction"
                                                   value="from"
                                                   {{-- A disabled radio posts nothing. Were "both ways" left checked and
                                                        disabled, an ordinary save would read as "no sync" and switch off
                                                        the half this connection can still do. --}}
                                                   {{ $role->sync_direction === 'from' || ($googleReadOnly && $role->sync_direction === 'both') ? 'checked' : '' }}
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.from_google_calendar') }}</div>
                                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.from_google_calendar_description') }}</div>
                                            </div>
                                        </label>
                                        <label class="flex items-center {{ $googleReadOnly ? 'opacity-50' : '' }}">
                                            <input type="radio"
                                                   name="sync_direction"
                                                   value="both"
                                                   @disabled($googleReadOnly)
                                                   {{ ! $googleReadOnly && $role->sync_direction === 'both' ? 'checked' : '' }}
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.bidirectional_sync') }}</div>
                                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.bidirectional_sync_description') }}</div>
                                            </div>
                                        </label>
                                        <label class="flex items-center">
                                            <input type="radio"
                                                   name="sync_direction"
                                                   value=""
                                                   {{ ! $role->sync_direction || ($googleReadOnly && $role->sync_direction === 'to') ? 'checked' : '' }}
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.no_sync') }}</div>
                                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.no_sync_description') }}</div>
                                            </div>
                                        </label>
                                    </div>
                                </div>

                                {{-- The direction the radios above are drawn with: a read-only connection shows "both" as "from". --}}
                                @include('role.partials.calendar-publish-switch', ['provider' => 'google', 'direction' => $googleReadOnly ? match ($role->sync_direction) { 'both' => 'from', 'to' => null, default => $role->sync_direction } : $role->sync_direction])

                                @include('role.partials.calendar-delete-action', ['provider' => 'google'])

                                @if (auth()->id() === $role->user_id)
                                <div class="space-y-4">
                                    <p class="text-sm text-gray-600 dark:text-gray-400">
                                        {{ __('messages.google_force_resync_help') }}
                                    </p>
                                    <div class="flex items-start gap-3 p-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 shrink-0 text-amber-600 dark:text-amber-400 mt-0.5">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                                        </svg>
                                        <p class="text-sm text-amber-800 dark:text-amber-200">
                                            {{ __('messages.google_force_resync_warning') }}
                                        </p>
                                    </div>
                                    <div>
                                        <x-secondary-button type="button" id="force-google-resync-btn">
                                            {{ __('messages.google_force_resync_to_google') }}
                                        </x-secondary-button>
                                        <span id="force-google-resync-status" class="ms-3 text-sm text-gray-600 dark:text-gray-400 hidden"></span>
                                    </div>
                                </div>
                                @endif

                                @if (false)
                                <div>
                                    <x-secondary-button type="button" id="sync-events-button">
                                        {{ __('messages.sync_events') }}
                                    </x-secondary-button>
                                </div>

                                <div id="sync-status" class="hidden">
                                    <div class="flex items-center text-blue-600 dark:text-blue-400">
                                        <svg class="animate-spin -ms-1 me-3 h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                        <span class="text-sm">{{ __('messages.syncing') }}</span>
                                    </div>
                                </div>

                                <div id="sync-results" class="hidden">
                                    <div class="p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg">
                                        <div class="text-sm text-green-800 dark:text-green-200">
                                            <div id="sync-message"></div>
                                        </div>
                                    </div>
                                </div>
                                @endif
                            </div>
                            @elseif (! auth()->user()->google_token && auth()->id() === $role->user_id)
                            {{-- Straight to Google and back to this row, in this tab: the account page in a
                                 new tab lost the owner between two pages. --}}
                            <x-secondary-link href="{{ route('google.calendar.redirect', ['from' => 'settings', 'subdomain' => $role->subdomain]) }}">
                                {{ __('messages.connect_google_calendar') }}
                            </x-secondary-link>
                            @elseif (! auth()->user()->google_token)
                            <x-secondary-link href="{{ route('profile.edit') }}#section-google-calendar" target="_blank" rel="noopener">
                                {{ __('messages.connect_google_calendar') }}
                            </x-secondary-link>
                            @endif

                            @if (auth()->id() != $role->user_id)
                            <!-- Member Personal Calendar Sync -->
                            <div class="border-t border-gray-200 dark:border-gray-700 mt-6 pt-6">
                                <h4 class="text-sm font-medium text-gray-900 dark:text-gray-100 mb-4">{{ __('messages.sync_to_my_calendar') }}</h4>

                                @if (auth()->user()->google_token)
                                <div class="space-y-4 {{ is_demo_mode() ? 'opacity-50 pointer-events-none' : '' }}">
                                    <div>
                                        <x-input-label for="member-calendar-select" :value="__('messages.select_your_calendar')" />
                                        <select id="member-calendar-select" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                            <option value="">{{ __('messages.no_sync') }}</option>
                                        </select>
                                    </div>

                                    <div>
                                        <x-secondary-button type="button" id="save-member-sync-btn">
                                            {{ __('messages.save') }}
                                        </x-secondary-button>
                                        <span id="member-sync-status" class="ms-3 text-sm text-green-600 dark:text-green-400 hidden"></span>
                                    </div>
                                </div>

                                <script {!! nonce_attr() !!}>
                                document.addEventListener('DOMContentLoaded', function() {
                                    var memberCalendarSelect = document.getElementById('member-calendar-select');
                                    var memberCalendarId = @json($userCalendarId ?? '');

                                    // Load calendars for member select
                                    fetch('{{ url("/google-calendar/calendars") }}')
                                        .then(function(response) { return response.json(); })
                                        .then(function(data) {
                                            memberCalendarSelect.innerHTML = '<option value="">{{ __("messages.no_sync") }}</option>';
                                            if (data.calendars && Array.isArray(data.calendars)) {
                                                data.calendars.forEach(function(cal) {
                                                    var option = document.createElement('option');
                                                    option.value = cal.id;
                                                    option.textContent = cal.summary + (cal.primary ? ' ' + @json(__('messages.main_calendar_suffix'), JSON_UNESCAPED_UNICODE) : '');
                                                    if (cal.id === memberCalendarId) {
                                                        option.selected = true;
                                                    }
                                                    memberCalendarSelect.appendChild(option);
                                                });
                                            }
                                        })
                                        .catch(function() {
                                            memberCalendarSelect.innerHTML = '<option value="">{{ __("messages.error_loading_calendars") }}</option>';
                                        });

                                    // Save member sync
                                    document.getElementById('save-member-sync-btn').addEventListener('click', function() {
                                        var calendarId = memberCalendarSelect.value;
                                        var statusEl = document.getElementById('member-sync-status');

                                        fetch('{{ url("/google-calendar/member-sync/" . $role->subdomain) }}', {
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
                                            statusEl.textContent = @json(__('messages.sync_error'));
                                            statusEl.classList.remove('hidden');
                                            statusEl.classList.add('text-red-600', 'dark:text-red-400');
                                            setTimeout(function() { statusEl.classList.add('hidden'); }, 3000);
                                        });
                                    });
                                });
                                </script>
                                @else
                                <x-link href="{{ route('profile.edit') }}#section-google-calendar" target="_blank">
                                    {{ __('messages.connect_google_to_sync') }}
                                </x-link>
                                @endif
                            </div>
                            @endif
                        </div>

                        {{-- Hosted with no Azure app: no Outlook row at all (outlook_sync_offered()), unless this
                             schedule somehow still syncs, which keeps the way to stop it. --}}
                        @if (outlook_sync_offered() || $role->microsoft_sync_direction)
                        <!-- Tab Content: Outlook / Microsoft Calendar -->
                        <x-form-row group="integration" tab="microsoft" :title="__('messages.microsoft_calendar')" class="integration-tab" />
                        <div id="integration-tab-microsoft" class="event-subrow-body integration-tab-content {{ is_demo_mode() ? 'opacity-50 pointer-events-none' : '' }}" hidden>
                            <p class="text-sm text-gray-600 dark:text-gray-400 mb-6">
                                {{ __('messages.microsoft_sync_events_between_schedules') }}
                            </p>

                            @if (auth()->id() === $role->user_id && auth()->user()->microsoft_token)
                            {{-- Marker so an absent Teams checkbox (tab not rendered) can't clobber the stored value --}}
                            <input type="hidden" name="microsoft_integration_submitted" value="1">
                            <div class="space-y-6 {{ is_demo_mode() ? 'opacity-50 pointer-events-none' : '' }}">
                                <!-- Calendar Selection -->
                                <div>
                                    <x-input-label for="microsoft-calendar-select" :value="__('messages.select_microsoft_calendar')" />
                                    <select id="microsoft-calendar-select" name="microsoft_calendar_id" data-searchable class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                        <option value="">{{ __('messages.loading_calendars') }}</option>
                                    </select>
                                    <div class="mt-2 flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3 dark:border-amber-700 dark:bg-amber-900/20" data-main-calendar-panel="microsoft" hidden>
                                        <svg class="h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                        </svg>
                                        <div class="text-sm text-amber-800 dark:text-amber-200">
                                            <p>{{ __('messages.microsoft_main_calendar_warning') }}</p>
                                        </div>
                                    </div>
                                    <div class="mt-2">
                                        <button type="button" class="text-sm font-medium text-[var(--brand-blue)] hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)] rounded" data-calendar-refresh="microsoft">{{ __('messages.refresh_calendar_list') }}</button>
                                    </div>
                                    <x-input-error class="mt-2" :messages="$errors->get('microsoft_calendar_id')" />
                                </div>

                                <!-- Sync Direction Selection -->
                                <div>
                                    <x-input-label :value="__('messages.sync_direction')" />
                                    <div class="mt-2 space-y-2">
                                        <label class="flex items-center">
                                            <input type="radio"
                                                   name="microsoft_sync_direction"
                                                   value="to"
                                                   {{ $role->microsoft_sync_direction === 'to' ? 'checked' : '' }}
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.to_microsoft_calendar') }}</div>
                                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.to_microsoft_calendar_description') }}</div>
                                            </div>
                                        </label>
                                        <label class="flex items-center">
                                            <input type="radio"
                                                   name="microsoft_sync_direction"
                                                   value="from"
                                                   {{ $role->microsoft_sync_direction === 'from' ? 'checked' : '' }}
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.from_microsoft_calendar') }}</div>
                                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.from_microsoft_calendar_description') }}</div>
                                            </div>
                                        </label>
                                        <label class="flex items-center">
                                            <input type="radio"
                                                   name="microsoft_sync_direction"
                                                   value="both"
                                                   {{ $role->microsoft_sync_direction === 'both' ? 'checked' : '' }}
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.bidirectional_sync') }}</div>
                                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.bidirectional_sync_description') }}</div>
                                            </div>
                                        </label>
                                        <label class="flex items-center">
                                            <input type="radio"
                                                   name="microsoft_sync_direction"
                                                   value=""
                                                   {{ !$role->microsoft_sync_direction ? 'checked' : '' }}
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.no_sync') }}</div>
                                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.no_microsoft_sync_description') }}</div>
                                            </div>
                                        </label>
                                    </div>
                                </div>

                                @include('role.partials.calendar-publish-switch', ['provider' => 'microsoft', 'direction' => $role->microsoft_sync_direction])

                                {{-- Render only when Google is NOT connected: the control is shared across
                                     providers and uses one radio name, so two visible copies would collide.
                                     Google-connected users configure it on the Google tab instead. --}}
                                @if (! auth()->user()->google_token)
                                    @include('role.partials.calendar-delete-action', ['provider' => 'microsoft'])
                                @endif

                                <!-- Teams Meetings -->
                                <div>
                                    <x-toggle name="microsoft_create_teams_meetings"
                                        label="{{ __('messages.microsoft_teams_meetings') }}"
                                        checked="{{ old('microsoft_create_teams_meetings', $role->microsoft_create_teams_meetings) }}"
                                        help="{{ __('messages.microsoft_teams_meetings_help') }}" />
                                </div>
                            </div>
                            @else
                            <x-secondary-link href="{{ route('profile.edit') }}#section-microsoft-calendar" target="_blank" rel="noopener">
                                {{ __('messages.connect_microsoft_calendar') }}
                            </x-secondary-link>
                            @endif
                        </div>
                        @endif

                        <!-- Tab Content: CalDAV -->
                        <x-form-row group="integration" tab="caldav" :title="__('messages.caldav_calendar')" class="integration-tab" />
                        <div id="integration-tab-caldav" class="event-subrow-body integration-tab-content {{ is_demo_mode() ? 'opacity-50 pointer-events-none' : '' }}" hidden>
                            <p class="text-sm text-gray-600 dark:text-gray-400 mb-6">
                                {{ __('messages.caldav_description') }}
                            </p>

                            @php
                                $caldavSettings = $role->getCalDAVSettings();
                                // The connection is the owner's: CalDAVController refuses everyone
                                // else, and RoleController::update() puts the direction back. So
                                // another member is shown how it is set, and that it is not theirs
                                // to change: the radios used to take their choice and drop it.
                                $caldavIsOwner = (int) auth()->id() === (int) $role->user_id;
                            @endphp

                            @if ((new \App\Services\Schedules\ScheduleCalendars($role))->hasCalDAVSettings())
                            <div class="space-y-6">
                                <!-- Connected Server Info -->
                                <div class="p-4 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg">
                                    <div class="flex items-center gap-2 text-green-800 dark:text-green-200">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                        <span class="font-medium">{{ __('messages.connected') }}</span>
                                    </div>
                                    <p class="mt-2 text-sm text-green-700 dark:text-green-300">
                                        {{ parse_url($caldavSettings['server_url'] ?? '', PHP_URL_HOST) }}
                                    </p>
                                </div>

                                <!-- Sync Direction Selection -->
                                <div>
                                    <x-input-label :value="__('messages.sync_direction')" />
                                    @if (! $caldavIsOwner)
                                    <p class="event-hint" data-caldav-owner-note>{{ __('messages.calendar_connection_owner_only') }}</p>
                                    @endif
                                    <div class="mt-2 space-y-2">
                                        <label class="flex items-center">
                                            <input type="radio"
                                                   name="caldav_sync_direction"
                                                   @disabled(! $caldavIsOwner)
                                                   value="to"
                                                   {{ $role->caldav_sync_direction === 'to' ? 'checked' : '' }}
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.to_caldav') }}</div>
                                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.to_caldav_description') }}</div>
                                            </div>
                                        </label>
                                        <label class="flex items-center">
                                            <input type="radio"
                                                   name="caldav_sync_direction"
                                                   @disabled(! $caldavIsOwner)
                                                   value="from"
                                                   {{ $role->caldav_sync_direction === 'from' ? 'checked' : '' }}
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.from_caldav') }}</div>
                                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.from_caldav_description') }}</div>
                                            </div>
                                        </label>
                                        <label class="flex items-center">
                                            <input type="radio"
                                                   name="caldav_sync_direction"
                                                   @disabled(! $caldavIsOwner)
                                                   value="both"
                                                   {{ $role->caldav_sync_direction === 'both' ? 'checked' : '' }}
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.bidirectional_sync') }}</div>
                                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.bidirectional_sync_description') }}</div>
                                            </div>
                                        </label>
                                        <label class="flex items-center">
                                            <input type="radio"
                                                   name="caldav_sync_direction"
                                                   @disabled(! $caldavIsOwner)
                                                   value=""
                                                   {{ !$role->caldav_sync_direction ? 'checked' : '' }}
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.no_sync') }}</div>
                                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('messages.no_sync_description') }}</div>
                                            </div>
                                        </label>
                                    </div>
                                </div>

                                @if ($caldavIsOwner)
                                {{-- Marker for the switch below, which this form saves (RoleController::update()). --}}
                                <input type="hidden" name="caldav_integration_submitted" value="1">
                                @include('role.partials.calendar-publish-switch', ['provider' => 'caldav', 'direction' => $role->caldav_sync_direction])
                                @endif

                                <!-- Disconnect Button -->
                                @if ($caldavIsOwner)
                                <div>
                                    <x-danger-button type="button" id="caldav-disconnect-btn">
                                        {{ __('messages.disconnect') }}
                                    </x-danger-button>
                                </div>
                                @endif
                            </div>
                            @elseif (! $caldavIsOwner)
                            <p class="event-hint" data-caldav-owner-note>{{ __('messages.calendar_connection_owner_only') }}</p>
                            @else
                            <!-- Connection Form -->
                            <div class="space-y-6" id="caldav-connection-form">
                                <div>
                                    <x-input-label for="caldav_server_url" :value="__('messages.caldav_server_url')" />
                                    <x-text-input id="caldav_server_url" type="url" class="mt-1 block w-full" placeholder="https://caldav.example.com" />
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        {{ __('messages.caldav_server_url_help') }}
                                    </p>
                                </div>

                                <div>
                                    <x-input-label for="caldav_username" :value="__('messages.caldav_username')" />
                                    <x-text-input id="caldav_username" type="text" class="mt-1 block w-full" autocomplete="off" />
                                </div>

                                <div>
                                    <x-input-label for="caldav_password" :value="__('messages.caldav_password')" />
                                    <x-password-input id="caldav_password" class="mt-1 block w-full" autocomplete="new-password" />
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        {{ __('messages.caldav_password_help') }}
                                    </p>
                                </div>

                                <div>
                                    <x-secondary-button type="button" id="caldav-test-btn">
                                        {{ __('messages.test_connection') }}
                                    </x-secondary-button>
                                </div>

                                <div id="caldav-test-result" class="hidden"></div>

                                <div id="caldav-calendar-select-container" class="hidden">
                                    <x-input-label for="caldav_calendar_url" :value="__('messages.select_calendar')" />
                                    <select id="caldav_calendar_url" data-searchable class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                        <option value="">{{ __('messages.select_a_calendar') }}</option>
                                    </select>
                                </div>

                                <div id="caldav-sync-direction-container" class="hidden">
                                    <x-input-label :value="__('messages.sync_direction')" />
                                    <div class="mt-2 space-y-2">
                                        <label class="flex items-center">
                                            <input type="radio" name="caldav_sync_direction_new" value="to" checked
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.to_caldav') }}</div>
                                            </div>
                                        </label>
                                        <label class="flex items-center">
                                            <input type="radio" name="caldav_sync_direction_new" value="from"
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.from_caldav') }}</div>
                                            </div>
                                        </label>
                                        <label class="flex items-center">
                                            <input type="radio" name="caldav_sync_direction_new" value="both"
                                                   class="border-gray-300 dark:border-gray-700 focus:ring-[var(--brand-blue)] h-4 w-4">
                                            <div class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                                <div class="font-medium">{{ __('messages.bidirectional_sync') }}</div>
                                            </div>
                                        </label>
                                    </div>
                                </div>

                                <div id="caldav-connect-container" class="hidden">
                                    <x-secondary-button type="button" id="caldav-connect-btn">
                                        {{ __('messages.connect') }}
                                    </x-secondary-button>
                                </div>
                            </div>
                            @endif
                        </div>

                        @include('role.partials.calendar-publish-script')

                        @if (! config('app.hosted'))
                        <!-- Tab Content: Auto import -->
                        <x-form-row group="integration" tab="auto-import" :title="__('messages.auto_import_settings')" class="integration-tab" />
                        <div id="integration-tab-auto-import" class="event-subrow-body integration-tab-content" hidden>
                        <div class="mb-6">
                            <p class="event-group-label">{{ __('messages.import_urls') }}</p>
                            {{-- Says both lists were on the page, so removing the last address or city is saved. --}}
                            <input type="hidden" name="import_lists_submitted" value="1">
                            <div id="import-urls-list">
                                <div id="import-url-items">
                                    @php $urls = $role->import_config['urls'] ?? []; @endphp
                                    @foreach(old('import_urls', $urls) as $i => $url)
                                        <div class="mb-4 p-4 border border-gray-200 dark:border-gray-700 rounded-lg">
                                            <div class="mb-4">
                                                <x-input-label for="import_url_{{ $i }}" :value="__('messages.url')" />
                                                <x-text-input name="import_urls[]" type="url" class="mt-1 block w-full" :value="$url" />
                                            </div>
                                            <div class="flex gap-4 items-center">
                                                <button type="button" data-action="remove-parent-item" class="text-red-600 hover:text-red-800 dark:text-red-400 text-sm">
                                                    {{ __('messages.remove') }}
                                                </button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                                <button type="button" data-action="add-import-url" class="text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)]">
                                    + {{ __('messages.add') }}
                                </button>
                            </div>
                            <x-input-error class="mt-2" :messages="$errors->get('import_urls')" />
                        </div>

                        <div class="mb-6">
                            <p class="event-group-label">{{ __('messages.import_cities') }}</p>
                            <div id="import-cities-list">
                                <div id="import-city-items">
                                    @php $cities = $role->import_config['cities'] ?? []; @endphp
                                    @foreach(old('import_cities', $cities) as $i => $city)
                                        <div class="mb-4 p-4 border border-gray-200 dark:border-gray-700 rounded-lg">
                                            <div class="mb-4">
                                                <x-input-label for="import_city_{{ $i }}" :value="__('messages.city')" />
                                                <x-text-input name="import_cities[]" type="text" class="mt-1 block w-full" :value="$city" placeholder="{{ __('messages.placeholder_city') }}" />
                                            </div>
                                            <div class="flex gap-4 items-center">
                                                <button type="button" data-action="remove-parent-item" class="text-red-600 hover:text-red-800 dark:text-red-400 text-sm">
                                                    {{ __('messages.remove') }}
                                                </button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                                <button type="button" data-action="add-import-city" class="text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)]">
                                    + {{ __('messages.add') }}
                                </button>
                            </div>
                            <x-input-error class="mt-2" :messages="$errors->get('import_cities')" />
                        </div>

                        @if ($role->exists)
                        <div class="mb-6">
                            <x-secondary-button id="test-import-btn" type="button">
                                {{ __('messages.test_import') }}
                            </x-secondary-button>
                        </div>
                        @endif
                        </div>
                        <!-- End Tab Content: Auto import -->
                        @endif

                        {{-- Feeds from other sites: the way in to the Feeds tab, which a schedule
                             only shows once it has a feed. Nothing here is saved with the form,
                             so the row holds links and no fields, and its line is written here
                             (the page reloads on save). The names are somebody's own text. --}}
                        @if ($role->exists && $role->subdomain)
                        @php
                            $feedNames = \App\Models\EventFeed::namesFor($role);
                            $feedsAllowed = \App\Models\EventFeed::allowedFor($role);
                            $feedsTabUrl = route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'feeds']);
                            $feedsLine = $feedNames
                                ? implode(', ', array_slice($feedNames, 0, 3)).(count($feedNames) > 3 ? ', ...' : '')
                                : __('messages.none');
                        @endphp
                        <x-form-row group="integration" tab="feeds" :title="__('messages.integration_row_incoming_feeds')" class="integration-tab"
                            :summary="$feedsLine" :muted="! $feedNames" :locked="$feedsAllowed ? null : 'enterprise'" />
                        <div id="integration-tab-feeds" class="event-subrow-body integration-tab-content" hidden>
                            <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">{{ __('messages.feeds_gate_text') }}</p>
                            <div class="flex flex-wrap items-center gap-3">
                                @if ($feedNames)
                                <x-secondary-link :href="$feedsTabUrl">{{ __('messages.feeds_open_tab') }}</x-secondary-link>
                                @elseif ($feedsAllowed)
                                <x-secondary-link :href="route('role.feeds.create', ['subdomain' => $role->subdomain])">{{ __('messages.feeds_add') }}</x-secondary-link>
                                @else
                                <x-secondary-link :href="$feedsTabUrl">{{ __('messages.feeds_see_plan') }}</x-secondary-link>
                                @endif
                            </div>
                        </div>
                        @endif

                        <!-- Tab Content: Advanced -->
                        <x-form-row group="integration" tab="advanced" :title="__('messages.integration_row_feeds')" class="integration-tab" />
                        <div id="integration-tab-advanced" class="event-subrow-body integration-tab-content" hidden>
                            <!-- Calendar Description Template -->
                            <div class="mb-8">
                                <x-input-label for="calendar_description_template" :value="__('messages.calendar_description_template')" />
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 mb-2">{{ __('messages.calendar_description_template_help') }}</p>
                                <x-link href="{{ marketing_url('/docs/creating-schedules#available-variables') }}" target="_blank" class="text-xs">
                                    {{ __('messages.show_available_variables') }}
                                </x-link>
                                <textarea id="calendar_description_template" name="calendar_description_template" rows="4"
                                    class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-md shadow-sm text-sm"
                                    placeholder="{description}">{{ old('calendar_description_template', $role->calendar_description_template) }}</textarea>
                            </div>

                            <hr class="border-gray-200 dark:border-gray-700 mb-6">

                            <!-- Feeds -->
                            <p class="text-sm text-gray-600 dark:text-gray-400 mb-6">
                                {{ __('messages.feeds_description') }}
                            </p>

                            @if ($role->exists && $role->subdomain)
                            <div class="space-y-6">
                                <!-- iCal Feed -->
                                <div>
                                    <x-input-label :value="__('messages.ical_feed')" />
                                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 mb-2">{{ __('messages.ical_feed_description') }}</p>
                                    <div class="flex items-center gap-2">
                                        <x-text-input id="ical_feed_url" type="text" class="block w-full" readonly
                                            value="{{ route('feed.ical', ['subdomain' => $role->subdomain]) }}" />
                                        <button type="button" data-feed="ical_feed_url" class="js-copy-feed-url shrink-0 inline-flex items-center px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 0 1-.75.75H9.75a.75.75 0 0 1-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>

                                <!-- RSS Feed -->
                                <div>
                                    <x-input-label :value="__('messages.rss_feed')" />
                                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 mb-2">{{ __('messages.rss_feed_description') }}</p>
                                    <div class="flex items-center gap-2">
                                        <x-text-input id="rss_feed_url" type="text" class="block w-full" readonly
                                            value="{{ route('feed.rss', ['subdomain' => $role->subdomain]) }}" />
                                        <button type="button" data-feed="rss_feed_url" class="js-copy-feed-url shrink-0 inline-flex items-center px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 0 1-.75.75H9.75a.75.75 0 0 1-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            @else
                            <p class="text-sm text-gray-500 dark:text-gray-400 italic">{{ __('messages.save_schedule_first_for_feeds') }}</p>
                            @endif
                        </div>
                        </div>

                        </div>
                    </div>
                </div>

                {{-- The save bar under the cards' column, not across the tab list too (the 2026-11
                     redesign): sticky at the column's foot on a desktop, fixed to a phone's. --}}
                @include('partials.form-save-bar')
                </div> <!-- End of main content area -->
            </div> <!-- End of grid container -->
    </form>

</x-app-admin-layout>

@include('partials.form-kit-script')
@include('partials.form-save-bar-script', ['tabs' => $shellTabs])
<script src="{{ asset('js/sortable.min.js') }}" {!! nonce_attr() !!}></script>

@if ($role->exists && $galleryMode !== 'locked')
{{-- The Gallery section's editor. This form is not a Vue app, so the editor is an island of its
     own inside the form (#gallery-editor-app), which is how its hidden gallery_images field is
     posted with everything else. --}}
<script {!! nonce_attr() !!}>window.Vue || document.write('<script src="{{ asset('js/vue.global.prod.js') }}" {!! nonce_attr() !!}><\/script>')</script>
@include('partials.gallery-editor')
@php $galleryUploadUrl = route('gallery.upload', ['subdomain' => $role->subdomain]); @endphp
@endif

@php $customFieldRegexPresetsJs = \App\Utils\CustomFieldUtils::regexPresets(); @endphp
{{-- The one data island of the form's script (resources/js/pages/role-edit.js, which the layout
     loads ahead of resources/js/app.js: `page_vite_entries` at the top of this page). Every value
     the server writes into that script is here, in the form it had there, so the module reads
     what the inline code read. A module is deferred, so this runs before it wherever it sits. --}}
<script {!! nonce_attr() !!}>
window.RoleEditConfig = {
    // The AI style and AI details modals' callbacks: the page prints both modals under this test.
    ai: @json((config('services.google.gemini_key') || config('services.openai.api_key')) && !is_demo_mode() && $role->isEnterprise()),
    // The tail: the moved-address map, the gallery editor's island and the main script.
    t: {
        gallery_unsaved_schedule: @json(__('messages.gallery_unsaved_schedule')),
        gallery_finishing: @json(__('messages.gallery_finishing')),
        clear: @json(__('messages.clear')),
        color: @json(__('messages.color')),
        please_enter_urls_or_cities_u: @json(__('messages.please_enter_urls_or_cities'), JSON_UNESCAPED_UNICODE),
        testing_u: @json(__('messages.testing'), JSON_UNESCAPED_UNICODE),
        import_test_error: @json(__("messages.import_test_error")),
        save_role_first_to_test_import_u: @json(__('messages.save_role_first_to_test_import'), JSON_UNESCAPED_UNICODE),
        google_force_resync_save_first_u: @json(__('messages.google_force_resync_save_first'), JSON_UNESCAPED_UNICODE),
        google_force_resync_confirm_u: @json(__('messages.google_force_resync_confirm'), JSON_UNESCAPED_UNICODE),
        syncing_u: @json(__('messages.syncing'), JSON_UNESCAPED_UNICODE),
        sync_error_u: @json(__('messages.sync_error'), JSON_UNESCAPED_UNICODE),
        select_a_calendar_u: @json(__('messages.select_a_calendar'), JSON_UNESCAPED_UNICODE),
        main_calendar_suffix_u: @json(__('messages.main_calendar_suffix'), JSON_UNESCAPED_UNICODE),
        no_calendars_available_u: @json(__('messages.no_calendars_available'), JSON_UNESCAPED_UNICODE),
        error_loading_calendars_u: @json(__('messages.error_loading_calendars'), JSON_UNESCAPED_UNICODE),
        google_calendar_not_connected_u: @json(__('messages.google_calendar_not_connected'), JSON_UNESCAPED_UNICODE),
        access_denied_calendar_u: @json(__('messages.access_denied_calendar'), JSON_UNESCAPED_UNICODE),
        microsoft_calendar_not_connected_u: @json(__('messages.microsoft_calendar_not_connected'), JSON_UNESCAPED_UNICODE),
        access_denied_microsoft_calendar_u: @json(__('messages.access_denied_microsoft_calendar'), JSON_UNESCAPED_UNICODE),
        please_enter_from_address_u: @json(__('messages.please_enter_from_address'), JSON_UNESCAPED_UNICODE),
        invalid_email_address_u: @json(__('messages.invalid_email_address'), JSON_UNESCAPED_UNICODE),
        sending_u: @json(__('messages.sending'), JSON_UNESCAPED_UNICODE),
        send_test_email_u: @json(__('messages.send_test_email'), JSON_UNESCAPED_UNICODE),
        test_email_sent_u: @json(__('messages.test_email_sent'), JSON_UNESCAPED_UNICODE),
        failed_to_send_test_email_u: @json(__('messages.failed_to_send_test_email'), JSON_UNESCAPED_UNICODE),
        test_email_failed: @json(__('messages.test_email_failed')),
        fill_all_fields_u: @json(__('messages.fill_all_fields'), JSON_UNESCAPED_UNICODE),
        caldav_https_required_u: @json(__('messages.caldav_https_required'), JSON_UNESCAPED_UNICODE),
        test_connection_u: @json(__('messages.test_connection'), JSON_UNESCAPED_UNICODE),
        connection_successful_u: @json(__('messages.connection_successful'), JSON_UNESCAPED_UNICODE),
        connection_failed_u: @json(__('messages.connection_failed'), JSON_UNESCAPED_UNICODE),
        no_calendars_found_u: @json(__('messages.no_calendars_found'), JSON_UNESCAPED_UNICODE),
        error_discovering_calendars_u: @json(__('messages.error_discovering_calendars'), JSON_UNESCAPED_UNICODE),
        save_schedule_first_u: @json(__('messages.save_schedule_first'), JSON_UNESCAPED_UNICODE),
        connecting_u: @json(__('messages.connecting'), JSON_UNESCAPED_UNICODE),
        connect_u: @json(__('messages.connect'), JSON_UNESCAPED_UNICODE),
        caldav_settings_saved_u: @json(__('messages.caldav_settings_saved'), JSON_UNESCAPED_UNICODE),
        failed_to_save_settings_u: @json(__('messages.failed_to_save_settings'), JSON_UNESCAPED_UNICODE),
        sync_direction_updated_u: @json(__('messages.sync_direction_updated'), JSON_UNESCAPED_UNICODE),
        confirm_disconnect_caldav_u: @json(__('messages.confirm_disconnect_caldav'), JSON_UNESCAPED_UNICODE),
        disconnecting_u: @json(__('messages.disconnecting'), JSON_UNESCAPED_UNICODE),
        disconnect_u: @json(__('messages.disconnect'), JSON_UNESCAPED_UNICODE),
        failed_to_disconnect_u: @json(__('messages.failed_to_disconnect'), JSON_UNESCAPED_UNICODE),
        eg: @json(__('messages.eg')),
        field_regex_matches: @json(__('messages.field_regex_matches')),
        field_regex_does_not_match: @json(__('messages.field_regex_does_not_match')),
        field_regex_invalid: @json(__('messages.field_regex_invalid')),
        are_you_sure_u: @json(__('messages.are_you_sure'), JSON_UNESCAPED_UNICODE),
        failed_to_delete_image: @json(__('messages.failed_to_delete_image')),
        gold: @json(__('messages.gold')),
        silver: @json(__('messages.silver')),
        bronze: @json(__('messages.bronze')),
        save: @json(__('messages.save')),
        add_sponsor: @json(__('messages.add_sponsor')),
        sponsor_needs_logo_u: @json(__('messages.sponsor_needs_logo'), JSON_UNESCAPED_UNICODE),
        remove_category_in_use_confirm: @json(__('messages.remove_category_in_use_confirm')),
        reset_categories_confirm: @json(__('messages.reset_categories_confirm')),
        verify_u: @json(__('messages.verify'), JSON_UNESCAPED_UNICODE),
        add_link: @json(__('messages.add_link')),
        remove: @json(__('messages.remove')),
        copy: @json(__('messages.copy')),
        edit: @json(__('messages.edit')),
        add: @json(__('messages.add')),
        cancel: @json(__('messages.cancel')),
        short_link_help: @json(__('messages.short_link_help')),
        field_required: @json(__('messages.field_required')),
        social_link_handle_required: @json(__('messages.social_link_handle_required')),
        checking: @json(__('messages.checking')),
        error_occurred: @json(__('messages.error_occurred')),
    },
    galleryOn: @json($role->exists && $galleryMode !== 'locked'),
@if ($role->exists && $galleryMode !== 'locked')
    get uploadUrl() { return @json($galleryUploadUrl); },
    draftToken: @json($galleryState['token']),
    get csrf() { return @json(csrf_token()); },
    get max() { return @json(\App\Utils\GalleryUtils::maxImages()); },
    get maxBytes() { return @json(\App\Utils\GalleryUtils::maxUploadBytes()); },
    get initialImages() { return @json($galleryState['images']); },
    get knownIds() { return @json($galleryState['known']); },
@endif
@if ($role->exists && $role->subdomain)
    get testEmailUrl() { return '{{ route("role.test_email", ["subdomain" => $role->subdomain]) }}'; },
@endif
@if (! ($role->exists && $role->subdomain))
    get testEmailUrl() { return null; },
@endif
@if ($role->exists && $role->subdomain)
    get testFeedbackUrl() { return '{{ route("role.test_feedback_email", ["subdomain" => $role->subdomain]) }}'; },
@endif
@if (! ($role->exists && $role->subdomain))
    get testFeedbackUrl() { return null; },
@endif
@if ($role->exists && $role->subdomain)
    get caldavSubdomain() { return '{{ $role->subdomain }}'; },
@endif
@if (! ($role->exists && $role->subdomain))
    get caldavSubdomain() { return null; },
@endif
    customLabelsOn: @json($role->isPro()),
    get isNewSchedule() { return {{ $role->exists ? 'false' : 'true' }}; },
    get feedbackDisabled() { return {{ $feedbackDisabled ? 'true' : 'false' }}; },
    get feedbackDelayHint() { return @json(__('messages.feedback_delay_hint', ['time' => '__TIME__'])); },
    get subscheduleLineClass() { return `{{ $subscheduleSecondName ? '' : 'no-second' }}`; },
    get nameHtml() { return `{{ __('messages.name') }}`; },
    subscheduleSecondName: @json($subscheduleSecondName),
    get secondNameLabelHtml() { return `{{ $secondNameLabel }}`; },
    get colorHtml() { return `{{ __('messages.color') }}`; },
    get removeHtml() { return `{{ __('messages.remove') }}`; },
    get appHostname() { return '{{ config("services.digitalocean.app_hostname") }}'; },
    get scheduleUrl() { return '{{ $role->exists ? $scheduleUrl : "" }}'; },
    roleExists: @json($role->exists),
@if ($role->exists)
    get testImportUrl() { return '{{ route("role.test_import", ["subdomain" => $role->subdomain]) }}'; },
@endif
    get csrfToken() { return '{{ csrf_token() }}'; },
    get importTestResultsHtml() { return `{{ __("messages.import_test_results") }}`; },
    get consoleOutputHtml() { return `{{ __("messages.console_output") }}`; },
    get closeHtml() { return `{{ __("messages.close") }}`; },
    get urlHtml() { return `{{ __('messages.url') }}`; },
    get searchSchedulesAutocompleteHtml() { return `{{ __('messages.search_schedules_autocomplete') }}`; },
    get currentSubdomain() { return '{{ $role->subdomain ?? '' }}'; },
    get searchSubdomainsUrl() { return '{{ route("role.search-subdomains") }}'; },
    get cityHtml() { return `{{ __('messages.city') }}`; },
    get placeholderCityHtml() { return `{{ __('messages.placeholder_city') }}`; },
    get userCalendarId() { return @json($userCalendarId ?? ''); },
    get forceSyncToGoogleUrl() { return @json($role->exists && $role->subdomain ? route('google.calendar.force_sync_to_google', ['subdomain' => $role->subdomain]) : ''); },
    get googleCalendarsUrl() { return '{{ url('/google-calendar/calendars') }}'; },
    get microsoftCalendarsUrl() { return '{{ url('/microsoft-calendar/calendars') }}'; },
    get userMicrosoftCalendarId() { return @json($userMicrosoftCalendarId ?? ''); },
    get googleSyncUrl() { return '{{ url('/google-calendar/sync/' . $role->subdomain) }}'; },
    get feedbackTestConfirm() { return @json(__('messages.feedback_test_confirm', ['email' => auth()->user()->email])); },
    get emailFailing() { return @json((new \App\Services\Schedules\ScheduleMailServer($role))->isEmailSettingsFailureActive()); },
    get summaryWords() { return @json($summaryWords, JSON_UNESCAPED_UNICODE); },
    get defaultCategoriesSummary() { return @json(__('messages.default_categories_summary', ['count' => '__N__']), JSON_UNESCAPED_UNICODE); },
    get storedSponsorCount() { return {{ (int) ($storedSponsorCount ?? 0) }}; },
    get caldavTestConnectionUrl() { return '{{ url('/caldav/test-connection') }}'; },
    get caldavDiscoverCalendarsUrl() { return '{{ url('/caldav/discover-calendars') }}'; },
    get caldavSettingsUrl() { return '{{ url('/caldav/settings') }}/'; },
    get caldavSyncDirectionUrl() { return '{{ url('/caldav/sync-direction') }}/'; },
    get caldavDisconnectUrl() { return '{{ url('/caldav/disconnect') }}/'; },
    get eventCustomFieldCounter() { return {{ max(array_map(function($key) { return str_starts_with($key, 'new_') ? (int) substr($key, 4) + 1 : 0; }, array_keys($role->event_custom_fields ?? ['_' => 0]))) }}; },
    get usedEventFieldIndices() { return @json(array_values(array_filter(array_map(fn($f) => $f['index'] ?? null, $role->event_custom_fields ?? [])))); },
    get aiPromptExamples() { return @json(array_map(fn($i) => __("messages.ai_prompt_example_$i"), range(1, 20))); },
    get eventFieldRegexPresets() { return @json($customFieldRegexPresetsJs); },
    get fieldNameRaw() { return `{!! __('messages.field_name') !!}`; },
    get fieldTypeRaw() { return `{!! __('messages.field_type') !!}`; },
    get typeStringRaw() { return `{!! __('messages.type_string') !!}`; },
    get typeMultilineStringRaw() { return `{!! __('messages.type_multiline_string') !!}`; },
    get typeSwitchRaw() { return `{!! __('messages.type_switch') !!}`; },
    get typeDateRaw() { return `{!! __('messages.type_date') !!}`; },
    get typeDropdownRaw() { return `{!! __('messages.type_dropdown') !!}`; },
    get typeMultiselectRaw() { return `{!! __('messages.type_multiselect') !!}`; },
    customFieldSecondName: @json($role->language_code !== 'en'),
    get autoTranslatedPlaceholderRaw() { return `{!! __('messages.auto_translated_placeholder') !!}`; },
    get fieldOptionsRaw() { return `{!! __('messages.field_options') !!}`; },
    get optionsPlaceholderRaw() { return `{!! __('messages.options_placeholder') !!}`; },
    get fieldRegexRaw() { return `{!! __('messages.field_regex') !!}`; },
    get fieldRegexPresetRaw() { return `{!! __('messages.field_regex_preset') !!}`; },
    get fieldRegexPlaceholderRaw() { return `{!! __('messages.field_regex_placeholder') !!}`; },
    get fieldRegexHelpRaw() { return `{!! __('messages.field_regex_help') !!}`; },
    get fieldRegexTestRaw() { return `{!! __('messages.field_regex_test') !!}`; },
    get fieldRegexHintRaw() { return `{!! __('messages.field_regex_hint') !!}`; },
    get fieldRegexHintPlaceholderRaw() { return `{!! __('messages.field_regex_hint_placeholder') !!}`; },
    get aiPromptCustomFieldRaw() { return `{!! __('messages.ai_prompt_custom_field') !!}`; },
    get aiPromptCustomFieldHelpRaw() { return `{!! __('messages.ai_prompt_custom_field_help') !!}`; },
    get fieldRequiredRaw() { return `{!! __('messages.field_required') !!}`; },
    get fieldPrivateHelpRaw() { return `{!! __('messages.field_private_help') !!}`; },
    get fieldPrivateRaw() { return `{!! __('messages.field_private') !!}`; },
    get fieldShowOnRequestHelpRaw() { return `{!! __('messages.field_show_on_request_help') !!}`; },
    get fieldShowOnRequestRaw() { return `{!! __('messages.field_show_on_request') !!}`; },
    get fieldShowOnEventHelpHtml() { return `{{ __('messages.field_show_on_event_help') }}`; },
    get fieldShowOnEventHtml() { return `{{ __('messages.field_show_on_event') }}`; },
    get fieldShowAsFilterHtml() { return `{{ __('messages.field_show_as_filter') }}`; },
    get moreOptionsRaw() { return `{!! __('messages.more_options') !!}`; },
    get removeRaw() { return `{!! __('messages.remove') !!}`; },
    get fieldShowAsFilterHelpHtml() { return `{{ __('messages.field_show_as_filter_help') }}`; },
    get fieldShowOnEventSwitchNoteHtml() { return `{{ __('messages.field_show_on_event_switch_note') }}`; },
    get fieldRequestAnswerPublicNoteHtml() { return `{{ __('messages.field_request_answer_public_note') }}`; },
    get fieldFilterPrivateNoteHtml() { return `{{ __('messages.field_filter_private_note') }}`; },
    get eventFieldFilterableTypes() { return @json(\App\Models\Role::FILTERABLE_CUSTOM_FIELD_TYPES); },
@if ($role->isPro())
    get customLabelDefaults() { return @json(collect(\App\View\Schedules\ScheduleLook::getCustomizableLabels())->mapWithKeys(fn($v, $k) => [$k => $k === 'lineup' ? \App\Utils\ScheduleTypeLabel::lineup() : __('messages.' . $k)])); },
    get showEnField() { return {{ ($role->language_code !== 'en') ? 'true' : 'false' }}; },
@endif
    get maxSponsors() { return @json(config('app.max_sponsors')); },
    get maxSponsorsReached() { return @json(__('messages.max_sponsors_reached', ['count' => config('app.max_sponsors')]), JSON_UNESCAPED_UNICODE); },
    get showNameEnField() { return @json($role->language_code !== 'en' || app()->getLocale() !== 'en'); },
    get categorySecondNameLabel() { return @json(__('messages.name').' ('.$role->translationLanguageName().')'); },
    roleHasSubdomain: @json($role->exists && $role->subdomain),
@if ($role->exists && $role->subdomain)
    get updateAllCategoriesUrl() { return '{{ route("role.update_all_categories", ["subdomain" => $role->subdomain]) }}'; },
    get updateAllSlugsUrl() { return '{{ route("role.update_all_slugs", ["subdomain" => $role->subdomain]) }}'; },
@endif
    get phoneSendCodeUrl() { return '{{ $role->exists ? route("role.phone.send_code", ["subdomain" => $role->subdomain]) : "" }}'; },
    get phoneVerifyCodeUrl() { return '{{ $role->exists ? route("role.phone.verify_code", ["subdomain" => $role->subdomain]) : "" }}'; },
    get schedulePathBase() { return @json($schedulePathBase); },
    get linkSlugMax() { return {{ \App\Services\Links\ShortLinks::LINK_SLUG_MAX }}; },
    get previewLinkUrl() { return @json($role->subdomain ? route('role.preview_link', ['subdomain' => $role->subdomain]) : ''); },
    get reservedSlugs() { return @json(\App\Services\Links\ShortLinks::reservedPathSlugs()); },
    get platformSlugs() { return @json(\App\Services\Links\SocialPlatforms::getUniquePlatforms()); },
    get groupSlugs() { return @json($role->groups->pluck('slug')->filter()->map(fn ($s) => strtolower($s))->values()); },
    get shortLinkInvalid() { return @json(__('messages.short_link_invalid', ['slug' => ''])); },
    get shortLinkReserved() { return @json(__('messages.short_link_reserved', ['slug' => ':slug'])); },
    get shortLinkTaken() { return @json(__('messages.short_link_taken', ['slug' => ':slug'])); },
};
</script>


@if ((config('services.google.gemini_key') || config('services.openai.api_key')) && !is_demo_mode() && $role->isEnterprise())
<x-ai-generate-modal
    name="ai-style-generator"
    :title="__('messages.ai_style_generator')"
    :description="__('messages.ai_style_description')"
    :fields="[
        ['key' => 'profile_image', 'label' => __('messages.profile_image'), 'has_value' => (bool)$role->profile_image_url],
        ['key' => 'header_image', 'label' => __('messages.header_image'), 'has_value' => (bool)$role->header_image_url],
        ['key' => 'accent_color', 'label' => __('messages.accent_color'), 'has_value' => strtolower((string) $role->accent_color) !== '#007bff'],
        ['key' => 'font', 'label' => __('messages.font'), 'has_value' => $role->font_family !== 'Roboto'],
        ['key' => 'background_image', 'label' => __('messages.background_image'), 'has_value' => (bool)$role->background_image_url],
    ]"
    endpoint="{{ $role->exists ? url('/'.$role->subdomain.'/generate-style') : url('/generate-style') }}"
    imageEndpoint="{{ $role->exists ? url('/'.$role->subdomain.'/generate-style-image') : url('/generate-style-image') }}"
    :imageElements="['profile_image', 'header_image', 'background_image']"
    :promptEndpoint="$role->exists ? url('/'.$role->subdomain.'/get-style-prompt') : url('/get-style-prompt')"
    successCallback="handleAiStyleResults"
    extraDataCallback="getStyleExtraData"
    checkValuesCallback="getStyleCurrentValues"
    savedInstructions="{{ $role->ai_style_instructions }}"
    saveInstructionsField="ai_style_instructions"
    :errorMessage="__('messages.ai_style_generation_failed')"
    :previewConfig="[
        'profile_image' => ['type' => 'image', 'data_key' => 'profile_image_url', 'aspect' => '1:1'],
        'header_image' => ['type' => 'image', 'data_key' => 'header_image_url', 'aspect' => '16:9'],
        'accent_color' => ['type' => 'color', 'data_key' => 'accent_color'],
        'font' => ['type' => 'font', 'data_key' => 'font_family'],
        'background_image' => ['type' => 'image', 'data_key' => 'background_image_url', 'aspect' => '16:9'],
    ]"
/>
@endif

@if(config('app.hosted'))
<x-upgrade-modal name="upgrade-ai-style" tier="enterprise" :subdomain="$role->subdomain" :learnMoreUrl="marketing_url('/features/ai')">
    {{ __('messages.upgrade_feature_description_ai_style') }}
</x-upgrade-modal>
@endif

@if ((config('services.google.gemini_key') || config('services.openai.api_key')) && !is_demo_mode() && $role->isEnterprise())
<x-ai-generate-modal
    name="ai-schedule-details"
    :title="__('messages.ai_details_generator')"
    :description="__('messages.ai_details_description')"
    :fields="[
        ['key' => 'short_description', 'label' => __('messages.short_description'), 'has_value' => (bool)$role->short_description],
        ['key' => 'description', 'label' => __('messages.description'), 'has_value' => (bool)$role->description],
    ]"
    endpoint="{{ $role->exists ? url('/'.$role->subdomain.'/generate-schedule-details') : url('/generate-schedule-details') }}"
    :promptEndpoint="$role->exists ? url('/'.$role->subdomain.'/get-schedule-details-prompt') : url('/get-schedule-details-prompt')"
    successCallback="handleAiScheduleDetailsResults"
    extraDataCallback="getScheduleDetailsExtraData"
    checkValuesCallback="getScheduleDetailsCurrentValues"
    :showInstructions="true"
    :instructionsLabel="__('messages.ai_additional_instructions')"
    :instructionsPlaceholder="__('messages.ai_additional_instructions_placeholder')"
    savedInstructions="{{ $role->ai_content_instructions }}"
    saveInstructionsField="ai_content_instructions"
    :errorMessage="__('messages.ai_details_generation_failed')"
    :previewConfig="[
        'short_description' => ['type' => 'text', 'data_key' => 'short_description'],
        'description' => ['type' => 'markdown', 'data_key' => 'description'],
    ]"
/>
@endif

@if(config('app.hosted'))
<x-upgrade-modal name="upgrade-ai-details" tier="enterprise" :subdomain="$role->subdomain" :learnMoreUrl="marketing_url('/features/ai')">
    {{ __('messages.upgrade_feature_description_ai_details') }}
</x-upgrade-modal>

<x-upgrade-modal name="upgrade-custom-css" tier="pro" :subdomain="$role->subdomain" :learnMoreUrl="marketing_url('/features/custom-css')">
    {{ __('messages.upgrade_feature_description_custom_css') }}
</x-upgrade-modal>

<x-upgrade-modal name="upgrade-custom-fields" tier="pro" :subdomain="$role->subdomain" :learnMoreUrl="marketing_url('/features/custom-fields')">
    {{ __('messages.upgrade_feature_description_custom_fields') }}
</x-upgrade-modal>

<x-upgrade-modal name="upgrade-custom-domain" tier="enterprise" :subdomain="$role->subdomain" :learnMoreUrl="marketing_url('/features/custom-domain')">
    {{ __('messages.upgrade_feature_description_custom_domain') }}
</x-upgrade-modal>
@endif
