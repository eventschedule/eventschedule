// The links inside the schedule form (role/edit.blade.php) that lead to another of its tabs or rows
// ([data-form-jump], the "Email settings" links, the setup guide's "Add your accounts").

export function init() {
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
}
