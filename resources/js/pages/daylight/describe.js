/*
 * "Describe it": the box at the top of the homepage (marketing/daylight/describe, while
 * App\Services\Setups\DescribeIt is on). It takes words, pictures or both, and an email, and sends
 * them to SetupRequestController::send(), which answers with the page to go to.
 *
 * Nothing leaves the page before the button is pressed: the ticks under "It helps to say" are worked
 * out here. The words are kept in the tab (sessionStorage) so that a reload or Back finds them, and
 * are forgotten once sent. A flyer for one event goes the way it always did (home-flyer.js), shown in
 * the box's place; while the box is up, a picture dropped or pasted on the page is the box's.
 */
import { shrinkImage } from '../../image-shrink.js';
import { captcha } from './flyer-help.js';
import { all, one } from './bind.js';
import { canTell, says } from './describe-says.js';

const config = JSON.parse(one('#describe-config').textContent);
const KEPT = 'es_describe';
const SAY = {
    needWords: 'Write a sentence or two first, or add a picture.',
    needEmail: 'Where should we send it? Type your email.',
    full: `${config.most} pictures is the most for now.`,
    notOpened: 'We could not open one of those. Try a photo or a screenshot.',
    wrong: 'Something went wrong. Try again in a moment.',
    sending: 'Sending',
};

const form = one('[data-setbox]');
const page = document.documentElement;
const words = one('[data-words]', form);
const email = one('[data-email]', form);
const button = one('[data-send]', form);
const thumbs = one('[data-thumbs]', form);
const oops = one('[data-oops]', form);
const doors = one('[data-doors]');
const flyerWay = one('[data-flyer-way]');
const sendingSays = one('[data-sending]', form);
const still = one('[data-still]', form);
const growsAlone = window.CSS && CSS.supports('field-sizing', 'content');

let pictures = [];
let typing = 0;
let sending = false;

const calm = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const describing = () => !form.hidden;

function complain(text) {
    oops.textContent = text || '';
    oops.hidden = !text;
}

function remember() {
    try {
        sessionStorage.setItem(KEPT, JSON.stringify({ words: words.value, email: email.value }));
    } catch {
        // A private window may not keep anything: the box still works.
    }
}

/** The box as tall as its words, up to a point, and the ticks. */
function look() {
    form.classList.toggle('has', words.value.trim() !== '' || pictures.length > 0);
    const said = says(words.value, config.languages);
    one('.helps', form).classList.toggle('no-boxes', !canTell(words.value));
    all('[data-help]', form).forEach((li) => li.classList.toggle('on', said[li.dataset.help]));
    if (growsAlone) {
        return;
    }
    words.style.height = 'auto';
    words.style.height = `${Math.min(words.scrollHeight, window.innerWidth < 641 ? 190 : 330)}px`;
}

/* ---- Pictures ---- */

/** One picture in the box. Each is drawn once, so that only what has just landed lands. */
function thumb(picture, at) {
    const li = document.createElement('li');
    li.style.setProperty('--n', Math.min(at, 3));
    const img = new Image();
    img.src = picture.url;
    img.alt = picture.name;
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.setAttribute('aria-label', `Remove ${picture.name || 'this picture'}`);
    remove.textContent = '\u00D7';
    remove.addEventListener('click', () => {
        URL.revokeObjectURL(picture.url);
        pictures = pictures.filter((other) => other !== picture);
        draw();
        words.focus();
    });
    li.append(img, remove);

    return li;
}

/** Their last picture on the wall beside the box, where a flyer hangs too (home-flyer.js). */
function hang() {
    const last = pictures[pictures.length - 1];
    const poster = one('[data-mine]');
    poster.classList.toggle('up', !!last);
    const picture = one('img', poster);
    picture.hidden = !last;
    if (last) {
        picture.src = last.url;
    }
}

