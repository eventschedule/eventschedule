<?php

namespace App\Services\Messaging;

/**
 * A phone number as somebody typed it, read with the country they typed it in.
 *
 * read() answers with the international form (+972541234567) where there is only one way to read
 * the number, and otherwise with what was typed: never nothing, and never a "+" nobody wrote. Until
 * 2027-01 a sale's number went through PhoneUtils::normalize(), which puts a "+" in front of any
 * digits: "054-123-4567" was thrown away, the 0 being no dial code, and "207 555 0199" was stored as
 * a number in Egypt.
 *
 * PhoneUtils::normalize() is still what an account, a schedule and a claim are matched on, and
 * stays as strict as it is: a verified phone hands over schedules, so nothing here may be used to
 * decide whose a number is.
 */
final class PhoneReader
{
    /** sales.phone is a varchar(255), and a form that does not ask for a phone does not check one. */
    private const MAX_LENGTH = 255;

    /** Digits people type from another keyboard, as the ones the patterns know. */
    private const OTHER_DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '０' => '0', '１' => '1', '２' => '2', '３' => '3', '４' => '4', '５' => '5', '６' => '6', '７' => '7', '８' => '8', '９' => '9',
        '＋' => '+',
    ];

    /** @var array<string, array{int, ?string, bool, list<int>, string}>|null */
    private static ?array $countries = null;

    /**
     * @param  mixed  $typed  what a form, a file or the API sent
     * @param  ?string  $country  the two-letter code of the country the number was typed in
     */
    public static function read(mixed $typed, ?string $country): ?string
    {
        $kept = self::tidy($typed);
        $number = self::bare($kept);
        if ($number === null) {
            return $kept;
        }

        return match (true) {
            str_starts_with($number, '+') => self::international(substr($number, 1)),
            str_starts_with($number, '00') => self::international(substr($number, 2)),
            default => self::national($number, $country),
        } ?? $kept;
    }

    /**
     * What was typed, without what nobody typed on purpose: markup, line breaks, and the invisible
     * direction marks a number copied out of a chat brings along.
     */
    public static function tidy(mixed $typed): ?string
    {
        if (! is_scalar($typed)) {
            return null;
        }

        // Not strip_tags(): it reads "<054-1234567>" as a tag and leaves nothing of it.
        $text = preg_replace('~</?[a-z!][^>]*>~i', '', mb_scrub((string) $typed, 'UTF-8'));
        $text = preg_replace(['/[<>\p{Cf}]/u', '/[\s\p{Zs}\p{Cc}]+/u'], ['', ' '], $text);
        $text = trim(mb_substr(trim($text), 0, self::MAX_LENGTH));

        return $text === '' ? null : $text;
    }

    /** Whether there is anything in it that could be a number. */
    public static function hasDigits(mixed $typed): bool
    {
        return preg_match('/\d/', strtr((string) self::tidy($typed), self::OTHER_DIGITS)) === 1;
    }

    /**
     * The digits for a link that dials, or null for a number kept as typed that is more than one
     * number (two of them, an extension, a word).
     */
    public static function dialable(mixed $phone): ?string
    {
        $number = self::bare(self::tidy($phone));
        $length = strlen(ltrim((string) $number, '+'));

        return $length >= 3 && $length <= 15 ? $number : null;
    }

    /** The digits, with a leading "+" where one was typed, or null where this is not one plain number. */
    private static function bare(?string $text): ?string
    {
        $text = strtr((string) $text, self::OTHER_DIGITS);
        if (! preg_match('~^[\s(\[]*\+?[\d\s().\[\]/\p{Pd}\x{2212}]+$~u', $text)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $text);
        if ($digits === '') {
            return null;
        }

        return (str_contains($text, '+') ? '+' : '').$digits;
    }

    /** A number that starts with a dial code, the prefix it should not carry dropped: +44 (0)7700. */
    private static function international(string $digits): ?string
    {
        // No dial code starts with a 0, and as a number "07" would be Russia's 7.
        if (str_starts_with($digits, '0')) {
            return null;
        }

        foreach ([1, 2, 3] as $length) {
            $dial = substr($digits, 0, $length);
            foreach (self::sharing((int) $dial) as $row) {
                if ($number = self::afterDialCode(substr($digits, $length), $row)) {
                    return '+'.$dial.$number;
                }
            }
        }

        return null;
    }

    /**
     * A number as it is dialled inside the country, or null where it can be read in two ways or in
     * none. One written without the prefix where that is always written is somebody else's: on a
     * British schedule "207 555 0199" has the shape of a London number, and is an American's.
     */
    private static function national(string $digits, ?string $country): ?string
    {
        $own = self::countries()[strtoupper((string) $country)] ?? null;
        if ($own === null) {
            return null;
        }

        [$dial, $prefix, $alwaysWritten] = $own;
        $readings = [];
        // Everybody who shares a dial code dials each other the same way: a Jersey schedule's
        // buyer with a London number, a Cayman one's with a number from Florida.
        foreach (self::sharing($dial) as $row) {
            if (self::fits($digits, $row)) {
                $readings[] = $alwaysWritten ? '' : $digits;
            }
            if ($prefix !== null && str_starts_with($digits, $prefix) && self::fits($rest = substr($digits, strlen($prefix)), $row)) {
                $readings[] = $rest;
            }
            // The dial code without its "+": 972 54 123 4567.
            if (str_starts_with($digits, (string) $dial) && $rest = self::afterDialCode(substr($digits, strlen((string) $dial)), $row)) {
                $readings[] = $rest;
            }
        }

        $readings = array_values(array_unique($readings));

        return count($readings) === 1 && $readings[0] !== '' ? '+'.$dial.$readings[0] : null;
    }

    /** @param  array{int, ?string, bool, list<int>, string}  $row */
    private static function afterDialCode(string $digits, array $row): ?string
    {
        if (self::fits($digits, $row)) {
            return $digits;
        }

        $prefix = $row[1];
        if ($prefix !== null && str_starts_with($digits, $prefix) && self::fits($rest = substr($digits, strlen($prefix)), $row)) {
            return $rest;
        }

        return null;
    }

    /** @param  array{int, ?string, bool, list<int>, string}  $row */
    private static function fits(string $number, array $row): bool
    {
        return in_array(strlen($number), $row[3], true) && preg_match('/^(?:'.$row[4].')$/D', $number) === 1;
    }

    /** @return array<string, array{int, ?string, bool, list<int>, string}> */
    private static function sharing(int $dial): array
    {
        return array_filter(self::countries(), fn (array $row) => $row[0] === $dial);
    }

    /** @return array<string, array{int, ?string, bool, list<int>, string}> */
    private static function countries(): array
    {
        return self::$countries ??= require resource_path('data/phone-countries.php');
    }
}
