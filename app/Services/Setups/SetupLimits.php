<?php

namespace App\Services\Setups;

use App\Models\SetupRequest;
use App\Services\Accounts\Blocklist;
use Illuminate\Support\Facades\RateLimiter;

/**
 * How many requests are taken. A visitor's share is counted when one is sent. The day's number for
 * the whole site (DescribeIt::perDay(), the operator's) counts what was CONFIRMED, which is what costs
 * a reading: counted when sent, forty addresses typed in by one person would close the box for
 * everybody. What is sent and never confirmed has a ceiling of its own, far higher.
 */
final class SetupLimits
{
    public const PER_HOUR = 6;

    public const PER_DAY = 15;

    /** Mails to addresses nobody has confirmed, as a multiple of the day's number. */
    private const SENT_TIMES = 5;

    public static function visitorHasHadTheirs(?string $address): bool
    {
        foreach (self::visitorLimits($address) as [$key, $most]) {
            if (RateLimiter::tooManyAttempts($key, $most)) {
                return true;
            }
        }

        return false;
    }

    public static function count(?string $address): void
    {
        foreach (self::visitorLimits($address) as [$key, , $seconds]) {
            RateLimiter::hit($key, $seconds);
        }
    }

    /** Each change costs a reading of its own. */
    public const CHANGES_PER_HOUR = 5;

    public static function hasChangedEnough(SetupRequest $request): bool
    {
        return RateLimiter::tooManyAttempts("setup:change:{$request->id}", self::CHANGES_PER_HOUR);
    }

    public static function countChange(SetupRequest $request): void
    {
        RateLimiter::hit("setup:change:{$request->id}", 3600);
    }

    public static function full(): bool
    {
        $day = now()->subDay();

        return SetupRequest::where('confirmed_at', '>=', $day)->count() >= DescribeIt::perDay()
            || SetupRequest::where('created_at', '>=', $day)->count() >= max(1, DescribeIt::perDay()) * self::SENT_TIMES;
    }

    /** @return list<array{0: string, 1: int, 2: int}> */
    private static function visitorLimits(?string $address): array
    {
        $visitor = Blocklist::visitorRange($address) ?? $address ?? 'unknown';

        return [["setup:hour:{$visitor}", self::PER_HOUR, 3600], ["setup:day:{$visitor}", self::PER_DAY, 86400]];
    }
}
