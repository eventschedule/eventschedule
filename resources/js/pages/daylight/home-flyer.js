/*
 * "Drop a flyer": one of ours, or the visitor's own dropped, chosen or pasted anywhere on the page.
 *
 * Their own is shrunk here and read by AI (HomeFlyerController::read), and what it says is written on
 * the box and on the example page. "Change something" opens it in fields, which is also what happens
 * where nothing could be read (a limit, a captcha, no AI on this install). Nothing is kept before
 * "Claim it free" is pressed (HomeFlyerController::keep). What a flyer says is a stranger's text: it
 * reaches the page as a field's value or as textContent, never as markup.
 */
import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.min.css';
import { shrinkImage } from '../../image-shrink.js';
import { captcha, clock } from './flyer-help.js';
import { all, one, press, write } from './bind.js';

const FIELDS = ['title', 'date', 'start', 'venue', 'price'];
// Read off the flyer and sent on, without a field of their own.
const UNSEEN = ['end', 'address', 'link'];
const NOT_OPENED = 'We could not open that. Try a photo or a screenshot.';

function dayOf(date) {
    const day = new Date(`${date}T12:00:00`);
    const as = (options) => day.toLocaleDateString('en-US', options);

    return `${as({ weekday: 'short' })} ${day.getDate()} ${as({ month: 'short' })}`;
}