function draw() {
    const fresh = pictures.filter((picture) => !picture.li);
    fresh.forEach((picture, at) => {
        picture.li = thumb(picture, at);
    });
    Array.from(thumbs.children).forEach((li) => pictures.some((picture) => picture.li === li) || li.remove());
    thumbs.append(...fresh.map((picture) => picture.li));
    thumbs.hidden = pictures.length === 0;
    hang();
    one('[data-small]', form).hidden = pictures.length > 0;
    one('[data-small-pictures]', form).hidden = pictures.length === 0;
    look();
}

/** As it will be sent. A small PNG goes as it is, because a logo drawn again as a JPEG loses its clear ground. */
async function ready(file) {
    if (file.type === 'image/png' && file.size < 1_200_000) {
        return file;
    }
    const blob = await shrinkImage(file, 1600, 0.86);

    return blob.size > config.kb * 1024 ? shrinkImage(file, 1400, 0.7) : blob;
}

async function take(files) {
    if (sending) {
        return;
    }
    const images = Array.from(files).filter((file) => file.type.startsWith('image/') || /\.(heic|heif)$/i.test(file.name));
    const room = config.most - pictures.length;
    let failed = images.length === 0;
    for (const file of images.slice(0, room)) {
        try {
            const blob = await ready(file);
            pictures.push({ blob, url: URL.createObjectURL(blob), name: file.name });
        } catch {
            failed = true;
        }
    }
    complain(failed ? SAY.notOpened : images.length > room ? SAY.full : '');
    draw();
}

one('[data-pictures]', form).addEventListener('change', async (event) => {
    const files = Array.from(event.target.files);
    event.target.value = '';
    await take(files);
});

// Heard on the way down, so that home-flyer.js, which listens to the same window, never sees what is the box's.
const holdsFiles = (data) => !!data && Array.from(data.types).includes('Files');
let gone = 0;
window.addEventListener('dragover', (event) => {
    if (describing() && holdsFiles(event.dataTransfer)) {
        event.preventDefault();
        event.stopImmediatePropagation();
        form.classList.add('over');
        clearTimeout(gone);
        gone = setTimeout(() => form.classList.remove('over'), 400);
    }
}, true);
window.addEventListener('drop', (event) => {
    if (describing() && holdsFiles(event.dataTransfer)) {
        event.preventDefault();
        event.stopImmediatePropagation();
        form.classList.remove('over');
        take(event.dataTransfer.files);
    }
}, true);
window.addEventListener('paste', (event) => {
    const images = Array.from(event.clipboardData ? event.clipboardData.files : []).filter((file) => file.type.startsWith('image/'));
    if (!describing() || !images.length) {
        return;
    }
    event.stopImmediatePropagation();
    // Words copied from a spreadsheet bring a picture of themselves along.
    if (!event.clipboardData.getData('text/plain')) {
        event.preventDefault();
        take(images);
    }
}, true);

/* ---- The examples ---- */

async function example(key) {
    const run = ++typing;
    const { words: text, pictures: urls } = config.examples[key];
    complain('');
    pictures.forEach((picture) => URL.revokeObjectURL(picture.url));
    pictures = [];
    draw();
    const files = await Promise.all(urls.map(async (url) => {
        const blob = await (await fetch(url)).blob();
        return new File([blob], url.split('/').pop().split('?')[0], { type: blob.type });
    })).catch(() => []);
    if (run !== typing) {
        return;
    }
    if (files.length) {
        await take(files);
    }
    let at = calm() ? text.length : 0;
    const step = () => {
        if (run !== typing) {
            return;
        }
        at = Math.min(text.length, at + 4);
        words.value = text.slice(0, at);
        look();
        if (at < text.length) {
            setTimeout(step, 14);
        } else {
            remember();
        }
    };
    step();
}

all('[data-example]', form).forEach((chip) => chip.addEventListener('click', () => example(chip.dataset.example)));

/* ---- Writing ---- */

words.addEventListener('input', () => {
    typing++;
    complain('');
    look();
    remember();
});
email.addEventListener('input', () => {
    complain('');
    remember();
});
// The cookie question waits while somebody writes: a phone's keyboard moves the page, and it would
// come up over the box (marketing/daylight/home).
form.addEventListener('focusin', () => page.classList.add('describing', 'first-look'));
form.addEventListener('focusout', (event) => form.contains(event.relatedTarget) || page.classList.remove('describing'));

