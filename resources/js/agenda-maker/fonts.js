/**
 * The agenda maker's fonts, which are files of this site (public/vendor/fonts, written by
 * `php artisan fonts:download`), never a font CDN.
 *
 * On the page a family is used through its own font.css, linked once. For the image download the
 * same files are read back and written into the picture as data URLs, because a picture drawn
 * from an SVG cannot fetch anything.
 */
import { FONTS } from './styles.js';

const BASE = '/vendor/fonts/';
const linked = new Set();
const embedded = new Map();

export function linkFonts(families) {
    families.forEach((family) => {
        const font = FONTS[family];
        if (!font || linked.has(family)) {
            return;
        }
        linked.add(family);
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = `${BASE}${font.dir}/font.css`;
        document.head.appendChild(link);
    });
}

/** Waits (briefly) until the families are ready to draw, so a picture is not made in a fallback. */
export async function fontsReady(families) {
    if (!document.fonts || !document.fonts.load) {
        return;
    }
    const loads = [];
    families.forEach((family) => {
        loads.push(document.fonts.load(`400 16px '${family}'`), document.fonts.load(`700 16px '${family}'`));
    });
    await Promise.race([Promise.allSettled(loads), new Promise((r) => setTimeout(r, 4000))]);
}

function toDataUrl(blob) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.onerror = () => reject(reader.error);
        reader.readAsDataURL(blob);
    });
}

async function embedFamily(family) {
    const font = FONTS[family];
    if (!font) {
        return '';
    }
    const dir = `${BASE}${font.dir}/`;
    const css = await (await fetch(`${dir}font.css`)).text();
    const blocks = css.match(/@font-face\s*\{[^}]*\}/g) || [];
    const out = await Promise.all(blocks.map(async (block) => {
        const match = /url\(\s*['"]?([A-Za-z0-9_\-.]+\.woff2)['"]?\s*\)/.exec(block);
        if (!match) {
            return '';
        }
        const response = await fetch(dir + match[1]);
        if (!response.ok) {
            return '';
        }
        const data = await toDataUrl(await response.blob());

        return block.replace(match[0], `url(${data})`);
    }));

    return out.join('\n');
}

/** @font-face rules for the families, with the font files inside them. */
export async function embeddedFontCss(families) {
    const parts = await Promise.all(families.map((family) => {
        if (!embedded.has(family)) {
            embedded.set(family, embedFamily(family).catch(() => {
                embedded.delete(family);

                return '';
            }));
        }

        return embedded.get(family);
    }));

    return parts.join('\n');
}
