/*
 * The page of a request (resources/views/setup). First the code: it is drawn as 123 456, and the
 * mail's button brings it behind the # of the address, which is filled in and then taken off the
 * address, so it is in no history entry and on no screenshot. Pressing Start stays the visitor's.
 * Then what becomes of it (setup/progress.js).
 */
import { one } from './daylight/bind.js';
import { watchSetup } from './setup/progress.js';

const code = one('[data-code]');

if (code) {
    const draw = () => {
        const digits = code.value.replace(/\D/g, '').slice(0, 6);
        code.value = digits.length > 3 ? `${digits.slice(0, 3)} ${digits.slice(3)}` : digits;
    };
    code.addEventListener('input', draw);
    // Typed behind the #, or arriving there when the mail is opened in the same tab.
    const fromMail = () => {
        const [, digits] = window.location.hash.match(/^#(\d{6})$/) || [];
        if (digits) {
            code.value = digits;
            draw();
            window.history.replaceState(null, '', window.location.pathname + window.location.search);
            one('button[type="submit"]', code.form).focus();
        }
    };
    window.addEventListener('hashchange', fromMail);
    fromMail();
}

const wrote = one('[data-copy-wrote]');
wrote?.addEventListener('click', async () => {
    await navigator.clipboard.writeText(one('[data-wrote]').textContent);
    wrote.textContent = wrote.dataset.copied;
});

const progress = one('[data-setup]');
if (progress) watchSetup(progress);