/* ---- A flyer, on its own ---- */

const flyer = one('#flyer');
function flyerMode(on) {
    form.hidden = on;
    doors.hidden = on;
    flyerWay.hidden = !on;
}
one('[data-door-flyer]').addEventListener('click', () => flyer.click());
flyer.addEventListener('change', () => flyer.files.length && flyerMode(true), true);
one('[data-door-back]').addEventListener('click', () => {
    flyerMode(false);
    words.focus();
});

// The page of a request we could not take sends its visitor here for the flyer.
if (window.location.hash === '#upload') {
    flyerMode(true);
}

/* ---- Sending ---- */

let slow = 0;

/** While it goes: nothing they wrote leaves and nothing moves, but nothing can be changed either. */
function busy(on) {
    sending = on;
    form.setAttribute('aria-busy', String(on));
    words.readOnly = on;
    email.readOnly = on;
    sendingSays.textContent = on ? SAY.sending : '';
    still.hidden = true;
    clearTimeout(slow);
    if (on && pictures.length) {
        slow = setTimeout(() => {
            still.hidden = false;
        }, 8000);
    }
}

async function send() {
    const body = new FormData();
    body.append('words', words.value.trim());
    body.append('email', email.value.trim());
    body.append('website', one('[name="website"]', form).value);
    body.append('door', 'words');
    body.append('language', navigator.language || '');
    body.append('timezone', Intl.DateTimeFormat().resolvedOptions().timeZone || '');
    pictures.forEach((picture) => body.append('pictures[]', picture.blob, picture.blob.type === 'image/png' ? 'picture.png' : 'picture.jpg'));
    body.append('cf-turnstile-response', await captcha(one('[data-setbox-captcha]', form), config.captcha));
    const response = await fetch(config.send, { method: 'POST', body, credentials: 'omit', headers: { Accept: 'application/json' } });
    const answer = await response.json();
    if (!response.ok || !answer.url) {
        const refused = new Error(answer.message || SAY.wrong);
        refused.field = Object.keys(answer.errors || {})[0];
        throw refused;
    }

    return answer.url;
}

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (sending) {
        return;
    }
    if (!words.value.trim() && !pictures.length) {
        complain(SAY.needWords);
        words.focus();
        return;
    }
    form.classList.add('has');
    if (!/^\S+@\S+\.\S+$/.test(email.value.trim())) {
        complain(SAY.needEmail);
        email.focus();
        return;
    }
    complain('');
    busy(true);
    try {
        const url = await send();
        document.dispatchEvent(new Event('es:described')); // the homepage's press (hero-picker.blade.php)
        try {
            sessionStorage.removeItem(KEPT);
        } catch {
            // As in remember().
        }
        window.location.href = url;
    } catch (error) {
        busy(false);
        // What the server says is written for people; what the browser says ("Failed to fetch") is not.
        complain(error.constructor === Error ? error.message : SAY.wrong);
        (error.field === 'email' ? email : words).focus({ preventScroll: true });
    }
});

// Back from the page it led to.
window.addEventListener('pageshow', () => busy(false));

/* ---- The button at the top: outlined while the box is on screen, and after that the way back to it ---- */

const start = one('.nav-end .btn.go.sm');
if (start && window.IntersectionObserver) {
    new IntersectionObserver(([seen]) => start.classList.toggle('is-back', !seen.isIntersecting && describing())).observe(form);
    start.addEventListener('click', (event) => {
        if (start.matches('.is-back')) {
            event.preventDefault();
            form.scrollIntoView({ block: 'center', behavior: calm() ? 'auto' : 'smooth' });
            words.focus({ preventScroll: true });
        }
    });
}

/* ---- What was here before a reload ---- */

try {
    const kept = JSON.parse(sessionStorage.getItem(KEPT) || '{}');
    words.value = words.value || kept.words || '';
    email.value = email.value || kept.email || '';
} catch {
    // Nothing kept.
}
look();
if (document.fonts) {
    document.fonts.ready.then(look);
}
