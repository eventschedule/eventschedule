/*
 * The homepage: the example page a visitor can dress in one of our flyers or their own, the checkout,
 * the sums and the film. The flyer itself is home-flyer.js.
 */
import { adminPills } from './admin-pills.js';
import { all, one, onPress, press, write } from './bind.js';
import { cost, dollars } from './fees.js';
import { initFlyer } from './home-flyer.js';

const config = JSON.parse(one('#home-config').textContent);

/* ---- The example page ---- */

const site = one('#your-page');
const cards = all('[data-site-event]', site);
const slots = all('[data-slot]', site);
const YOURS = { slug: 'your-name', name: 'Your page', tagline: 'Everything you put on, in one place', book: ['Book a time', '30 min, free', 'Any day you open', config.pages.jazz.book[3]] };
let page = config.pages.jazz;
let typed = { slug: '', name: '' };

function sign() {
    const name = typed.name || page.name;
    write({ siteSlug: typed.slug || page.slug, siteName: name, siteInitial: Array.from(name)[0].toUpperCase(), siteTagline: page.tagline }, site);
}

function drawCard(card, event, fresh) {
    const box = one('.pic-box', card);
    const picture = one('.poster', card);
    box.classList.toggle('blank', !event.img);
    box.classList.toggle('whole', !!event.whole);
    if (event.img) {
        picture.src = event.img;
    }
    picture.alt = event.img ? `${event.title} poster` : '';
    one('.just', card).hidden = !fresh;
    const price = one('[data-t="price"]', card);
    price.hidden = !event.price;
    price.classList.toggle('free', event.price === 'Free');
    price.classList.toggle('pro', event.price !== 'Free');
    write({ title: event.title, when: event.when, price: event.price }, card);
}

function pickSlot(button) {
    press(slots, button);
    write({ bookSlot: button.textContent }, site);
}

/** Dresses the example page. `next` is one of ours, or null for the visitor's own flyer. */
function dress(next, events, fresh) {
    page = next || YOURS;
    sign();
    cards.forEach((card, i) => drawCard(card, events[i], fresh && i === 0));
    const [title, meta, day, times] = page.book;
    write({ bookTitle: title, bookMeta: meta, bookDay: day }, site);
    slots.forEach((slot, i) => { slot.textContent = times[i]; });
    pickSlot(slots[2]);
}

slots.forEach((slot) => slot.addEventListener('click', () => pickSlot(slot)));

document.addEventListener('daylight:name', (event) => {
    typed = event.detail;
    sign();
});

initFlyer(config.flyer, {
    pages: config.pages,
    sample: (key) => dress(config.pages[key], config.pages[key].events, true),
    own: (event) => dress(null, [event, { title: 'Your next event', when: 'Drop the flyer when it is ready' }, { title: 'And the one after', when: 'They line up by themselves' }], true),
});

// A name the browser kept through Back was said before this script ran.
const kept = one('[data-claim]');
if (kept.value) {
    kept.dispatchEvent(new Event('input'));
}

/* ---- The checkout ---- */

const lines = all('[data-line]');
const counts = lines.map((line) => Number(one('[data-t="count"]', line).textContent));

lines.forEach((line, i) => onPress('data-step', (by) => {
    counts[i] = Math.min(9, Math.max(0, counts[i] + Number(by)));
    write({ count: counts[i] }, line);
    write({ checkout: counts.reduce((sum, count, j) => sum + count * config.prices[j], 0) });
}, line));

/* ---- The sums ---- */

const sums = one('[data-count]');
const platforms = all('[data-platform]', sums);
const whole = (amount) => `$${Math.round(amount).toLocaleString('en-US')}`;

function add() {
    const tickets = Number(one('[data-tickets]', sums).value);
    const price = Number(one('[data-price]', sums).value);
    const costs = platforms.map((row) => cost(config.rates[row.dataset.platform], config.rates.stripe, tickets, price));
    const most = Math.max(...costs);
    platforms.forEach((row, i) => {
        write({ cost: dollars(costs[i]) }, row);
        one('[data-bar]', row).style.width = `${((costs[i] / most) * 100).toFixed(1)}%`;
    });
    write({ tickets: tickets.toLocaleString('en-US'), each: price, gross: whole(tickets * price), more: whole(most - costs[0]) }, sums);
}

all('input[type="range"]', sums).forEach((range) => range.addEventListener('input', add));

/* ---- The film: nothing is asked of YouTube before the press ---- */

const cinema = one('[data-cinema]');
const screen = one('[data-screen]');

one('[data-film]').addEventListener('click', (event) => {
    if (event.metaKey || event.ctrlKey || event.shiftKey || typeof cinema.showModal !== 'function') {
        return;
    }
    event.preventDefault();
    const film = document.createElement('iframe');
    film.src = config.film;
    film.title = 'Event Schedule in three minutes';
    film.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
    film.allowFullscreen = true;
    screen.replaceChildren(film);
    cinema.showModal();
});
cinema.addEventListener('close', () => screen.replaceChildren());
cinema.addEventListener('click', (event) => event.target === cinema && cinema.close());

/* ---- Real events: this copy of the page is some minutes old, so what has started or ended says so ---- */

const passing = one('[data-passing]');

if (passing) {
    const now = Date.now();
    all('.pass', passing).forEach((poster) => {
        poster.hidden = Date.parse(poster.dataset.ends) <= now;
        if (Date.parse(poster.dataset.at) <= now) {
            one('[data-when]', poster).textContent = 'On now';
        }
        one('img', poster).addEventListener('error', () => { poster.hidden = true; }, { once: true });
    });
    one('[data-passing-hold]').addEventListener('click', (event) => {
        const held = passing.classList.toggle('held');
        event.currentTarget.textContent = held ? 'Let the posters move' : 'Pause the posters';
    });
}

adminPills(config.controls);
