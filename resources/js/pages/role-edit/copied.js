// What a Copy button of the schedule form (role/edit.blade.php) shows for a moment, once its text is on the
// clipboard. Pressed again in that moment it shows it for a whole moment more and is then what it was before the
// first press: each button used to keep what it showed at the second one, and said "Copied" for good.

const held = new WeakMap();

export function showCopied(button, draw, ms = 2000) {
    const hold = held.get(button) || { was: button.innerHTML };
    clearTimeout(hold.timer);
    draw(button);
    hold.timer = setTimeout(() => {
        button.innerHTML = hold.was;
        held.delete(button);
    }, ms);
    held.set(button, hold);
}
