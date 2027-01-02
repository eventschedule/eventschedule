/*
 * The page of a request while it is made, when it is ready and when it goes live. It asks for the
 * state every few seconds; when that has moved it fetches the page itself and puts it in place of this
 * one, so there is one way a state is drawn, and plays what is new the first time a schedule is there.
 */
import { all, one } from '../daylight/bind.js';
import { answerPresses, play, say } from './lit.js';
import { readAlong } from './wait.js';

const EVERY = { work: 2500, slow: 15000, held: 30000 };
// In another tab they wait for the title of this one, so it is asked for there too.
const HIDDEN = 5000;
const MARKED = 3000;

/** The parts of the small page with what each shows, to see what a change moved. */
const shown = (root) => all('.site:not(.is-blank) :is(.cover img,.face,.name b,.name span,.parts li,.classes li)', root)
    .map((el) => [el, el.tagName === 'IMG' ? el.src : `${el.textContent.replace(/\s+/g, ' ')}${one('.one>img', el)?.src || ''}`]);
const keptWords = () => `setup-change:${window.location.pathname}`;

export function watchSetup(first) {
    let root = first;
    let line = '';
    let timer = 0;
    let asking = false;
    let reading = null;
    let waiting = '';
    const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches || document.documentElement.classList.contains('calm');
    const says = JSON.parse(first.dataset.says);

    /** Puts a page the server sent in place of this one. False for one that is not this page. */
    async function take(html) {
        const page = new DOMParser().parseFromString(html, 'text/html');
        const next = one('[data-setup]', page);
        if (!next) return false;
        const before = root;
        const isFirst = before.dataset.state !== 'ready' && next.dataset.state === 'ready' && !one('.site:not(.is-blank)', before);
        const title = [one('[data-title]', next), one('[data-lead]', next)];
        const words = title.map((el) => el.innerHTML);
        const was = new Set(shown(before).map(([, what]) => what));
        const wentLive = before.dataset.state === 'ready' && next.dataset.state === 'live';

        reading?.stop();
        reading = null;
        root = document.adoptNode(next);
        const plays = isFirst && !calm;
        if (plays) {
            title.forEach((el, at) => { el.innerHTML = one(['[data-title]', '[data-lead]'][at], before).innerHTML; });
            root.classList.add('playing');
        }
        before.replaceWith(root);
        document.title = page.title;
        bind();
        if (was.size && before.dataset.state === 'work') mark(was);
        root.closest('.step-page').classList.toggle('went-live', wentLive);

        if (plays) {
            await play(root, JSON.parse(root.dataset.play), says.putting);
            root.classList.add('swap');
            setTimeout(() => {
                title.forEach((el, at) => { el.innerHTML = words[at]; });
                // On one column the page goes ahead of their sentence here, while neither is seen.
                root.classList.remove('playing');
                root.classList.remove('swap');
            }, 200);
        }
        return true;
    }

    /** What a change moved is ringed for a moment, and the line above the box says so. */
    function mark(was) {
        const did = one('[data-did]', root);
        const moved = did ? shown(root).filter(([, what]) => !was.has(what)).map(([el]) => el) : [];
        if (!moved.length) return;
        did.textContent = did.dataset.did;
        moved.forEach((el) => el.classList.add('hit'));
        setTimeout(() => moved.forEach((el) => el.classList.remove('hit')), MARKED);
    }

    /** Ready while they are elsewhere: the tab says so, and the play of lights waits for them. */
    function hold(html) {
        waiting = html;
        const page = new DOMParser().parseFromString(html, 'text/html');
        document.title = one('[data-setup]', page)?.dataset.tab || page.title;
    }

    async function ask() {
        // Back in the tab while an answer is on its way: that one goes on to ask again.
        if (asking || waiting) return;
        clearTimeout(timer);
        const { state, nowUrl } = root.dataset;
        if (!EVERY[state]) return;
        let pause = EVERY[state];
        if (!document.hidden || state === 'work') {
            asking = true;
            try {
                const answer = await fetch(nowUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (answer.ok) {
                    const now = await answer.json();
                    if (now.state !== state) {
                        const page = await fetch(window.location.pathname, { cache: 'no-store' });
                        const html = page.ok ? await page.text() : '';
                        if (html && document.hidden) {
                            hold(html);
                            return;
                        }
                        if (!html || !await take(html)) window.location.reload();
                    } else if (state === 'work' && now.line && now.line !== line) {
                        line = now.line;
                        reading?.hush();
                        say(root, line, one('[data-now] p', root)?.textContent, true);
                    }
                } else {
                    pause *= 4;
                }
            } catch {
                pause *= 4;
            } finally {
                asking = false;
            }
        }
        timer = setTimeout(ask, document.hidden ? Math.max(pause, HIDDEN) : pause);
    }

    /** Put it live: only the server's yes changes the page, and a no gives the button back. */
    async function goLive(form) {
        const button = one('button', form);
        button.disabled = true;
        form.setAttribute('aria-busy', 'true');
        try {
            const answer = await fetch(form.action, { method: 'POST', body: new FormData(form) });
            if (answer.ok && await take(await answer.text())) return;
        } catch { /* said below */ }
        form.removeAttribute('aria-busy');
        button.disabled = false;
        one('[data-oops]', root).textContent = says.failed;
    }

    async function copy(button, text) {
        const label = one('span', button);
        const was = label.dataset.was || label.textContent;
        label.dataset.was = was;
        const copied = await navigator.clipboard.writeText(text).then(() => true, () => false);
        label.textContent = copied ? says.copied : text;
        if (copied) setTimeout(() => { label.textContent = was; }, 2000);
    }

    /** The phone's own way to pass something on, and where there is none the address is copied. */
    async function share(button) {
        const { share: url, name } = button.dataset;
        if (!navigator.share) {
            await copy(button, url);
            return;
        }
        // Closed without choosing anybody is an answer too.
        await navigator.share({ title: name, url }).catch((error) => (error.name === 'AbortError' ? null : copy(button, url)));
    }

    /** As high as what is typed in it. */
    function grows(box) {
        const fit = () => {
            box.style.height = 'auto';
            box.style.height = `${box.scrollHeight + 2}px`;
        };
        box.addEventListener('input', fit);
        if (box.value) fit();
    }

    /** A press on a part of the small page starts the box with its name, for what should be different about it. */
    function pointAt(part) {
        const box = one('#change-words', root);
        if (!box) return;
        all('.site .hit', root).forEach((el) => el.classList.remove('hit'));
        part.classList.add('hit');
        box.value = `${part.dataset.point}: `;
        box.dispatchEvent(new Event('input', { bubbles: true }));
        box.focus();
        box.setSelectionRange(box.value.length, box.value.length);
    }

    /** Their words stay in this tab until the change is made, and come back to the box when it was not understood. */
    function keepWords() {
        const box = one('#change-words', root);
        if (!box) return;
        try {
            if (one('[data-not-done]', root) && !box.value) box.value = sessionStorage.getItem(keptWords()) || '';
            box.form.addEventListener('submit', () => sessionStorage.setItem(keptWords(), box.value));
        } catch { /* a private window may keep nothing */ }
    }

    function bind() {
        keepWords();
        all('[data-point]', root).forEach((part) => part.addEventListener('click', () => pointAt(part)));
        all('[data-grows]', root).forEach(grows);
        one('[data-go-live]', root)?.addEventListener('submit', (event) => {
            event.preventDefault();
            goLive(event.currentTarget);
        });
        one('a[href="#change"]', root)?.addEventListener('click', () => setTimeout(() => one('#change textarea', root)?.focus({ preventScroll: true }), 0));
        one('[data-copy]', root)?.addEventListener('click', ({ currentTarget: button }) => copy(button, button.dataset.copy));
        one('[data-share]', root)?.addEventListener('click', ({ currentTarget: button }) => share(button));
        if (root.dataset.state === 'work' && !one('.site:not(.is-blank)', root)) reading = readAlong(root, says, calm);
        all('[data-tell]', root).forEach((form) => form.addEventListener('change', async () => {
            const said = one('.said', form);
            said.textContent = '';
            const answer = await fetch(form.action, { method: 'POST', body: new FormData(form) }).catch(() => null);
            said.textContent = answer?.ok ? says.saved : says.failed;
        }));
    }

    bind();
    answerPresses(calm, says.see);
    document.addEventListener('visibilitychange', async () => {
        if (document.hidden) return;
        const html = waiting;
        waiting = '';
        if (html && !await take(html)) window.location.reload();
        ask();
    });
    timer = setTimeout(ask, 1200);
}
