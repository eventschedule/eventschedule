// The sales page's script (resources/views/ticket/sales.blade.php: the tabs and the phone's
// dropdown, the Waitlist and Feedback panes fetched the first time their tab is pressed, sorting,
// paging and filtering the lists, the order menu, the refund dialog, resending a ticket or a
// feedback request, the gift card actions), moved out of the page's inline <script> into the Vite
// build (lane I, the inline script budget: the stage-A recipe of docs/REFACTOR_PLAN.md F1, a
// verbatim relocation). Plain DOM.
//
// What the server wrote into the old inline code (the sort the list was drawn in, six addresses,
// two of them with an `:id` to fill, four address stems, the page's token and thirteen sentences)
// is ONE nonce'd data island printed where the script was, window.SalesConfig, read where it was
// read.
//
// The server also LEFT OUT parts of the old script: the tabs' code unless the page has tabs, and
// inside it the gift card actions, the Waitlist and the Feedback parts unless the page has those
// tabs. Those Blade conditions are the island's four flags now, and they keep exactly what ran at
// start-up (a listener added, a tab opened by the address) where it ran. The functions those
// parts declared (setActiveTab, paintSalesTabs, loadWaitlist, bindWaitlistPagination,
// handleWaitlistRemove, loadFeedback, bindFeedbackPagination, resendFeedbackEmail) are declared
// here unconditionally, at the top level, because code outside the parts calls them (the sort
// handler, the row actions): in a module a function declared inside an `if` belongs to that
// block alone. Declared and never called is what they are on a page without the tab: every call
// is reached only from an element that tab draws (a Waitlist pane exists only with its tab, and
// the page has tabs whenever it has a Waitlist or a Feedback tab). The `typeof
// handleWaitlistRemove` guard in the row actions is kept as it was; it now always passes, and its
// button is only ever drawn inside the Waitlist pane.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed, still before DOMContentLoaded. The
// inline script ran during parsing, ahead of the scripts after it at the foot of the layout; those
// only add click and keydown listeners of their own on the document (a modal's close button,
// Cancel links, the lightbox) and stop no event, so the order the listeners are added in changes
// nothing. Its names (the sort state, the refund dialog's state, timeoutId, filterInput,
// clearButton and the functions) were names of the page's shared script scope, read by nothing
// else on the page, and are the module's own.

const SalesConfig = window.SalesConfig;

var salesSortBy = SalesConfig.sortBy;
var salesSortDir = SalesConfig.sortDir;
var waitlistSortBy = '';
var waitlistSortDir = 'desc';
var feedbackSortBy = '';
var feedbackSortDir = 'desc';

if (SalesConfig.hasTabs) {
// The tabs. A tab is a button that shows its pane (id "tab-x" shows "x-panel"); the phone's
// dropdown presses the same buttons, so there is one way in.
var salesTabsWrap = document.getElementById('sales-tabs');
var salesTabSelect = document.getElementById('sales-tab-select');
}

function paintSalesTabs() {
    var strip = salesTabsWrap.querySelector('.ap-tabs');
    var start = Math.abs(strip.scrollLeft);
    salesTabsWrap.classList.toggle('more-before', start > 4);
    salesTabsWrap.classList.toggle('more-after', start + strip.clientWidth < strip.scrollWidth - 4);
}

function setActiveTab(activeId) {
    document.querySelectorAll('.sales-tab').forEach(function(tab) {
        var active = tab.id === activeId;
        tab.setAttribute('aria-selected', active ? 'true' : 'false');
        var panel = document.getElementById(tab.getAttribute('aria-controls'));
        if (panel) {
            panel.hidden = ! active;
        }
        if (active) {
            var strip = salesTabsWrap.querySelector('.ap-tabs');
            strip.scrollLeft = tab.offsetLeft - (strip.clientWidth - tab.offsetWidth) / 2;
        }
    });
    salesTabSelect.value = activeId;
    paintSalesTabs();
}

