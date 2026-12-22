/*
 * The marketing homepage. A visitor's name is lit up as a sign,
 * and that name, its light and what they put on run through every section below and onto every
 * sign-up link (?schedule=, ?look=, ?design=), where their first schedule starts as them.
 *
 * Plain DOM script over finished server markup: everything typed reaches the page as textContent.
 * With motion off nothing moves by itself, and a change is drawn once.
 */
import { Light, clamp, fitName, font, picture } from '../lit-sign.js';
import { initFlyer } from './homepage/flyer.js';
import { Room } from './homepage/room.js';
import { initStreet } from './homepage/street.js';

const page = document.querySelector('[data-hm]');
const data = window.HomePage || {};
const html = document.documentElement;
const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const small = window.matchMedia('(max-width: 760px)');
const one = (selector, root = page) => root.querySelector(selector);
const all = (selector, root = page) => Array.from(root.querySelectorAll(selector));
const say = (selector, text, root = page) => all(selector, root).forEach((el) => {
    if (el.textContent !== String(text)) {
        el.textContent = text;
    }
});

// `lent` is a name the sign tries on by itself until somebody touches the page.
const state = { name: '', lent: '', kind: '', look: '', lookChosen: false, design: 'lights' };
// Their flyer, while one is on the page (homepage/flyer.js), and its event.
let flyer = null;
let own = null;
const shown = () => state.name.trim() || state.lent || 'Your name';

