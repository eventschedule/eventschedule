<?php

namespace App\Services\Setups;

use App\Models\SetupRequest;
use App\Utils\TimezoneUtils;

/** What a setup stands on that no model decides: the page it was asked on, and the pictures that came. */
final readonly class SetupGround
{
    public function __construct(
        public string $language,
        public string $timezone,
        public int $pictures = 0,
        /** 12 or 24, as their own words write the time; null when they write none, or both. */
        public ?int $clock = null,
        /** @var list<int> the pictures too narrow or too small for the top of a page (SetupPictures::small()) */
        public array $small = [],
    ) {}

    public static function of(SetupRequest $request, SetupPictures $pictures): self
    {
        return new self(
            array_key_exists($request->language_code, config('app.supported_languages')) ? $request->language_code : 'en',
            TimezoneUtils::canonicalize($request->timezone) ?? config('app.timezone'),
            $pictures->count(),
            self::clockIn(SetupText::plain((string) $request->words)),
            $pictures->small(),
        );
    }

    /** "19:00", "20 Uhr", "18h30" or "7 pm", "9:30am". A day like 15.10. is not a time, nor is German "um 10 am Montag". */
    public static function clockIn(string $words): ?int
    {
        $long = (bool) preg_match('/(?<![\d:.\-\/])(?:1[3-9]|2[0-3])(?::[0-5]\d(?![\d:])|h(?:[0-5]\d)?\b|(?:\.[0-5]\d)?\s?Uhr\b)/iu', $words);
        $short = (bool) preg_match('/(?<![\d:.])(?:0?[1-9]|1[0-2])(?:[:.][0-5]\d)?(?:\s?p\.?\s?m\b|\s?a\.m\b|am\b)/iu', $words);

        return $long === $short ? null : ($long ? 24 : 12);
    }
}
