// The two lists of links on the schedule form (links.js says which files share them): what each holds, the hidden field it
// is sent in, its empty line, and the four networks' buttons, which follow the social links.

export var setup = null;
export var linkData = null;
export var guestUrl = '';

export function start(config) {
    setup = config;
    // Link data state (parsed from hidden inputs)
    linkData = {
        youtube_links: JSON.parse(document.getElementById('youtube_links_data').value || '[]'),
        social_links: JSON.parse(document.getElementById('social_links_data').value || '[]'),
        payment_links: JSON.parse(document.getElementById('payment_links_data').value || '[]')
    };
    // Short links hang off this, never the address a home schedule shows at the root.
    guestUrl = setup.schedulePathBase;
}

// Helper: update hidden input and trigger unsaved changes warning
export function updateLinkInput(linkType) {
    var input = document.getElementById(linkType + '_data');
    input.value = JSON.stringify(linkData[linkType]);
    if (window._markFormDirty) window._markFormDirty();
    if (linkType === 'social_links') refreshSocialAsk();
}

// The four networks' buttons under the social links: one for each network the schedule has
// no account on, and the line saying why only while it has none of them. Which network a
// row (or the saved website) is an account on is the server's answer
// (SocialPlatforms::askedAccountPlatform()), carried on the row, so the buttons follow the same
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

// Helper: get tab content div from link type
export function getTabDiv(linkType) {
    var tabKey = linkType === 'youtube_links' ? 'youtube_videos' : linkType;
    return document.getElementById('links-tab-' + tabKey);
}

// Helper: toggle list/empty-state visibility
export function toggleEmptyState(linkType) {
    var tab = getTabDiv(linkType);
    var ul = tab.querySelector('.link-list');
    var empty = tab.querySelector('.link-empty-state');
    var hasItems = linkData[linkType].filter(function(l) { return !!l; }).length > 0;
    ul.style.display = hasItems ? '' : 'none';
    empty.style.display = hasItems ? 'none' : '';
}

export function initRows() {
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
            btn.textContent = hide ? setup.t.link_show_on_page : setup.t.link_hide_from_page;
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

            // Remove from data array. An address can be in a list twice: the one this row stands
            // for goes, by its place among its equals.
            var li = btn.closest('li');
            var place = Array.prototype.filter.call(li.parentElement.children, function(row) {
                return row.dataset.linkUrl === linkUrl;
            }).indexOf(li);
            linkData[linkType] = linkData[linkType].filter(function(l) {
                return l && (l.url !== linkUrl || place-- !== 0);
            });

            // Remove from DOM
            li.remove();

            // Update state
            updateLinkInput(linkType);
            toggleEmptyState(linkType);
        });
    });
}
