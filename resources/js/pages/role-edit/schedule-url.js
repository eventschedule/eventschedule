// The schedule form's address (Settings, role/edit.blade.php): its Copy button, Edit and Cancel
// folding the address editor, the editor's parts for the domain mode and the domain typed (hosted
// draws the mode buttons, a direct domain the hostname's Copy), and the calendar feed addresses'
// Copy buttons (Integrations). The form's one click handler calls copyRoleUrl(), copyHostname() and
// toggleSubdomainEdit() by the buttons' data-action, and so do the form's error routes;
// window.toggleSubdomainEdit stays for the browser tests.
//
// What it starts from is App\View\Schedules\AddressEditor's (`addressSetup` in the island): the
// address Copy hands out and the hostname. Nothing here runs when the module is loaded.

var setup = null;

// Called by the entry where this code stood: the feed buttons' click (heard in the capture phase, as
// it was) and the editor's first draw, in that order.
export function init(config) {
    setup = config;

    // CSP-safe delegation for the feed-url copy buttons (replaces inline onclick).
    document.addEventListener('click', function (e) {
        if (! e.target.closest) return;
        var feedBtn = e.target.closest('.js-copy-feed-url');
        if (feedBtn) copyFeedUrl(feedBtn.getAttribute('data-feed'), feedBtn);
    }, true);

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
}

export function copyFeedUrl(inputId, button) {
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

export function copyHostname(button) {
    const hostname = setup.appHostname;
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

export function copyRoleUrl(button) {
    const url = setup.scheduleUrl;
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
export function syncDomainEditor() {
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

export function toggleSubdomainEdit() {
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
