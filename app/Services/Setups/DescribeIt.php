<?php

namespace App\Services\Setups;

use App\Models\Setting;

/**
 * "Describe it": a visitor says what their schedule should do and the server sets it up
 * (App\Models\SetupRequest). This is the switch: off until the operator turns it on at
 * /admin/settings#describe-it, and only ever on the nexus, whose homepage carries the box.
 *
 * It decides who may SEND. A request already sent keeps its page, its schedule and its mails when
 * the switch goes off.
 */
final class DescribeIt
{
    public const SETTING = 'describe_it';

    public const CAP_SETTING = 'describe_it_per_day';

    /** Requests the whole site takes in a day, until the operator says another number. */
    public const PER_DAY = 40;

    public const MAX_PER_DAY = 2000;

    /** What one request may hold. The box asks the same (App\View\Marketing\DescribeBox). */
    public const MAX_WORDS = 3000;

    public const MAX_PICTURES = 10;

    public const MAX_PICTURE_KB = 3072;

    public static function available(): bool
    {
        return (bool) config('app.is_nexus') && (bool) config('app.hosted');
    }

    /** The operator's choice, which the settings page shows also where nothing could be made. */
    public static function chosen(): bool
    {
        return Setting::get(self::SETTING) === '1';
    }

    public static function on(): bool
    {
        return self::available() && self::chosen() && filled(config('services.google.gemini_key'));
    }

    public static function perDay(): int
    {
        $stored = Setting::get(self::CAP_SETTING);

        return is_numeric($stored) ? max(0, min(self::MAX_PER_DAY, (int) $stored)) : self::PER_DAY;
    }

    public static function save(bool $on, int $perDay): void
    {
        Setting::set(self::SETTING, $on ? '1' : '0');
        Setting::set(self::CAP_SETTING, (string) max(0, min(self::MAX_PER_DAY, $perDay)));
    }
}
