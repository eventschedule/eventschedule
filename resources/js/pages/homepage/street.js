/*
 * The street of real events (partials/home-street). The server prints every poster lit, with its
 * time on the clock of the place it happens; this adds each one's own light, counts down to it,
 * switches the lights on one after another, and walks along as the page is scrolled.
 */
const TWELVE_HOURS = 720;

function canvas(name, width, height, paint) {
    const el = document.createElement('canvas');
    el.className = name;
    el.width = width;
    el.height = height;
    el.setAttribute('aria-hidden', 'true');
    const context = el.getContext('2d');
    context.imageSmoothingQuality = 'high';
    paint(context);

    return el;
}

// The picture is only ever drawn, never read, so one from another host is fine.
function shine(poster) {
    const img = poster.querySelector('img');
    const draw = () => {
        const small = canvas('', 5, 5, (context) => context.drawImage(img, 0, 0, 5, 5));
        const foot = img.naturalHeight * 0.4;
        poster.querySelector('a').append(
            canvas('hm-st-glow', 40, 40, (context) => {
                context.filter = 'saturate(1.7) brightness(1.25)';
                context.drawImage(small, 0, 0, 40, 40);
            }),
            canvas('hm-st-wet', 110, 64, (context) => {
                context.filter = 'brightness(.72) saturate(1.25)';
                context.translate(0, 64);
                context.scale(1, -1);
                context.drawImage(img, 0, img.naturalHeight - foot, img.naturalWidth, foot, 0, 0, 110, 64);
            }),
        );
    };
    if (img.complete && img.naturalWidth) {
        draw();
    } else {
        img.addEventListener('load', draw, { once: true });
        img.addEventListener('error', () => { poster.hidden = true; }, { once: true });
    }
}

// The page is a copy some minutes old. How long until something starts is the same in every time
// zone, so it is said here; what has ended since is taken down, and a sign with nothing under it too.
function clocks(lamps) {
    const now = Date.now();
    let sign = null;
    let under = 0;
    const settle = () => {
        if (sign) {
            sign.hidden = !under;
        }
    };
    lamps.forEach((lamp) => {
        const when = lamp.querySelector('[data-hm-at]');
        if (!when) {
            settle();
            sign = lamp;
            under = 0;
            return;
        }
        const said = when.querySelector('[data-hm-when]');
        const left = Math.ceil((Date.parse(when.dataset.hmAt) - now) / 60000);
        if (Date.parse(when.dataset.hmEnds) <= now && !lamp.contains(document.activeElement)) {
            lamp.hidden = true;
        }
        when.classList.toggle('is-on', left <= 0);
        if (left <= 0) {
            said.textContent = 'On now';
        } else if (left < TWELVE_HOURS) {
            const hours = Math.floor(left / 60);
            said.textContent = `${when.dataset.hmClock}, in ${hours ? `${hours} h ` : ''}${left % 60} min`;
        }
        under += lamp.hidden ? 0 : 1;
    });
    settle();
}

// Left to right, theirs last. One that comes round the corner later comes on as it does.
function lightUp(lamps, mine, wide) {
    const on = (el, wait) => setTimeout(() => {
        el.classList.replace('is-dark', 'hm-clack');
        setTimeout(() => el.classList.remove('hm-clack'), 520);
    }, wait);
    [...lamps, mine].forEach((el) => el.classList.add('is-dark'));
    let first = true;
    // Beside theirs a poster stays dark until it is coming out from behind it. A third of one is enough:
    // on a low window no poster is ever seen whole.
    const behind = wide ? Math.round(window.innerWidth - mine.getBoundingClientRect().left) + 40 : 4;
    const eye = new IntersectionObserver((entries) => {
        const seen = entries.filter((entry) => entry.isIntersecting).map((entry) => entry.target);
        seen.forEach((el, i) => {
            eye.unobserve(el);
            on(el, first ? 120 + i * 130 : 60);
        });
        if (seen.length && first) {
            first = false;
            on(mine, 380 + seen.length * 130);
        }
    }, { rootMargin: `0px -${behind}px -8% 0px`, threshold: wide ? 0.33 : 0.12 });
    lamps.forEach((el) => eye.observe(el));
}

