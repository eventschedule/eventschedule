/*
 * What every daylight page has: the menu, the light and dark switch, and the "Pick your link" boxes,
 * which share one name across the page and print it on the poster beside them.
 */
import { all, one } from './bind.js';

const menu = one('#site-menu');
const opener = one('[data-menu-toggle]');

function openMenu(open) {
    menu.hidden = !open;
    opener.setAttribute('aria-expanded', String(open));
    opener.setAttribute('aria-label', open ? 'Close menu' : 'Menu');
}

if (menu && opener) {
    opener.addEventListener('click', () => openMenu(menu.hidden));
    menu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            openMenu(false);
            opener.focus();
        }
    });
    // Wider than the menu button is shown, an open menu would be stranded with nothing to shut it.
    window.matchMedia('(min-width: 1146px)').addEventListener('change', (wide) => wide.matches && openMenu(false));
}

const toggle = one('[data-theme-toggle]');
if (toggle) {
    toggle.addEventListener('click', () => {
        window.setTheme(document.documentElement.classList.contains('dark') ? 'light' : 'dark');
    });
}

/* ---- The name a visitor picks: what sign-up accepts (RegisteredUserController) ---- */

const slugWhileTyping = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
    .replace(/['’]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+/, '').slice(0, 30);

const nameOf = (slug) => slug.split('-').filter(Boolean).map((word) => word[0].toUpperCase() + word.slice(1)).join(' ');

const boxes = all('[data-claim]');

function say(slug) {
    const clean = slug.replace(/-+$/, '');
    boxes.forEach((box) => {
        if (box.value !== slug) {
            box.value = slug;
        }
    });
    all('[data-claim-name]').forEach((el) => { el.textContent = nameOf(clean) || el.dataset.claimName || 'Your name'; });
    all('[data-claim-slug]').forEach((el) => { el.textContent = clean || 'your-name'; });
    document.dispatchEvent(new CustomEvent('daylight:name', { detail: { slug: clean, name: nameOf(clean) } }));
}

boxes.forEach((box) => {
    box.addEventListener('input', () => say(slugWhileTyping(box.value)));
    // A name the browser kept through Back is shown on the poster too.
    if (box.value) {
        say(slugWhileTyping(box.value));
    }
});

all('[data-claim-form]').forEach((form) => form.addEventListener('submit', () => {
    const box = one('[data-claim]', form);
    box.value = box.value.replace(/-+$/, '');
    // An empty name is not sent, so the address stays clean; Back must find the box usable again.
    box.disabled = box.value === '';
    setTimeout(() => { box.disabled = false; });
}));

/* ---- The filled part of every slider ---- */

all('input[type="range"]').forEach((range) => {
    const fill = () => range.style.setProperty('--p', `${((range.value - range.min) / (range.max - range.min)) * 100}%`);
    fill();
    range.addEventListener('input', fill);
    range.addEventListener('daylight:fill', fill);
});