// The address sign-up accepts (RegisteredUserController::create()): letters, digits and single
// hyphens, thirty at most, never one at either end. A long name ends at a whole word.
function slugOf(name) {
    const plain = { ı: 'i', ø: 'o', ł: 'l', đ: 'd', ß: 'ss', æ: 'ae', œ: 'oe' };
    const slug = name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
        .replace(/[ıøłđßæœ]/g, (letter) => plain[letter])
        .replace(/['’]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
    if (slug.length <= 30) {
        return slug;
    }
    const cut = slug.slice(0, 31).lastIndexOf('-');

    return slug.slice(0, cut > 11 ? cut : 30).replace(/-+$/, '');
}

/* ---- Drawing: only what is on screen, and nothing while nothing is ---- */

const lights = [];
const near = new Set();
let queued = false;
let last = 0;
let slow = 0;
let room = null;

function ask() {
    if (!queued) {
        queued = true;
        requestAnimationFrame(frame);
    }
}

function frame(now) {
    queued = false;
    const gap = now - last;
    const dt = Math.min(0.05, gap / 1000);
    last = now;
    lights.filter((light) => light.el.offsetWidth && (still || near.has(light.el))).forEach((light) => light.draw(now, dt));
    if (still || near.has(room.stage)) {
        room.draw(dt);
    }
    if (still || !near.size) {
        return;
    }
    // A computer that cannot keep up is given a coarser light, which a haze hides.
    slow = gap > 34 && gap < 250 ? slow + 1 : Math.max(0, slow - 1);
    if (slow > 24) {
        slow = 0;
        lights.filter((light) => light.quality > 0.28).forEach((light) => {
            light.quality = Math.max(0.28, light.quality * 0.7);
            light.stale = true;
        });
    }
    ask();
}

function addLight(el, options) {
    lights.push(new Light(el, { sign: one('.hm-sign', el), canvas: one('.hm-gl', el), colours: data.looks[state.look].lights, still, ...options }));
}

function watch() {
    const seen = new IntersectionObserver((entries) => {
        entries.forEach((entry) => near[entry.isIntersecting ? 'add' : 'delete'](entry.target));
        ask();
    });
    // The canvas is started a little before it is seen, and never for a visitor who leaves above it.
    const soon = new IntersectionObserver((entries) => entries.filter((entry) => entry.isIntersecting).forEach((entry) => {
        soon.unobserve(entry.target);
        lights.find((light) => light.el === entry.target).wake();
        ask();
    }), { rootMargin: '300px' });
    lights.forEach((light) => {
        seen.observe(light.el);
        soon.observe(light.el);
    });
    seen.observe(room.stage);
}

/* ---- What they made, on the page and on the links ---- */

// The site header's button too: on a laptop it is the one that never leaves the screen.
const keepLinks = [...all('a[data-hm-keep]'), ...document.querySelectorAll('header a[href*="/sign_up"]')].map((link) => ({ link, base: link.getAttribute('href') }));

// The look a flyer brings, beside the ones of App\View\Marketing\HomePage.
const OWN = 'own';

function pointLinks() {
    const slug = slugOf(state.name);
    keepLinks.forEach(({ link, base }) => {
        const url = new URL(base, window.location.href);
        if (slug) {
            url.searchParams.set('schedule', slug);
        }
        if (state.look !== OWN && (state.name.trim() || state.lookChosen)) {
            url.searchParams.set('look', state.look);
        }
        url.searchParams.set('design', state.design);
        link.setAttribute('href', url.toString());
    });
}

function drawName() {
    const name = state.name.trim();
    lights.forEach((light) => {
        fitName(light.sign, shown(), light.options.lines());
        light.stale = true;
    });
    all('[data-hm-nm]').forEach((el) => fitName(el, shown(), 4, 'b'));
    say('[data-hm-shown]', shown());
    say('[data-hm-letter]', Array.from(shown())[0].toUpperCase());
    say('[data-hm-slug]', slugOf(name || state.lent) || 'your-name');
    one('[data-hm-see]').hidden = !name;
    all('[data-hm-name]').forEach((input) => {
        if (input !== document.activeElement) {
            input.value = state.name;
        }
    });
    pointLinks();
    ask();
}

function drawLook(look) {
    state.look = look;
    const { lights: colours, day } = data.looks[look];
    colours.forEach((colour, i) => page.style.setProperty(`--l${i + 1}`, colour));
    day.forEach((colour, i) => page.style.setProperty(`--f${i + 1}`, colour));
    lights.forEach((light) => {
        light.colours(colours);
        light.kick = Math.max(light.kick, 0.35);
    });
    room.tint(day[0]);
    all('[data-hm-look]').forEach((el) => el.setAttribute('aria-pressed', String(el.dataset.hmLook === look)));
    ask();
}

// The new light opens as a circle from what was pressed and runs over the whole window. Where the
// browser cannot, the colours melt into each other (Light).
let sweep = null;

function relight(from, change) {
    if (still || !document.startViewTransition) {
        change();
        return;
    }
    const box = from.getBoundingClientRect();
    const x = box.left + box.width / 2;
    const y = box.top + box.height / 2;
    const reach = Math.hypot(Math.max(x, window.innerWidth - x), Math.max(y, window.innerHeight - y));
    const root = document.documentElement;
    root.classList.add('hm-relight');
    const mine = document.startViewTransition(() => {
        change();
        // The window is pictured now: the light must be the new one already, not on its way there.
        lights.forEach((light) => light.jump());
    });
    sweep = mine;
    mine.ready.then(() => {
        root.animate(
            { clipPath: [`circle(0 at ${x}px ${y}px)`, `circle(${reach}px at ${x}px ${y}px)`] },
            { duration: 750, easing: 'cubic-bezier(.35,.6,.25,1)', pseudoElement: '::view-transition-new(root)' },
        );
    }).catch(() => {});
    mine.finished.finally(() => {
        if (sweep === mine) {
            root.classList.remove('hm-relight');
        }
    });
}

function chooseLook(look, from) {
    stopTour();
    state.lookChosen = true;
    if (look === state.look) {
        pointLinks();
        return;
    }
    relight(from, () => {
        drawLook(look);
        pointLinks();
    });
}

/* What a press on the page did, for a few seconds at the foot of what is seen of it. */
let didTimer = 0;

function did(text) {
    const place = one('[data-hm-did]');
    clearTimeout(didTimer);
    const line = document.createElement('span');
    line.textContent = text;
    place.hidden = false;
    place.replaceChildren(line);
    didTimer = setTimeout(hush, 5000);
}

function hush() {
    clearTimeout(didTimer);
    one('[data-hm-did]').hidden = true;
}

const shownEvents = () => (own ? [own] : data.kinds[state.kind].events);

function drawKind(key) {
    state.kind = key;
    const kind = data.kinds[key];
    all('[data-hm-kind]').forEach((el) => {
        const on = el.dataset.hmKind === key;
        el.setAttribute('aria-pressed', String(on));
        if (on) {
            const row = el.parentElement;
            row.scrollTo({ left: el.offsetLeft - row.offsetLeft - (row.clientWidth - el.offsetWidth) / 2, behavior: still ? 'auto' : 'smooth' });
        }
    });
    say('[data-hm-book]', kind.book);
    all('[data-hm-event]:not([data-hm-event="own"])').forEach((poster) => {
        drawEvent(poster, kind.events[poster.dataset.hmEvent]);
    });
    say('[data-hm-says]', kind.says);
    say('[data-hm-place]', kind.place);
    say('[data-hm-count]', '3 upcoming events');
    const dates = one('.gk-posters');
    dates.classList.remove('hm-deal');
    void dates.offsetWidth; // deals the posters out again
    dates.classList.add('hm-deal');
    closeTicket();
    all('[data-hm-time]').forEach((el) => el.setAttribute('aria-pressed', 'false'));
    hush();
    drawName();
}

/** One event on one of the places that show it: its poster, its row, the place among real ones. */
function drawEvent(place, event) {
    const picture = one('[data-hm-img]', place);
    if (picture.getAttribute('src') !== event.img) {
        picture.src = event.img;
    }
    const words = { title: 'name', date: 'date', day: 'day', hour: 'time', num: 'num', week: 'week', month: 'month', act: 'act', chip: 'chip', where: 'where' };
    Object.keys(words).forEach((key) => all(`[data-hm-${key}]`, place).forEach((el) => {
        const text = event[words[key]] || '';
        say(`[data-hm-${key}]`, text, place);
        if (['chip', 'where', 'hour', 'act'].includes(key)) {
            el.hidden = !text;
        }
        el.classList.toggle('is-blank', !!event.blank && event.blank.includes(words[key]));
    }));
}

/* ---- Bold, Calm, or their own ---- */

// Custom is the calm page under somebody's own stylesheet, so it is a calm page they sign up with.
function drawDesign(picked) {
    const custom = picked === 'custom';
    const design = custom ? 'classic' : picked;
    state.design = design;
    all('[data-hm-design]').forEach((el) => el.setAttribute('aria-pressed', String(el.dataset.hmDesign === picked)));
    all('[data-hm-pv]').forEach((el) => { el.hidden = el.dataset.hmPv !== design; });
    one('[data-hm-frame]').dataset.design = design;
    one('[data-hm-agent]').hidden = !custom;
    drawSkin(custom ? one('[data-hm-skin][aria-pressed="true"]').dataset.hmSkin : '');
    closeTicket();
    hush();
    flyer.shut(false);
    drawName();
}

function drawSkin(skin) {
    const frame = one('[data-hm-frame]');
    frame.classList.remove('is-dressed');
    if (!skin) {
        delete frame.dataset.skin;
        return;
    }
    // Their fonts are asked for by the first visitor who looks, and by nobody else.
    data.skinFonts.splice(0).forEach((href) => document.head.append(Object.assign(document.createElement('link'), { rel: 'stylesheet', href })));
    all('[data-hm-skin]').forEach((el) => el.setAttribute('aria-pressed', String(el.dataset.hmSkin === skin)));
    frame.dataset.skin = skin;
    void frame.offsetWidth;
    frame.classList.add('is-dressed');
}

async function copyBrief(button) {
    // Its own address is left for them to write: the page is not up yet, and the name may be somebody else's.
    const text = data.brief.text.replace(data.brief.look, () => one('[data-hm-skin][aria-pressed="true"]').textContent);
    try {
        await navigator.clipboard.writeText(text);
        button.textContent = 'Copied. Paste it to your agent.';
    } catch {
        // No clipboard (an old browser, a refusal): the guide has the same words to select.
        window.location.href = one('[data-hm-agent] a').href;
        return;
    }
    clearTimeout(copyBrief.timer);
    copyBrief.timer = setTimeout(() => { button.textContent = 'Copy the brief'; }, 4000);
}

/* ---- Their flyer takes the page over, and gives it back ---- */

function drawOwn(event) {
    own = event;
    all('[data-hm-own], .hm-st-mine').forEach((place) => drawEvent(place, event));
    say('[data-hm-about]', event.about);
    all('[data-hm-about]').forEach((el) => el.classList.toggle('is-blank', event.blank.includes('about')));
    say('[data-hm-place]', event.place);
    say('[data-hm-count]', '1 upcoming event');
}

function swapOwn(on) {
    page.classList.toggle('is-own', on);
    page.classList.toggle('is-reading', on);
    page.classList.remove('is-written');
    const posters = one('.gk-posters');
    posters.classList.toggle('is-solo', on);
    posters.classList.toggle('is-row', !on);
    all('.hm-frame [data-hm-event]:not([data-hm-event="own"]), [data-hm-booking], [data-hm-says], .hm-kinds').forEach((el) => { el.hidden = on; });
    all('[data-hm-own], [data-hm-about], [data-hm-aid], [data-hm-kept]').forEach((el) => { el.hidden = !on; });
}

const shell = {
    show({ colours, day, ratio }, event, from) {
        stopTour();
        hush();
        closeTicket();
        data.looks[OWN] = { lights: colours, day };
        all('.hm-lamps').forEach((row) => {
            let lamp = one(`[data-hm-look="${OWN}"]`, row);
            if (!lamp) {
                lamp = row.lastElementChild.cloneNode(true);
                lamp.dataset.hmLook = OWN;
                lamp.title = 'Your flyer';
                lamp.setAttribute('aria-label', 'Your flyer');
                row.prepend(lamp);
            }
            lamp.style.setProperty('--a', day[0]);
        });
        relight(from, () => {
            swapOwn(true);
            const poster = one('.gk-poster[data-hm-own]');
            poster.style.setProperty('--r', ratio);
            // As App\Services\GuestPages\LightsDesign::shape() has it: a wide one is not so tall.
            poster.style.setProperty('--t', clamp(Math.sqrt(0.75 / ratio), 0.62, 1));
            drawOwn(event);
            drawLook(OWN);
            drawName();
            one(small.matches ? '[data-hm-aid]' : '[data-hm-top]').scrollIntoView({ block: 'start', behavior: 'instant' });
            const mast = lights[1];
            mast.wake();
            mast.stale = true;
        });
    },
    update: drawOwn,
    written() {
        page.classList.remove('is-reading');
        page.classList.add('is-written');
        lights[1].kick = 1.1;
        setTimeout(() => page.classList.remove('is-written'), 1800);
    },
    touched: stopTour,
    still,
    off() {
        own = null;
        swapOwn(false);
        all(`[data-hm-look="${OWN}"]`).forEach((el) => el.remove());
        delete data.looks[OWN];
        say('.hm-st-mine [data-hm-date]', 'Your date');
        say('.hm-st-mine [data-hm-title]', 'This spot is yours');
        all('.hm-st-mine .is-blank').forEach((el) => el.classList.remove('is-blank'));
        if (state.look === OWN) {
            drawLook(Object.keys(data.looks)[0]);
        }
        drawKind(state.kind);
    },
    name(text) {
        state.name = text.slice(0, 60);
        drawName();
    },
    current: () => ({ name: state.name.trim(), design: state.design, colours: data.looks[state.look].lights }),
};

/* ---- While nobody has touched the page, the sign tries on a few names, once, and stops at theirs ---- */

let tour = [['Still Water Yoga', 'lagoon'], ['Laugh Cellar', 'ember'], ['Sunday Market', 'meadow'], ['', '']];
let tourTimer = 0;

function stopTour() {
    clearTimeout(tourTimer);
    tour = null;
    if (state.lent) {
        state.lent = '';
        drawName();
    }
}

function initTour() {
    if (still) {
        return;
    }
    const first = state.look;
    const next = () => {
        if (!tour) {
            return;
        }
        const [name, look] = tour.shift();
        state.lent = name;
        drawLook(look || first);
        lights[0].kick = 1.1;
        drawName();
        if (tour.length) {
            tourTimer = setTimeout(next, 1500);
        } else {
            tour = null;
        }
    };
    tourTimer = setTimeout(next, 2200);
    ['pointerdown', 'keydown'].forEach((press) => window.addEventListener(press, () => tour && stopTour(), { once: true, capture: true }));
    // It stops as soon as the first screen is left: the names below it are the visitor's.
    new IntersectionObserver((entries, watch) => {
        if (entries[entries.length - 1].intersectionRatio < 0.6) {
            watch.disconnect();
            if (tour) {
                stopTour();
                drawLook(first);
            }
        }
    }, { threshold: [0, 0.6] }).observe(lights[0].el);
}

/* ---- The page works: press a poster and somebody has bought a ticket. Tear it and they are in. ---- */

const ticket = one('[data-hm-ticket]');
const stub = one('[data-hm-stub]');
let ticketFrom = null;

function closeTicket() {
    if (ticket.hidden) {
        return;
    }
    const held = ticket.contains(document.activeElement);
    ticket.hidden = true;
    if (held && ticketFrom) {
        ticketFrom.focus({ preventScroll: true });
    }
    placeBar();
}

function sell(button) {
    const event = own || shownEvents()[button.dataset.hmEvent];
    stopTour();
    closeTicket();
    hush();
    if (event.price === 'venue') {
        did(`${event.name}: on your calendar, and the button goes to the venue’s own tickets.`);
        return;
    }
    stub.classList.remove('hm-torn');
    stub.style.transform = '';
    one('[data-hm-ticket-keep]').hidden = true;
    say('[data-hm-ticket-name]', event.name);
    say('[data-hm-ticket-when]', [event.date, (event.blank || []).includes('time') ? '' : event.time].filter(Boolean).join(', '));
    say('[data-hm-ticket-say]', event.own ? 'This is the ticket your guests get. Tear it, as at the door.' : event.price ? `Sold for $${event.price}. Our platform fee is ${data.free}.` : 'Signed up. Free events cost you nothing, however many come.');
    ticket.hidden = false;
    fitName(one('[data-hm-ticket-sign]'), shown(), 2, 'b');
    ticketFrom = button;
    stub.focus({ preventScroll: true });
    placeBar();
}

function tear() {
    if (!stub.classList.contains('hm-torn')) {
        stub.classList.add('hm-torn');
        say('[data-hm-ticket-say]', 'Scanned at the door. This page can be yours.');
        const keep = one('[data-hm-ticket-keep]');
        keep.hidden = false;
        keep.focus({ preventScroll: true });
    }
}

function initTicket() {
    let from = null;
    const rest = () => {
        from = null;
        if (!stub.classList.contains('hm-torn')) {
            stub.style.transform = '';
        }
    };
    stub.addEventListener('pointerdown', (event) => {
        from = event.clientX;
        stub.setPointerCapture(event.pointerId);
    });
    stub.addEventListener('pointermove', (event) => {
        if (from === null) {
            return;
        }
        const pulled = clamp(event.clientX - from, 0, 160);
        stub.style.transform = `translateX(${pulled * 0.6}px) rotate(${pulled * 0.12}deg)`;
        if (pulled > 110) {
            from = null;
            tear();
        }
    });
    stub.addEventListener('pointerup', rest);
    stub.addEventListener('pointercancel', rest);
    stub.addEventListener('click', tear);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeTicket();
        }
    });
    new IntersectionObserver((entries) => {
        if (!entries[entries.length - 1].isIntersecting) {
            closeTicket();
        }
    }).observe(one('[data-hm-frame]'));
}

