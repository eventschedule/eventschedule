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

import { init as initSubSchedules, addGroupField, copyGroupUrl, toggleGroupSlugEdit } from './role-edit/sub-schedules.js';
import { init as initCategories } from './role-edit/categories.js';
import { init as initCustomLabels, addCustomLabel, removeCustomLabel } from './role-edit/custom-labels.js';
import { initTestEmail, initTestFeedback } from './role-edit/test-mail.js';
import { init as initScheduleUrl, copyHostname, copyRoleUrl, toggleSubdomainEdit } from './role-edit/schedule-url.js';
import { init as initImportLists, initSchedulePickers, initTestImportButton, closeImportOutput, addImportUrlField, addApprovedSubdomainField, addSourceScheduleField, addImportCityField } from './role-edit/import-lists.js';
import { escapeHtml } from './role-edit/html.js';
import { showCopied } from './role-edit/copied.js';
import { initSwitch as initTranslationSwitch, initGlossary } from './role-edit/translation.js';
import { init as initMergeVenue } from './role-edit/merge-venue.js';
import { init as initGiftCards } from './role-edit/gift-cards.js';
import { init as initPush } from './role-edit/push.js';
import { init as initGallery } from './role-edit/gallery.js';
import { init as initRequests } from './role-edit/requests.js';
import { initSwitch as initFeedbackSwitch, initDelayHint as initFeedbackDelayHint } from './role-edit/feedback.js';
import { init as initBanner } from './role-edit/banner.js';
import { init as initDefaultCategory } from './role-edit/default-category.js';
import { init as initEventSlugs } from './role-edit/event-slugs.js';
import { init as initAddressCheck, onChangeCountry, onValidateClick, viewMap } from './role-edit/address.js';
import { updatePreview, watchTheme } from './role-edit/style-preview.js';
import { init as initStylePictures, clearRoleFileInput, clearHeaderFileInput, previewImage, toggleCustomImageInput, toggleCustomHeaderInput, deleteRoleImage, initLogoWallOrder } from './role-edit/style-pictures.js';
import { init as initStyle, seedLook, updateFontOptions, onChangeBackground, onChangeAuroraPalette, tryAurora, toggleHeaderImageForStyle } from './role-edit/style.js';
import { init as initAiStyle } from './role-edit/ai-style.js';
import { init as initAiDetails } from './role-edit/ai-details.js';
import { init as initLinks } from './role-edit/links.js';
import { init as initSummaries } from './role-edit/summaries.js';
import { init as initSponsors, initSortable as initSponsorsSortable, initLogoPreview as initSponsorLogoPreview, updateSponsorBackground, editSponsor, cancelEditSponsor, addSponsor, removeSponsor } from './role-edit/sponsors.js';
import { init as initCalendars, initMemberSync as initMemberCalendarSync, initCaldav, initSyncButton as initCalendarSyncButton, loadGoogleCalendars, loadMicrosoftCalendars } from './role-edit/calendars.js';
import { init as initCustomFields, initSortable as initCustomFieldsSortable, toggleFieldMore, addEventCustomField, removeEventCustomField, toggleEventFieldOptions, updateEventFieldFilterState, updateEventFieldRegexResult, gotoCustomFieldsTab, applyEventFieldRegexPreset } from './role-edit/custom-fields.js';

const RoleEditConfig = window.RoleEditConfig;

// What the page printed in its head slot, ahead of the form: the Style tab's own script, and the
// DOMContentLoaded handler that seeds its fields and sets up the ones that follow from others.
        initStylePictures(RoleEditConfig.stylePicturesSetup);

        initStyle(RoleEditConfig.styleSetup);

        document.addEventListener('DOMContentLoaded', () => {
            seedLook();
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
            
            initRequests();

            initSchedulePickers();

        });

// Called by name from the page by the browser tests (SharedScriptsJourneyTest): kept on window (L4).
window.onValidateClick = onValidateClick;
window.viewMap = viewMap;