if (SalesConfig.hasTabs) {
document.querySelectorAll('.sales-tab').forEach(function(tab) {
    tab.addEventListener('click', function() {
        setActiveTab(tab.id);
    });
});

salesTabSelect.addEventListener('change', function() {
    var tab = document.getElementById(salesTabSelect.value);
    if (tab) {
        tab.click();
    }
});

salesTabsWrap.querySelector('.ap-tabs').addEventListener('scroll', paintSalesTabs, { passive: true });
window.addEventListener('resize', paintSalesTabs);
window.addEventListener('load', paintSalesTabs);

if (SalesConfig.giftCardActions) {
// Gift card owner actions (mark paid / cancel / refund / resend email)
document.addEventListener('click', function(e) {
    var actionButton = e.target.closest('[data-gift-card-action], [data-gift-card-resend]');
    if (!actionButton) return;

    var confirmMessage = actionButton.getAttribute('data-confirm-message');
    if (confirmMessage && !window.confirm(confirmMessage)) {
        return;
    }

    var giftCardId = actionButton.getAttribute('data-gift-card-id');
    var isResend = actionButton.hasAttribute('data-gift-card-resend');
    var url = isResend
        ? SalesConfig.giftCardResendUrl.replace(':id', giftCardId)
        : SalesConfig.giftCardActionUrl.replace(':id', giftCardId);

    actionButton.disabled = true;

    fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': SalesConfig.csrf,
            'Accept': 'application/json',
        },
        body: JSON.stringify(isResend ? {} : { action: actionButton.getAttribute('data-gift-card-action') }),
    })
    .then(function(response) { return response.json().then(function(data) { return { ok: response.ok, data: data }; }); })
    .then(function(result) {
        if (!result.ok) {
            alert(result.data.error || SalesConfig.t.error);
            actionButton.disabled = false;
            return;
        }
        if (isResend) {
            actionButton.textContent = SalesConfig.t.sent;
        } else {
            window.location.href = SalesConfig.giftCardsTabUrl;
        }
    })
    .catch(function() {
        alert(SalesConfig.t.error);
        actionButton.disabled = false;
    });
});
}

if (SalesConfig.hasWaitlist) {
document.getElementById('tab-waitlist').addEventListener('click', function() {
    if (!document.getElementById('waitlist-panel').dataset.loaded) {
        loadWaitlist();
        document.getElementById('waitlist-panel').dataset.loaded = '1';
    }
});
}
}

function loadWaitlist(url) {
    var fetchUrl = url || SalesConfig.waitlistUrl;
    var u = new URL(fetchUrl, window.location.origin);
    if (waitlistSortBy) {
        u.searchParams.set('sort_by', waitlistSortBy);
        u.searchParams.set('sort_dir', waitlistSortDir);
    }
    if (document.getElementById('include-past-waitlist').checked) {
        u.searchParams.set('include_past', '1');
    }
    fetchUrl = u.toString();
    fetch(fetchUrl, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(response => {
        if (!response.ok) throw new Error('Request failed');
        return response.text();
    })
    .then(html => {
        document.getElementById('waitlist-table').innerHTML = html;
        bindWaitlistPagination();
    })
    .catch(function() {
        document.getElementById('waitlist-table').innerHTML = salesLoadError;
    });
}

function bindWaitlistPagination() {
    document.querySelectorAll('#waitlist-table nav[role="navigation"] a').forEach(function(link) {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            loadWaitlist(this.href);
        });
    });
}

if (SalesConfig.hasTabs && SalesConfig.hasWaitlist) {
document.getElementById('include-past-waitlist').addEventListener('change', function() {
    loadWaitlist();
});
}

