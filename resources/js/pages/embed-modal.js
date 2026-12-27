// The embed dialog's script (resources/views/components/embed-modal.blade.php, included by
// role/show-admin, so on every tab of a schedule's admin pages), moved out of the page's inline
// <script> into the Vite build (lane I, the inline script budget: the stage-A recipe of
// docs/REFACTOR_PLAN.md F1, a verbatim relocation): the address, the code and the preview built
// from the Widget, Layout, Events, Theme and Language pickers, Copy, the ways the dialog closes,
// and the dialog opened by an address ending in #embed (the setup guide's link).
//
// The server wrote eight values into the old inline code (the two addresses, the script's address,
// the branding line, the two frame titles and two sentences); they ride in ONE nonce'd data island
// printed where the script was, window.EmbedModalConfig.
//
// The old script's top-level functions were globals. One of them is called from other scripts:
// openEmbedModal(), by role/show-admin (Embed Schedule, the Followers tab's button) and by
// role/partials/events-imported (behind a typeof guard), each when something is pressed. The
// module hands that one to window at its end. Nothing else on the page reads its names.
//
// Load order: the old script ran while the page was parsed, so its `document.readyState` test
// waited for DOMContentLoaded to open the dialog for #embed. The partial names this module on the
// request (page_vite_entries), so layouts/app loads it in the head ahead of app.js; it runs once
// the page is parsed, before DOMContentLoaded, and the same test now opens the dialog at once,
// ahead of role/show-admin's DOMContentLoaded listener, which works the tabs, the copy and sync
// links and the two buttons that open this dialog, and reads nothing it sets. Its own document
// click listener is still registered before that page's, as it was.

const EmbedModalConfig = window.EmbedModalConfig;

const embedBaseUrl = EmbedModalConfig.embedUrl;
const embedCalendarTitle = EmbedModalConfig.calendarTitle;
const embedScriptUrl = EmbedModalConfig.scriptUrl;
const embedPreviewBaseUrl = EmbedModalConfig.previewUrl;
const embedBrandingLine = EmbedModalConfig.brandingLine;
const embedSubscribeTitle = EmbedModalConfig.subscribeTitle;
// The fallback height for sites that strip the resize listener. Sized for the tallest ordinary
// case, the fields stacked on a phone (measured at 486px), because a frame that is too tall only
// leaves space while one that is too short clips the form. The listener sizes it exactly.
const embedSubscribeHeight = 520;
let embedPreviewLoaded = '';

function selectedEmbedValue(id) {
    const select = document.getElementById(id);

    return select ? select.value : '';
}

// Blank layout and theme mean "leave it off": the schedule's own Default Layout, and each
// visitor's OS preference, stay in charge - the pre-existing behaviour.
function buildEmbedUrl(base) {
    const params = [];

    if (selectedEmbedValue('embed-widget') === 'subscribe') {
        params.push('form=subscribe');
    } else {
        if (selectedEmbedValue('embed-layout')) {
            params.push('layout=' + encodeURIComponent(selectedEmbedValue('embed-layout')));
        }
        if (selectedEmbedValue('embed-events') === 'onsite') {
            params.push('events=onsite');
        }
        // Two switches, off as the code always was: the chips above the events, and the
        // schedule's own background around them (only offered to a schedule that has one).
        ['filters', 'background'].forEach(function (name) {
            const box = document.getElementById('embed-' + name);
            if (box && box.checked) {
                params.push(name + '=true');
            }
        });
    }

    const theme = selectedEmbedValue('embed-theme');
    if (theme) {
        params.push('dark=' + (theme === 'dark' ? 'true' : 'false'));
    }

    const lang = selectedEmbedValue('embed-lang');
    if (lang) {
        params.push('lang=' + encodeURIComponent(lang));
    }

    if (! params.length) {
        return base;
    }

    return base + (base.includes('?') ? '&' : '?') + params.join('&');
}

