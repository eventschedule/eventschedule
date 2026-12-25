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
import { initSwitch as initTranslationSwitch, initGlossary } from './role-edit/translation.js';
import { init as initMergeVenue } from './role-edit/merge-venue.js';
import { init as initGiftCards, initSwitch as initGiftCardSwitch } from './role-edit/gift-cards.js';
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
import { init as initSponsors, initForm as initSponsorForm, initSortable as initSponsorsSortable, initLogoPreview as initSponsorLogoPreview, updateSponsorBackground, editSponsor, cancelEditSponsor, addSponsor, removeSponsor } from './role-edit/sponsors.js';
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
var isNewSchedule = RoleEditConfig.isNewSchedule;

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
    initGiftCardSwitch(byId);

    // Sponsors: the form behind its link (role-edit/sponsors.js).
    initSponsorForm(byId);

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
