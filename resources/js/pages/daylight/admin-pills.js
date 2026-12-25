/*
 * A platform admin's Hide buttons under the real posters on the homepage. The page is one copy that
 * everybody is given, so they are asked for after it loads (DiscoveryController::discoveryControls(),
 * which answers an admin alone) and only where the browser says somebody is signed in.
 */
import { all, one } from './bind.js';

// The server's own markup, every name in it escaped there.
const markup = (html) => Array.from(new DOMParser().parseFromString(html, 'text/html').body.childNodes);

export async function adminPills(url) {
    const posters = all('[data-discovery-event]');
    if (!posters.length || !/(?:^|;\s*)es_signed_in=1(?:;|$)/.test(document.cookie)) {
        return;
    }
    const ids = posters.map((poster) => poster.dataset.discoveryEvent).join(',');
    const response = await fetch(`${url}?events=${encodeURIComponent(ids)}`, {
        credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' },
    }).catch(() => null);
    if (response?.status !== 200) {
        return;
    }
    const { cards, notice } = await response.json();

    if (notice) {
        const place = one('[data-discovery-notice]');
        place.replaceChildren(...markup(notice));
        place.hidden = false;
    }
    posters.forEach((poster) => {
        const card = cards[poster.dataset.discoveryEvent];
        if (card) {
            // Beside the poster and not inside it: the poster is a link.
            const both = document.createElement('div');
            both.className = 'pass-admin';
            both.hidden = poster.hidden;
            poster.replaceWith(both);
            both.append(poster, ...markup(card.html));
            poster.style.opacity = card.dim ? '0.6' : '';
        }
    });
}
