/**
 * The agenda as a PNG, with no library: the laid-out paper is serialized into an SVG
 * <foreignObject> together with the paper's own stylesheet (themes.css) and its fonts as data
 * URLs, the SVG is loaded as an image, and the image is drawn onto a canvas. Nothing leaves the
 * browser. A browser that will not let a canvas holding such a picture be read (some older
 * Safari versions) throws here, and the caller says so and points to Save as PDF.
 */

function loadImage(src) {
    return new Promise((resolve, reject) => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => reject(new Error('The picture could not be drawn.'));
        img.src = src;
    });
}

function canvasBlob(canvas) {
    return new Promise((resolve, reject) => {
        canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('The picture could not be saved.'))), 'image/png');
    });
}

/**
 * Draws `node` (laid out at `width` by `height` CSS pixels) onto a canvas of `frame` pixels,
 * scaled to fit and centered on `background`. Returns the PNG as a Blob.
 */
export async function drawPng({ node, width, height, frame, css, background }) {
    const html = new XMLSerializer().serializeToString(node);
    const scale = Math.min(frame.width / width, frame.height / height);
    const drawW = Math.round(width * scale);
    const drawH = Math.round(height * scale);
    const safeCss = String(css).replace(/\]\]>/g, '');
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${drawW}" height="${drawH}" viewBox="0 0 ${width} ${height}">`
        + `<foreignObject x="0" y="0" width="${width}" height="${height}">`
        + `<div xmlns="http://www.w3.org/1999/xhtml" style="width:${width}px;height:${height}px;overflow:hidden">`
        + `<style><![CDATA[${safeCss}]]></style>${html}</div></foreignObject></svg>`;

    const img = await loadImage(`data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`);
    if (img.decode) {
        await img.decode().catch(() => {});
    }

    const canvas = document.createElement('canvas');
    canvas.width = frame.width;
    canvas.height = frame.height;
    const ctx = canvas.getContext('2d');
    const draw = () => {
        ctx.fillStyle = background;
        ctx.fillRect(0, 0, frame.width, frame.height);
        ctx.drawImage(img, Math.round((frame.width - drawW) / 2), Math.round((frame.height - drawH) / 2), drawW, drawH);
    };
    draw();
    // Fonts inside an SVG picture can settle a moment after it loads: draw again once they have.
    await new Promise((r) => setTimeout(r, 120));
    draw();

    return canvasBlob(canvas);
}
