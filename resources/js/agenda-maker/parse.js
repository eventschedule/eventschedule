/**
 * Paste to import, for the event agenda maker: turn an agenda copied from an email, a document,
 * a WhatsApp chat or a spreadsheet into editor rows.
 *
 *   const { name, items, days, date, clock, warnings } = parseAgenda(text);
 *
 * `items` are agenda.js rows ({ id, day, start 'HH:MM' or '', duration minutes as text or '',
 * title, who, where, note }, plus `track` from a spreadsheet's Track column). `days` lists every
 * day found ({ day, label, date }), at least one. It never throws: anything it cannot read becomes
 * a warning ({ code, line, text, message }) and the rest still comes through.
 *
 * What it reads:
 * - times: 9am, 9 a.m., 9:00, 09:00, 9.30 (at the start of a line), 21:00, 9h30, 9:00 AM,
 *   9:00:00 AM; ranges 9-10:30, 9:00-10:30, 9:00 to 10:30, 9am-5pm, 09:00 - 09:30, 11-1pm;
 *   a time at the start of a line, at its end ("Welcome 9:00", "התכנסות 09:00"), or within it
 * - bullets, numbered lists, WhatsApp message prefixes, Markdown headings, bold and tables,
 *   tab-separated spreadsheet rows (with or without a header row such as Time / Session /
 *   Speaker / Room), and "|" separated columns
 * - day headings that start a new day: "Day 1", "Day 2: Arrival", "Saturday", "Sat 14 June",
 *   "June 14, 2026", "יום ראשון", "יום ב'", "اليوم الأول"
 * - a speaker after " - ", " | ", " with ", " by " or in parentheses when it is plainly a
 *   person's name; a place when it says so ("Room B", "Main hall", "@ Terrace"); a length in
 *   parentheses ("(30 min)") or at the end
 * - a line without a time: a "Speaker: ..." or "Room: ..." line fills that field of the item
 *   above, an indented, lowercase or long line is the item's note, and anything else is an item
 *   of its own with no time (which follows on from the one above in the editor). The first line,
 *   when it has no time and the paste has times, is the agenda's name.
 *
 * Twelve-hour times without am or pm are read the way a person would: each is the first of its
 * two readings that is not earlier than the item before it on the same day, so 7:00 after
 * 6:30 pm stays in the evening and 1:00 after 11:30 is in the afternoon; the first time of a day
 * is morning from 7 to 11, and afternoon from 12 to 6. A paste written on a 24-hour clock (a time
 * past 12:59 and no am or pm anywhere) reads 1:00 to 6:59 as morning unless it would go back in
 * time.
 */

import { MAX_DAYS, MAX_ROWS, newId } from './agenda.js';

export const MAX_INPUT = 100000;
const MAX_LINE = 2000;
const MAX_CELLS = 20;

/** The longest length worked out from the next item's start, in minutes. */
export const MAX_GAP_FILL = 180;

const FIELD_LIMITS = { title: 200, who: 200, where: 200, note: 1000, track: 100 };

/* ---------- vocabulary ---------- */

const WEEKDAYS = [
    'monday', 'mon', 'tuesday', 'tues', 'tue', 'wednesday', 'wed', 'thursday', 'thurs', 'thur', 'thu',
    'friday', 'fri', 'saturday', 'sat', 'sunday', 'sun',
    'lunes', 'martes', 'miércoles', 'miercoles', 'jueves', 'viernes', 'sábado', 'sabado', 'domingo',
    'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche',
    'montag', 'dienstag', 'mittwoch', 'donnerstag', 'freitag', 'samstag', 'sonntag',
    'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira',
];
const MONTHS = {
    january: 1, jan: 1, february: 2, feb: 2, march: 3, mar: 3, april: 4, apr: 4, may: 5, june: 6, jun: 6,
    july: 7, jul: 7, august: 8, aug: 8, september: 9, sept: 9, sep: 9, october: 10, oct: 10,
    november: 11, nov: 11, december: 12, dec: 12,
    enero: 1, febrero: 2, marzo: 3, abril: 4, mayo: 5, junio: 6, julio: 7, agosto: 8, septiembre: 9, octubre: 10, noviembre: 11, diciembre: 12,
    janvier: 1, février: 2, fevrier: 2, mars: 3, avril: 4, mai: 5, juin: 6, juillet: 7, août: 8, aout: 8, septembre: 9, octobre: 10, novembre: 11, décembre: 12,
    januar: 1, februar: 2, märz: 3, juni: 6, juli: 7, oktober: 10, dezember: 12,
};
const NUMBER_WORDS = { one: 1, two: 2, three: 3, four: 4, five: 5, six: 6, seven: 7, eight: 8, nine: 9, ten: 10, first: 1, second: 2, third: 3, fourth: 4, fifth: 5 };
const HEBREW_DAYS = 'ראשון|שני|שלישי|רביעי|חמישי|שישי|שבת';
const ARABIC_DAYS = 'الأحد|الاحد|الاثنين|الإثنين|الثلاثاء|الأربعاء|الاربعاء|الخميس|الجمعة|السبت';

