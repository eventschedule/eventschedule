// A social link's short link on the schedule form (links.js): the row's Edit opens a box for its name, checked here as it is
// saved to the list, and again on the server.

import { setup, linkData, guestUrl, updateLinkInput } from './link-list.js';

// --- Short-link slug editing (social links only) ---
// Reserved names and sub-schedule slugs are re-checked server-side; this is the immediate
// feedback, because social_links is one hidden JSON input with nowhere to render a
// per-field error.
var reservedSlugs = null;
var platformSlugs = null;
var groupSlugs = null;

export function init() {
    reservedSlugs = setup.reservedSlugs;
    platformSlugs = setup.platformSlugs;
    groupSlugs = setup.groupSlugs;

    document.querySelectorAll('.links-tab-content').forEach(function(tab) {
        tab.addEventListener('click', function(e) {
            var li = e.target.closest('li[data-link-url]');
            if (!li) return;
            var parts = slugRowParts(li);

            if (e.target.closest('.btn-edit-link-slug')) {
                if (parts.input) {
                    // Prefilled with the SUGGESTION only once the owner opts in, never
                    // rendered as a value on the row itself: an always-populated field would
                    // be claimed by the next unrelated save of the schedule.
                    if (!parts.input.value) parts.input.value = li.dataset.linkSuggestion || '';
                    parts.display.style.display = 'none';
                    parts.editor.style.display = '';
                    parts.input.focus();
                    parts.input.select();
                }
                return;
            }

            if (e.target.closest('.btn-cancel-link-slug')) {
                parts.input.value = li.dataset.linkCustom || '';
                parts.error.style.display = 'none';
                parts.editor.style.display = 'none';
                parts.display.style.display = '';
                return;
            }

            if (e.target.closest('.btn-save-link-slug')) {
                var raw = parts.input.value.trim();
                var slug = normalizeSlug(raw);
                var linkUrl = li.dataset.linkUrl;

                // Cleared on purpose: drop the custom slug and fall back to the free one
                // (the platform name, or the brand for a domain we do not recognise).
                if (raw === '') {
                    linkData.social_links.forEach(function (l) {
                        if (l && l.url === linkUrl) delete l.slug;
                    });
                    li.dataset.linkCustom = '';
                } else {
                    // Only ASCII can be normalized faithfully here. Anything else (Hebrew, CJK)
                    // is passed through for the server to romanize via ICU, which also means
                    // its collision check is the server's - tested in
                    // SocialShortLinkValidationTest. Testing for ASCII rather than for "letters
                    // and spaces" matters: "My Shop!" is perfectly normalizable, and treating
                    // its "!" as non-Latin stored the raw string as the slug.
                    var isAscii = /^[\x20-\x7E]+$/.test(raw);
                    var message = isAscii ? slugConflict(slug, linkUrl, li.dataset.linkPlatform || '') : '';
                    if (message) {
                        parts.error.textContent = message;
                        parts.error.style.display = '';
                        return;
                    }
                    var value = isAscii ? slug : raw;
                    linkData.social_links.forEach(function (l) {
                        if (l && l.url === linkUrl) l.slug = value;
                    });
                    li.dataset.linkCustom = value;
                }

                parts.error.style.display = 'none';
                updateLinkInput('social_links');
                renderSlugRow(li);
                parts.editor.style.display = 'none';
                parts.display.style.display = '';
            }
        });
    });

    // Enter in the box saves the name typed in it, not the whole form.
    document.querySelectorAll('.links-tab-content').forEach(function(tab) {
        tab.addEventListener('keydown', function(e) {
            if (e.key !== 'Enter' || e.isComposing || !e.target.classList.contains('link-slug-input')) return;
            e.preventDefault();
            e.target.closest('.link-slug-editor').querySelector('.btn-save-link-slug').click();
        });
    });
}

function slugRowParts(li) {
    return {
        display: li.querySelector('.link-slug-display'),
        editor: li.querySelector('.link-slug-editor'),
        input: li.querySelector('.link-slug-input'),
        error: li.querySelector('.link-slug-error'),
        url: li.querySelector('.link-slug-url'),
        copy: li.querySelector('.link-slug-copy'),
        toggle: li.querySelector('.link-slug-toggle')
    };
}

// Mirrors ShortLinks::normalizeLinkSlug for the Latin case. Anything it cannot handle
// (Hebrew, CJK) is left for the server, which romanizes rather than dropping it.
function normalizeSlug(value) {
    return (value || '').toString().trim().toLowerCase()
        .replace(/[^a-z0-9-]+/g, '-')
        .replace(/-+/g, '-')
        .substring(0, setup.linkSlugMax)
        .replace(/^-+|-+$/g, '');
}

function slugConflict(slug, ownUrl, ownPlatform) {
    if (!slug) return setup.shortLinkInvalid;

    if (slug !== ownPlatform && (platformSlugs.indexOf(slug) !== -1 || slug === 'website')) {
        return setup.shortLinkReserved.replace(':slug', slug);
    }
    if (reservedSlugs.indexOf(slug) !== -1) {
        return setup.shortLinkReserved.replace(':slug', slug);
    }
    if (groupSlugs.indexOf(slug) !== -1) {
        return setup.shortLinkTaken.replace(':slug', slug);
    }
    // A sibling link already holding this slug. Compare on the stored custom slug only:
    // a platform-derived one is handled by the platform check above.
    var clash = linkData.social_links.some(function (l) {
        return l && l.url !== ownUrl && normalizeSlug(l.slug || '') === slug;
    });
    if (clash) {
        return setup.shortLinkTaken.replace(':slug', slug);
    }
    return '';
}

function renderSlugRow(li) {
    var parts = slugRowParts(li);
    // Clearing the field does not clear the short link: the row falls back to the slug
    // its domain gives it for free, which is what the server will render on the next load.
    var slug = li.dataset.linkCustom || li.dataset.linkAuto || '';
    var shown = slug || li.dataset.linkSuggestion || '';
    var host = guestUrl.replace(/^https?:\/\//, '');

    if (!shown) { parts.display.style.display = 'none'; return; }

    parts.display.style.display = '';
    parts.url.textContent = host + '/' + shown;
    parts.url.className = 'link-slug-url text-xs truncate ' + (slug
        ? 'text-gray-400 dark:text-gray-500'
        : 'text-gray-300 dark:text-gray-600 italic');
    // No copy button until the slug is live: the suggestion does not resolve yet.
    parts.copy.style.display = slug ? '' : 'none';
    parts.copy.dataset.url = guestUrl + '/' + slug;
    parts.toggle.textContent = slug ? setup.t.edit : setup.t.add;
}