/* ---- The fees: what a night's tickets cost on each platform, for any number at any price ---- */

const header = document.querySelector('header');
const dollars = (amount) => '$' + Math.round(amount).toLocaleString('en-US');

/** App\View\Marketing\HomePage::fees() and bill(), for the sliders. Returns Eventbrite's share of the takings. */
function drawFees(tickets, price) {
    const { stripe } = data.rates;
    const costs = Object.fromEntries(Object.keys(data.rates).filter((key) => key !== 'stripe')
        .map((key) => [key, window.esTicketFeeCost(data.rates[key], stripe, tickets, price)]));
    const most = Math.max(...Object.values(costs));
    const [theirs, ours] = [costs.eventbrite, costs.eventschedule];
    const more = Math.round(theirs) - Math.round(ours);
    all('[data-hm-fee]').forEach((row) => {
        const cost = costs[row.dataset.hmFee];
        one('td', row).textContent = dollars(cost);
        one('i', row).style.setProperty('--w', (cost / most) * 100 + '%');
    });
    say('[data-hm-sold]', tickets);
    say('[data-hm-each]', dollars(price));
    say('[data-hm-kept-by]', Math.round(theirs / price));
    say('[data-hm-theirs]', dollars(theirs));
    say('[data-hm-ours]', dollars(ours));
    say('[data-hm-gross]', dollars(tickets * price));
    say('[data-hm-more]', `You keep ${dollars(more)} more.`);

    return theirs / (tickets * price);
}

