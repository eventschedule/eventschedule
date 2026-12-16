<?php

namespace App\Services\Venues;

use App\Utils\CountryUtils;

/**
 * A venue's street line without the parts of the address that have fields of their own.
 *
 * An import hands over an address in pieces (street, city, state, postal code, country), and
 * the street piece often holds the whole address anyway: the model wrote "12 High Street,
 * Manchester M1 1AA, United Kingdom" where it was asked for the street, and ticket sites put the
 * same in schema.org's streetAddress. Kept as it came, it became the venue's address1, the venue
 * page printed its city and postcode twice, and the venue was not matched by its street.
 *
 * Only what repeats a FILLED field goes, and only from the end: a part is dropped when it is,
 * ignoring case and accents, the city, the state, the postal code, two of those written together
 * or the country (by name in English or a supported language, by code, or by a usual alias).
 * A street that contains the city's name ("Manchester Road" in Bolton) is a part that is more
 * than the city, so it stays. The first part is never dropped, and nothing is guessed: with no
 * city field, a city in the street line stays where it is.
 */
class StreetLine
{
    /** The separators an address is written with: the comma, and the Arabic, full-width and ideographic ones. */
    private const SEPARATORS = '/\s*[,\x{060C}\x{FF0C}\x{3001}]\s*/u';

    /** Names a country goes by that are not its own name or code. */
    private const ALIASES = [
        'gb' => ['UK', 'U.K.', 'Great Britain', 'Britain', 'England', 'Scotland', 'Wales', 'Northern Ireland', 'United Kingdom'],
        'us' => ['USA', 'U.S.A.', 'U.S.', 'US', 'United States', 'United States of America', 'America'],
        'ae' => ['UAE', 'U.A.E.'],
        'nl' => ['Holland', 'The Netherlands'],
        'cz' => ['Czech Republic', 'Czechia'],
        'kr' => ['Korea', 'South Korea'],
    ];

    /**
     * The shape of a postal code where it is distinctive enough to be told from a house number:
     * letters and digits in a set order, or a fixed run of digits a street line rarely ends with.
     */
    private const POSTAL_SHAPES = [
        'gb' => '[A-Z]{1,2}[0-9][A-Z0-9]?\s*[0-9][A-Z]{2}',
        'ie' => '[AC-FHKNPRTV-Y][0-9]{2}\s*[0-9AC-FHKNPRTV-Y]{4}',
        'ca' => '[A-Z][0-9][A-Z]\s*[0-9][A-Z][0-9]',
        'nl' => '[1-9][0-9]{3}\s*[A-Z]{2}',
        'us' => '[0-9]{5}(?:-[0-9]{4})?',
        'de' => '[0-9]{5}',
        'fr' => '[0-9]{5}',
        'es' => '[0-9]{5}',
        'it' => '[0-9]{5}',
        'tr' => '[0-9]{5}',
        'pt' => '[0-9]{4}-[0-9]{3}',
        'pl' => '[0-9]{2}-[0-9]{3}',
        'se' => '[0-9]{3}\s[0-9]{2}',
    ];

    /** @var array<string, list<string>> each country's names, normalised, by alpha-2 code */
    private static array $countryNames = [];

    public static function strip(string $address, ?string $city, ?string $state, ?string $postal, ?string $countryCode): string
    {
        if (trim($address) === '') {
            return $address;
        }

        $repeats = self::repeats($city, $state, $postal, $countryCode);
        if ($repeats === []) {
            return $address;
        }

        $line = self::dropTrailingParts($address, $repeats);
        $line = self::dropTrailingPostal($line, $postal);
        $line = self::dropTrailingParts($line, $repeats);

        // Never an empty street line: if everything repeated a field, keep what was given.
        return trim($line) === '' ? $address : $line;
    }

    /**
     * A postal code written in the street line when the postal code field is empty: ticket sites
     * put "18 Saint Georges Street, Norwich, NR3 1BA, United Kingdom" in streetAddress with a city
     * and no postalCode (DICE, 2026-12-16), and with nothing to repeat strip() left the postcode
     * and the city in the street. Only a trailing part is read (past the country and the city),
     * alone or written with the city ("Manchester M1 1AA"), and only in its country's own shape
     * (POSTAL_SHAPES), so a house number or a flat never reads as one. Null when there is none.
     */
    public static function postalIn(string $address, ?string $city, ?string $countryCode): ?string
    {
        $code = CountryUtils::normalizeCountryCode($countryCode);
        $shape = $code !== null ? (self::POSTAL_SHAPES[strtolower($code)] ?? null) : null;
        if ($shape === null) {
            return null;
        }

        $parts = preg_split(self::SEPARATORS, trim($address)) ?: [];
        $skip = array_flip(self::countryNames($code));
        $cityKey = self::normalise((string) $city);

        // The first part is the street, and is never read as a postal code.
        for ($i = count($parts) - 1; $i >= 1; $i--) {
            $part = trim($parts[$i]);
            $key = self::normalise($part);

            if ($key === '' || isset($skip[$key]) || ($cityKey !== '' && $key === $cityKey)) {
                continue;
            }

            if (preg_match('/^(?:'.$shape.')$/iu', $part)) {
                return strtoupper($part);
            }

            // Written with the city, before or after it.
            if ($cityKey !== '' && preg_match('/^(.+?)\s+('.$shape.')$|^('.$shape.')\s+(.+)$/iu', $part, $m)) {
                $place = $m[1] !== '' ? $m[1] : ($m[4] ?? '');
                $postal = $m[2] !== '' ? $m[2] : ($m[3] ?? '');
                if (self::normalise($place) === $cityKey) {
                    return strtoupper($postal);
                }
            }

            return null;
        }

        return null;
    }