export function initFlyer(urls, shell) {
    const box = one('[data-dropin]');
    const hero = one('[data-hero-stage]');
    const fields = one('[data-flyer-fields]');
    const change = one('[data-flyer-change]');
    const claims = all('[data-claim]');
    const samples = all('[data-sample]');
    const input = Object.fromEntries(FIELDS.map((key) => [key, one(`[data-f="${key}"]`)]));
    const picker = flatpickr(input.date, { dateFormat: 'Y-m-d', altInput: true, altFormat: 'M j, Y', minDate: 'today', disableMobile: true, onChange: () => draw() });
    let flyer = null;
    let unseen = {};
    let about = '';
    let turn = 0;
    let held = null;
    let sending = false;
    // The link the last flyer gave the page: the next one's takes its place, a typed one stays.
    let lent = '';

    const set = (key, value) => (key === 'date' ? picker.setDate(value || null) : (input[key].value = value));
    const value = (key) => input[key].value.trim();
    const hint = (text) => write({ flyerHint: text });

    /** Puts a picture in the box and on the wall, and shows the parts that go with it. */
    function show(kind, src, alt) {
        box.dataset.has = kind;
        all('[data-for]', box).forEach((el) => { el.hidden = !el.dataset.for.split(' ').includes(kind); });
        all('[data-flyer-picture]').forEach((img) => {
            img.src = src;
            img.hidden = false;
        });
        one('.drop-pic img').alt = alt;
        one('[data-mine]').classList.add('up');
        hero.classList.toggle('again');
        write({ flyerButton: kind === 'own' ? 'Choose another' : 'Choose your own', linkSays: 'Now pick your link' });
        hint('');
        one('[data-flyer-kept]').hidden = kind !== 'own';
        change.hidden = true;
        fields.hidden = true;
        one('[data-flyer-facts]').hidden = false;
        one('[data-flyer-wait]').hidden = true;
        hero.classList.remove('reading-now');
    }

    function unname() {
        if (lent && claims[0].value === lent) {
            claims[0].value = '';
            claims[0].dispatchEvent(new Event('input'));
        }
        lent = '';
    }

    function drop() {
        turn++;
        if (flyer) {
            URL.revokeObjectURL(flyer.url);
            flyer = null;
        }
        unname();
    }

    function sample(key) {
        if (sending) {
            return;
        }
        drop();
        const page = shell.pages[key];
        const [event] = page.events;
        show('sample', event.img, `${event.title} poster`);
        press(samples, samples.find((button) => button.dataset.sample === key));
        write({ flyerSays: 'Read from the flyer', flyerTitle: event.title, flyerWhen: event.when, flyerWhere: page.name, flyerPrice: event.price });
        shell.sample(key);
    }

    /** What the fields say, on the box and on the page. */
    function draw() {
        if (!flyer) {
            return;
        }
        const when = [value('date') && dayOf(value('date')), value('start') && clock(value('start'))].filter(Boolean).join(', ');
        const missing = 'Not on the flyer';
        write({ flyerTitle: value('title') || "That's a good one.", flyerWhen: when || missing, flyerWhere: value('venue') || unseen.address || missing, flyerPrice: value('price') || missing });
        shell.own({ img: flyer.url, whole: flyer.whole, title: value('title') || 'Your event', when: when || 'The day it is on', price: value('price') });
    }

    function edit() {
        fields.hidden = false;
        one('[data-flyer-facts]').hidden = true;
        change.hidden = true;
    }

    async function read(mine) {
        const token = await captcha(one('[data-flyer-captcha]'), urls.captcha);
        if (mine !== turn) {
            return null;
        }
        const body = new FormData();
        body.append('image', flyer.blob, 'flyer.jpg');
        body.append('website', one('[name="website"]', fields).value);
        body.append('cf-turnstile-response', token);
        const response = await fetch(urls.read, { method: 'POST', body, credentials: 'omit', headers: { Accept: 'application/json' }, signal: AbortSignal.timeout ? AbortSignal.timeout(40000) : undefined });

        return response.ok ? (await response.json()).flyer : null;
    }

    async function open(file) {
        let blob = await shrinkImage(file, 1600, 0.86);
        if (blob.size > 1_900_000) {
            blob = await shrinkImage(file, 1400, 0.7);
        }
        const img = new Image();
        img.src = URL.createObjectURL(blob);
        await img.decode();
        const ratio = img.naturalWidth / img.naturalHeight;

        return { blob, url: img.src, side: Math.max(img.naturalWidth, img.naturalHeight), whole: ratio < 0.68 || ratio > 0.92 };
    }

    async function take(file) {
        if (!file || sending) {
            return;
        }
        if (file.type === 'application/pdf') {
            hint('That is a PDF. Take a screenshot of it, and drop that.');
            return;
        }
        const next = await open(file).catch(() => null);
        if (!next || next.side < 200) {
            if (next) {
                URL.revokeObjectURL(next.url);
            }
            hint(next ? 'That picture is very small. Try a larger one.' : NOT_OPENED);
            return;
        }
        drop();
        flyer = next;
        const mine = turn;
        unseen = {};
        about = '';
        FIELDS.forEach((key) => set(key, ''));
        press(samples, null);
        show('own', flyer.url, 'The flyer you added');
        write({ flyerSays: 'Reading your flyer' });
        draw();
        one('[data-flyer-facts]').hidden = true;
        one('[data-flyer-wait]').hidden = false;
        hero.classList.add('reading-now');

        const said = await read(mine).catch(() => null);
        if (mine !== turn) {
            return;
        }
        hero.classList.remove('reading-now');
        one('[data-flyer-wait]').hidden = true;
        FIELDS.forEach((key) => said && said[key] && set(key, said[key]));
        UNSEEN.forEach((key) => { unseen[key] = (said && said[key]) || ''; });
        about = (said && said.about) || '';
        const name = said && (said.page || said.title);
        if (name && !claims[0].value) {
            claims[0].value = name;
            claims[0].dispatchEvent(new Event('input'));
            lent = claims[0].value;
        }
        const found = FIELDS.some(value);
        write({ flyerSays: found ? 'Read from the flyer' : 'Flyer added' });
        one('[data-flyer-facts]').hidden = !found;
        change.hidden = !found;
        if (!found) {
            edit();
            hint('We could not read this one. Tell us what it says.');
        }
        draw();
    }

    async function keep(button) {
        if (sending) {
            return;
        }
        if (!value('title')) {
            edit();
            hint('What is the event called?');
            input.title.focus();
            return;
        }
        sending = true;
        button.setAttribute('aria-busy', 'true');
        hint('Setting up your page.');
        const body = new FormData();
        const sent = { ...unseen, ...Object.fromEntries(FIELDS.map((key) => [key, value(key)])) };
        Object.entries(sent).forEach(([key, text]) => text && body.append(key, text));
        const slug = claims[0].value;
        body.append('page_name', slug ? one('[data-t="siteName"]').textContent : '');
        body.append('page_about', about);
        body.append('design', urls.design);
        body.append('website', one('[name="website"]', fields).value);
        body.append('image', flyer.blob, 'flyer.jpg');
        let message = 'Something went wrong. Try again in a moment.';
        try {
            const response = await fetch(urls.keep, { method: 'POST', body, credentials: 'omit', headers: { Accept: 'application/json' } });
            const answer = await response.json();
            if (response.ok && answer.url) {
                // The homepage's measure goes with them (daylight/hero-picker).
                const to = new URL(answer.url);
                if (window.esHero) {
                    to.searchParams.set('hero', window.esHero.key);
                }
                window.location.href = to;
                return;
            }
            message = answer.message || message;
        } catch {
            // Said below.
        }
        sending = false;
        button.removeAttribute('aria-busy');
        hint(message);
        box.scrollIntoView({ block: 'center' });
    }

    one('#flyer').addEventListener('change', (event) => {
        const [file] = event.target.files;
        event.target.value = '';
        take(file);
    });
    samples.forEach((button) => button.addEventListener('click', () => sample(button.dataset.sample)));
    change.addEventListener('click', () => {
        edit();
        input.title.focus();
    });
    fields.addEventListener('input', draw);
    // With their flyer on the page, claiming a link takes the flyer along.
    all('[data-claim-form]').forEach((form) => form.addEventListener('submit', (event) => {
        if (flyer) {
            event.preventDefault();
            keep(one('button[type="submit"]', form));
        }
    }));

    /* One of ours can be carried over too. */
    all('[data-sample-drag]').forEach((poster) => {
        poster.addEventListener('dragstart', (event) => {
            held = poster.dataset.sampleDrag;
            event.dataTransfer.effectAllowed = 'copy';
            event.dataTransfer.setData('text/plain', held);
        });
        poster.addEventListener('dragend', () => {
            held = null;
            box.classList.remove('over');
        });
    });
    // The whole window is the box while a file is held over it. A dragenter comes for every element on
    // the way, so it is the last dragover that says whether it is still there.
    let gone = 0;
    window.addEventListener('dragover', (event) => {
        const file = event.dataTransfer && Array.from(event.dataTransfer.types).includes('Files');
        if (file || (held && box.contains(event.target))) {
            event.preventDefault();
            box.classList.add('over');
            clearTimeout(gone);
            gone = setTimeout(() => box.classList.remove('over'), 400);
        }
    });
    window.addEventListener('drop', (event) => {
        const [file] = event.dataTransfer ? event.dataTransfer.files : [];
        if (file || held) {
            event.preventDefault();
            box.classList.remove('over');
            if (file) {
                box.scrollIntoView({ block: 'nearest' });
                take(file);
            } else if (box.contains(event.target)) {
                sample(held);
            }
        }
    });
    window.addEventListener('paste', (event) => {
        const file = Array.from(event.clipboardData ? event.clipboardData.files : []).find((item) => item.type.startsWith('image/'));
        // Words copied from a spreadsheet bring a picture of themselves along.
        const words = event.target.closest('input') && event.clipboardData.getData('text/plain');
        if (file && !words) {
            event.preventDefault();
            take(file);
        }
    });
    // Back from the sign-up page, as the browser kept it.
    window.addEventListener('pageshow', () => {
        sending = false;
        all('[aria-busy]').forEach((el) => el.removeAttribute('aria-busy'));
    });
}