function handleWaitlistRemove(entryId) {
    if (!confirm(SalesConfig.t.areYouSure)) return;

    fetch(`${SalesConfig.waitlistRemoveUrl}/${entryId}`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => {
        if (!response.ok) throw new Error('Request failed');
        return response.json();
    })
    .then(data => {
        if (data.success) {
            loadWaitlist();
            Toastify({
                text: SalesConfig.t.waitlistRemoved,
                duration: 3000,
                position: 'center',
                stopOnFocus: true,
                style: { background: 'var(--toast-done)' }
            }).showToast();
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert(SalesConfig.t.anErrorOccurred);
    });
}

if (SalesConfig.hasTabs && SalesConfig.hasPro) {
document.getElementById('tab-feedback').addEventListener('click', function() {
    if (!document.getElementById('feedback-panel').dataset.loaded) {
        loadFeedback();
        document.getElementById('feedback-panel').dataset.loaded = '1';
    }
});
}

function loadFeedback(url) {
    var fetchUrl = url || SalesConfig.feedbackUrl;
    if (feedbackSortBy) {
        var u = new URL(fetchUrl, window.location.origin);
        u.searchParams.set('sort_by', feedbackSortBy);
        u.searchParams.set('sort_dir', feedbackSortDir);
        fetchUrl = u.toString();
    }
    fetch(fetchUrl, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(response => {
        if (!response.ok) throw new Error('Request failed');
        return response.text();
    })
    .then(html => {
        document.getElementById('feedback-table').innerHTML = html;
        bindFeedbackPagination();
    })
    .catch(error => {
        document.getElementById('feedback-table').innerHTML = salesLoadError;
    });
}

function bindFeedbackPagination() {
    document.querySelectorAll('#feedback-table nav[role="navigation"] a').forEach(function(link) {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            var url = new URL(this.href);
            url.searchParams.set('tab', 'feedback');
            loadFeedback(url.toString());
        });
    });
}

function resendFeedbackEmail(saleId, btn) {
    if (btn) {
        btn.disabled = true;
    }
    fetch(`${SalesConfig.resendFeedbackUrl}/${saleId}`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => {
        if (!response.ok && response.status !== 422) throw new Error('Request failed');
        return response.json();
    })
    .then(data => {
        Toastify({
            text: data.error || data.message || SalesConfig.t.emailSent,
            duration: 3000,
            position: 'center',
            stopOnFocus: true,
            style: { background: data.error ? 'var(--toast-error)' : 'var(--toast-done)' }
        }).showToast();
    })
    .catch(error => {
        console.error('Error:', error);
        Toastify({
            text: SalesConfig.t.emailFailed,
            duration: 3000,
            position: 'center',
            stopOnFocus: true,
            style: { background: 'var(--toast-error)' }
        }).showToast();
    })
    .finally(() => {
        if (btn) {
            btn.disabled = false;
        }
    });
}

if (SalesConfig.hasTabs && SalesConfig.hasPro) {
document.addEventListener('click', function(e) {
    var btn = e.target.closest('[data-resend-feedback]');
    if (!btn) return;
    e.preventDefault();
    resendFeedbackEmail(btn.getAttribute('data-resend-feedback'), btn);
});
}

if (SalesConfig.hasTabs) {
// What a pane says when its list could not be fetched.
var salesLoadError = '<div class="ap-card rounded-xl"><div class="page-empty is-compact"><h3>' + SalesConfig.t.loadError + '</h3></div></div>';

// Open the tab the address names (?tab=feedback), which is how the emails and the redirects
// after an action arrive here.
var tabFromUrl = document.getElementById('tab-' + (new URLSearchParams(window.location.search).get('tab') || ''));
if (tabFromUrl && tabFromUrl.classList.contains('sales-tab')) {
    tabFromUrl.click();
} else {
    paintSalesTabs();
}
}

document.addEventListener('click', function(e) {
    var header = e.target.closest('[data-sort]');
    if (!header) return;

    var panel = header.closest('[id$="-panel"], [id$="-table"]');
    if (!panel) return;
    var panelId = panel.id;

    var sortCol = header.getAttribute('data-sort');

    if (panelId === 'sales-panel' || panelId === 'sales-table') {
        salesSortDir = (salesSortBy === sortCol && salesSortDir === 'asc') ? 'desc' : 'asc';
        salesSortBy = sortCol;
        updateResults(document.getElementById('filter').value);
    } else if (panelId === 'waitlist-panel' || panelId === 'waitlist-table') {
        waitlistSortDir = (waitlistSortBy === sortCol && waitlistSortDir === 'asc') ? 'desc' : 'asc';
        waitlistSortBy = sortCol;
        loadWaitlist();
    } else if (panelId === 'feedback-panel' || panelId === 'feedback-table') {
        feedbackSortDir = (feedbackSortBy === sortCol && feedbackSortDir === 'asc') ? 'desc' : 'asc';
        feedbackSortBy = sortCol;
        loadFeedback();
    }
});

