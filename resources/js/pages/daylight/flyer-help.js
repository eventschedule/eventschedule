/*
 * Two things a flyer dropped on the homepage needs (home-flyer.js): the captcha, whose script is asked
 * for with the first flyer and shows itself only if it must, and a clock time in words.
 */
let widget = null;

export function captcha(box, siteKey) {
    if (!siteKey) {
        return Promise.resolve('');
    }
    return new Promise((done) => {
        const answer = (token) => done(token || '');
        setTimeout(answer, 45000);
        const run = () => {
            if (widget !== null) {
                window.turnstile.remove(widget);
            }
            widget = window.turnstile.render(box, { sitekey: siteKey, appearance: 'interaction-only', theme: 'dark', callback: answer, 'error-callback': () => answer(''), 'unsupported-callback': () => answer('') });
        };
        if (window.turnstile) {
            run();
            return;
        }
        const script = document.createElement('script');
        script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
        script.onload = run;
        script.onerror = () => answer('');
        document.head.append(script);
    });
}

export const clock = (time) => {
    const [h, m] = time.split(':').map(Number);

    return `${h % 12 || 12}${m ? ':' + String(m).padStart(2, '0') : ''} ${h < 12 ? 'AM' : 'PM'}`;
};
