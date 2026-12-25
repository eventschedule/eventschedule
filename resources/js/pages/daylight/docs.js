/*
 * /docs: the guide's own search (docs.js, which finds [data-docs-search]), and the reading list,
 * which is cut to the goals ticked beside it. The ticks are kept in the address
 * (#path-tickets-website) and nowhere else, so Back returns to the same list and the address is it.
 */
import '../../docs.js';
import { all, one, onPress, write } from './bind.js';

const goals = all('[data-goal]');
const picked = () => goals.filter((goal) => goal.getAttribute('aria-pressed') === 'true').map((goal) => goal.dataset.goal);

function draw() {
    const on = ['base', ...picked()];
    let number = 0;

    all('[data-step]').forEach((step) => {
        step.hidden = !on.includes(step.dataset.step);
        if (!step.hidden) {
            number += 1;
            one('i', step).textContent = number;
        }
    });
    write({ steps: `${number} steps` });
}

const address = () => `${window.location.pathname}${window.location.search}#path${picked().map((goal) => `-${goal}`).join('')}`;

function readAddress() {
    const found = /^#path((?:-[a-z]+)*)$/.exec(window.location.hash);
    if (!found) {
        return;
    }
    const asked = found[1].split('-');
    goals.forEach((goal) => goal.setAttribute('aria-pressed', String(asked.includes(goal.dataset.goal))));
    draw();
}

onPress('data-goal', (key, goal) => {
    goal.setAttribute('aria-pressed', String(goal.getAttribute('aria-pressed') !== 'true'));
    draw();
    window.history.replaceState(null, '', address());
});

/** Copies the words and says so on the button for a moment. */
function copies(button, place, words) {
    const label = one(`[data-t="${place}"]`).textContent;
    button.addEventListener('click', () => {
        const say = (text) => {
            write({ [place]: text });
            setTimeout(() => write({ [place]: label }), 2600);
        };
        const asked = navigator.clipboard ? navigator.clipboard.writeText(words()) : Promise.reject();
        asked.then(() => say('Copied'), () => say('Your browser refused the copy'));
    });
}

copies(one('[data-copy-list]'), 'copy-list', () => window.location.origin + address());
copies(one('[data-copy]'), 'copy', () => one('[data-copy]').dataset.copy);

window.addEventListener('hashchange', readAddress);
if (/^#path/.test(window.location.hash)) {
    readAddress();
    const arrival = performance.getEntriesByType('navigation')[0];
    if (arrival && arrival.type === 'navigate') {
        one('#start').scrollIntoView({ behavior: 'instant' });
    }
}
