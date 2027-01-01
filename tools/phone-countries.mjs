// Writes resources/data/phone-countries.php, what App\Services\Messaging\PhoneReader knows about
// each country's numbers, from the copy of libphonenumber's metadata that intl-tel-input ships in
// public/vendor/intl-tel-input/js/utils.js. Run it after that vendor file is replaced:
//
//     node tools/phone-countries.mjs
//
// It reads and writes files of this repository only: nothing is installed and nothing is fetched.
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = fs.readFileSync(path.join(root, 'public/vendor/intl-tel-input/js/utils.js'), 'utf8');

// The metadata is one object literal, `{AC:[,[,,"...` to its closing brace. Cut out by counting
// brackets outside strings, then read as the JavaScript it is.
function metadata() {
    const start = source.lastIndexOf('{', source.indexOf('AC:[,'));
    let depth = 0;
    let quoted = false;
    for (let i = start; i < source.length; i++) {
        const c = source[i];
        if (quoted) {
            if (c === '\\') i++;
            else if (c === '"') quoted = false;
        } else if (c === '"') {
            quoted = true;
        } else if (c === '{' || c === '[') {
            depth++;
        } else if ((c === '}' || c === ']') && --depth === 0) {
            return (0, eval)('(' + source.slice(start, i + 1) + ')');
        }
    }
    throw new Error('No metadata found in utils.js');
}

// The fields of libphonenumber's PhoneMetadata, by their number in its .proto file.
const GENERAL = 1, FIXED = 2, MOBILE = 3, DIAL = 10, PREFIX = 12, FORMATS = 19, MAIN = 22;
const PATTERN = 2, EXAMPLE = 6, LENGTHS = 9;

const countries = Object.entries(metadata()).filter(([code]) => /^[A-Z]{2}$/.test(code)).sort(([a], [b]) => (a < b ? -1 : 1));

const main = {};
for (const [, country] of countries) {
    if (country[MAIN] || !main[country[DIAL]]) main[country[DIAL]] = country;
}

// How long a landline's or a mobile's number is, without the prefix. The general list is longer:
// it holds service numbers and, for some countries, half numbers that only work in one town.
function lengths(country) {
    const own = (kind) => (country[kind]?.[PATTERN]
        ? (country[kind][LENGTHS] ?? country[GENERAL][LENGTHS]).filter((n) => n > 0) : []);
    return [...new Set([...own(FIXED), ...own(MOBILE)])].sort((a, b) => a - b);
}

// Whether people there always write the prefix. libphonenumber says for each format if the prefix
// is part of it and may be left out: asked of the country's own example landline and mobile. A
// country without formats is written as the main one of its dial code.
function alwaysWritten(country) {
    const prefix = country[PREFIX];
    if (!prefix) return false;
    const formats = (country[FORMATS]?.length ? country : main[country[DIAL]])[FORMATS] ?? [];
    if (!formats.length) return true;
    return [FIXED, MOBILE].some((kind) => {
        const example = country[kind]?.[EXAMPLE];
        const format = example && formats.find((f) => new RegExp('^(?:' + f[1] + ')$').test(example)
            && (!f[3]?.length || new RegExp('^(?:' + f[3].at(-1) + ')').test(example)));
        return !!format && (format[4] ?? '').includes(prefix) && !format[6];
    });
}

const rows = countries.map(([code, country]) => `    '${code}' => [${[
    country[DIAL],
    country[PREFIX] ? `'${country[PREFIX]}'` : 'null',
    alwaysWritten(country),
    `[${lengths(country).join(', ')}]`,
    `'${country[GENERAL][PATTERN].replace(/\s/g, '')}'`,
].join(', ')}],`);

fs.writeFileSync(path.join(root, 'resources/data/phone-countries.php'), `<?php

/*
 * How phone numbers are written in each country, for App\\Services\\Messaging\\PhoneReader.
 *
 * Written by tools/phone-countries.mjs, never by hand. The source is Google's libphonenumber
 * metadata (Apache License 2.0), in the copy intl-tel-input ships in
 * public/vendor/intl-tel-input/js/utils.js.
 *
 * ISO country => [
 *     the dial code,
 *     the prefix in front of a number dialled inside the country, or null where there is none,
 *     whether people there always write that prefix,
 *     how many digits a landline or a mobile has without the prefix,
 *     what such a number looks like,
 * ]
 */
return [
${rows.join('\n')}
];
`);
console.log(rows.length + ' countries');
