// Where the schedule form (role/edit.blade.php) lands: held at its top while everything on it starts, then on the
// setting a link asked for (?settings_tab=, ?integration_tab=, ?focus=).

// Scroll guard: force page to stay at top during all initialization.
var _scrollGuard = function() { window.scrollTo(0, 0); };
export function holdPageAtTop() {
    window.addEventListener('scroll', _scrollGuard);
}

// Final scroll guarantee on window load
export function letPageGoOnLoad() {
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
}

export function openWhatTheAddressAsksFor(emailFailing) {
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
}