// The scripts that stood in the form's body, in the page's order.

// The translation switch (Details): turning it off asks first, and the target never offers the
// language the schedule is written in.
initTranslationSwitch(RoleEditConfig.translationSetup);

// The glossary row (Details): add and remove terms, and what Save will translate again.
initGlossary(RoleEditConfig.translationSetup);

// Merge venue: the preview asked before the merge (the page prints it for an unclaimed venue with
// candidates).
initMergeVenue(RoleEditConfig.mergeVenueSetup);

// Gift cards (Tickets): the amounts list and the purchase link's Copy (printed on a saved schedule).
initGiftCards(RoleEditConfig.giftCardsSetup);

// Push notifications on this device (printed where OneSignal is set up).
initPush(RoleEditConfig.pushSetup);

initMemberCalendarSync(RoleEditConfig.calendarsSetup);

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
initGallery(RoleEditConfig.gallerySetup);

// The form's main script. It ran where it stood, after the form and the gallery editor; here it
// runs after every inline script and before app.js.
// Scroll guard: force page to stay at top during all initialization.
var _scrollGuard = function() { window.scrollTo(0, 0); };
window.addEventListener('scroll', _scrollGuard);

initFeedbackSwitch(RoleEditConfig.feedbackSetup);

initBanner();

initFeedbackDelayHint(RoleEditConfig.feedbackSetup);

initImportLists(RoleEditConfig.importSetup);

initSubSchedules(RoleEditConfig.subSchedulesSetup);

initScheduleUrl(RoleEditConfig.addressSetup);

initCalendars(RoleEditConfig.calendarsSetup);

// Test email functionality
document.addEventListener('DOMContentLoaded', function() {
    initTestEmail(RoleEditConfig.testMailSetup);
});

// Test feedback email functionality
document.addEventListener('DOMContentLoaded', function() {
    initTestFeedback(RoleEditConfig.testMailSetup);
});

// Section navigation functionality
document.addEventListener('DOMContentLoaded', function() {
    const sectionLinks = document.querySelectorAll('.section-nav-link');
    const sections = document.querySelectorAll('.section-content');
    const mobileHeaders = document.querySelectorAll('.mobile-section-header');

    // The tabs the save bar names after "Check: ...", as it was last told.
    let pointedAt = [];
    function pointAt(sectionIds) {
        pointedAt = sectionIds;
        document.dispatchEvent(new CustomEvent('formkit:errors', { detail: { sections: sectionIds } }));
    }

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
            pointAt(errorTabs);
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

        // The fields that are in the way of a save, in the page's order.
        //
        // Only the fields of the form's own tabs are checked. The form also wraps things that are
        // not fields of it (the Add Link dialog's address box, the box a sponsor's link is typed
        // in before it is added): a leftover value there used to fail the check with nothing to
        // show, so Save did nothing and said nothing. A control with no name is never sent, so it
        // is never checked.
        // And a field in a closed row, behind the address editor or in a block that is folded
        // away (the gift card settings while gift cards are off) cannot take focus or show its
        // message, which had the same result: whatever holds it is opened first (FormKit.reveal).
        function fieldsInTheWay() {
            return Array.from(form.querySelectorAll('input, select, textarea')).filter(function(field) {
                return field.name && field.closest('.section-content') && field.willValidate && ! field.validity.valid;
            });
        }

        // Form submit handler - check validity before submission.
        form.addEventListener('submit', function(e) {
            const invalidFields = fieldsInTheWay();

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
                pointAt(invalidTabs);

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
                pointAt([]);
                document.dispatchEvent(new CustomEvent('formkit:saving', { detail: { saving: true } }));
            }
        });

        // A tab that is pointed at is let go once nothing in it is in the way of a save: its mark, and its name in
        // the bar. Asked of every field of the tab and not of its required ones alone, or an address put right
        // left its tab marked, and "Check: ..." in the bar, for as long as the page was open. A message of the
        // server's is let go by the next change in its tab, as on the event form; what the page writes in its
        // own fields as it starts is no such change. A required field that is emptied points at its tab at once.
        const letGo = function(e) {
            const section = e.target.closest ? e.target.closest('.section-content') : null;
            if (! section || ! window.FormKit.isArmed()) return;
            if (e.target.required && ! e.target.checkValidity()) return;
            const marked = document.querySelector(`.section-nav-link.validation-error[data-section="${section.id}"]`);
            if (! marked && ! pointedAt.includes(section.id)) return;
            if (fieldsInTheWay().some(field => section.contains(field))) return;
            clearSectionErrorById(section.id);
            if (pointedAt.includes(section.id)) {
                pointAt(pointedAt.filter(id => id !== section.id));
            }
        };
        form.addEventListener('input', letGo);
        form.addEventListener('change', letGo);
    }
});