const WEEKDAY_RE = new RegExp(`^(${WEEKDAYS.join('|')})\\b\\.?,?\\s*(.*)$`, 'iu');
const DAY_WORD_RE = /^(?:day|jour|d[ií]a|tag|giorno|dag|dzie[ńn])\s*(\d{1,2}|one|two|three|four|five|six|seven|eight|nine|ten|first|second|third|fourth|fifth)\b\s*(.*)$/iu;
const DAY_ORDINAL_RE = /^(first|second|third|fourth|fifth)\s+day\b\s*(.*)$/iu;
const HEBREW_DAY_RE = new RegExp(`^(?:יום\\s+(?:\\d{1,2}|[א-ז]['׳]|${HEBREW_DAYS})|שבת)(?=$|[\\s,.:\\-–])\\s*(.*)$`, 'u');
const ARABIC_DAY_RE = new RegExp(`^(?:(?:يوم\\s+)?(?:${ARABIC_DAYS})|اليوم\\s+(?:\\d{1,2}|الأول|الثاني|الثالث|الرابع|الخامس))(?=$|[\\s,.:\\-–])\\s*(.*)$`, 'u');
const GENERIC_HEADING_RE = /^(agenda|schedule|program|programme|itinerary|run of show|run-of-show|timetable|line-?up|order of service|תוכנית|תכנית|לו"ז|לו״ז|לוח זמנים|סדר יום|סדר היום|جدول|البرنامج|جدول الأعمال)\s*:?$/iu;

const LOCATION_RE = /\b(room|rm\.?|hall|stage|auditorium|ballroom|lobby|foyer|terrace|garden|lawn|studio|suite|lounge|theater|theatre|chapel|sanctuary|gym|cafeteria|canteen|library|lab|deck|tent|pavilion|courtyard|atrium|floor|level|building|bldg|online|zoom|webinar|entrance|patio|rooftop|venue|arena|classroom|boardroom|breakout|dining|kitchen|bar|pub|cafe|café|chapel|church|hotel|front gate|main gate|gate|reception desk|amphitheater|amphitheatre)\b|(?:^|\s)(חדר|אולם|במה|לובי|כיתה|מתחם|זום|אונליין|קומה|רחבה|قاعة|غرفة|مسرح|الطابق)(?=$|\s)/iu;

// Words a title is made of that are never part of a person's name.
const NOT_NAME = new Set(('welcome lunch break coffee tea dinner breakfast brunch keynote panel session opening closing remarks '
    + 'workshop networking registration introduction intro discussion talk day main room hall stage part round team all '
    + 'everyone optional free time doors open check group groups q&a and the of for to in on at a an with by our your '
    + 'my new next last first second final morning afternoon evening night update updates review demo lightning reception '
    + 'drinks happy hour social awards ceremony service worship prayer music dance show tour walk visit trip arrival departure '
    + 'check-in check-out wrap wrap-up summary recap planning meeting class lesson lecture seminar exercise practice yoga '
    + 'meditation game games party celebration toast toasts cake photo photos dinner snacks refreshments presentation '
    + 'presentations questions answers live online virtual hybrid track tracks via about from how what why who where when '
    + 'is are be our this that these those vs versus kids children family families staff volunteers guests speakers speaker').split(' '));
const HONORIFIC_RE = /^(dr|prof|rev|mr|mrs|ms|mx|sir|dame|pastor|rabbi|father|fr|sister|sr|brother|coach|chef|judge|hon|imam|elder|bishop)\.?$/i;
const PARTICLES = new Set(['de', 'da', 'van', 'von', 'der', 'den', 'del', 'la', 'le', 'bin', 'al', 'ibn', 'di', 'du', 'dos', 'das', 'y', 'e', 'ten', 'ter']);
const HEBREW_HONORIFIC_RE = /^(ד"ר|ד״ר|דר'|פרופ'|פרופ׳|פרופסור|הרב|הרבנית|עו"ד|עו״ד|רו"ח|רו״ח|גב'|גב׳|מר|د\.|الدكتور|الأستاذ|الشيخ)$/u;

const HEADER_WORDS = {
    start: ['time', 'start', 'starts', 'start time', 'from', 'begin', 'begins', 'when', 'hour', 'שעה', 'התחלה', 'שעת התחלה', 'מ', 'الوقت', 'البداية'],
    end: ['end', 'ends', 'end time', 'until', 'to', 'finish', 'finishes', 'סיום', 'שעת סיום', 'עד', 'النهاية'],
    duration: ['duration', 'length', 'mins', 'minutes', 'min', 'משך', 'זמן', 'المدة'],
    title: ['session', 'title', 'event', 'activity', 'item', 'topic', 'what', 'program', 'programme', 'agenda', 'description of session', 'name', 'segment', 'נושא', 'תוכן', 'פעילות', 'כותרת', 'אירוע', 'الموضوع', 'النشاط', 'العنوان'],
    who: ['speaker', 'speakers', 'presenter', 'presenters', 'host', 'hosts', 'who', 'lead', 'leader', 'facilitator', 'by', 'owner', 'responsible', 'moderator', 'performer', 'artist', 'מרצה', 'מרצים', 'מנחה', 'דובר', 'דוברת', 'אחראי', 'המتحدث', 'المتحدث', 'المقدم'],
    where: ['room', 'location', 'venue', 'where', 'place', 'stage', 'hall', 'מקום', 'חדר', 'אולם', 'המקום', 'القاعة', 'المكان'],
    track: ['track', 'stream', 'מסלול', 'المسار'],
    note: ['notes', 'note', 'details', 'description', 'cue', 'cues', 'comments', 'comment', 'remarks', 'הערות', 'פרטים', 'ملاحظات'],
    day: ['day', 'date', 'יום', 'תאריך', 'اليوم', 'التاريخ'],
};
const HEADER_LOOKUP = new Map();
Object.entries(HEADER_WORDS).forEach(([field, words]) => words.forEach((w) => HEADER_LOOKUP.set(w, field)));

/* ---------- small helpers ---------- */

const clip = (value, field) => String(value || '').trim().slice(0, FIELD_LIMITS[field]);
const hhmm = (minutes) => {
    const m = ((minutes % 1440) + 1440) % 1440;

    return `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
};
const trimSeparators = (s) => String(s || '')
    .replace(/^[\s\-–—:|.,;)\]>•*]+/u, '')
    .replace(/[\s\-–—:|,;(\[<]+$/u, '')
    .trim();
const hasLatinLetters = (s) => /[A-Za-zÀ-ɏ]/.test(s);

function normalize(text) {
    return text
        .replace(/\r\n?/g, '\n')
        .replace(/[\u00a0\u2007\u202f\u2009\u200a]/g, ' ')
        .replace(/[\u200b\u200e\u200f\u202a-\u202e\u2066-\u2069\u061c\ufeff]/g, '')
        .replace(/：/g, ':')
        .replace(/[‐‑‒−]/g, '-');
}

/* ---------- times ---------- */

/**
 * Every time-like token in a string: { index, end, h, m, sep, mer, hasMin, lead, strong }.
 * `strong` means it can only be a time (it has minutes, am/pm, or an h between hour and minute).
 */
export function scanTimes(str) {
    const re = /(\d{1,2})(?:([:.hH])(\d{2})(?::\d{2})?)?(\s?([aApP])\.?\s?[mM]\.?(?![\p{L}\d]))?/gu;
    const tokens = [];
    let match;
    while ((match = re.exec(str)) !== null) {
        const index = match.index;
        const end = index + match[0].length;
        const prev = index > 0 ? str[index - 1] : '';
        const next = str[end] || '';
        const next2 = str[end + 1] || '';
        if (/[\p{L}\d$€£¥₪#/.,:]/u.test(prev)) {
            continue;
        }
        if (/\d/.test(next) || (/[.:/]/.test(next) && /\d/.test(next2))) {
            continue;
        }
        if (!match[3] && /[.:]/.test(match[2] || '')) {
            continue;
        }
        const h = Number(match[1]);
        const m = match[3] ? Number(match[3]) : 0;
        const mer = match[5] ? match[5].toLowerCase() : '';
        if (m > 59 || h > 24 || (h === 24 && m > 0) || (mer && (h === 0 || h > 12))) {
            continue;
        }
        if (!match[3] && match[2]) {
            continue;
        }
        // A bare number glued to a following letter is a count or a length ("3x", "45min"), not a time.
        if (!match[3] && !mer && /\p{L}/u.test(next)) {
            continue;
        }
        tokens.push({
            index,
            end,
            h,
            m,
            sep: match[2] || '',
            mer,
            hasMin: Boolean(match[3]),
            lead: match[1].length === 2 && match[1][0] === '0',
            strong: Boolean(match[3] || mer),
        });
    }

    return tokens;
}

const RANGE_SEP = /^(\s*)(-|–|—|~|to|until|till|thru|through|עד|إلى|الى|حتى|à|a|bis|hasta|até)(\s*)/iu;

/** Ranges and single times in a line, each { index, end, start, endTok, tight, dotOnly }. */
function timeCandidates(str) {
    const tokens = scanTimes(str);
    const out = [];
    for (let i = 0; i < tokens.length; i += 1) {
        const a = tokens[i];
        const b = tokens[i + 1];
        if (b) {
            const between = str.slice(a.end, b.index);
            const sep = RANGE_SEP.exec(between);
            if (sep && sep[0].length === between.length) {
                const word = /\p{L}/u.test(sep[2]);
                const tight = !word && sep[1] === '' && sep[3] === '';
                const spaced = word ? sep[1] !== '' && sep[3] !== '' : true;
                if (spaced && (a.strong || b.strong) && ((a.strong && b.strong) || tight || word)) {
                    out.push({ index: a.index, end: b.end, start: a, endTok: b, dotOnly: a.sep === '.' && b.sep === '.' });
                    i += 1;
                    continue;
                }
            }
        }
        if (a.strong) {
            out.push({ index: a.index, end: a.end, start: a, endTok: null, dotOnly: a.sep === '.' && !a.mer });
        }
    }

    return out;
}

const START_PREFIX = /^\s*(?:(?:at|from|starting at|starts at|start|@|מ-?|ב-?|من|في)\s*)?[(\[]?\s*$/iu;
const END_SUFFIX = /^\s*[)\].]?\s*$/u;
const NOT_A_START = /(?:until|till|before|by|ends?|finish(?:es)?|עד|حتى)\s*$/iu;

/** The time a line is about, and the line without it, or null. */
export function findTime(line) {
    const candidates = timeCandidates(line);
    if (!candidates.length) {
        return null;
    }
    let pick = candidates.find((c) => START_PREFIX.test(line.slice(0, c.index)));
    if (!pick) {
        const last = candidates[candidates.length - 1];
        if (!last.dotOnly && END_SUFFIX.test(line.slice(last.end)) && !NOT_A_START.test(line.slice(0, last.index))) {
            pick = last;
        }
    }
    if (!pick) {
        pick = candidates.find((c) => !c.dotOnly && !NOT_A_START.test(line.slice(0, c.index)));
    }
    if (!pick) {
        return null;
    }
    let before = line.slice(0, pick.index);
    let after = line.slice(pick.end);
    before = before.replace(/(?:\s*(?:at|from|@|starting at|starts at))?\s*[(\[]?\s*$/iu, '');
    after = after.replace(/^\s*[)\]]/u, '');

    return { start: pick.start, end: pick.endTok, rest: `${before} ${after}`.replace(/\s+/g, ' ').trim(), atStart: !before.trim() };
}

/**
 * The readings of a time: `fixed` when it can only be one, otherwise `options` (ascending, the
 * morning one first; 12 is noon) and `night`, what it means after midnight.
 */
function readings(tok) {
    if (tok.mer) {
        return { fixed: ((tok.h % 12) + (tok.mer === 'p' ? 12 : 0)) * 60 + tok.m };
    }
    if (tok.h === 24) {
        return { fixed: 0 };
    }
    if (tok.h >= 13 || tok.h === 0 || tok.lead) {
        return { fixed: tok.h * 60 + tok.m };
    }
    if (tok.h === 12) {
        return { options: [720 + tok.m], night: tok.m };
    }

    return { options: [tok.h * 60 + tok.m, (tok.h + 12) * 60 + tok.m], night: tok.h * 60 + tok.m };
}

/**
 * Minutes after midnight for a token, given the last start on the same day (or null).
 * Returns { minutes, wrapped, guessed }: wrapped when it went past midnight, guessed when a
 * first time of the day was taken as afternoon.
 */
function resolveStart(tok, last, clock24) {
    const r = readings(tok);
    if (r.fixed !== undefined) {
        return { minutes: r.fixed, wrapped: false, guessed: false };
    }
    if (last === null) {
        if (clock24 || r.options.length === 1 || tok.h >= 7) {
            return { minutes: r.options[0], wrapped: false, guessed: false };
        }

        return { minutes: r.options[1], wrapped: false, guessed: true };
    }
    const later = r.options.find((v) => v >= last);
    if (later !== undefined) {
        return { minutes: later, wrapped: false, guessed: false };
    }

    return { minutes: r.night, wrapped: true, guessed: false };
}

/** A range's start and length; the end decides an unmarked start ("11-1pm" is 11 am). */
function resolveRange(startTok, endTok, last, clock24) {
    const er = readings(endTok);
    const sr = readings(startTok);
    let start;
    let wrapped = false;
    let guessed = false;
    if (sr.fixed === undefined && er.fixed !== undefined && (endTok.mer || !clock24)) {
        const options = sr.options.filter((v) => v <= er.fixed);
        if (options.length) {
            start = Math.max(...options);
        }
    }
    if (start === undefined) {
        ({ minutes: start, wrapped, guessed } = resolveStart(startTok, last, clock24));
    }
    let end;
    if (er.fixed !== undefined) {
        end = er.fixed;
    } else {
        end = er.options.find((v) => v > start);
        if (end === undefined) {
            end = er.night + 1440;
        }
    }
    if (end <= start) {
        end += 1440;
    }
    const length = end - start;

    return { minutes: start, length: length > 0 && length <= 1440 ? length : 0, wrapped, guessed };
}

/* ---------- lengths, names, places ---------- */

const DURATION_RE = /(\d+(?:[.,]\d+)?)\s*(hours?|hrs?|h|minutes?|mins?|min\.?|m|'|׳|דקות|דק'|דק׳|דקה|שעות|שעה|دقيقة|دقائق|ساعة|ساعات)(?:\s*(\d{1,2})\s*(?:minutes?|mins?|min\.?|m|דקות|دقيقة|دقائق)?)?(?![\p{L}])/iu;

/** Minutes in a length such as "30 min", "1h30", "1.5 hours", "45'", "90 דקות", or 0. */
export function parseDuration(text) {
    const s = String(text || '').trim();
    if (/^(שעה|ساعة)$/u.test(s)) {
        return 60;
    }
    if (/^(שעתיים|ساعتين|ساعتان)$/u.test(s)) {
        return 120;
    }
    const m = DURATION_RE.exec(s);
    if (!m) {
        return 0;
    }
    const value = Number(m[1].replace(',', '.'));
    const hours = /^(h|hr|hrs|hour|hours|שעה|שעות|ساعة|ساعات)$/iu.test(m[2]);
    const total = Math.round(hours ? value * 60 + (m[3] ? Number(m[3]) : 0) : value);

    return total > 0 && total <= 1440 ? total : 0;
}

function takeDuration(text) {
    let duration = 0;
    let rest = text.replace(/[(\[]\s*([^()[\]]{1,24}?)\s*[)\]]/gu, (whole, inner) => {
        const d = !duration && /^\d/.test(inner) && parseDuration(inner) && DURATION_RE.exec(inner)?.[0].length >= inner.replace(/\s+$/, '').length - 1
            ? parseDuration(inner) : 0;
        if (d) {
            duration = d;

            return ' ';
        }

        return whole;
    });
    if (!duration) {
        const tail = /(?:^|[\s,\-–—|])(\d+(?:[.,]\d+)?\s*(?:hours?|hrs?|h|minutes?|mins?|min\.?|'|דקות|דק'|שעות|دقيقة|دقائق|ساعة)(?:\s*\d{1,2}\s*(?:minutes?|mins?|min\.?|m)?)?)\s*$/iu.exec(rest);
        if (tail && rest.slice(0, tail.index).trim()) {
            duration = parseDuration(tail[1]);
            if (duration) {
                rest = rest.slice(0, tail.index);
            }
        }
    }

    return { duration, rest: rest.replace(/\s+/g, ' ').trim() };
}

export function looksLikeLocation(text) {
    const s = String(text || '').trim();

    return s.length > 0 && s.length <= 60 && LOCATION_RE.test(s);
}

/**
 * True when the text is plainly one or more people's names: "Dana Lee", "Dr. Ana Ruiz",
 * "Sam Rivera and Priya Shah", "Ludwig van Beethoven". A single word counts only after
 * "with" or "by" (`single`), or with a title such as Dr.
 */
export function looksLikeName(text, single = false) {
    const s = String(text || '').trim();
    if (!s || s.length > 80 || /\d/.test(s) || LOCATION_RE.test(s)) {
        return false;
    }
    if (!hasLatinLetters(s)) {
        const words = s.split(/\s+/);
        // Scripts without capitals: only with a title (ד"ר, הרב) or a marker such as "with".
        return words.length >= 1 && words.length <= 4 && !/[?!:]/.test(s)
            && (HEBREW_HONORIFIC_RE.test(words[0]) || (single && words.length <= 3));
    }
    const people = s.split(/\s*(?:,|&|\+|\band\b|\bund\b|\bet\b|\by\b)\s*/u).filter(Boolean);

    return people.length > 0 && people.every((person) => {
        const words = person.split(/\s+/).filter(Boolean);
        let titled = false;
        while (words.length && HONORIFIC_RE.test(words[0])) {
            words.shift();
            titled = true;
        }
        if (!words.length || words.length > 4) {
            return false;
        }
        if (words.length === 1 && !titled && !single && people.length === 1) {
            return false;
        }
        let capitals = 0;
        const ok = words.every((w) => {
            if (NOT_NAME.has(w.toLowerCase().replace(/[.,]$/, ''))) {
                return false;
            }
            if (PARTICLES.has(w)) {
                return true;
            }
            if (/^\p{Lu}[\p{L}'’.-]*$/u.test(w) && !/^\p{Lu}{4,}$/u.test(w)) {
                capitals += 1;

                return true;
            }

            return false;
        });

        return ok && capitals > 0;
    });
}

/**
 * A line's text after its time, split into title, who, where, a length and a note.
 * @returns {{ title: string, who: string, where: string, duration: number, note: string }}
 */
export function splitDetails(text) {
    const out = { title: '', who: '', where: '', duration: 0, note: '' };
    let { duration, rest } = takeDuration(trimSeparators(text));
    out.duration = duration;
    rest = trimSeparators(rest);

    // Columns separated by " | " or " / " groups: the first is the title, the rest are placed by what they look like.
    let parts = rest.split(/\s+\|\s+|\s*\|\s*(?=\S)/u).map((p) => trimSeparators(p)).filter(Boolean);
    const piped = parts.length > 1;
    if (!piped) {
        parts = rest.split(/\s+[-–—]\s+/u).map((p) => p.trim()).filter(Boolean);
    }
    let title = parts.shift() || '';
    const extras = [];
    parts.forEach((part) => {
        if (!out.where && looksLikeLocation(part)) {
            out.where = part;
        } else if (!out.who && (looksLikeName(part) || (piped && !looksLikeLocation(part)))) {
            out.who = part;
        } else if (piped && !out.where) {
            out.where = part;
        } else if (piped) {
            out.note = out.note ? `${out.note}\n${part}` : part;
        } else {
            extras.push(part);
        }
    });
    if (extras.length) {
        title = [title, ...extras].join(' - ');
    }

    // A trailing "(...)": a place, a person, or part of the title.
    const paren = /\s*[(\[]([^()[\]]{1,80})[)\]]\s*$/u.exec(title);
    if (paren && title.slice(0, paren.index).trim()) {
        const inner = paren[1].trim();
        if (!out.where && looksLikeLocation(inner)) {
            out.where = inner;
            title = title.slice(0, paren.index);
        } else if (!out.who && looksLikeName(inner)) {
            out.who = inner;
            title = title.slice(0, paren.index);
        }
    }

    // "@ Terrace", "at the Main hall", "in Room 2".
    const place = /\s+(?:@\s*|at\s+|in\s+|ב-?|في\s+)(.+)$/iu.exec(title);
    if (place && !out.where && title.slice(0, place.index).trim()) {
        const candidate = trimSeparators(place[1]);
        if (/^\s+@/.test(place[0]) || looksLikeLocation(candidate)) {
            out.where = candidate;
            title = title.slice(0, place.index);
        }
    }

    // "Yoga with Dana Lee", "Talk by Dr. Ruiz", "פתיחה עם דנה כהן".
    const person = /\s+(?:with|w\/|featuring|feat\.|ft\.|led by|hosted by|presented by|by|עם|مع)\s+(.+)$/iu.exec(title);
    if (person && !out.who && title.slice(0, person.index).trim()) {
        const candidate = trimSeparators(person[1]);
        if (looksLikeName(candidate, true)) {
            out.who = candidate;
            title = title.slice(0, person.index);
        }
    }

    out.title = trimSeparators(title.replace(/\*\*|__/g, ''));

    return out;
}

/* ---------- headings ---------- */

function dateFrom(text) {
    const s = text.toLowerCase();
    let m = /(\d{4})-(\d{1,2})-(\d{1,2})/.exec(s);
    if (m) {
        return iso(Number(m[1]), Number(m[2]), Number(m[3]));
    }
    const monthNames = Object.keys(MONTHS).sort((a, b) => b.length - a.length).join('|');
    m = new RegExp(`(\\d{1,2})(?:st|nd|rd|th)?(?:\\s+of)?\\s+(${monthNames})\\.?,?\\s+(\\d{4})`, 'iu').exec(s);
    if (m) {
        return iso(Number(m[3]), MONTHS[m[2]], Number(m[1]));
    }
    m = new RegExp(`(${monthNames})\\.?\\s+(\\d{1,2})(?:st|nd|rd|th)?,?\\s+(\\d{4})`, 'iu').exec(s);
    if (m) {
        return iso(Number(m[3]), MONTHS[m[1]], Number(m[2]));
    }
    m = /(\d{1,2})[./](\d{1,2})[./](\d{4})/.exec(s);
    if (m) {
        const a = Number(m[1]);
        const b = Number(m[2]);
        if (a > 12 && b <= 12) {
            return iso(Number(m[3]), b, a);
        }
        if (b > 12 && a <= 12) {
            return iso(Number(m[3]), a, b);
        }
    }

    return '';
}

function iso(y, mo, d) {
    if (!y || !mo || !d || mo > 12 || d > 31) {
        return '';
    }
    const t = new Date(Date.UTC(y, mo - 1, d));
    if (t.getUTCMonth() !== mo - 1) {
        return '';
    }

    return `${y}-${String(mo).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
}

/** True when the text is nothing but a date: "14 June", "June 14th, 2026", "14/06", "14.06.2026". */
function isDateOnly(text, needMonthOrSlash = true) {
    const s = text.trim().toLowerCase().replace(/[,.]+$/, '');
    if (!s) {
        return !needMonthOrSlash;
    }
    const monthNames = Object.keys(MONTHS).join('|');
    // Tokens with a separator between each, so nothing can be split two ways (no backtracking blow-up).
    const token = `(?:\\d{1,2}(?:st|nd|rd|th)?|${monthNames}|of|\\d{4})`;
    const words = new RegExp(`^${token}(?:[\\s,.]+${token})*$`, 'iu');
    if (words.test(s) && new RegExp(`\\b(${monthNames})\\b`, 'iu').test(s) && /\d/.test(s)) {
        return true;
    }
    if (/^\d{4}-\d{1,2}-\d{1,2}$/.test(s) || /^\d{1,2}\/\d{1,2}(?:\/\d{2,4})?$/.test(s)) {
        return true;
    }
    if (/^\d{1,2}[.-]\d{1,2}[.-]\d{2,4}$/.test(s)) {
        return true;
    }

    return !needMonthOrSlash && /^\d{1,2}[./-]\d{1,2}$/.test(s);
}

/**
 * A day heading, or null: { label, date }. `rest` of a "Day 1 ..." heading may be any words
 * without a time; a weekday may be followed by a date or by a separator and words.
 */
export function readHeading(line) {
    const s = line.replace(/^#+\s*/, '').replace(/\*\*|__/g, '').replace(/^[=\-*_\s]+|[=\-*_\s:]+$/g, '').trim();
    if (!s || s.length > 70) {
        return null;
    }
    const label = s.replace(/[:\s]+$/, '');
    const noTime = (rest) => !timeCandidates(rest).length;

    let m = DAY_WORD_RE.exec(s) || DAY_ORDINAL_RE.exec(s);
    if (m && noTime(m[2] || '') && (!m[2] || /^[\s:\-–—,.(]/u.test(m[2]) || isDateOnly(m[2], false))) {
        return { label, date: dateFrom(s) };
    }
    m = HEBREW_DAY_RE.exec(s) || ARABIC_DAY_RE.exec(s);
    if (m && noTime(m[1] || '') && (!m[1] || /^[\s:\-–—,.(]/u.test(m[1]) || isDateOnly(m[1], false))) {
        return { label, date: dateFrom(s) };
    }
    m = WEEKDAY_RE.exec(s);
    if (m) {
        const rest = m[2] || '';
        if (!rest || isDateOnly(rest, false) || (/^[\-–—:|]/u.test(rest) && noTime(rest))) {
            return { label, date: dateFrom(s) };
        }

        return null;
    }
    if (isDateOnly(s)) {
        return { label, date: dateFrom(s) };
    }

    return null;
}

/* ---------- lines ---------- */

const BULLET_RE = /^(?:[-*•·▪◦‣●○■□➤►→>✓✔]+|\d{1,3}[.)](?!\d)|\(\d{1,3}\)|[a-zA-Z][.)](?=\s)|[א-ת][.)](?=\s))\s*/u;
const WHATSAPP_RE = /^\[?\d{1,4}[./-]\d{1,2}[./-]\d{2,4},?\s+\d{1,2}:\d{2}(?::\d{2})?(?:\s?[ap]\.?\s?m\.?)?\]?\s*(?:[-–]\s*)?[^:\n]{1,40}?:\s+/iu;
const FIELD_LINE_RE = /^(speakers?|presenters?|hosts?|with|by|led by|facilitators?|who|moderator|מרצה|מרצים|מנחה|מנחים|דובר|דוברת|المتحدث|room|location|venue|where|place|stage|מקום|חדר|אולם|المكان|القاعة|notes?|cue|details|description|הערה|הערות|ملاحظات|duration|length|משך|المدة)\s*[:：]\s*(.+)$/iu;

function fieldOf(label) {
    const l = label.toLowerCase();
    if (/^(room|location|venue|where|place|stage|מקום|חדר|אולם|المكان|القاعة)$/u.test(l)) {
        return 'where';
    }
    if (/^(notes?|cue|details|description|הערה|הערות|ملاحظات)$/u.test(l)) {
        return 'note';
    }
    if (/^(duration|length|משך|المدة)$/u.test(l)) {
        return 'duration';
    }

    return 'who';
}

function splitCells(line) {
    if (line.includes('\t')) {
        return line.split('\t', MAX_CELLS).map((c) => c.trim());
    }
    const t = line.trim();
    if (/^\|.*\|$/.test(t) && t.length > 2) {
        return t.slice(1, -1).split('|', MAX_CELLS).map((c) => c.trim());
    }

    return null;
}

function headerMap(cells) {
    const map = cells.map((c) => HEADER_LOOKUP.get(c.toLowerCase().replace(/[:*_]/g, '').trim()) || null);
    const known = map.filter(Boolean).length;

    return known >= 2 && known >= Math.ceil(cells.filter(Boolean).length / 2) ? map : null;
}

/* ---------- the parser ---------- */

/**
 * @param {string} input  the pasted text
 * @param {{ maxRows?: number }} [options]
 * @returns {{ name: string, items: object[], days: Array<{ day: number, label: string, date: string }>,
 *             date: string, clock: '12'|'24'|null, warnings: Array<{ code: string, line: number|null, text: string, message: string }> }}
 *   `date` is the first day's date when a heading gave one with a year; `clock` is the clock the
 *   paste was written in, when it is clear.
 */
export function parseAgenda(input, options = {}) {
    try {
        return parse(input, options);
    } catch (e) {
        return {
            name: '',
            items: [],
            days: [{ day: 1, label: '', date: '' }],
            date: '',
            clock: null,
            warnings: [{ code: 'error', line: null, text: '', message: 'The text could not be read.' }],
        };
    }
}

function parse(input, options) {
    const warnings = [];
    const warn = (code, line, text, message) => {
        if (warnings.length < 50) {
            warnings.push({ code, line, text: String(text || '').slice(0, 120), message });
        }
    };
    const maxRows = Math.min(MAX_ROWS, Number.isInteger(options.maxRows) && options.maxRows > 0 ? options.maxRows : MAX_ROWS);

    let text = typeof input === 'string' ? input : String(input ?? '');
    if (text.length > MAX_INPUT) {
        text = text.slice(0, MAX_INPUT);
        warn('truncated', null, '', `Only the first ${MAX_INPUT.toLocaleString('en')} characters were read.`);
    }
    const lines = normalize(text).split('\n').map((l) => l.slice(0, MAX_LINE));

    // How the paste writes its times, for the 24-hour reading and the clock it suggests.
    let has12 = false;
    let has24 = false;
    lines.forEach((l) => scanTimes(l.replace(WHATSAPP_RE, '')).forEach((t) => {
        if (t.mer) {
            has12 = true;
        } else if (t.hasMin && (t.h >= 13 || t.lead)) {
            has24 = true;
        }
    }));
    const clock24 = has24 && !has12;
    const anyTimes = lines.some((l) => !readHeading(l.trim()) && findTime(stripLine(l.replace(WHATSAPP_RE, '')).text));

    const days = [{ day: 1, label: '', date: '' }];
    const items = [];
    const lastStart = {};
    let day = 1;
    let name = '';
    let header = null;
    let previousDayCell = null;
    let awaitingTitle = null;
    let full = false;
    let lastIndent = 0;

    const dayHasItems = () => items.some((it) => it.day === day);
    const startDay = (label, date, lineNo, raw) => {
        if (dayHasItems()) {
            if (days.length >= MAX_DAYS) {
                if (!warnings.some((w) => w.code === 'too-many-days')) {
                    warn('too-many-days', lineNo, raw, `An agenda has at most ${MAX_DAYS} days; the rest were added to the last one.`);
                }

                return;
            }
            day += 1;
            days.push({ day, label: '', date: '' });
            awaitingTitle = null;
        }
        const current = days[day - 1];
        current.label = current.label ? `${current.label}, ${label}` : label;
        current.date = current.date || date || '';
    };
    const addItem = (fields, lineNo, raw) => {
        if (items.length >= maxRows) {
            if (!full) {
                warn('too-many-rows', lineNo, raw, `An agenda has at most ${maxRows} items; the rest were left out.`);
            }
            full = true;

            return null;
        }
        const item = {
            id: newId(),
            day,
            start: fields.start ?? '',
            duration: fields.duration ? String(fields.duration) : '',
            title: clip(fields.title, 'title'),
            who: clip(fields.who, 'who'),
            where: clip(fields.where, 'where'),
            note: clip(fields.note, 'note'),
        };
        if (fields.track) {
            item.track = clip(fields.track, 'track');
        }
        item.typed = Boolean(fields.start);
        items.push(item);

        return item;
    };
    const placeTime = (tok, endTok, lineNo, raw) => {
        const last = lastStart[day] ?? null;
        const r = endTok ? resolveRange(tok, endTok, last, clock24) : { ...resolveStart(tok, last, clock24), length: 0 };
        if (r.wrapped) {
            warn('past-midnight', lineNo, raw, 'This time is earlier than the one before it, so it was read as after midnight.');
        }
        if (r.guessed) {
            warn('assumed-pm', lineNo, raw, 'No am or pm was given, so this was read as afternoon.');
        }
        lastStart[day] = r.wrapped ? last : r.minutes;

        return r;
    };
    const lastItem = () => {
        const it = items[items.length - 1];

        return it && it.day === day ? it : null;
    };
    const appendNote = (item, note) => {
        item.note = clip(item.note ? `${item.note}\n${note}` : note, 'note');
    };

    lines.forEach((rawLine, index) => {
        const lineNo = index + 1;
        if (full) {
            return;
        }
        const withoutChat = rawLine.replace(WHATSAPP_RE, '');
        if (!withoutChat.trim()) {
            return;
        }
        const indent = /^[ \t]*/.exec(withoutChat)[0].replace(/\t/g, '    ').length;

        // Spreadsheet and Markdown table rows.
        const cells = splitCells(withoutChat.replace(/\s+$/, ''));
        if (cells && cells.filter(Boolean).length >= 2) {
            if (cells.every((c) => /^:?-{2,}:?$/.test(c) || c === '')) {
                return;
            }
            const map = headerMap(cells);
            if (map && !cells.some((c) => findTime(c))) {
                header = map;

                return;
            }
            tableRow(cells, lineNo, withoutChat);

            return;
        }

        const { text: line, bullet } = stripLine(cells ? cells.filter(Boolean).join(' ') : withoutChat);
        if (!line) {
            return;
        }
        if (GENERIC_HEADING_RE.test(line.replace(/^#+\s*/, '').replace(/\*\*/g, '').trim())) {
            return;
        }

        const heading = readHeading(line);
        if (heading) {
            startDay(heading.label, heading.date, lineNo, rawLine);
            lastIndent = indent;

            return;
        }

        const time = findTime(line);
        if (time) {
            const r = placeTime(time.start, time.end, lineNo, rawLine);
            const details = splitDetails(time.rest);
            const item = addItem({
                start: hhmm(r.minutes),
                duration: r.length || details.duration,
                title: details.title,
                who: details.who,
                where: details.where,
                note: details.note,
            }, lineNo, rawLine);
            awaitingTitle = item && !item.title && !item.who ? item : null;
            lastIndent = indent;

            return;
        }

        // A line with no time.
        const prev = lastItem();
        const field = FIELD_LINE_RE.exec(line);
        if (prev && field) {
            const which = fieldOf(field[1]);
            if (which === 'duration') {
                prev.duration = prev.duration || (parseDuration(field[2]) ? String(parseDuration(field[2])) : '');
            } else if (which === 'note') {
                appendNote(prev, field[2].trim());
            } else if (!prev[which]) {
                prev[which] = clip(field[2], which);
            } else {
                appendNote(prev, line);
            }

            return;
        }
        if (awaitingTitle) {
            const details = splitDetails(line);
            awaitingTitle.title = clip(details.title, 'title');
            awaitingTitle.who = awaitingTitle.who || clip(details.who, 'who');
            awaitingTitle.where = awaitingTitle.where || clip(details.where, 'where');
            if (details.duration && !awaitingTitle.duration) {
                awaitingTitle.duration = String(details.duration);
            }
            awaitingTitle = null;

            return;
        }
        if (anyTimes && !items.length && !name && days.length === 1 && !days[0].label && !bullet && line.length <= 120) {
            name = trimSeparators(line.replace(/^#+\s*/, '').replace(/\*\*|__/g, ''));

            return;
        }
        const looksLikeNote = prev && (
            indent > lastIndent
            || /^\p{Ll}/u.test(line)
            || line.length > 70
            || (/[.!?]$/.test(line) && line.split(/\s+/).length >= 6)
            || /^[(\[]/.test(line)
        );
        if (looksLikeNote) {
            appendNote(prev, line);

            return;
        }
        const details = splitDetails(line);
        addItem({ title: details.title, who: details.who, where: details.where, duration: details.duration, note: details.note }, lineNo, rawLine);
        lastIndent = indent;
    });

    function tableRow(cells, lineNo, raw) {
        const fields = { title: '', who: '', where: '', note: '', track: '' };
        let startTok = null;
        let endTok = null;
        let duration = 0;
        const loose = [];

        cells.forEach((cell, i) => {
            if (!cell) {
                return;
            }
            const role = header ? header[i] : null;
            if (role === 'day') {
                if (previousDayCell !== null && cell !== previousDayCell) {
                    const h = readHeading(cell);
                    startDay(h ? h.label : cell, h ? h.date : dateFrom(cell), lineNo, raw);
                } else if (previousDayCell === null) {
                    const h = readHeading(cell);
                    if (!days[0].label && !dayHasItems()) {
                        days[day - 1].label = h ? h.label : cell;
                        days[day - 1].date = h ? h.date : dateFrom(cell);
                    }
                }
                previousDayCell = cell;

                return;
            }
            const t = (role === null || role === 'start' || role === 'end') ? findTime(cell) : null;
            if (t && !t.rest && !startTok && role !== 'end') {
                startTok = t.start;
                endTok = t.end;

                return;
            }
            if (t && !t.rest && startTok && !endTok && (role === 'end' || role === null)) {
                endTok = t.start;

                return;
            }
            if (role === 'duration' || (!role && /^\d/.test(cell) && parseDuration(cell) && DURATION_RE.exec(cell)[0].length >= cell.length - 1)) {
                duration = parseDuration(/^\d+$/.test(cell) ? `${cell} min` : cell) || duration;

                return;
            }
            if (role && role !== 'start' && role !== 'end') {
                fields[role] = fields[role] ? `${fields[role]} ${cell}` : cell;

                return;
            }
            loose.push(cell);
        });

        // Columns without a header: title, then who, then where, then notes, a place going to where.
        loose.forEach((cell) => {
            if (!fields.title) {
                fields.title = cell;
            } else if (!fields.where && looksLikeLocation(cell)) {
                fields.where = cell;
            } else if (!fields.who) {
                fields.who = cell;
            } else if (!fields.where) {
                fields.where = cell;
            } else {
                fields.note = fields.note ? `${fields.note}\n${cell}` : cell;
            }
        });

        let start = '';
        if (startTok) {
            const r = placeTime(startTok, endTok, lineNo, raw);
            start = hhmm(r.minutes);
            duration = r.length || duration;
        }
        if (!start && !fields.title && !fields.who) {
            return;
        }
        addItem({ ...fields, start, duration }, lineNo, raw);
        awaitingTitle = null;
    }

    // An item with a typed start and no length lasts until the next item of its day starts,
    // when that is close enough to be what was meant.
    items.forEach((item, i) => {
        const next = items[i + 1];
        if (item.typed && !item.duration && next && next.day === item.day && next.typed) {
            const gap = toMin(next.start) - toMin(item.start);
            if (gap > 0 && gap <= MAX_GAP_FILL) {
                item.duration = String(gap);
            }
        }
    });
    items.forEach((item) => {
        delete item.typed;
    });

    if (!items.length) {
        warn('nothing-found', null, '', 'No agenda items were found in the text.');
    }

    return {
        name: clip(name, 'title'),
        items,
        days,
        date: days[0].date || '',
        clock: has12 && !has24 ? '12' : (has24 && !has12 ? '24' : null),
        warnings,
    };
}

function toMin(hhmmText) {
    const [h, m] = hhmmText.split(':').map(Number);

    return h * 60 + m;
}

/** A line without its bullet, number or Markdown decoration; `bullet` says one was there. */
function stripLine(line) {
    let text = line.trim();
    let bullet = false;
    const md = text.replace(/^#{1,6}\s+/, '');
    if (md !== text) {
        text = md;
    }
    for (let i = 0; i < 2; i += 1) {
        const m = BULLET_RE.exec(text);
        // "10.30 Coffee" is a time, not item 10; a bullet needs a space or a symbol after it.
        if (m && m[0] && !/^\d{1,2}[.:]\d{2}/.test(text)) {
            text = text.slice(m[0].length);
            bullet = true;
        }
    }
    text = text.replace(/^\*\*(.+?)\*\*/, '$1').replace(/^__(.+?)__/, '$1').trim();

    return { text, bullet };
}
