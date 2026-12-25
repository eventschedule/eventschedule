// The Add Link dialog of the schedule form (links.js): opened for a list, or for one of the four networks with its address
// typed in. What was typed is looked up on the server, and the answer joins the list.

import { setup, linkData, updateLinkInput, getTabDiv, toggleEmptyState } from './link-list.js';
import { createYoutubeLi, createTextLinkLi } from './link-rows.js';

var addLinkModal = null;
var currentLinkType = '';
// What the dialog holds when a network's button opened it: its address, typed in ahead of
// the owner's username. Empty for "+ Add link" and for the videos.
var linkPrefill = '';
var defaultLinkTitle = '';

// The address to look up from what was typed in a dialog a network's button opened. The
// owner may type only a username ("band", "@band", "the.band": Instagram and Facebook
// names often carry a dot), after the address the button typed in or in a cleared box,
// or paste a whole link, with or without its https://.
function addressFromPrefill(value) {
    if (!linkPrefill) return value;
    var host = linkPrefill.replace(/^https?:\/\/(www\.)?/, '').split('/')[0];
    var rest = (value.indexOf(linkPrefill) === 0 ? value.slice(linkPrefill.length) : value).trim();
    // A whole link, pasted after the button's address or in its place.
    var pasted = rest.match(/(https?:\/\/\S+)$/i);
    if (pasted) return pasted[1];
    // An address without its scheme: the network's own ("instagram.com/band") or another
    // of its hosts ("twitter.com/band", "fb.com/band").
    if (/^(www\.)?([a-z0-9-]+\.)+[a-z]{2,}\/\S/i.test(rest) || rest.toLowerCase().replace(/^www\./, '') === host) {
        return 'https://' + rest;
    }
    // LinkedIn's own kind of page typed after the company address ("in/jane-doe"): the
    // address is that page, not a company called "in".
    if (host === 'linkedin.com' && /^\/?(in|company|school|showcase)\/[^\s\/]/i.test(rest)) {
        return 'https://www.linkedin.com/' + rest.replace(/^\//, '');
    }
    // A username.
    if (/^@?[^\s\/:?#]+$/.test(rest)) return linkPrefill + rest.replace(/^@/, '');
    return value;
}

export function init(modal) {
    addLinkModal = modal;
    defaultLinkTitle = setup.t.add_link;

    // The lookup the dialog waits for. Cancel and the next opening end it: its answer, when it
    // comes, joins no list.
    var lookup = 0;
    var saveLinkBtn = document.getElementById('btn-save-link');
    var saveLinkText = saveLinkBtn.textContent;
    function endLookup() {
        lookup++;
        saveLinkBtn.disabled = false;
        saveLinkBtn.textContent = saveLinkText;
    }

    // Open modal
    document.querySelectorAll('.btn-show-add-link').forEach(function(btn) {
        btn.addEventListener('click', function() {
            endLookup();
            currentLinkType = this.getAttribute('data-link-type');
            document.getElementById('link_type').value = currentLinkType;
            // A network's button types its address in and names the dialog after it; every
            // other opening starts empty under the dialog's own name.
            linkPrefill = this.getAttribute('data-prefill') || '';
            document.getElementById('add-link-modal-title').textContent = this.getAttribute('data-title') || defaultLinkTitle;
            document.getElementById('link').value = linkPrefill;
            document.getElementById('link-error').style.display = 'none';
            addLinkModal.style.display = '';
            addLinkModal.classList.remove('hidden');
            var linkInput = document.getElementById('link');
            if (linkInput) {
                linkInput.focus();
                // After the address, where the username goes.
                try { linkInput.setSelectionRange(linkPrefill.length, linkPrefill.length); } catch (e) {}
            }
        });
    });

    // Close modal
    document.querySelectorAll('.btn-hide-add-link').forEach(function(btn) {
        btn.addEventListener('click', function() {
            endLookup();
            addLinkModal.style.display = 'none';
            addLinkModal.classList.add('hidden');
        });
    });

    // Submit modal on Enter key
    document.getElementById('link').addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            document.getElementById('btn-save-link').click();
        }
    });

    // Save link (fetch preview, append to list)
    saveLinkBtn.addEventListener('click', function() {
        var linkInput = document.getElementById('link');
        var linkUrl = linkInput.value.trim();
        var errorEl = document.getElementById('link-error');
        errorEl.style.display = 'none';

        if (!linkUrl) {
            errorEl.textContent = setup.t.field_required;
            errorEl.style.display = '';
            return;
        }

        linkUrl = addressFromPrefill(linkUrl);

        // Opened from a network's button and nothing that names an account: the network's
        // own address however it was written ("@", "instagram.com", "HTTPS://WWW.INSTAGRAM.COM/").
        var bare = function(address) {
            return address.toLowerCase().replace(/^https?:\/\//, '').replace(/^www\./, '').replace(/\/+$/, '');
        };
        if (linkPrefill && (bare(linkUrl) === bare(linkPrefill) || bare(linkUrl) === bare(linkPrefill).split('/')[0])) {
            errorEl.textContent = setup.t.social_link_handle_required;
            errorEl.style.display = '';
            return;
        }
        // "instagram.com/band", as people copy addresses, is an address.
        if (!/^[a-z][a-z0-9+.-]*:/i.test(linkUrl) && /^[^\s\/]+\.[a-z]{2,}(\/|$)/i.test(linkUrl)) {
            linkUrl = 'https://' + linkUrl;
        }

        // Loading state
        var asked = ++lookup;
        saveLinkBtn.disabled = true;
        // The link is looked up here, and kept only by the form's own Save.
        saveLinkBtn.textContent = setup.t.checking;

        fetch(setup.previewLinkUrl, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': setup.csrfToken,
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ url: linkUrl })
        })
        .then(function(r) {
            if (!r.ok) return r.json().then(function(d) { throw d; });
            return r.json();
        })
        .then(function(link) {
            if (asked !== lookup) return;
            // Add to data array
            linkData[currentLinkType].push({
                name: link.name,
                url: link.url,
                thumbnail_url: link.thumbnail_url
            });
            linkPrefill = '';

            // Append to DOM
            var tab = getTabDiv(currentLinkType);
            var ul = tab.querySelector('.link-list');
            var li;
            if (currentLinkType === 'youtube_links') {
                li = createYoutubeLi(link);
            } else {
                li = createTextLinkLi(link, currentLinkType);
            }
            ul.appendChild(li);

            // Update state
            updateLinkInput(currentLinkType);
            toggleEmptyState(currentLinkType);

            // Close modal
            addLinkModal.style.display = 'none';
            addLinkModal.classList.add('hidden');
            linkInput.value = '';
        })
        .catch(function(err) {
            if (asked !== lookup) return;
            errorEl.textContent = (err && err.error) ? err.error :
                ((err && err.errors && err.errors.url) ? err.errors.url[0] : setup.t.error_occurred);
            errorEl.style.display = '';
        })
        .finally(function() {
            if (asked === lookup) endLookup();
        });
    });
}
