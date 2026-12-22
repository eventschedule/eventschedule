/*
 * "Drop your flyer here": a flyer dropped, chosen or pasted anywhere on the homepage becomes the
 * page in the preview, in its own colours, and "Make it real" takes all of it to sign-up.
 *
 * There is no form. The picture is shrunk and its colours taken here, so the page is there at once,
 * and what AI reads off it (HomeFlyerController::read) writes itself onto the page. A press on any
 * word opens that one thing beside it, which is also how the page is written where the server says
 * no (a limit, a captcha, no AI on this install). Nothing is kept before the button is pressed
 * (HomeFlyerController::keep). What the flyer says is a stranger's text: it reaches the page as a
 * field's value or as textContent, never as markup.
 */
import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.min.css';
import { shrinkImage } from '../../image-shrink.js';

const FIELDS = ['about', 'title', 'date', 'start', 'end', 'venue', 'address', 'price', 'link'];
const NOT_OPENED = 'That picture could not be opened. Try a JPG or a PNG.';
const TYPE_IT = 'We could not read this one. Press the page to write on it.';
const BLANK = { about: 'Say what you put on', name: 'Your event', day: 'Pick a day', time: 'Add the time', where: 'Add the place', chip: 'Add the price' };

/* ---- Its colours ---- */

const hexOf = (h, s, l) => {
    const f = (n) => {
        const k = (n + h * 12) % 12;

        return Math.round(255 * (l - s * Math.min(l, 1 - l) * Math.max(-1, Math.min(k - 3, 9 - k, 1)))).toString(16).padStart(2, '0');
    };

    return `#${f(0)}${f(8)}${f(4)}`;
};

/** The three strongest hues of a picture, as light: bright enough to shine and never grey. */
export function coloursOf(pixels) {
    const BINS = 36;
    const hues = Array.from({ length: BINS }, () => ({ weight: 0, s: 0, x: 0, y: 0 }));
    let seen = 0;
    for (let i = 0; i < pixels.length; i += 4) {
        const [r, g, b] = [pixels[i] / 255, pixels[i + 1] / 255, pixels[i + 2] / 255];
        const max = Math.max(r, g, b);
        const range = max - Math.min(r, g, b);
        seen++;
        if (max < 0.16 || range < 0.12) {
            continue;
        }
        const h = (max === r ? ((g - b) / range + 6) % 6 : max === g ? (b - r) / range + 2 : (r - g) / range + 4) / 6;
        const bin = hues[Math.floor(h * BINS) % BINS];
        // Range and not saturation: a dark brown is saturated and still nobody's idea of its colour.
        const weight = range * range * max;
        bin.weight += weight;
        bin.s += weight * (range / max);
        bin.x += weight * Math.cos(h * Math.PI * 2);
        bin.y += weight * Math.sin(h * Math.PI * 2);
    }
    const strongest = hues.filter((bin) => bin.weight > seen * 0.0012).sort((a, b) => b.weight - a.weight);
    if (!strongest.length) {
        return ['#94a3b8', '#e2e8f0', '#cbd5e1'];
    }
    const picked = [];
    strongest.forEach((bin) => {
        const hue = (Math.atan2(bin.y, bin.x) / (Math.PI * 2) + 1) % 1;
        const apart = picked.every((other) => Math.min(Math.abs(other.hue - hue), 1 - Math.abs(other.hue - hue)) > 0.09);
        if (picked.length < 3 && apart && (!picked.length || bin.weight > strongest[0].weight * 0.06)) {
            picked.push({ hue, s: Math.min(0.96, Math.max(0.62, bin.s / bin.weight)) });
        }
    });
    // One colour makes three: its neighbours on either side.
    const [first] = picked;
    [0.07, 0.93].forEach((turn) => {
        if (picked.length < 3) {
            picked.push({ hue: (first.hue + turn) % 1, s: first.s });
        }
    });
    const light = (hue, i) => (hue > 0.55 && hue < 0.8 ? 0.62 : 0.54) + (i === 1 ? 0.05 : 0);

    return picked.map(({ hue, s }, i) => hexOf(hue, s, light(hue, i)));
}

/** The same colours by day, under near-black type. */
export function dayOf(colours) {
    return colours.slice(0, 2).map((hex) => {
        let c = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
        const lum = () => c.map((v) => ((v / 255) ** 2.2)).reduce((sum, v, i) => sum + v * [0.2126, 0.7152, 0.0722][i], 0);
        while (lum() < 0.36) {
            c = c.map((v) => v + (255 - v) * 0.1);
        }

        return '#' + c.map((v) => Math.round(v).toString(16).padStart(2, '0')).join('');
    });
}

