/**
 * The agenda maker's look (style, colour, fonts, paper and the rest) and its two pictures, kept in
 * this browser's localStorage beside the agenda, plus what the page needs for them: the paper's
 * stylesheet, the fonts the look draws with, and the @page size the print copy is laid out on.
 */
import { reactive, watch } from 'vue';
import themeCss from './themes.css?inline';
import { browserLanguage } from './agenda.js';
import { linkFonts } from './fonts.js';
import {
    BANNER_KEY, BANNER_MAX_CHARS, LOGO_KEY, LOGO_MAX_CHARS, LOOK_KEY,
    cleanLook, cleanPicture, defaultPaper, lookFamilies, paperSize,
} from './styles.js';

export { themeCss };

function read(key) {
    try {
        return localStorage.getItem(key);
    } catch (e) {
        return null;
    }
}

function write(key, value) {
    try {
        if (value) {
            localStorage.setItem(key, value);
        } else {
            localStorage.removeItem(key);
        }

        return true;
    } catch (e) {
        // Full or turned off: the look still works until the page is closed.
        return false;
    }
}

function styleElement(id, last = false) {
    let el = document.getElementById(id);
    if (!el) {
        el = document.createElement('style');
        el.id = id;
        // The page's own print rules are in <body>; the paper size has to come after them.
        (last ? document.body : document.head).appendChild(el);
    }

    return el;
}

export function useLook() {
    let saved = null;
    try {
        saved = JSON.parse(read(LOOK_KEY) || 'null');
    } catch (e) {
        saved = null;
    }
    const look = reactive(cleanLook(saved));
    if (!saved) {
        // A first visit: the paper people print on where they are (agenda.js picks the clock the same way).
        look.paper = defaultPaper(browserLanguage());
    }
    const pictures = reactive({
        logo: cleanPicture(read(LOGO_KEY), LOGO_MAX_CHARS),
        banner: cleanPicture(read(BANNER_KEY), BANNER_MAX_CHARS),
    });

    styleElement('am-themes').textContent = themeCss;

    let timer = null;
    watch(look, () => {
        clearTimeout(timer);
        timer = setTimeout(() => write(LOOK_KEY, JSON.stringify(look)), 250);
    }, { deep: true });

    // The print copy is laid out at the paper's own width, with no side margins, so the page
    // prints exactly as the preview shows it; later pages get a margin at the top.
    watch(() => [look.paper, look.orientation], () => {
        styleElement('am-page', true).textContent = `@media print { @page { size: ${paperSize(look).css}; margin: 12mm 0; } @page :first { margin-top: 0; } }`;
    }, { immediate: true });

    watch(() => [look.style, look.fonts], () => linkFonts(lookFamilies(look)), { immediate: true });

    /** Keeps a picture; false when this browser has no room to keep it past a refresh. */
    function setPicture(which, value) {
        pictures[which] = value || '';

        return write(which === 'logo' ? LOGO_KEY : BANNER_KEY, value || '');
    }

    return { look, pictures, setPicture };
}