function initRoom() {
    const stage = one('[data-hm-sheet]');
    const image = one('img', stage);
    const [quantity, each] = [one('[data-hm-qty]'), one('[data-hm-price]')];
    let seen = still;
    let share = 0;
    let rest = 0;

    room = new Room({ stage, image, still, canvas: one('[data-hm-tix]'), colour: data.looks[state.look].day[0] });
    const work = () => {
        share = drawFees(Number(quantity.value), Number(each.value));
        room.share = seen ? share : 0;
        ask();
    };
    [quantity, each].forEach((slider) => slider.addEventListener('input', () => {
        work();
        clearTimeout(rest);
        rest = setTimeout(() => say('[data-hm-tally]', `${one('.hm-room h2').textContent} ${one('[data-hm-more]').textContent}`), 700);
    }));
    // The tickets tear out once most of the picture is on the screen.
    if (!seen) {
        new IntersectionObserver((entries, watch) => {
            if (entries.some((entry) => entry.isIntersecting)) {
                seen = true;
                watch.disconnect();
                work();
            }
        }, { threshold: 0.75 }).observe(stage);
    }
    const ready = () => {
        stage.classList.add('is-cut');
        room.stale = true;
        ask();
    };
    if (image.complete && image.naturalWidth) {
        ready();
    } else {
        image.addEventListener('load', ready, { once: true });
    }
    work();
}