function buildEmbedSnippet(url) {
    if (selectedEmbedValue('embed-widget') !== 'subscribe') {
        // Showing events on the website: embed.js beside the frame, which opens them over the page
        // and fits the frame to the calendar. The closing tag is split so it cannot end THIS block.
        const onsite = selectedEmbedValue('embed-events') === 'onsite';
        return '<iframe src="' + url + '" title="' + embedCalendarTitle + '" width="100%" height="800" frameborder="0" style="border: none;" allow="clipboard-write; web-share; fullscreen"></iframe>'
            + (onsite ? '\n<script src="' + embedScriptUrl + '" async><' + '/script>' : '')
            + embedBrandingLine;
    }

    // The listener resizes only the frame that sent the message (e.source), and reads only a
    // number. No id: matching on the sender means the form can be pasted twice on one page and
    // both copies still fit. The closing tag is split so it cannot end THIS script block.
    return '<iframe src="' + url + '" title="' + embedSubscribeTitle + '" width="100%" height="' + embedSubscribeHeight + '" frameborder="0" style="border: none;"></iframe>'
        + '\n<script>window.addEventListener("message",function(e){if(!e.data||e.data.type!=="eventschedule:resize"||!(e.data.height>0))return;'
        + 'document.querySelectorAll("iframe").forEach(function(f){if(f.contentWindow===e.source){f.style.height=Math.ceil(e.data.height)+"px";}});});<' + '/script>'
        + embedBrandingLine;
}

function updateEmbedSnippets() {
    const isSubscribe = selectedEmbedValue('embed-widget') === 'subscribe';

    document.querySelectorAll('#embed-modal [data-embed-for]').forEach(function (el) {
        el.hidden = el.getAttribute('data-embed-for') !== (isSubscribe ? 'subscribe' : 'calendar');
    });

    const url = buildEmbedUrl(embedBaseUrl);

    const urlInput = document.getElementById('embed-url');
    if (urlInput) {
        urlInput.value = url;
    }

    const codeTextarea = document.getElementById('iframe-code');
    if (codeTextarea) {
        codeTextarea.value = buildEmbedSnippet(url);
    }

    refreshEmbedPreview();
}

// The preview is deliberately not loaded until the modal is opened, and is reloaded only
// when the URL actually changes so re-opening the modal does not refetch the schedule.
function refreshEmbedPreview() {
    const iframe = document.getElementById('embed-preview-iframe');
    if (! iframe) {
        return;
    }

    const url = buildEmbedUrl(embedPreviewBaseUrl);
    if (embedPreviewLoaded === url) {
        return;
    }

    // The calendar keeps its tall frame in a scrolling box; the signup form is short, so its box
    // fits the frame, which the form itself sizes through the message listener below.
    const box = document.getElementById('embed-preview-box');
    const isSubscribe = selectedEmbedValue('embed-widget') === 'subscribe';
    if (box) {
        box.style.height = isSubscribe ? 'auto' : '300px';
    }
    iframe.style.height = '';
    iframe.setAttribute('height', isSubscribe ? embedSubscribeHeight : 800);

    embedPreviewLoaded = url;
    iframe.src = url;
}

// The preview answers the same resize message the copied snippet listens for. Only while the
// signup form is selected: the iframe's contentWindow survives a src change, so a message the
// form sent just before switching back could otherwise shrink the calendar preview.
window.addEventListener('message', function (e) {
    const iframe = document.getElementById('embed-preview-iframe');
    if (iframe && selectedEmbedValue('embed-widget') === 'subscribe' && e.source === iframe.contentWindow && e.data && e.data.type === 'eventschedule:resize' && e.data.height > 0) {
        iframe.style.height = Math.ceil(e.data.height) + 'px';
    }
});

