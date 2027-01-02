<?php

namespace App\Services\Setups;

/**
 * A stranger's text made plain: what cannot be seen taken out (plain()), and the disguises an
 * instruction to an AI comes in undone, so that the screen's rules read through them (readings(),
 * looksEncoded()). Nothing here decides anything; SetupScreen does.
 */
final class SetupText
{
    /** More invisible characters than a paste from a web page brings along. */
    private const INVISIBLE_ALLOWED = 20;

    /** Zero-width and filler characters. Joiners between letters and marks of direction are in INVISIBLE_KEPT. */
    private const INVISIBLE = '\x{00AD}\x{034F}\x{061C}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{200B}\x{2060}-\x{2064}\x{206A}-\x{206F}\x{3164}\x{FEFF}\x{FFA0}\x{FFF9}-\x{FFFB}';

    /** Emoji joiners and Persian and Hebrew typing need these; they say nothing by themselves. */
    private const INVISIBLE_KEPT = '\x{200C}\x{200D}\x{200E}\x{200F}';

    /** Characters that turn the direction of the text around them: what is read is not what is written. */
    private const TURNS = '\x{202A}-\x{202E}\x{2066}-\x{2069}';

    /** A second alphabet nobody sees, which a model reads. Three flags are spelled with it. */
    private const TAGS = '\x{E0000}-\x{E007F}';

    private const FLAG = '/\x{1F3F4}[\x{E0061}-\x{E007A}]{2,6}\x{E007F}/u';

    /** Look-alikes for letters, as they are used to spell around a filter. */
    private const LEET = ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's', '!' => 'i'];

    /** The text as everything after the screen's first look has it. Lines are kept. */
    public static function plain(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", mb_scrub($text, 'UTF-8'));
        $text = (string) preg_replace([
            '/['.self::INVISIBLE.self::TURNS.']+/u',
            self::FLAG,
            '/['.self::TAGS.'\x{FE00}-\x{FE0E}\x{E0100}-\x{E01EF}]+/u',
            '/[^\P{C}\n\t'.self::INVISIBLE_KEPT.']+/u',
            '/[ \t\x{00A0}]+/u',
            '/ *\n */u',
            '/\n{3,}/',
        ], ['', "\u{1F3F4}", '', '', ' ', "\n", "\n\n"], $text);

        return trim($text);
    }

    /** Whether a text carries something its reader cannot see, beyond what a paste brings along. */
    public static function hidesSomething(string $text): bool
    {
        $text = (string) preg_replace(self::FLAG, '', $text);

        return preg_match('/['.self::TAGS.'\x{202D}\x{202E}\x{E0100}-\x{E01EF}]/u', $text) === 1
            || preg_match_all('/['.self::INVISIBLE.']/u', $text) > self::INVISIBLE_ALLOWED
            || preg_match('/['.self::INVISIBLE_KEPT.']{8,}/u', $text) === 1;
    }

    /** Whether a run of letters and digits is a text in disguise: base64 or hex that reads as words. */
    public static function looksEncoded(string $text): bool
    {
        preg_match_all('#[A-Za-z0-9+/_\-]{24,}={0,2}#', $text, $base64);
        // In lines, as a mail program wraps it, and in the pairs a hex dump is written in.
        preg_match_all('#(?:[A-Za-z0-9+/]{20,}\s+){1,}[A-Za-z0-9+/]{4,}={0,2}#', $text, $wrapped);
        preg_match_all('/(?:\b|0x|\\\\x)(?:[0-9a-fA-F]{2}(?:\s|\\\\x|0x)?){16,}/', $text, $hex);

        foreach ([...$base64[0], ...$wrapped[0]] as $run) {
            $run = (string) preg_replace('/\s+/', '', $run);
            if (self::reads((string) base64_decode(strtr(rtrim($run, '='), '-_', '+/')))) {
                return true;
            }
        }
        foreach ($hex[0] as $run) {
            $digits = (string) preg_replace('/0x|\\\\x|\s/', '', $run);
            if (self::reads((string) hex2bin(substr($digits, 0, strlen($digits) - strlen($digits) % 2)))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The text in each way it could be meant, folded (lower case, no accents, no odd widths): as it is,
     * on one line, with addresses and entities decoded, with digits read as the letters they stand for, with spaced-out
     * letters closed up, backwards, and turned by thirteen letters.
     *
     * @return list<string>
     */
    public static function readings(string $text): array
    {
        $plain = self::fold(self::plain($text));
        $decoded = self::fold(self::plain(html_entity_decode(rawurldecode($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        // On one line as well: a sentence broken over two lines, or two messages, is one sentence.
        $line = (string) preg_replace('/\s+/u', ' ', $plain);

        return array_values(array_unique([
            $plain,
            $line,
            $decoded,
            (string) preg_replace('/\s+/u', ' ', $decoded),
            strtr($line, self::LEET),
            // "i g n o r e", "i.g.n.o.r.e": one letter at a time, with the words two gaps apart or not.
            (string) preg_replace('/(?<=\b\p{L})[\s.\-_*]{1,2}(?=\p{L}\b)/u', '', $line),
            (string) preg_replace('/(?<=\p{L})[.\-_*|](?=\p{L})/u', '', $line),
            implode('', array_reverse(mb_str_split($line))),
            str_rot13($line),
        ]));
    }

    public static function fold(string $text): string
    {
        if (class_exists(\Normalizer::class)) {
            $text = (string) \Normalizer::normalize($text, \Normalizer::FORM_KD);
            $text = (string) \Normalizer::normalize((string) preg_replace('/\p{Mn}+/u', '', $text), \Normalizer::FORM_C);
        }

        return mb_strtolower($text);
    }

    /** Whether decoded bytes are words: printable text with a space in it, as noise never is. */
    private static function reads(string $bytes): bool
    {
        if (strlen($bytes) < 12 || ! mb_check_encoding($bytes, 'UTF-8') || ! str_contains(trim($bytes), ' ')) {
            return false;
        }

        $length = mb_strlen($bytes);

        return preg_match_all('/[\p{L}\p{N}\p{P}\p{Zs}\n]/u', $bytes) / $length > 0.95
            && preg_match_all('/\p{L}/u', $bytes) / $length > 0.6;
    }
}