/* ---- The poster reads itself: a beam goes down it, and each word flies to its field ---- */

function initPoster() {
    const read = one('[data-hm-read]');
    const flyer = one('.hm-flyer', read);
    const fields = all('dd', read);
    const words = all('[data-hm-word]', read);
    const starts = [60, 260, 350, 440];
    const wait = (ms) => new Promise((done) => { setTimeout(done, ms); });
    let turn = 0;

    async function fly(word, field, delay, mine) {
        await wait(delay);
        if (mine !== turn) {
            return;
        }
        word.classList.add('hm-hot');
        await wait(140);
        if (mine !== turn) {
            return;
        }
        const origin = read.getBoundingClientRect();
        const from = word.getBoundingClientRect();
        const to = field.getBoundingClientRect();
        const chip = document.createElement('span');
        chip.className = 'hm-chip';
        chip.textContent = field.textContent;
        chip.style.fontSize = getComputedStyle(field).fontSize;
        read.append(chip);
        const scale = Math.min(1.35, from.width / chip.offsetWidth);
        const x = from.left - origin.left;
        const y = from.top - origin.top;
        await chip.animate([
            { transform: `translate(${x}px,${y}px) scale(${scale})`, opacity: 0 },
            { transform: `translate(${x + 20}px,${y - 26}px) scale(${scale * 1.06}) rotate(-3deg)`, opacity: 1, offset: 0.22 },
            { transform: `translate(${to.left - origin.left}px,${to.top - origin.top}px)`, opacity: 1 },
        ], { duration: 600, easing: 'cubic-bezier(.5,0,.15,1)' }).finished.catch(() => {});
        chip.remove();
        if (mine === turn) {
            field.classList.add('hm-in');
            word.classList.remove('hm-hot');
        }
    }

    async function start() {
        const mine = ++turn;
        all('.hm-chip', read).forEach((chip) => chip.remove());
        words.forEach((word) => word.classList.remove('hm-hot'));
        fields.forEach((field) => field.classList.remove('hm-in'));
        read.classList.add('is-reading');
        one('.hm-flyer > i', read).animate([
            { transform: 'translateY(-100%)', opacity: 1 },
            { transform: 'translateY(330%)', opacity: 1, offset: 0.94 },
            { transform: 'translateY(345%)', opacity: 0 },
        ], { duration: 900, easing: 'linear' });
        await Promise.all(words.map((word, i) => fly(word, fields[i], starts[i], mine)));
        if (mine === turn) {
            read.classList.remove('is-reading');
        }
    }

    if (still) {
        one('[data-hm-again]').hidden = true;
        return;
    }
    one('[data-hm-again]').addEventListener('click', start);
    read.classList.add('is-reading');
    // Somebody who comes to the fields with the poster already gone by finds them filled in.
    const watch = new IntersectionObserver(() => {
        const box = flyer.getBoundingClientRect();
        const seen = Math.min(box.bottom, window.innerHeight) - Math.max(box.top, 0);
        // On a phone the fields are under the poster: it waits until the first two can be seen filling.
        const ready = small.matches ? fields[1].getBoundingClientRect().bottom < window.innerHeight - 76 : true;
        if (seen > box.height * 0.35 && ready) {
            watch.disconnect();
            start();
        } else if (box.bottom < window.innerHeight * 0.35) {
            watch.disconnect();
            read.classList.remove('is-reading');
        }
    }, { threshold: [0, 0.35, 1], rootMargin: small.matches ? '0px 0px -76px' : '0px' });
    watch.observe(flyer);
    watch.observe(one('dl', read));
    watch.observe(fields[1]);
}