// widget: optional preset ('calendar' or 'subscribe'), e.g. from the Followers tab.
function openEmbedModal(widget) {
    if (widget) {
        const select = document.getElementById('embed-widget');
        if (select) {
            select.value = widget;
        }
    }

    document.getElementById('embed-modal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';

    // Rebuild everything, not just the preview: browsers restore a <select>'s value across a
    // soft reload, so the picker can already read "list" while the server-rendered URL and
    // snippet still carry no layout. Copying then hands over something the preview disproves.
    updateEmbedSnippets();
}

function closeEmbedModal() {
    document.getElementById('embed-modal').classList.add('hidden');
    document.body.style.overflow = 'auto';

    // Opened by the #embed link (see openEmbedFromHash below): drop the hash, or pressing the
    // same link again changes nothing and so opens nothing.
    if (window.location.hash === '#embed') {
        history.replaceState(null, '', window.location.pathname + window.location.search);
    }
}

// "Add to your website", from the setup guide and from anywhere else that links to #embed on
// this page. Opened on load and on hashchange, never inside a click handler: the dialog closes
// on any click that reaches the document from outside it, so a click that opened it would
// also shut it.
function openEmbedFromHash() {
    if (window.location.hash !== '#embed') {
        return;
    }

    openEmbedModal('calendar');

    // Reached this way it is named for what the person came to do, and the code's button says
    // what it copies rather than showing an icon alone.
    var title = document.querySelector('#modal-title [data-embed-for="calendar"]');
    if (title) {
        title.textContent = EmbedModalConfig.embedTitle;
    }

    var copy = document.getElementById('iframe-code-btn');
    if (copy && ! copy.querySelector('[data-embed-copy-label]')) {
        var label = document.createElement('span');
        label.setAttribute('data-embed-copy-label', '');
        label.className = 'ms-1.5';
        label.textContent = EmbedModalConfig.copyCodeLabel;
        copy.appendChild(label);
    }
}

window.addEventListener('hashchange', openEmbedFromHash);
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', openEmbedFromHash);
} else {
    openEmbedFromHash();
}

function copyEmbedUrl() {
    const urlInput = document.getElementById('embed-url');
    urlInput.select();
    urlInput.setSelectionRange(0, 99999); // For mobile devices
    navigator.clipboard.writeText(urlInput.value).then(() => {
        showCopySuccess('embed-url-btn');
    }).catch(() => {});
}

function copyIframeCode() {
    const codeTextarea = document.getElementById('iframe-code');
    codeTextarea.select();
    codeTextarea.setSelectionRange(0, 99999); // For mobile devices
    navigator.clipboard.writeText(codeTextarea.value).then(() => {
        showCopySuccess('iframe-code-btn');
    }).catch(() => {});
}

function showCopySuccess(buttonId) {
    const button = document.getElementById(buttonId);
    if (button) {
        const originalContent = button.innerHTML;
        button.innerHTML = `
            <svg class="h-4 w-4 text-green-600 dark:text-green-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
            </svg>
        `;
        setTimeout(() => {
            button.innerHTML = originalContent;
        }, 2000);
    }
}

document.addEventListener('click', function(event) {
    // Close buttons
    if (event.target.closest('.js-close-embed-modal')) {
        closeEmbedModal();
        return;
    }
    // Copy buttons
    if (event.target.closest('.js-copy-embed-url')) {
        copyEmbedUrl();
        return;
    }
    if (event.target.closest('.js-copy-iframe-code')) {
        copyIframeCode();
        return;
    }
    // Close modal when clicking outside. Not on a press in the event a preview click opened over
    // the page (embed.js's overlay), which stands above this dialog.
    const modal = document.getElementById('embed-modal');
    if (! modal.classList.contains('hidden') && ! event.target.closest('.relative.transform') && ! event.target.closest('[data-eventschedule-overlay]')) {
        closeEmbedModal();
    }
});

document.addEventListener('change', function(event) {
    if (['embed-layout', 'embed-widget', 'embed-theme', 'embed-lang', 'embed-events', 'embed-filters', 'embed-background'].includes(event.target.id)) {
        updateEmbedSnippets();
    }
});

// Close modal with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape' && ! document.getElementById('embed-modal').classList.contains('hidden')) {
        closeEmbedModal();
    }
});

// Called by other scripts on the page (see the head of this file).
window.openEmbedModal = openEmbedModal;
