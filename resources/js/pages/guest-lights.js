/*
 * The Lights design of a schedule's page and an event's (resources/views/designs/lights):
 * sets the name as large as its box allows and lights it. The server prints the name glowing, so
 * without this script, without WebGL or with motion turned off the page is whole.
 */
import { Light, clamp, fitName } from '../lit-sign.js';

const mast = document.querySelector('[data-lights]');
const sign = mast.querySelector('.gk-sign');
const box = sign.parentElement;
const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const light = new Light(mast, { sign, canvas: mast.querySelector('canvas'), colours: JSON.parse(mast.dataset.lights), still });
// A page in a light style (Style > Page style) is the same sign by day.
if (!document.documentElement.classList.contains('dark')) {
    // The ground as six digits, however an owner's CSS writes it (white, #fff, rgb()).
    const paint = document.createElement('canvas').getContext('2d');
    paint.fillStyle = '#ffffff';
    paint.fillStyle = getComputedStyle(mast).getPropertyValue('--gk-stage').trim();
    light.daylight(/^#[0-9a-f]{6}$/.test(paint.fillStyle) ? paint.fillStyle : '#ffffff', true);
}
let near = false;
let frame = 0;
let last = 0;
let width = 0;

function draw(now) {
    frame = 0;
    light.draw(now, Math.min(0.05, (now - last) / 1000));
    last = now;
    if (!still) {
        ask();
    }
}

function ask() {
    if (near && !frame && !document.hidden) {
        frame = requestAnimationFrame(draw);
    }
}

// A phone's address bar changes the window's height on every scroll: only a new width is a new sign.
function fit() {
    if (box.clientWidth === width) {
        return;
    }
    width = box.clientWidth;
    fitName(sign, mast.dataset.name, window.innerWidth < 700 ? 4 : (mast.dataset.name.length > 36 ? 3 : 2), 'span', 28);
    light.stale = true;
    ask();
}

// A flyer whose size was never recorded was given a guess: it gets its own shape once it is here
// (the same sums as LightsDesign::shape()).
const wall = document.querySelector('.gk-posters');
document.querySelectorAll('[data-lights-measure]').forEach((poster) => {
    const img = poster.querySelector('img');
    const measure = () => {
        const ratio = clamp(img.naturalWidth / img.naturalHeight, 0.5, 2.2);
        poster.style.setProperty('--r', ratio);
        poster.style.setProperty('--t', clamp(Math.sqrt(0.75 / ratio), 0.62, 1));
        const shapes = [...wall.children].map((el) => ['--r', '--t'].map((name) => parseFloat(el.style.getPropertyValue(name))));
        wall.style.setProperty('--top', Math.max(...shapes.map(([, tall]) => tall)));
        wall.style.setProperty('--sum', shapes.reduce((sum, [wide, tall]) => sum + wide * tall, 0));
    };
    if (img.complete && img.naturalWidth) {
        measure();
    } else {
        img.addEventListener('load', measure, { once: true });
    }
});

document.fonts.load('900 100px "Sign"', mast.dataset.name).catch(() => {}).then(() => {
    fit();
    light.wake();
    window.addEventListener('resize', fit);
    document.addEventListener('visibilitychange', ask);
    new IntersectionObserver((entries) => {
        near = entries.at(-1).isIntersecting;
        ask();
    }).observe(mast);
});