/* ---- The film: nothing is asked of YouTube before it is pressed, and nothing plays on after ---- */

function initFilm() {
    const cinema = one('[data-hm-cinema]');
    const screen = one('[data-hm-screen]');
    const link = one('[data-hm-film]');
    if (typeof cinema.showModal !== 'function') {
        return;
    }
    link.addEventListener('click', (event) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey) {
            return;
        }
        event.preventDefault();
        const film = document.createElement('iframe');
        film.src = data.film;
        film.title = 'Event Schedule in three minutes';
        film.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
        film.allowFullscreen = true;
        screen.replaceChildren(film);
        cinema.showModal();
    });
    cinema.addEventListener('close', () => screen.replaceChildren());
    cinema.addEventListener('click', (event) => {
        if (event.target === cinema) {
            cinema.close();
        }
    });
}

/*
 * ---- The bar: the name, the light and the button, wherever no other button is ----
 *
 * Gone while a name box or the ticket is on screen; on a laptop also while it would lie over a
 * heading, a price, a button or a line of text. On a phone it is the foot of the screen, and what
 * else lives there (the cookie banner, the chat) stands on it.
 */
const bar = one('[data-hm-bar]');
let barTimer = 0;
let clearSince = 0;

function barIsInTheWay() {
    const footer = document.querySelector('footer');
    const over = (el, top, left) => {
        const box = el.getBoundingClientRect();
        return box.width > 0 && box.bottom > top && box.top < window.innerHeight && box.right > left;
    };
    if (window.scrollY < 200 || !ticket.hidden || over(footer, 0, 0) || all('[data-hm-claim] .hm-nb, .hm-aid .hm-btn').some((el) => over(el, header.offsetHeight, 0))) {
        return true;
    }
    if (small.matches) {
        return false;
    }
    const banner = document.querySelector('[data-cookie-consent]');
    if (banner && banner.offsetWidth) {
        return true;
    }
    const top = window.innerHeight - bar.offsetHeight - 32;
    const left = window.innerWidth - bar.offsetWidth - 112;

    return all('h2, h3, p, dd, td, tbody th, input, summary, a, button, .hm-lum, .hm-close .hm-box').some((el) => !bar.contains(el) && !el.classList.contains('hm-vh')
        && over(el, top, left) && getComputedStyle(el).visibility !== 'hidden');
}