    /**
     * Parts are dropped from the end while each one repeats a field. The first part stays.
     *
     * @param  array<string, true>  $repeats
     */
    private static function dropTrailingParts(string $address, array $repeats): string
    {
        $parts = preg_split(self::SEPARATORS, $address, -1, PREG_SPLIT_OFFSET_CAPTURE) ?: [];

        while (count($parts) > 1) {
            [$text] = end($parts);
            $key = self::normalise($text);

            // A trailing comma leaves an empty part, which goes too.
            if ($key !== '' && ! isset($repeats[$key])) {
                break;
            }

            array_pop($parts);
        }

        $last = end($parts);

        return $last === false ? $address : rtrim(substr($address, 0, $last[1] + strlen($last[0])));
    }

    /** "Manchester M1 1AA" after the street: the postal code at the end of the last part goes. */
    private static function dropTrailingPostal(string $address, ?string $postal): string
    {
        $chars = preg_split('//u', preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $postal), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // Four characters at least, and a digit among them: a short one is a house number as often.
        if (count($chars) < 4 || ! preg_match('/\p{N}/u', implode('', $chars))) {
            return $address;
        }

        $pattern = '/\s+'.implode('[\s.-]*', array_map(fn ($char) => preg_quote($char, '/'), $chars)).'$/iu';
        $stripped = preg_replace($pattern, '', rtrim($address));

        // Something with a letter in it has to be left of the part, or it was all postal code.
        $parts = preg_split(self::SEPARATORS, (string) $stripped) ?: [];

        return is_string($stripped) && preg_match('/\p{L}/u', (string) end($parts)) ? $stripped : $address;
    }

    /** @return array<string, true> every normalised way the filled fields could be written */
    private static function repeats(?string $city, ?string $state, ?string $postal, ?string $countryCode): array
    {
        $city = trim((string) $city);
        $state = trim((string) $state);
        $postal = trim((string) $postal);

        $forms = [$city, $state, $postal];
        foreach ([[$city, $postal], [$postal, $city], [$state, $postal], [$city, $state], [$city, $state, $postal]] as $together) {
            if (! in_array('', $together, true)) {
                $forms[] = implode(' ', $together);
            }
        }

        $repeats = [];
        foreach ($forms as $form) {
            if (($key = self::normalise($form)) !== '') {
                $repeats[$key] = true;
            }
        }

        foreach (self::countryNames($countryCode) as $key) {
            $repeats[$key] = true;
        }

        return $repeats;
    }

    /** @return list<string> */
    private static function countryNames(?string $countryCode): array
    {
        $code = CountryUtils::normalizeCountryCode($countryCode);

        if ($code === null || strlen($code) !== 2) {
            return [];
        }

        if (isset(self::$countryNames[$code])) {
            return self::$countryNames[$code];
        }

        $names = [$code, CountryUtils::getName($code)];
        $names = array_merge($names, array_keys(array_filter(CountryUtils::getAlpha3Map(), fn ($alpha2) => $alpha2 === $code)));
        $names = array_merge($names, self::ALIASES[$code] ?? []);

        if (class_exists(\Locale::class)) {
            foreach (array_keys(config('app.supported_languages', [])) as $language) {
                $names[] = (string) \Locale::getDisplayRegion('-'.strtoupper($code), str_replace('-', '_', $language));
            }
        }

        return self::$countryNames[$code] = array_values(array_unique(array_filter(array_map([self::class, 'normalise'], $names))));
    }

    /** Lower case, no accents or marks, letters and digits only: "U.K." is "uk", "Zürich" is "zurich". */
    private static function normalise(string $value): string
    {
        if (class_exists(\Normalizer::class)) {
            $value = (string) \Normalizer::normalize($value, \Normalizer::FORM_D);
        }

        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(preg_replace('/\p{Mn}+/u', '', $value) ?? $value));
    }
}
