/*
 * /selfhost: a domain typed at the top is written on every screen below it, a way to install shows
 * its own commands, the update card can be pressed, and the six chores count themselves.
 */
import { all, onPress, one, press, write } from './bind.js';

const placeholder = one('[data-domain]').placeholder;

one('[data-domain]').addEventListener('input', (event) => {
    const typed = event.target.value.toLowerCase().replace(/^https?:\/\//, '').replace(/[/?#].*$/, '').replace(/[^a-z0-9.-]/g, '').slice(0, 48);
    event.target.value = typed;
    write({ domain: typed || placeholder });
});

onPress('data-way', (way, button, buttons) => {
    press(buttons, button);
    all('[data-panel]').forEach((panel) => { panel.hidden = panel.dataset.panel !== way; });
});

/* The sample of the admin panel's own update card. */
const update = (part) => one(`[data-up="${part}"]`);
let updated = false;

update('press').addEventListener('click', () => {
    updated = !updated;
    const version = update('installed');
    version.textContent = updated ? version.dataset.new : version.dataset.old;
    update('status').textContent = updated ? 'Up to date' : 'Update available';
    update('status').className = updated ? 'tag free' : 'tag ent';
    update('press').textContent = updated ? 'Show it again' : 'Update';
});

const chores = all('[data-chore]');

chores.forEach((chore) => chore.addEventListener('change', () => {
    const done = chores.filter((other) => other.checked).length;
    let covered = `${done} of ${chores.length} covered. Not all of them yet? The hosted version is free to start.`;
    if (done === 0) {
        covered = 'Tick what you already have covered. Not sure? The hosted version is free to start.';
    } else if (done === chores.length) {
        covered = 'All six covered. You are ready to selfhost.';
    }
    write({ covered });
}));