function placeBar() {
    clearTimeout(barTimer);
    // display is none for a signed-in visitor (.es-auth-guest).
    if (getComputedStyle(bar).display === 'none') {
        return;
    }
    let on = !barIsInTheWay();
    const now = performance.now();
    clearSince = on ? clearSince || now : 0;
    if (on && !small.matches && now - clearSince < 220) {
        on = bar.classList.contains('hm-on');
        barTimer = setTimeout(placeBar, 240);
    }
    bar.classList.toggle('hm-on', on);
    const foot = on && small.matches;
    html.classList.toggle('hm-dock-on', foot);
    html.classList.toggle('es-a11y-cta-offset', foot);
    if (foot) {
        const height = bar.offsetHeight + 'px';
        html.style.setProperty('--hm-dock-h', height);
        html.style.setProperty('--es-a11y-cta-clearance', height);
    }
}

function initBar() {
    let waiting = false;
    const later = () => {
        if (!waiting) {
            waiting = true;
            setTimeout(() => {
                waiting = false;
                placeBar();
            }, 90);
        }
    };
    window.addEventListener('scroll', later, { passive: true });
    window.addEventListener('resize', later);
    placeBar();
}

/* ---- A platform admin's pills on the real posters (DiscoveryController::discoveryControls) ---- */

function initAdminPills() {
    const cards = all('#discover [data-discovery-event]');
    if (!cards.length || !/(?:^|;\s*)es_signed_in=1(?:;|$)/.test(document.cookie)) {
        return;
    }
    const ids = cards.map((card) => card.dataset.discoveryEvent).join(',');
    fetch(window.HomeDiscoveryControls + '?events=' + encodeURIComponent(ids), {
        credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' },
    }).then((response) => (response.status === 200 ? response.json() : null)).then((answer) => {
        if (!answer) {
            return;
        }
        if (answer.notice) {
            const notice = one('[data-discovery-notice]');
            notice.innerHTML = answer.notice;
            notice.hidden = false;
        }
        cards.forEach((card) => {
            const controls = answer.cards && answer.cards[card.dataset.discoveryEvent];
            if (controls) {
                card.insertAdjacentHTML('beforeend', controls.html);
                card.style.opacity = controls.dim ? '0.6' : '';
            }
        });
    }).catch(() => {});
}

/* ---- Everything that is pressed or typed ---- */

function initNames() {
    all('[data-hm-name]').forEach((input) => {
        input.addEventListener('focus', stopTour);
        // On a phone the keyboard leaves room for the sign and the box, and nothing between them.
        // Put back only when no name was typed, and not under a finger on its way to the button.
        if (input.id === 'hm-name') {
            input.addEventListener('focus', () => {
                if (small.matches && !page.classList.contains('is-naming')) {
                    page.classList.add('is-naming');
                    window.scrollTo({ top: 0, behavior: 'instant' });
                }
            });
            input.addEventListener('blur', () => setTimeout(() => {
                if (!state.name.trim() && input !== document.activeElement) {
                    page.classList.remove('is-naming');
                }
            }, 400));
        }
        input.addEventListener('input', () => {
            stopTour();
            state.name = input.value;
            lights.forEach((light) => { light.kick = 0.7; });
            drawName();
        });
        // Safari's Enter that ends a Japanese or Chinese word says isComposing false, and keyCode 229.
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && !event.isComposing && event.keyCode !== 229) {
                event.preventDefault();
                const claim = input.closest('[data-hm-claim]');
                if (claim) {
                    one('a[data-hm-keep]', claim).click();
                }
            }
        });
    });
}

