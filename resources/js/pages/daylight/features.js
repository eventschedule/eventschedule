/*
 * /features: the board of forty keys. A key reads its feature out, a plan lights the keys it
 * includes, and the accent swatches below repaint the sample beside them. What a feature is called,
 * does and costs is read from the list under the board, so it is written once.
 */
import { all, onPress, one, press, write } from './bind.js';

const rank = { free: 0, pro: 1, ent: 2 };
const board = one('#board');

onPress('data-key', (key, button, buttons) => {
    const feature = one(`[data-feature="${key}"]`);
    const link = one('h3 a', feature);
    const tag = one('.tag', feature);
    const read = (name) => one(`[data-read="${name}"]`, board);

    press(buttons, button);
    read('plan').className = tag.className;
    read('plan').textContent = tag.textContent;
    read('name').textContent = link.textContent;
    read('about').textContent = link.textContent;
    read('says').textContent = one('p', feature).textContent;
    read('link').href = link.href;
}, board);

onPress('data-show', (plan, button, buttons) => {
    press(buttons, button);
    all('[data-key]', board).forEach((key) => key.classList.toggle('on', rank[key.dataset.plan] <= rank[plan]));
    all('.keys > div', board).forEach((bank) => { one('[data-lit]', bank).textContent = all('.led.on', bank).length; });
    one('[data-lit-all]', board).textContent = all('.led.on', board).length;
    write({ note: button.dataset.note }, board);
}, board);

onPress('data-ink', (hex, button, buttons) => {
    press(buttons, button);
    one('[data-inked]').style.setProperty('--shade', hex);
});