// Final scroll guarantee on window load
window.addEventListener('load', function() {
    window.scrollTo(0, 0);
    requestAnimationFrame(function() {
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
    initSummaries(RoleEditConfig.summariesSetup);
});

initCaldav(RoleEditConfig.calendarsSetup);

initCustomFields(RoleEditConfig.customFieldsSetup);

if (RoleEditConfig.customLabelsOn) {
    initCustomLabels(RoleEditConfig.customLabelsSetup);
}

initSponsors(RoleEditConfig.sponsorsSetup);

// ============================================================
// Event delegation and addEventListener bindings
// (replaces all inline event handlers)
// ============================================================
document.addEventListener('DOMContentLoaded', function() {

    // --- Initialize SortableJS for custom fields ---
    initCustomFieldsSortable();

    // --- Categories editor: blank-row Add, in-use confirm Remove, Reset to defaults ---
    // Sort happens only server-side on save; we never reorder while editing.
    initCategories(RoleEditConfig.categoriesSetup);

    // --- Initialize SortableJS for sponsor logos ---
    initSponsorsSortable();

    // --- Initialize SortableJS for the logo wall order list ---
    initLogoWallOrder();

    // --- Sponsor logo preview ---
    initSponsorLogoPreview();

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

    // --- Specific element listeners ---

    initAddressCheck(RoleEditConfig.addressCheckSetup);

    initTestImportButton();

    initDefaultCategory(RoleEditConfig.defaultCategorySetup);

    initEventSlugs(RoleEditConfig.eventSlugsSetup);

    // Sync events button
    initCalendarSyncButton();

    // Re-render preview when dark mode changes
    watchTheme();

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
        // Enter in the box asks about the code typed in it, and does not send the whole form.
        document.getElementById('role-phone-verification-code').addEventListener('keydown', function(e) {
            if (e.key !== 'Enter' || e.isComposing) return;
            e.preventDefault();
            roleVerifyCodeBtn.click();
        });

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
    initLinks(RoleEditConfig.linksSetup);
});


// Names other code reads off the window (L4): they were globals of the inline script. The calendar
// publish switch's script (role/partials/calendar-publish-script) reloads a provider's calendar
// list, and the browser tests call addGroupField(), toggleSubdomainEdit() and addEventCustomField()
// and wait on updateEventFieldFilterState. The Style tab's picture walls (StylePictureWall.vue) take back
// a picture that is not saved yet with clearHeaderFileInput() and clearRoleFileInput().
window.clearHeaderFileInput = clearHeaderFileInput;
window.clearRoleFileInput = clearRoleFileInput;
window.loadGoogleCalendars = loadGoogleCalendars;
window.loadMicrosoftCalendars = loadMicrosoftCalendars;
window.addGroupField = addGroupField;
window.updateEventFieldFilterState = updateEventFieldFilterState;
window.toggleSubdomainEdit = toggleSubdomainEdit;
window.addEventCustomField = addEventCustomField;

// The two AI modals' callbacks (the page prints the modals only where AI is on).
if (RoleEditConfig.ai) {
    initAiStyle();
    initAiDetails();
}
