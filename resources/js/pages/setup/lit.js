/*
 * The lit sentence of a request's page. The server printed the visitor's own words with each part that
 * became something already a link, and lit; play() puts the lights out and lights them again as the
 * steps come, and a press on one says what it became and shows it. Every word here is the server's.
 */
import { all, one } from '../daylight/bind.js';

const STEP = 420;
const wait = (ms) => new Promise((done) => { setTimeout(done, ms); });

/** What the one place under the sentence says. */
export function say(root, title, text = '', beat = false) {
    const words = document.createElement('div');
    words.append(Object.assign(document.createElement('b'), { textContent: title }), Object.assign(document.createElement('p'), { textContent: text }));
    one('[data-now]', root).replaceChildren(...(beat ? [Object.assign(document.createElement('i'), { className: 'sqr' })] : []), words);
    return words;
}

const made = (root, ref) => all(`.site [data-ref="${CSS.escape(ref)}"]`, root);

/** One phrase after another, a step at a time. Resolves when it has; the page is still `playing`, for whoever asked to end with its own change. */
export async function play(root, steps, putting) {
    const now = one('[data-now]', root);
    const marks = [...now.childNodes];
    const lit = (el) => el.closest('.given li') || el;
    const phrases = all('[data-phrase]', root);
    phrases.forEach((el) => lit(el).classList.remove('on'));
    root.classList.add('playing');
    now.setAttribute('aria-busy', 'true');

    for (const { line, refs } of [...steps, { line: putting, refs: null }]) {
        const mine = phrases.filter((el) => !lit(el).matches('.on') && (!refs || refs.includes(el.dataset.ref)));
        if (!refs && !mine.length) break;
        say(root, line, '', true);
        (refs || []).filter((ref) => !mine.some((el) => el.dataset.ref === ref)).forEach((ref) => made(root, ref).forEach((it) => it.classList.add('in')));
        for (const el of mine) {
            lit(el).classList.add('on');
            made(root, el.dataset.ref).forEach((it) => it.classList.add('in'));
            await wait(STEP);
        }
        await wait(Math.max(0, 750 - mine.length * STEP));
    }
    await wait(400);
    now.replaceChildren(...marks);
    now.removeAttribute('aria-busy');
}

export function answerPresses(calm, see) {
    document.addEventListener('click', (event) => {
        const el = event.target.closest('[data-phrase]');
        const root = el?.closest('[data-setup]');
        if (!root || root.matches('.playing')) return;
        event.preventDefault();
        all('[aria-current]', root).forEach((it) => it.removeAttribute('aria-current'));
        all('.hit', root).forEach((it) => it.classList.remove('hit'));
        el.setAttribute('aria-current', 'true');
        const words = say(root, el.dataset.became, el.dataset.more);

        const there = el.dataset.state === 'done' ? made(root, el.dataset.ref) : [one(`#made-${CSS.escape(el.dataset.ref)}`, root)].filter(Boolean);
        const here = there.filter((it) => it.getClientRects().length);
        here.forEach((it) => it.classList.add('hit'));
        const seen = here[0]?.getBoundingClientRect();
        if (!seen || (seen.top > 70 && seen.bottom < window.innerHeight - 90)) return;
        const go = Object.assign(document.createElement('button'), { type: 'button', className: 'text', textContent: see });
        go.addEventListener('click', () => here[0].scrollIntoView({ block: 'center', behavior: calm ? 'auto' : 'smooth' }));
        words.append(go);
    });
}