let timeoutId;
const filterInput = document.getElementById('filter');
const clearButton = document.getElementById('clear-filter');

// Export sales CSV.
// Wrapped in the SAME condition as the button itself (the row of filters above): without this, a
// free user hits a null dereference here and every listener registered below - the filter, the
// clear button, the include-past toggle, updateResults() - is never reached. Same pattern the
// Subscriptions and Gift Cards tab listeners already use.
if (SalesConfig.hasPro) {
document.getElementById('export-sales').addEventListener('click', function(e) {
    e.preventDefault();
    const filter = document.getElementById('filter').value;
    var exportUrl = SalesConfig.exportUrl;
    var params = [];
    if (filter) params.push('filter=' + encodeURIComponent(filter));
    if (document.getElementById('include-past-sales').checked) params.push('include_past=1');
    if (params.length) exportUrl += '?' + params.join('&');
    window.location.href = exportUrl;
});
}

// Show/hide clear button based on input content
filterInput.addEventListener('input', function(e) {
    clearTimeout(timeoutId);
    clearButton.hidden = ! e.target.value;

    timeoutId = setTimeout(() => {
        updateResults(e.target.value);
    }, 500);
});

// Clear input and trigger search immediately
clearButton.addEventListener('click', function() {
    filterInput.value = '';
    clearButton.hidden = true;
    updateResults(''); // Call directly without timeout
    filterInput.focus();
});

// Show clear button if filter has a value on initial load
clearButton.hidden = ! filterInput.value;

// Toggle past events for sales
document.getElementById('include-past-sales').addEventListener('change', function() {
    updateResults(filterInput.value);
});

function updateResults(value) {
    var url = window.location.pathname + '?filter=' + encodeURIComponent(value);
    if (salesSortBy) {
        url += '&sort_by=' + encodeURIComponent(salesSortBy) + '&sort_dir=' + encodeURIComponent(salesSortDir);
    }
    if (document.getElementById('include-past-sales').checked) {
        url += '&include_past=1';
    }
    fetch(url, {
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => {
        if (!response.ok) throw new Error('Request failed');
        return response.text();
    })
    .then(html => {
        const salesTable = document.getElementById('sales-table');
        if (!salesTable) {
            return;
        }
        // The answer holds the rows and the pager; the rows go in the card, the pager under it.
        const answer = document.createElement('div');
        answer.innerHTML = html;
        const pager = answer.querySelector('[data-sales-pager]');
        const pagerSlot = document.getElementById('sales-pager');
        if (pagerSlot) {
            pagerSlot.innerHTML = '';
            if (pager) {
                pagerSlot.appendChild(pager);
            }
        } else if (pager) {
            pager.remove();
        }
        salesTable.innerHTML = '';
        while (answer.firstChild) {
            salesTable.appendChild(answer.firstChild);
        }
    });
}

function handleAction(saleId, action, refundAmount, idempotencyKey) {
    // The refund dialog has already confirmed, and asked for more than a yes/no.
    if (idempotencyKey === undefined && !confirm(SalesConfig.t.areYouSure)) {
        return;
    }

    const payload = { action: action };
    if (refundAmount !== undefined && refundAmount !== null && refundAmount !== '') {
        payload.refund_amount = refundAmount;
    }
    // Sent so a resubmission of THIS request settles once. Without it the server mints a fresh key
    // per attempt, which cannot deduplicate anything and lets a double-click refund twice.
    if (idempotencyKey) {
        payload.idempotency_key = idempotencyKey;
    }

    fetch(`${SalesConfig.actionUrl}/${saleId}`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify(payload)
    })
    .then(async response => {
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(data.error || 'HTTP ' + response.status);
        }
        return data;
    })
    .then(data => {
        if (data.error) {
            alert(data.error);
        } else {
            // Refresh the table
            updateResults(document.getElementById('filter').value);

            // The server's own message wins where it sends one: only it knows whether a refund
            // moved money in full, in part, or merely changed a status on a rail that never held
            // any. Guessing from the action alone is what made "Successfully refunded ticket"
            // appear for years while nothing was refunded.
            var message = data.message || '';
            if (message) {
                // already decided
            } else if (action === 'mark_paid') {
                message = SalesConfig.t.markPaidSuccess;
            } else if (action === 'refund') {
                message = SalesConfig.t.refundSuccess;
            } else if (action === 'cancel') {
                message = SalesConfig.t.cancelSuccess;
            } else if (action === 'delete') {
                message = SalesConfig.t.deleteSuccess;
            }

            if (message) {
                Toastify({
                    text: message,
                    duration: 3000,
                    position: 'center',
                    stopOnFocus: true,
                    style: {
                        background: 'var(--toast-done)',
                    }
                }).showToast();
            }
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert(error.message || SalesConfig.t.anErrorOccurred);
    });
}

