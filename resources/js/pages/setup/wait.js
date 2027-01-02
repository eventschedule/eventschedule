/*
 * While their words are being read (setup.progress, state work, before there is a schedule): a soft band
 * goes along the sentence at reading speed, then each picture in turn is ringed, and the line under it
 * says which. It shows what they sent and nothing else. With less motion the line changes and nothing moves.
 */
import { all, one } from '../daylight/bind.js';
import { say } from './lit.js';

const BAND = 3;
const PICTURE = 1100;
const wait = (ms) => new Promise((done) => { setTimeout(done, ms); });

/** Each word with the space after it in an element of its own, so that the band has no gaps. */
function cut(sentence) {
    const words = [];
    const texts = [];
    const walk = document.createTreeWalker(sentence, NodeFilter.SHOW_TEXT);
    while (walk.nextNode()) texts.push(walk.currentNode);
    texts.forEach((text) => {
        const parts = text.data.match(/\s*\S+\s*/g);
        if (!parts) return;
        const cutUp = parts.map((part) => Object.assign(document.createElement('span'), { className: 'rd', textContent: part }));
        words.push(...cutUp);
        text.replaceWith(...cutUp);
    });
    return words;
}

/** Starts reading, and hands back how to stop its words (the server has said more) and how to stop it all. */
export function readAlong(root, says, calm) {
    const sentence = one('[data-reads]', root);
    const pictures = all('.given li', root);
    const words = sentence && !calm ? cut(sentence) : [];
    const under = one('[data-now] p', root)?.textContent || '';
    let going = true;
    let speaks = !one('[data-now]', root)?.hasAttribute('data-said');
    const tell = (line) => { if (speaks && line) say(root, line, under, true); };

    (async () => {
        while (going) {
            if (sentence) {
                tell(says.reading);
                for (let n = 0; going && n < words.length + BAND; n += 1) {
                    words[n]?.classList.add('is-read');
                    words[n - BAND]?.classList.remove('is-read');
                    if (words[n] && sentence.scrollHeight > sentence.clientHeight + 4) sentence.scrollTop = words[n].offsetTop - sentence.offsetTop - 60;
                    await wait(110 + 24 * Math.min(12, words[n]?.textContent.length || 0));
                }
                if (!words.length) await wait(5000);
            }
            if (pictures.length) tell(says.pictures);
            for (const picture of calm ? [] : pictures) {
                if (!going) break;
                picture.classList.add('is-read');
                await wait(PICTURE);
                picture.classList.remove('is-read');
            }
            await wait(calm && pictures.length ? 5000 : 500);
        }
    })();

    return { hush() { speaks = false; }, stop() { going = false; } };
}
