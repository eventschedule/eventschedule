/*
 * What a description already says (describe.js): four yes-or-no guesses, worked out in the browser
 * while somebody writes. They only tick a hint, so a wrong one costs nothing. The names of days and
 * months are the browser's own, in every language of the app.
 */
let names = null;

function calendarWords(languages) {
    const found = new Set();
    languages.forEach((language) => {
        try {
            const weekday = new Intl.DateTimeFormat(language, { weekday: 'long', timeZone: 'UTC' });
            const month = new Intl.DateTimeFormat(language, { month: 'long', timeZone: 'UTC' });
            for (let i = 0; i < 7; i++) {
                found.add(weekday.format(Date.UTC(2027, 1, 1 + i)).toLowerCase());
            }
            for (let i = 0; i < 12; i++) {
                found.add(month.format(Date.UTC(2027, i, 1)).toLowerCase());
            }
        } catch {
            // A browser without this language.
        }
    });

    // "may", "mai" and "mars" are also words of their own.
    return Array.from(found).filter((name) => name.length > 4 || /[^\u0000-\u024f]/.test(name));
}

/** Written in letters these guesses know too little of: then the hint has no boxes, because a wrong one reads as a test failed. */
export const canTell = (text) => !/[\u0370-\u1fff\u3040-\uffdc]/.test(text);

export function says(text, languages) {
    names ??= calendarWords(languages);
    const low = text.toLowerCase();

    return {
        what: text.trim().split(/\s+/).length > 3,
        when: names.some((name) => low.includes(name))
            || /\b\d{1,2}[:.]\d\d\b|\b\d{1,2}\s?(am|pm|uhr|h)\b|\b(daily|weekly|monthly|every|timetable|noon|midnight)\b/i.test(text),
        where: /\b(in|at|on|en|em|im|à|bei|te|la)\s+(the\s+|la\s+|le\s+|el\s+)?\p{Lu}\p{L}+/u.test(text)
            || /\b(street|road|square|avenue|hall|online|zoom|calle|rua|rue|via|straat)\b|straße|רחוב|شارع|улиц/i.test(text),
        price: /[$€£₪₺₽]\s?\d|\d\s?([$€£₪₺₽]|usd|eur|gbp|pounds|euros?|dollars|שקל|ש"ח)/i.test(text)
            || /\b(free|tickets?|pay|price|donation|gratis|gratuit|kostenlos)\b|חינם|כרטיס|مجان/i.test(text),
    };
}