// A row that opens: the people a purchase named, what the buyer answered, a pass's visits, a
// gift card's history. The button names its rows (data-toggle-row="key", or data-sale-id on an
// order) and they carry the class detail-row-<key>.
document.addEventListener('click', function(e) {
    var button = e.target.closest('[data-toggle-row]');
    if (!button) return;

    var key = button.getAttribute('data-toggle-row') || button.getAttribute('data-sale-id');
    var open = button.getAttribute('aria-expanded') !== 'true';
    document.querySelectorAll('.detail-row-' + key).forEach(function(row) {
        row.classList.toggle('hidden', ! open);
    });
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
});

// The menu at the end of an order's row. The layout owns the menu itself (onPopUpClick places it
// under its button, keeps it on the screen and closes it on Escape or a click elsewhere); this
// only says which button was pressed, and then does what the chosen entry asks. Heard on the way
// DOWN and stopped there: the layout closes every menu on a click that reaches the document, so
// a click that got that far would close this one and then open it again.
document.addEventListener('click', function(e) {
    if (! e.target.closest) return;
    var toggle = e.target.closest('[data-popup-toggle]');
    if (! toggle) return;

    // One menu at a time: opening this one closes whichever was open.
    var menu = document.getElementById(toggle.getAttribute('data-popup-toggle'));
    if (menu && menu.classList.contains('hidden')) {
        hidePopUp();
    }

    onPopUpClick(toggle.getAttribute('data-popup-toggle'), {
        currentTarget: toggle,
        stopPropagation: function() { e.stopPropagation(); }
    });

    var resendId = toggle.getAttribute('data-resend-email');
    if (resendId) {
        resendEmail(resendId);
    }

    var saleAction = toggle.getAttribute('data-sale-action');
    if (saleAction) {
        var saleId = toggle.getAttribute('data-sale-id');

        // Only a gateway-backed refund asks for an amount. A status-only "mark as refunded" and
        // every other action keep the plain confirm they have always had.
        if (saleAction === 'refund' && toggle.getAttribute('data-refund-remaining')) {
            openRefundDialog(
                saleId,
                toggle.getAttribute('data-refund-remaining'),
                toggle.getAttribute('data-refund-remaining-formatted'),
                toggle.getAttribute('data-refund-decimals')
            );
        } else {
            handleAction(saleId, saleAction);
        }
    }
}, true);

var refundDialogSaleId = null;
var refundDialogMax = 0;
var refundDialogDecimals = 2;
var refundDialogKey = null;

function newIdempotencyKey() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
        return window.crypto.randomUUID();
    }

    return 'k' + Date.now() + Math.random().toString(36).slice(2);
}

// Half a minor unit of this sale's currency: 0.005 where cents exist, 0.5 for JPY. The server
// measures with the same figure, so "everything" means the same thing on both sides.
function refundDialogTolerance() {
    return 0.5 / Math.pow(10, refundDialogDecimals);
}

