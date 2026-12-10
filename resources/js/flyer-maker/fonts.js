/**
 * The flyer maker's type: font pairings, and loading them from this site's own copies.
 *
 * Every face is one of the schedule fonts already served from public/vendor/fonts/<Name>/font.css
 * (App\Console\Commands\DownloadFonts), so nothing is fetched from Google or any other host. A
 * pairing names a display face and a text face for each script, because most display faces have
 * no Hebrew or Arabic: a title is set in the face for the script it is written in, at that face's
 * own weight, rather than falling back to a system font mid-word.
 */

const face = (family, weight = 400) => ({ family, weight });

export const PAIRINGS = {
    poster: {
        label: 'Poster: Anton and Inter',
        display: { latin: face('Anton'), he: face('Secular One'), ar: face('Lalezar') },
        text: { latin: 'Inter', he: 'Heebo', ar: 'Cairo' },
    },
    grotesk: {
        label: 'Heavy: Archivo Black and DM Sans',
        display: { latin: face('Archivo Black'), he: face('Heebo', 700), ar: face('Cairo', 700) },
        text: { latin: 'DM Sans', he: 'Heebo', ar: 'Cairo' },
    },
    geometric: {
        label: 'Modern: Space Grotesk and Inter',
        display: { latin: face('Space Grotesk', 700), he: face('Rubik', 700), ar: face('Readex Pro', 700) },
        text: { latin: 'Inter', he: 'Rubik', ar: 'Readex Pro' },
    },
    slab: {
        label: 'Slab: Alfa Slab One and Work Sans',
        display: { latin: face('Alfa Slab One'), he: face('Suez One'), ar: face('Lalezar') },
        text: { latin: 'Work Sans', he: 'Assistant', ar: 'Cairo' },
    },
    condensed: {
        label: 'Condensed: Bebas Neue and Barlow',
        display: { latin: face('Bebas Neue'), he: face('Karantina', 700), ar: face('Changa', 700) },
        text: { latin: 'Barlow', he: 'Heebo', ar: 'Changa' },
    },
    classic: {
        label: 'Classic: Cormorant Garamond and Montserrat',
        display: { latin: face('Cormorant Garamond', 700), he: face('Frank Ruhl Libre', 700), ar: face('El Messiri', 700) },
        text: { latin: 'Montserrat', he: 'Assistant', ar: 'El Messiri' },
    },
    serif: {
        label: 'Editorial: Playfair Display and Inter',
        display: { latin: face('Playfair Display', 700), he: face('Frank Ruhl Libre', 700), ar: face('Amiri', 700) },
        text: { latin: 'Inter', he: 'Heebo', ar: 'Cairo' },
    },
    rounded: {
        label: 'Friendly: Fredoka One and Karla',
        display: { latin: face('Fredoka One'), he: face('Varela Round'), ar: face('Baloo Bhaijaan 2', 700) },
        text: { latin: 'Karla', he: 'Varela Round', ar: 'Baloo Bhaijaan 2' },
    },
    marker: {
        label: 'Hand-drawn: Permanent Marker and Karla',
        display: { latin: face('Permanent Marker'), he: face('Amatic SC', 700), ar: face('Marhey', 700) },
        text: { latin: 'Karla', he: 'Heebo', ar: 'Marhey' },
    },
    clean: {
        label: 'Clean: Montserrat and Inter',
        display: { latin: face('Montserrat', 700), he: face('Heebo', 700), ar: face('Cairo', 700) },
        text: { latin: 'Inter', he: 'Heebo', ar: 'Cairo' },
    },
};

/** Each design's own pairing, used while the font choice is Automatic. */
export const DESIGN_PAIRING = {
    spotlight: 'grotesk',
    bold: 'poster',
    minimal: 'geometric',
    retro: 'slab',
    gig: 'condensed',
    elegant: 'classic',
    festival: 'rounded',
    corporate: 'clean',
};

export function pairingFor(design, choice) {
    return PAIRINGS[choice] || PAIRINGS[DESIGN_PAIRING[design]] || PAIRINGS.clean;
}

/** Every family a pairing can draw with, for each script. */
function familiesOf(pairing) {
    const set = new Set();
    Object.values(pairing.display).forEach((f) => set.add(f.family));
    Object.values(pairing.text).forEach((f) => set.add(f));

    return [...set];
}

const linked = new Map();

function stylesheet(base, family) {
    if (linked.has(family)) {
        return linked.get(family);
    }
    const promise = new Promise((resolve) => {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = `${base}/${family.replace(/ /g, '_')}/font.css`;
        link.onload = () => resolve(true);
        link.onerror = () => resolve(false);
        document.head.appendChild(link);
    });
    linked.set(family, promise);

    return promise;
}

const loaded = new Set();

/**
 * Loads what a pairing needs to draw `text`: the stylesheets, then the files for the characters
 * in it (a font.css splits a face by script, and the browser fetches only the parts asked for).
 * Resolves true when something new arrived, so the caller knows to draw again.
 */
export async function loadPairing(base, pairing, text) {
    const families = familiesOf(pairing);
    await Promise.all(families.map((f) => stylesheet(base, f)));
    const t = String(text || '');
    // A face is split into files by script; what decides which arrive is which scripts are used.
    const scripts = [/[\u0590-\u05FF]/, /[\u0600-\u06FF\uFB50-\uFEFF]/, /[\u0400-\u04FF]/, /[\u0100-\u024F\u1E00-\u1EFF]/]
        .map((re) => (re.test(t) ? '1' : '0')).join('');
    const sample = `${t.slice(0, 400)} AaBb 0123`;
    const wanted = [];
    Object.values(pairing.display).forEach((f) => wanted.push(`${f.weight} 40px "${f.family}"`));
    Object.values(pairing.text).forEach((f) => {
        wanted.push(`400 40px "${f}"`);
        wanted.push(`700 40px "${f}"`);
    });
    let fresh = false;
    await Promise.all(wanted.map(async (spec) => {
        const key = `${spec}|${scripts}`;
        if (loaded.has(key)) {
            return;
        }
        try {
            await document.fonts.load(spec, sample);
            loaded.add(key);
            fresh = true;
        } catch (e) {
            // A face that will not load leaves its text in the next face of the stack.
        }
    }));

    return fresh;
}
