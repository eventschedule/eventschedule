/**
 * "Publish as a live event" on the agenda maker (/event-agenda-maker): the one thing the tool ever
 * sends. Pressed, it posts the agenda to the server, which keeps it for two hours under a random
 * token (App\Services\Events\AgendaHandoff) and answers with an address on the app; the browser
 * goes there, and the event form opens filled in. Nothing is sent before the button is pressed.
 *
 * Only the fields the server reads go: the name, the first day, the number of days and each row's
 * day, start, length and words. Row ids, the clock and anything a later version of the tool keeps
 * stay in the browser.
 */

const text = (value, length) => String(value ?? '').trim().slice(0, length);

export function toHandoff(state) {
    const days = Math.min(14, Math.max(1, parseInt(state.days, 10) || 1));

    return {
        name: text(state.name, 200),
        date: /^\d{4}-\d{2}-\d{2}$/.test(state.date || '') ? state.date : null,
        days,
        layout: ['agenda', 'itinerary', 'runofshow'].includes(state.layout) ? state.layout : 'agenda',
        items: (state.rows || []).slice(0, 150).map((row) => ({
            day: Math.min(days, Math.max(1, parseInt(row.day, 10) || 1)),
            start: /^\d{2}:\d{2}$/.test(row.start || '') ? row.start : null,
            duration: /^\d{1,4}$/.test(String(row.duration ?? '')) ? Math.min(1440, parseInt(row.duration, 10)) : null,
            title: text(row.title, 200),
            who: text(row.who, 200),
            where: text(row.where, 200),
            note: text(row.note, 1000),
        })),
    };
}

/** Whether there is anything to publish: an item with a name. */
export function canPublish(state) {
    return (state.rows || []).some((row) => String(row.title ?? '').trim() !== '');
}

/**
 * Sends the agenda and hands back the address to go to, or throws an Error whose message can be
 * shown as it is.
 */
export async function publishAgenda(url, state, honeypot = '') {
    let response;
    try {
        response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ ...toHandoff(state), website: honeypot }),
        });
    } catch (e) {
        throw new Error('Could not reach Event Schedule. Check your connection and try again.');
    }

    let data = {};
    try {
        data = await response.json();
    } catch (e) {
        data = {};
    }

    if (response.ok && typeof data.url === 'string') {
        return data.url;
    }
    if (response.status === 429) {
        throw new Error('Too many tries. Wait a few minutes and press Publish again.');
    }
    if (response.status === 422 && data.message && ! data.errors) {
        throw new Error(data.message);
    }
    if (response.status === 413 || response.status === 422) {
        throw new Error('Something in this agenda could not be published. Shorten the longest items and try again.');
    }

    throw new Error('Something went wrong. Try again in a moment.');
}
