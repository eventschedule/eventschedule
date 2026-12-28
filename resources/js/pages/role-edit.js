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

import { init as initSubSchedules, addGroupField } from './role-edit/sub-schedules.js';
import { init as initCategories } from './role-edit/categories.js';
import { init as initCustomLabels } from './role-edit/custom-labels.js';
import { initTestEmail, initTestFeedback } from './role-edit/test-mail.js';
import { init as initScheduleUrl, toggleSubdomainEdit } from './role-edit/schedule-url.js';
import { init as initImportLists, initSchedulePickers, initTestImportButton } from './role-edit/import-lists.js';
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
import { init as initStylePictures, clearRoleFileInput, clearHeaderFileInput, toggleCustomImageInput, toggleCustomHeaderInput, initLogoWallOrder } from './role-edit/style-pictures.js';
import { init as initStyle, seedLook, updateFontOptions, onChangeBackground, onChangeAuroraPalette, toggleHeaderImageForStyle } from './role-edit/style.js';
import { init as initAiStyle } from './role-edit/ai-style.js';
import { init as initAiDetails } from './role-edit/ai-details.js';
import { init as initLinks } from './role-edit/links.js';
import { init as initSummaries } from './role-edit/summaries.js';
import { init as initSponsors, initSortable as initSponsorsSortable, initLogoPreview as initSponsorLogoPreview } from './role-edit/sponsors.js';
import { init as initCalendars, initMemberSync as initMemberCalendarSync, initCaldav, initSyncButton as initCalendarSyncButton, loadGoogleCalendars, loadMicrosoftCalendars } from './role-edit/calendars.js';
import { init as initCustomFields, initSortable as initCustomFieldsSortable, addEventCustomField, updateEventFieldFilterState } from './role-edit/custom-fields.js';
import { init as initTabs } from './role-edit/tabs.js';
import { init as initFormErrors } from './role-edit/form-errors.js';
import { holdPageAtTop, letPageGoOnLoad, openWhatTheAddressAsksFor } from './role-edit/landing.js';
import { init as initJumps } from './role-edit/jumps.js';
import { init as initListNotes } from './role-edit/list-notes.js';
import { init as initPhoneCheck } from './role-edit/phone-check.js';
import { init as initActions } from './role-edit/actions.js';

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
holdPageAtTop();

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

// The tabs of the form (the list beside it, a phone's headers) and which one opens; then the tabs a save that
// was stopped points at. In this order: the tab a refused save opens has written its address by the time the
// second looks at the page.
document.addEventListener('DOMContentLoaded', function() {
    initTabs();
    initFormErrors();
});

letPageGoOnLoad();

// The rows inside the tabs (partials/form-kit-script opens and closes them): the one the address asks for, the
// links inside the form that lead to one, and two notes that each say how the other's switch stands.
document.addEventListener('DOMContentLoaded', function() {
    openWhatTheAddressAsksFor(RoleEditConfig.emailFailing);
    initJumps();
    initListNotes();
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

    initActions();

    initAddressCheck(RoleEditConfig.addressCheckSetup);

    initTestImportButton();

    initDefaultCategory(RoleEditConfig.defaultCategorySetup);

    initEventSlugs(RoleEditConfig.eventSlugsSetup);

    // Sync events button
    initCalendarSyncButton();

    // Re-render preview when dark mode changes
    watchTheme();

    initPhoneCheck(RoleEditConfig.phoneCheckSetup);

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