async function open(blob) {
    const img = new Image();
    img.src = URL.createObjectURL(blob);
    await img.decode();
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 72;
    const context = canvas.getContext('2d', { willReadFrequently: true });
    context.drawImage(img, 0, 0, 72, 72);

    return { blob, url: img.src, ratio: img.naturalWidth / img.naturalHeight, side: Math.max(img.naturalWidth, img.naturalHeight), colours: coloursOf(context.getImageData(0, 0, 72, 72).data) };
}

/* ---- The captcha: its script is asked for with the first flyer, and shows itself only if it must ---- */

let widget = null;

function captcha(box, siteKey) {
    if (!siteKey) {
        return Promise.resolve('');
    }
    return new Promise((done) => {
        const answer = (token) => done(token || '');
        setTimeout(answer, 45000);
        const run = () => {
            if (widget !== null) {
                window.turnstile.remove(widget);
            }
            widget = window.turnstile.render(box, { sitekey: siteKey, appearance: 'interaction-only', theme: 'dark', callback: answer, 'error-callback': () => answer(''), 'unsupported-callback': () => answer('') });
        };
        if (window.turnstile) {
            run();
            return;
        }
        const script = document.createElement('script');
        script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
        script.onload = run;
        script.onerror = () => answer('');
        document.head.append(script);
    });
}

/* ---- The words of a date ---- */

const clock = (time) => {
    const [h, m] = time.split(':').map(Number);

    return `${h % 12 || 12}${m ? ':' + String(m).padStart(2, '0') : ''} ${h < 12 ? 'AM' : 'PM'}`;
};

/** A flyer's event in the shape the page's examples have (App\View\Marketing\HomePage::poster()). */
function eventFrom(value, url) {
    const day = value.date ? new Date(value.date + 'T12:00:00') : null;
    const as = (options) => (day ? day.toLocaleDateString('en-US', options) : '');
    const event = {
        own: true,
        img: url,
        about: value.about,
        name: value.title,
        price: value.price,
        act: 'Tickets',
        chip: value.price,
        time: value.start ? clock(value.start) + (value.end ? ' to ' + clock(value.end) : '') : '',
        date: as({ weekday: 'short', month: 'short', day: 'numeric' }),
        day: as({ weekday: 'long', month: 'long', day: 'numeric' }),
        week: as({ weekday: 'long' }) || 'Pick a day',
        month: as({ month: 'long' }),
        dow: as({ weekday: 'short' }),
        mon: as({ month: 'short' }),
        num: day ? String(day.getDate()) : '?',
        where: value.venue || value.address,
        place: value.address || value.venue,
    };
    // What nobody has said yet is asked for in its own place, and never sent (keep() reads the fields).
    event.blank = Object.keys(BLANK).filter((key) => !event[key]);
    event.blank.forEach((key) => { event[key] = BLANK[key]; });

    return event;
}

/**
 * @param page   the homepage's element
 * @param urls   read, keep and the captcha's site key (window.HomePage.flyer)
 * @param shell  what the page does with it: show(flyer, event, from), update(event), written(): it
 *               has been read, off(), name(text), touched(): somebody is at the page, still: no
 *               motion, current() -> { name, design, style, colours }
 */
