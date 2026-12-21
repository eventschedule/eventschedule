// The schedule form's Gift cards row (Tickets > Gift cards in role/edit.blade.php, a saved schedule's only):
// + Add amount adds an empty amount at the end of the list and puts the cursor in it, x takes its own amount
// off, Copy puts the purchase link on the clipboard (or, with no clipboard, selects it and copies it the old
// way) and says so on the button for two seconds; and the switch folds away what a gift card needs while it
// is off (hidden, not removed, so it is still posted).
//
// What it starts from is App\View\Schedules\GiftCardsEditor's (`giftCardsSetup` in the island). The entry
// calls init() where its code stood, at the top level while the module runs, and initSwitch() from the
// summaries handler, where the switch's code stood; nothing runs when the module is loaded.

// Gift cards (Tickets): the amounts list and the purchase link's Copy (printed on a saved schedule).
export function init(setup) {
    if (setup.giftCardsOn) {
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
                        copyButton.textContent = setup.t.copied;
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
    }
}

// Gift cards: what a gift card needs is shown once the switch is on.
export function initSwitch(byId) {
    var giftSwitch = document.querySelector('input[type="checkbox"][name="gift_cards_enabled"]');
    var giftDetails = byId('gift-card-details');
    if (giftSwitch && giftDetails) {
        giftSwitch.addEventListener('change', function() {
            giftDetails.hidden = ! giftSwitch.checked;
        });
    }
}