function initPresses() {
    const presses = {
        '[data-hm-look]': (el) => chooseLook(el.dataset.hmLook, el),
        '[data-hm-cycle]': (el) => {
            const looks = Object.keys(data.looks);
            chooseLook(looks[(looks.indexOf(state.look) + 1) % looks.length], el);
        },
        '[data-hm-kind]': (el) => {
            stopTour();
            drawKind(el.dataset.hmKind);
        },
        '[data-hm-event]': sell,
        '[data-hm-ticket-close]': closeTicket,
        '[data-hm-design]': (el) => {
            stopTour();
            relight(el, () => drawDesign(el.dataset.hmDesign));
        },
        '[data-hm-skin]': (el) => drawSkin(el.dataset.hmSkin),
        '[data-hm-brief]': copyBrief,
        '[data-hm-follow]': (el) => {
            const on = el.getAttribute('aria-pressed') !== 'true';
            all('[data-hm-follow]').forEach((button) => button.setAttribute('aria-pressed', String(on)));
            say('[data-hm-follow] span', on ? 'Following' : 'Follow');
            did(on ? 'You have a follower. Write to all of them whenever you like.' : 'And one less.');
        },
        '[data-hm-ask]': () => did('Somebody wants to book you. The request waits for your yes.'),
        '[data-hm-share]': () => did(`One link to share: ${slugOf(state.name) || 'your-name'}${one('.hm-adr bdi').lastChild.textContent}`),
        '[data-hm-social]': (el) => did(`This opens your ${el.dataset.hmSocial}.`),
        '[data-hm-mail]': () => did('They are on your list, and hear about your next date by email.'),
        '[data-hm-time]': (el) => {
            stopTour();
            closeTicket();
            all('[data-hm-time]').forEach((other) => other.setAttribute('aria-pressed', String(other === el)));
            did(`Booked for ${el.textContent}. That time is off your page now.`);
        },
        // Their place among the real events leads to sign-up; with no name on it yet, to the box for one.
        '[data-hm-mine]': (el, event) => {
            if (!state.name.trim() && !own) {
                event.preventDefault();
                const input = one('#hm-name-again');
                input.focus({ preventScroll: true });
                input.scrollIntoView({ block: 'center', behavior: still ? 'auto' : 'smooth' });
            }
        },
        '[data-hm-save]': async () => {
            const link = document.createElement('a');
            link.href = URL.createObjectURL(await picture(shown(), data.looks[state.look].lights));
            link.download = (slugOf(state.name) || 'your-name') + '-in-lights.png';
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 5000);
        },
    };
    // The picture is the light's: without WebGL there is none to keep.
    one('[data-hm-save]').hidden = !document.createElement('canvas').getContext('webgl2');
    page.addEventListener('click', (event) => {
        Object.keys(presses).forEach((selector) => {
            const el = event.target.closest(selector);
            if (el) {
                presses[selector](el, event);
            }
        });
    });
}

function init() {
    [state.look] = Object.keys(data.looks);
    [state.kind] = Object.keys(data.kinds);
    addLight(one('.hm-hero'), { lines: () => (small.matches ? 3 : 2) });
    addLight(one('.hm-mast'), { lines: () => 2 });
    addLight(one('.hm-close'), { lines: () => (small.matches ? 3 : 2), floor: true });
    initRoom();
    flyer = initFlyer(page, data.flyer, shell);
    // With a flyer on the page, every way to sign-up takes it along.
    keepLinks.forEach(({ link }) => link.addEventListener('click', (event) => {
        if (flyer.isOn()) {
            event.preventDefault();
            flyer.keep(link);
        }
    }));
    initNames();
    initPresses();
    initTicket();
    initPoster();
    initFilm();
    initBar();
    initStreet(one('[data-hm-street]'), still);
    initAdminPills();

    // A browser that kept the field's text over a reload or Back: the page follows it.
    const kept = all('[data-hm-name]').find((input) => input.value);
    if (kept) {
        state.name = kept.value;
        tour = null;
    }
    document.fonts.load(font(100), 'A').catch(() => {}).then(() => {
        drawName();
        watch();
        if (tour) {
            initTour();
        }
        let width = window.innerWidth;
        let timer = 0;
        window.addEventListener('resize', () => {
            clearTimeout(timer);
            timer = setTimeout(() => {
                // A phone's address bar coming and going changes the height alone.
                if (window.innerWidth !== width || !small.matches) {
                    width = window.innerWidth;
                    room.stale = true;
                    drawName();
                }
            }, 120);
        });
    });
}

if (page && data.kinds) {
    init();
}