export function initFlyer(page, urls, shell) {
    const one = (selector) => page.querySelector(selector);
    const all = (selector) => Array.from(page.querySelectorAll(selector));
    const bubble = one('[data-hm-ed]');
    const aid = one('[data-hm-aid]');
    const website = one('[data-hm-ed] [name="website"]');
    const status = one('[data-hm-reading]');
    const over = one('[data-hm-over]');
    const inputs = Object.fromEntries(FIELDS.map((key) => [key, one(`[data-hm-f="${key}"]`)]));
    const picker = flatpickr(inputs.date, { dateFormat: 'Y-m-d', altInput: true, altFormat: 'M j, Y', minDate: 'today', disableMobile: true, onChange: () => redraw() });
    let edited = null;
    let flyer = null;
    let turn = 0;
    let drops = 0;
    let sending = false;
    // The name the last flyer gave the page: the next one's takes its place, a typed one stays.
    let lent = '';

    const values = () => Object.fromEntries(FIELDS.map((key) => [key, inputs[key].value.trim()]));
    const redraw = () => flyer && shell.update(eventFrom(values(), flyer.url));
    const set = (key, value) => (key === 'date' ? picker.setDate(value || null) : (inputs[key].value = value));
    const trouble = (text) => all('[data-hm-trouble]').forEach((el) => {
        el.textContent = text;
        el.hidden = !text;
    });
    const tell = (text) => { status.textContent = text; };

    function fail(text) {
        if (flyer) {
            tell(text);
        } else {
            trouble(text);
        }
    }

    /* One word of the page, changed where it stands. */

    function shut(back) {
        if (edited) {
            bubble.hidden = true;
            picker.close();
            edited.classList.remove('is-open');
            if (back) {
                edited.focus({ preventScroll: true });
            }
            edited = null;
        }
    }

    function change(word) {
        shut(false);
        shell.touched();
        edited = word;
        word.classList.add('is-open');
        all('[data-hm-pane]').forEach((pane) => { pane.hidden = pane.dataset.hmPane !== word.dataset.hmEdit; });
        bubble.hidden = false;
        const desk = bubble.offsetParent.getBoundingClientRect();
        const at = word.getBoundingClientRect();
        const middle = word.dataset.hmEdit === 'name' ? at.left + (at.width - bubble.offsetWidth) / 2 : at.left;
        bubble.style.left = Math.max(10, Math.min(middle - desk.left, desk.width - bubble.offsetWidth - 10)) + 'px';
        bubble.style.top = at.bottom - desk.top + 12 + 'px';
        const input = one(`[data-hm-pane="${word.dataset.hmEdit}"] input:not([type="hidden"])`);
        input.focus({ preventScroll: true });
        input.select();
        bubble.scrollIntoView({ block: 'nearest', behavior: shell.still ? 'auto' : 'smooth' });
    }

    /** The word of the design that is showing. */
    const wordFor = (key) => all(`[data-hm-edit="${key}"]`).find((el) => el.offsetParent);

    async function read(mine) {
        const token = await captcha(one('[data-hm-captcha]'), urls.captcha);
        if (mine !== turn) {
            return null;
        }
        const body = new FormData();
        body.append('image', flyer.blob, 'flyer.jpg');
        body.append('website', website.value);
        body.append('cf-turnstile-response', token);
        const response = await fetch(urls.read, { method: 'POST', body, credentials: 'omit', headers: { Accept: 'application/json' }, signal: AbortSignal.timeout ? AbortSignal.timeout(40000) : undefined });

        return response.ok ? (await response.json()).flyer : null;
    }

    function unname() {
        if (lent && shell.current().name === lent) {
            shell.name('');
        }
        lent = '';
    }

    async function take(file, from) {
        if (!file || sending) {
            return;
        }
        trouble('');
        if (file.type === 'application/pdf') {
            fail('That is a PDF. Take a screenshot of it, and drop that.');
            return;
        }
        // The last one dropped is the one that is opened, and only one that opens takes the turn:
        // a file that is no picture leaves the flyer before it to be read.
        const drop = ++drops;
        let next;
        try {
            let blob = await shrinkImage(file, 1600, 0.86);
            if (blob.size > 1_900_000) {
                blob = await shrinkImage(file, 1400, 0.7);
            }
            next = await open(blob);
        } catch (e) {
            fail(NOT_OPENED);
            return;
        }
        if (next.side < 200) {
            URL.revokeObjectURL(next.url);
            fail('That picture is very small. Use a larger one, and it will look right.');
            return;
        }
        if (drop !== drops) {
            URL.revokeObjectURL(next.url);
            return;
        }
        const mine = ++turn;
        if (flyer) {
            URL.revokeObjectURL(flyer.url);
        }
        flyer = next;
        FIELDS.forEach((key) => set(key, ''));
        unname();
        shut(false);
        tell('Reading your flyer.');
        shell.show({ ...flyer, day: dayOf(flyer.colours) }, eventFrom(values(), flyer.url), from);

        const said = await read(mine).catch(() => null);
        if (mine !== turn) {
            return;
        }
        // What was typed while it was reading stays.
        const found = FIELDS.filter((key) => said && said[key] && !inputs[key].value);
        found.forEach((key) => set(key, said[key]));
        if (said && !shell.current().name) {
            shell.name(said.page || said.title);
            lent = shell.current().name;
        }
        redraw();
        shell.written();
        // What it says it read is what it read.
        const { name, day, blank } = eventFrom(values(), flyer.url);
        const proof = [['name', name], ['day', day]].filter(([key]) => !blank.includes(key)).map(([, text]) => text).join(', ');
        tell(found.length ? `${proof || 'There it is'}. Press any word to change it.` : TYPE_IT);
    }

    async function keep(button) {
        if (sending) {
            return;
        }
        const value = values();
        const { name, design, style, colours } = shell.current();
        value.title = value.title || name;
        if (!value.title) {
            tell('What is the event called?');
            change(wordFor('title'));
            return;
        }
        shut(false);
        sending = true;
        button.setAttribute('aria-busy', 'true');
        tell('Making it real.');
        const body = new FormData();
        FIELDS.forEach((key) => key !== 'about' && value[key] && body.append(key, value[key]));
        body.append('page_name', name);
        body.append('page_about', value.about);
        body.append('design', design);
        body.append('style', style);
        colours.forEach((colour) => body.append('colors[]', colour));
        body.append('website', website.value);
        body.append('image', flyer.blob, 'flyer.jpg');
        let message = 'Something went wrong. Try again in a moment.';
        try {
            const response = await fetch(urls.keep, { method: 'POST', body, credentials: 'omit', headers: { Accept: 'application/json' } });
            const answer = await response.json();
            if (response.ok && answer.url) {
                // The homepage's measure rides on the link that was pressed (home-hero-picker).
                const to = new URL(answer.url);
                const hero = new URL(button.href, window.location.href).searchParams.get('hero');
                if (hero) {
                    to.searchParams.set('hero', hero);
                }
                window.location.href = to;
                return;
            }
            message = answer.message || message;
        } catch (e) {
            // Said below.
        }
        sending = false;
        button.removeAttribute('aria-busy');
        tell(message);
        aid.scrollIntoView({ block: 'center' });
    }

    function off() {
        turn++;
        drops++;
        shut(false);
        if (flyer) {
            const { url } = flyer;
            flyer = null;
            unname();
            shell.off();
            URL.revokeObjectURL(url);
        }
    }

    all('[data-hm-file]').forEach((input) => input.addEventListener('change', () => {
        const [file] = input.files;
        input.value = '';
        take(file, input.closest('label'));
    }));
    bubble.addEventListener('input', redraw);
    bubble.addEventListener('keydown', (event) => {
        // Safari's Enter that ends a Japanese or Chinese word says isComposing false, and keyCode 229.
        if (event.key === 'Escape' || (event.key === 'Enter' && !event.isComposing && event.keyCode !== 229)) {
            event.preventDefault();
            shut(true);
        }
    });
    one('[data-hm-ed-done]').addEventListener('click', () => shut(true));
    all('[data-hm-edit]').forEach((word) => word.addEventListener('click', () => change(word)));
    // A press anywhere else is the end of it. The calendar is drawn outside the bubble.
    document.addEventListener('pointerdown', (event) => {
        if (edited && !event.target.closest('[data-hm-ed], .flatpickr-calendar, [data-hm-edit]')) {
            shut(false);
        }
    });
    one('[data-hm-off]').addEventListener('click', off);

    // The whole window is the box while a file is held over it. A dragenter comes for every element
    // on the way, so it is the last dragover that says whether the file is still there.
    const holdsFile = (event) => event.dataTransfer && Array.from(event.dataTransfer.types).includes('Files');
    let gone = 0;
    window.addEventListener('dragover', (event) => {
        if (holdsFile(event)) {
            event.preventDefault();
            over.hidden = false;
            clearTimeout(gone);
            gone = setTimeout(() => { over.hidden = true; }, 400);
        }
    });
    window.addEventListener('drop', (event) => {
        if (holdsFile(event)) {
            event.preventDefault();
            clearTimeout(gone);
            over.hidden = true;
            const box = new DOMRect(event.clientX, event.clientY, 0, 0);
            take(event.dataTransfer.files[0], { getBoundingClientRect: () => box });
        }
    });
    window.addEventListener('paste', (event) => {
        const file = Array.from(event.clipboardData ? event.clipboardData.files : []).find((item) => item.type.startsWith('image/'));
        // Words copied from a spreadsheet bring a picture of themselves along.
        const words = event.target.closest('input') && event.clipboardData.getData('text/plain');
        if (file && !words) {
            event.preventDefault();
            take(file, one('[data-hm-drop]'));
        }
    });
    // Back from the sign-up page, as the browser kept it.
    window.addEventListener('pageshow', () => {
        sending = false;
        all('[aria-busy]').forEach((el) => el.removeAttribute('aria-busy'));
    });

    return { keep, shut, isOn: () => !!flyer };
}
