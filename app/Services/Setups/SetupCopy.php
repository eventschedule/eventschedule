<?php

namespace App\Services\Setups;

use App\Services\Accounts\SpamWatch;

/**
 * The words that will stand on a schedule made from a stranger's request: plain text, and nothing in it
 * that reaches a person or money. A sentence with a link, a mail address, a handle, a phone number or a
 * way to pay is left out whole, whoever wrote it and whatever the request said about it: the schedule's
 * owner can write their own in by hand, as on any free schedule, and until then nobody can use a text
 * we published for a scam.
 */
final class SetupCopy
{
    public const LINK = 'link';

    public const MAIL = 'mail';

    public const PHONE = 'phone';

    public const PAYMENT = 'payment';

    /** Files and libraries, which look like a domain and are a word ("a Vue.js evening"). */
    private const NOT_A_DOMAIN = 'js|jsx|ts|php|pdf|jpg|jpeg|png|gif|doc|docx|xls|xlsx|txt|mp3|mp4';

    /** One line, for a name or an address: null when nothing is left, or when it reaches somebody. */
    public static function name(?string $text, int $max): ?string
    {
        $line = self::line($text, $max);

        return $line === null || self::reaches($line) ? null : $line;
    }

    /**
     * A text of sentences, without the ones that reach somebody.
     *
     * @return array{0: ?string, 1: bool} the text, and whether something was left out of it
     */
    public static function text(?string $text, int $max): array
    {
        $plain = self::clean((string) $text);
        $left = false;
        $lines = [];

        foreach (explode("\n", $plain) as $line) {
            $kept = [];
            foreach (preg_split('/(?<=\S[.!?。！？؟])\s+/u', $line) ?: [] as $sentence) {
                self::reaches($sentence) ? $left = true : $kept[] = $sentence;
            }
            $lines[] = trim(implode(' ', $kept));
        }

        $text = trim((string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)));

        // A number or an address cut in two by the full stops that divided it.
        if (self::reaches((string) preg_replace('/\s+/u', ' ', $text))) {
            return [null, true];
        }

        return [$text === '' ? null : self::cut($text, $max), $left];
    }

    /** What a text reaches, or null: read on what the eye reads. \d is a digit of any script here. */
    public static function reaches(string $text): ?string
    {
        $text = SetupText::fold($text);

        return match (true) {
            self::hasLink($text) => self::LINK,
            (bool) preg_match('/@\s?[\p{L}\p{N}_]|\b[\w.+-]+\s?[(\[]\s?at\s?[)\]]/u', $text) => self::MAIL,
            self::hasPhone($text) => self::PHONE,
            self::paysSomebody($text) => self::PAYMENT,
            default => null,
        };
    }

    private static function line(?string $text, int $max): ?string
    {
        $line = trim((string) preg_replace('/\s+/u', ' ', self::clean((string) $text)));

        return $line === '' ? null : self::cut($line, $max);
    }

    /** Without what Markdown, HTML, Vue or a template of ours would read as more than a letter. */
    private static function clean(string $text): string
    {
        $text = SetupText::plain($text);
        $text = (string) preg_replace('/<[^<>\n]{0,200}>/u', '', $text);
        $text = str_replace(['<', '>', '[', ']', '{', '}', '`', '\\', '|', '**', '__', '~~'], '', $text);

        return (string) preg_replace('/^[ \t]*(?:#{1,6}|={3,}|-{3,})[ \t]*/mu', '', $text);
    }

    private static function cut(string $text, int $max): string
    {
        return mb_strlen($text) <= $max ? $text : rtrim(mb_substr($text, 0, $max - 1)).'…';
    }

    private static function hasLink(string $text): bool
    {
        $common = 'com|net|org|info|biz|shop|site|online|link|top|xyz|app|io|co|me|ly|ru|cn|uk|de|fr|es|it|nl|pl|il|ee|lv';

        return (bool) preg_match('~[a-z][a-z0-9+.\-]{1,20}://|\bwww\s?\.|\b(?:javascript|data|mailto|tel)\s?:~u', $text)
            || preg_match('/(?<![\p{L}\p{N}])[\p{L}\p{N}\-]{2,}\.(?!(?:'.self::NOT_A_DOMAIN.')\b)\p{Ll}{2,24}(?![\p{L}\p{N}])/u', $text)
            || preg_match('/[\p{L}\p{N}\-]{2,}\s?(?:\s\.\s?|\s?[(\[]\s?(?:dot|\.)\s?[)\]]\s?|\sdot\s)\s?(?:'.$common.')\b/u', $text)
            || preg_match('~(?<![\d.])\d{1,3}(?:\.\d{1,3}){3}(?![\d.])~', $text);
    }

    private static function hasPhone(string $text): bool
    {
        $year = '(?:19|20)\d\d';
        $text = (string) preg_replace([
            "/(?<![\d.\-\/+])$year-[01]?\d-[0-3]?\d(?![\d\-])/",
            "/(?<![\d.\-\/+])[0-3]?\d([.\/\-])[0-3]?\d\\1(?:$year|\d\d)(?![.\/\-]?\d)/",
            "/(?<![\d.\-\/+])$year\s?[\-–\/]\s?(?:$year|\d\d)(?!\d)/u",
        ], ' date ', $text);

        return (bool) preg_match('/\+?\d(?:[\s().\/\-\x{2010}-\x{2015}]*\d){6,}/u', $text);
    }

    private static function paysSomebody(string $text): bool
    {
        $ways = 'paypal|venmo|zelle|cash ?app|revolut|bizum|payoneer|western union|moneygram|iban|swift code|sort code|routing number'
            .'|account number|bank details|(?:bank|wire) transfer|transfer (?:the )?(?:money|amount|fee)|überweis\p{L}*|uberweis\p{L}*|kontonummer|virement'
            .'|transferencia bancaria|bonifico|przelew\p{L}*|bitcoin|usdt|crypto ?currency|gift ?card number|העברה בנקאית|חשבון בנק|تحويل بنكي|银行转账';

        return (bool) preg_match('/(?<![\p{L}\p{N}])(?:'.$ways.')(?![\p{L}\p{N}])/u', $text)
            || preg_match('/\b[a-z]{2}\d{2}(?:\s?[a-z0-9]{4}){3,}/u', $text)
            || preg_match('/\b(?:0x[a-f0-9]{30,}|bc1[a-z0-9]{20,}|[13][a-z0-9]{25,34})\b/u', $text)
            || SpamWatch::paymentProofIn($text);
    }
}
