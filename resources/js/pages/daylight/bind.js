/*
 * The daylight pages are whole as the server draws them; their scripts only rewrite the places that
 * change. A place says its name (`data-t="keep"`), and `write({ keep: '$22.08' })` fills every one
 * of them, as text. Nothing here ever writes markup.
 */
export const all = (selector, root = document) => Array.from(root.querySelectorAll(selector));
export const one = (selector, root = document) => root.querySelector(selector);

export function write(values, root = document) {
    Object.entries(values).forEach(([name, value]) => all(`[data-t="${name}"]`, root).forEach((el) => {
        if (el.textContent !== String(value)) {
            el.textContent = value;
        }
    }));
}

/** Marks one button of a group as the pressed one. */
export function press(buttons, chosen) {
    buttons.forEach((button) => button.setAttribute('aria-pressed', String(button === chosen)));
}

/** Runs `then(value, button, buttons)` when a button carrying the attribute is pressed. */
export function onPress(attribute, then, root = document) {
    const buttons = all(`[${attribute}]`, root);
    buttons.forEach((button) => button.addEventListener('click', () => then(button.getAttribute(attribute), button, buttons)));

    return buttons;
}
