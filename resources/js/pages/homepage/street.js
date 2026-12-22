/*
 * The row of real events (partials/home-street). The server prints it finished; this keeps what is
 * on now true while the page is open, and lets a mouse move along it.
 */

// The page is a copy some minutes old: what has started since says so, and what is over is taken down.
function clocks(posters) {
    const now = Date.now();
    posters.forEach((poster) => {
        const when = poster.querySelector('[data-hm-at]');
        if (Date.parse(when.dataset.hmEnds) <= now && !poster.contains(document.activeElement)) {
            poster.hidden = true;
        } else if (Date.parse(when.dataset.hmAt) <= now) {
            when.querySelector('[data-hm-when]').textContent = 'On now';
        }
    });
}

function arrows(street, run, still) {
    const go = street.querySelector('[data-hm-go]');
    const [back, next] = go.querySelectorAll('[data-hm-step]');
    const ends = () => {
        const room = run.scrollWidth - run.clientWidth;
        const end = run.scrollLeft > room - 4;
        // Not disabled: a button that goes dead under the finger drops the keyboard's place on the page.
        const start = run.scrollLeft < 4;
        back.setAttribute('aria-disabled', String(start));
        next.setAttribute('aria-disabled', String(end));
        // Which of its edges fade: the ones a flyer is cut at.
        run.classList.toggle('is-whole', room < 8);
        run.classList.toggle('is-end', end);
        run.classList.toggle('is-on-its-way', !start && !end);
        go.hidden = room < 8;
    };
    go.addEventListener('click', (event) => {
        const button = event.target.closest('[data-hm-step]');
        if (button) {
            run.scrollBy({ left: button.dataset.hmStep * run.clientWidth * 0.8, behavior: still ? 'auto' : 'smooth' });
        }
    });
    run.addEventListener('scroll', ends, { passive: true });
    new ResizeObserver(ends).observe(run);
    ends();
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

export function initStreet(street, still) {
    if (!street) {
        return;
    }
    const run = street.querySelector('[data-hm-run]');
    const posters = Array.from(run.children);
    posters.forEach((poster) => poster.querySelector('img').addEventListener('error', () => { poster.hidden = true; }, { once: true }));
    clocks(posters);
    setInterval(() => clocks(posters), 30000);
    arrows(street, run, still);
    drag(run);
}
