/*
 * /use-cases: the round room. A kind of organizer turns the room to its own wall, a name says who it
 * means and links to the page written for them, and the search finds the first name that fits.
 */
import { all, onPress, one, press, write } from './bind.js';

const room = one('[data-room]');
const tabs = all('[data-group]');
const uses = all('[data-use]');
const groups = tabs.map((tab) => tab.dataset.group);
const groupOf = (use) => use.closest('[data-names]').dataset.names;
const inGroup = (group) => uses.filter((use) => groupOf(use) === group);
const fits = (use, typed) => `${use.dataset.use} ${use.dataset.kinds} ${use.dataset.more}`.toLowerCase().includes(typed);

let turn = 0;
let typed = '';

function turnTo(group) {
    // Always the short way round.
    const away = groups.indexOf(group) * 60 - turn;
    turn += ((away % 360) + 540) % 360 - 180;
    room.style.setProperty('--turn', `${turn}deg`);
    all('[data-wall]', room).forEach((wall) => { wall.dataset.on = String(wall.dataset.wall === group); });
    all('[data-names]').forEach((names) => { names.hidden = names.dataset.names !== group; });
    press(tabs, tabs.find((tab) => tab.dataset.group === group));
}

function pick(use) {
    press(uses, use);
    write({ use: use.dataset.use, kinds: use.dataset.kinds });
    one('[data-guide]').href = use.dataset.url;
}

onPress('data-group', (group) => {
    turnTo(group);
    pick(inGroup(group).find((use) => typed && fits(use, typed)) || inGroup(group)[0]);
});

uses.forEach((use) => use.addEventListener('click', () => pick(use)));

one('[data-find-use]').addEventListener('input', (event) => {
    typed = event.target.value.trim().toLowerCase();
    tabs.forEach((tab) => {
        const hits = inGroup(tab.dataset.group).filter((use) => fits(use, typed)).length;
        one('[data-hits]', tab).textContent = typed ? `, ${hits}` : '';
    });
    const found = typed && uses.find((use) => fits(use, typed));
    if (found) {
        turnTo(groupOf(found));
        pick(found);
    }
    // A group with nothing that fits is not greyed out as a whole.
    uses.forEach((use) => {
        const any = inGroup(groupOf(use)).some((other) => fits(other, typed));
        use.classList.toggle('off', typed !== '' && any && !fits(use, typed));
    });
});
