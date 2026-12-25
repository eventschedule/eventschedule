/*
 * /pricing: pick what you need and your plan is marked; switch how you pay; and set the ticket
 * comparison's own numbers. Every figure comes from the same rates and formula as the server's
 * (fees.js, App\View\Marketing\PricingPage), so touching a control never changes an answer.
 */
import { all, onPress, one, press, write } from './bind.js';
import { aheadFrom, dollars, parts } from './fees.js';

/* ---- Which plan is mine ---- */

const tiers = one('[data-tiers]');
const names = { free: 'Free', pro: 'Pro', enterprise: 'Enterprise' };
const order = Object.keys(names);

onPress('data-need', (plan, button, buttons) => {
    button.setAttribute('aria-pressed', String(button.getAttribute('aria-pressed') !== 'true'));
    const picked = buttons.filter((other) => other.getAttribute('aria-pressed') === 'true').map((other) => order.indexOf(other.dataset.need));
    const mine = picked.length ? order[Math.max(...picked)] : null;

    all('[data-plan]', tiers).forEach((tier) => {
        const yours = tier.dataset.plan === mine;
        tier.dataset.mine = String(yours);
        one('[data-yours]', tier).hidden = !yours;
    });
    one('[data-popular]', tiers).hidden = mine !== null;
    write({ pick: mine
        ? `Your plan is ${names[mine]}, marked below.${mine === 'free' ? ' It never runs out.' : ''}`
        : 'Pick what you need and your plan is marked.' });
});

onPress('data-bill', (by, button, buttons) => {
    press(buttons, button);
    tiers.dataset.billBy = by;
});

/* ---- One ticket, there and here ---- */

const cut = one('[data-cut]');
const rates = JSON.parse(cut.dataset.rates);
const rivals = JSON.parse(cut.dataset.rivals);
const limits = { n: [10, 20000], p: [5, 1000] };
const event = { n: Number(cut.dataset.tickets), p: Number(cut.dataset.price), rival: Object.keys(rivals)[0] };

const cents = (amount) => Math.round(amount * 100 + 1e-6) / 100;
const count = (amount) => amount.toLocaleString('en-US', { minimumFractionDigits: amount % 1 ? 2 : 0, maximumFractionDigits: 2 });

function sentence(gap, name) {
    const first = aheadFrom(rates[event.rival], rates.eventschedule, rates.stripe, event.p, limits.n[1]);
    const from = first === 1 ? 'the first ticket' : `ticket ${count(first || 0)}`;
    if (Math.round(gap * 100) > 0) {
        return ['You keep ', dollars(gap), ` more on this one event, and you are ahead from ${from}.`];
    }
    if (Math.round(gap * 100) < 0) {
        return [`At this size ${name} costs less by `, dollars(-gap), first ? `. You are ahead from ${from}.` : '.'];
    }

    return ['At this size the two cost the same. Add a few tickets and you are ahead.', '', ''];
}

function draw() {
    const { n, p } = event;
    const { name, label } = rivals[event.rival];
    const sales = n * p;
    const theirs = parts(rates[event.rival], rates.stripe, n, p);
    const ours = parts(rates.eventschedule, rates.stripe, n, p);
    const gap = theirs.total - ours.total;
    const [say1, say2, say3] = sentence(gap, name);

    // To the cent, and the three parts of a ticket always come to its price.
    const theirKeep = cents(p - theirs.total / n);
    const theirTake = cents((theirs.fees + theirs.plan) / n);
    const ourKeep = cents(p - ours.total / n);
    const ourPlan = cents(ours.plan / n);
    const share = (amount) => Math.min(100, (amount / sales) * 100);

    write({
        rival: name, rate: label, no: String(n).padStart(4, '0'), face: dollars(p), tickets: count(n), each: count(p),
        theirKeep: dollars(theirKeep), theirTake: dollars(theirTake), theirCard: dollars(p - theirKeep - theirTake),
        ourKeep: dollars(ourKeep), ourPlan: dollars(ourPlan), ourCard: dollars(p - ourKeep - ourPlan),
        say1, say2, say3,
        theirWorth: count(Math.ceil(Number((theirs.total / p).toFixed(6)))), ourWorth: count(Math.ceil(Number((ours.total / p).toFixed(6)))),
        theirCost: dollars(theirs.total), ourCost: dollars(ours.total),
        sales: dollars(sales), theirFees: dollars(-theirs.fees), theirPlan: dollars(-theirs.plan),
        theirProcessing: dollars(-theirs.processing), ourProcessing: dollars(-ours.processing),
        theirNight: dollars(sales - theirs.total), ourNight: dollars(sales - ours.total),
    }, cut);

    const pieces = { theirCard: theirs.processing, theirTake: theirs.fees + theirs.plan, ourCard: ours.processing };
    all('[data-share]', cut).forEach((piece) => { piece.style.flexBasis = `${share(pieces[piece.dataset.share])}%`; });
    // A narrow stub has no room for its figure, which the line under the ticket says anyway.
    one('[data-fee]', cut).hidden = share(pieces.theirTake) <= 7;
    one('[data-bar="their"]', cut).style.setProperty('--p', `${share(theirs.total)}%`);
    one('[data-bar="our"]', cut).style.setProperty('--p', `${share(ours.total)}%`);
    one('[data-gap]', cut).style.color = gap > 0 ? 'var(--ok)' : 'inherit';
}

onPress('data-rival', (key, button, buttons) => {
    press(buttons, button);
    event.rival = key;
    draw();
}, cut);

all('[data-slide]', cut).forEach((range) => {
    const key = range.dataset.slide;
    const box = one(`[data-type="${key}"]`, cut);

    range.addEventListener('input', () => {
        event[key] = Number(range.value);
        box.value = count(event[key]);
        draw();
    });

    box.addEventListener('input', () => {
        const typed = key === 'n'
            ? box.value.replace(/\D/g, '').slice(0, 5)
            : box.value.replace(/[^\d.]/g, '').replace(/^(\d*\.\d{0,2}).*$/, '$1').slice(0, 7);
        box.value = typed;
        if (Number(typed) > 0) {
            event[key] = Math.min(limits[key][1], Math.max(limits[key][0], Number(typed)));
            range.value = event[key];
            range.dispatchEvent(new Event('daylight:fill'));
            draw();
        }
    });
    // What was typed is put in range, and written the way the page writes a number, on leaving.
    box.addEventListener('blur', () => { box.value = count(event[key]); });
    box.addEventListener('keydown', (pressed) => pressed.key === 'Enter' && box.blur());
});
