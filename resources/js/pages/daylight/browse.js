/*
 * /browse: the days can be shown one at a time, typing picks out the posters already on the page
 * (Search asks the whole site), and a visit to another site is counted without touching its link.
 */
import { all, one, write } from './bind.js';

const config = JSON.parse(one('#browse-config').textContent);

// /browse#network was where other sites' events were, and older mail still links there.
if (window.location.hash === '#network' && !/[?&]show=network\b/.test(window.location.search)) {
    window.location.replace(config.network);
}

const pills = all('[data-day]');

function showDay(day) {
    pills.forEach((pill) => pill.setAttribute('aria-pressed', String(pill.dataset.day === day)));
    all('[data-band]').forEach((band) => { band.hidden = day !== 'all' && band.dataset.band !== day; });
}

const box = one('[data-find]');
const browsing = one('[data-browsing]');
const found = one('[data-found]');
const posters = all('[data-poster]', browsing).map((poster) => [poster, poster.innerText.toLowerCase()]);

function find() {
    const asked = box.value.trim();
    browsing.hidden = asked !== '';
    found.hidden = asked === '';
    if (!asked) {
        return;
    }
    const hits = posters.filter(([, words]) => words.includes(asked.toLowerCase()));
    one('[data-found-posters]').replaceChildren(...hits.map(([poster]) => {
        const copy = poster.cloneNode(true);
        copy.removeAttribute('id');
        copy.removeAttribute('style');
        return copy;
    }));
    const events = hits.length === 1 ? '1 event' : `${hits.length} events`;
    write({ found: hits.length ? `${events} on this page for "${asked}"` : `Nothing on this page for "${asked}"`, asked: `"${asked}"` });
    const everywhere = new URL(one('[data-found-all]').href);
    everywhere.searchParams.set('q', asked);
    one('[data-found-all]').href = everywhere.href;
}

function clear() {
    box.value = '';
    find();
}

box.addEventListener('input', find);
one('[data-found-clear]').addEventListener('click', () => {
    clear();
    box.focus();
});
pills.forEach((pill) => pill.addEventListener('click', (event) => {
    event.preventDefault();
    clear();
    showDay(pill.dataset.day);
}));
if (box.value) {
    find();
}

all('[data-auto-submit]').forEach((control) => control.addEventListener('change', () => control.form.submit()));

document.addEventListener('click', (event) => {
    const link = event.target.closest('[data-federated-click]');
    if (link && navigator.sendBeacon) {
        const body = new FormData();
        body.append('_token', config.token);
        navigator.sendBeacon(`${config.click}/${link.dataset.federatedClick}/click`, body);
    }
});
