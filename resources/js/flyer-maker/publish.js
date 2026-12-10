/**
 * "Publish as a live event" on the flyer maker (/event-flyer-maker): the one thing the tool ever
 * sends, and only when that button is pressed. It posts the flyer's details and the flyer itself,
 * drawn as a picture, to the server (App\Services\Events\FlyerHandoff), which keeps them for two
 * hours and answers with an address on the app, where the event form opens filled in with the
 * flyer as the event's picture. The request is the tools' shared one (../tools/handoff.js).
 *
 * Only the fields the server reads go. The photo and the logo are never sent on their own: they
 * are in the picture of the flyer, as the visitor sees it.
 */
import { sendHandoff } from '../tools/handoff.js';
import { SIZES, renderFlyer } from './render.js';

/** The picture's longest side: a sharp event image that stays well under the size the server takes. */
export const IMAGE_MAX_SIDE = 1600;

/** Under the server's cap (FlyerHandoff::MAX_IMAGE_KB) and under the 2 MB a stock PHP takes in one upload. */
export const IMAGE_MAX_BYTES = 1_900_000;

const text = (value, length) => String(value ?? '').trim().slice(0, length);
const time = (value) => (/^([01]\d|2[0-3]):[0-5]\d$/.test(value || '') ? value : '');

export function toHandoff(state) {
    return {
        title: text(state.title, 160),
        tagline: text(state.tagline, 160),
        date: /^\d{4}-\d{2}-\d{2}$/.test(state.date || '') ? state.date : '',
        start: time(state.start),
        end: time(state.end),
        when: text(state.when, 160),
        mode: state.mode === 'online' ? 'online' : 'venue',
        venue: text(state.venue, 160),
        address: text(state.address, 160),
        online: text(state.online, 160),
        price: text(state.price, 80),
        line: text(state.line, 160),
        host: text(state.host, 160),
        link: text(state.link, 300),
    };
}

/** Whether there is anything to publish: an event needs a name. */
export function canPublish(state) {
    return text(state.title, 160) !== '';
}

/** The size the picture is drawn at: the chosen size, its longest side at most IMAGE_MAX_SIDE. */
export function imageSize(size) {
    const S = SIZES[size] || SIZES.square;
    const k = Math.min(1, IMAGE_MAX_SIDE / Math.max(S.w, S.h));

    return { w: Math.round(S.w * k), h: Math.round(S.h * k), scale: k };
}

function toBlob(canvas, quality) {
    return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
}

/** The flyer as the visitor sees it, as a JPEG under IMAGE_MAX_BYTES, or null when the browser cannot make one. */
export async function flyerPicture(state, assets, pageLang) {
    const { w, h, scale } = imageSize(state.size);
    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    renderFlyer(canvas.getContext('2d'), { state, size: state.size, design: state.design, scale, assets, pageLang });

    for (const quality of [0.9, 0.82, 0.72, 0.6]) {
        const blob = await toBlob(canvas, quality);
        if (blob && blob.size <= IMAGE_MAX_BYTES) {
            return blob;
        }
    }

    return null;
}

/**
 * Sends the flyer and hands back the address to go to, or throws an Error whose message can be
 * shown as it is.
 */
export async function publishFlyer(url, state, assets, pageLang, honeypot = '') {
    const picture = await flyerPicture(state, assets, pageLang);
    if (!picture) {
        throw new Error('Your browser could not draw the flyer as a picture. Try another browser.');
    }

    const body = new FormData();
    Object.entries(toHandoff(state)).forEach(([key, value]) => body.append(key, value));
    body.append('website', honeypot);
    body.append('image', picture, 'flyer.jpg');

    return sendHandoff(url, body, 'Something in this flyer could not be published. Shorten the longest lines and try again.');
}
