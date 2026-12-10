/**
 * Copying and downloading for the agenda maker, with the fallbacks older and stricter browsers
 * need. Nothing here leaves the browser.
 */

/** @returns {Promise<boolean>} whether the text reached the clipboard */
export async function copyText(text, html = '') {
    try {
        if (html && navigator.clipboard && window.isSecureContext && typeof ClipboardItem === 'function') {
            await navigator.clipboard.write([new ClipboardItem({
                'text/plain': new Blob([text], { type: 'text/plain' }),
                'text/html': new Blob([html], { type: 'text/html' }),
            })]);

            return true;
        }
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);

            return true;
        }
    } catch (e) {
        // Fall through to the old way.
    }
    const area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    let done = false;
    try {
        done = document.execCommand('copy');
    } catch (e) {
        done = false;
    }
    area.remove();

    return done;
}

export function download(text, name, type) {
    const url = URL.createObjectURL(text instanceof Blob ? text : new Blob([text], { type }));
    const link = document.createElement('a');
    link.href = url;
    link.download = name;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
