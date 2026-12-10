/**
 * "Publish as a live event" on the free tools of the marketing site: the one request each tool
 * makes, and only when that button is pressed. The tool posts its work to its own publish address
 * (App\Http\Controllers\ToolHandoffController), the server keeps it for two hours under a random
 * token (App\Services\Events\ToolHandoff) and answers with an address on the app; the browser goes
 * there, and the event form opens filled in.
 *
 * Shared by the agenda maker (../agenda-maker/publish.js, a JSON body) and the flyer maker
 * (../flyer-maker/publish.js, a multipart form with the flyer as a picture). This module touches
 * no DOM beyond fetch, so the page tests run it in Node.
 */

/**
 * Sends a tool's work and hands back the address to go to, or throws an Error whose message can be
 * shown as it is. `body` is a FormData (sent as it is) or a plain object (sent as JSON); `tooBig`
 * is what to say when the server refuses the work's size or a field in it.
 */
export async function sendHandoff(url, body, tooBig) {
    const isForm = typeof FormData !== 'undefined' && body instanceof FormData;
    let response;
    try {
        response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: isForm ? { Accept: 'application/json' } : { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: isForm ? body : JSON.stringify(body),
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
        throw new Error(tooBig);
    }

    throw new Error('Something went wrong. Try again in a moment.');
}