function openRefundDialog(saleId, remaining, remainingFormatted, decimals) {
    refundDialogSaleId = saleId;
    refundDialogMax = parseFloat(remaining);
    refundDialogDecimals = (decimals === undefined || decimals === null) ? 2 : parseInt(decimals, 10);
    // One key per opening of the dialog, so every submission of THIS refund carries the same one.
    refundDialogKey = newIdempotencyKey();

    var dialog = document.getElementById('refund-dialog');
    var amount = document.getElementById('refund-dialog-amount');

    document.getElementById('refund-dialog-remaining').textContent = remainingFormatted || remaining;
    document.getElementById('refund-dialog-error').style.display = 'none';
    document.getElementById('refund-dialog-confirm').disabled = false;

    // Defaults to the whole remaining balance, so the common case is one click and the partial
    // case is an edit rather than a calculation. Rounded to the currency's own precision: the
    // remainder can carry a third decimal, and a JPY sale has none at all.
    amount.value = refundDialogMax.toFixed(refundDialogDecimals);
    amount.step = refundDialogDecimals === 0 ? '1' : (1 / Math.pow(10, refundDialogDecimals)).toFixed(refundDialogDecimals);
    amount.max = refundDialogMax;

    dialog.style.display = 'flex';
    amount.focus();
    amount.select();
}

function closeRefundDialog() {
    document.getElementById('refund-dialog').style.display = 'none';
    refundDialogSaleId = null;
}

document.addEventListener('click', function (e) {
    if (e.target.closest('[data-refund-dismiss]')) {
        closeRefundDialog();
    }
});

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && refundDialogSaleId) {
        closeRefundDialog();
    }
});

document.getElementById('refund-dialog-confirm').addEventListener('click', function () {
    var amount = parseFloat(document.getElementById('refund-dialog-amount').value);
    var error = document.getElementById('refund-dialog-error');
    var tolerance = refundDialogTolerance();

    // Checked here only to save a round trip; SaleRefundService re-asserts the ceiling under the
    // sale's lock, which is the check that actually counts.
    if (!(amount > 0) || amount - refundDialogMax > tolerance) {
        error.textContent = SalesConfig.t.refundAmountInvalid;
        error.style.display = 'block';
        return;
    }

    // Refunding the whole remainder sends NO amount, so the gateway gives back exactly what it
    // holds. The figure above is rounded to the currency's precision while the balance is stored
    // to three decimals, so naming it would leave a fraction behind and the sale would never
    // reach `refunded`.
    var isFullRemainder = Math.abs(amount - refundDialogMax) <= tolerance;

    // Guards the double-click. The key below makes a resubmission safe even if this does not fire.
    this.disabled = true;

    var saleId = refundDialogSaleId;
    var key = refundDialogKey;
    closeRefundDialog();
    handleAction(saleId, 'refund', isFullRemainder ? undefined : amount, key);
});

function resendEmail(saleId) {
    fetch(`${SalesConfig.resendEmailUrl}/${saleId}`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => {
        // A 422 carries the reason (this install sends no mail), shown as resendFeedbackEmail() shows it.
        if (!response.ok && response.status !== 422) throw new Error('Request failed');
        return response.json();
    })
    .then(data => {
        if (data.error) {
            Toastify({
                text: data.error,
                duration: 3000,
                position: 'center',
                stopOnFocus: true,
                style: {
                    background: 'var(--toast-error)',
                }
            }).showToast();
        } else {
            Toastify({
                text: data.message || SalesConfig.t.emailSent,
                duration: 3000,
                position: 'center',
                stopOnFocus: true,
                style: {
                    background: 'var(--toast-done)',
                }
            }).showToast();
        }
    })
    .catch(error => {
        console.error('Error:', error);
        Toastify({
            text: SalesConfig.t.emailFailed,
            duration: 3000,
            position: 'center',
            stopOnFocus: true,
            style: {
                background: 'var(--toast-error)',
            }
        }).showToast();
    });
}

// The text actions that sit in a row rather than in a menu: a guest's "Send email" and a
// waitlist entry's "Remove".
document.addEventListener('click', function (e) {
    if (! e.target.closest) return;
    var resendBtn = e.target.closest('.js-resend-email');
    if (resendBtn) { resendEmail(resendBtn.getAttribute('data-id')); return; }
    var waitlistBtn = e.target.closest('.js-waitlist-remove');
    if (waitlistBtn && typeof handleWaitlistRemove === 'function') { handleWaitlistRemove(waitlistBtn.getAttribute('data-id')); }
}, true);