function walk(street, run, posters, still, isWide) {
    const arrows = street.querySelector('[data-hm-go]');
    const [back, next] = arrows.querySelectorAll('[data-hm-step]');
    const room = () => run.scrollWidth - run.clientWidth;
    let held = still;
    let queued = false;
    let start = 0;
    const hold = () => { held = true; };

    // It opens with a whole poster beside theirs, never most of one.
    const open = () => {
        const edge = run.getBoundingClientRect().right - parseFloat(getComputedStyle(run).paddingRight);
        const cut = isWide() ? posters.map((poster) => poster.getBoundingClientRect().right + run.scrollLeft - edge).find((over) => over > 0 && over < 90) : 0;
        start = cut || 0;
    };
    // Going down the page goes down the street, until somebody takes hold of it.
    const step = () => {
        queued = false;
        if (held) {
            return;
        }
        const box = street.getBoundingClientRect();
        const at = Math.min(1, Math.max(0, (66 - box.top) / (box.height * 0.8)));
        run.scrollLeft = start + at * Math.max(0, Math.min(room() - start, window.innerWidth * 0.8));
    };
    const ends = () => {
        back.disabled = run.scrollLeft < 4;
        next.disabled = run.scrollLeft > room() - 4;
        arrows.hidden = room() < 8;
    };

    window.addEventListener('scroll', () => {
        if (!queued && !held) {
            queued = true;
            requestAnimationFrame(step);
        }
    }, { passive: true });
    ['pointerdown', 'touchstart', 'focusin'].forEach((type) => run.addEventListener(type, hold, { passive: true }));
    run.addEventListener('wheel', (event) => {
        if (Math.abs(event.deltaX) > Math.abs(event.deltaY)) {
            hold();
        }
    }, { passive: true });
    arrows.addEventListener('click', (event) => {
        const button = event.target.closest('[data-hm-step]');
        if (button) {
            hold();
            run.scrollBy({ left: button.dataset.hmStep * run.clientWidth * 0.55, behavior: still ? 'auto' : 'smooth' });
        }
    });
    run.addEventListener('scroll', ends, { passive: true });
    window.addEventListener('resize', () => {
        open();
        step();
        ends();
    });
    open();
    step();
    ends();
    drag(run);
}

// A mouse can pull it along, and letting go after a pull opens nothing.
function drag(run) {
    let from = null;
    let pulled = 0;
    run.addEventListener('pointerdown', (event) => {
        pulled = 0;
        if (event.pointerType === 'mouse' && event.button === 0) {
            from = { x: event.clientX, left: run.scrollLeft };
        }
    });
    window.addEventListener('pointermove', (event) => {
        if (from) {
            pulled = Math.max(pulled, Math.abs(event.clientX - from.x));
            if (pulled > 5) {
                run.scrollLeft = from.left - (event.clientX - from.x);
            }
        }
    });
    ['pointerup', 'pointercancel'].forEach((type) => window.addEventListener(type, () => { from = null; }));
    run.addEventListener('click', (event) => {
        if (pulled > 5) {
            event.preventDefault();
        }
    }, true);
    run.addEventListener('dragstart', (event) => event.preventDefault());
}

export function initStreet(street, { still, small }) {
    if (!street) {
        return;
    }
    const run = street.querySelector('[data-hm-run]');
    const lamps = Array.from(run.querySelectorAll('[data-hm-lamp]'));
    const posters = lamps.filter((lamp) => lamp.querySelector('a'));
    const isWide = () => !small.matches;
    posters.forEach(shine);
    clocks(lamps);
    setInterval(() => clocks(lamps), 30000);
    if (!still) {
        lightUp(lamps, street.querySelector('[data-hm-mine]'), isWide());
    }
    walk(street, run, posters, still, isWide);
}
